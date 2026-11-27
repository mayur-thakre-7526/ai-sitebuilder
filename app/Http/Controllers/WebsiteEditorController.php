<?php

namespace App\Http\Controllers;

use App\Models\Website;
use App\Models\WebsiteSection;
use App\Services\WebsiteEditorService;
use App\Services\WebsiteGenerationService;
use App\Services\WebsitePublishingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WebsiteEditorController extends Controller
{
    public function __construct(
        private readonly WebsiteEditorService $editorService,
        private readonly WebsiteGenerationService $generationService,
        private readonly WebsitePublishingService $publishingService
    ) {}

    public function edit(Request $request, Website $website): View
    {
        $website->load(['business', 'sections']);
        $this->authorizeWebsite($request, $website);

        $business = $website->business;
        $dataset = $this->generationService->prepareApprovedDataset($business);
        $availablePhotos = $this->editorService->availablePhotos($business);
        $eligibility = $this->generationService->verifyEligibility($business);
        $isOutdated = $this->generationService->isWebsiteOutdated($website);

        $sections = $website->sections->sortBy(['sort_order', 'id'])->values();
        $requestedType = $request->query('section');
        $selectedSection = is_string($requestedType)
            ? $sections->firstWhere('type', $requestedType)
            : null;
        $selectedSection ??= $sections->first();

        $themes = config('website_themes', []);
        $themeConfig = $themes[$website->theme] ?? $themes[Website::THEME_PROFESSIONAL];

        $selectedSectionFactOptions = $selectedSection !== null
            ? $this->editorService->sectionFactOptions($selectedSection->type, $dataset)
            : [];
        $selectedSectionFactIds = $selectedSection !== null
            ? $this->editorService->sectionSelectedFactIds($selectedSection, $dataset)
            : [];
        $selectedGalleryIds = $selectedSection !== null && $selectedSection->type === WebsiteSection::TYPE_GALLERY
            ? collect($selectedSection->content['items'] ?? [])->pluck('source_id')->map(fn ($id) => (int) $id)->all()
            : [];

        return view('websites.edit', [
            'website' => $website,
            'business' => $business,
            'sections' => $sections,
            'selectedSection' => $selectedSection,
            'selectedSectionHash' => $selectedSection !== null ? $this->editorService->contentHash($selectedSection) : '',
            'selectedSectionHeadingKey' => $selectedSection !== null
                ? $this->generationService->sectionHeadingKey($selectedSection->content ?? [], $selectedSection->type)
                : 'welcome',
            'selectedSectionFactOptions' => $selectedSectionFactOptions,
            'selectedSectionFactIds' => $selectedSectionFactIds,
            'selectedGalleryIds' => $selectedGalleryIds,
            'availablePhotos' => $availablePhotos,
            'availableSectionsToAdd' => $this->editorService->availableSectionsToAdd($website, $dataset, $availablePhotos),
            'confirmedFacts' => $dataset['facts'],
            'eligibility' => $eligibility,
            'isOutdated' => $isOutdated,
            'themes' => $themes,
            'themeConfig' => $themeConfig,
            'stylePreferences' => WebsiteEditorService::STYLE_PREFERENCES,
            'editorService' => $this->editorService,
            'publishingStatus' => $this->publishingService->statusSummary($website),
            'publishEligibility' => $this->publishingService->verifyPublishEligibility($website),
        ]);
    }

    public function updateTheme(Request $request, Website $website): RedirectResponse
    {
        $website->load('business');
        $this->authorizeWebsite($request, $website);

        $validated = $request->validate([
            'theme' => ['required', 'string', Rule::in(Website::ALLOWED_THEMES)],
            'current_section' => ['nullable', 'string'],
        ]);

        $result = $this->editorService->updateTheme($website, $validated['theme']);
        if (! $result['ok']) {
            return redirect()
                ->route('websites.edit', $this->editRouteParams($website, $validated['current_section'] ?? null))
                ->withErrors(['theme' => $result['error'] ?? 'Could not update theme.']);
        }

        return redirect()
            ->route('websites.edit', $this->editRouteParams($website, $validated['current_section'] ?? null))
            ->with('status', 'Website theme updated cleanly while preserving all section content.');
    }

    public function updateSection(Request $request, Website $website, WebsiteSection $section): RedirectResponse
    {
        $website->load('business');
        $this->authorizeSection($request, $website, $section);

        $allowedLayouts = WebsiteSection::ALLOWED_LAYOUTS[$section->type] ?? ['simple'];

        $validated = $request->validate([
            'heading_key' => ['required', 'string', Rule::in(array_keys(WebsiteSection::HEADING_MAP))],
            'layout' => ['required', 'string', Rule::in($allowedLayouts)],
            'fact_ids' => ['nullable', 'array'],
            'fact_ids.*' => ['integer'],
            'fact_order' => ['nullable', 'array'],
            'fact_order.*' => ['nullable', 'integer', 'min:1', 'max:999'],
            'selected_images' => ['nullable', 'array', 'max:5'],
            'selected_images.*' => ['integer'],
            'image_order' => ['nullable', 'array'],
            'image_order.*' => ['nullable', 'integer', 'min:1', 'max:999'],
            'is_visible' => ['nullable', 'boolean'],
        ]);

        $orderedFactIds = $this->sortSubmittedIds(
            array_map('intval', $validated['fact_ids'] ?? []),
            $validated['fact_order'] ?? []
        );

        $orderedImageIds = $this->sortSubmittedIds(
            array_map('intval', $validated['selected_images'] ?? []),
            $validated['image_order'] ?? []
        );

        $isVisible = (bool) ($validated['is_visible'] ?? false);

        $lock = Cache::lock("business-research-{$website->business_id}", 120);
        if (! $lock->get()) {
            return redirect()
                ->route('websites.edit', ['website' => $website, 'section' => $section->type])
                ->withErrors(['section' => 'Another research, fact confirmation, or website editing task is running. Please wait and try again.']);
        }

        try {
            $result = $this->editorService->updateSection(
                $website,
                $section,
                $validated['heading_key'],
                $validated['layout'],
                $orderedFactIds,
                $orderedImageIds,
                $isVisible
            );
        } finally {
            $lock->release();
        }

        if (! $result['ok']) {
            return redirect()
                ->route('websites.edit', ['website' => $website, 'section' => $section->type])
                ->withInput()
                ->withErrors([$result['error_field'] ?? 'section' => $result['error'] ?? 'Could not save section changes.']);
        }

        return redirect()
            ->route('websites.edit', ['website' => $website, 'section' => $section->type])
            ->with('status', "{$this->editorService->sectionTypeLabel($section->type)} section updated.");
    }

    public function addSection(Request $request, Website $website): RedirectResponse
    {
        $website->load(['business', 'sections']);
        $this->authorizeWebsite($request, $website);

        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in(WebsiteSection::ALLOWED_TYPES)],
            'heading_key' => ['nullable', 'string', Rule::in(array_keys(WebsiteSection::HEADING_MAP))],
            'layout' => ['nullable', 'string'],
        ]);

        $type = $validated['type'];
        $headingKey = $validated['heading_key'] ?? $this->generationService->defaultHeadingKeyForType($type);
        $allowedLayouts = WebsiteSection::ALLOWED_LAYOUTS[$type] ?? ['simple'];
        $layout = in_array($validated['layout'] ?? '', $allowedLayouts, true)
            ? (string) $validated['layout']
            : $allowedLayouts[0];

        $lock = Cache::lock("business-research-{$website->business_id}", 120);
        if (! $lock->get()) {
            return redirect()
                ->route('websites.edit', $website)
                ->withErrors(['add_section' => 'Another update is currently running. Please wait and try again.']);
        }

        try {
            $result = $this->editorService->addSection($website, $type, $headingKey, $layout);
        } finally {
            $lock->release();
        }

        if (! $result['ok']) {
            return redirect()
                ->route('websites.edit', $website)
                ->withErrors(['add_section' => $result['error'] ?? 'Could not add section.']);
        }

        return redirect()
            ->route('websites.edit', ['website' => $website, 'section' => $type])
            ->with('status', "{$this->editorService->sectionTypeLabel($type)} section added to your website.");
    }

    public function toggleVisibility(Request $request, Website $website, WebsiteSection $section): RedirectResponse
    {
        $website->load('business');
        $this->authorizeSection($request, $website, $section);

        $validated = $request->validate([
            'is_visible' => ['required', 'boolean'],
            'current_section' => ['nullable', 'string'],
        ]);

        $result = $this->editorService->toggleVisibility($website, $section, (bool) $validated['is_visible']);
        $targetSection = $validated['current_section'] ?? $section->type;

        if (! $result['ok']) {
            return redirect()
                ->route('websites.edit', $this->editRouteParams($website, $targetSection))
                ->withErrors(['visibility' => $result['error'] ?? 'Could not change section visibility.']);
        }

        $label = $this->editorService->sectionTypeLabel($section->type);
        $stateText = ((bool) $validated['is_visible']) ? 'visible' : 'hidden';

        return redirect()
            ->route('websites.edit', $this->editRouteParams($website, $targetSection))
            ->with('status', "{$label} section is now {$stateText}.");
    }

    public function moveSection(Request $request, Website $website, WebsiteSection $section): RedirectResponse
    {
        $website->load('business');
        $this->authorizeSection($request, $website, $section);

        $validated = $request->validate([
            'direction' => ['required', 'string', Rule::in(['up', 'down'])],
            'current_section' => ['nullable', 'string'],
        ]);

        $result = $this->editorService->moveSection($website, $section, $validated['direction']);
        $targetSection = $validated['current_section'] ?? $section->type;

        if (! $result['ok']) {
            return redirect()
                ->route('websites.edit', $this->editRouteParams($website, $targetSection))
                ->withErrors(['section_order' => $result['error'] ?? 'Could not reorder section.']);
        }

        return redirect()
            ->route('websites.edit', $this->editRouteParams($website, $targetSection))
            ->with('status', 'Section order updated.');
    }

    public function regenerateSection(Request $request, Website $website, WebsiteSection $section): RedirectResponse
    {
        $website->load('business');
        $this->authorizeSection($request, $website, $section);

        $validated = $request->validate([
            'ai_consent' => ['accepted'],
            'style_preference' => ['nullable', 'string', Rule::in(array_keys(WebsiteEditorService::STYLE_PREFERENCES))],
            'expected_section_hash' => ['nullable', 'string', 'size:64'],
        ], [
            'ai_consent.accepted' => 'Please confirm permission to send confirmed facts for this section to Gemini.',
        ]);

        $style = $validated['style_preference'] ?? 'professional';
        $expectedHash = (string) ($validated['expected_section_hash'] ?? '');

        $lock = Cache::lock("business-research-{$website->business_id}", 120);
        if (! $lock->get()) {
            return redirect()
                ->route('websites.edit', ['website' => $website, 'section' => $section->type])
                ->withErrors(['regenerate' => 'Another research, fact update, or AI task is currently running. Please wait and try again.']);
        }

        try {
            $result = $this->editorService->regenerateSection($website, $section, $style, $expectedHash);
        } finally {
            $lock->release();
        }

        if (! $result['ok']) {
            return redirect()
                ->route('websites.edit', ['website' => $website, 'section' => $section->type])
                ->withErrors(['regenerate' => $result['error'] ?? 'Failed to regenerate section with Gemini.']);
        }

        if ($result['unchanged'] ?? false) {
            return redirect()
                ->route('websites.edit', ['website' => $website, 'section' => $section->type])
                ->with('status', 'Gemini suggested the same valid configuration for this section. No changes were needed.');
        }

        return redirect()
            ->route('websites.edit', ['website' => $website, 'section' => $section->type])
            ->with('status', "{$this->editorService->sectionTypeLabel($section->type)} section regenerated from confirmed business facts.");
    }

    public function synchronize(Request $request, Website $website): RedirectResponse
    {
        $website->load('business');
        $this->authorizeWebsite($request, $website);

        $currentSection = is_string($request->input('current_section')) ? $request->input('current_section') : null;

        $lock = Cache::lock("business-research-{$website->business_id}", 120);
        if (! $lock->get()) {
            return redirect()
                ->route('websites.edit', $this->editRouteParams($website, $currentSection))
                ->withErrors(['synchronize' => 'Another research, fact confirmation, or website editing task is currently running. Please wait and try again.']);
        }

        try {
            $result = $this->editorService->synchronizeWebsite($website);
        } finally {
            $lock->release();
        }

        if (! $result['ok']) {
            return redirect()
                ->route('websites.edit', $this->editRouteParams($website, $currentSection))
                ->withErrors(['synchronize' => $result['error'] ?? 'Could not synchronize website draft.']);
        }

        $hiddenNotices = $result['hidden_sections'] ?? [];
        $message = 'Website draft synchronized with your latest confirmed business facts.';
        if (count($hiddenNotices) > 0) {
            $message .= ' '.implode(' ', $hiddenNotices);
        }

        return redirect()
            ->route('websites.edit', $this->editRouteParams($website, $currentSection))
            ->with('status', $message);
    }

    private function authorizeWebsite(Request $request, Website $website): void
    {
        if ($website->business === null || $website->business->user_id !== $request->user()->id) {
            abort(404);
        }
    }

    private function authorizeSection(Request $request, Website $website, WebsiteSection $section): void
    {
        $this->authorizeWebsite($request, $website);

        if ($section->website_id !== $website->id) {
            abort(404);
        }
    }

    /**
     * @param  array<int, int>  $selectedIds
     * @param  array<int|string, mixed>  $orderMap
     * @return array<int, int>
     */
    private function sortSubmittedIds(array $selectedIds, array $orderMap): array
    {
        $indexed = [];

        foreach (array_values(array_unique($selectedIds)) as $position => $id) {
            $rawOrder = $orderMap[$id] ?? ($orderMap[(string) $id] ?? null);
            $order = is_numeric($rawOrder) ? (int) $rawOrder : (1000 + $position);
            $indexed[] = [
                'id' => $id,
                'order' => $order,
                'position' => $position,
            ];
        }

        usort($indexed, fn (array $a, array $b) => [$a['order'], $a['position']] <=> [$b['order'], $b['position']]);

        return array_column($indexed, 'id');
    }

    /**
     * @return array<string, mixed>
     */
    private function editRouteParams(Website $website, ?string $sectionType): array
    {
        $params = ['website' => $website];
        if (is_string($sectionType) && in_array($sectionType, WebsiteSection::ALLOWED_TYPES, true)) {
            $params['section'] = $sectionType;
        }

        return $params;
    }
}
