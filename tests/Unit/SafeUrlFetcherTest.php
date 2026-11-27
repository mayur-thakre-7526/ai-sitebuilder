<?php

namespace Tests\Unit;

use App\Models\BusinessSource;
use App\Services\SafeUrlFetcher;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SafeUrlFetcherTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_public_website_content_is_extracted_safely(): void
    {
        Http::fake([
            'https://public-bakery.example/*' => Http::response(
                '<!DOCTYPE html><html><head><title>Sunrise Bakery</title>'
                .'<meta name="description" content="Fresh bread in Pune.">'
                .'<style>.hidden{display:none}</style><script>alert("xss")</script></head>'
                .'<body><nav>Home Menu</nav><!-- secret comment -->'
                .'<main><h1>Welcome to Sunrise Bakery</h1>'
                .'<p>Open daily 7am to 8pm.</p>'
                .'<div hidden>Should be ignored</div>'
                .'<div style="display:none">Hidden text</div>'
                .'<a href="mailto:hello@sunrise.example">Email us</a></main>'
                .'<footer>Footer noise</footer></body></html>',
                200,
                ['Content-Type' => 'text/html; charset=utf-8']
            ),
        ]);

        $fetcher = new SafeUrlFetcher(fn () => ['93.184.216.34']);
        $result = $fetcher->fetch('https://public-bakery.example/about');

        $this->assertSame(BusinessSource::STATUS_PROCESSED, $result['status']);
        $this->assertNull($result['error']);
        $this->assertStringContainsString('Page Title: Sunrise Bakery', (string) $result['text']);
        $this->assertStringContainsString('Meta Description: Fresh bread in Pune.', (string) $result['text']);
        $this->assertStringContainsString('Welcome to Sunrise Bakery', (string) $result['text']);
        $this->assertStringContainsString('mailto:hello@sunrise.example', (string) $result['text']);
        $this->assertStringNotContainsString('alert("xss")', (string) $result['text']);
        $this->assertStringNotContainsString('secret comment', (string) $result['text']);
        $this->assertStringNotContainsString('Should be ignored', (string) $result['text']);
        $this->assertStringNotContainsString('Hidden text', (string) $result['text']);
        $this->assertStringNotContainsString('Footer noise', (string) $result['text']);
    }

    public function test_localhost_url_is_rejected(): void
    {
        $fetcher = new SafeUrlFetcher(fn () => ['93.184.216.34']);

        foreach (['http://localhost/admin', 'http://127.0.0.1/status', 'http://sub.localhost:80/test'] as $url) {
            $result = $fetcher->fetch($url);
            $this->assertSame(BusinessSource::STATUS_FAILED, $result['status']);
        }
    }

    public function test_private_ip_url_is_rejected(): void
    {
        $fetcher = new SafeUrlFetcher(fn () => ['93.184.216.34']);

        foreach (['http://10.0.0.1/', 'http://192.168.1.10/', 'http://172.16.5.4/'] as $url) {
            $result = $fetcher->fetch($url);
            $this->assertSame(BusinessSource::STATUS_FAILED, $result['status']);
            $this->assertStringContainsString('blocked', strtolower((string) $result['error']));
        }
    }

    public function test_metadata_endpoint_url_is_rejected(): void
    {
        $fetcher = new SafeUrlFetcher(fn () => ['93.184.216.34']);
        $result = $fetcher->fetch('http://169.254.169.254/latest/meta-data/');

        $this->assertSame(BusinessSource::STATUS_FAILED, $result['status']);
        $this->assertStringContainsString('blocked', strtolower((string) $result['error']));
    }

    public function test_unsafe_dns_resolution_is_rejected(): void
    {
        $fetcher = new SafeUrlFetcher(fn () => ['10.20.30.40']);
        $result = $fetcher->fetch('https://rebind.example.com/');

        $this->assertSame(BusinessSource::STATUS_FAILED, $result['status']);
        $this->assertStringContainsString('private or restricted', strtolower((string) $result['error']));
    }

    public function test_unsafe_redirect_is_rejected(): void
    {
        Http::fake([
            'https://public-site.example/*' => Http::response('', 302, [
                'Location' => 'http://169.254.169.254/latest/meta-data/',
            ]),
        ]);

        $fetcher = new SafeUrlFetcher(fn () => ['93.184.216.34']);
        $result = $fetcher->fetch('https://public-site.example/');

        $this->assertSame(BusinessSource::STATUS_FAILED, $result['status']);
        $this->assertStringContainsString('blocked', strtolower((string) $result['error']));
    }

    public function test_oversized_external_response_is_rejected(): void
    {
        Http::fake([
            'https://large-site.example/*' => Http::response(str_repeat('A', 2200000), 200, [
                'Content-Type' => 'text/html',
            ]),
        ]);

        $fetcher = new SafeUrlFetcher(fn () => ['93.184.216.34']);
        $result = $fetcher->fetch('https://large-site.example/');

        $this->assertSame(BusinessSource::STATUS_FAILED, $result['status']);
        $this->assertStringContainsString('2 MB', (string) $result['error']);
    }

    public function test_blocked_social_website_is_handled(): void
    {
        Http::fake([
            'https://instagram.com/*' => Http::response('Forbidden', 403),
        ]);

        $fetcher = new SafeUrlFetcher(fn () => ['93.184.216.34']);
        $result = $fetcher->fetch('https://instagram.com/sunrisebakery', BusinessSource::TYPE_SOCIAL_MEDIA);

        $this->assertSame(BusinessSource::STATUS_BLOCKED, $result['status']);
        $this->assertStringContainsString('screenshot or paste', strtolower((string) $result['error']));
    }

    public function test_network_timeout_is_handled(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Connection timed out');
        });

        $fetcher = new SafeUrlFetcher(fn () => ['93.184.216.34']);
        $result = $fetcher->fetch('https://timeout-site.example/');

        $this->assertSame(BusinessSource::STATUS_FAILED, $result['status']);
        $this->assertStringContainsString('timed out', strtolower((string) $result['error']));
    }
}
