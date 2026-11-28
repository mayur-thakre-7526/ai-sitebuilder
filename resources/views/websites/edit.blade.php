@extends('layouts.app')

@section('title', 'Edit Website — '.($business->name ?: 'Business Site'))

@section('content')
    @php
        $allowedLayouts = $selectedSection !== null
            ? (\App\Models\WebsiteSection::ALLOWED_LAYOUTS[$selectedSection->type] ?? ['simple'])
            : [];
        $currentLayout = $selectedSection !== null
            ? (string) ($selectedSection->content['layout'] ?? ($allowedLayouts[0] ?? 'simple'))
            : 'simple';
        $orderedFactOptionList = collect($selectedSectionFactOptions)->sortBy(function (array $fact) use ($selectedSectionFactIds): array {
            $pos = array_search($fact['id'], $selectedSectionFactIds, true);

            return [$pos === false ? 9999 : $pos, $fact['field'], $fact['id']];
        })->values();
        $orderedPhotosList = $availablePhotos->sortBy(function ($photo) use ($selectedGalleryIds): array {
            $pos = array_search($photo->id, $selectedGalleryIds, true);

            return [$pos === false ? 9999 : $pos, $photo->id];
        })->values();
        $visibleSectionsForPreview = $sections->where('is_visible', true)->values();
    @endphp

    <section aria-labelledby="editor-heading" class="py-8 sm:py-12">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <x-workflow-steps :business="$business" current="edit" />

            {{-- Top Editor Toolbar --}}
            <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-5 shadow-xs sm:p-6">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs font-semibold uppercase tracking-wider text-[#4F46E5]">Website Editor</span>
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $publishingStatus['badge_class'] }}">
                                {{ $publishingStatus['label'] }}
                            </span>
                            <span class="rounded-full bg-[#EEF2FF] px-2.5 py-0.5 text-xs font-semibold text-[#4F46E5]">
                                Theme: {{ $themeConfig['label'] ?? ucfirst($website->theme) }}
                            </span>
                        </div>
                        <h1 id="editor-heading" class="mt-1.5 text-2xl font-bold tracking-tight text-[#0F172A]">
                            {{ $business->name ?: 'Business Website' }}
                        </h1>
                        <p class="mt-0.5 text-xs text-[#64748B]">
                            Draft slug: <span class="font-mono text-[#0F172A]">{{ $website->slug }}</span> &middot;
                            Content stays grounded strictly in owner-confirmed business facts.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5">
                        <a
                            href="{{ route('dashboard') }}"
                            class="inline-flex items-center justify-center rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2 text-xs font-semibold text-[#0F172A] hover:bg-[#F8FAFC] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                        >
                            Back to Dashboard
                        </a>
                        <a
                            href="{{ route('businesses.facts.show', $business) }}"
                            class="inline-flex items-center justify-center rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2 text-xs font-semibold text-[#0F172A] hover:bg-[#F8FAFC] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                        >
                            Review Business Facts
                        </a>
                        <a
                            href="{{ route('websites.preview', $website) }}"
                            class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-4 py-2 text-xs font-semibold text-white shadow-xs hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                        >
                            View Preview
                        </a>
                    </div>
                </div>
            </div>

            {{-- Flash Status & Validation Errors --}}
            @if (session('status'))
                <div role="status" class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900">
                    {{ session('status') }}
                </div>
            @endif

            @if ($errors->any())
                <div role="alert" class="mt-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    <ul class="list-disc space-y-1 pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Outdated Draft Alert & Explicit Synchronization --}}
            @if ($isOutdated)
                <div role="alert" class="mt-5 rounded-2xl border border-amber-300 bg-amber-50 p-5 text-sm text-amber-950">
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 class="font-bold text-amber-950">Draft website is out of date</h2>
                            <p class="mt-1 text-amber-900">
                                Your confirmed business facts changed or require re-approval since this draft was saved. Stale drafts cannot be published until synchronized.
                            </p>
                            @if (! $eligibility['eligible'])
                                <ul class="mt-2 list-disc space-y-0.5 pl-5 text-xs text-amber-900">
                                    @foreach ($eligibility['reasons'] as $reason)
                                        <li>{{ $reason }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>

                        <div class="shrink-0">
                            @if ($eligibility['eligible'])
                                <form method="POST" action="{{ route('websites.synchronize', $website) }}" data-sync-form>
                                    @csrf
                                    <input type="hidden" name="current_section" value="{{ $selectedSection?->type }}">
                                    <button
                                        type="submit"
                                        data-sync-submit
                                        class="inline-flex items-center justify-center rounded-lg bg-amber-900 px-4 py-2.5 text-xs font-semibold text-white shadow-xs hover:bg-amber-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-900"
                                    >
                                        Update website with confirmed information
                                    </button>
                                </form>
                            @else
                                <a
                                    href="{{ route('businesses.facts.show', $business) }}"
                                    class="inline-flex items-center justify-center rounded-lg bg-amber-900 px-4 py-2.5 text-xs font-semibold text-white shadow-xs hover:bg-amber-800"
                                >
                                    Finalize Business Facts First
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
            @endif

            {{-- Public Website Publishing & Live Snapshot Controls --}}
            @php
                $publicUrl = route('sites.show', $website->slug);
            @endphp
            <div class="mt-5 rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-5 shadow-xs sm:p-6">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-sm font-bold uppercase tracking-wider text-[#0F172A]">Public Publishing</h2>
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $publishingStatus['badge_class'] }}">
                                {{ $publishingStatus['label'] }}
                            </span>
                        </div>

                        @if ($website->isPublished())
                            <p class="mt-2 text-xs text-[#64748B]">
                                Public URL:
                                <a href="{{ $publicUrl }}" target="_blank" rel="noopener noreferrer" class="break-all font-mono font-semibold text-[#4F46E5] hover:underline">
                                    {{ $publicUrl }}
                                </a>
                                @if ($website->published_at !== null)
                                    &middot; Last published {{ $website->published_at->format('M j, Y g:i A') }}
                                @endif
                            </p>

                            <div class="mt-3 flex flex-wrap items-center gap-2.5">
                                <a
                                    href="{{ $publicUrl }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center justify-center rounded-lg bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-emerald-700"
                                >
                                    Open Live Website
                                </a>
                                <button
                                    type="button"
                                    data-copy-url="{{ $publicUrl }}"
                                    data-copy-status-id="editor-copy-status"
                                    class="inline-flex items-center justify-center rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-3.5 py-2 text-xs font-semibold text-[#0F172A] hover:bg-[#E2E8F0]/60"
                                >
                                    Copy Public URL
                                </button>
                                <span id="editor-copy-status" class="hidden text-xs font-medium" role="status"></span>
                            </div>

                            @if ($publishingStatus['has_unpublished_changes'])
                                <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">
                                    You have saved draft edits that are not yet live. Click <strong>Publish Changes</strong> to update the public snapshot.
                                </p>
                            @endif

                            @if ($publishingStatus['is_outdated'])
                                <p class="mt-3 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-950">
                                    <strong>Warning:</strong> Confirmed facts changed, so the currently live website may contain outdated details until you synchronize and republish — or unpublish immediately below.
                                </p>
                            @endif
                        @else
                            <p class="mt-2 text-xs text-[#64748B]">
                                This website is currently a private draft. Once published, it will be served cleanly at
                                <span class="font-mono text-[#0F172A]">{{ $publicUrl }}</span>.
                            </p>
                        @endif
                    </div>

                    <div class="flex flex-col gap-3 lg:w-96">
                        @if ($publishEligibility['eligible'])
                            <form method="POST" action="{{ route('websites.publish', $website) }}" data-publish-form class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3.5 text-xs">
                                @csrf
                                <input type="hidden" name="redirect_to" value="edit">
                                <label class="flex cursor-pointer items-start gap-2 text-[#0F172A]">
                                    <input
                                        type="checkbox"
                                        name="publish_consent"
                                        value="1"
                                        required
                                        class="mt-0.5 h-4 w-4 rounded border-[#CBD5E1] text-[#4F46E5] focus:ring-[#4F46E5]"
                                    >
                                    <span>
                                        Your website and selected business details will become publicly accessible. Confirm that you have permission to publish them.
                                    </span>
                                </label>
                                <button
                                    type="submit"
                                    data-publish-submit
                                    class="mt-3 inline-flex w-full items-center justify-center rounded-lg bg-[#4F46E5] px-4 py-2 text-xs font-semibold text-white hover:bg-[#4338CA]"
                                >
                                    {{ $website->isPublished() ? 'Publish Changes' : 'Publish Website' }}
                                </button>
                            </form>
                        @else
                            <div class="rounded-xl border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-950">
                                <p class="font-semibold">Publishing unavailable until resolved:</p>
                                <ul class="mt-1 list-disc space-y-0.5 pl-4">
                                    @foreach ($publishEligibility['reasons'] as $reason)
                                        <li>{{ $reason }}</li>
                                    @endforeach
                                </ul>
                                <p class="mt-2">
                                    <a href="{{ route('businesses.facts.show', $business) }}" class="font-semibold underline">Review Business Facts</a>
                                    @if ($isOutdated && $eligibility['eligible'])
                                        or use <strong>Update website with confirmed information</strong> above.
                                    @endif
                                </p>
                            </div>
                        @endif

                        @if ($website->isPublished())
                            <form method="POST" action="{{ route('websites.unpublish', $website) }}" data-unpublish-form class="rounded-xl border border-red-200 bg-red-50/60 p-3.5 text-xs">
                                @csrf
                                <input type="hidden" name="redirect_to" value="edit">
                                <label class="flex cursor-pointer items-start gap-2 text-red-950">
                                    <input
                                        type="checkbox"
                                        name="unpublish_confirm"
                                        value="1"
                                        required
                                        class="mt-0.5 h-4 w-4 rounded border-red-300 text-red-600 focus:ring-red-600"
                                    >
                                    <span>Confirm taking this website offline (public URL will return HTTP 404; draft remains editable).</span>
                                </label>
                                <button
                                    type="submit"
                                    data-unpublish-submit
                                    class="mt-2.5 inline-flex w-full items-center justify-center rounded-lg border border-red-300 bg-white px-4 py-2 text-xs font-semibold text-red-700 hover:bg-red-50"
                                >
                                    Unpublish Website
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Editor Split Layout --}}
            <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-12">
                {{-- Left Sidebar: Theme + Ordered Sections + Add Section --}}
                <aside aria-label="Sections and theme controls" class="space-y-6 lg:col-span-4">
                    {{-- Theme Selector --}}
                    <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-5 shadow-xs">
                        <h2 class="text-sm font-bold uppercase tracking-wider text-[#0F172A]">Theme</h2>
                        <p class="mt-1 text-xs text-[#64748B]">
                            Switch theme styling immediately without altering section content or order.
                        </p>

                        <form method="POST" action="{{ route('websites.theme.update', $website) }}" class="mt-4 space-y-2.5">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="current_section" value="{{ $selectedSection?->type }}">

                            @foreach ($themes as $themeKey => $meta)
                                <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border {{ $website->theme === $themeKey ? 'border-[#4F46E5] bg-[#EEF2FF]/50' : 'border-[#E2E8F0] bg-[#F8FAFC]' }} p-3 text-xs">
                                    <input
                                        type="radio"
                                        name="theme"
                                        value="{{ $themeKey }}"
                                        {{ old('theme', $website->theme) === $themeKey ? 'checked' : '' }}
                                        class="mt-0.5 h-4 w-4 border-[#CBD5E1] text-[#4F46E5] focus:ring-[#4F46E5]"
                                    >
                                    <div>
                                        <span class="font-semibold text-[#0F172A]">{{ $meta['label'] ?? ucfirst($themeKey) }}</span>
                                        <p class="mt-0.5 text-[#64748B]">{{ $meta['description'] ?? '' }}</p>
                                    </div>
                                </label>
                            @endforeach

                            <button
                                type="submit"
                                class="mt-2 inline-flex w-full items-center justify-center rounded-lg bg-[#4F46E5] px-4 py-2 text-xs font-semibold text-white hover:bg-[#4338CA]"
                            >
                                Apply Theme
                            </button>
                        </form>
                    </div>

                    {{-- Existing Website Sections --}}
                    <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-5 shadow-xs">
                        <h2 class="text-sm font-bold uppercase tracking-wider text-[#0F172A]">Website Sections</h2>
                        <p class="mt-1 text-xs text-[#64748B]">Select a section to customize, reorder, or show/hide.</p>

                        <ul class="mt-4 space-y-2.5">
                            @foreach ($sections as $index => $item)
                                @php
                                    $isSelected = $selectedSection !== null && $selectedSection->id === $item->id;
                                    $isHero = $item->type === \App\Models\WebsiteSection::TYPE_HERO;
                                @endphp
                                <li class="rounded-xl border p-3 {{ $isSelected ? 'border-[#4F46E5] bg-[#EEF2FF]/60' : 'border-[#E2E8F0] bg-[#F8FAFC]' }}">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <a
                                                href="{{ route('websites.edit', ['website' => $website, 'section' => $item->type]) }}"
                                                class="block truncate text-sm font-semibold {{ $isSelected ? 'text-[#4F46E5]' : 'text-[#0F172A]' }} hover:underline"
                                            >
                                                {{ $editorService->sectionTypeLabel($item->type) }}
                                            </a>
                                            <div class="mt-1 flex flex-wrap items-center gap-1.5 text-[11px]">
                                                <span class="rounded-full px-2 py-0.5 font-medium {{ $item->is_visible ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">
                                                    {{ $item->is_visible ? 'Visible' : 'Hidden' }}
                                                </span>
                                                @if ($isHero)
                                                    <span class="rounded-full bg-[#EEF2FF] px-2 py-0.5 font-medium text-[#4F46E5]">Required</span>
                                                @endif
                                            </div>
                                        </div>

                                        <a
                                            href="{{ route('websites.edit', ['website' => $website, 'section' => $item->type]) }}"
                                            class="shrink-0 rounded-md border border-[#CBD5E1] bg-white px-2.5 py-1 text-xs font-semibold text-[#0F172A] hover:bg-[#F8FAFC]"
                                        >
                                            Edit
                                        </a>
                                    </div>

                                    <div class="mt-2.5 flex flex-wrap items-center gap-1.5 border-t border-[#E2E8F0] pt-2.5">
                                        @if ($index > 0)
                                            <form method="POST" action="{{ route('websites.sections.move', [$website, $item]) }}">
                                                @csrf
                                                <input type="hidden" name="direction" value="up">
                                                <input type="hidden" name="current_section" value="{{ $selectedSection?->type }}">
                                                <button type="submit" class="rounded border border-[#E2E8F0] bg-white px-2 py-1 text-[11px] font-medium text-[#0F172A] hover:bg-[#F1F5F9]">
                                                    Move Up
                                                </button>
                                            </form>
                                        @endif

                                        @if ($index < $sections->count() - 1)
                                            <form method="POST" action="{{ route('websites.sections.move', [$website, $item]) }}">
                                                @csrf
                                                <input type="hidden" name="direction" value="down">
                                                <input type="hidden" name="current_section" value="{{ $selectedSection?->type }}">
                                                <button type="submit" class="rounded border border-[#E2E8F0] bg-white px-2 py-1 text-[11px] font-medium text-[#0F172A] hover:bg-[#F1F5F9]">
                                                    Move Down
                                                </button>
                                            </form>
                                        @endif

                                        @if (! $isHero)
                                            <form method="POST" action="{{ route('websites.sections.visibility', [$website, $item]) }}" class="ml-auto">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="is_visible" value="{{ $item->is_visible ? '0' : '1' }}">
                                                <input type="hidden" name="current_section" value="{{ $selectedSection?->type }}">
                                                <button type="submit" class="rounded border border-[#E2E8F0] bg-white px-2.5 py-1 text-[11px] font-semibold text-[#0F172A] hover:bg-[#F1F5F9]">
                                                    {{ $item->is_visible ? 'Hide' : 'Show' }}
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    {{-- Add Supported Section --}}
                    <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-5 shadow-xs">
                        <h2 class="text-sm font-bold uppercase tracking-wider text-[#0F172A]">Add Section</h2>
                        <p class="mt-1 text-xs text-[#64748B]">
                            Optional sections can only be added once supporting business information is confirmed.
                        </p>

                        @if (count($availableSectionsToAdd) === 0)
                            <p class="mt-3 rounded-lg bg-[#F8FAFC] p-3 text-xs text-[#64748B]">
                                All supported sections are already present on this draft. Use visibility controls to show or hide them.
                            </p>
                        @else
                            <div class="mt-4 space-y-2.5">
                                @foreach ($availableSectionsToAdd as $candidate)
                                    <div class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3 text-xs">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-semibold text-[#0F172A]">{{ $candidate['label'] }}</span>
                                            @if ($candidate['available'])
                                                <form method="POST" action="{{ route('websites.sections.store', $website) }}">
                                                    @csrf
                                                    <input type="hidden" name="type" value="{{ $candidate['type'] }}">
                                                    <button
                                                        type="submit"
                                                        class="rounded-md bg-[#4F46E5] px-2.5 py-1 text-xs font-semibold text-white hover:bg-[#4338CA]"
                                                    >
                                                        Add Section
                                                    </button>
                                                </form>
                                            @endif
                                        </div>

                                        @if (! $candidate['available'])
                                            <p class="mt-1.5 text-[#64748B]">{{ $candidate['missing_reason'] }}</p>
                                            <a
                                                href="{{ route('businesses.facts.show', $business) }}"
                                                class="mt-1.5 inline-block font-semibold text-[#4F46E5] hover:underline"
                                            >
                                                Add required info in Business Facts &rarr;
                                            </a>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </aside>

                {{-- Main Editor Column --}}
                <div class="space-y-6 lg:col-span-8">
                    @if ($selectedSection === null)
                        <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-8 text-center text-sm text-[#64748B]">
                            No sections found for this website draft.
                        </div>
                    @else
                        {{-- Manual Section Customization Form --}}
                        <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-[#E2E8F0] pb-5">
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wider text-[#4F46E5]">Editing Section</p>
                                    <h2 class="mt-1 text-xl font-bold text-[#0F172A]">
                                        {{ $editorService->sectionTypeLabel($selectedSection->type) }}
                                    </h2>
                                </div>
                                <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $selectedSection->is_visible ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' }}">
                                    {{ $selectedSection->is_visible ? 'Visible on website' : 'Hidden on website' }}
                                </span>
                            </div>

                            <form method="POST" action="{{ route('websites.sections.update', [$website, $selectedSection]) }}" class="mt-6 space-y-6">
                                @csrf
                                @method('PATCH')

                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div>
                                        <label for="heading_key" class="block text-sm font-semibold text-[#0F172A]">Section Heading</label>
                                        <select
                                            id="heading_key"
                                            name="heading_key"
                                            class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3 py-2.5 text-sm text-[#0F172A] focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                                        >
                                            @foreach (\App\Models\WebsiteSection::HEADING_MAP as $hKey => $hLabel)
                                                <option value="{{ $hKey }}" {{ old('heading_key', $selectedSectionHeadingKey) === $hKey ? 'selected' : '' }}>
                                                    {{ $hLabel }} ({{ $hKey }})
                                                </option>
                                            @endforeach
                                        </select>
                                        @if ($selectedSection->type === \App\Models\WebsiteSection::TYPE_HERO)
                                            <p class="mt-1 text-xs text-[#64748B]">
                                                The main Hero headline always renders your confirmed business name ({{ $selectedSection->content['heading'] ?? $business->name }}).
                                            </p>
                                        @endif
                                    </div>

                                    <div>
                                        <label for="layout" class="block text-sm font-semibold text-[#0F172A]">Section Layout</label>
                                        <select
                                            id="layout"
                                            name="layout"
                                            class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3 py-2.5 text-sm text-[#0F172A] focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                                        >
                                            @foreach ($allowedLayouts as $layoutOption)
                                                <option value="{{ $layoutOption }}" {{ old('layout', $currentLayout) === $layoutOption ? 'selected' : '' }}>
                                                    {{ ucfirst($layoutOption) }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>

                                {{-- Content Selector: Gallery Photos OR Confirmed Business Facts --}}
                                @if ($selectedSection->type === \App\Models\WebsiteSection::TYPE_GALLERY)
                                    <div>
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <h3 class="text-sm font-semibold text-[#0F172A]">Select Approved Gallery Photos</h3>
                                            <span class="text-xs text-[#64748B]">Max 5 photos &middot; Unselected photos stay private</span>
                                        </div>

                                        @if ($orderedPhotosList->isEmpty())
                                            <p class="mt-3 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-4 text-xs text-[#64748B]">
                                                No valid uploaded business photos are available for this business.
                                            </p>
                                        @else
                                            <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                @foreach ($orderedPhotosList as $idx => $photo)
                                                    @php
                                                        $checked = in_array($photo->id, $selectedGalleryIds, true);
                                                    @endphp
                                                    <div class="flex items-center justify-between gap-3 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3">
                                                        <label class="flex min-w-0 flex-1 cursor-pointer items-center gap-3">
                                                            <input
                                                                type="checkbox"
                                                                name="selected_images[]"
                                                                value="{{ $photo->id }}"
                                                                {{ $checked ? 'checked' : '' }}
                                                                class="h-4 w-4 rounded border-[#CBD5E1] text-[#4F46E5] focus:ring-[#4F46E5]"
                                                            >
                                                            @if ($checked)
                                                                <img
                                                                    src="{{ route('websites.images.show', [$website, $photo]) }}"
                                                                    alt="{{ $photo->original_name ?: 'Gallery photo' }}"
                                                                    class="h-12 w-12 shrink-0 rounded-lg border border-[#E2E8F0] object-cover"
                                                                >
                                                            @endif
                                                            <div class="min-w-0 text-xs">
                                                                <p class="truncate font-semibold text-[#0F172A]">{{ $photo->original_name ?: 'Photo #'.$photo->id }}</p>
                                                                <p class="text-[#64748B]">{{ $checked ? 'Visible if checked' : 'Currently private' }}</p>
                                                            </div>
                                                        </label>

                                                        <div class="shrink-0">
                                                            <label for="image_order_{{ $photo->id }}" class="sr-only">Order</label>
                                                            <input
                                                                id="image_order_{{ $photo->id }}"
                                                                type="number"
                                                                name="image_order[{{ $photo->id }}]"
                                                                value="{{ $idx + 1 }}"
                                                                min="1"
                                                                max="99"
                                                                class="w-16 rounded-md border border-[#CBD5E1] bg-white px-2 py-1 text-center text-xs text-[#0F172A]"
                                                            >
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                @else
                                    <div>
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <h3 class="text-sm font-semibold text-[#0F172A]">Confirmed Business Information</h3>
                                            <a
                                                href="{{ route('businesses.facts.show', $business) }}"
                                                class="text-xs font-semibold text-[#4F46E5] hover:underline"
                                            >
                                                Need to edit or add facts? Go to Business Facts &rarr;
                                            </a>
                                        </div>

                                        <p class="mt-1 text-xs text-[#64748B]">
                                            Choose which owner-confirmed entries appear in this section and set their display order. Only facts compatible with {{ $editorService->sectionTypeLabel($selectedSection->type) }} are listed.
                                        </p>

                                        @if ($orderedFactOptionList->isEmpty())
                                            <div class="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900">
                                                No additional confirmed facts are available for this section yet.
                                                <a href="{{ route('businesses.facts.show', $business) }}" class="ml-1 font-semibold underline">Add or confirm facts first</a>.
                                            </div>
                                        @else
                                            <div class="mt-3 space-y-2.5">
                                                @foreach ($orderedFactOptionList as $idx => $factOption)
                                                    @php
                                                        $checked = in_array($factOption['id'], $selectedSectionFactIds, true);
                                                    @endphp
                                                    <div class="flex items-start justify-between gap-3 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3">
                                                        <label class="flex min-w-0 flex-1 cursor-pointer items-start gap-2.5 text-sm">
                                                            <input
                                                                type="checkbox"
                                                                name="fact_ids[]"
                                                                value="{{ $factOption['id'] }}"
                                                                {{ $checked ? 'checked' : '' }}
                                                                class="mt-1 h-4 w-4 rounded border-[#CBD5E1] text-[#4F46E5] focus:ring-[#4F46E5]"
                                                            >
                                                            <span class="min-w-0">
                                                                <span class="block text-[11px] font-semibold uppercase tracking-wide text-[#64748B]">
                                                                    {{ \App\Models\BusinessFact::fieldLabel($factOption['field']) }}
                                                                </span>
                                                                <span class="mt-0.5 block break-words font-medium text-[#0F172A]">
                                                                    {{ $factOption['value'] }}
                                                                </span>
                                                            </span>
                                                        </label>

                                                        <div class="shrink-0">
                                                            <label for="fact_order_{{ $factOption['id'] }}" class="block text-[10px] font-medium text-[#64748B]">Order</label>
                                                            <input
                                                                id="fact_order_{{ $factOption['id'] }}"
                                                                type="number"
                                                                name="fact_order[{{ $factOption['id'] }}]"
                                                                value="{{ $idx + 1 }}"
                                                                min="1"
                                                                max="99"
                                                                class="mt-0.5 w-16 rounded-md border border-[#CBD5E1] bg-white px-2 py-1 text-center text-xs text-[#0F172A]"
                                                            >
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                @endif

                                {{-- Visibility Toggle --}}
                                <div class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-4">
                                    @if ($selectedSection->type === \App\Models\WebsiteSection::TYPE_HERO)
                                        <input type="hidden" name="is_visible" value="1">
                                        <p class="text-xs font-medium text-[#0F172A]">
                                            The Hero section is required for your website and remains visible.
                                        </p>
                                    @else
                                        <label class="flex cursor-pointer items-center gap-2.5 text-sm font-medium text-[#0F172A]">
                                            <input type="hidden" name="is_visible" value="0">
                                            <input
                                                type="checkbox"
                                                name="is_visible"
                                                value="1"
                                                {{ old('is_visible', $selectedSection->is_visible) ? 'checked' : '' }}
                                                class="h-4 w-4 rounded border-[#CBD5E1] text-[#4F46E5] focus:ring-[#4F46E5]"
                                            >
                                            <span>Display this section on the website preview</span>
                                        </label>
                                    @endif
                                </div>

                                <div class="flex flex-wrap items-center justify-end gap-3 border-t border-[#E2E8F0] pt-5">
                                    <button
                                        type="submit"
                                        class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-6 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                                    >
                                        Save Section
                                    </button>
                                </div>
                            </form>
                        </div>

                        {{-- Single-Section AI Regeneration Panel --}}
                        <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                            <h2 class="text-base font-bold text-[#0F172A]">Regenerate This Section With AI</h2>
                            <p class="mt-1 text-xs text-[#64748B]">
                                Ask Gemini to suggest a heading, layout, and selection of confirmed facts for <strong>{{ $editorService->sectionTypeLabel($selectedSection->type) }}</strong> only. Other sections, theme, ordering, and unconfirmed facts remain untouched.
                            </p>

                            <form
                                method="POST"
                                action="{{ route('websites.sections.regenerate', [$website, $selectedSection]) }}"
                                class="mt-4 space-y-4"
                                data-regenerate-form
                            >
                                @csrf
                                <input type="hidden" name="expected_section_hash" value="{{ $selectedSectionHash }}">

                                <div>
                                    <label for="style_preference" class="block text-sm font-medium text-[#0F172A]">Style Preference (no new facts allowed)</label>
                                    <select
                                        id="style_preference"
                                        name="style_preference"
                                        class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3 py-2.5 text-sm text-[#0F172A]"
                                    >
                                        @foreach ($stylePreferences as $prefKey => $prefLabel)
                                            <option value="{{ $prefKey }}">{{ $prefLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <label class="flex items-start gap-2.5 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3.5 text-xs text-[#0F172A]">
                                    <input
                                        type="checkbox"
                                        name="ai_consent"
                                        value="1"
                                        required
                                        class="mt-0.5 h-4 w-4 rounded border-[#CBD5E1] text-[#4F46E5] focus:ring-[#4F46E5]"
                                    >
                                    <span>
                                        I confirm permission to send confirmed facts relevant to <strong>{{ $editorService->sectionTypeLabel($selectedSection->type) }}</strong> to Gemini and understand replacing this section may overwrite manual choices for this section only.
                                    </span>
                                </label>

                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <p id="regenerate-loading" class="hidden text-xs font-medium text-[#4F46E5]" role="status">
                                        Sending confirmed section facts to Gemini... Please wait cleanly without refreshing.
                                    </p>

                                    <button
                                        type="submit"
                                        data-regenerate-submit
                                        class="ml-auto inline-flex items-center justify-center rounded-lg border border-[#4F46E5] bg-[#EEF2FF] px-5 py-2.5 text-xs font-semibold text-[#4F46E5] hover:bg-[#E0E7FF]"
                                    >
                                        Regenerate with AI
                                    </button>
                                </div>
                            </form>
                        </div>

                        {{-- Safe Section Render Panel --}}
                        <div class="overflow-hidden rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] shadow-xs">
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#E2E8F0] bg-[#F8FAFC] px-5 py-3">
                                <span class="text-xs font-semibold uppercase tracking-wider text-[#64748B]">
                                    Current Saved Section Preview ({{ $themeConfig['label'] ?? ucfirst($website->theme) }})
                                </span>
                                <a href="{{ route('websites.preview', $website) }}" class="text-xs font-semibold text-[#4F46E5] hover:underline">
                                    Open Full Website Preview &rarr;
                                </a>
                            </div>

                            <div class="{{ $themeConfig['body_class'] }}">
                                @php
                                    $partialName = 'websites.sections.'.str_replace('_', '-', $selectedSection->type);
                                @endphp
                                @if (! $selectedSection->is_visible)
                                    <p class="px-6 py-8 text-center font-sans text-xs text-[#64748B]">
                                        This section is currently hidden on your website preview. Toggle "Display this section" or click Show to include it.
                                    </p>
                                @elseif (view()->exists($partialName))
                                    @include($partialName, [
                                        'section' => $selectedSection,
                                        'content' => $selectedSection->content ?? [],
                                        'themeConfig' => $themeConfig,
                                        'website' => $website,
                                        'sections' => $visibleSectionsForPreview,
                                    ])
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </section>
@endsection
