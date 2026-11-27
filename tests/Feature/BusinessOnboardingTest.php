<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessSource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BusinessOnboardingTest extends TestCase
{
    use RefreshDatabase;

    private function fakePdf(string $filename = 'brochure.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $filename,
            "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n"
        );
    }

    public function test_guest_cannot_access_business_creation(): void
    {
        $this->get(route('businesses.create'))
            ->assertRedirect(route('login'));
    }

    public function test_guest_cannot_submit_business_data(): void
    {
        $this->post(route('businesses.store'), [
            'name' => 'Test Bakery',
        ])->assertRedirect(route('login'));

        $this->assertDatabaseCount('businesses', 0);
    }

    public function test_guest_cannot_view_business_details(): void
    {
        $user = User::factory()->create();
        $business = $user->businesses()->create([
            'name' => 'Private Studio',
        ]);

        $this->get(route('businesses.show', $business))
            ->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_open_creation_form(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('businesses.create'))
            ->assertStatus(200)
            ->assertSee('Tell us about your business')
            ->assertSee('Save Business');
    }

    public function test_user_can_create_a_business_with_name_and_city(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('businesses.store'), [
            'name' => 'Sunrise Bakery',
            'city' => 'Pune',
        ]);

        $business = Business::firstOrFail();

        $response->assertRedirect(route('businesses.show', $business));
        $this->assertSame($user->id, $business->user_id);
        $this->assertSame('Sunrise Bakery', $business->name);
        $this->assertSame('Pune', $business->city);
        $this->assertSame(Business::STATUS_DRAFT, $business->status);
    }

    public function test_user_can_create_a_business_using_only_a_url(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('businesses.store'), [
            'social_links' => ['https://instagram.com/sunrisebakery'],
        ]);

        $business = Business::firstOrFail();

        $response->assertRedirect(route('businesses.show', $business));
        $this->assertNull($business->name);
        $this->assertNull($business->city);
        $this->assertDatabaseHas('business_sources', [
            'business_id' => $business->id,
            'type' => BusinessSource::TYPE_SOCIAL_MEDIA,
            'url' => 'https://instagram.com/sunrisebakery',
            'status' => BusinessSource::STATUS_PENDING,
        ]);
    }

    public function test_user_can_create_a_business_using_only_a_pdf(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('businesses.store'), [
            'documents' => [$this->fakePdf('price-list.pdf')],
        ]);

        $business = Business::firstOrFail();

        $response->assertRedirect(route('businesses.show', $business));
        $source = BusinessSource::firstOrFail();
        $this->assertSame(BusinessSource::TYPE_DOCUMENT, $source->type);
        $this->assertSame('price-list.pdf', $source->original_name);
        Storage::disk('local')->assertExists($source->file_path);
    }

    public function test_user_can_create_a_business_using_only_a_photo(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('businesses.store'), [
            'photos' => [UploadedFile::fake()->image('shopfront.jpg', 200, 200)],
        ]);

        $business = Business::firstOrFail();

        $response->assertRedirect(route('businesses.show', $business));
        $source = BusinessSource::firstOrFail();
        $this->assertSame(BusinessSource::TYPE_IMAGE, $source->type);
        $this->assertSame('shopfront.jpg', $source->original_name);
        Storage::disk('local')->assertExists($source->file_path);
    }

    public function test_empty_submission_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('businesses.create'))
            ->post(route('businesses.store'), [])
            ->assertRedirect(route('businesses.create'))
            ->assertSessionHasErrors('business');

        $this->assertDatabaseCount('businesses', 0);
    }

    public function test_whitespace_only_submission_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('businesses.create'))
            ->post(route('businesses.store'), [
                'name' => '   ',
                'city' => "\t\n",
                'description' => '   ',
                'website_url' => '   ',
                'google_business_url' => ' ',
                'social_links' => ['  ', ''],
            ])
            ->assertRedirect(route('businesses.create'))
            ->assertSessionHasErrors('business');

        $this->assertDatabaseCount('businesses', 0);
    }

    public function test_invalid_urls_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('businesses.create'))
            ->post(route('businesses.store'), [
                'website_url' => 'not-a-valid-url',
                'google_business_url' => 'also invalid',
                'social_links' => ['invalid-social-link'],
            ])
            ->assertRedirect(route('businesses.create'))
            ->assertSessionHasErrors(['website_url', 'google_business_url', 'social_links.0']);

        $this->assertDatabaseCount('businesses', 0);
    }

    public function test_unsupported_url_schemes_are_rejected(): void
    {
        $user = User::factory()->create();

        foreach (['javascript:alert(1)', 'file:///etc/passwd', 'data:text/html,<h1>hi</h1>', 'ftp://example.com'] as $badUrl) {
            $this->actingAs($user)
                ->from(route('businesses.create'))
                ->post(route('businesses.store'), [
                    'website_url' => $badUrl,
                ])
                ->assertRedirect(route('businesses.create'))
                ->assertSessionHasErrors('website_url');
        }

        $this->assertDatabaseCount('businesses', 0);
    }

    public function test_duplicate_urls_are_handled_correctly(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('businesses.store'), [
            'website_url' => 'https://example.com',
            'social_links' => [
                'https://example.com',
                'https://instagram.com/example',
                'https://INSTAGRAM.COM/example',
                '',
            ],
        ])->assertRedirect();

        $business = Business::firstOrFail();

        $this->assertSame(2, $business->sources()->count());
        $this->assertDatabaseHas('business_sources', [
            'business_id' => $business->id,
            'type' => BusinessSource::TYPE_WEBSITE,
            'url' => 'https://example.com',
        ]);
        $this->assertDatabaseHas('business_sources', [
            'business_id' => $business->id,
            'type' => BusinessSource::TYPE_SOCIAL_MEDIA,
            'url' => 'https://instagram.com/example',
        ]);
    }

    public function test_multiple_source_records_are_stored(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('businesses.store'), [
            'name' => 'Apex Dental',
            'city' => 'Mumbai',
            'description' => 'General and cosmetic dental services.',
            'website_url' => 'https://apexdental.example.com',
            'google_business_url' => 'https://maps.google.com/?q=apex+dental',
            'social_links' => [
                'https://facebook.com/apexdental',
                'https://instagram.com/apexdental',
            ],
            'documents' => [
                $this->fakePdf('services.pdf'),
                UploadedFile::fake()->createWithContent('prices.csv', "Service,Fee\nCheckup,500\n"),
            ],
            'photos' => [
                UploadedFile::fake()->image('clinic.png', 150, 150),
            ],
        ])->assertRedirect();

        $business = Business::firstOrFail();

        $this->assertSame(7, $business->sources()->count());
        $this->assertSame(
            7,
            $business->sources()->where('status', BusinessSource::STATUS_PENDING)->count()
        );
    }

    public function test_valid_pdf_upload_is_accepted_and_stored(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('businesses.store'), [
            'documents' => [$this->fakePdf('menu.pdf')],
        ])->assertRedirect();

        $source = BusinessSource::firstOrFail();

        $this->assertSame('application/pdf', $source->mime_type);
        $this->assertGreaterThan(0, $source->file_size);
        $this->assertStringStartsWith("businesses/{$source->business_id}/documents/", $source->file_path);
        $this->assertNotSame('menu.pdf', basename($source->file_path));
        Storage::disk('local')->assertExists($source->file_path);
    }

    public function test_valid_photo_upload_is_accepted_and_stored(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('businesses.store'), [
            'photos' => [UploadedFile::fake()->image('interior.png', 120, 120)],
        ])->assertRedirect();

        $source = BusinessSource::firstOrFail();

        $this->assertSame('image/png', $source->mime_type);
        $this->assertStringStartsWith("businesses/{$source->business_id}/photos/", $source->file_path);
        Storage::disk('local')->assertExists($source->file_path);
    }

    public function test_unsupported_file_types_are_rejected(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $unsupportedFiles = [
            ['field' => 'documents', 'file' => UploadedFile::fake()->createWithContent('shell.php', "<?php echo 'hack'; ?>")],
            ['field' => 'documents', 'file' => UploadedFile::fake()->createWithContent('disguised.pdf', "<?php echo 'hack'; ?>")],
            ['field' => 'documents', 'file' => UploadedFile::fake()->createWithContent('page.html', '<html><body>hi</body></html>')],
            ['field' => 'photos', 'file' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>')],
        ];

        foreach ($unsupportedFiles as $case) {
            $this->actingAs($user)
                ->from(route('businesses.create'))
                ->post(route('businesses.store'), [
                    $case['field'] => [$case['file']],
                ])
                ->assertRedirect(route('businesses.create'))
                ->assertSessionHasErrors("{$case['field']}.0");
        }

        $this->assertDatabaseCount('businesses', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_oversized_files_are_rejected(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('businesses.create'))
            ->post(route('businesses.store'), [
                'documents' => [UploadedFile::fake()->create('huge.pdf', 10241, 'application/pdf')],
            ])
            ->assertRedirect(route('businesses.create'))
            ->assertSessionHasErrors('documents.0');

        $this->actingAs($user)
            ->from(route('businesses.create'))
            ->post(route('businesses.store'), [
                'photos' => [UploadedFile::fake()->create('huge.jpg', 5121, 'image/jpeg')],
            ])
            ->assertRedirect(route('businesses.create'))
            ->assertSessionHasErrors('photos.0');

        $this->assertDatabaseCount('businesses', 0);
    }

    public function test_combined_upload_size_limits_are_enforced(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $nineMbPdf = "%PDF-1.4\n".str_repeat('A', 9 * 1024 * 1024);

        $this->actingAs($user)
            ->from(route('businesses.create'))
            ->post(route('businesses.store'), [
                'documents' => [
                    UploadedFile::fake()->createWithContent('part1.pdf', $nineMbPdf),
                    UploadedFile::fake()->createWithContent('part2.pdf', $nineMbPdf),
                    UploadedFile::fake()->createWithContent('part3.pdf', $nineMbPdf),
                ],
            ])
            ->assertRedirect(route('businesses.create'))
            ->assertSessionHasErrors('documents');

        $this->assertDatabaseCount('businesses', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_business_belongs_to_the_authenticated_user_and_ignores_spoofed_fields(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->actingAs($owner)->post(route('businesses.store'), [
            'user_id' => $otherUser->id,
            'status' => 'published',
            'name' => 'Legit Cafe',
        ])->assertRedirect();

        $business = Business::firstOrFail();

        $this->assertSame($owner->id, $business->user_id);
        $this->assertSame(Business::STATUS_DRAFT, $business->status);
    }

    public function test_user_cannot_view_another_users_business(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $business = $owner->businesses()->create([
            'name' => 'Owner Only Business',
        ]);

        $this->actingAs($otherUser)
            ->get(route('businesses.show', $business))
            ->assertStatus(404);
    }

    public function test_dashboard_does_not_expose_another_users_businesses(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $owner->businesses()->create(['name' => 'Alpha Clinic']);
        $otherUser->businesses()->create(['name' => 'Secret Competitor']);

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertStatus(200)
            ->assertSee('Alpha Clinic')
            ->assertDontSee('Secret Competitor');
    }

    public function test_new_sources_have_pending_status_and_null_extraction_fields(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('businesses.store'), [
            'website_url' => 'https://example.org',
        ])->assertRedirect();

        $source = BusinessSource::firstOrFail();

        $this->assertSame(BusinessSource::STATUS_PENDING, $source->status);
        $this->assertNull($source->extracted_text);
        $this->assertNull($source->error_message);
    }

    public function test_missing_business_information_stays_null(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('businesses.store'), [
            'google_business_url' => 'https://maps.google.com/?q=local+shop',
        ])->assertRedirect();

        $business = Business::firstOrFail();

        $this->assertNull($business->name);
        $this->assertNull($business->city);
        $this->assertNull($business->description);

        $this->actingAs($user)
            ->get(route('businesses.show', $business))
            ->assertStatus(200)
            ->assertSee('Untitled business');
    }

    public function test_uploaded_files_are_stored_privately_and_paths_are_not_exposed(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('businesses.store'), [
            'documents' => [$this->fakePdf('private-catalog.pdf')],
        ])->assertRedirect();

        $business = Business::firstOrFail();
        $source = BusinessSource::firstOrFail();

        Storage::disk('local')->assertExists($source->file_path);

        $this->actingAs($user)
            ->get(route('businesses.show', $business))
            ->assertStatus(200)
            ->assertSee('private-catalog.pdf')
            ->assertDontSee($source->file_path);
    }

    public function test_failed_validation_creates_no_partial_records_or_uploaded_files(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('businesses.create'))
            ->post(route('businesses.store'), [
                'name' => 'Partial Shop',
                'website_url' => 'https://valid.example.com',
                'documents' => [$this->fakePdf('valid.pdf')],
                'photos' => [UploadedFile::fake()->createWithContent('bad.svg', '<svg></svg>')],
            ])
            ->assertRedirect(route('businesses.create'))
            ->assertSessionHasErrors('photos.0');

        $this->assertDatabaseCount('businesses', 0);
        $this->assertDatabaseCount('business_sources', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }
}
