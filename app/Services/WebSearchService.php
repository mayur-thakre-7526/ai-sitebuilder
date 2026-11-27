<?php

namespace App\Services;

use App\Models\Business;
use App\Models\BusinessSource;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class WebSearchService
{
    private const MAX_QUERIES = 2;

    private const MAX_RESULTS_PER_QUERY = 5;

    private const MAX_EXCERPT_CHARS = 4000;

    private const CONNECT_TIMEOUT_SECONDS = 5;

    private const RESPONSE_TIMEOUT_SECONDS = 15;

    /**
     * Run up to 2 Tavily web searches for a business and persist unique excerpt candidates.
     *
     * @return array{ok: bool, needs_identity: bool, created_count: int, empty_results: bool, error: ?string}
     */
    public function searchForBusiness(Business $business, ?string $confirmedName = null): array
    {
        $businessName = trim((string) ($business->name ?: $confirmedName));

        if ($businessName === '') {
            return [
                'ok' => false,
                'needs_identity' => true,
                'created_count' => 0,
                'empty_results' => false,
                'error' => 'Please provide a business name or confirm an extracted business name before running web search.',
            ];
        }

        $apiKey = trim((string) config('services.tavily.api_key'));
        $endpoint = trim((string) config('services.tavily.endpoint', 'https://api.tavily.com/search'));

        if ($apiKey === '') {
            return [
                'ok' => false,
                'needs_identity' => false,
                'created_count' => 0,
                'empty_results' => false,
                'error' => 'Tavily Search API key is not configured.',
            ];
        }

        $queries = $this->buildQueries($businessName, $business->city);
        $existingUrls = $this->loadExistingSearchUrls($business);
        $createdCount = 0;
        $rawResultCount = 0;

        foreach ($queries as $query) {
            $searchResponse = $this->executeSearch($endpoint, $apiKey, $query);

            if (! $searchResponse['ok']) {
                return [
                    'ok' => false,
                    'needs_identity' => false,
                    'created_count' => $createdCount,
                    'empty_results' => false,
                    'error' => $searchResponse['error'],
                ];
            }

            $rawResultCount += count($searchResponse['results']);

            foreach ($searchResponse['results'] as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $url = is_string($item['url'] ?? null) ? trim($item['url']) : '';
                $title = is_string($item['title'] ?? null) ? trim($item['title']) : '';
                $content = is_string($item['content'] ?? null) ? trim($item['content']) : '';

                if (! $this->isValidHttpUrl($url)) {
                    continue;
                }

                $dedupeKey = $this->normalizeUrlForDeduplication($url);
                if (in_array($dedupeKey, $existingUrls, true)) {
                    continue;
                }

                $existingUrls[] = $dedupeKey;

                $boundedContent = $this->boundText($content);
                $excerptText = $boundedContent !== ''
                    ? "[Search result excerpt — full page not fetched]\n{$boundedContent}"
                    : '[Search result excerpt — no excerpt returned by search provider]';

                $business->sources()->create([
                    'type' => BusinessSource::TYPE_WEB_SEARCH,
                    'url' => $url,
                    'original_name' => $title !== '' ? mb_substr($title, 0, 255) : mb_substr($url, 0, 255),
                    'extracted_text' => $excerptText,
                    'status' => BusinessSource::STATUS_PROCESSED,
                    'processed_at' => now(),
                ]);

                $createdCount++;
            }
        }

        if ($rawResultCount === 0 && $createdCount === 0) {
            return [
                'ok' => true,
                'needs_identity' => false,
                'created_count' => 0,
                'empty_results' => true,
                'error' => 'Web search completed, but Tavily returned no matching results for this business.',
            ];
        }

        return [
            'ok' => true,
            'needs_identity' => false,
            'created_count' => $createdCount,
            'empty_results' => false,
            'error' => null,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function buildQueries(string $businessName, ?string $city): array
    {
        $cityPart = trim((string) $city);
        $primary = trim($businessName.' '.$cityPart);
        $contact = trim($primary.' contact');

        return array_slice(array_values(array_unique([$primary, $contact])), 0, self::MAX_QUERIES);
    }

    /**
     * @return array<int, string>
     */
    private function loadExistingSearchUrls(Business $business): array
    {
        return $business->sources()
            ->where('type', BusinessSource::TYPE_WEB_SEARCH)
            ->whereNotNull('url')
            ->pluck('url')
            ->map(fn (string $url) => $this->normalizeUrlForDeduplication($url))
            ->values()
            ->all();
    }

    /**
     * @return array{ok: bool, results: array<int, mixed>, error: ?string}
     */
    private function executeSearch(string $endpoint, string $apiKey, string $query): array
    {
        try {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->timeout(self::RESPONSE_TIMEOUT_SECONDS)
                ->post($endpoint, [
                    'query' => $query,
                    'search_depth' => 'basic',
                    'topic' => 'general',
                    'max_results' => self::MAX_RESULTS_PER_QUERY,
                    'include_answer' => false,
                    'include_raw_content' => false,
                    'include_images' => false,
                    'auto_parameters' => false,
                ]);
        } catch (ConnectionException) {
            return [
                'ok' => false,
                'results' => [],
                'error' => 'Tavily search request timed out or could not connect.',
            ];
        }

        $status = $response->status();

        if ($status === 401) {
            return [
                'ok' => false,
                'results' => [],
                'error' => 'Tavily authentication failed. Please check the configured API key.',
            ];
        }

        if ($status === 403) {
            return [
                'ok' => false,
                'results' => [],
                'error' => 'Tavily access was denied for this API key.',
            ];
        }

        if (in_array($status, [400, 422], true)) {
            return [
                'ok' => false,
                'results' => [],
                'error' => 'Tavily rejected the search request parameters.',
            ];
        }

        if ($status === 429) {
            return [
                'ok' => false,
                'results' => [],
                'error' => 'Tavily rate limit exceeded. Please try again shortly.',
            ];
        }

        if (in_array($status, [432, 433], true)) {
            return [
                'ok' => false,
                'results' => [],
                'error' => 'Tavily API usage limit exceeded for the current plan.',
            ];
        }

        if ($status >= 500) {
            return [
                'ok' => false,
                'results' => [],
                'error' => 'Tavily search service is temporarily unavailable. Please try again later.',
            ];
        }

        if (! $response->successful()) {
            return [
                'ok' => false,
                'results' => [],
                'error' => "Tavily search request failed with HTTP {$status}.",
            ];
        }

        $json = $response->json();

        if (! is_array($json) || ! array_key_exists('results', $json) || ! is_array($json['results'])) {
            return [
                'ok' => false,
                'results' => [],
                'error' => 'Tavily returned a malformed search response.',
            ];
        }

        return [
            'ok' => true,
            'results' => array_slice($json['results'], 0, self::MAX_RESULTS_PER_QUERY),
            'error' => null,
        ];
    }

    private function isValidHttpUrl(string $url): bool
    {
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true);
    }

    private function boundText(string $text): string
    {
        $normalized = trim((string) preg_replace('/\s+/u', ' ', $text));

        if (mb_strlen($normalized, 'UTF-8') <= self::MAX_EXCERPT_CHARS) {
            return $normalized;
        }

        return mb_substr($normalized, 0, self::MAX_EXCERPT_CHARS, 'UTF-8')
            .' [Truncated]';
    }

    /**
     * Lowercase scheme and host only; preserve case-sensitive path and query parameters.
     */
    public function normalizeUrlForDeduplication(string $url): string
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return trim($url);
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '';
        if ($path !== '/' && str_ends_with($path, '/')) {
            $path = rtrim($path, '/');
        }
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';

        return "{$scheme}://{$host}{$port}{$path}{$query}";
    }
}
