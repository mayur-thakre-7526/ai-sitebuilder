<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessFact;
use App\Models\BusinessSource;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteSection;
use App\Services\WebsiteEditorService;
use App\Services\WebsiteGenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebsiteEditorTest extends TestCase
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
     * @return array{
     *     business: Business,
     *     source: BusinessSource,
     *     facts: array<string, BusinessFact>,
     *     website: Website,
     *     sections: array<string, WebsiteSection>
     * }
     */
    private function createEditableWebsite(User $owner): array
    {
        $business = $owner->businesses()->create([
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
            'extracted_text' => 'Lotus Cafe Pune. Phone: +91 98765 43210. Iced Coffee Rs 120. Cold Brew Rs 160.',
            'status' => BusinessSource::STATUS_PROCESSED,
            'processed_at' => now(),
        ]);
        $source->identity_status = BusinessSource::IDENTITY_ACCEPTED;
        $source->save();

        $factDefinitions = [
            'business_name' => ['field' => 'business_name', 'value' => 'Lotus Cafe', 'origin' => BusinessFact::ORIGIN_BUSINESS_INPUT, 'source_id' => null, 'evidence' => 'Owner input'],
            'city' => ['field' => 'city', 'value' => 'Pune', 'origin' => BusinessFact::ORIGIN_BUSINESS_INPUT, 'source_id' => null, 'evidence' => 'Owner input'],
            'description' => ['field' => 'description', 'value' => 'Small neighborhood coffee roaster in Pune.', 'origin' => BusinessFact::ORIGIN_USER_PROVIDED, 'source_id' => null, 'evidence' => 'Owner input'],
            'products_1' => ['field' => 'products', 'value' => 'Iced Coffee', 'origin' => BusinessFact::ORIGIN_EXTRACTED_SOURCE, 'source_id' => $source->id, 'evidence' => 'Iced Coffee Rs 120'],
            'products_2' => ['field' => 'products', 'value' => 'Cold Brew', 'origin' => BusinessFact::ORIGIN_EXTRACTED_SOURCE, 'source_id' => $source->id, 'evidence' => 'Cold Brew Rs 160'],
            'pricing' => ['field' => 'pricing', 'value' => 'Rs 120 for Iced Coffee', 'origin' => BusinessFact::ORIGIN_EXTRACTED_SOURCE, 'source_id' => $source->id, 'evidence' => 'Iced Coffee Rs 120'],
            'phone' => ['field' => 'phone', 'value' => '+91 98765 43210', 'origin' => BusinessFact::ORIGIN_EXTRACTED_SOURCE, 'source_id' => $source->id, 'evidence' => 'Phone: +91 98765 43210'],
            'email' => ['field' => 'email', 'value' => 'hello@lotuscafe.example', 'origin' => BusinessFact::ORIGIN_USER_PROVIDED, 'source_id' => null, 'evidence' => 'Owner input'],
        ];

        $facts = [];
        foreach ($factDefinitions as $key => $row) {
            $fact = new BusinessFact([
                'business_source_id' => $row['source_id'],
                'field' => $row['field'],
                'value' => $row['value'],
                'evidence' => $row['evidence'],
                'origin' => $row['origin'],
            ]);
            $fact->business_id = $business->id;
            $fact->status = BusinessFact::STATUS_CONFIRMED;
            $fact->confirmed_at = now();
            $fact->save();
            $facts[$key] = $fact;
        }

        $dataset = app(WebsiteGenerationService::class)->prepareApprovedDataset($business);

        $website = new Website([
            'slug' => Website::generateUniqueSlug('Lotus Cafe'),
            'theme' => Website::THEME_PROFESSIONAL,
            'facts_snapshot' => $dataset['snapshot'],
            'facts_hash' => $dataset['hash'],
        ]);
        $website->business_id = $business->id;
        $website->status = Website::STATUS_DRAFT;
        $website->save();

        $hero = $website->sections()->create([
            'type' => WebsiteSection::TYPE_HERO,
            'content' => [
                'heading' => 'Lotus Cafe',
                'heading_key' => 'business_name',
                'location' => 'Pune',
                'category' => null,
                'subtitle' => null,
                'layout' => 'centered',
                'fact_ids' => [$facts['business_name']->id, $facts['city']->id],
            ],
            'sort_order' => 1,
            'is_visible' => true,
        ]);

        $products = $website->sections()->create([
            'type' => WebsiteSection::TYPE_PRODUCTS,
            'content' => [
                'heading' => 'Our Products',
                'heading_key' => 'our_products',
                'layout' => 'cards',
                'items' => [
                    ['name' => 'Iced Coffee', 'fact_ids' => [$facts['products_1']->id]],
                ],
                'fact_ids' => [$facts['products_1']->id],
            ],
            'sort_order' => 2,
            'is_visible' => true,
        ]);

        $contact = $website->sections()->create([
            'type' => WebsiteSection::TYPE_CONTACT,
            'content' => [
                'heading' => 'Contact Us',
                'heading_key' => 'contact_us',
                'phone' => '+91 98765 43210',
                'email' => null,
                'website' => null,
                'layout' => 'simple',
                'fact_ids' => [$facts['phone']->id],
            ],
            'sort_order' => 3,
            'is_visible' => true,
        ]);

        return [
            'business' => $business,
            'source' => $source,
            'facts' => $facts,
            'website' => $website,
            'sections' => [
                'hero' => $hero,
                'products' => $products,
                'contact' => $contact,
            ],
        ];
    }

    private function geminiSectionResponse(array $payload): array
    {
        return [
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode($payload),
                    ]],
                ],
            ]],
        ];
    }

    public function test_guest_and_unauthorized_user_access_and_cross_website_sections_are_blocked(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        ['website' => $ownerSite, 'sections' => $ownerSections] = $this->createEditableWebsite($owner);
        ['website' => $otherSite, 'sections' => $otherSections] = $this->createEditableWebsite($other);
        $products = $ownerSections['products'];

        // Guests redirect to login across all editor routes.
        $this->get(route('websites.edit', $ownerSite))->assertRedirect(route('login'));
        $this->patch(route('websites.theme.update', $ownerSite), ['theme' => 'classic'])->assertRedirect(route('login'));
        $this->post(route('websites.sections.store', $ownerSite), ['type' => 'about'])->assertRedirect(route('login'));
        $this->patch(route('websites.sections.update', [$ownerSite, $products]), [])->assertRedirect(route('login'));
        $this->patch(route('websites.sections.visibility', [$ownerSite, $products]), ['is_visible' => '0'])->assertRedirect(route('login'));
        $this->post(route('websites.sections.move', [$ownerSite, $products]), ['direction' => 'up'])->assertRedirect(route('login'));
        $this->post(route('websites.sections.regenerate', [$ownerSite, $products]), ['ai_consent' => '1'])->assertRedirect(route('login'));
        $this->post(route('websites.synchronize', $ownerSite))->assertRedirect(route('login'));

        // Another authenticated user gets 404 everywhere.
        $this->actingAs($other)->get(route('websites.edit', $ownerSite))->assertStatus(404);
        $this->actingAs($other)->patch(route('websites.theme.update', $ownerSite), ['theme' => 'classic'])->assertStatus(404);
        $this->actingAs($other)->post(route('websites.sections.store', $ownerSite), ['type' => 'about'])->assertStatus(404);
        $this->actingAs($other)->patch(route('websites.sections.update', [$ownerSite, $products]), [])->assertStatus(404);
        $this->actingAs($other)->patch(route('websites.sections.visibility', [$ownerSite, $products]), ['is_visible' => '0'])->assertStatus(404);
        $this->actingAs($other)->post(route('websites.sections.move', [$ownerSite, $products]), ['direction' => 'up'])->assertStatus(404);
        $this->actingAs($other)->post(route('websites.sections.regenerate', [$ownerSite, $products]), ['ai_consent' => '1'])->assertStatus(404);
        $this->actingAs($other)->post(route('websites.synchronize', $ownerSite))->assertStatus(404);

        // Cross-website section IDs are rejected with 404 even by the owner of both sites.
        $this->actingAs($owner)
            ->patch(route('websites.sections.visibility', [$ownerSite, $otherSections['products']]), ['is_visible' => '0'])
            ->assertStatus(404);
        $this->actingAs($owner)
            ->post(route('websites.sections.move', [$ownerSite, $otherSections['products']]), ['direction' => 'up'])
            ->assertStatus(404);
        $this->actingAs($owner)
            ->patch(route('websites.sections.update', [$ownerSite, $otherSections['products']]), [
                'heading_key' => 'our_products',
                'layout' => 'cards',
            ])
            ->assertStatus(404);

        $ownerSite->refresh();
        $otherSite->refresh();
        $this->assertSame(Website::THEME_PROFESSIONAL, $ownerSite->theme);
        $this->assertTrue($otherSections['products']->fresh()->is_visible);
    }

    public function test_owner_can_open_editor_edit_valid_facts_order_and_reject_invalid_fact_or_layout(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();

        ['business' => $business, 'facts' => $facts, 'website' => $website, 'sections' => $sections] = $this->createEditableWebsite($owner);
        ['facts' => $strangerFacts] = $this->createEditableWebsite($stranger);

        $pendingProduct = new BusinessFact([
            'field' => 'products',
            'value' => 'Pending Matcha',
            'origin' => BusinessFact::ORIGIN_USER_PROVIDED,
        ]);
        $pendingProduct->business_id = $business->id;
        $pendingProduct->status = BusinessFact::STATUS_PENDING;
        $pendingProduct->save();

        $rejectedProduct = new BusinessFact([
            'field' => 'products',
            'value' => 'Rejected Soda',
            'origin' => BusinessFact::ORIGIN_USER_PROVIDED,
        ]);
        $rejectedProduct->business_id = $business->id;
        $rejectedProduct->status = BusinessFact::STATUS_REJECTED;
        $rejectedProduct->save();

        $this->actingAs($owner)
            ->get(route('websites.edit', ['website' => $website, 'section' => 'products']))
            ->assertStatus(200)
            ->assertSee('Website Editor')
            ->assertSee('Lotus Cafe')
            ->assertSee('Iced Coffee')
            ->assertSee('Cold Brew')
            ->assertDontSee('Pending Matcha')
            ->assertDontSee('Rejected Soda');

        // Reject pending fact (pending candidate blocks editing until resolved), then rejected, foreign, wrong-field, and invalid layout.
        $this->actingAs($owner)
            ->patch(route('websites.sections.update', [$website, $sections['products']]), [
                'heading_key' => 'our_menu',
                'layout' => 'list',
                'fact_ids' => [$pendingProduct->id],
                'is_visible' => '1',
            ])
            ->assertSessionHasErrors('section');

        // Resolve pending fact so subsequent assertions specifically exercise fact_ids & layout checks.
        $pendingProduct->status = BusinessFact::STATUS_REJECTED;
        $pendingProduct->save();

        $this->actingAs($owner)
            ->patch(route('websites.sections.update', [$website, $sections['products']]), [
                'heading_key' => 'our_menu',
                'layout' => 'list',
                'fact_ids' => [$rejectedProduct->id],
                'is_visible' => '1',
            ])
            ->assertSessionHasErrors('fact_ids');

        $this->actingAs($owner)
            ->patch(route('websites.sections.update', [$website, $sections['products']]), [
                'heading_key' => 'our_menu',
                'layout' => 'list',
                'fact_ids' => [$strangerFacts['products_1']->id],
                'is_visible' => '1',
            ])
            ->assertSessionHasErrors('fact_ids');

        $this->actingAs($owner)
            ->patch(route('websites.sections.update', [$website, $sections['products']]), [
                'heading_key' => 'our_menu',
                'layout' => 'list',
                'fact_ids' => [$facts['phone']->id],
                'is_visible' => '1',
            ])
            ->assertSessionHasErrors('fact_ids');

        $this->actingAs($owner)
            ->patch(route('websites.sections.update', [$website, $sections['products']]), [
                'heading_key' => 'our_menu',
                'layout' => 'carousel_3d',
                'fact_ids' => [$facts['products_1']->id],
                'is_visible' => '1',
            ])
            ->assertSessionHasErrors('layout');

        // Save valid ordered product facts.

        $this->actingAs($owner)
            ->patch(route('websites.sections.update', [$website, $sections['products']]), [
                'heading_key' => 'our_menu',
                'layout' => 'list',
                'fact_ids' => [$facts['products_1']->id, $facts['products_2']->id],
                'fact_order' => [
                    $facts['products_1']->id => 2,
                    $facts['products_2']->id => 1,
                ],
                'is_visible' => '1',
            ])
            ->assertRedirect(route('websites.edit', ['website' => $website, 'section' => 'products']));

        $updatedProducts = $sections['products']->fresh();
        $this->assertSame('Our Menu', $updatedProducts->content['heading']);
        $this->assertSame('list', $updatedProducts->content['layout']);
        $this->assertSame('Cold Brew', $updatedProducts->content['items'][0]['name']);
        $this->assertSame('Iced Coffee', $updatedProducts->content['items'][1]['name']);

        $this->actingAs($owner)
            ->get(route('websites.preview', $website))
            ->assertStatus(200)
            ->assertSee('Our Menu')
            ->assertSee('Cold Brew')
            ->assertSee('Iced Coffee');
    }

    public function test_theme_switching_validation_and_content_preservation(): void
    {
        $owner = User::factory()->create();
        ['website' => $website, 'sections' => $sections] = $this->createEditableWebsite($owner);
        $beforeProducts = $sections['products']->content;

        $this->actingAs($owner)
            ->patch(route('websites.theme.update', $website), ['theme' => 'cyberpunk'])
            ->assertSessionHasErrors('theme');

        $this->assertSame(Website::THEME_PROFESSIONAL, $website->fresh()->theme);

        $this->actingAs($owner)
            ->patch(route('websites.theme.update', $website), ['theme' => Website::THEME_CLASSIC])
            ->assertRedirect();

        $website->refresh();
        $this->assertSame(Website::THEME_CLASSIC, $website->theme);
        $this->assertSame($beforeProducts, $sections['products']->fresh()->content);
        $this->assertSame('lotus-cafe', $website->slug);

        $this->actingAs($owner)
            ->get(route('websites.preview', $website))
            ->assertStatus(200)
            ->assertSee('Theme: Classic')
            ->assertSee('Iced Coffee');

        Http::assertNothingSent();
    }

    public function test_visibility_ordering_hero_protection_and_safe_navigation_links(): void
    {
        $owner = User::factory()->create();
        ['website' => $website, 'sections' => $sections] = $this->createEditableWebsite($owner);

        // Hero cannot be hidden via visibility toggle or section edit form.
        $this->actingAs($owner)
            ->patch(route('websites.sections.visibility', [$website, $sections['hero']]), ['is_visible' => '0'])
            ->assertSessionHasErrors('visibility');
        $this->actingAs($owner)
            ->patch(route('websites.sections.update', [$website, $sections['hero']]), [
                'heading_key' => 'business_name',
                'layout' => 'centered',
                'is_visible' => '0',
            ])
            ->assertSessionHasErrors('is_visible');
        $this->assertTrue($sections['hero']->fresh()->is_visible);

        // Hide products and verify preview drops #section-products link cleanly.
        $this->actingAs($owner)
            ->patch(route('websites.sections.visibility', [$website, $sections['products']]), ['is_visible' => '0'])
            ->assertRedirect();
        $this->assertFalse($sections['products']->fresh()->is_visible);

        $this->actingAs($owner)
            ->get(route('websites.preview', $website))
            ->assertStatus(200)
            ->assertDontSee('href="#section-products"', false)
            ->assertDontSee('id="section-products"', false)
            ->assertSee('href="#section-contact"', false);

        // Show products again and reorder Contact above Products.
        $this->actingAs($owner)
            ->patch(route('websites.sections.visibility', [$website, $sections['products']]), ['is_visible' => '1'])
            ->assertRedirect();
        $this->actingAs($owner)
            ->post(route('websites.sections.move', [$website, $sections['contact']]), ['direction' => 'up'])
            ->assertRedirect();

        $orderedTypes = $website->sections()->orderBy('sort_order')->pluck('type')->all();
        $this->assertSame(['hero', 'contact', 'products'], $orderedTypes);
    }

    public function test_adding_available_sections_duplicate_prevention_and_missing_facts_rejection(): void
    {
        $owner = User::factory()->create();
        ['website' => $website] = $this->createEditableWebsite($owner);

        // Cannot duplicate an existing section.
        $this->actingAs($owner)
            ->post(route('websites.sections.store', $website), ['type' => WebsiteSection::TYPE_PRODUCTS])
            ->assertSessionHasErrors('add_section');

        // Cannot add business_hours because no opening_hours confirmed fact exists.
        $this->actingAs($owner)
            ->post(route('websites.sections.store', $website), ['type' => WebsiteSection::TYPE_BUSINESS_HOURS])
            ->assertSessionHasErrors('add_section');

        // Can add pricing because confirmed pricing fact exists.
        $this->actingAs($owner)
            ->post(route('websites.sections.store', $website), ['type' => WebsiteSection::TYPE_PRICING])
            ->assertRedirect(route('websites.edit', ['website' => $website, 'section' => 'pricing']));

        $pricingSection = $website->sections()->where('type', WebsiteSection::TYPE_PRICING)->firstOrFail();
        $this->assertSame('Rs 120 for Iced Coffee', $pricingSection->content['items'][0]['label']);
    }

    public function test_gallery_photo_selection_ownership_and_revoked_access_on_removal(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $other = User::factory()->create();

        ['business' => $business, 'website' => $website] = $this->createEditableWebsite($owner);
        ['business' => $otherBusiness] = $this->createEditableWebsite($other);

        $photoPath1 = UploadedFile::fake()->image('shop-1.png', 100, 100)->store("businesses/{$business->id}/photos", 'local');
        $photoPath2 = UploadedFile::fake()->image('shop-2.png', 100, 100)->store("businesses/{$business->id}/photos", 'local');
        $pdfPath = UploadedFile::fake()->createWithContent('private.pdf', '%PDF-1.4')->store("businesses/{$business->id}/documents", 'local');
        $otherPhotoPath = UploadedFile::fake()->image('other.png', 100, 100)->store("businesses/{$otherBusiness->id}/photos", 'local');

        $photo1 = $business->sources()->create([
            'type' => BusinessSource::TYPE_IMAGE,
            'original_name' => 'shop-1.png',
            'file_path' => $photoPath1,
            'mime_type' => 'image/png',
            'file_size' => 100,
            'status' => BusinessSource::STATUS_PROCESSED,
        ]);
        $photo2 = $business->sources()->create([
            'type' => BusinessSource::TYPE_IMAGE,
            'original_name' => 'shop-2.png',
            'file_path' => $photoPath2,
            'mime_type' => 'image/png',
            'file_size' => 100,
            'status' => BusinessSource::STATUS_PROCESSED,
        ]);
        $pdfDoc = $business->sources()->create([
            'type' => BusinessSource::TYPE_DOCUMENT,
            'original_name' => 'private.pdf',
            'file_path' => $pdfPath,
            'mime_type' => 'application/pdf',
            'file_size' => 20,
            'status' => BusinessSource::STATUS_PROCESSED,
        ]);
        $otherPhoto = $otherBusiness->sources()->create([
            'type' => BusinessSource::TYPE_IMAGE,
            'original_name' => 'other.png',
            'file_path' => $otherPhotoPath,
            'mime_type' => 'image/png',
            'file_size' => 100,
            'status' => BusinessSource::STATUS_PROCESSED,
        ]);

        // Add gallery section cleanly.
        $this->actingAs($owner)
            ->post(route('websites.sections.store', $website), ['type' => WebsiteSection::TYPE_GALLERY])
            ->assertRedirect();

        $gallery = $website->sections()->where('type', WebsiteSection::TYPE_GALLERY)->firstOrFail();

        // Reject PDF or another user's photo.
        $this->actingAs($owner)
            ->patch(route('websites.sections.update', [$website, $gallery]), [
                'heading_key' => 'gallery',
                'layout' => 'cards',
                'selected_images' => [$pdfDoc->id],
                'is_visible' => '1',
            ])
            ->assertSessionHasErrors('selected_images');

        $this->actingAs($owner)
            ->patch(route('websites.sections.update', [$website, $gallery]), [
                'heading_key' => 'gallery',
                'layout' => 'cards',
                'selected_images' => [$otherPhoto->id],
                'is_visible' => '1',
            ])
            ->assertSessionHasErrors('selected_images');

        // Keep only photo1; remove photo2.
        $this->actingAs($owner)
            ->patch(route('websites.sections.update', [$website, $gallery]), [
                'heading_key' => 'gallery',
                'layout' => 'centered',
                'selected_images' => [$photo1->id],
                'is_visible' => '1',
            ])
            ->assertRedirect();

        $this->actingAs($owner)->get(route('websites.images.show', [$website, $photo1]))->assertStatus(200);
        $this->actingAs($owner)->get(route('websites.images.show', [$website, $photo2]))->assertStatus(404);
        $this->actingAs($other)->get(route('websites.images.show', [$website, $photo1]))->assertStatus(404);

        // Removing all photos automatically hides gallery and revokes photo1 access.
        $this->actingAs($owner)
            ->patch(route('websites.sections.update', [$website, $gallery]), [
                'heading_key' => 'gallery',
                'layout' => 'centered',
                'selected_images' => [],
                'is_visible' => '1',
            ])
            ->assertRedirect();

        $gallery->refresh();
        $this->assertFalse($gallery->is_visible);
        $this->assertSame([], $gallery->content['items']);
        $this->actingAs($owner)->get(route('websites.images.show', [$website, $photo1]))->assertStatus(404);
    }

    public function test_ai_regeneration_scopes_facts_updates_only_selected_section_and_handles_failures(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        ['business' => $business, 'facts' => $facts, 'website' => $website, 'sections' => $sections] = $this->createEditableWebsite($owner);
        ['facts' => $otherFacts] = $this->createEditableWebsite($other);

        $beforeHero = $sections['hero']->content;
        $beforeContact = $sections['contact']->content;
        $beforeProducts = $sections['products']->content;

        // Consent required.
        $this->actingAs($owner)
            ->post(route('websites.sections.regenerate', [$website, $sections['products']]), [
                'style_preference' => 'concise',
            ])
            ->assertSessionHasErrors('ai_consent');

        // Malformed, API failure, wrong section type, and fabricated/wrong-field fact ID preserve original section.
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['candidates' => [['content' => ['parts' => [['text' => '{broken']]]]]], 200)
                ->push(['error' => ['message' => 'Rate limited']], 429)
                ->push($this->geminiSectionResponse([
                    'type' => 'contact',
                    'heading_key' => 'contact_us',
                    'layout' => 'simple',
                    'fact_ids' => [$facts['phone']->id],
                ]), 200)
                ->push($this->geminiSectionResponse([
                    'type' => 'products',
                    'heading_key' => 'our_menu',
                    'layout' => 'list',
                    'fact_ids' => [$otherFacts['products_1']->id],
                ]), 200)
                ->push($this->geminiSectionResponse([
                    'type' => 'products',
                    'heading_key' => 'our_menu',
                    'layout' => 'list',
                    'fact_ids' => [$facts['phone']->id],
                ]), 200)
                ->push($this->geminiSectionResponse([
                    'type' => 'products',
                    'heading_key' => 'our_menu',
                    'layout' => 'list',
                    'fact_ids' => [$facts['products_1']->id, $facts['products_2']->id],
                ]), 200),
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($owner)
                ->post(route('websites.sections.regenerate', [$website, $sections['products']]), [
                    'ai_consent' => '1',
                    'style_preference' => 'concise',
                ])
                ->assertSessionHasErrors('regenerate');

            $this->assertSame($beforeProducts, $sections['products']->fresh()->content);
        }

        // Valid regeneration sends ONLY products facts, never phone/email/other sections, and updates ONLY products.
        $this->actingAs($owner)
            ->post(route('websites.sections.regenerate', [$website, $sections['products']]), [
                'ai_consent' => '1',
                'style_preference' => 'concise',
            ])
            ->assertRedirect(route('websites.edit', ['website' => $website, 'section' => 'products']));

        Http::assertSent(function ($request): bool {
            $prompt = (string) data_get($request->data(), 'contents.0.parts.0.text');

            return str_contains($prompt, 'Iced Coffee')
                && str_contains($prompt, 'Cold Brew')
                && ! str_contains($prompt, '98765 43210')
                && ! str_contains($prompt, 'hello@lotuscafe.example');
        });

        $afterProducts = $sections['products']->fresh();
        $this->assertSame('Our Menu', $afterProducts->content['heading']);
        $this->assertSame('list', $afterProducts->content['layout']);
        $this->assertCount(2, $afterProducts->content['items']);

        // Unrelated sections and metadata remain completely unchanged.
        $this->assertSame($beforeHero, $sections['hero']->fresh()->content);
        $this->assertSame($beforeContact, $sections['contact']->fresh()->content);
        $this->assertSame(1, $sections['hero']->fresh()->sort_order);
        $this->assertSame(2, $afterProducts->sort_order);
        $this->assertSame(3, $sections['contact']->fresh()->sort_order);
        $this->assertSame('lotus-cafe', $website->fresh()->slug);
        $this->assertSame(Website::THEME_PROFESSIONAL, $website->fresh()->theme);

        // Invalidated / unfinalized facts prevent regeneration.
        $business->invalidateFactConfirmation();
        $this->actingAs($owner)
            ->post(route('websites.sections.regenerate', [$website, $afterProducts]), [
                'ai_consent' => '1',
                'style_preference' => 'professional',
            ])
            ->assertSessionHasErrors('regenerate');
    }

    public function test_stale_ai_output_cannot_overwrite_newer_manual_edits(): void
    {
        $owner = User::factory()->create();
        ['facts' => $facts, 'website' => $website, 'sections' => $sections] = $this->createEditableWebsite($owner);

        $staleHash = app(WebsiteEditorService::class)->contentHash($sections['products']);

        // Simulate concurrent manual edit before submitting stale editor tab form.
        $this->actingAs($owner)
            ->patch(route('websites.sections.update', [$website, $sections['products']]), [
                'heading_key' => 'our_menu',
                'layout' => 'list',
                'fact_ids' => [$facts['products_2']->id],
                'is_visible' => '1',
            ])
            ->assertRedirect();

        Http::fake();

        $this->actingAs($owner)
            ->post(route('websites.sections.regenerate', [$website, $sections['products']]), [
                'ai_consent' => '1',
                'style_preference' => 'concise',
                'expected_section_hash' => $staleHash,
            ])
            ->assertSessionHasErrors('regenerate');

        Http::assertNothingSent();
        $this->assertSame('Cold Brew', $sections['products']->fresh()->content['items'][0]['name']);

        // Also simulate another edit occurring mid-request while Gemini is running (without passing stale expected_section_hash).
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => function () use ($sections, $facts) {
                $locked = $sections['products']->fresh();
                $content = $locked->content;
                $content['heading'] = 'Our Menu';
                $content['heading_key'] = 'our_menu';
                $locked->content = $content;
                $locked->save();

                return Http::response($this->geminiSectionResponse([
                    'type' => 'products',
                    'heading_key' => 'our_products',
                    'layout' => 'cards',
                    'fact_ids' => [$facts['products_1']->id],
                ]), 200);
            },
        ]);

        $this->actingAs($owner)
            ->post(route('websites.sections.regenerate', [$website, $sections['products']]), [
                'ai_consent' => '1',
                'style_preference' => 'detailed',
            ])
            ->assertSessionHasErrors('regenerate');

        // Newer manual heading must survive untouched.
        $this->assertSame('Our Menu', $sections['products']->fresh()->content['heading']);
    }

    public function test_outdated_draft_synchronization_and_xss_escaping(): void
    {
        $owner = User::factory()->create();
        ['business' => $business, 'facts' => $facts, 'website' => $website, 'sections' => $sections] = $this->createEditableWebsite($owner);

        // Reject old phone and add new confirmed phone (which invalidates final approval).
        $this->actingAs($owner)->post(route('businesses.facts.reject', [$business, $facts['phone']]));
        $this->actingAs($owner)->post(route('businesses.facts.manual', $business), [
            'field' => 'phone',
            'value' => '+91 90000 11111',
        ]);

        // Also replace description with XSS string and confirm it, leaving pending/unfinalized until finalized.
        $xssDesc = new BusinessFact([
            'field' => 'description',
            'value' => '<script>alert("xss")</script> Roasted daily.',
            'origin' => BusinessFact::ORIGIN_USER_PROVIDED,
        ]);
        $xssDesc->business_id = $business->id;
        $xssDesc->status = BusinessFact::STATUS_CONFIRMED;
        $xssDesc->confirmed_at = now();
        $xssDesc->save();

        // Reject old description and all products so we also verify product omission/hiding on sync.
        $facts['description']->status = BusinessFact::STATUS_REJECTED;
        $facts['description']->confirmed_at = null;
        $facts['description']->save();
        $facts['products_1']->status = BusinessFact::STATUS_REJECTED;
        $facts['products_1']->confirmed_at = null;
        $facts['products_1']->save();
        $facts['products_2']->status = BusinessFact::STATUS_REJECTED;
        $facts['products_2']->confirmed_at = null;
        $facts['products_2']->save();

        // Editor displays outdated draft warning and blocks synchronization before finalization.
        $this->actingAs($owner)
            ->get(route('websites.edit', $website))
            ->assertStatus(200)
            ->assertSee('Draft website is out of date')
            ->assertSee('Finalize Business Facts First');

        $this->actingAs($owner)
            ->post(route('websites.synchronize', $website))
            ->assertSessionHasErrors('synchronize');

        // Re-finalize confirmed facts.
        $this->actingAs($owner)
            ->post(route('businesses.facts.finalize', $business), ['final_approval' => '1'])
            ->assertRedirect();

        // Synchronize draft website.
        $this->actingAs($owner)
            ->post(route('websites.synchronize', $website))
            ->assertRedirect();

        $website->refresh();
        $contact = $sections['contact']->fresh();
        $products = $sections['products']->fresh();
        $hero = $sections['hero']->fresh();

        // Theme, slug, and layout remain preserved; old phone removed; new phone displayed; empty products auto-hidden.
        $this->assertSame(Website::THEME_PROFESSIONAL, $website->theme);
        $this->assertSame('lotus-cafe', $website->slug);
        $this->assertSame('+91 90000 11111', $contact->content['phone']);
        $this->assertSame('simple', $contact->content['layout']);
        $this->assertFalse($products->is_visible);
        $this->assertSame([], $products->content['items']);
        $this->assertTrue($hero->is_visible);

        // Add About section containing the XSS string and verify it stays escaped in editor and preview.
        $this->actingAs($owner)
            ->post(route('websites.sections.store', $website), ['type' => WebsiteSection::TYPE_ABOUT])
            ->assertRedirect();

        $this->actingAs($owner)
            ->get(route('websites.edit', ['website' => $website, 'section' => 'about']))
            ->assertStatus(200)
            ->assertDontSee('Draft website is out of date')
            ->assertDontSee('<script>alert("xss")</script>', false)
            ->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);

        $this->actingAs($owner)
            ->get(route('websites.preview', $website))
            ->assertStatus(200)
            ->assertSee('+91 90000 11111')
            ->assertDontSee('+91 98765 43210')
            ->assertDontSee('<script>alert("xss")</script>', false)
            ->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
    }
}
