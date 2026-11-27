<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessFact;
use App\Models\BusinessSource;
use App\Models\User;
use App\Models\Website;
use App\Services\WebsiteGenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebsiteGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config()->set('services.gemini.api_key', 'test-gemini-key');
        config()->set('services.gemini.model', 'gemini-3.1-flash-lite');
    }

    /**
     * @return array{business: Business, source: BusinessSource, facts: array<string, BusinessFact>}
     */
    private function createReadyBusiness(User $user, array $extraFacts = []): array
    {
        $business = $user->businesses()->create([
            'name' => 'Lotus Cafe',
            'city' => 'Pune',
        ]);
        $business->identity_confirmed_at = now();
        $business->facts_confirmed_at = now();
        $business->status = Business::STATUS_FACTS_CONFIRMED;
        $business->save();

        $source = $business->sources()->create([
            'type' => BusinessSource::TYPE_WEBSITE,
            'url' => 'https://lotuscafe.example/',
            'original_name' => 'Lotus Cafe Pune',
            'extracted_text' => 'Lotus Cafe in Pune. Phone: +91 98765 43210. Iced Coffee Rs 120. Fresh local cafe.',
            'status' => BusinessSource::STATUS_PROCESSED,
            'processed_at' => now(),
        ]);
        $source->identity_status = BusinessSource::IDENTITY_ACCEPTED;
        $source->save();

        $defaults = [
            ['field' => 'business_name', 'value' => 'Lotus Cafe', 'origin' => BusinessFact::ORIGIN_BUSINESS_INPUT, 'source_id' => null, 'evidence' => 'Owner input'],
            ['field' => 'city', 'value' => 'Pune', 'origin' => BusinessFact::ORIGIN_BUSINESS_INPUT, 'source_id' => null, 'evidence' => 'Owner input'],
            ['field' => 'phone', 'value' => '+91 98765 43210', 'origin' => BusinessFact::ORIGIN_EXTRACTED_SOURCE, 'source_id' => $source->id, 'evidence' => 'Phone: +91 98765 43210'],
            ['field' => 'products', 'value' => 'Iced Coffee', 'origin' => BusinessFact::ORIGIN_EXTRACTED_SOURCE, 'source_id' => $source->id, 'evidence' => 'Iced Coffee Rs 120'],
            ['field' => 'pricing', 'value' => 'Rs 120 for Iced Coffee', 'origin' => BusinessFact::ORIGIN_EXTRACTED_SOURCE, 'source_id' => $source->id, 'evidence' => 'Iced Coffee Rs 120'],
        ];

        $facts = [];
        foreach (array_merge($defaults, $extraFacts) as $row) {
            $fact = new BusinessFact([
                'business_source_id' => $row['source_id'] ?? null,
                'field' => $row['field'],
                'value' => $row['value'],
                'evidence' => $row['evidence'] ?? 'Owner input',
                'origin' => $row['origin'] ?? BusinessFact::ORIGIN_USER_PROVIDED,
            ]);
            $fact->business_id = $business->id;
            $fact->status = BusinessFact::STATUS_CONFIRMED;
            $fact->confirmed_at = now();
            $fact->save();

            $facts[$row['field']] ??= $fact;
        }

        return [
            'business' => $business,
            'source' => $source,
            'facts' => $facts,
        ];
    }

    private function geminiWebsiteResponse(array $plan): array
    {
        return [
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode($plan),
                    ]],
                ],
            ]],
        ];
    }

    public function test_guests_and_other_users_cannot_access_generation_or_preview(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        ['business' => $business] = $this->createReadyBusiness($owner);

        $website = new Website([
            'slug' => 'lotus-cafe',
            'theme' => Website::THEME_CLASSIC,
            'facts_snapshot' => [],
            'facts_hash' => str_repeat('a', 64),
        ]);
        $website->business_id = $business->id;
        $website->save();

        $this->get(route('businesses.website.create', $business))->assertRedirect(route('login'));
        $this->post(route('businesses.website.generate', $business), ['consent' => '1'])->assertRedirect(route('login'));
        $this->get(route('websites.preview', $website))->assertRedirect(route('login'));

        $this->actingAs($other)->get(route('businesses.website.create', $business))->assertStatus(404);
        $this->actingAs($other)->post(route('businesses.website.generate', $business), ['consent' => '1'])->assertStatus(404);
        $this->actingAs($other)->get(route('websites.preview', $website))->assertStatus(404);
    }

    public function test_generation_requires_identity_approval_name_no_conflicts_and_consent(): void
    {
        $user = User::factory()->create();
        ['business' => $business, 'facts' => $facts] = $this->createReadyBusiness($user);

        // Missing consent
        $this->actingAs($user)
            ->post(route('businesses.website.generate', $business))
            ->assertSessionHasErrors('consent');

        // Missing identity
        $business->identity_confirmed_at = null;
        $business->save();
        $this->actingAs($user)
            ->post(route('businesses.website.generate', $business), ['consent' => '1'])
            ->assertSessionHasErrors('website');
        $business->identity_confirmed_at = now();
        $business->save();

        // Missing facts approval
        $business->facts_confirmed_at = null;
        $business->status = Business::STATUS_IDENTITY_CONFIRMED;
        $business->save();
        $this->actingAs($user)
            ->post(route('businesses.website.generate', $business), ['consent' => '1'])
            ->assertSessionHasErrors('website');
        $business->facts_confirmed_at = now();
        $business->status = Business::STATUS_FACTS_CONFIRMED;
        $business->save();

        // Missing confirmed business name
        $facts['business_name']->status = BusinessFact::STATUS_REJECTED;
        $facts['business_name']->confirmed_at = null;
        $facts['business_name']->save();
        $this->actingAs($user)
            ->post(route('businesses.website.generate', $business), ['consent' => '1'])
            ->assertSessionHasErrors('website');
        $facts['business_name']->status = BusinessFact::STATUS_CONFIRMED;
        $facts['business_name']->confirmed_at = now();
        $facts['business_name']->save();

        // Unresolved conflict blocks generation
        $conflict = new BusinessFact([
            'field' => 'phone',
            'value' => '+91 91234 56789',
            'origin' => BusinessFact::ORIGIN_USER_PROVIDED,
        ]);
        $conflict->business_id = $business->id;
        $conflict->status = BusinessFact::STATUS_CONFLICTING;
        $conflict->save();

        $this->actingAs($user)
            ->post(route('businesses.website.generate', $business), ['consent' => '1'])
            ->assertSessionHasErrors('website');

        $this->assertDatabaseCount('websites', 0);
    }

    public function test_stale_source_evidence_prevents_generation(): void
    {
        $user = User::factory()->create();
        ['business' => $business, 'source' => $source] = $this->createReadyBusiness($user);

        // Mutate the source text so the previously confirmed extracted evidence is no longer supported.
        $source->extracted_text = 'Completely different text without phone or coffee.';
        $source->save();

        $this->actingAs($user)
            ->post(route('businesses.website.generate', $business), ['consent' => '1'])
            ->assertSessionHasErrors('website');

        $business->refresh();
        $this->assertNull($business->facts_confirmed_at);
        $this->assertDatabaseCount('websites', 0);
    }

    public function test_excluded_facts_deduplication_and_valid_generation_with_draft_preview(): void
    {
        $user = User::factory()->create();
        ['business' => $business, 'facts' => $facts] = $this->createReadyBusiness($user, [
            // Duplicate confirmed business name (must appear once in prompt and website)
            ['field' => 'business_name', 'value' => 'Lotus Cafe', 'origin' => BusinessFact::ORIGIN_USER_PROVIDED, 'source_id' => null],
        ]);

        // Add rejected, pending, and unreviewed-source facts that MUST NOT be sent to Gemini.
        $unreviewedSource = $business->sources()->create([
            'type' => BusinessSource::TYPE_WEB_SEARCH,
            'url' => 'https://unreviewed.example/',
            'extracted_text' => 'UNREVIEWED_SECRET_FACT',
            'status' => BusinessSource::STATUS_PROCESSED,
        ]);

        $excludedRecords = [];
        foreach ([
            ['field' => 'email', 'value' => 'REJECTED_EMAIL@example.com', 'status' => BusinessFact::STATUS_REJECTED, 'source_id' => null, 'origin' => BusinessFact::ORIGIN_USER_PROVIDED],
            ['field' => 'address', 'value' => 'PENDING_ADDRESS_99', 'status' => BusinessFact::STATUS_PENDING, 'source_id' => null, 'origin' => BusinessFact::ORIGIN_USER_PROVIDED],
            ['field' => 'services', 'value' => 'UNREVIEWED_SERVICE', 'status' => BusinessFact::STATUS_PENDING, 'source_id' => $unreviewedSource->id, 'origin' => BusinessFact::ORIGIN_EXTRACTED_SOURCE],
        ] as $excluded) {
            $f = new BusinessFact([
                'business_source_id' => $excluded['source_id'],
                'field' => $excluded['field'],
                'value' => $excluded['value'],
                'evidence' => 'Test evidence',
                'origin' => $excluded['origin'],
            ]);
            $f->business_id = $business->id;
            $f->status = $excluded['status'];
            $f->save();
            $excludedRecords[] = $f;
        }

        // Approved dataset preparation must exclude rejected, pending, and unreviewed-source facts and deduplicate identical values.
        $preparedJson = json_encode(app(WebsiteGenerationService::class)->prepareApprovedDataset($business)['facts']);
        $this->assertIsString($preparedJson);
        $this->assertSame(1, substr_count($preparedJson, '"business_name"'));
        $this->assertStringNotContainsString('REJECTED_EMAIL', $preparedJson);
        $this->assertStringNotContainsString('PENDING_ADDRESS_99', $preparedJson);
        $this->assertStringNotContainsString('UNREVIEWED_SERVICE', $preparedJson);

        // Unresolved pending facts block HTTP generation until confirmed or rejected.
        $this->actingAs($user)
            ->post(route('businesses.website.generate', $business), ['consent' => '1'])
            ->assertSessionHasErrors('website');

        // Reject pending candidate facts so only finalized confirmed facts + rejected history remain.
        foreach ($excludedRecords as $f) {
            $f->status = BusinessFact::STATUS_REJECTED;
            $f->save();
        }

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(
                $this->geminiWebsiteResponse([
                    'theme' => 'classic',
                    'sections' => [
                        [
                            'type' => 'hero',
                            'heading_key' => 'business_name',
                            'layout' => 'centered',
                            'fact_ids' => [$facts['business_name']->id, $facts['city']->id],
                        ],
                        [
                            'type' => 'products',
                            'heading_key' => 'our_menu',
                            'layout' => 'cards',
                            'fact_ids' => [$facts['products']->id],
                        ],
                        [
                            'type' => 'pricing',
                            'heading_key' => 'pricing',
                            'layout' => 'list',
                            'fact_ids' => [$facts['pricing']->id],
                        ],
                        [
                            'type' => 'contact',
                            'heading_key' => 'contact_us',
                            'layout' => 'simple',
                            'fact_ids' => [$facts['phone']->id],
                        ],
                    ],
                ]),
                200
            ),
        ]);

        $response = $this->actingAs($user)
            ->post(route('businesses.website.generate', $business), ['consent' => '1']);

        $website = Website::firstOrFail();
        $response->assertRedirect(route('websites.preview', $website));

        Http::assertSent(function ($request): bool {
            $prompt = (string) data_get($request->data(), 'contents.0.parts.0.text');

            return str_contains($prompt, 'Lotus Cafe')
                && substr_count($prompt, '"business_name"') === 1
                && ! str_contains($prompt, 'REJECTED_EMAIL')
                && ! str_contains($prompt, 'PENDING_ADDRESS_99')
                && ! str_contains($prompt, 'UNREVIEWED_SERVICE');
        });

        $this->assertSame(Website::STATUS_DRAFT, $website->status);
        $this->assertSame(Website::THEME_CLASSIC, $website->theme);
        $this->assertSame('lotus-cafe', $website->slug);
        $this->assertNull($website->published_content);
        $this->assertNull($website->published_at);
        $this->assertSame(4, $website->sections()->count());

        // Missing opening_hours and gallery are omitted; confirmed price preserved verbatim.
        $this->actingAs($user)
            ->get(route('websites.preview', $website))
            ->assertStatus(200)
            ->assertSee('Website Preview')
            ->assertSee('Draft')
            ->assertSee('Classic')
            ->assertSee('Lotus Cafe')
            ->assertSee('Iced Coffee')
            ->assertSee('Rs 120 for Iced Coffee')
            ->assertSee('+91 98765 43210')
            ->assertDontSee('Opening Hours')
            ->assertDontSee('Gallery')
            ->assertDontSee('REJECTED_EMAIL');
    }

    public function test_invalid_ai_responses_are_rejected_without_partial_records(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        ['business' => $business, 'facts' => $facts] = $this->createReadyBusiness($user);
        ['facts' => $otherFacts] = $this->createReadyBusiness($other);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                // 1. Unsupported theme
                ->push($this->geminiWebsiteResponse([
                    'theme' => 'neon_cyberpunk',
                    'sections' => [['type' => 'hero', 'heading_key' => 'business_name', 'layout' => 'centered', 'fact_ids' => [$facts['business_name']->id]]],
                ]), 200)
                // 2. Unknown / cross-business fact ID
                ->push($this->geminiWebsiteResponse([
                    'theme' => 'classic',
                    'sections' => [['type' => 'hero', 'heading_key' => 'business_name', 'layout' => 'centered', 'fact_ids' => [$otherFacts['business_name']->id]]],
                ]), 200)
                // 3. Wrong field-to-section mapping (pricing fact placed into contact)
                ->push($this->geminiWebsiteResponse([
                    'theme' => 'classic',
                    'sections' => [
                        ['type' => 'hero', 'heading_key' => 'business_name', 'layout' => 'centered', 'fact_ids' => [$facts['business_name']->id]],
                        ['type' => 'contact', 'heading_key' => 'contact_us', 'layout' => 'simple', 'fact_ids' => [$facts['pricing']->id]],
                    ],
                ]), 200)
                // 4. Malformed JSON
                ->push(['candidates' => [['content' => ['parts' => [['text' => '{broken-json']]]]]], 200),
        ]);

        for ($i = 0; $i < 4; $i++) {
            $this->actingAs($user)
                ->post(route('businesses.website.generate', $business), ['consent' => '1'])
                ->assertSessionHasErrors('website');
        }

        $this->assertDatabaseCount('websites', 0);
        $this->assertDatabaseCount('website_sections', 0);
    }

    public function test_duplicate_slugs_and_duplicate_generation_are_handled_safely(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        ['business' => $bizA, 'facts' => $factsA] = $this->createReadyBusiness($userA);
        ['business' => $bizB, 'facts' => $factsB] = $this->createReadyBusiness($userB);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push($this->geminiWebsiteResponse([
                    'theme' => 'classic',
                    'sections' => [['type' => 'hero', 'heading_key' => 'business_name', 'layout' => 'centered', 'fact_ids' => [$factsA['business_name']->id]]],
                ]), 200)
                ->push($this->geminiWebsiteResponse([
                    'theme' => 'modern',
                    'sections' => [['type' => 'hero', 'heading_key' => 'business_name', 'layout' => 'centered', 'fact_ids' => [$factsB['business_name']->id]]],
                ]), 200),
        ]);

        $this->actingAs($userA)->post(route('businesses.website.generate', $bizA), ['consent' => '1']);
        $this->actingAs($userB)->post(route('businesses.website.generate', $bizB), ['consent' => '1']);

        $siteA = $bizA->website()->firstOrFail();
        $siteB = $bizB->website()->firstOrFail();

        $this->assertSame('lotus-cafe', $siteA->slug);
        $this->assertSame('lotus-cafe-2', $siteB->slug);

        // Duplicate generation on bizA redirects to existing preview without overwriting theme/sections.
        $this->actingAs($userA)
            ->post(route('businesses.website.generate', $bizA), ['consent' => '1'])
            ->assertRedirect(route('websites.preview', $siteA));

        $siteA->refresh();
        $this->assertSame(Website::THEME_CLASSIC, $siteA->theme);
        $this->assertDatabaseCount('websites', 2);
    }

    public function test_approved_image_access_is_owner_only_and_unselected_files_remain_inaccessible(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $other = User::factory()->create();
        ['business' => $business, 'facts' => $facts] = $this->createReadyBusiness($owner);

        $img1Path = UploadedFile::fake()->image('cafe-1.png', 100, 100)->store("businesses/{$business->id}/photos", 'local');
        $img2Path = UploadedFile::fake()->image('cafe-2.png', 100, 100)->store("businesses/{$business->id}/photos", 'local');
        $pdfPath = UploadedFile::fake()->createWithContent('secret.pdf', '%PDF-1.4')->store("businesses/{$business->id}/documents", 'local');

        $selectedPhoto = $business->sources()->create([
            'type' => BusinessSource::TYPE_IMAGE,
            'original_name' => 'cafe-1.png',
            'file_path' => $img1Path,
            'mime_type' => 'image/png',
            'file_size' => 100,
            'status' => BusinessSource::STATUS_PROCESSED,
        ]);

        $unselectedPhoto = $business->sources()->create([
            'type' => BusinessSource::TYPE_IMAGE,
            'original_name' => 'cafe-2.png',
            'file_path' => $img2Path,
            'mime_type' => 'image/png',
            'file_size' => 100,
            'status' => BusinessSource::STATUS_PROCESSED,
        ]);

        $pdfSource = $business->sources()->create([
            'type' => BusinessSource::TYPE_DOCUMENT,
            'original_name' => 'secret.pdf',
            'file_path' => $pdfPath,
            'mime_type' => 'application/pdf',
            'file_size' => 20,
            'status' => BusinessSource::STATUS_PROCESSED,
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(
                $this->geminiWebsiteResponse([
                    'theme' => 'modern',
                    'sections' => [
                        ['type' => 'hero', 'heading_key' => 'business_name', 'layout' => 'centered', 'fact_ids' => [$facts['business_name']->id]],
                        ['type' => 'gallery', 'heading_key' => 'gallery', 'layout' => 'cards', 'fact_ids' => []],
                    ],
                ]),
                200
            ),
        ]);

        // Cannot pass a PDF ID as selected_images
        $this->actingAs($owner)
            ->post(route('businesses.website.generate', $business), [
                'consent' => '1',
                'selected_images' => [$pdfSource->id],
            ])
            ->assertSessionHasErrors('selected_images');

        $this->actingAs($owner)
            ->post(route('businesses.website.generate', $business), [
                'consent' => '1',
                'selected_images' => [$selectedPhoto->id],
            ])
            ->assertRedirect();

        $website = Website::firstOrFail();

        $this->actingAs($owner)->get(route('websites.images.show', [$website, $selectedPhoto]))->assertStatus(200);
        $this->actingAs($other)->get(route('websites.images.show', [$website, $selectedPhoto]))->assertStatus(404);
        $this->actingAs($owner)->get(route('websites.images.show', [$website, $unselectedPhoto]))->assertStatus(404);
        $this->actingAs($owner)->get(route('websites.images.show', [$website, $pdfSource]))->assertStatus(404);
    }

    public function test_untrusted_html_is_escaped_and_outdated_draft_detection_works(): void
    {
        $user = User::factory()->create();
        ['business' => $business, 'facts' => $facts] = $this->createReadyBusiness($user, [
            ['field' => 'description', 'value' => '<script>alert("xss")</script> Authentic coffee.', 'origin' => BusinessFact::ORIGIN_USER_PROVIDED],
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(
                $this->geminiWebsiteResponse([
                    'theme' => 'professional',
                    'sections' => [
                        ['type' => 'hero', 'heading_key' => 'business_name', 'layout' => 'centered', 'fact_ids' => [$facts['business_name']->id]],
                        ['type' => 'about', 'heading_key' => 'about_us', 'layout' => 'simple', 'fact_ids' => [$facts['description']->id]],
                    ],
                ]),
                200
            ),
        ]);

        $this->actingAs($user)
            ->post(route('businesses.website.generate', $business), ['consent' => '1'])
            ->assertRedirect();

        $website = Website::firstOrFail();

        $this->actingAs($user)
            ->get(route('websites.preview', $website))
            ->assertStatus(200)
            ->assertDontSee('<script>alert("xss")</script>', false)
            ->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false)
            ->assertDontSee('Draft outdated');

        // Modifying confirmed facts invalidates freshness and triggers the outdated draft banner.
        $this->actingAs($user)->post(route('businesses.facts.manual', $business), [
            'field' => 'email',
            'value' => 'owner@lotuscafe.example',
        ]);

        $this->actingAs($user)
            ->get(route('websites.preview', $website))
            ->assertStatus(200)
            ->assertSee('Draft outdated');
    }

    public function test_facts_changing_during_generation_prevent_stale_website_save(): void
    {
        $user = User::factory()->create();
        ['business' => $business, 'facts' => $facts] = $this->createReadyBusiness($user);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => function () use ($business, $facts) {
                // Simulate facts changing mid-request while Gemini is running.
                $facts['phone']->value = '+91 90000 12345';
                $facts['phone']->save();
                $business->refresh();

                return Http::response(
                    $this->geminiWebsiteResponse([
                        'theme' => 'classic',
                        'sections' => [
                            ['type' => 'hero', 'heading_key' => 'business_name', 'layout' => 'centered', 'fact_ids' => [$facts['business_name']->id]],
                            ['type' => 'contact', 'heading_key' => 'contact_us', 'layout' => 'simple', 'fact_ids' => [$facts['phone']->id]],
                        ],
                    ]),
                    200
                );
            },
        ]);

        $this->actingAs($user)
            ->post(route('businesses.website.generate', $business), ['consent' => '1'])
            ->assertSessionHasErrors('website');

        $this->assertDatabaseCount('websites', 0);
        $this->assertDatabaseCount('website_sections', 0);
    }
}
