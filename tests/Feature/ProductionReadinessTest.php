<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessFact;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteSection;
use App\Services\WebsiteGenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_healthcheck_endpoint_returns_ok(): void
    {
        $this->get('/up')->assertStatus(200);
    }

    public function test_trusted_proxy_headers_preserve_https_urls_and_canonical_links(): void
    {
        $owner = User::factory()->create();
        $business = $owner->businesses()->create([
            'name' => 'Konkan Spice',
            'city' => 'Pune',
        ]);
        $business->identity_confirmed_at = now();
        $business->facts_confirmed_at = now();
        $business->status = Business::STATUS_FACTS_CONFIRMED;
        $business->save();

        $nameFact = new BusinessFact([
            'field' => 'business_name',
            'value' => 'Konkan Spice',
            'evidence' => 'Owner input',
            'origin' => BusinessFact::ORIGIN_BUSINESS_INPUT,
        ]);
        $nameFact->business_id = $business->id;
        $nameFact->status = BusinessFact::STATUS_CONFIRMED;
        $nameFact->confirmed_at = now();
        $nameFact->save();

        $dataset = app(WebsiteGenerationService::class)->prepareApprovedDataset($business);

        $website = new Website([
            'slug' => 'konkan-spice',
            'theme' => Website::THEME_CLASSIC,
            'facts_snapshot' => $dataset['snapshot'],
            'facts_hash' => $dataset['hash'],
        ]);
        $website->business_id = $business->id;
        $website->status = Website::STATUS_PUBLISHED;
        $website->published_at = now();
        $website->published_content = [
            'theme' => Website::THEME_CLASSIC,
            'business_name' => 'Konkan Spice',
            'sections' => [[
                'type' => WebsiteSection::TYPE_HERO,
                'sort_order' => 1,
                'content' => [
                    'heading' => 'Konkan Spice',
                    'location' => 'Pune',
                    'category' => null,
                    'subtitle' => null,
                    'layout' => 'centered',
                ],
            ]],
            'images' => [],
            'content_hash' => str_repeat('a', 64),
        ];
        $website->save();

        $response = $this->withHeaders([
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'ai-sitebuilder-prod.up.railway.app',
            'X-Forwarded-Port' => '443',
        ])->get('/sites/konkan-spice');

        $response->assertStatus(200)
            ->assertSee('<link rel="canonical" href="https://ai-sitebuilder-prod.up.railway.app/sites/konkan-spice">', false);
    }
}
