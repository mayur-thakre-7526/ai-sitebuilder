<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\BusinessSource;
use App\Services\SourceExtractionService;
use App\Services\WebSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class ResearchController extends Controller
{
    private const SCREENSHOT_MIMES = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
    ];

    public function __construct(
        private readonly SourceExtractionService $extractionService,
        private readonly WebSearchService $webSearchService
    ) {}

    public function show(Request $request, Business $business): View
    {
        $this->authorizeBusiness($request, $business);

        $business->load(['sources' => fn ($query) => $query->orderBy('id')]);

        $submittedSources = $business->sources->where('type', '!=', BusinessSource::TYPE_WEB_SEARCH);
        $searchSources = $business->sources->where('type', BusinessSource::TYPE_WEB_SEARCH);

        return view('businesses.research', [
            'business' => $business,
            'submittedSources' => $submittedSources,
            'searchSources' => $searchSources,
        ]);
    }

    public function start(Request $request, Business $business): RedirectResponse|JsonResponse
    {
        $this->authorizeBusiness($request, $business);

        $validated = $request->validate([
            'consent' => ['accepted'],
            'confirmed_name' => ['nullable', 'string', 'max:255'],
            'confirmed_city' => ['nullable', 'string', 'max:150'],
        ], [
            'consent.accepted' => 'Please confirm permission to send your submitted details and files to the configured AI and search providers.',
        ]);

        $lock = Cache::lock("business-research-{$business->id}", 120);

        if (! $lock->get()) {
            $message = 'Research is already running for this business. Please wait for the current run to finish.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 409);
            }

            return redirect()
                ->route('businesses.research.show', $business)
                ->withErrors(['research' => $message]);
        }

        try {
            $confirmedName = isset($validated['confirmed_name']) ? trim((string) $validated['confirmed_name']) : '';
            if ($confirmedName !== '' && trim((string) $business->name) === '') {
                $business->name = $confirmedName;
            }

            $confirmedCity = isset($validated['confirmed_city']) ? trim((string) $validated['confirmed_city']) : '';
            if ($confirmedCity !== '' && trim((string) $business->city) === '') {
                $business->city = $confirmedCity;
            }

            $business->facts_confirmed_at = null;
            $business->status = Business::STATUS_RESEARCHING;
            $business->save();

            $pendingSources = $business->sources()
                ->whereIn('type', [
                    BusinessSource::TYPE_WEBSITE,
                    BusinessSource::TYPE_SOCIAL_MEDIA,
                    BusinessSource::TYPE_GOOGLE_BUSINESS,
                    BusinessSource::TYPE_DOCUMENT,
                    BusinessSource::TYPE_IMAGE,
                ])
                ->where('status', BusinessSource::STATUS_PENDING)
                ->orderBy('id')
                ->get();

            foreach ($pendingSources as $source) {
                $this->extractionService->process($source);
            }

            $searchResult = $this->webSearchService->searchForBusiness($business);
            $this->refreshBusinessResearchStatus($business, $searchResult);

            if ($request->expectsJson()) {
                return response()->json([
                    'status' => $business->status,
                    'search' => $searchResult,
                ]);
            }

            $redirect = redirect()->route('businesses.research.show', $business);

            if ($searchResult['needs_identity']) {
                return $redirect
                    ->with('status', 'Submitted sources have been processed.')
                    ->with('identity_prompt', $searchResult['error']);
            }

            if (! $searchResult['ok'] || ($searchResult['empty_results'] ?? false)) {
                return $redirect
                    ->with('status', 'Source extraction finished with partial results.')
                    ->with('research_warning', $searchResult['error']);
            }

            return $redirect->with('status', 'Research completed. Review the unverified evidence below before fact confirmation.');
        } finally {
            $lock->release();
        }
    }

    public function processSource(Request $request, Business $business, BusinessSource $source): RedirectResponse|JsonResponse
    {
        return $this->runSingleSource($request, $business, $source);
    }

    public function retrySource(Request $request, Business $business, BusinessSource $source): RedirectResponse|JsonResponse
    {
        return $this->runSingleSource($request, $business, $source);
    }

    public function addManualSource(Request $request, Business $business): RedirectResponse
    {
        $this->authorizeBusiness($request, $business);

        $validated = $request->validate([
            'source_label' => ['nullable', 'string', 'max:120'],
            'manual_text' => ['nullable', 'string', 'max:5000'],
            'screenshot' => ['nullable', 'file', 'max:5120'],
        ]);

        $label = isset($validated['source_label']) ? trim((string) $validated['source_label']) : '';
        $manualText = isset($validated['manual_text']) ? trim((string) $validated['manual_text']) : '';
        /** @var ?UploadedFile $screenshot */
        $screenshot = $request->file('screenshot');

        if ($manualText === '' && $screenshot === null) {
            throw ValidationException::withMessages([
                'manual_text' => 'Please paste business information or upload a screenshot.',
            ]);
        }

        if ($screenshot !== null) {
            $this->validateScreenshot($screenshot);
        }

        $storedPath = null;

        try {
            DB::transaction(function () use ($business, $label, $manualText, $screenshot, &$storedPath): void {
                if ($manualText !== '') {
                    $business->sources()->create([
                        'type' => BusinessSource::TYPE_MANUAL,
                        'original_name' => $label !== '' ? $label : 'Manual business note',
                        'extracted_text' => $manualText,
                        'status' => BusinessSource::STATUS_PROCESSED,
                        'processed_at' => now(),
                    ]);
                }

                if ($screenshot !== null) {
                    $storedPath = $screenshot->store("businesses/{$business->id}/photos", 'local');

                    if ($storedPath === false) {
                        throw new \RuntimeException('Failed to store uploaded screenshot.');
                    }

                    $business->sources()->create([
                        'type' => BusinessSource::TYPE_IMAGE,
                        'original_name' => $screenshot->getClientOriginalName(),
                        'file_path' => $storedPath,
                        'mime_type' => $this->detectMimeType($screenshot),
                        'file_size' => $screenshot->getSize(),
                        'status' => BusinessSource::STATUS_PENDING,
                    ]);
                }
            });
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }

            throw $exception;
        }

        $business->invalidateFactConfirmation();

        return redirect()
            ->route('businesses.research.show', $business)
            ->with('status', 'Manual business information added.');
    }

    private function runSingleSource(Request $request, Business $business, BusinessSource $source): RedirectResponse|JsonResponse
    {
        $this->authorizeBusiness($request, $business);

        if ($source->business_id !== $business->id) {
            abort(404);
        }

        $request->validate([
            'consent' => ['accepted'],
        ], [
            'consent.accepted' => 'Please confirm external processing consent before processing this source.',
        ]);

        $lock = Cache::lock("business-source-{$source->id}", 60);

        if (! $lock->get()) {
            $message = 'This source is already being processed. Please wait a moment.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 409);
            }

            return redirect()
                ->route('businesses.research.show', $business)
                ->withErrors(['research' => $message]);
        }

        try {
            $updatedSource = $this->extractionService->process($source);
            $business->invalidateFactConfirmation();
            $this->refreshBusinessResearchStatus($business);

            if ($request->expectsJson()) {
                return response()->json([
                    'source' => [
                        'id' => $updatedSource->id,
                        'status' => $updatedSource->status,
                        'error_message' => $updatedSource->error_message,
                    ],
                    'business_status' => $business->status,
                ]);
            }

            return redirect()
                ->route('businesses.research.show', $business)
                ->with('status', 'Source processing finished with status: '.$updatedSource->status.'.');
        } finally {
            $lock->release();
        }
    }

    private function authorizeBusiness(Request $request, Business $business): void
    {
        if ($business->user_id !== $request->user()->id) {
            abort(404);
        }
    }

    /**
     * @param  ?array{ok: bool, needs_identity: bool, created_count: int, empty_results?: bool, error: ?string}  $searchResult
     */
    private function refreshBusinessResearchStatus(Business $business, ?array $searchResult = null): void
    {
        $sources = $business->sources()->get();
        $hasProcessed = $sources->where('status', BusinessSource::STATUS_PROCESSED)->isNotEmpty();
        $hasPending = $sources->where('status', BusinessSource::STATUS_PENDING)->isNotEmpty();
        $hasIssues = $sources->whereIn('status', [BusinessSource::STATUS_BLOCKED, BusinessSource::STATUS_FAILED])->isNotEmpty();

        if ($searchResult !== null && (! $searchResult['ok'] || ($searchResult['empty_results'] ?? false))) {
            $business->status = $hasProcessed
                ? Business::STATUS_RESEARCH_PARTIAL
                : Business::STATUS_NEEDS_INFORMATION;
            $business->save();

            return;
        }

        if ($hasIssues || $hasPending) {
            $business->status = $hasProcessed
                ? Business::STATUS_RESEARCH_PARTIAL
                : Business::STATUS_NEEDS_INFORMATION;
        } elseif ($hasProcessed) {
            $business->status = Business::STATUS_RESEARCH_COMPLETED;
        } else {
            $business->status = Business::STATUS_NEEDS_INFORMATION;
        }

        $business->save();
    }

    private function validateScreenshot(UploadedFile $file): void
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                'screenshot' => 'The uploaded screenshot failed to upload properly.',
            ]);
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $detectedMime = strtolower($this->detectMimeType($file));
        $allowed = self::SCREENSHOT_MIMES[$extension] ?? null;

        if ($allowed === null || ! in_array($detectedMime, $allowed, true)) {
            throw ValidationException::withMessages([
                'screenshot' => 'Only valid JPG, JPEG, PNG, or WebP screenshots are allowed.',
            ]);
        }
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
