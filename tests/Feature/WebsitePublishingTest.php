<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessFact;
use App\Models\BusinessSource;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteSection;
use App\Services\WebsiteGenerationService;
use App\Services\WebsitePublishingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebsitePublishingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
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
    private function createDraftWebsite(User $owner, array $extraFacts = []): array
    {
        $business = $owner->businesses()->create([
            'name' => 'Sahyadri Bakery',
            'city' => 'Pune',
        ]);
        $business->identity_confirmed_at = now();
        $business->facts_confirmed_at = now();
        $business->status = Business::STATUS_FACTS_CONFIRMED;
        $business->save();

        $source = $business->sources()->create([
            'type' => BusinessSource::TYPE_WEBSITE,
            'url' => 'https://sahyadribakery.example/',
            'original_name' => 'Sahyadri Bakery Pune',
            'extracted_text' => 'PRIVATE_EVIDENCE_EXCERPT Sahyadri Bakery Pune. Phone: +91 98220 12345. Sourdough Loaf Rs 180.',
            'status' => BusinessSource::STATUS_PROCESSED,
            'processed_at' => now(),
        ]);
        $source->identity_status = BusinessSource::IDENTITY_ACCEPTED;
        $source->save();

        $definitions = array_merge([
            'business_name' => ['field' => 'business_name', 'value' => 'Sahyadri Bakery', 'origin' => BusinessFact::ORIGIN_BUSINESS_INPUT, 'source_id' => null, 'evidence' => 'Owner input'],
            'city' => ['field' => 'city', 'value' => 'Pune', 'origin' => BusinessFact::ORIGIN_BUSINESS_INPUT, 'source_id' => null, 'evidence' => 'Owner input'],
            'description' => ['field' => 'description', 'value' => 'Artisan sourdough and pastries baked fresh daily.', 'origin' => BusinessFact::ORIGIN_USER_PROVIDED, 'source_id' => null, 'evidence' => 'Owner input'],
            'products' => ['field' => 'products', 'value' => 'Sourdough Loaf', 'origin' => BusinessFact::ORIGIN_EXTRACTED_SOURCE, 'source_id' => $source->id, 'evidence' => 'Sourdough Loaf Rs 180'],
            'pricing' => ['field' => 'pricing', 'value' => 'Rs 180 for Sourdough Loaf', 'origin' => BusinessFact::ORIGIN_EXTRACTED_SOURCE, 'source_id' => $source->id, 'evidence' => 'Sourdough Loaf Rs 180'],
            'phone' => ['field' => 'phone', 'value' => '+91 98220 12345', 'origin' => BusinessFact::ORIGIN_EXTRACTED_SOURCE, 'source_id' => $source->id, 'evidence' => 'Phone: +91 98220 12345'],
        ], $extraFacts);

        $facts = [];
        foreach ($definitions as $key => $row) {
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
            'slug' => Website::generateUniqueSlug('Sahyadri Bakery'),
            'theme' => Website::THEME_CLASSIC,
            'facts_snapshot' => $dataset['snapshot'],
            'facts_hash' => $dataset['hash'],
        ]);
        $website->business_id = $business->id;
        $website->status = Website::STATUS_DRAFT;
        $website->save();

        $hero = $website->sections()->create([
            'type' => WebsiteSection::TYPE_HERO,
            'content' => [
                'heading' => 'Sahyadri Bakery',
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

        $about = $website->sections()->create([
            'type' => WebsiteSection::TYPE_ABOUT,
            'content' => [
                'heading' => 'About Us',
                'heading_key' => 'about_us',
                'category' => null,
                'paragraphs' => [$facts['description']->value],
                'layout' => 'simple',
                'fact_ids' => [$facts['description']->id],
            ],
            'sort_order' => 2,
            'is_visible' => true,
        ]);

        $products = $website->sections()->create([
            'type' => WebsiteSection::TYPE_PRODUCTS,
            'content' => [
                'heading' => 'Our Products',
                'heading_key' => 'our_products',
                'layout' => 'cards',
                'items' => [
                    ['name' => 'Sourdough Loaf', 'fact_ids' => [$facts['products']->id]],
                ],
                'fact_ids' => [$facts['products']->id],
            ],
            'sort_order' => 3,
            'is_visible' => true,
        ]);

        $contact = $website->sections()->create([
            'type' => WebsiteSection::TYPE_CONTACT,
            'content' => [
                'heading' => 'Contact Us',
                'heading_key' => 'contact_us',
                'phone' => '+91 98220 12345',
                'email' => null,
                'website' => null,
                'layout' => 'simple',
                'fact_ids' => [$facts['phone']->id],
            ],
            'sort_order' => 4,
            'is_visible' => true,
        ]);

        return [
            'business' => $business,
            'source' => $source,
            'facts' => $facts,
            'website' => $website,
            'sections' => [
                'hero' => $hero,
                'about' => $about,
                'products' => $products,
                'contact' => $contact,
            ],
        ];
    }

    public function test_authorization_consent_and_prerequisite_validation_for_publishing(): void
    {
        $owner = User::factory()->create(['email' => 'owner-private@example.com']);
        $other = User::factory()->create();

        ['business' => $business, 'website' => $website, 'sections' => $sections] = $this->createDraftWebsite($owner);

        // Guests & other users cannot publish or unpublish; drafts return 404 publicly.
        $this->post(route('websites.publish', $website), ['publish_consent' => '1'])->assertRedirect(route('login'));
        $this->post(route('websites.unpublish', $website), ['unpublish_confirm' => '1'])->assertRedirect(route('login'));
        $this->get(route('sites.show', $website->slug))->assertStatus(404);
        $this->get(route('sites.show', 'does-not-exist-slug'))->assertStatus(404);

        $this->actingAs($other)
            ->post(route('websites.publish', $website), ['publish_consent' => '1'])
            ->assertStatus(404);
        $this->actingAs($other)
            ->post(route('websites.unpublish', $website), ['unpublish_confirm' => '1'])
            ->assertStatus(404);

        // Explicit publish confirmation required.
        $this->actingAs($owner)
            ->post(route('websites.publish', $website))
            ->assertSessionHasErrors('publish_consent');

        // Unfinalized / outdated facts prevent publishing.
        $business->invalidateFactConfirmation();
        $this->actingAs($owner)
            ->post(route('websites.publish', $website), ['publish_consent' => '1'])
            ->assertSessionHasErrors('publish');

        // Re-finalize after adding a new manual fact so business is finalized, yet website draft is outdated until synchronized.
        $this->actingAs($owner)->post(route('businesses.facts.manual', $business), [
            'field' => 'email',
            'value' => 'public-bakery@example.com',
        ]);
        $this->actingAs($owner)->post(route('businesses.facts.finalize', $business), ['final_approval' => '1']);

        $this->actingAs($owner)
            ->post(route('websites.publish', $website), ['publish_consent' => '1'])
            ->assertSessionHasErrors('publish');

        // Synchronize draft so facts_hash aligns again.
        $this->actingAs($owner)->post(route('websites.synchronize', $website))->assertRedirect();

        // Tampered section JSON (mismatched content vs confirmed fact ID) is rejected cleanly.
        $tamperedProducts = $sections['products']->fresh();
        $badContent = $tamperedProducts->content;
        $badContent['items'][0]['name'] = 'Tampered Invented Cake';
        $tamperedProducts->content = $badContent;
        $tamperedProducts->save();

        $this->actingAs($owner)
            ->post(route('websites.publish', $website), ['publish_consent' => '1'])
            ->assertSessionHasErrors('publish');

        $this->assertSame(Website::STATUS_DRAFT, $website->fresh()->status);
        $this->assertNull($website->fresh()->published_content);
        Http::assertNothingSent();
    }

    public function test_valid_publication_republish_hidden_sections_and_draft_isolation(): void
    {
        $owner = User::factory()->create(['email' => 'owner-account-secret@example.com']);

        ['business' => $business, 'facts' => $facts, 'website' => $website, 'sections' => $sections] = $this->createDraftWebsite($owner);

        // Hide contact section before publishing; add a rejected fact that must never appear publicly.
        $rejectedFact = new BusinessFact([
            'field' => 'email',
            'value' => 'rejected-secret@example.com',
            'origin' => BusinessFact::ORIGIN_USER_PROVIDED,
        ]);
        $rejectedFact->business_id = $business->id;
        $rejectedFact->status = BusinessFact::STATUS_REJECTED;
        $rejectedFact->save();

        $sections['contact']->is_visible = false;
        $sections['contact']->save();

        // Publish website cleanly without calling Gemini.
        $this->actingAs($owner)
            ->post(route('websites.publish', $website), ['publish_consent' => '1'])
            ->assertRedirect();

        $website->refresh();
        $this->assertSame(Website::STATUS_PUBLISHED, $website->status);
        $this->assertNotNull($website->published_at);
        $this->assertIsArray($website->published_content);
        $this->assertSame(Website::THEME_CLASSIC, $website->published_content['theme']);
        $this->assertSame('Sahyadri Bakery', $website->published_content['business_name']);
        $this->assertFalse(app(WebsitePublishingService::class)->hasUnpublishedChanges($website));

        // Snapshot strips internal IDs and excludes hidden sections.
        $snapshotJson = json_encode($website->published_content);
        $this->assertIsString($snapshotJson);
        $this->assertStringNotContainsString('fact_ids', $snapshotJson);
        $this->assertStringNotContainsString('98220 12345', $snapshotJson);

        // Unauthenticated guest sees published site with SEO metadata, and zero admin/private leaks.
        auth()->logout();
        $publicResponse = $this->get(route('sites.show', $website->slug));
        $publicResponse->assertStatus(200)
            ->assertHeader('Cache-Control', 'must-revalidate, no-cache, no-store, private')
            ->assertSee('<title>Sahyadri Bakery</title>', false)
            ->assertSee('Artisan sourdough and pastries baked fresh daily.')
            ->assertSee('Sourdough Loaf')
            ->assertDontSee('98220 12345')
            ->assertDontSee('href="#section-contact"', false)
            ->assertDontSee('PRIVATE_EVIDENCE_EXCERPT')
            ->assertDontSee('rejected-secret@example.com')
            ->assertDontSee('owner-account-secret@example.com')
            ->assertDontSee('Edit Website')
            ->assertDontSee('Website Preview')
            ->assertDontSee('Review Business Facts');

        // Draft edits after publishing stay isolated from public site and flag unpublished changes.
        $this->actingAs($owner)
            ->patch(route('websites.theme.update', $website), ['theme' => Website::THEME_MODERN])
            ->assertRedirect();
        $this->actingAs($owner)
            ->patch(route('websites.sections.visibility', [$website, $sections['contact']]), ['is_visible' => '1'])
            ->assertRedirect();
        $this->actingAs($owner)
            ->patch(route('websites.sections.update', [$website, $sections['products']]), [
                'heading_key' => 'our_menu',
                'layout' => 'list',
                'fact_ids' => [$facts['products']->id],
                'is_visible' => '1',
            ])
            ->assertRedirect();

        $website->refresh();
        $this->assertTrue(app(WebsitePublishingService::class)->hasUnpublishedChanges($website));

        auth()->logout();
        $this->get(route('sites.show', $website->slug))
            ->assertStatus(200)
            ->assertSee('Our Products')
            ->assertDontSee('Our Menu')
            ->assertDontSee('98220 12345');

        // If a republish fails (e.g. due to unfinalized change), previous live snapshot remains intact.
        $business->invalidateFactConfirmation();
        $this->actingAs($owner)
            ->post(route('websites.publish', $website), ['publish_consent' => '1'])
            ->assertSessionHasErrors('publish');

        auth()->logout();
        $this->get(route('sites.show', $website->slug))
            ->assertStatus(200)
            ->assertSee('Our Products');

        // Re-finalize & republish updates live snapshot on the exact same slug without creating duplicate rows.
        $this->actingAs($owner)->post(route('businesses.facts.finalize', $business), ['final_approval' => '1']);
        $originalSlug = $website->slug;

        $this->actingAs($owner)
            ->post(route('websites.publish', $website), ['publish_consent' => '1'])
            ->assertRedirect();

        $website->refresh();
        $this->assertSame($originalSlug, $website->slug);
        $this->assertDatabaseCount('websites', 1);
        $this->assertSame(Website::THEME_MODERN, $website->published_content['theme']);
        $this->assertFalse(app(WebsitePublishingService::class)->hasUnpublishedChanges($website));

        auth()->logout();
        $this->get(route('sites.show', $website->slug))
            ->assertStatus(200)
            ->assertSee('Our Menu')
            ->assertSee('+91 98220 12345');

        Http::assertNothingSent();
    }

    public function test_public_image_security_republishing_token_rotation_and_unpublish_cleanup(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $other = User::factory()->create();

        ['business' => $business, 'website' => $website] = $this->createDraftWebsite($owner);
        ['business' => $otherBusiness] = $this->createDraftWebsite($other);

        $img1Path = UploadedFile::fake()->image('loaf-1.png', 120, 120)->store("businesses/{$business->id}/photos", 'local');
        $img2Path = UploadedFile::fake()->image('loaf-2.png', 120, 120)->store("businesses/{$business->id}/photos", 'local');
        $pdfPath = UploadedFile::fake()->createWithContent('menu.pdf', '%PDF-1.4')->store("businesses/{$business->id}/documents", 'local');
        $otherImgPath = UploadedFile::fake()->image('other.png', 120, 120)->store("businesses/{$otherBusiness->id}/photos", 'local');

        $photo1 = $business->sources()->create([
            'type' => BusinessSource::TYPE_IMAGE,
            'original_name' => 'loaf-1.png',
            'file_path' => $img1Path,
            'mime_type' => 'image/png',
            'file_size' => 256,
            'status' => BusinessSource::STATUS_PROCESSED,
        ]);
        $photo2 = $business->sources()->create([
            'type' => BusinessSource::TYPE_IMAGE,
            'original_name' => 'loaf-2.png',
            'file_path' => $img2Path,
            'mime_type' => 'image/png',
            'file_size' => 256,
            'status' => BusinessSource::STATUS_PROCESSED,
        ]);
        $pdfDoc = $business->sources()->create([
            'type' => BusinessSource::TYPE_DOCUMENT,
            'original_name' => 'menu.pdf',
            'file_path' => $pdfPath,
            'mime_type' => 'application/pdf',
            'file_size' => 100,
            'status' => BusinessSource::STATUS_PROCESSED,
        ]);
        $otherPhoto = $otherBusiness->sources()->create([
            'type' => BusinessSource::TYPE_IMAGE,
            'original_name' => 'other.png',
            'file_path' => $otherImgPath,
            'mime_type' => 'image/png',
            'file_size' => 256,
            'status' => BusinessSource::STATUS_PROCESSED,
        ]);

        // Add gallery with ONLY photo1 (leaving photo2 unselected).
        $this->actingAs($owner)->post(route('websites.sections.store', $website), ['type' => WebsiteSection::TYPE_GALLERY]);
        $gallery = $website->sections()->where('type', WebsiteSection::TYPE_GALLERY)->firstOrFail();

        $this->actingAs($owner)->patch(route('websites.sections.update', [$website, $gallery]), [
            'heading_key' => 'gallery',
            'layout' => 'cards',
            'selected_images' => [$photo1->id],
            'is_visible' => '1',
        ]);

        // Also inject a tampered gallery with cross-business photo and confirm publish rejects it cleanly.
        $badGallery = $gallery->fresh();
        $badGalleryContent = $badGallery->content;
        $badGalleryContent['items'] = [['source_id' => $otherPhoto->id, 'alt' => 'Other'], ['source_id' => $pdfDoc->id, 'alt' => 'PDF']];
        $badGallery->content = $badGalleryContent;
        $badGallery->save();

        $this->actingAs($owner)
            ->post(route('websites.publish', $website), ['publish_consent' => '1'])
            ->assertSessionHasErrors('publish');

        // Restore valid photo1 in gallery and publish.
        $this->actingAs($owner)->patch(route('websites.sections.update', [$website, $gallery]), [
            'heading_key' => 'gallery',
            'layout' => 'cards',
            'selected_images' => [$photo1->id],
            'is_visible' => '1',
        ])->assertRedirect();

        $this->actingAs($owner)
            ->post(route('websites.publish', $website), ['publish_consent' => '1'])
            ->assertRedirect();

        $website->refresh();
        $firstToken = $website->published_content['images'][0]['token'];
        $firstExt = $website->published_content['images'][0]['ext'];
        $firstCopyPath = WebsitePublishingService::publicImageStoragePath($website->id, $firstToken, $firstExt);
        $this->assertNotNull($firstCopyPath);
        Storage::disk('local')->assertExists($firstCopyPath);

        // Guest can access published image token, gets nosniff header; invalid/unselected/traversal routes return 404.
        auth()->logout();
        $this->get(route('sites.images.show', [$website->slug, $firstToken]))
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get('/sites/'.$website->slug.'/images/'.str_repeat('b', 32))->assertStatus(404);
        $this->get('/sites/'.$website->slug.'/images/'.$photo2->id)->assertStatus(404);
        $this->get('/sites/'.$website->slug.'/images/'.$pdfDoc->id)->assertStatus(404);
        $this->get('/sites/'.$website->slug.'/images/../secret')->assertStatus(404);

        // Swap draft gallery from photo1 to photo2: BEFORE republishing, firstToken remains live!
        $this->actingAs($owner)->patch(route('websites.sections.update', [$website, $gallery]), [
            'heading_key' => 'gallery',
            'layout' => 'cards',
            'selected_images' => [$photo2->id],
            'is_visible' => '1',
        ])->assertRedirect();

        auth()->logout();
        $this->get(route('sites.images.show', [$website->slug, $firstToken]))->assertStatus(200);

        // Republish -> photo2 receives new token; old firstToken is revoked & deleted cleanly!
        $this->actingAs($owner)
            ->post(route('websites.publish', $website), ['publish_consent' => '1'])
            ->assertRedirect();

        $website->refresh();
        $secondToken = $website->published_content['images'][0]['token'];
        $this->assertNotSame($firstToken, $secondToken);
        Storage::disk('local')->assertMissing($firstCopyPath);

        auth()->logout();
        $this->get(route('sites.images.show', [$website->slug, $firstToken]))->assertStatus(404);
        $this->get(route('sites.images.show', [$website->slug, $secondToken]))->assertStatus(200);

        // Unpublish requires confirmation, clears snapshot & images, preserves draft & slug, allows republish!
        $this->actingAs($owner)
            ->post(route('websites.unpublish', $website), [])
            ->assertSessionHasErrors('unpublish_confirm');

        $this->actingAs($owner)
            ->post(route('websites.unpublish', $website), ['unpublish_confirm' => '1'])
            ->assertRedirect();

        $website->refresh();
        $this->assertSame(Website::STATUS_DRAFT, $website->status);
        $this->assertNull($website->published_content);
        $this->assertNull($website->published_at);
        $this->assertGreaterThanOrEqual(4, $website->sections()->count());

        auth()->logout();
        $this->get(route('sites.show', $website->slug))->assertStatus(404);
        $this->get(route('sites.images.show', [$website->slug, $secondToken]))->assertStatus(404);

        // Draft preview stays available for owner and republishing restores public access on the same slug.
        $this->actingAs($owner)->get(route('websites.preview', $website))->assertStatus(200);
        $this->actingAs($owner)->post(route('websites.publish', $website), ['publish_consent' => '1'])->assertRedirect();
        auth()->logout();
        $this->get(route('sites.show', $website->slug))->assertStatus(200);
    }

    public function test_concurrent_change_rejection_and_xss_escaping_on_public_snapshot(): void
    {
        $owner = User::factory()->create();
        ['business' => $business, 'facts' => $facts, 'website' => $website, 'sections' => $sections] = $this->createDraftWebsite($owner);

        // Update description with untrusted HTML payload and synchronize cleanly.
        $facts['description']->value = '<script>alert("xss")</script> Authentic sourdough.';
        $facts['description']->save();

        $this->actingAs($owner)->post(route('businesses.facts.finalize', $business), ['final_approval' => '1']);
        $this->actingAs($owner)->post(route('websites.synchronize', $website))->assertRedirect();

        $this->actingAs($owner)
            ->post(route('websites.publish', $website), ['publish_consent' => '1'])
            ->assertRedirect();

        auth()->logout();
        $this->get(route('sites.show', $website->slug))
            ->assertStatus(200)
            ->assertDontSee('<script>alert("xss")</script>', false)
            ->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);

        // Simulate concurrent invalidation (facts invalidated mid-lifecycle) blocking subsequent publish.
        $business->invalidateFactConfirmation();
        $result = app(WebsitePublishingService::class)->publish($website->fresh());
        $this->assertFalse($result['ok']);
        Http::assertNothingSent();
    }
}
