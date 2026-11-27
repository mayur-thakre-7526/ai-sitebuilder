<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\BusinessSource;
use App\Models\Website;
use App\Models\WebsiteSection;
use App\Services\WebsiteGenerationService;
use App\Services\WebsitePublishingService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class WebsiteController extends Controller
{
    public function __construct(
        private readonly WebsiteGenerationService $generationService,
        private readonly WebsitePublishingService $publishingService
    ) {}

    public function showGenerationForm(Request $request, Business $business): View|RedirectResponse
    {
        $this->authorizeBusiness($request, $business);

        if ($business->website !== null) {
            return redirect()->route('websites.preview', $business->website);
        }

        $eligibility = $this->generationService->verifyEligibility($business);
        if (! $eligibility['eligible']) {
            return redirect()
                ->route('businesses.facts.show', $business)
                ->withErrors(['facts' => implode(' ', $eligibility['reasons'])]);
        }

        $dataset = $this->generationService->prepareApprovedDataset($business);
        $availablePhotos = $this->availablePhotos($business);

        return view('websites.generate', [
            'business' => $business,
            'facts' => $dataset['facts'],
            'availablePhotos' => $availablePhotos,
        ]);
    }

    public function generate(Request $request, Business $business): RedirectResponse
    {
        $this->authorizeBusiness($request, $business);

        if ($business->website !== null) {
            return redirect()
                ->route('websites.preview', $business->website)
                ->with('status', 'A draft website already exists for this business.');
        }

        $validated = $request->validate([
            'consent' => ['accepted'],
            'selected_images' => ['nullable', 'array', 'max:5'],
            'selected_images.*' => ['integer'],
        ], [
            'consent.accepted' => 'Please confirm permission to send your confirmed business facts to Gemini to plan your website.',
        ]);

        $selectedIds = array_values(array_unique(array_map('intval', $validated['selected_images'] ?? [])));

        if (count($selectedIds) > 0) {
            $validPhotoIds = $business->sources()
                ->whereIn('id', $selectedIds)
                ->where('type', BusinessSource::TYPE_IMAGE)
                ->where('identity_status', '!=', BusinessSource::IDENTITY_REJECTED)
                ->pluck('id')
                ->all();

            if (count($validPhotoIds) !== count($selectedIds)) {
                throw ValidationException::withMessages([
                    'selected_images' => 'One or more selected photos are invalid or do not belong to this business.',
                ]);
            }
        }

        $lock = Cache::lock("business-research-{$business->id}", 120);

        if (! $lock->get()) {
            return redirect()
                ->route('businesses.website.create', $business)
                ->withErrors(['website' => 'Another research, extraction, or generation task is currently running. Please wait and try again.']);
        }

        try {
            $result = $this->generationService->generate($business, $selectedIds);

            if (! $result['ok'] || $result['website'] === null) {
                return redirect()
                    ->route('businesses.website.create', $business)
                    ->withInput()
                    ->withErrors(['website' => $result['error'] ?? 'Website generation failed. Please try again.']);
            }

            return redirect()
                ->route('websites.preview', $result['website'])
                ->with(
                    'status',
                    $result['already_exists']
                        ? 'Loaded your existing draft website.'
                        : 'Draft website generated from your confirmed business facts.'
                );
        } finally {
            $lock->release();
        }
    }

    public function preview(Request $request, Website $website): View
    {
        $website->load(['business', 'sections']);

        if ($website->business === null || $website->business->user_id !== $request->user()->id) {
            abort(404);
        }

        $themes = config('website_themes', []);
        $themeConfig = $themes[$website->theme] ?? $themes[Website::THEME_PROFESSIONAL];
        $visibleSections = $website->sections->where('is_visible', true)->values();
        $isOutdated = $this->generationService->isWebsiteOutdated($website);

        return view('websites.preview', [
            'website' => $website,
            'business' => $website->business,
            'themeConfig' => $themeConfig,
            'sections' => $visibleSections,
            'isOutdated' => $isOutdated,
            'publishingStatus' => $this->publishingService->statusSummary($website),
            'publishEligibility' => $this->publishingService->verifyPublishEligibility($website),
        ]);
    }

    public function previewImage(Request $request, Website $website, BusinessSource $source): Response
    {
        $website->load(['business', 'sections']);

        if ($website->business === null || $website->business->user_id !== $request->user()->id) {
            abort(404);
        }

        if ($source->business_id !== $website->business_id || $source->type !== BusinessSource::TYPE_IMAGE) {
            abort(404);
        }

        // Only serve images explicitly attached to this website's gallery section.
        $gallerySection = $website->sections->firstWhere('type', WebsiteSection::TYPE_GALLERY);
        $allowedImageIds = collect($gallerySection?->content['items'] ?? [])
            ->pluck('source_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (! in_array($source->id, $allowedImageIds, true)) {
            abort(404);
        }

        $mime = strtolower((string) $source->mime_type);
        $path = (string) $source->file_path;

        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
            || $path === ''
            || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        $bytes = Storage::disk('local')->get($path);

        return response($bytes, 200, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function authorizeBusiness(Request $request, Business $business): void
    {
        if ($business->user_id !== $request->user()->id) {
            abort(404);
        }
    }

    /**
     * @return Collection<int, BusinessSource>
     */
    private function availablePhotos(Business $business)
    {
        return $business->sources()
            ->where('type', BusinessSource::TYPE_IMAGE)
            ->where('identity_status', '!=', BusinessSource::IDENTITY_REJECTED)
            ->whereIn('mime_type', ['image/jpeg', 'image/png', 'image/webp'])
            ->whereNotNull('file_path')
            ->orderBy('id')
            ->get()
            ->filter(fn (BusinessSource $source) => Storage::disk('local')->exists((string) $source->file_path))
            ->values();
    }
}
