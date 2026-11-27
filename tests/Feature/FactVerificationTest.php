<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessFact;
use App\Models\BusinessSource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FactVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config()->set('services.gemini.api_key', 'test-gemini-key');
        config()->set('services.gemini.model', 'gemini-3.1-flash-lite');
    }

    private function createBusinessWithSource(User $user, array $businessOverrides = [], array $sourceOverrides = []): array
    {
        $business = $user->businesses()->create(array_merge([
            'name' => 'Sunrise Bakery',
            'city' => 'Pune',
        ], $businessOverrides));

        $source = $business->sources()->create(array_merge([
            'type' => BusinessSource::TYPE_WEBSITE,
            'url' => 'https://sunrisebakery.example/',
            'original_name' => 'Sunrise Bakery Pune',
            'extracted_text' => 'Sunrise Bakery in Pune. Call +91 98765 43210 or email hello@sunrise.example. Sourdough Loaf Rs 180.',
            'status' => BusinessSource::STATUS_PROCESSED,
            'processed_at' => now(),
        ], $sourceOverrides));

        return [$business, $source];
    }

    private function geminiFactsPayload(array $facts): array
    {
        return [
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode(['facts' => $facts]),
                    ]],
                ],
            ]],
        ];
    }

    public function test_guest_access_is_blocked(): void
    {
        $owner = User::factory()->create();
        [$business] = $this->createBusinessWithSource($owner);

        $this->get(route('businesses.identity.show', $business))->assertRedirect(route('login'));
        $this->post(route('businesses.identity.confirm', $business))->assertRedirect(route('login'));
        $this->get(route('businesses.facts.show', $business))->assertRedirect(route('login'));
        $this->post(route('businesses.facts.extract', $business), ['consent' => '1'])->assertRedirect(route('login'));
        $this->post(route('businesses.facts.manual', $business))->assertRedirect(route('login'));
        $this->post(route('businesses.facts.finalize', $business))->assertRedirect(route('login'));
    }

    public function test_other_users_cannot_view_or_modify_facts(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        [$business] = $this->createBusinessWithSource($owner);

        $fact = new BusinessFact([
            'field' => 'phone',
            'value' => '+91 98765 43210',
            'origin' => BusinessFact::ORIGIN_USER_PROVIDED,
        ]);
        $fact->business_id = $business->id;
        $fact->status = BusinessFact::STATUS_PENDING;
        $fact->save();

        $this->actingAs($other)->get(route('businesses.identity.show', $business))->assertStatus(404);
        $this->actingAs($other)->post(route('businesses.identity.confirm', $business))->assertStatus(404);
        $this->actingAs($other)->get(route('businesses.facts.show', $business))->assertStatus(404);
        $this->actingAs($other)->post(route('businesses.facts.extract', $business), ['consent' => '1'])->assertStatus(404);
        $this->actingAs($other)->post(route('businesses.facts.manual', $business), ['field' => 'phone', 'value' => '+91 98765 43210'])->assertStatus(404);
        $this->actingAs($other)->post(route('businesses.facts.confirm', [$business, $fact]))->assertStatus(404);
        $this->actingAs($other)->post(route('businesses.facts.reject', [$business, $fact]))->assertStatus(404);
        $this->actingAs($other)->post(route('businesses.facts.finalize', $business), ['final_approval' => '1'])->assertStatus(404);
    }

    public function test_cross_business_source_ids_are_rejected(): void
    {
        $user = User::factory()->create();
        [$businessA] = $this->createBusinessWithSource($user, ['name' => 'Shop A']);
        [, $sourceB] = $this->createBusinessWithSource($user, ['name' => 'Shop B']);

        $this->actingAs($user)
            ->post(route('businesses.identity.confirm', $businessA), [
                'business_name' => 'Shop A',
                'decisions' => [
                    $sourceB->id => BusinessSource::IDENTITY_ACCEPTED,
                ],
            ])
            ->assertStatus(404);
    }

    public function test_cross_business_fact_ids_are_rejected(): void
    {
        $user = User::factory()->create();
        [$businessA] = $this->createBusinessWithSource($user, ['name' => 'Shop A']);
        [$businessB] = $this->createBusinessWithSource($user, ['name' => 'Shop B']);

        $factB = new BusinessFact([
            'field' => 'phone',
            'value' => '+91 98765 43210',
            'origin' => BusinessFact::ORIGIN_USER_PROVIDED,
        ]);
        $factB->business_id = $businessB->id;
        $factB->status = BusinessFact::STATUS_PENDING;
        $factB->save();

        $this->actingAs($user)->post(route('businesses.facts.confirm', [$businessA, $factB]))->assertStatus(404);
        $this->actingAs($user)->post(route('businesses.facts.reject', [$businessA, $factB]))->assertStatus(404);
    }

    public function test_multiple_same_name_sources_require_explicit_identity_review(): void
    {
        $user = User::factory()->create();
        [$business, $sourceA] = $this->createBusinessWithSource($user, ['name' => 'Sunrise Bakery', 'city' => 'Pune'], [
            'type' => BusinessSource::TYPE_WEB_SEARCH,
            'url' => 'https://pune.example/sunrise',
            'original_name' => 'Sunrise Bakery Pune',
        ]);
        $sourceB = $business->sources()->create([
            'type' => BusinessSource::TYPE_WEB_SEARCH,
            'url' => 'https://delhi.example/sunrise',
            'original_name' => 'Sunrise Bakery Delhi',
            'extracted_text' => 'Sunrise Bakery in Delhi.',
            'status' => BusinessSource::STATUS_PROCESSED,
            'processed_at' => now(),
        ]);

        $this->assertSame(BusinessSource::IDENTITY_UNREVIEWED, $sourceA->identity_status);
        $this->assertSame(BusinessSource::IDENTITY_UNREVIEWED, $sourceB->identity_status);

        $this->actingAs($user)
            ->post(route('businesses.facts.extract', $business), ['consent' => '1'])
            ->assertRedirect(route('businesses.identity.show', $business));
    }

    public function test_rejected_and_unreviewed_sources_are_excluded_from_extraction(): void
    {
        $user = User::factory()->create();
        [$business, $acceptedSource] = $this->createBusinessWithSource($user, [], [
            'original_name' => 'Pune Official Site',
            'extracted_text' => 'Sunrise Bakery Pune Phone: +91 98765 43210.',
        ]);

        $rejectedSource = $business->sources()->create([
            'type' => BusinessSource::TYPE_WEB_SEARCH,
            'url' => 'https://wrong-city.example/',
            'original_name' => 'Wrong City Bakery',
            'extracted_text' => 'UNIQUE_REJECTED_MARKER Phone: +91 90000 00000',
            'status' => BusinessSource::STATUS_PROCESSED,
        ]);

        $unreviewedSource = $business->sources()->create([
            'type' => BusinessSource::TYPE_WEB_SEARCH,
            'url' => 'https://unreviewed.example/',
            'original_name' => 'Unreviewed Listing',
            'extracted_text' => 'UNIQUE_UNREVIEWED_MARKER Phone: +91 80000 00000',
            'status' => BusinessSource::STATUS_PROCESSED,
        ]);

        $this->actingAs($user)->post(route('businesses.identity.confirm', $business), [
            'business_name' => 'Sunrise Bakery',
            'decisions' => [
                $acceptedSource->id => BusinessSource::IDENTITY_ACCEPTED,
                $rejectedSource->id => BusinessSource::IDENTITY_REJECTED,
                $unreviewedSource->id => BusinessSource::IDENTITY_UNREVIEWED,
            ],
        ])->assertRedirect(route('businesses.facts.show', $business));

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(
                $this->geminiFactsPayload([
                    [
                        'field' => 'phone',
                        'value' => '+91 98765 43210',
                        'source_id' => $acceptedSource->id,
                        'evidence' => 'Phone: +91 98765 43210',
                    ],
                ]),
                200
            ),
        ]);

        $this->actingAs($user)
            ->post(route('businesses.facts.extract', $business), ['consent' => '1'])
            ->assertRedirect(route('businesses.facts.show', $business));

        Http::assertSent(function ($request): bool {
            $prompt = (string) data_get($request->data(), 'contents.0.parts.0.text');

            return str_contains($prompt, 'Pune Official Site')
                && ! str_contains($prompt, 'UNIQUE_REJECTED_MARKER')
                && ! str_contains($prompt, 'UNIQUE_UNREVIEWED_MARKER');
        });
    }

    public function test_valid_structured_gemini_response_is_saved_and_idempotent(): void
    {
        $user = User::factory()->create();
        [$business, $source] = $this->createBusinessWithSource($user);
        $source->identity_status = BusinessSource::IDENTITY_ACCEPTED;
        $source->save();
        $business->identity_confirmed_at = now();
        $business->save();

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(
                $this->geminiFactsPayload([
                    [
                        'field' => 'phone',
                        'value' => '+91 98765 43210',
                        'source_id' => $source->id,
                        'evidence' => 'Call +91 98765 43210',
                    ],
                    [
                        'field' => 'email',
                        'value' => 'hello@sunrise.example',
                        'source_id' => $source->id,
                        'evidence' => 'email hello@sunrise.example.',
                    ],
                ]),
                200
            ),
        ]);

        $this->actingAs($user)
            ->post(route('businesses.facts.extract', $business), ['consent' => '1'])
            ->assertRedirect(route('businesses.facts.show', $business));

        $firstCount = $business->facts()->count();
        $this->assertDatabaseHas('business_facts', [
            'business_id' => $business->id,
            'business_source_id' => $source->id,
            'field' => 'phone',
            'value' => '+91 98765 43210',
            'origin' => BusinessFact::ORIGIN_EXTRACTED_SOURCE,
            'status' => BusinessFact::STATUS_PENDING,
        ]);

        // Re-running extraction with the same output must not create duplicates.
        $this->actingAs($user)
            ->post(route('businesses.facts.extract', $business), ['consent' => '1'])
            ->assertRedirect(route('businesses.facts.show', $business));

        $this->assertSame($firstCount, $business->facts()->count());
    }

    public function test_malformed_json_and_failed_api_preserve_existing_data(): void
    {
        $user = User::factory()->create();
        [$business, $source] = $this->createBusinessWithSource($user);
        $source->identity_status = BusinessSource::IDENTITY_ACCEPTED;
        $source->save();
        $business->identity_confirmed_at = now();
        $business->save();

        $existing = new BusinessFact([
            'field' => 'phone',
            'value' => '+91 98765 43210',
            'origin' => BusinessFact::ORIGIN_USER_PROVIDED,
        ]);
        $existing->business_id = $business->id;
        $existing->status = BusinessFact::STATUS_CONFIRMED;
        $existing->confirmed_at = now();
        $existing->save();

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['candidates' => [['content' => ['parts' => [['text' => '{not-valid-json']]]]]], 200)
                ->push(['error' => ['message' => 'Service unavailable']], 503)
                ->push(['error' => ['message' => 'Service unavailable']], 503),
        ]);

        $this->actingAs($user)
            ->post(route('businesses.facts.extract', $business), ['consent' => '1'])
            ->assertSessionHasErrors('facts');

        $this->actingAs($user)
            ->post(route('businesses.facts.extract', $business), ['consent' => '1'])
            ->assertSessionHasErrors('facts');

        $this->assertDatabaseHas('business_facts', [
            'id' => $existing->id,
            'status' => BusinessFact::STATUS_CONFIRMED,
        ]);
    }

    public function test_unsupported_fields_fabricated_source_ids_evidence_and_values_are_rejected(): void
    {
        $user = User::factory()->create();
        [$business, $source] = $this->createBusinessWithSource($user);
        $source->identity_status = BusinessSource::IDENTITY_ACCEPTED;
        $source->save();
        $business->identity_confirmed_at = now();
        $business->save();

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(
                $this->geminiFactsPayload([
                    [
                        'field' => 'fake_ratings',
                        'value' => '4.9 stars',
                        'source_id' => $source->id,
                        'evidence' => 'Sunrise Bakery in Pune.',
                    ],
                    [
                        'field' => 'phone',
                        'value' => '+91 98765 43210',
                        'source_id' => 999999,
                        'evidence' => 'Call +91 98765 43210',
                    ],
                    [
                        'field' => 'phone',
                        'value' => '+91 98765 43210',
                        'source_id' => $source->id,
                        'evidence' => 'Completely fabricated quote not in source',
                    ],
                    [
                        'field' => 'phone',
                        'value' => '+91 99999 88888',
                        'source_id' => $source->id,
                        'evidence' => 'Call +91 98765 43210',
                    ],
                    [
                        'field' => 'pricing',
                        'value' => 'Sourdough Loaf Rs 999',
                        'source_id' => $source->id,
                        'evidence' => 'Sourdough Loaf Rs 180.',
                    ],
                ]),
                200
            ),
        ]);

        $this->actingAs($user)
            ->post(route('businesses.facts.extract', $business), ['consent' => '1'])
            ->assertRedirect(route('businesses.facts.show', $business));

        // Only business_input facts from onboarding should exist; all 5 invalid AI items rejected.
        $this->assertSame(0, $business->facts()->where('origin', BusinessFact::ORIGIN_EXTRACTED_SOURCE)->count());
    }

    public function test_empty_extraction_does_not_invent_facts(): void
    {
        $user = User::factory()->create();
        [$business, $source] = $this->createBusinessWithSource($user, ['name' => null, 'city' => null], [
            'extracted_text' => 'Minimal text with no details.',
        ]);
        $source->identity_status = BusinessSource::IDENTITY_ACCEPTED;
        $source->save();
        $business->identity_confirmed_at = now();
        $business->save();

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response($this->geminiFactsPayload([]), 200),
        ]);

        $this->actingAs($user)
            ->post(route('businesses.facts.extract', $business), ['consent' => '1'])
            ->assertRedirect(route('businesses.facts.show', $business));

        $this->assertSame(0, $business->facts()->count());
    }

    public function test_phone_and_address_conflict_detection_and_normalization(): void
    {
        $user = User::factory()->create();
        [$business, $sourceA] = $this->createBusinessWithSource($user, ['name' => 'Cafe A', 'city' => 'Pune'], [
            'extracted_text' => 'Call +91 98765 43210. Address: 12 MG Road, Pune.',
        ]);
        $sourceB = $business->sources()->create([
            'type' => BusinessSource::TYPE_DOCUMENT,
            'original_name' => 'menu.txt',
            'extracted_text' => 'Call +91-98765-43210. Address: 12 MG Rd, Pune.',
            'status' => BusinessSource::STATUS_PROCESSED,
        ]);
        $sourceB->identity_status = BusinessSource::IDENTITY_ACCEPTED;
        $sourceB->save();
        $sourceA->identity_status = BusinessSource::IDENTITY_ACCEPTED;
        $sourceA->save();
        $business->identity_confirmed_at = now();
        $business->save();

        // Equivalent phone formatting should NOT conflict; differently worded addresses MUST conflict.
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(
                $this->geminiFactsPayload([
                    ['field' => 'phone', 'value' => '+91 98765 43210', 'source_id' => $sourceA->id, 'evidence' => 'Call +91 98765 43210'],
                    ['field' => 'phone', 'value' => '+91-98765-43210', 'source_id' => $sourceB->id, 'evidence' => 'Call +91-98765-43210'],
                    ['field' => 'address', 'value' => '12 MG Road, Pune', 'source_id' => $sourceA->id, 'evidence' => 'Address: 12 MG Road, Pune'],
                    ['field' => 'address', 'value' => '12 MG Rd, Pune', 'source_id' => $sourceB->id, 'evidence' => 'Address: 12 MG Rd, Pune'],
                ]),
                200
            ),
        ]);

        $this->actingAs($user)
            ->post(route('businesses.facts.extract', $business), ['consent' => '1'])
            ->assertRedirect();

        $this->assertSame(0, $business->facts()->where('field', 'phone')->where('status', BusinessFact::STATUS_CONFLICTING)->count());
        $this->assertSame(2, $business->facts()->where('field', 'address')->where('status', BusinessFact::STATUS_CONFLICTING)->count());

        // Different phone number MUST trigger a conflict.
        $this->actingAs($user)->post(route('businesses.facts.manual', $business), [
            'field' => 'phone',
            'value' => '+91 91234 56789',
        ]);

        $this->assertSame(2, $business->facts()->where('field', 'phone')->where('status', BusinessFact::STATUS_CONFLICTING)->count());
    }

    public function test_multiple_services_are_not_conflicts_and_comparable_prices_are_flagged(): void
    {
        $user = User::factory()->create();
        [$business, $sourceA] = $this->createBusinessWithSource($user, [], [
            'extracted_text' => 'Services: Haircut, Hair Coloring. Pricing: Coffee 250ml Rs 120. Tea Rs 40.',
        ]);
        $sourceB = $business->sources()->create([
            'type' => BusinessSource::TYPE_DOCUMENT,
            'original_name' => 'menu2.txt',
            'extracted_text' => 'Pricing: Coffee 250ml Rs 150. Coffee 500ml Rs 220.',
            'status' => BusinessSource::STATUS_PROCESSED,
        ]);
        $sourceB->identity_status = BusinessSource::IDENTITY_ACCEPTED;
        $sourceB->save();
        $sourceA->identity_status = BusinessSource::IDENTITY_ACCEPTED;
        $sourceA->save();
        $business->identity_confirmed_at = now();
        $business->save();

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(
                $this->geminiFactsPayload([
                    ['field' => 'services', 'value' => 'Haircut', 'source_id' => $sourceA->id, 'evidence' => 'Services: Haircut'],
                    ['field' => 'services', 'value' => 'Hair Coloring', 'source_id' => $sourceA->id, 'evidence' => 'Hair Coloring'],
                    ['field' => 'pricing', 'value' => 'Coffee 250ml Rs 120', 'source_id' => $sourceA->id, 'evidence' => 'Coffee 250ml Rs 120'],
                    ['field' => 'pricing', 'value' => 'Tea Rs 40', 'source_id' => $sourceA->id, 'evidence' => 'Tea Rs 40'],
                    ['field' => 'pricing', 'value' => 'Coffee 250ml Rs 150', 'source_id' => $sourceB->id, 'evidence' => 'Coffee 250ml Rs 150'],
                    ['field' => 'pricing', 'value' => 'Coffee 500ml Rs 220', 'source_id' => $sourceB->id, 'evidence' => 'Coffee 500ml Rs 220'],
                ]),
                200
            ),
        ]);

        $this->actingAs($user)
            ->post(route('businesses.facts.extract', $business), ['consent' => '1'])
            ->assertRedirect();

        $this->assertSame(0, $business->facts()->where('field', 'services')->where('status', BusinessFact::STATUS_CONFLICTING)->count());
        $this->assertSame(2, $business->facts()->where('field', 'pricing')->where('status', BusinessFact::STATUS_CONFLICTING)->count());
        $this->assertSame(2, $business->facts()->where('field', 'pricing')->where('status', BusinessFact::STATUS_PENDING)->count());
    }

    public function test_conflict_resolution_manual_correction_and_invalid_manual_rejection(): void
    {
        $user = User::factory()->create();
        [$business, $source] = $this->createBusinessWithSource($user);

        $phoneA = new BusinessFact([
            'business_source_id' => $source->id,
            'field' => 'phone',
            'value' => '+91 98765 43210',
            'evidence' => 'Call +91 98765 43210',
            'origin' => BusinessFact::ORIGIN_EXTRACTED_SOURCE,
        ]);
        $phoneA->business_id = $business->id;
        $phoneA->status = BusinessFact::STATUS_CONFLICTING;
        $phoneA->save();

        $phoneB = new BusinessFact([
            'business_source_id' => $source->id,
            'field' => 'phone',
            'value' => '+91 91234 56789',
            'evidence' => 'Call +91 91234 56789',
            'origin' => BusinessFact::ORIGIN_EXTRACTED_SOURCE,
        ]);
        $phoneB->business_id = $business->id;
        $phoneB->status = BusinessFact::STATUS_CONFLICTING;
        $phoneB->save();

        $this->actingAs($user)
            ->post(route('businesses.facts.confirm', [$business, $phoneA]))
            ->assertRedirect();

        $phoneA->refresh();
        $phoneB->refresh();
        $this->assertSame(BusinessFact::STATUS_CONFIRMED, $phoneA->status);
        $this->assertSame(BusinessFact::STATUS_REJECTED, $phoneB->status);
        $this->assertDatabaseHas('business_facts', ['id' => $phoneB->id, 'evidence' => 'Call +91 91234 56789']);

        // Invalid manual values are rejected.
        $this->actingAs($user)->post(route('businesses.facts.manual', $business), ['field' => 'email', 'value' => 'not-email'])->assertSessionHasErrors('value');
        $this->actingAs($user)->post(route('businesses.facts.manual', $business), ['field' => 'website', 'value' => 'javascript:alert(1)'])->assertSessionHasErrors('value');
        $this->actingAs($user)->post(route('businesses.facts.manual', $business), ['field' => 'phone', 'value' => '123'])->assertSessionHasErrors('value');

        // Valid manual correction preserves provenance.
        $this->actingAs($user)->post(route('businesses.facts.manual', $business), [
            'field' => 'email',
            'value' => 'contact@sunrise.example',
        ])->assertRedirect();

        $this->assertDatabaseHas('business_facts', [
            'business_id' => $business->id,
            'field' => 'email',
            'value' => 'contact@sunrise.example',
            'origin' => BusinessFact::ORIGIN_USER_PROVIDED,
            'business_source_id' => null,
            'status' => BusinessFact::STATUS_CONFIRMED,
        ]);
    }

    public function test_finalization_requirements_confirmed_dataset_and_stale_invalidation(): void
    {
        $user = User::factory()->create();
        [$business] = $this->createBusinessWithSource($user, ['name' => 'Sunrise Bakery', 'city' => null]);

        // Cannot finalize before confirming identity.
        $this->actingAs($user)
            ->post(route('businesses.facts.finalize', $business), ['final_approval' => '1'])
            ->assertSessionHasErrors('finalize');

        $business->identity_confirmed_at = now();
        $business->status = Business::STATUS_IDENTITY_CONFIRMED;
        $business->save();

        // Pending fact blocks finalization.
        $pendingName = new BusinessFact([
            'field' => 'business_name',
            'value' => 'Sunrise Bakery',
            'origin' => BusinessFact::ORIGIN_BUSINESS_INPUT,
        ]);
        $pendingName->business_id = $business->id;
        $pendingName->status = BusinessFact::STATUS_PENDING;
        $pendingName->save();

        $this->actingAs($user)
            ->post(route('businesses.facts.finalize', $business), ['final_approval' => '1'])
            ->assertSessionHasErrors('finalize');

        // Confirm name; omit optional fields like opening_hours -> finalization succeeds!
        $this->actingAs($user)->post(route('businesses.facts.confirm', [$business, $pendingName]));

        $rejectedPhone = new BusinessFact([
            'field' => 'phone',
            'value' => '+91 90000 00000',
            'origin' => BusinessFact::ORIGIN_EXTRACTED_SOURCE,
        ]);
        $rejectedPhone->business_id = $business->id;
        $rejectedPhone->status = BusinessFact::STATUS_REJECTED;
        $rejectedPhone->save();

        $this->actingAs($user)
            ->post(route('businesses.facts.finalize', $business), ['final_approval' => '1'])
            ->assertRedirect(route('businesses.facts.show', $business));

        $business->refresh();
        $this->assertSame(Business::STATUS_FACTS_CONFIRMED, $business->status);
        $this->assertNotNull($business->facts_confirmed_at);

        // Only confirmed facts are eligible for website generation.
        $confirmed = $business->confirmedFacts();
        $this->assertCount(1, $confirmed);
        $this->assertSame('Sunrise Bakery', $confirmed->first()->value);

        // Adding a new manual fact invalidates stale final approval.
        $this->actingAs($user)->post(route('businesses.facts.manual', $business), [
            'field' => 'city',
            'value' => 'Pune',
        ]);

        $business->refresh();
        $this->assertNull($business->facts_confirmed_at);
        $this->assertNotSame(Business::STATUS_FACTS_CONFIRMED, $business->status);
    }

    public function test_external_ai_processing_requires_consent_and_concurrency_is_locked(): void
    {
        $user = User::factory()->create();
        [$business] = $this->createBusinessWithSource($user);
        $business->identity_confirmed_at = now();
        $business->save();

        $this->actingAs($user)
            ->post(route('businesses.facts.extract', $business))
            ->assertSessionHasErrors('consent');

        $lock = Cache::lock("business-research-{$business->id}", 60);
        $this->assertTrue($lock->get());

        try {
            $this->actingAs($user)
                ->postJson(route('businesses.facts.extract', $business), ['consent' => '1'])
                ->assertStatus(409);
        } finally {
            $lock->release();
        }
    }
}
