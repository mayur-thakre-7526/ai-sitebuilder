<?php

namespace App\Services;

use App\Models\BusinessSource;
use Closure;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class SafeUrlFetcher
{
    private const MAX_REDIRECTS = 3;

    private const MAX_BODY_BYTES = 2097152; // 2 MB

    private const MAX_EXTRACTED_CHARS = 15000;

    private const CONNECT_TIMEOUT_SECONDS = 5;

    private const RESPONSE_TIMEOUT_SECONDS = 12;

    /**
     * @var ?Closure(string): array<int, string>
     */
    private ?Closure $dnsResolver;

    /**
     * @param  ?Closure(string): array<int, string>  $dnsResolver
     */
    public function __construct(?Closure $dnsResolver = null)
    {
        $this->dnsResolver = $dnsResolver;
    }

    /**
     * Safely fetch and extract readable text from a public HTTP/HTTPS webpage.
     *
     * @return array{status: string, text: ?string, error: ?string}
     */
    public function fetch(string $url, string $sourceType = BusinessSource::TYPE_WEBSITE): array
    {
        $currentUrl = trim($url);

        for ($redirectCount = 0; $redirectCount <= self::MAX_REDIRECTS; $redirectCount++) {
            $validation = $this->validateAndPinUrl($currentUrl);

            if (! $validation['ok']) {
                return [
                    'status' => BusinessSource::STATUS_FAILED,
                    'text' => null,
                    'error' => $validation['error'],
                ];
            }

            $host = $validation['host'];
            $port = $validation['port'];
            $pinnedIp = $validation['pinned_ip'];

            $options = [
                'allow_redirects' => false,
                'proxy' => '',
                'verify' => true,
            ];

            if (defined('CURLOPT_RESOLVE')) {
                $options['curl'] = [
                    CURLOPT_RESOLVE => ["{$host}:{$port}:{$pinnedIp}"],
                ];
            }

            try {
                $response = Http::connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                    ->timeout(self::RESPONSE_TIMEOUT_SECONDS)
                    ->withOptions($options)
                    ->withHeaders([
                        'User-Agent' => 'AI-SiteBuilder-SourceFetcher/1.0',
                        'Accept' => 'text/html,application/xhtml+xml,text/plain;q=0.9',
                    ])
                    ->get($currentUrl);
            } catch (ConnectionException) {
                return [
                    'status' => BusinessSource::STATUS_FAILED,
                    'text' => null,
                    'error' => 'Timed out or could not connect to the website.',
                ];
            }

            $status = $response->status();

            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $location = trim((string) $response->header('Location'));

                if ($location === '') {
                    return [
                        'status' => BusinessSource::STATUS_FAILED,
                        'text' => null,
                        'error' => 'Website returned an invalid redirect response.',
                    ];
                }

                if ($redirectCount === self::MAX_REDIRECTS) {
                    return [
                        'status' => BusinessSource::STATUS_FAILED,
                        'text' => null,
                        'error' => 'Website exceeded the maximum number of allowed redirects.',
                    ];
                }

                $currentUrl = $this->resolveRedirectUrl($currentUrl, $location);

                continue;
            }

            return $this->handleResponse($response, $sourceType);
        }

        return [
            'status' => BusinessSource::STATUS_FAILED,
            'text' => null,
            'error' => 'Website redirect limit exceeded.',
        ];
    }

    /**
     * @return array{status: string, text: ?string, error: ?string}
     */
    private function handleResponse(Response $response, string $sourceType): array
    {
        $status = $response->status();

        if (in_array($status, [401, 403, 429], true)) {
            return [
                'status' => BusinessSource::STATUS_BLOCKED,
                'text' => null,
                'error' => $this->blockedMessage($sourceType),
            ];
        }

        if (! $response->successful()) {
            return [
                'status' => BusinessSource::STATUS_FAILED,
                'text' => null,
                'error' => "Website returned HTTP {$status}.",
            ];
        }

        $contentLength = $response->header('Content-Length');
        if (is_numeric($contentLength) && (int) $contentLength > self::MAX_BODY_BYTES) {
            return [
                'status' => BusinessSource::STATUS_FAILED,
                'text' => null,
                'error' => 'Website response exceeds the 2 MB size limit.',
            ];
        }

        $body = $response->body();

        if (strlen($body) > self::MAX_BODY_BYTES) {
            return [
                'status' => BusinessSource::STATUS_FAILED,
                'text' => null,
                'error' => 'Website response exceeds the 2 MB size limit.',
            ];
        }

        $contentType = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
        if ($contentType !== '' && ! in_array($contentType, ['text/html', 'application/xhtml+xml', 'text/plain'], true)) {
            return [
                'status' => BusinessSource::STATUS_FAILED,
                'text' => null,
                'error' => "Unsupported response content type: {$contentType}.",
            ];
        }

        if ($contentType === 'text/plain') {
            $plainText = $this->normalizeWhitespace($body);
            if ($plainText === '') {
                return [
                    'status' => BusinessSource::STATUS_FAILED,
                    'text' => null,
                    'error' => 'Website returned empty text content.',
                ];
            }

            return [
                'status' => BusinessSource::STATUS_PROCESSED,
                'text' => $this->boundText($plainText),
                'error' => null,
            ];
        }

        $extracted = $this->extractHtmlContent($body);

        if ($this->looksLikeBlockedOrLoginPage($body, $extracted, $sourceType)) {
            return [
                'status' => BusinessSource::STATUS_BLOCKED,
                'text' => null,
                'error' => $this->blockedMessage($sourceType),
            ];
        }

        if ($extracted === '') {
            return [
                'status' => BusinessSource::STATUS_FAILED,
                'text' => null,
                'error' => 'No readable text could be extracted from this webpage.',
            ];
        }

        return [
            'status' => BusinessSource::STATUS_PROCESSED,
            'text' => $this->boundText($extracted),
            'error' => null,
        ];
    }

    /**
     * Validate scheme, port, host, DNS records, and IP ranges fail-closed.
     *
     * @return array{ok: bool, host?: string, port?: int, pinned_ip?: string, error?: string}
     */
    private function validateAndPinUrl(string $url): array
    {
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return ['ok' => false, 'error' => 'Invalid URL format.'];
        }

        $parts = parse_url($url);

        if (! is_array($parts)) {
            return ['ok' => false, 'error' => 'Unable to parse URL.'];
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return ['ok' => false, 'error' => 'URLs containing embedded credentials are not allowed.'];
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return ['ok' => false, 'error' => 'Only HTTP and HTTPS URLs are allowed.'];
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($host === '') {
            return ['ok' => false, 'error' => 'URL host is missing.'];
        }

        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if (! in_array((int) $port, [80, 443], true)) {
            return ['ok' => false, 'error' => 'Only standard HTTP (80) and HTTPS (443) ports are allowed.'];
        }

        if ($this->isBlockedHostname($host)) {
            return ['ok' => false, 'error' => 'Access to internal or localhost addresses is blocked.'];
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if (! $this->isPublicIp($host)) {
                return ['ok' => false, 'error' => 'Access to private, loopback, or metadata IP addresses is blocked.'];
            }

            return [
                'ok' => true,
                'host' => $host,
                'port' => (int) $port,
                'pinned_ip' => $host,
            ];
        }

        $ips = $this->resolveHostIps($host);

        if (count($ips) === 0) {
            return ['ok' => false, 'error' => 'Could not resolve a public IP address for this host.'];
        }

        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip)) {
                return ['ok' => false, 'error' => 'Destination resolved to a private or restricted IP address.'];
            }
        }

        return [
            'ok' => true,
            'host' => $host,
            'port' => (int) $port,
            'pinned_ip' => $ips[0],
        ];
    }

    private function isBlockedHostname(string $host): bool
    {
        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            return true;
        }

        foreach (['.local', '.internal', '.localdomain', '.arpa'] as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    private function resolveHostIps(string $host): array
    {
        if ($this->dnsResolver !== null) {
            return ($this->dnsResolver)($host);
        }

        $ips = [];

        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                $ip = $record['ip'] ?? $record['ipv6'] ?? null;
                if (is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                    $ips[] = $ip;
                }
            }
        }

        if (count($ips) === 0) {
            $ipv4List = @gethostbynamel($host);
            if (is_array($ipv4List)) {
                foreach ($ipv4List as $ip) {
                    if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                        $ips[] = $ip;
                    }
                }
            }
        }

        return array_values(array_unique($ips));
    }

    private function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        // Explicitly block CGNAT (100.64.0.0/10) and IPv4-mapped IPv6 addresses pointing to non-public IPv4.
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $long = ip2long($ip);
            $cgnatStart = ip2long('100.64.0.0');
            $cgnatEnd = ip2long('100.127.255.255');

            if ($long !== false && $long >= $cgnatStart && $long <= $cgnatEnd) {
                return false;
            }

            return true;
        }

        $lower = strtolower($ip);
        if (str_starts_with($lower, '::ffff:')) {
            $mappedV4 = substr($lower, 7);
            if (filter_var($mappedV4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                return $this->isPublicIp($mappedV4);
            }

            return false;
        }

        return true;
    }

    private function resolveRedirectUrl(string $baseUrl, string $location): string
    {
        if (preg_match('/^https?:\/\//i', $location) === 1) {
            return $location;
        }

        $base = parse_url($baseUrl);
        if (! is_array($base) || ! isset($base['scheme'], $base['host'])) {
            return $location;
        }

        $scheme = $base['scheme'];
        $host = $base['host'];
        $port = isset($base['port']) ? ':'.$base['port'] : '';

        if (str_starts_with($location, '//')) {
            return "{$scheme}:{$location}";
        }

        if (str_starts_with($location, '/')) {
            return "{$scheme}://{$host}{$port}{$location}";
        }

        $basePath = $base['path'] ?? '/';
        $dir = rtrim(dirname($basePath), '/');

        return "{$scheme}://{$host}{$port}{$dir}/{$location}";
    }

    private function extractHtmlContent(string $html): string
    {
        $dom = new DOMDocument;
        $previousErrorState = libxml_use_internal_errors(true);

        // LIBXML_NONET prevents external entity / DTD network calls.
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorState);

        $xpath = new DOMXPath($dom);

        // Extract title and meta description before removing non-body tags.
        $titleNodes = $xpath->query('//title');
        $title = $titleNodes && $titleNodes->length > 0
            ? $this->normalizeWhitespace((string) $titleNodes->item(0)?->textContent)
            : '';

        $metaNodes = $xpath->query('//meta[translate(@name, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="description"]/@content');
        $metaDescription = $metaNodes && $metaNodes->length > 0
            ? $this->normalizeWhitespace((string) $metaNodes->item(0)?->nodeValue)
            : '';

        // Remove scripts, styles, comments, nav/footer chrome, and hidden nodes.
        foreach (['//script', '//style', '//noscript', '//template', '//svg', '//iframe', '//nav', '//footer', '//comment()'] as $query) {
            $nodes = $xpath->query($query);
            if ($nodes) {
                foreach (iterator_to_array($nodes) as $node) {
                    $node->parentNode?->removeChild($node);
                }
            }
        }

        $hiddenNodes = $xpath->query('//*[@hidden or @aria-hidden="true"]');
        if ($hiddenNodes) {
            foreach (iterator_to_array($hiddenNodes) as $node) {
                $node->parentNode?->removeChild($node);
            }
        }

        $styledNodes = $xpath->query('//*[@style]');
        if ($styledNodes) {
            foreach (iterator_to_array($styledNodes) as $node) {
                if ($node instanceof DOMElement) {
                    $style = strtolower($node->getAttribute('style'));
                    if (preg_match('/display\s*:\s*none|visibility\s*:\s*hidden/', $style) === 1) {
                        $node->parentNode?->removeChild($node);
                    }
                }
            }
        }

        $headings = [];
        $headingNodes = $xpath->query('//h1|//h2|//h3');
        if ($headingNodes) {
            foreach ($headingNodes as $headingNode) {
                $text = $this->normalizeWhitespace((string) $headingNode->textContent);
                if ($text !== '' && ! in_array($text, $headings, true)) {
                    $headings[] = $text;
                }
            }
        }

        $contacts = [];
        $contactLinks = $xpath->query('//a[starts-with(@href, "mailto:") or starts-with(@href, "tel:")]/@href');
        if ($contactLinks) {
            foreach ($contactLinks as $linkNode) {
                $value = trim((string) $linkNode->nodeValue);
                if ($value !== '' && ! in_array($value, $contacts, true)) {
                    $contacts[] = $value;
                }
            }
        }

        $mainNodes = $xpath->query('//main');
        $contentNode = ($mainNodes && $mainNodes->length > 0)
            ? $mainNodes->item(0)
            : $xpath->query('//body')?->item(0);

        $bodyText = $contentNode
            ? $this->normalizeWhitespace((string) $contentNode->textContent)
            : '';

        $sections = [];
        if ($title !== '') {
            $sections[] = "Page Title: {$title}";
        }
        if ($metaDescription !== '') {
            $sections[] = "Meta Description: {$metaDescription}";
        }
        if (count($headings) > 0) {
            $sections[] = 'Headings: '.implode(' | ', array_slice($headings, 0, 15));
        }
        if (count($contacts) > 0) {
            $sections[] = 'Public Contact Links: '.implode(', ', array_slice($contacts, 0, 10));
        }
        if ($bodyText !== '') {
            $sections[] = "Page Content:\n{$bodyText}";
        }

        return trim(implode("\n\n", $sections));
    }

    private function looksLikeBlockedOrLoginPage(string $rawHtml, string $extractedText, string $sourceType): bool
    {
        $lowerHtml = strtolower($rawHtml);
        $lowerText = strtolower($extractedText);

        $challengeMarkers = [
            'captcha',
            'verify you are human',
            'attention required! | cloudflare',
            'cf-browser-verification',
            'g-recaptcha',
            'h-captcha',
        ];

        foreach ($challengeMarkers as $marker) {
            if (str_contains($lowerHtml, $marker)) {
                return true;
            }
        }

        if (in_array($sourceType, [BusinessSource::TYPE_SOCIAL_MEDIA, BusinessSource::TYPE_GOOGLE_BUSINESS], true)) {
            $loginMarkers = ['log in', 'sign in', 'login to continue', 'create an account', 'enable javascript'];
            foreach ($loginMarkers as $marker) {
                if (str_contains($lowerText, $marker) && strlen($extractedText) < 600) {
                    return true;
                }
            }
        }

        return false;
    }

    private function blockedMessage(string $sourceType): string
    {
        if (in_array($sourceType, [BusinessSource::TYPE_SOCIAL_MEDIA, BusinessSource::TYPE_GOOGLE_BUSINESS], true)) {
            return 'This social profile could not be accessed. Please provide a screenshot or paste the business information manually.';
        }

        return 'This webpage could not be accessed (blocked, rate-limited, or login/CAPTCHA protected). Please provide a screenshot or paste the business information manually.';
    }

    private function normalizeWhitespace(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private function boundText(string $text): string
    {
        if (mb_strlen($text, 'UTF-8') <= self::MAX_EXTRACTED_CHARS) {
            return $text;
        }

        return mb_substr($text, 0, self::MAX_EXTRACTED_CHARS, 'UTF-8')
            ."\n\n[Truncated — extracted content exceeded 15,000 characters]";
    }
}
