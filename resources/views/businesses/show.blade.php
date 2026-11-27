@extends('layouts.app')

@section('title', ($business->name ?: 'Untitled business').' — AI SiteBuilder')

@section('content')
    @php
        $websiteSources = $business->sources->where('type', \App\Models\BusinessSource::TYPE_WEBSITE);
        $googleSources = $business->sources->where('type', \App\Models\BusinessSource::TYPE_GOOGLE_BUSINESS);
        $socialSources = $business->sources->where('type', \App\Models\BusinessSource::TYPE_SOCIAL_MEDIA);
        $documentSources = $business->sources->where('type', \App\Models\BusinessSource::TYPE_DOCUMENT);
        $photoSources = $business->sources->where('type', \App\Models\BusinessSource::TYPE_IMAGE);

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

            <div class="mb-6">
                <a
                    href="{{ route('dashboard') }}"
                    class="inline-flex items-center gap-1.5 rounded-md text-sm font-medium text-[#64748B] hover:text-[#0F172A] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                    </svg>
                    Back to Dashboard
                </a>
            </div>

            <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                <div class="flex flex-col gap-3 border-b border-[#E2E8F0] pb-6 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <div class="flex flex-wrap items-center gap-3">
                            <h1 id="business-heading" class="text-2xl font-bold tracking-tight text-[#0F172A] sm:text-3xl">
                                {{ $business->name ?: 'Untitled business' }}
                            </h1>
                            <span class="rounded-full bg-[#EEF2FF] px-3 py-1 text-xs font-semibold text-[#4F46E5]">
                                {{ ucfirst($business->status) }}
                            </span>
                        </div>
                        @if ($business->city)
                            <p class="mt-1.5 text-sm text-[#64748B]">City: {{ $business->city }}</p>
                        @endif
                        <p class="mt-1 text-xs text-[#64748B]">
                            Created on {{ $business->created_at->format('M j, Y \a\t g:i A') }}
                        </p>
                    </div>
                </div>

                @if ($business->description)
                    <div class="mt-6">
                        <h2 class="text-sm font-semibold uppercase tracking-wide text-[#64748B]">Business Notes</h2>
                        <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-[#0F172A]">{{ $business->description }}</p>
                    </div>
                @endif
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

                    @if ($documentSources->isEmpty() && $photoSources->isEmpty())
                        <p class="mt-3 text-sm text-[#64748B]">No files were uploaded.</p>
                    @else
                        <ul class="mt-4 space-y-3">
                            @foreach ($documentSources->merge($photoSources) as $source)
                                <li class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-semibold uppercase tracking-wide text-[#64748B]">
                                            {{ $source->type === \App\Models\BusinessSource::TYPE_DOCUMENT ? 'Document' : 'Photo' }}
                                        </span>
                                        <span class="rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700">
                                            {{ ucfirst($source->status) }}
                                        </span>
                                    </div>
                                    <p class="mt-1.5 truncate text-sm font-medium text-[#0F172A]">
                                        {{ $source->original_name }}
                                    </p>
                                    <p class="mt-0.5 text-xs text-[#64748B]">
                                        {{ $source->mime_type }}@if ($source->file_size !== null) &middot; {{ $formatSize($source->file_size) }}@endif
                                    </p>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>

            {{-- Upcoming Step Notice --}}
            <div class="mt-8 rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#4F46E5]">Next Step (Upcoming Phase)</p>
                <h2 class="mt-1 text-lg font-semibold text-[#0F172A]">Research &amp; Fact Extraction</h2>
                <p class="mt-2 text-sm text-[#64748B]">
                    All submitted links and uploaded files are saved with a <strong class="text-[#0F172A]">pending</strong> status. External URL fetching, document text extraction, web research, and fact verification will be processed in the next development phase.
                </p>
            </div>
        </div>
    </section>
@endsection
