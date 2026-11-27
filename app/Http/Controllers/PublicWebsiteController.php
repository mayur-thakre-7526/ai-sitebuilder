<?php

namespace App\Http\Controllers;

use App\Models\Website;
use App\Models\WebsiteSection;
use App\Services\WebsitePublishingService;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class PublicWebsiteController extends Controller
{
    public function show(string $slug): Response
    {
        $website = Website::where('slug', $slug)
            ->where('status', Website::STATUS_PUBLISHED)
            ->first();

        if ($website === null || ! $website->isPublished()) {
            abort(404);
        }

        $snapshot = $website->published_content;
        $theme = (string) ($snapshot['theme'] ?? '');
        $themes = config('website_themes', []);

        if (! in_array($theme, Website::ALLOWED_THEMES, true) || ! isset($themes[$theme])) {
            abort(404);
        }

        $rawSections = $snapshot['sections'] ?? null;
        if (! is_array($rawSections) || count($rawSections) === 0) {
            abort(404);
        }

        $sections = collect($rawSections)
            ->filter(fn ($section) => is_array($section) && in_array($section['type'] ?? '', WebsiteSection::ALLOWED_TYPES, true))
            ->sortBy(fn (array $section) => (int) ($section['sort_order'] ?? 0))
            ->map(fn (array $section) => (object) [
                'type' => (string) $section['type'],
                'sort_order' => (int) ($section['sort_order'] ?? 0),
                'content' => is_array($section['content'] ?? null) ? $section['content'] : [],
            ])
            ->values();

        if ($sections->firstWhere('type', WebsiteSection::TYPE_HERO) === null) {
            abort(404);
        }

        $businessName = is_string($snapshot['business_name'] ?? null) && trim($snapshot['business_name']) !== ''
            ? trim($snapshot['business_name'])
            : 'Business Website';

        $metaDescription = $this->extractMetaDescription($sections);

        return response()
            ->view('websites.public', [
                'website' => $website,
                'businessName' => $businessName,
                'metaDescription' => $metaDescription,
                'themeConfig' => $themes[$theme],
                'sections' => $sections,
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function image(string $slug, string $token): Response
    {
        $website = Website::where('slug', $slug)
            ->where('status', Website::STATUS_PUBLISHED)
            ->first();

        if ($website === null || ! $website->isPublished()) {
            abort(404);
        }

        $snapshotImages = $website->published_content['images'] ?? [];
        if (! is_array($snapshotImages) || count($snapshotImages) === 0) {
            abort(404);
        }

        $matchedImage = null;
        foreach ($snapshotImages as $image) {
            if (! is_array($image)) {
                continue;
            }
            $candidateToken = (string) ($image['token'] ?? '');
            if ($candidateToken !== '' && hash_equals($candidateToken, $token)) {
                $matchedImage = $image;
                break;
            }
        }

        if ($matchedImage === null) {
            abort(404);
        }

        $mime = strtolower((string) ($matchedImage['mime_type'] ?? ''));
        $ext = (string) ($matchedImage['ext'] ?? '');
        $storagePath = WebsitePublishingService::publicImageStoragePath($website->id, $token, $ext);

        if ($storagePath === null
            || ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
            || ! Storage::disk('local')->exists($storagePath)) {
            abort(404);
        }

        $bytes = Storage::disk('local')->get($storagePath);
        if (! is_string($bytes) || $bytes === '') {
            abort(404);
        }

        return response($bytes, 200, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Extract confirmed description strictly from published hero/about sections without inventing copy.
     *
     * @param  Collection<int, object>  $sections
     */
    private function extractMetaDescription($sections): ?string
    {
        $about = $sections->firstWhere('type', WebsiteSection::TYPE_ABOUT);
        $firstParagraph = $about?->content['paragraphs'][0] ?? null;

        if (is_string($firstParagraph) && trim($firstParagraph) !== '') {
            return mb_substr(trim($firstParagraph), 0, 160, 'UTF-8');
        }

        $hero = $sections->firstWhere('type', WebsiteSection::TYPE_HERO);
        $subtitle = $hero?->content['subtitle'] ?? null;

        if (is_string($subtitle) && trim($subtitle) !== '') {
            return mb_substr(trim($subtitle), 0, 160, 'UTF-8');
        }

        return null;
    }
}
