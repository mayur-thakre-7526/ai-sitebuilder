<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessSource;
use App\Models\User;
use App\Services\SafeUrlFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResearchEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        config()->set('services.gemini.api_key', 'test-gemini-key');
        config()->set('services.gemini.model', 'gemini-3.1-flash-lite');
        config()->set('services.tavily.api_key', 'test-tavily-key');

        $this->app->bind(SafeUrlFetcher::class, function () {
            return new SafeUrlFetcher(function (string $host): array {
                if (str_contains($host, 'unsafe-dns')) {
                    return ['10.0.0.5'];
                }

                return ['93.184.216.34'];
            });
        });
    }

    private function createBusiness(User $user, array $attributes = []): Business
    {
        return $user->businesses()->create(array_merge([
            'name' => 'Sunrise Bakery',
            'city' => 'Pune',
        ], $attributes));
    }

    private function fakePdfBytes(): string
    {
        return "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n";
    }

    public function test_guest_cannot_start_research(): void
    {
        $owner = User::factory()->create();
        $business = $this->createBusiness($owner);

        $this->post(route('businesses.research.start', $business), ['consent' => '1'])
            ->assertRedirect(route('login'));
    }

    public function test_another_user_cannot_access_research(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $business = $this->createBusiness($owner);
        $source = $business->sources()->create([
            'type' => BusinessSource::TYPE_WEBSITE,
            'url' => 'https://sunrise.example/',
            'status' => BusinessSource::STATUS_PENDING,
        ]);

        $this->actingAs($other)->get(route('businesses.research.show', $business))->assertStatus(404);
        $this->actingAs($other)->post(route('businesses.research.start', $business), ['consent' => '1'])->assertStatus(404);
        $this->actingAs($other)->post(route('businesses.sources.manual', $business), ['manual_text' => 'Hi'])->assertStatus(404);
        $this->actingAs($other)->post(route('businesses.sources.process', [$business, $source]), ['consent' => '1'])->assertStatus(404);
        $this->actingAs($other)->post(route('businesses.sources.retry', [$business, $source]), ['consent' => '1'])->assertStatus(404);
    }

    public function test_a_source_from_another_business_is_rejected(): void
    {
        $user = User::factory()->create();
        $businessA = $this->createBusiness($user, ['name' => 'Shop A']);
        $businessB = $this->createBusiness($user, ['name' => 'Shop B']);

        $sourceB = $businessB->sources()->create([
            'type' => BusinessSource::TYPE_WEBSITE,
            'url' => 'https://shopb.example/',
            'status' => BusinessSource::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->post(route('businesses.sources.process', [$businessA, $sourceB]), ['consent' => '1'])
            ->assertStatus(404);
    }

    public function test_external_processing_consent_is_enforced_on_server(): void
    {
        $user = User::factory()->create();
        $business = $this->createBusiness($user);
        $source = $business->sources()->create([
            'type' => BusinessSource::TYPE_WEBSITE,
            'url' => 'https://sunrise.example/',
            'status' => BusinessSource::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->post(route('businesses.research.start', $business))
            ->assertSessionHasErrors('consent');

        $this->actingAs($user)
            ->post(route('businesses.sources.process', [$business, $source]))
            ->assertSessionHasErrors('consent');

        $this->actingAs($user)
            ->post(route('businesses.sources.retry', [$business, $source]))
            ->assertSessionHasErrors('consent');
    }

    public function test_txt_extraction_succeeds(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = $this->createBusiness($user);

        Storage::disk('local')->put("businesses/{$business->id}/documents/notes.txt", "Sunrise Bakery\nOpen 7am - 8pm");

        $source = $business->sources()->create([
            'type' => BusinessSource::TYPE_DOCUMENT,
            'original_name' => 'notes.txt',
            'file_path' => "businesses/{$business->id}/documents/notes.txt",
            'mime_type' => 'text/plain',
            'file_size' => 27,
            'status' => BusinessSource::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->post(route('businesses.sources.process', [$business, $source]), ['consent' => '1'])
            ->assertRedirect();

        $source->refresh();
        $this->assertSame(BusinessSource::STATUS_PROCESSED, $source->status);
        $this->assertStringContainsString('Open 7am - 8pm', (string) $source->extracted_text);
        $this->assertNotNull($source->processed_at);
    }

    public function test_csv_extraction_preserves_product_and_price(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = $this->createBusiness($user);

        $csv = "Product,Price,Unit\nSourdough Loaf,₹180,500g\nCustom Cake,,1 kg\n";
        Storage::disk('local')->put("businesses/{$business->id}/documents/menu.csv", $csv);

        $source = $business->sources()->create([
            'type' => BusinessSource::TYPE_DOCUMENT,
            'original_name' => 'menu.csv',
            'file_path' => "businesses/{$business->id}/documents/menu.csv",
            'mime_type' => 'text/csv',
            'file_size' => strlen($csv),
            'status' => BusinessSource::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->post(route('businesses.sources.process', [$business, $source]), ['consent' => '1'])
            ->assertRedirect();

        $source->refresh();
        $this->assertSame(BusinessSource::STATUS_PROCESSED, $source->status);
        $this->assertStringContainsString('Product: Sourdough Loaf | Price: ₹180 | Unit: 500g', (string) $source->extracted_text);
        $this->assertStringContainsString('Product: Custom Cake | Price: [empty] | Unit: 1 kg', (string) $source->extracted_text);
    }

    public function test_pdf_extraction_handles_valid_gemini_response(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = $this->createBusiness($user);

        Storage::disk('local')->put("businesses/{$business->id}/documents/brochure.pdf", $this->fakePdfBytes());

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => '[Page 1] Sunrise Bakery — Phone: +91 98765 00000']],
                    ],
                ]],
            ], 200),
        ]);

        $source = $business->sources()->create([
            'type' => BusinessSource::TYPE_DOCUMENT,
            'original_name' => 'brochure.pdf',
            'file_path' => "businesses/{$business->id}/documents/brochure.pdf",
            'mime_type' => 'application/pdf',
            'file_size' => 60,
            'status' => BusinessSource::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->post(route('businesses.sources.process', [$business, $source]), ['consent' => '1'])
            ->assertRedirect();

        $source->refresh();
        $this->assertSame(BusinessSource::STATUS_PROCESSED, $source->status);
        $this->assertStringContainsString('[Page 1] Sunrise Bakery', (string) $source->extracted_text);
    }

    public function test_image_extraction_handles_valid_gemini_response(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = $this->createBusiness($user);

        $imageContent = UploadedFile::fake()->image('signboard.png', 100, 100)->get();
        Storage::disk('local')->put("businesses/{$business->id}/photos/signboard.png", $imageContent);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => 'Visible sign text: SUNRISE BAKERY & CAFE']],
                    ],
                ]],
            ], 200),
        ]);

        $source = $business->sources()->create([
            'type' => BusinessSource::TYPE_IMAGE,
            'original_name' => 'signboard.png',
            'file_path' => "businesses/{$business->id}/photos/signboard.png",
            'mime_type' => 'image/png',
            'file_size' => strlen($imageContent),
            'status' => BusinessSource::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->post(route('businesses.sources.process', [$business, $source]), ['consent' => '1'])
            ->assertRedirect();

        $source->refresh();
        $this->assertSame(BusinessSource::STATUS_PROCESSED, $source->status);
        $this->assertSame('Visible sign text: SUNRISE BAKERY & CAFE', $source->extracted_text);
    }

    public function test_missing_or_invalid_files_are_handled(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = $this->createBusiness($user);

        $source = $business->sources()->create([
            'type' => BusinessSource::TYPE_DOCUMENT,
            'original_name' => 'missing.txt',
            'file_path' => "businesses/{$business->id}/documents/missing.txt",
            'mime_type' => 'text/plain',
            'file_size' => 10,
            'status' => BusinessSource::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->post(route('businesses.sources.process', [$business, $source]), ['consent' => '1'])
            ->assertRedirect();

        $source->refresh();
        $this->assertSame(BusinessSource::STATUS_FAILED, $source->status);
        $this->assertStringContainsString('could not be found', (string) $source->error_message);
    }

    public function test_missing_api_key_is_handled(): void
    {
        Storage::fake('local');
        config()->set('services.gemini.api_key', '');
        config()->set('services.tavily.api_key', '');

        $user = User::factory()->create();
        $business = $this->createBusiness($user);

        Storage::disk('local')->put("businesses/{$business->id}/documents/doc.pdf", $this->fakePdfBytes());
        $source = $business->sources()->create([
            'type' => BusinessSource::TYPE_DOCUMENT,
            'original_name' => 'doc.pdf',
            'file_path' => "businesses/{$business->id}/documents/doc.pdf",
            'mime_type' => 'application/pdf',
            'file_size' => 60,
            'status' => BusinessSource::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->post(route('businesses.research.start', $business), ['consent' => '1'])
            ->assertRedirect(route('businesses.research.show', $business))
            ->assertSessionHas('research_warning', 'Tavily Search API key is not configured.');

        $source->refresh();
        $this->assertSame(BusinessSource::STATUS_FAILED, $source->status);
        $this->assertSame('Gemini API key is not configured.', $source->error_message);
    }

    public function test_invalid_api_credentials_are_handled(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = $this->createBusiness($user);

        Storage::disk('local')->put("businesses/{$business->id}/documents/doc.pdf", $this->fakePdfBytes());
        $source = $business->sources()->create([
            'type' => BusinessSource::TYPE_DOCUMENT,
            'original_name' => 'doc.pdf',
            'file_path' => "businesses/{$business->id}/documents/doc.pdf",
            'mime_type' => 'application/pdf',
            'file_size' => 60,
            'status' => BusinessSource::STATUS_PENDING,
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'API key not valid']], 401),
            'https://api.tavily.com/search' => Http::response(['detail' => ['error' => 'Unauthorized']], 401),
        ]);

        $this->actingAs($user)
            ->post(route('businesses.research.start', $business), ['consent' => '1'])
            ->assertRedirect(route('businesses.research.show', $business))
            ->assertSessionHas('research_warning', 'Tavily authentication failed. Please check the configured API key.');

        $source->refresh();
        $this->assertSame(BusinessSource::STATUS_FAILED, $source->status);
        $this->assertStringContainsString('authentication failed', strtolower((string) $source->error_message));
    }

    public function test_http_429_rate_limiting_is_handled_for_gemini_and_tavily(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = $this->createBusiness($user);

        Storage::disk('local')->put("businesses/{$business->id}/documents/doc.pdf", $this->fakePdfBytes());
        $source = $business->sources()->create([
            'type' => BusinessSource::TYPE_DOCUMENT,
            'original_name' => 'doc.pdf',
            'file_path' => "businesses/{$business->id}/documents/doc.pdf",
            'mime_type' => 'application/pdf',
            'file_size' => 60,
            'status' => BusinessSource::STATUS_PENDING,
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Quota exceeded']], 429),
            'https://api.tavily.com/search' => Http::response(['detail' => ['error' => 'Rate limit exceeded']], 429),
        ]);

        $this->actingAs($user)
            ->post(route('businesses.research.start', $business), ['consent' => '1'])
            ->assertRedirect(route('businesses.research.show', $business))
            ->assertSessionHas('research_warning', 'Tavily rate limit exceeded. Please try again shortly.');

        $source->refresh();
        $this->assertSame(BusinessSource::STATUS_FAILED, $source->status);
        $this->assertStringContainsString('rate limit', strtolower((string) $source->error_message));
    }

    public function test_tavily_http_432_usage_limit_is_handled(): void
    {
        $user = User::factory()->create();
        $business = $this->createBusiness($user);

        Http::fake([
            'https://api.tavily.com/search' => Http::response(['detail' => ['error' => 'Plan usage limit exceeded']], 432),
        ]);

        $this->actingAs($user)
            ->post(route('businesses.research.start', $business), ['consent' => '1'])
            ->assertRedirect(route('businesses.research.show', $business))
            ->assertSessionHas('research_warning', 'Tavily API usage limit exceeded for the current plan.');

        $business->refresh();
        $this->assertSame(Business::STATUS_NEEDS_INFORMATION, $business->status);
    }

    public function test_network_timeout_is_handled(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = $this->createBusiness($user);

        Storage::disk('local')->put("businesses/{$business->id}/documents/doc.pdf", $this->fakePdfBytes());
        $source = $business->sources()->create([
            'type' => BusinessSource::TYPE_DOCUMENT,
            'original_name' => 'doc.pdf',
            'file_path' => "businesses/{$business->id}/documents/doc.pdf",
            'mime_type' => 'application/pdf',
            'file_size' => 60,
            'status' => BusinessSource::STATUS_PENDING,
        ]);

        Http::fake(function () {
            throw new ConnectionException('Timed out');
        });

        $this->actingAs($user)
            ->post(route('businesses.research.start', $business), ['consent' => '1'])
            ->assertRedirect(route('businesses.research.show', $business))
            ->assertSessionHas('research_warning', 'Tavily search request timed out or could not connect.');

        $source->refresh();
        $this->assertSame(BusinessSource::STATUS_FAILED, $source->status);
        $this->assertStringContainsString('timed out', strtolower((string) $source->error_message));
    }

    public function test_empty_ai_response_is_not_treated_as_success(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = $this->createBusiness($user);

        Storage::disk('local')->put("businesses/{$business->id}/documents/doc.pdf", $this->fakePdfBytes());
        $source = $business->sources()->create([
            'type' => BusinessSource::TYPE_DOCUMENT,
            'original_name' => 'doc.pdf',
            'file_path' => "businesses/{$business->id}/documents/doc.pdf",
            'mime_type' => 'application/pdf',
            'file_size' => 60,
            'status' => BusinessSource::STATUS_PENDING,
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => '   ']]]]],
            ], 200),
        ]);

        $this->actingAs($user)
            ->post(route('businesses.sources.process', [$business, $source]), ['consent' => '1'])
            ->assertRedirect();

        $source->refresh();
        $this->assertSame(BusinessSource::STATUS_FAILED, $source->status);
        $this->assertNull($source->extracted_text);
    }

    public function test_malformed_ai_and_tavily_responses_are_handled(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = $this->createBusiness($user);

        Storage::disk('local')->put("businesses/{$business->id}/documents/doc.pdf", $this->fakePdfBytes());
        $source = $business->sources()->create([
            'type' => BusinessSource::TYPE_DOCUMENT,
            'original_name' => 'doc.pdf',
            'file_path' => "businesses/{$business->id}/documents/doc.pdf",
            'mime_type' => 'application/pdf',
            'file_size' => 60,
            'status' => BusinessSource::STATUS_PENDING,
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response('not-valid-json', 200),
            'https://api.tavily.com/search' => Http::response(['unexpected' => []], 200),
        ]);

        $this->actingAs($user)
            ->post(route('businesses.research.start', $business), ['consent' => '1'])
            ->assertRedirect(route('businesses.research.show', $business))
            ->assertSessionHas('research_warning', 'Tavily returned a malformed search response.');

        $source->refresh();
        $this->assertSame(BusinessSource::STATUS_FAILED, $source->status);
    }

    public function test_tavily_empty_results_are_handled_honestly(): void
    {
        $user = User::factory()->create();
        $business = $this->createBusiness($user);

        Http::fake([
            'https://api.tavily.com/search' => Http::response([
                'query' => 'Sunrise Bakery Pune',
                'results' => [],
            ], 200),
        ]);

        $this->actingAs($user)
            ->post(route('businesses.research.start', $business), ['consent' => '1'])
            ->assertRedirect(route('businesses.research.show', $business))
            ->assertSessionHas('research_warning', 'Web search completed, but Tavily returned no matching results for this business.');

        $business->refresh();
        $this->assertSame(0, $business->sources()->where('type', BusinessSource::TYPE_WEB_SEARCH)->count());
        $this->assertSame(Business::STATUS_NEEDS_INFORMATION, $business->status);
    }

    public function test_manual_fallback_works(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = $this->createBusiness($user);

        $this->actingAs($user)->post(route('businesses.sources.manual', $business), [
            'source_label' => 'Instagram Bio',
            'manual_text' => 'Open Tue-Sun 8am to 9pm. Phone: +91 90000 11111.',
            'screenshot' => UploadedFile::fake()->image('ig-bio.png', 100, 100),
        ])->assertRedirect(route('businesses.research.show', $business));

        $this->assertDatabaseHas('business_sources', [
            'business_id' => $business->id,
            'type' => BusinessSource::TYPE_MANUAL,
            'original_name' => 'Instagram Bio',
            'status' => BusinessSource::STATUS_PROCESSED,
        ]);
        $this->assertDatabaseHas('business_sources', [
            'business_id' => $business->id,
            'type' => BusinessSource::TYPE_IMAGE,
            'original_name' => 'ig-bio.png',
            'status' => BusinessSource::STATUS_PENDING,
        ]);
    }

    public function test_tavily_search_posts_expected_payload_and_deduplicates_results(): void
    {
        $user = User::factory()->create();
        $business = $this->createBusiness($user);

        Http::fake([
            'https://api.tavily.com/search' => Http::sequence()
                ->push([
                    'query' => 'Sunrise Bakery Pune',
                    'results' => [
                        [
                            'title' => 'Sunrise Bakery Directory',
                            'url' => 'https://Directory.Example/Listing/CasePath',
                            'content' => 'Bakery in Pune.',
                            'score' => 0.91,
                        ],
                        [
                            'title' => 'Duplicate host case',
                            'url' => 'https://directory.example/Listing/CasePath',
                            'content' => 'Should be deduplicated.',
                            'score' => 0.85,
                        ],
                    ],
                ], 200)
                ->push([
                    'query' => 'Sunrise Bakery Pune contact',
                    'results' => [
                        [
                            'title' => 'Different Case Path',
                            'url' => 'https://directory.example/Listing/casepath',
                            'content' => 'Path case is preserved.',
                            'score' => 0.77,
                        ],
                    ],
                ], 200),
        ]);

        $this->actingAs($user)
            ->post(route('businesses.research.start', $business), ['consent' => '1'])
            ->assertRedirect(route('businesses.research.show', $business));

        Http::assertSent(function (HttpClientRequest $request): bool {
            return $request->method() === 'POST'
                && $request->url() === 'https://api.tavily.com/search'
                && $request->hasHeader('Authorization', 'Bearer test-tavily-key')
                && $request['search_depth'] === 'basic'
                && $request['topic'] === 'general'
                && $request['max_results'] === 5
                && $request['include_answer'] === false
                && $request['include_raw_content'] === false
                && $request['include_images'] === false
                && $request['auto_parameters'] === false;
        });

        $searchSources = $business->sources()->where('type', BusinessSource::TYPE_WEB_SEARCH)->get();

        $this->assertCount(2, $searchSources);
        $this->assertSame('Sunrise Bakery Directory', $searchSources[0]->original_name);
        $this->assertSame('https://Directory.Example/Listing/CasePath', $searchSources[0]->url);
        $this->assertSame('https://directory.example/Listing/casepath', $searchSources[1]->url);
        $this->assertStringContainsString('[Search result excerpt — full page not fetched]', (string) $searchSources[0]->extracted_text);
        $this->assertStringContainsString('Bakery in Pune.', (string) $searchSources[0]->extracted_text);
        $this->assertStringNotContainsString('0.91', (string) $searchSources[0]->extracted_text);
    }

    public function test_partial_search_failure_preserves_valid_results(): void
    {
        $user = User::factory()->create();
        $business = $this->createBusiness($user);

        Http::fake([
            'https://api.tavily.com/search' => Http::sequence()
                ->push([
                    'query' => 'Sunrise Bakery Pune',
                    'results' => [
                        [
                            'title' => 'First Query Result',
                            'url' => 'https://example.org/bakery',
                            'content' => 'Saved from first query.',
                        ],
                    ],
                ], 200)
                ->push(['detail' => ['error' => 'Rate limit exceeded']], 429),
        ]);

        $this->actingAs($user)
            ->post(route('businesses.research.start', $business), ['consent' => '1'])
            ->assertRedirect(route('businesses.research.show', $business))
            ->assertSessionHas('research_warning', 'Tavily rate limit exceeded. Please try again shortly.');

        $business->refresh();
        $this->assertSame(1, $business->sources()->where('type', BusinessSource::TYPE_WEB_SEARCH)->count());
        $this->assertSame(Business::STATUS_RESEARCH_PARTIAL, $business->status);
    }

    public function test_failed_sources_do_not_stop_other_sources_and_retry_works(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = $this->createBusiness($user);

        Storage::disk('local')->put("businesses/{$business->id}/documents/notes.txt", 'Fresh sourdough daily.');

        $txtSource = $business->sources()->create([
            'type' => BusinessSource::TYPE_DOCUMENT,
            'original_name' => 'notes.txt',
            'file_path' => "businesses/{$business->id}/documents/notes.txt",
            'mime_type' => 'text/plain',
            'file_size' => 22,
            'status' => BusinessSource::STATUS_PENDING,
        ]);

        $webSource = $business->sources()->create([
            'type' => BusinessSource::TYPE_WEBSITE,
            'url' => 'https://flaky-site.example/',
            'status' => BusinessSource::STATUS_PENDING,
        ]);

        Http::fake([
            'https://flaky-site.example/*' => Http::sequence()
                ->push('Server error', 500)
                ->push('<html><body><h1>Flaky Site Recovered</h1></body></html>', 200, ['Content-Type' => 'text/html']),
            'https://api.tavily.com/search' => Http::response([
                'results' => [
                    [
                        'title' => 'Sunrise Bakery',
                        'url' => 'https://example.org/sunrise',
                        'content' => 'Bakery listing.',
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($user)
            ->post(route('businesses.research.start', $business), ['consent' => '1'])
            ->assertRedirect();

        $txtSource->refresh();
        $webSource->refresh();
        $business->refresh();

        $this->assertSame(BusinessSource::STATUS_PROCESSED, $txtSource->status);
        $this->assertSame(BusinessSource::STATUS_FAILED, $webSource->status);
        $this->assertSame(Business::STATUS_RESEARCH_PARTIAL, $business->status);

        // Retry the failed source without creating duplicate records.
        $this->actingAs($user)
            ->post(route('businesses.sources.retry', [$business, $webSource]), ['consent' => '1'])
            ->assertRedirect();

        $webSource->refresh();
        $business->refresh();

        $this->assertSame(BusinessSource::STATUS_PROCESSED, $webSource->status);
        $this->assertStringContainsString('Flaky Site Recovered', (string) $webSource->extracted_text);
        $this->assertSame(3, $business->sources()->count());
        $this->assertSame(Business::STATUS_RESEARCH_COMPLETED, $business->status);
    }

    public function test_research_results_remain_unverified_and_missing_identity_prompts_user(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $business = $user->businesses()->create([
            'name' => null,
            'city' => null,
        ]);

        Storage::disk('local')->put("businesses/{$business->id}/documents/notes.txt", 'Menu details');
        $business->sources()->create([
            'type' => BusinessSource::TYPE_DOCUMENT,
            'original_name' => 'notes.txt',
            'file_path' => "businesses/{$business->id}/documents/notes.txt",
            'mime_type' => 'text/plain',
            'file_size' => 12,
            'status' => BusinessSource::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->post(route('businesses.research.start', $business), ['consent' => '1'])
            ->assertRedirect(route('businesses.research.show', $business))
            ->assertSessionHas('identity_prompt');

        $business->refresh();
        $this->assertNotSame('verified', $business->status);

        $this->actingAs($user)
            ->get(route('businesses.research.show', $business))
            ->assertStatus(200)
            ->assertSee('Research results may be incomplete or conflicting');
    }

    public function test_duplicate_concurrent_processing_is_prevented(): void
    {
        $user = User::factory()->create();
        $business = $this->createBusiness($user);

        $lock = Cache::lock("business-research-{$business->id}", 60);
        $this->assertTrue($lock->get());

        try {
            $this->actingAs($user)
                ->postJson(route('businesses.research.start', $business), ['consent' => '1'])
                ->assertStatus(409);
        } finally {
            $lock->release();
        }
    }
}
