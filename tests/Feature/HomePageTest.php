<?php

namespace Tests\Feature;

use Tests\TestCase;

class HomePageTest extends TestCase
{
    public function test_home_page_returns_successful_response(): void
    {
        $response = $this->get(route('home'));

        $response->assertStatus(200);
    }

    public function test_home_page_displays_brand_and_required_sections(): void
    {
        $response = $this->get(route('home'));

        $response->assertStatus(200)
            ->assertSee('AI SiteBuilder')
            ->assertSee('Your business deserves a website.')
            ->assertSee('How It Works')
            ->assertSee('Share Your Business')
            ->assertSee('Review Your Information')
            ->assertSee('Customize Your Website')
            ->assertSee('Publish Online')
            ->assertSee('Real information. Not invented facts.')
            ->assertSee('Ready to build your business website?');
    }

    public function test_home_page_does_not_display_php_errors(): void
    {
        $response = $this->get(route('home'));

        $response->assertStatus(200)
            ->assertDontSee('Fatal error')
            ->assertDontSee('ParseError')
            ->assertDontSee('SQLSTATE')
            ->assertDontSee('Whoops');
    }
}
