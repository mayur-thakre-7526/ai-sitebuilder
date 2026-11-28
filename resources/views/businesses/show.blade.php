@extends('layouts.app')

@section('title', ($business->name ?: 'Untitled business').' — AI SiteBuilder')

@section('content')
    @php
        $websiteSources = $business->sources->where('type', \App\Models\BusinessSource::TYPE_WEBSITE);
        $googleSources = $business->sources->where('type', \App\Models\BusinessSource::TYPE_GOOGLE_BUSINESS);
        $socialSources = $business->sources->where('type', \App\Models\BusinessSource::TYPE_SOCIAL_MEDIA);
        $documentSources = $business->sources->where('type', \App\Models\BusinessSource::TYPE_DOCUMENT);
        $photoSources = $business->sources->where('type', \App\Models\BusinessSource::TYPE_IMAGE);
        $manualSources = $business->sources->where('type', \App\Models\BusinessSource::TYPE_MANUAL);
        $searchSources = $business->sources->where('type', \App\Models\BusinessSource::TYPE_WEB_SEARCH);

        $totalSources = $business->sources->count();
        $pendingCount = $business->sources->where('status', \App\Models\BusinessSource::STATUS_PENDING)->count();
        $processedCount = $business->sources->where('status', \App\Models\BusinessSource::STATUS_PROCESSED)->count();

        $formatSize = static function (?int $bytes): string {
            if ($bytes === null) {
                return '';
            }
            if ($bytes < 1024) {
                return $bytes.' B';
            }
            if ($bytes < 1048576) {
                return number_format($bytes / 1024, 1).' KB';
            }

            return number_format($bytes / 1048576, 2).' MB';
        };
    @endphp

    <section aria-labelledby="business-heading" class="py-10 sm:py-14">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div
                    role="status"
                    class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800"
                >
                    {{ session('status') }}
                </div>
            @endif

            @if ($errors->any())
                <div role="alert" class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    <ul class="space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <x-workflow-steps :business="$business" current="business" />

            <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                <a
                    href="{{ route('dashboard') }}"
                    class="inline-flex items-center gap-1.5 rounded-md text-sm font-medium text-[#64748B] hover:text-[#0F172A] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                    </svg>
                    Back to Dashboard
                </a>

                <div class="flex flex-wrap items-center gap-3">
                    <a
                        href="{{ route('businesses.research.show', $business) }}"
                        class="inline-flex items-center justify-center rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-4 py-2 text-sm font-semibold text-[#0F172A] shadow-xs transition-colors hover:bg-[#F8FAFC] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                    >
                        View Research Console
                    </a>
                    <a
                        href="{{ route('businesses.identity.show', $business) }}"
                        class="inline-flex items-center justify-center rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-4 py-2 text-sm font-semibold text-[#0F172A] shadow-xs transition-colors hover:bg-[#F8FAFC] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                    >
                        Confirm Business Identity
                    </a>
                    <a
                        href="{{ route('businesses.facts.show', $business) }}"
                        class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-4 py-2 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                    >
                        Review Facts
                    </a>
                    @if ($business->website !== null)
                        @if ($business->website->isPublished())
                            <a
                                href="{{ route('sites.show', $business->website->slug) }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center justify-center rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-emerald-700"
                            >
                                Open Live Website
                            </a>
                        @endif
                        <a
                            href="{{ route('websites.preview', $business->website) }}"
                            class="inline-flex items-center justify-center rounded-lg border border-[#4F46E5] bg-[#EEF2FF] px-4 py-2 text-sm font-semibold text-[#4F46E5] shadow-xs transition-colors hover:bg-[#E0E7FF]"
                        >
                            Preview Website
                        </a>
                        <a
                            href="{{ route('websites.edit', $business->website) }}"
                            class="inline-flex items-center justify-center rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-4 py-2 text-sm font-semibold text-[#0F172A] shadow-xs transition-colors hover:bg-[#F8FAFC]"
                        >
                            Edit Website
                        </a>
                    @elseif ($business->hasConfirmedFacts())
                        <a
                            href="{{ route('businesses.website.create', $business) }}"
                            class="inline-flex items-center justify-center rounded-lg border border-[#4F46E5] bg-[#EEF2FF] px-4 py-2 text-sm font-semibold text-[#4F46E5] shadow-xs transition-colors hover:bg-[#E0E7FF]"
                        >
                            Generate Website
                        </a>
                    @endif
                </div>
            </div>

            <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                <div class="flex flex-col gap-3 border-b border-[#E2E8F0] pb-6 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <div class="flex flex-wrap items-center gap-3">
                            <h1 id="business-heading" class="text-2xl font-bold tracking-tight text-[#0F172A] sm:text-3xl">
                                {{ $business->name ?: 'Untitled business' }}
                            </h1>
                            <span class="rounded-full bg-[#EEF2FF] px-3 py-1 text-xs font-semibold text-[#4F46E5]">
                                {{ str_replace('_', ' ', ucfirst($business->status)) }}
                            </span>
                        </div>
                        @if ($business->city)
                            <p class="mt-1.5 text-sm text-[#64748B]">City: {{ $business->city }}</p>
                        @endif
                        <p class="mt-1 text-xs text-[#64748B]">
                            Created on {{ $business->created_at->format('M j, Y \a\t g:i A') }}
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-3 text-xs text-[#64748B]">
                        <span class="rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-3 py-1.5">
                            Total sources: <strong class="text-[#0F172A]">{{ $totalSources }}</strong>
                        </span>
                        <span class="rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-3 py-1.5">
                            Pending: <strong class="text-[#0F172A]">{{ $pendingCount }}</strong>
                        </span>
                        <span class="rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-3 py-1.5">
                            Processed: <strong class="text-[#0F172A]">{{ $processedCount }}</strong>
                        </span>
                    </div>
                </div>

                @if ($business->description)
                    <div class="mt-6">
                        <h2 class="text-sm font-semibold uppercase tracking-wide text-[#64748B]">Business Notes</h2>
                        <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-[#0F172A]">{{ $business->description }}</p>
                    </div>
                @endif
            </div>

            {{-- Start Research Card --}}
            <div class="mt-8 rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#4F46E5]">Phase 4 &middot; Source Extraction &amp; Web Research</p>
                <h2 class="mt-1 text-lg font-semibold text-[#0F172A]">Extract Sources &amp; Run Web Research</h2>
                <p class="mt-2 text-sm text-[#64748B]">
                    Extract readable details from your submitted links, documents, and photos, and run bounded web search queries when a business name is available.
                </p>

                <form method="POST" action="{{ route('businesses.research.start', $business) }}" class="mt-5 space-y-4">
                    @csrf

                    @if (trim((string) $business->name) === '' || trim((string) $business->city) === '')
                        <div class="grid max-w-2xl grid-cols-1 gap-4 sm:grid-cols-2">
                            @if (trim((string) $business->name) === '')
                                <div>
                                    <label for="confirmed_name" class="block text-sm font-medium text-[#0F172A]">
                                        Business name for web search (optional)
                                    </label>
                                    <input
                                        id="confirmed_name"
                                        name="confirmed_name"
                                        type="text"
                                        value="{{ old('confirmed_name') }}"
                                        placeholder="Enter business name to enable web search"
                                        class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2 text-sm text-[#0F172A] shadow-xs focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                                    >
                                </div>
                            @endif

                            @if (trim((string) $business->city) === '')
                                <div>
                                    <label for="confirmed_city" class="block text-sm font-medium text-[#0F172A]">
                                        City / location (optional)
                                    </label>
                                    <input
                                        id="confirmed_city"
                                        name="confirmed_city"
                                        type="text"
                                        value="{{ old('confirmed_city') }}"
                                        placeholder="e.g., Pune"
                                        class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2 text-sm text-[#0F172A] shadow-xs focus:border-[#4F46E5] focus:outline-2 focus-visible:outline-offset-0 focus:outline-[#4F46E5]"
                                    >
                                </div>
                            @endif
                        </div>
                    @endif

                    <label class="flex items-start gap-2.5 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3.5 text-sm text-[#0F172A]">
                        <input
                            type="checkbox"
                            name="consent"
                            value="1"
                            required
                            class="mt-0.5 h-4 w-4 rounded border-[#CBD5E1] text-[#4F46E5] focus:ring-[#4F46E5]"
                        >
                        <span>
                            I confirm that submitted documents, images, and public business name/city may be sent to the configured AI (Gemini) and search (Tavily) providers for source extraction and research.
                        </span>
                    </label>

                    <div class="flex flex-wrap items-center gap-3">
                        <button
                            type="submit"
                            class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                        >
                            Start Research
                        </button>
                        <a
                            href="{{ route('businesses.research.show', $business) }}"
                            class="inline-flex items-center justify-center rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-4 py-2.5 text-sm font-semibold text-[#0F172A] transition-colors hover:bg-[#F8FAFC] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                        >
                            Open Research Results
                        </a>
                    </div>
                </form>
            </div>

            {{-- Submitted Sources --}}
            <div class="mt-8 grid grid-cols-1 gap-6 md:grid-cols-2">
                <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs">
                    <h2 class="text-lg font-semibold text-[#0F172A]">Submitted Links</h2>

                    @if ($websiteSources->isEmpty() && $googleSources->isEmpty() && $socialSources->isEmpty())
                        <p class="mt-3 text-sm text-[#64748B]">No links were submitted.</p>
                    @else
                        <ul class="mt-4 space-y-3">
                            @foreach ($websiteSources->merge($googleSources)->merge($socialSources) as $source)
                                @php
                                    $scheme = strtolower((string) parse_url((string) $source->url, PHP_URL_SCHEME));
                                    $isSafeHttpUrl = in_array($scheme, ['http', 'https'], true);
                                    $typeLabel = match ($source->type) {
                                        \App\Models\BusinessSource::TYPE_WEBSITE => 'Website',
                                        \App\Models\BusinessSource::TYPE_GOOGLE_BUSINESS => 'Google Business',
                                        default => 'Social Media',
                                    };
                                @endphp
                                <li class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-semibold uppercase tracking-wide text-[#64748B]">{{ $typeLabel }}</span>
                                        <span class="rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700">
                                            {{ ucfirst($source->status) }}
                                        </span>
                                    </div>
                                    @if ($isSafeHttpUrl)
                                        <a
                                            href="{{ $source->url }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="mt-1.5 block break-all text-sm font-medium text-[#4F46E5] hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                                        >
                                            {{ $source->url }}
                                        </a>
                                    @else
                                        <p class="mt-1.5 break-all text-sm text-[#0F172A]">{{ $source->url }}</p>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs">
                    <h2 class="text-lg font-semibold text-[#0F172A]">Uploaded Documents &amp; Photos</h2>

                    @if ($documentSources->isEmpty() && $photoSources->isEmpty() && $manualSources->isEmpty())
                        <p class="mt-3 text-sm text-[#64748B]">No files were uploaded.</p>
                    @else
                        <ul class="mt-4 space-y-3">
                            @foreach ($documentSources->merge($photoSources)->merge($manualSources) as $source)
                                <li class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-semibold uppercase tracking-wide text-[#64748B]">
                                            {{ match ($source->type) {
                                                \App\Models\BusinessSource::TYPE_DOCUMENT => 'Document',
                                                \App\Models\BusinessSource::TYPE_MANUAL => 'Manual Note',
                                                default => 'Photo',
                                            } }}
                                        </span>
                                        <span class="rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700">
                                            {{ ucfirst($source->status) }}
                                        </span>
                                    </div>
                                    <p class="mt-1.5 truncate text-sm font-medium text-[#0F172A]">
                                        {{ $source->original_name }}
                                    </p>
                                    @if ($source->mime_type || $source->file_size !== null)
                                        <p class="mt-0.5 text-xs text-[#64748B]">
                                            {{ $source->mime_type }}@if ($source->file_size !== null) &middot; {{ $formatSize($source->file_size) }}@endif
                                        </p>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>

            @if ($searchSources->isNotEmpty())
                <div class="mt-6 rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="text-lg font-semibold text-[#0F172A]">Discovered Web Search Snippets</h2>
                        <a href="{{ route('businesses.research.show', $business) }}" class="text-sm font-semibold text-[#4F46E5] hover:underline">
                            Inspect all ({{ $searchSources->count() }})
                        </a>
                    </div>
                </div>
            @endif
        </div>
    </section>
@endsection
