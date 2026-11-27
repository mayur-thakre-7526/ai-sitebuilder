<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\BusinessSource;
use App\Services\WebsitePublishingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class BusinessController extends Controller
{
    private const MAX_DOCUMENTS = 5;

    private const MAX_PHOTOS = 5;

    private const MAX_DOCUMENT_KB = 10240; // 10 MB

    private const MAX_PHOTO_KB = 5120; // 5 MB

    private const MAX_COMBINED_BYTES = 26214400; // 25 MB

    private const DOCUMENT_MIMES = [
        'pdf' => ['application/pdf'],
        'txt' => ['text/plain'],
        'csv' => ['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'],
    ];

    private const PHOTO_MIMES = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
    ];

    public function create(): View
    {
        return view('businesses.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $filteredSocialLinks = $this->cleanSocialLinks($request->input('social_links', []));

        $request->merge([
            'name' => $this->normalizeOptionalText($request->input('name')),
            'city' => $this->normalizeOptionalText($request->input('city')),
            'description' => $this->normalizeOptionalText($request->input('description')),
            'website_url' => $this->normalizeOptionalText($request->input('website_url')),
            'google_business_url' => $this->normalizeOptionalText($request->input('google_business_url')),
            'social_links' => $filteredSocialLinks,
        ]);

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:3000'],
            'website_url' => ['nullable', 'string', 'max:2048', $this->httpUrlRule()],
            'google_business_url' => ['nullable', 'string', 'max:2048', $this->httpUrlRule()],
            'social_links' => ['nullable', 'array', 'max:5'],
            'social_links.*' => ['required', 'string', 'max:2048', $this->httpUrlRule()],
            'documents' => ['nullable', 'array', 'max:'.self::MAX_DOCUMENTS],
            'documents.*' => ['file', 'max:'.self::MAX_DOCUMENT_KB],
            'photos' => ['nullable', 'array', 'max:'.self::MAX_PHOTOS],
            'photos.*' => ['file', 'max:'.self::MAX_PHOTO_KB],
        ]);

        /** @var array<int, UploadedFile> $documents */
        $documents = $request->file('documents', []);
        /** @var array<int, UploadedFile> $photos */
        $photos = $request->file('photos', []);

        $this->validateUploadedFiles($documents, 'documents', self::DOCUMENT_MIMES, 'PDF, TXT, or CSV');
        $this->validateUploadedFiles($photos, 'photos', self::PHOTO_MIMES, 'JPG, JPEG, PNG, or WebP');
        $this->validateCombinedUploadSize($documents, $photos);

        $socialLinks = $this->deduplicateSocialLinks(
            $validated['social_links'] ?? [],
            $validated['website_url'] ?? null,
            $validated['google_business_url'] ?? null
        );

        $hasMeaningfulInput = ($validated['name'] ?? null) !== null
            || ($validated['city'] ?? null) !== null
            || ($validated['description'] ?? null) !== null
            || ($validated['website_url'] ?? null) !== null
            || ($validated['google_business_url'] ?? null) !== null
            || count($socialLinks) > 0
            || count($documents) > 0
            || count($photos) > 0;

        if (! $hasMeaningfulInput) {
            throw ValidationException::withMessages([
                'business' => 'Please provide at least one business detail, valid URL, or uploaded file.',
            ]);
        }

        $storedPaths = [];

        try {
            $business = DB::transaction(function () use (
                $request,
                $validated,
                $socialLinks,
                $documents,
                $photos,
                &$storedPaths
            ): Business {
                $business = $request->user()->businesses()->create([
                    'name' => $validated['name'] ?? null,
                    'city' => $validated['city'] ?? null,
                    'description' => $validated['description'] ?? null,
                ]);

                if (($validated['website_url'] ?? null) !== null) {
                    $business->sources()->create([
                        'type' => BusinessSource::TYPE_WEBSITE,
                        'url' => $validated['website_url'],
                        'status' => BusinessSource::STATUS_PENDING,
                    ]);
                }

                if (($validated['google_business_url'] ?? null) !== null) {
                    $business->sources()->create([
                        'type' => BusinessSource::TYPE_GOOGLE_BUSINESS,
                        'url' => $validated['google_business_url'],
                        'status' => BusinessSource::STATUS_PENDING,
                    ]);
                }

                foreach ($socialLinks as $socialUrl) {
                    $business->sources()->create([
                        'type' => BusinessSource::TYPE_SOCIAL_MEDIA,
                        'url' => $socialUrl,
                        'status' => BusinessSource::STATUS_PENDING,
                    ]);
                }

                foreach ($documents as $document) {
                    $storedPaths[] = $this->storeSourceFile(
                        $business,
                        $document,
                        BusinessSource::TYPE_DOCUMENT,
                        "businesses/{$business->id}/documents"
                    );
                }

                foreach ($photos as $photo) {
                    $storedPaths[] = $this->storeSourceFile(
                        $business,
                        $photo,
                        BusinessSource::TYPE_IMAGE,
                        "businesses/{$business->id}/photos"
                    );
                }

                return $business;
            });
        } catch (Throwable $exception) {
            // Remove only files written during this failed request.
            foreach ($storedPaths as $path) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }

        return redirect()
            ->route('businesses.show', $business)
            ->with('status', 'Business information saved. Sources are queued as pending.');
    }

    public function show(Request $request, Business $business): View
    {
        if ($business->user_id !== $request->user()->id) {
            abort(404);
        }

        $business->load(['sources' => fn ($query) => $query->orderBy('id'), 'website.sections']);

        $publishingStatus = null;
        if ($business->website !== null) {
            $business->website->setRelation('business', $business);
            $publishingStatus = app(WebsitePublishingService::class)->statusSummary($business->website);
        }

        return view('businesses.show', [
            'business' => $business,
            'publishingStatus' => $publishingStatus,
        ]);
    }

    private function normalizeOptionalText(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @return array<int, string>
     */
    private function cleanSocialLinks(mixed $links): array
    {
        if (! is_array($links)) {
            return [];
        }

        $cleaned = [];

        foreach ($links as $link) {
            if (! is_string($link)) {
                continue;
            }

            $trimmed = trim($link);
            if ($trimmed !== '') {
                $cleaned[] = $trimmed;
            }
        }

        return $cleaned;
    }

    /**
     * @param  array<int, string>  $socialLinks
     * @return array<int, string>
     */
    private function deduplicateSocialLinks(array $socialLinks, ?string $websiteUrl, ?string $googleBusinessUrl): array
    {
        $seen = array_filter([
            $websiteUrl !== null ? strtolower($websiteUrl) : null,
            $googleBusinessUrl !== null ? strtolower($googleBusinessUrl) : null,
        ]);

        $unique = [];

        foreach ($socialLinks as $link) {
            $normalizedKey = strtolower($link);
            if (in_array($normalizedKey, $seen, true)) {
                continue;
            }

            $seen[] = $normalizedKey;
            $unique[] = $link;
        }

        return $unique;
    }

    private function httpUrlRule(): callable
    {
        return function (string $attribute, mixed $value, callable $fail): void {
            if (! is_string($value) || $value === '') {
                return;
            }

            $isValidUrl = filter_var($value, FILTER_VALIDATE_URL) !== false;
            $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
            $host = parse_url($value, PHP_URL_HOST);

            if (! $isValidUrl || ! in_array($scheme, ['http', 'https'], true) || ! is_string($host) || $host === '') {
                $fail('Please enter a valid http:// or https:// URL.');
            }
        };
    }

    /**
     * @param  array<int, UploadedFile>  $files
     * @param  array<string, array<int, string>>  $allowedMimeMap
     */
    private function validateUploadedFiles(array $files, string $field, array $allowedMimeMap, string $label): void
    {
        foreach ($files as $index => $file) {
            if (! $file->isValid()) {
                throw ValidationException::withMessages([
                    "{$field}.{$index}" => 'One of the uploaded files failed to upload properly.',
                ]);
            }

            $extension = strtolower($file->getClientOriginalExtension());
            $detectedMime = strtolower($this->detectMimeType($file));
            $allowedMimes = $allowedMimeMap[$extension] ?? null;

            if ($allowedMimes === null || ! in_array($detectedMime, $allowedMimes, true)) {
                throw ValidationException::withMessages([
                    "{$field}.{$index}" => "Only valid {$label} files are allowed.",
                ]);
            }
        }
    }

    /**
     * @param  array<int, UploadedFile>  $documents
     * @param  array<int, UploadedFile>  $photos
     */
    private function validateCombinedUploadSize(array $documents, array $photos): void
    {
        $totalBytes = 0;

        foreach (array_merge($documents, $photos) as $file) {
            $totalBytes += (int) $file->getSize();
        }

        if ($totalBytes > self::MAX_COMBINED_BYTES) {
            throw ValidationException::withMessages([
                'documents' => 'Total combined upload size must not exceed 25 MB.',
            ]);
        }
    }

    private function storeSourceFile(Business $business, UploadedFile $file, string $type, string $directory): string
    {
        $storedPath = $file->store($directory, 'local');

        if ($storedPath === false) {
            throw new \RuntimeException('Failed to store uploaded file.');
        }

        $business->sources()->create([
            'type' => $type,
            'original_name' => $file->getClientOriginalName(),
            'file_path' => $storedPath,
            'mime_type' => $this->detectMimeType($file),
            'file_size' => $file->getSize(),
            'status' => BusinessSource::STATUS_PENDING,
        ]);

        return $storedPath;
    }

    private function detectMimeType(UploadedFile $file): string
    {
        $realPath = $file->getRealPath();

        if (is_string($realPath) && is_file($realPath)) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($realPath);

            if (is_string($mime) && $mime !== '') {
                return $mime;
            }
        }

        return (string) $file->getMimeType();
    }
}
