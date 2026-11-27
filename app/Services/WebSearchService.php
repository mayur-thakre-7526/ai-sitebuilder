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

    private const CONNECT_TIMEOUT_SECONDS = 5;

    private const RESPONSE_TIMEOUT_SECONDS = 15;

    /**
     * Run up to 2 Brave web searches for a business and persist unique snippet candidates.
     *
     * @return array{ok: bool, needs_identity: bool, created_count: int, error: ?string}
     */
    public function searchForBusiness(Business $business, ?string $confirmedName = null): array
    {
        $businessName = trim((string) ($business->name ?: $confirmedName));

        if ($businessName === '') {
            return [
                'ok' => false,
                'needs_identity' => true,
                'created_count' => 0,
                'error' => 'Please provide a business name or confirm an extracted business name before running web search.',
            ];
        }

        $apiKey = trim((string) config('services.brave.api_key'));
        $endpoint = trim((string) config('services.brave.endpoint', 'https://api.search.brave.com/res/v1/web/search'));

        if ($apiKey === '') {
            return [
                'ok' => false,
                'needs_identity' => false,
                'created_count' => 0,
                'error' => 'Brave Search API key is not configured.',
            ];
        }

        $queries = $this->buildQueries($businessName, $business->city);
        $existingUrls = $this->loadExistingSearchUrls($business);
        $createdCount = 0;

        foreach ($queries as $query) {
            $searchResponse = $this->executeSearch($endpoint, $apiKey, $query);

            if (! $searchResponse['ok']) {
                return [
                    'ok' => false,
                    'needs_identity' => false,
                    'created_count' => $createdCount,
                    'error' => $searchResponse['error'],
                ];
            }

            foreach ($searchResponse['results'] as $item) {
                $url = trim((string) ($item['url'] ?? ''));
                $title = trim((string) ($item['title'] ?? ''));
                $description = trim((string) ($item['description'] ?? ''));

                if (! $this->isValidHttpUrl($url)) {
                    continue;
                }

                $dedupeKey = $this->normalizeUrlForDeduplication($url);
                if (in_array($dedupeKey, $existingUrls, true)) {
                    continue;
                }

                $existingUrls[] = $dedupeKey;

                $snippetText = $description !== ''
                    ? "[Search snippet — full page not fetched]\n{$description}"
                    : '[Search snippet — no description returned by search provider]';

                $business->sources()->create([
                    'type' => BusinessSource::TYPE_WEB_SEARCH,
                    'url' => $url,
                    'original_name' => $title !== '' ? mb_substr($title, 0, 255) : $url,
                    'extracted_text' => $snippetText,
                    'status' => BusinessSource::STATUS_PROCESSED,
                    'processed_at' => now(),
                ]);

                $createdCount++;
            }
        }

        return [
            'ok' => true,
            'needs_identity' => false,
            'created_count' => $createdCount,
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
     * @return array{ok: bool, results: array<int, array<string, mixed>>, error: ?string}
     */
    private function executeSearch(string $endpoint, string $apiKey, string $query): array
    {
        try {
            $response = Http::connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->timeout(self::RESPONSE_TIMEOUT_SECONDS)
                ->withHeaders([
                    'X-Subscription-Token' => $apiKey,
                    'Accept' => 'application/json',
                ])
                ->get($endpoint, [
                    'q' => $query,
                    'count' => self::MAX_RESULTS_PER_QUERY,
                ]);
        } catch (ConnectionException) {
            return [
                'ok' => false,
                'results' => [],
                'error' => 'Brave Search request timed out or could not connect.',
            ];
        }

        $status = $response->status();

        if (in_array($status, [401, 403], true)) {
            return [
                'ok' => false,
                'results' => [],
                'error' => 'Brave Search authentication failed. Please check the configured API key.',
            ];
        }

        if ($status === 429) {
            return [
                'ok' => false,
                'results' => [],
                'error' => 'Brave Search API rate limit or quota exceeded. Please try again later.',
            ];
        }

        if (! $response->successful()) {
            return [
                'ok' => false,
                'results' => [],
                'error' => "Brave Search request failed with HTTP {$status}.",
            ];
        }

        $json = $response->json();
        $results = data_get($json, 'web.results');

        if (! is_array($results)) {
            return [
                'ok' => false,
                'results' => [],
                'error' => 'Brave Search returned a malformed response.',
            ];
        }

        return [
            'ok' => true,
            'results' => array_slice($results, 0, self::MAX_RESULTS_PER_QUERY),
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
