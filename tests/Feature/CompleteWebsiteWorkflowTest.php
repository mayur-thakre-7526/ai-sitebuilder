<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessFact;
use App\Models\BusinessSource;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteSection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CompleteWebsiteWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config()->set('services.gemini.api_key', 'test-gemini-key');
        config()->set('services.gemini.model', 'gemini-3.1-flash-lite');
        config()->set('services.tavily.api_key', 'test-tavily-key');
    }

    public function test_complete_end_to_end_http_workflow_from_registration_to_unpublish(): void
    {
        Storage::fake('local');

        // 1. Register and authenticate via HTTP endpoints.
        $this->get(route('home'))->assertStatus(200);
        $this->post(route('register.store'), [
            'name' => 'Aarav Kulkarni',
            'email' => 'aarav@example.test',
            'password' => 'StrongPass!123',
            'password_confirmation' => 'StrongPass!123',
        ])->assertRedirect(route('dashboard'));

        $this->get(route('dashboard'))->assertStatus(200);

        // 2. Submit business details with text menu document and photo via onboarding controller.
        $txtDoc = UploadedFile::fake()->createWithContent(
            'menu.txt',
            "Deccan Spice Kitchen Pune.\nPhone: +91 98220 11122.\nProduct: Paneer Tikka.\nPrice: Rs 260 for Paneer Tikka.\nOpening Hours: 11:00 AM - 11:00 PM."
        );
        $photo = UploadedFile::fake()->image('front.png', 120, 120);

        $this->post(route('businesses.store'), [
            'name' => 'Deccan Spice Kitchen',
            'city' => 'Pune',
            'description' => 'Warm family kitchen serving North Indian plates in Pune.',
            'documents' => [$txtDoc],
            'photos' => [$photo],
        ])->assertRedirect();

        $business = Business::firstOrFail();
        $photoSource = $business->sources()->where('type', BusinessSource::TYPE_IMAGE)->firstOrFail();

        // 3. Configure single sequential stub for all Gemini + Tavily calls across research, extraction, generation, and regeneration.
        $geminiCall = 0;
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => function () use (&$geminiCall, $business, $photoSource) {
                $geminiCall++;

                if ($geminiCall === 1) {
                    return Http::response([
                        'candidates' => [[
                            'content' => [
                                'parts' => [['text' => 'Deccan Spice Kitchen Pune sign. Alternate phone +91 98220 99988.']],
                            ],
                        ]],
                    ], 200);
                }

                if ($geminiCall === 2) {
                    $txtSource = $business->sources()->where('type', BusinessSource::TYPE_DOCUMENT)->firstOrFail();
                    $matchingWeb = $business->sources()->where('url', 'https://deccanspicepune.example/')->firstOrFail();

                    return Http::response([
                        'candidates' => [[
                            'content' => [
                                'parts' => [[
                                    'text' => json_encode([
                                        'facts' => [
                                            ['source_id' => $txtSource->id, 'field' => 'phone', 'value' => '+91 98220 11122', 'evidence' => 'Phone: +91 98220 11122'],
                                            ['source_id' => $photoSource->id, 'field' => 'phone', 'value' => '+91 98220 99988', 'evidence' => 'Alternate phone +91 98220 99988'],
                                            ['source_id' => $txtSource->id, 'field' => 'products', 'value' => 'Paneer Tikka', 'evidence' => 'Product: Paneer Tikka'],
                                            ['source_id' => $txtSource->id, 'field' => 'pricing', 'value' => 'Rs 260 for Paneer Tikka', 'evidence' => 'Price: Rs 260 for Paneer Tikka'],
                                            ['source_id' => $matchingWeb->id, 'field' => 'opening_hours', 'value' => '11:00 AM - 11:00 PM', 'evidence' => '11:00 AM - 11:00 PM'],
                                        ],
                                    ]),
                                ]],
                            ],
                        ]],
                    ], 200);
                }

                $confirmedProducts = $business->facts()->where('field', 'products')->where('status', BusinessFact::STATUS_CONFIRMED)->firstOrFail();
                $confirmedPhone = $business->facts()->where('field', 'phone')->where('status', BusinessFact::STATUS_CONFIRMED)->firstOrFail();
                $confirmedName = $business->facts()->where('field', 'business_name')->where('status', BusinessFact::STATUS_CONFIRMED)->firstOrFail();

                if ($geminiCall === 3) {
                    return Http::response([
                        'candidates' => [[
                            'content' => [
                                'parts' => [[
                                    'text' => json_encode([
                                        'theme' => 'classic',
                                        'sections' => [
                                            ['type' => 'hero', 'heading_key' => 'business_name', 'layout' => 'centered', 'fact_ids' => [$confirmedName->id]],
                                            ['type' => 'products', 'heading_key' => 'our_products', 'layout' => 'cards', 'fact_ids' => [$confirmedProducts->id]],
                                            ['type' => 'gallery', 'heading_key' => 'gallery', 'layout' => 'cards', 'fact_ids' => []],
                                            ['type' => 'contact', 'heading_key' => 'contact_us', 'layout' => 'simple', 'fact_ids' => [$confirmedPhone->id]],
                                        ],
                                    ]),
                                ]],
                            ],
                        ]],
                    ], 200);
                }

                return Http::response([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'type' => 'products',
                                    'heading_key' => 'our_menu',
                                    'layout' => 'list',
                                    'fact_ids' => [$confirmedProducts->id],
                                ]),
                            ]],
                        ],
                    ]],
                ], 200);
            },
            'https://api.tavily.com/search' => Http::response([
                'results' => [
                    [
                        'url' => 'https://deccanspicepune.example/',
                        'title' => 'Deccan Spice Kitchen Pune Official',
                        'content' => 'Deccan Spice Kitchen in Pune open daily 11:00 AM - 11:00 PM.',
                    ],
                    [
                        'url' => 'https://deccanspicemumbai.example/',
                        'title' => 'Deccan Spice Kitchen Mumbai Branch',
                        'content' => 'Unrelated Mumbai branch phone +91 22 4000 1111.',
                    ],
                ],
            ], 200),
        ]);

        $this->post(route('businesses.research.start', $business), [
            'consent' => '1',
        ])->assertRedirect(route('businesses.research.show', $business));

        $this->get(route('businesses.research.show', $business))
            ->assertStatus(200)
            ->assertSee('Deccan Spice Kitchen');

        $txtSource = $business->sources()->where('type', BusinessSource::TYPE_DOCUMENT)->firstOrFail();
        $matchingWeb = $business->sources()->where('url', 'https://deccanspicepune.example/')->firstOrFail();
        $unrelatedWeb = $business->sources()->where('url', 'https://deccanspicemumbai.example/')->firstOrFail();

        // 4. Confirm Identity: accept own doc, photo, Pune result; reject unrelated Mumbai result.
        $this->post(route('businesses.identity.confirm', $business), [
            'business_name' => 'Deccan Spice Kitchen',
            'city' => 'Pune',
            'decisions' => [
                $txtSource->id => BusinessSource::IDENTITY_ACCEPTED,
                $photoSource->id => BusinessSource::IDENTITY_ACCEPTED,
                $matchingWeb->id => BusinessSource::IDENTITY_ACCEPTED,
                $unrelatedWeb->id => BusinessSource::IDENTITY_REJECTED,
            ],
        ])->assertRedirect(route('businesses.facts.show', $business));

        // 5. Extract candidate facts (returning a conflicting phone number alongside products & price).
        $this->post(route('businesses.facts.extract', $business), ['consent' => '1'])
            ->assertRedirect(route('businesses.facts.show', $business));

        // 6. Resolve conflicting phone + confirm candidate facts.
        $primaryPhone = $business->facts()->where('field', 'phone')->where('value', '+91 98220 11122')->firstOrFail();
        $this->assertSame(BusinessFact::STATUS_CONFLICTING, $primaryPhone->status);

        $this->post(route('businesses.facts.confirm', [$business, $primaryPhone]))->assertRedirect();

        foreach ($business->facts()->where('status', BusinessFact::STATUS_PENDING)->get() as $pendingFact) {
            $this->post(route('businesses.facts.confirm', [$business, $pendingFact]))->assertRedirect();
        }

        // 7. Finalize facts.
        $this->post(route('businesses.facts.finalize', $business), ['final_approval' => '1'])
            ->assertRedirect(route('businesses.facts.show', $business));

        $business->refresh();
        $this->assertTrue($business->hasConfirmedFacts());

        $confirmedProducts = $business->facts()->where('field', 'products')->where('status', BusinessFact::STATUS_CONFIRMED)->firstOrFail();
        $confirmedPhone = $business->facts()->where('field', 'phone')->where('status', BusinessFact::STATUS_CONFIRMED)->firstOrFail();
        $confirmedHours = $business->facts()->where('field', 'opening_hours')->where('status', BusinessFact::STATUS_CONFIRMED)->firstOrFail();
        $confirmedName = $business->facts()->where('field', 'business_name')->where('status', BusinessFact::STATUS_CONFIRMED)->firstOrFail();

        // 8. Generate Website with selected photo.
        $this->post(route('businesses.website.generate', $business), [
            'consent' => '1',
            'selected_images' => [$photoSource->id],
        ])->assertRedirect();

        $website = Website::firstOrFail();
        $this->get(route('websites.preview', $website))->assertStatus(200)->assertSee('Deccan Spice Kitchen');

        // 9. Edit theme & add optional business_hours section manually.
        $this->get(route('websites.edit', $website))->assertStatus(200);
        $this->patch(route('websites.theme.update', $website), ['theme' => Website::THEME_MODERN])->assertRedirect();
        $this->post(route('websites.sections.store', $website), [
            'type' => WebsiteSection::TYPE_BUSINESS_HOURS,
        ])->assertRedirect();

        // 10. Regenerate one section (products) via AI.
        $productsSection = $website->sections()->where('type', WebsiteSection::TYPE_PRODUCTS)->firstOrFail();
        $this->post(route('websites.sections.regenerate', [$website, $productsSection]), [
            'ai_consent' => '1',
            'style_preference' => 'concise',
        ])->assertRedirect();

        $this->assertSame('Our Menu', $productsSection->fresh()->content['heading']);
        $this->assertSame('11:00 AM - 11:00 PM', $confirmedHours->value);

        // 11. Publish Website cleanly (zero Gemini calls during publish).
        $this->post(route('websites.publish', $website), ['publish_consent' => '1'])->assertRedirect();

        $website->refresh();
        $this->assertSame(Website::STATUS_PUBLISHED, $website->status);
        $token = $website->published_content['images'][0]['token'];

        // 12. Open public URL & sanitized image without authentication.
        auth()->logout();
        $this->get(route('sites.show', $website->slug))
            ->assertStatus(200)
            ->assertSee('Deccan Spice Kitchen')
            ->assertSee('Our Menu')
            ->assertSee('Paneer Tikka')
            ->assertSee('+91 98220 11122')
            ->assertDontSee('Mumbai Branch');
        $this->get(route('sites.images.show', [$website->slug, $token]))->assertStatus(200);

        // 13. Edit draft after publishing without modifying live public site.
        $user = $business->user;
        $this->actingAs($user)
            ->patch(route('websites.sections.update', [$website, $productsSection]), [
                'heading_key' => 'our_products',
                'layout' => 'cards',
                'fact_ids' => [$confirmedProducts->id],
                'is_visible' => '1',
            ])
            ->assertRedirect();

        auth()->logout();
        $this->get(route('sites.show', $website->slug))->assertSee('Our Menu')->assertDontSee('Our Products');

        // 14. Republish changes.
        $this->actingAs($user)
            ->post(route('websites.publish', $website), ['publish_consent' => '1'])
            ->assertRedirect();

        auth()->logout();
        $this->get(route('sites.show', $website->slug))->assertSee('Our Products');

        // 15. Unpublish website.
        $this->actingAs($user)
            ->post(route('websites.unpublish', $website), ['unpublish_confirm' => '1'])
            ->assertRedirect();

        // 16. Confirm public route & public image return 404 while owner draft preview stays 200.
        auth()->logout();
        $this->get(route('sites.show', $website->slug))->assertStatus(404);
        $this->get(route('sites.images.show', [$website->slug, $token]))->assertStatus(404);
        $this->actingAs($user)->get(route('websites.preview', $website))->assertStatus(200);
    }

    public function test_pdf_only_business_can_confirm_identity_and_run_web_search(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $pdf = UploadedFile::fake()->createWithContent('clinic.pdf', '%PDF-1.4 Green Valley Clinic');

        // Submit PDF-only business with null name and city.
        $this->actingAs($user)->post(route('businesses.store'), [
            'documents' => [$pdf],
        ])->assertRedirect();

        $business = Business::firstOrFail();
        $this->assertNull($business->name);
        $this->assertNull($business->city);

        // Initial research run extracts PDF text and prompts cleanly for business name.
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'Green Valley Clinic Pune']]]]],
            ], 200),
            'https://api.tavily.com/search' => Http::response([
                'results' => [
                    ['url' => 'https://greenvalley.example/', 'title' => 'Green Valley Clinic Pune', 'content' => 'Clinic open 9 AM - 6 PM.'],
                ],
            ], 200),
        ]);

        $this->actingAs($user)->post(route('businesses.research.start', $business), [
            'consent' => '1',
        ])->assertSessionHas('identity_prompt');

        // Owner supplies discovered name + city directly in Research form and runs Tavily search cleanly.
        $this->actingAs($user)->post(route('businesses.research.start', $business), [
            'consent' => '1',
            'confirmed_name' => 'Green Valley Clinic',
            'confirmed_city' => 'Pune',
        ])->assertSessionHas('status');

        $business->refresh();
        $this->assertSame('Green Valley Clinic', $business->name);
        $this->assertSame('Pune', $business->city);
        $this->assertDatabaseHas('business_sources', [
            'business_id' => $business->id,
            'type' => BusinessSource::TYPE_WEB_SEARCH,
            'url' => 'https://greenvalley.example/',
        ]);
    }
}
