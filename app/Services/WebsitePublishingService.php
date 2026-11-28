<?php

namespace App\Services;

use App\Models\Business;
use App\Models\BusinessSource;
use App\Models\Website;
use App\Models\WebsiteSection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class WebsitePublishingService
{
    public const MAX_IMAGE_WIDTH = 6000;

    public const MAX_IMAGE_HEIGHT = 6000;

    public const MAX_IMAGE_PIXELS = 25_000_000;

    public function __construct(
        private readonly WebsiteGenerationService $generationService
    ) {}

    /**
     * Validate every prerequisite before creating or updating a public website snapshot.
     *
     * @return array{
     *     eligible: bool,
     *     outdated: bool,
     *     reasons: array<int, string>,
     *     dataset?: array{facts: array<int, array{id: int, fact_ids: array<int, int>, field: string, value: string}>, by_id: array<int, array{id: int, fact_ids: array<int, int>, field: string, value: string}>, snapshot: array<int, mixed>, hash: string},
     *     validated_sections?: array<int, array{type: string, sort_order: int, content: array<string, mixed>, gallery_sources: array<int, array{source: BusinessSource, alt: string}>}>
     * }
     */
    public function verifyPublishEligibility(Website $website): array
    {
        $website->loadMissing(['business', 'sections']);
        $business = $website->business;
        $reasons = [];
        $outdated = false;

        if ($business === null) {
            return [
                'eligible' => false,
                'outdated' => false,
                'reasons' => ['Associated business record could not be found.'],
            ];
        }

        $generationCheck = $this->generationService->verifyEligibility($business);
        if (! $generationCheck['eligible']) {
            $reasons = array_merge($reasons, $generationCheck['reasons']);
        }

        if (! in_array($website->theme, Website::ALLOWED_THEMES, true)) {
            $reasons[] = 'Selected website theme is not supported.';
        }

        $dataset = $this->generationService->prepareApprovedDataset($business);

        if ($this->generationService->isWebsiteOutdated($website)) {
            $outdated = true;
            $reasons[] = 'This draft uses outdated business facts and must be synchronized with finalized facts before publishing.';
        }

        $visibleSections = $website->sections
            ->where('is_visible', true)
            ->sortBy(['sort_order', 'id'])
            ->values();

        $heroSection = $visibleSections->firstWhere('type', WebsiteSection::TYPE_HERO);
        if ($heroSection === null) {
            $reasons[] = 'A visible Hero section with a confirmed business name is required before publishing.';
        }

        if (count($reasons) > 0) {
            return [
                'eligible' => false,
                'outdated' => $outdated,
                'reasons' => array_values(array_unique($reasons)),
            ];
        }

        $validatedSections = [];

        foreach ($visibleSections as $section) {
            $sectionValidation = $this->revalidateVisibleSection($business, $section, $dataset);
            if (! $sectionValidation['ok']) {
                $reasons[] = $sectionValidation['error'];
            } else {
                $validatedSections[] = $sectionValidation['data'];
            }
        }

        if (count($reasons) > 0) {
            return [
                'eligible' => false,
                'outdated' => $outdated,
                'reasons' => array_values(array_unique($reasons)),
            ];
        }

        return [
            'eligible' => true,
            'outdated' => false,
            'reasons' => [],
            'dataset' => $dataset,
            'validated_sections' => $validatedSections,
        ];
    }

    /**
     * Build a deterministic hash representing current draft publishable state (no timestamps).
     */
    public function computeDraftContentHash(Website $website, ?array $dataset = null): string
    {
        $website->loadMissing(['business', 'sections']);
        $business = $website->business;

        if ($dataset === null && $business !== null) {
            $dataset = $this->generationService->prepareApprovedDataset($business);
        }

        $businessName = $dataset !== null
            ? ($this->generationService->firstConfirmedValue($dataset['facts'], 'business_name') ?? '')
            : (string) ($business?->name ?? '');

        $visibleSections = $website->sections
            ->where('is_visible', true)
            ->sortBy(['sort_order', 'id'])
            ->values();

        $normalizedSections = [];
        $normalizedImages = [];

        foreach ($visibleSections as $section) {
            $content = is_array($section->content) ? $section->content : [];

            if ($section->type === WebsiteSection::TYPE_GALLERY) {
                $items = [];
                foreach ($content['items'] ?? [] as $item) {
                    if (! empty($item['source_id'])) {
                        $sourceId = (int) $item['source_id'];
                        $alt = (string) ($item['alt'] ?? 'Business photo');
                        $items[] = [
                            'source_id' => $sourceId,
                            'alt' => $alt,
                        ];
                        $normalizedImages[] = [
                            'source_id' => $sourceId,
                            'alt' => $alt,
                        ];
                    }
                }

                $normalizedSections[] = [
                    'type' => WebsiteSection::TYPE_GALLERY,
                    'sort_order' => (int) $section->sort_order,
                    'content' => [
                        'heading' => (string) ($content['heading'] ?? 'Gallery'),
                        'layout' => (string) ($content['layout'] ?? 'cards'),
                        'items' => $items,
                    ],
                ];

                continue;
            }

            $normalizedSections[] = [
                'type' => $section->type,
                'sort_order' => (int) $section->sort_order,
                'content' => $this->normalizePublicSectionContent($section->type, $content),
            ];
        }

        $payload = [
            'theme' => (string) $website->theme,
            'business_name' => $businessName,
            'sections' => $normalizedSections,
            'images' => $normalizedImages,
        ];

        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return hash('sha256', is_string($encoded) ? $encoded : '{}');
    }

    public function hasUnpublishedChanges(Website $website): bool
    {
        if (! $website->isPublished()) {
            return false;
        }

        $publishedHash = (string) ($website->published_content['content_hash'] ?? '');
        if ($publishedHash === '') {
            return true;
        }

        $currentHash = $this->computeDraftContentHash($website);

        return ! hash_equals($publishedHash, $currentHash);
    }

    /**
     * @return array{key: string, label: string, badge_class: string, is_published: bool, is_outdated: bool, has_unpublished_changes: bool}
     */
    public function statusSummary(Website $website): array
    {
        $website->loadMissing(['business', 'sections']);
        $business = $website->business;
        $dataset = $business !== null ? $this->generationService->prepareApprovedDataset($business) : null;

        $isPublished = $website->isPublished();
        $isOutdated = $business === null
            || ! $business->hasConfirmedFacts()
            || ! $this->generationService->verifyEligibility($business)['eligible']
            || ($dataset !== null && $website->facts_hash !== $dataset['hash']);

        $publishedHash = (string) ($website->published_content['content_hash'] ?? '');
        $hasUnpublished = $isPublished && (
            $publishedHash === ''
            || ! hash_equals($publishedHash, $this->computeDraftContentHash($website, $dataset))
        );

        if ($isOutdated && ! $isPublished) {
            return [
                'key' => 'outdated',
                'label' => 'Outdated — Review and synchronize facts',
                'badge_class' => 'bg-amber-100 text-amber-900',
                'is_published' => false,
                'is_outdated' => true,
                'has_unpublished_changes' => false,
            ];
        }

        if ($isOutdated && $isPublished) {
            return [
                'key' => 'outdated',
                'label' => 'Published — Draft outdated (sync required)',
                'badge_class' => 'bg-amber-100 text-amber-900',
                'is_published' => true,
                'is_outdated' => true,
                'has_unpublished_changes' => $hasUnpublished,
            ];
        }

        if ($hasUnpublished) {
            return [
                'key' => 'published_unpublished_changes',
                'label' => 'Published — Unpublished changes',
                'badge_class' => 'bg-amber-100 text-amber-900',
                'is_published' => true,
                'is_outdated' => false,
                'has_unpublished_changes' => true,
            ];
        }

        if ($isPublished) {
            return [
                'key' => 'published_up_to_date',
                'label' => 'Published — Up to date',
                'badge_class' => 'bg-emerald-100 text-emerald-800',
                'is_published' => true,
                'is_outdated' => false,
                'has_unpublished_changes' => false,
            ];
        }

        return [
            'key' => 'draft',
            'label' => 'Draft — Not published',
            'badge_class' => 'bg-slate-200 text-slate-800',
            'is_published' => false,
            'is_outdated' => false,
            'has_unpublished_changes' => false,
        ];
    }

    /**
     * Build the sanitized public snapshot JSON structure (without internal IDs, storage paths, or private facts).
     *
     * @param  array<int, array{type: string, sort_order: int, content: array<string, mixed>, gallery_sources: array<int, array{source: BusinessSource, alt: string}>}>  $validatedSections
     * @param  array<int, array{source_id: int, token: string, ext: string, mime_type: string, alt: string}>  $publishedImages
     * @return array<string, mixed>
     */
    public function buildPublishedSnapshot(
        string $theme,
        string $businessName,
        array $validatedSections,
        array $publishedImages,
        string $contentHash
    ): array {
        $imagesBySourceId = collect($publishedImages)->keyBy('source_id');
        $publicSections = [];

        foreach ($validatedSections as $entry) {
            if ($entry['type'] === WebsiteSection::TYPE_GALLERY) {
                $galleryItems = [];
                foreach ($entry['gallery_sources'] as $gallerySource) {
                    $tokenEntry = $imagesBySourceId->get($gallerySource['source']->id);
                    if ($tokenEntry !== null) {
                        $galleryItems[] = [
                            'token' => $tokenEntry['token'],
                            'alt' => $tokenEntry['alt'],
                        ];
                    }
                }

                $publicSections[] = [
                    'type' => WebsiteSection::TYPE_GALLERY,
                    'sort_order' => (int) $entry['sort_order'],
                    'content' => [
                        'heading' => (string) ($entry['content']['heading'] ?? 'Gallery'),
                        'layout' => (string) ($entry['content']['layout'] ?? 'cards'),
                        'items' => $galleryItems,
                    ],
                ];

                continue;
            }

            $publicSections[] = [
                'type' => $entry['type'],
                'sort_order' => (int) $entry['sort_order'],
                'content' => $this->normalizePublicSectionContent($entry['type'], $entry['content']),
            ];
        }

        $snapshotImages = array_values(array_map(fn (array $img) => [
            'token' => $img['token'],
            'ext' => $img['ext'],
            'mime_type' => $img['mime_type'],
            'alt' => $img['alt'],
        ], $publishedImages));

        return [
            'theme' => $theme,
            'business_name' => $businessName,
            'sections' => $publicSections,
            'images' => $snapshotImages,
            'content_hash' => $contentHash,
        ];
    }

    /**
     * Publish or republish a validated draft website safely.
     *
     * @return array{ok: bool, outdated?: bool, error?: string, website?: Website}
     */
    public function publish(Website $website): array
    {
        $website->loadMissing(['business', 'sections']);

        $initialEligibility = $this->verifyPublishEligibility($website);
        if (! $initialEligibility['eligible']) {
            return [
                'ok' => false,
                'outdated' => $initialEligibility['outdated'],
                'error' => implode(' ', $initialEligibility['reasons']),
            ];
        }

        $initialDataset = $initialEligibility['dataset'];
        $validatedSections = $initialEligibility['validated_sections'];
        $initialContentHash = $this->computeDraftContentHash($website, $initialDataset);

        $gallerySources = [];
        foreach ($validatedSections as $entry) {
            if ($entry['type'] === WebsiteSection::TYPE_GALLERY) {
                $gallerySources = $entry['gallery_sources'];
                break;
            }
        }

        $createdFiles = [];

        try {
            $publishedImages = $this->prepareSanitizedPublicImages($website->id, $gallerySources, $createdFiles);
        } catch (RuntimeException $e) {
            $this->deleteStorageFiles($createdFiles);

            return [
                'ok' => false,
                'outdated' => false,
                'error' => $e->getMessage(),
            ];
        }

        $businessName = $this->generationService->firstConfirmedValue($initialDataset['facts'], 'business_name')
            ?? (string) ($website->business->name ?? 'Business Website');

        $newSnapshot = $this->buildPublishedSnapshot(
            $website->theme,
            $businessName,
            $validatedSections,
            $publishedImages,
            $initialContentHash
        );

        $previousPublishedImages = is_array($website->published_content['images'] ?? null)
            ? $website->published_content['images']
            : [];

        try {
            $txResult = DB::transaction(function () use ($website, $initialDataset, $initialContentHash, $newSnapshot): array {
                $lockedBusiness = Business::whereKey($website->business_id)->lockForUpdate()->firstOrFail();
                $lockedWebsite = Website::whereKey($website->id)->lockForUpdate()->firstOrFail();
                $lockedWebsite->setRelation('business', $lockedBusiness);
                $lockedWebsite->setRelation(
                    'sections',
                    $lockedWebsite->sections()->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get()
                );

                $freshEligibility = $this->verifyPublishEligibility($lockedWebsite);
                if (! $freshEligibility['eligible']) {
                    return [
                        'ok' => false,
                        'outdated' => $freshEligibility['outdated'],
                        'error' => implode(' ', $freshEligibility['reasons']),
                    ];
                }

                $freshDataset = $freshEligibility['dataset'];
                $freshContentHash = $this->computeDraftContentHash($lockedWebsite, $freshDataset);

                if (! hash_equals($initialDataset['hash'], $freshDataset['hash'])
                    || ! hash_equals($initialContentHash, $freshContentHash)) {
                    return [
                        'ok' => false,
                        'outdated' => false,
                        'error' => 'Website draft or confirmed business facts changed while publishing. Please review and try again.',
                    ];
                }

                $lockedWebsite->published_content = $newSnapshot;
                $lockedWebsite->status = Website::STATUS_PUBLISHED;
                $lockedWebsite->published_at = now();
                $lockedWebsite->save();

                return ['ok' => true, 'website' => $lockedWebsite];
            });
        } catch (\Throwable $e) {
            $this->deleteStorageFiles($createdFiles);

            return [
                'ok' => false,
                'outdated' => false,
                'error' => 'Unable to save published website snapshot. Previous live version (if any) was preserved.',
            ];
        }

        if (! $txResult['ok']) {
            $this->deleteStorageFiles($createdFiles);

            return $txResult;
        }

        $obsoletePaths = $this->imagePathsFromMetadata($website->id, $previousPublishedImages);
        $this->deleteStorageFiles($obsoletePaths);

        return $txResult;
    }

    /**
     * Unpublish an active website cleanly while preserving all private draft data and slug.
     *
     * @return array{ok: bool, website?: Website, error?: string}
     */
    public function unpublish(Website $website): array
    {
        $previousImages = [];

        $updated = DB::transaction(function () use ($website, &$previousImages): Website {
            $locked = Website::whereKey($website->id)->lockForUpdate()->firstOrFail();
            $previousImages = is_array($locked->published_content['images'] ?? null)
                ? $locked->published_content['images']
                : [];

            $locked->status = Website::STATUS_DRAFT;
            $locked->published_content = null;
            $locked->published_at = null;
            $locked->save();

            return $locked;
        });

        $this->deleteStorageFiles($this->imagePathsFromMetadata($updated->id, $previousImages));

        return [
            'ok' => true,
            'website' => $updated,
        ];
    }

    public static function publicImageStoragePath(int $websiteId, string $token, string $ext): ?string
    {
        if (! preg_match('/^[a-f0-9]{32}$/', $token)) {
            return null;
        }

        if (! in_array($ext, ['jpg', 'png', 'webp'], true)) {
            return null;
        }

        return "published-websites/{$websiteId}/{$token}.{$ext}";
    }

    /**
     * Revalidate a single visible section strictly against current confirmed facts/photos.
     *
     * @param  array{facts: array<int, array{id: int, fact_ids: array<int, int>, field: string, value: string}>, by_id: array<int, array{id: int, fact_ids: array<int, int>, field: string, value: string}>}  $dataset
     * @return array{ok: bool, error?: string, data?: array{type: string, sort_order: int, content: array<string, mixed>, gallery_sources: array<int, array{source: BusinessSource, alt: string}>}}
     */
    private function revalidateVisibleSection(Business $business, WebsiteSection $section, array $dataset): array
    {
        $type = $section->type;
        if (! in_array($type, WebsiteSection::ALLOWED_TYPES, true)) {
            return ['ok' => false, 'error' => "Unsupported section type '{$type}' cannot be published."];
        }

        $content = is_array($section->content) ? $section->content : [];
        $layout = (string) ($content['layout'] ?? '');
        $allowedLayouts = WebsiteSection::ALLOWED_LAYOUTS[$type] ?? [];

        if (! in_array($layout, $allowedLayouts, true)) {
            return ['ok' => false, 'error' => "Section '{$type}' uses an unsupported layout."];
        }

        $headingKey = $this->generationService->sectionHeadingKey($content, $type);
        if (! array_key_exists($headingKey, WebsiteSection::HEADING_MAP)) {
            return ['ok' => false, 'error' => "Section '{$type}' uses an unsupported heading."];
        }

        if ($type === WebsiteSection::TYPE_GALLERY) {
            return $this->revalidateGallerySection($business, $section, $headingKey, $layout);
        }

        $rawFactIds = $this->orderedFactIdsFromContent($content);
        $allowedFields = WebsiteGenerationService::SECTION_ALLOWED_FIELDS[$type] ?? [];
        $sectionFacts = [];
        $seenBuckets = [];

        foreach ($rawFactIds as $factId) {
            $entry = $dataset['by_id'][$factId] ?? null;
            if ($entry === null) {
                return ['ok' => false, 'error' => "Section '{$type}' references missing, rejected, or unconfirmed information."];
            }

            if (! in_array($entry['field'], $allowedFields, true)) {
                return ['ok' => false, 'error' => "Section '{$type}' contains an incompatible fact field '{$entry['field']}'."];
            }

            if (! isset($seenBuckets[$entry['id']])) {
                $seenBuckets[$entry['id']] = true;
                $sectionFacts[] = $entry;
            }
        }

        if ($type !== WebsiteSection::TYPE_HERO && count($sectionFacts) === 0) {
            return ['ok' => false, 'error' => "Visible section '{$type}' has no confirmed business facts. Remove or hide empty sections before publishing."];
        }

        $rebuilt = $this->generationService->buildSectionContent($type, $headingKey, $layout, $sectionFacts, $dataset['facts']);
        if ($rebuilt === null) {
            return ['ok' => false, 'error' => "Visible section '{$type}' cannot be built from current confirmed facts."];
        }

        if ($this->normalizePublicSectionContent($type, $content) !== $this->normalizePublicSectionContent($type, $rebuilt)) {
            return ['ok' => false, 'error' => "Visible section '{$type}' contains content that does not match confirmed business facts. Synchronize or re-save the section first."];
        }

        return [
            'ok' => true,
            'data' => [
                'type' => $type,
                'sort_order' => (int) $section->sort_order,
                'content' => $rebuilt,
                'gallery_sources' => [],
            ],
        ];
    }

    /**
     * @return array{ok: bool, error?: string, data?: array{type: string, sort_order: int, content: array<string, mixed>, gallery_sources: array<int, array{source: BusinessSource, alt: string}>}}
     */
    private function revalidateGallerySection(Business $business, WebsiteSection $section, string $headingKey, string $layout): array
    {
        $content = is_array($section->content) ? $section->content : [];
        $items = $content['items'] ?? [];

        if (! is_array($items) || count($items) === 0) {
            return ['ok' => false, 'error' => 'Visible Gallery section has no selected photos. Hide it or select photos before publishing.'];
        }

        $sourceIds = [];
        foreach ($items as $item) {
            if (! is_array($item) || empty($item['source_id'])) {
                return ['ok' => false, 'error' => 'Gallery contains an invalid photo entry.'];
            }
            $sourceIds[] = (int) $item['source_id'];
        }

        $sourcesById = $business->sources()
            ->whereIn('id', $sourceIds)
            ->where('type', BusinessSource::TYPE_IMAGE)
            ->where('identity_status', '!=', BusinessSource::IDENTITY_REJECTED)
            ->whereNotNull('file_path')
            ->get()
            ->keyBy('id');

        $gallerySources = [];

        foreach ($items as $index => $item) {
            $id = (int) $item['source_id'];
            $source = $sourcesById->get($id);

            if ($source === null || ! Storage::disk('local')->exists((string) $source->file_path)) {
                return ['ok' => false, 'error' => 'One or more gallery photos are missing, rejected, or do not belong to this business.'];
            }

            $altText = is_string($item['alt'] ?? null) && trim($item['alt']) !== ''
                ? trim($item['alt'])
                : ($business->name ?: 'Business').' photo '.($index + 1);

            $gallerySources[] = [
                'source' => $source,
                'alt' => $altText,
            ];
        }

        return [
            'ok' => true,
            'data' => [
                'type' => WebsiteSection::TYPE_GALLERY,
                'sort_order' => (int) $section->sort_order,
                'content' => [
                    'heading' => WebsiteSection::HEADING_MAP[$headingKey] ?? 'Gallery',
                    'layout' => $layout,
                ],
                'gallery_sources' => $gallerySources,
            ],
        ];
    }

    /**
     * Re-encode approved private images using GD to strip embedded metadata and store tokenized public copies.
     *
     * @param  array<int, array{source: BusinessSource, alt: string}>  $gallerySources
     * @param  array<int, string>  $createdFiles
     * @return array<int, array{source_id: int, token: string, ext: string, mime_type: string, alt: string}>
     */
    private function prepareSanitizedPublicImages(int $websiteId, array $gallerySources, array &$createdFiles): array
    {
        if (count($gallerySources) === 0) {
            return [];
        }

        if (! extension_loaded('gd')) {
            throw new RuntimeException('Image sanitization requires the PHP GD extension.');
        }

        $prepared = [];

        foreach ($gallerySources as $entry) {
            /** @var BusinessSource $source */
            $source = $entry['source'];
            $rawBytes = Storage::disk('local')->get((string) $source->file_path);

            if (! is_string($rawBytes) || $rawBytes === '') {
                throw new RuntimeException('Selected gallery photo could not be read from storage.');
            }

            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $detectedMime = strtolower((string) $finfo->buffer($rawBytes));

            $format = match ($detectedMime) {
                'image/jpeg' => ['ext' => 'jpg', 'mime' => 'image/jpeg'],
                'image/png' => ['ext' => 'png', 'mime' => 'image/png'],
                'image/webp' => ['ext' => 'webp', 'mime' => 'image/webp'],
                default => null,
            };

            if ($format === null) {
                throw new RuntimeException('Unsupported gallery image format detected during publication.');
            }

            $dimensions = @getimagesizefromstring($rawBytes);
            if (! is_array($dimensions) || $dimensions[0] < 1 || $dimensions[1] < 1) {
                throw new RuntimeException('Selected gallery photo failed image integrity verification.');
            }

            $width = (int) $dimensions[0];
            $height = (int) $dimensions[1];

            if ($width > self::MAX_IMAGE_WIDTH || $height > self::MAX_IMAGE_HEIGHT || ($width * $height) > self::MAX_IMAGE_PIXELS) {
                throw new RuntimeException('Selected gallery photo exceeds safe pixel dimension limits.');
            }

            $decoded = @imagecreatefromstring($rawBytes);
            if (! ($decoded instanceof \GdImage)) {
                throw new RuntimeException('Selected gallery photo could not be decoded safely.');
            }

            $canvas = imagecreatetruecolor($width, $height);
            if (! ($canvas instanceof \GdImage)) {
                imagedestroy($decoded);
                throw new RuntimeException('Failed to allocate sanitized image buffer.');
            }

            if (in_array($format['ext'], ['png', 'webp'], true)) {
                imagealphablending($canvas, false);
                imagesavealpha($canvas, true);
                $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
                imagefill($canvas, 0, 0, $transparent);
            }

            imagecopyresampled($canvas, $decoded, 0, 0, 0, 0, $width, $height, $width, $height);
            imagedestroy($decoded);

            ob_start();
            $encodedOk = match ($format['ext']) {
                'jpg' => imagejpeg($canvas, null, 88),
                'png' => imagepng($canvas, null, 6),
                'webp' => function_exists('imagewebp') ? imagewebp($canvas, null, 85) : false,
            };
            $sanitizedBytes = ob_get_clean();
            imagedestroy($canvas);

            if (! $encodedOk || ! is_string($sanitizedBytes) || $sanitizedBytes === '') {
                throw new RuntimeException('Failed to create sanitized public copy of a selected gallery photo.');
            }

            $token = bin2hex(random_bytes(16));
            $storagePath = self::publicImageStoragePath($websiteId, $token, $format['ext']);
            if ($storagePath === null || ! Storage::disk('local')->put($storagePath, $sanitizedBytes)) {
                throw new RuntimeException('Failed to store sanitized public image copy.');
            }

            $createdFiles[] = $storagePath;

            $prepared[] = [
                'source_id' => $source->id,
                'token' => $token,
                'ext' => $format['ext'],
                'mime_type' => $format['mime'],
                'alt' => $entry['alt'],
            ];
        }

        return $prepared;
    }

    /**
     * Strip internal IDs/keys and normalize display fields for deterministic snapshot comparison.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    private function normalizePublicSectionContent(string $type, array $content): array
    {
        return match ($type) {
            WebsiteSection::TYPE_HERO => [
                'heading' => (string) ($content['heading'] ?? ''),
                'location' => $content['location'] ?? null,
                'category' => $content['category'] ?? null,
                'subtitle' => $content['subtitle'] ?? null,
                'layout' => (string) ($content['layout'] ?? 'centered'),
            ],
            WebsiteSection::TYPE_ABOUT => [
                'heading' => (string) ($content['heading'] ?? 'About Us'),
                'category' => $content['category'] ?? null,
                'paragraphs' => array_values(array_map('strval', $content['paragraphs'] ?? [])),
                'layout' => (string) ($content['layout'] ?? 'simple'),
            ],
            WebsiteSection::TYPE_SERVICES, WebsiteSection::TYPE_PRODUCTS => [
                'heading' => (string) ($content['heading'] ?? ''),
                'layout' => (string) ($content['layout'] ?? 'cards'),
                'items' => array_values(array_map(
                    fn ($item) => ['name' => (string) ($item['name'] ?? '')],
                    is_array($content['items'] ?? null) ? $content['items'] : []
                )),
            ],
            WebsiteSection::TYPE_PRICING => [
                'heading' => (string) ($content['heading'] ?? 'Pricing'),
                'layout' => (string) ($content['layout'] ?? 'list'),
                'items' => array_values(array_map(
                    fn ($item) => ['label' => (string) ($item['label'] ?? '')],
                    is_array($content['items'] ?? null) ? $content['items'] : []
                )),
            ],
            WebsiteSection::TYPE_BUSINESS_HOURS => [
                'heading' => (string) ($content['heading'] ?? 'Opening Hours'),
                'hours' => (string) ($content['hours'] ?? ''),
                'layout' => (string) ($content['layout'] ?? 'simple'),
            ],
            WebsiteSection::TYPE_LOCATION => [
                'heading' => (string) ($content['heading'] ?? 'Visit Us'),
                'address' => $content['address'] ?? null,
                'city' => $content['city'] ?? null,
                'layout' => (string) ($content['layout'] ?? 'simple'),
            ],
            WebsiteSection::TYPE_CONTACT => [
                'heading' => (string) ($content['heading'] ?? 'Contact Us'),
                'phone' => $content['phone'] ?? null,
                'email' => $content['email'] ?? null,
                'website' => $content['website'] ?? null,
                'layout' => (string) ($content['layout'] ?? 'simple'),
            ],
            WebsiteSection::TYPE_SOCIAL_LINKS => [
                'heading' => (string) ($content['heading'] ?? 'Connect With Us'),
                'layout' => (string) ($content['layout'] ?? 'simple'),
                'links' => array_values(array_map(
                    fn ($item) => ['url' => (string) ($item['url'] ?? '')],
                    is_array($content['links'] ?? null) ? $content['links'] : []
                )),
            ],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $content
     * @return array<int, int>
     */
    private function orderedFactIdsFromContent(array $content): array
    {
        $ids = [];

        foreach (['items', 'links'] as $nestedKey) {
            if (is_array($content[$nestedKey] ?? null)) {
                foreach ($content[$nestedKey] as $entry) {
                    if (is_array($entry['fact_ids'] ?? null)) {
                        foreach ($entry['fact_ids'] as $id) {
                            $ids[] = (int) $id;
                        }
                    }
                }
            }
        }

        if (is_array($content['fact_ids'] ?? null)) {
            foreach ($content['fact_ids'] as $id) {
                $ids[] = (int) $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<int, array<string, mixed>>  $images
     * @return array<int, string>
     */
    private function imagePathsFromMetadata(int $websiteId, array $images): array
    {
        $paths = [];

        foreach ($images as $image) {
            $token = (string) ($image['token'] ?? '');
            $ext = (string) ($image['ext'] ?? '');
            $path = self::publicImageStoragePath($websiteId, $token, $ext);
            if ($path !== null) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    /**
     * @param  array<int, string>  $paths
     */
    private function deleteStorageFiles(array $paths): void
    {
        foreach ($paths as $path) {
            Storage::disk('local')->delete($path);
        }
    }
}
