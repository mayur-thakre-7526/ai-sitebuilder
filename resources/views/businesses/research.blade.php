@extends('layouts.app')

@section('title', 'Research — '.($business->name ?: 'Untitled business').' — AI SiteBuilder')

@section('content')
    @php
        $totalCount = $business->sources->count();
        $processedCount = $business->sources->where('status', \App\Models\BusinessSource::STATUS_PROCESSED)->count();
        $pendingCount = $business->sources->where('status', \App\Models\BusinessSource::STATUS_PENDING)->count();
        $blockedCount = $business->sources->where('status', \App\Models\BusinessSource::STATUS_BLOCKED)->count();
        $failedCount = $business->sources->where('status', \App\Models\BusinessSource::STATUS_FAILED)->count();

        $statusBadgeClass = static function (string $status): string {
            return match ($status) {
                \App\Models\BusinessSource::STATUS_PROCESSED => 'bg-emerald-50 text-emerald-700',
                \App\Models\BusinessSource::STATUS_BLOCKED => 'bg-amber-50 text-amber-800',
                \App\Models\BusinessSource::STATUS_FAILED => 'bg-red-50 text-red-700',
                \App\Models\BusinessSource::STATUS_PROCESSING => 'bg-blue-50 text-blue-700',
                default => 'bg-slate-100 text-slate-700',
            };
        };
    @endphp

    <section aria-labelledby="research-heading" class="py-10 sm:py-14">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                <a
                    href="{{ route('businesses.show', $business) }}"
                    class="inline-flex items-center gap-1.5 rounded-md text-sm font-medium text-[#64748B] hover:text-[#0F172A] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                    </svg>
                    Back to Business Details
                </a>

                <a
                    href="{{ route('dashboard') }}"
                    class="text-sm font-medium text-[#64748B] hover:text-[#0F172A]"
                >
                    Dashboard
                </a>
            </div>

            @if (session('status'))
                <div role="status" class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
                    {{ session('status') }}
                </div>
            @endif

            @if (session('identity_prompt'))
                <div role="alert" class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    <p class="font-semibold">Business identity needed for web search</p>
                    <p class="mt-1">{{ session('identity_prompt') }}</p>
                </div>
            @endif

            @if (session('research_warning'))
                <div role="alert" class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    <p class="font-semibold">Partial research notice</p>
                    <p class="mt-1">{{ session('research_warning') }}</p>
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

            <x-workflow-steps :business="$business" current="research" />

            {{-- Research Overview & Unverified Evidence Notice --}}
            <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                <div class="flex flex-col gap-4 border-b border-[#E2E8F0] pb-6 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-[#4F46E5]">Collected Evidence (Unverified)</p>
                        <h1 id="research-heading" class="mt-1 text-2xl font-bold tracking-tight text-[#0F172A] sm:text-3xl">
                            {{ $business->name ?: 'Untitled business' }}
                        </h1>
                        @if ($business->city)
                            <p class="mt-1 text-sm text-[#64748B]">City: {{ $business->city }}</p>
                        @endif
                    </div>

                    <span class="self-start rounded-full bg-[#EEF2FF] px-3 py-1 text-xs font-semibold text-[#4F46E5]">
                        Status: {{ str_replace('_', ' ', ucfirst($business->status)) }}
                    </span>
                </div>

                <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-5">
                    <div class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3">
                        <p class="text-xs text-[#64748B]">Total Sources</p>
                        <p class="mt-1 text-lg font-bold text-[#0F172A]">{{ $totalCount }}</p>
                    </div>
                    <div class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3">
                        <p class="text-xs text-[#64748B]">Processed</p>
                        <p class="mt-1 text-lg font-bold text-emerald-700">{{ $processedCount }}</p>
                    </div>
                    <div class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3">
                        <p class="text-xs text-[#64748B]">Pending</p>
                        <p class="mt-1 text-lg font-bold text-slate-700">{{ $pendingCount }}</p>
                    </div>
                    <div class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3">
                        <p class="text-xs text-[#64748B]">Blocked</p>
                        <p class="mt-1 text-lg font-bold text-amber-700">{{ $blockedCount }}</p>
                    </div>
                    <div class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3">
                        <p class="text-xs text-[#64748B]">Failed</p>
                        <p class="mt-1 text-lg font-bold text-red-700">{{ $failedCount }}</p>
                    </div>
                </div>

                <div class="mt-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    Research results may be incomplete or conflicting. Review and confirm the business information before generating your website.
                </div>

                <form method="POST" action="{{ route('businesses.research.start', $business) }}" class="mt-6 space-y-4">
                    @csrf

                    @if (trim((string) $business->name) === '' || trim((string) $business->city) === '')
                        <div class="grid max-w-2xl grid-cols-1 gap-4 sm:grid-cols-2">
                            @if (trim((string) $business->name) === '')
                                <div>
                                    <label for="confirmed_name" class="block text-sm font-medium text-[#0F172A]">
                                        Provide or confirm business name for web search
                                    </label>
                                    <input
                                        id="confirmed_name"
                                        name="confirmed_name"
                                        type="text"
                                        value="{{ old('confirmed_name') }}"
                                        placeholder="e.g., Green Valley Dental Clinic"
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
                                        class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2 text-sm text-[#0F172A] shadow-xs focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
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
                            I give consent to process pending sources and send submitted documents/images to the configured AI provider and business name/city to the web search provider.
                        </span>
                    </label>

                    <button
                        type="submit"
                        class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                    >
                        Run Pending Research
                    </button>
                </form>
            </div>

            {{-- Submitted & Manual Sources --}}
            <div class="mt-8 rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                <h2 class="text-lg font-semibold text-[#0F172A]">Submitted Sources &amp; Extracted Evidence</h2>
                <p class="mt-1 text-sm text-[#64748B]">
                    Each source is processed independently. Extracted text is unverified evidence from your own links and uploads.
                </p>

                @if ($submittedSources->isEmpty())
                    <p class="mt-4 text-sm text-[#64748B]">No submitted sources found for this business.</p>
                @else
                    <div class="mt-5 space-y-4">
                        @foreach ($submittedSources as $source)
                            <article class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-4 sm:p-5">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div class="min-w-0 flex-1">
                                        <span class="text-xs font-semibold uppercase tracking-wide text-[#64748B]">
                                            {{ str_replace('_', ' ', $source->type) }}
                                        </span>

                                        @if ($source->url)
                                            @php
                                                $scheme = strtolower((string) parse_url((string) $source->url, PHP_URL_SCHEME));
                                                $isSafeHttpUrl = in_array($scheme, ['http', 'https'], true);
                                            @endphp
                                            @if ($isSafeHttpUrl)
                                                <a
                                                    href="{{ $source->url }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="mt-1 block break-all text-sm font-semibold text-[#4F46E5] hover:underline"
                                                >
                                                    {{ $source->url }}
                                                </a>
                                            @else
                                                <p class="mt-1 break-all text-sm font-semibold text-[#0F172A]">{{ $source->url }}</p>
                                            @endif
                                        @elseif ($source->original_name)
                                            <p class="mt-1 truncate text-sm font-semibold text-[#0F172A]">{{ $source->original_name }}</p>
                                        @endif
                                    </div>

                                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $statusBadgeClass($source->status) }}">
                                        {{ ucfirst($source->status) }}
                                    </span>
                                </div>

                                @if ($source->error_message)
                                    <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">
                                        {{ $source->error_message }}
                                    </p>
                                @endif

                                @if ($source->extracted_text)
                                    <div class="mt-3 rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] p-3">
                                        <p class="text-[11px] font-semibold uppercase tracking-wide text-[#64748B]">Extracted Preview (Unverified)</p>
                                        <pre class="mt-1.5 whitespace-pre-wrap break-words font-sans text-xs leading-relaxed text-[#0F172A]">{{ \Illuminate\Support\Str::limit($source->extracted_text, 1000) }}</pre>
                                    </div>
                                @endif

                                @if (in_array($source->status, [\App\Models\BusinessSource::STATUS_PENDING, \App\Models\BusinessSource::STATUS_FAILED, \App\Models\BusinessSource::STATUS_BLOCKED], true) && ! in_array($source->type, [\App\Models\BusinessSource::TYPE_MANUAL, \App\Models\BusinessSource::TYPE_WEB_SEARCH], true))
                                    @php
                                        $actionRoute = $source->status === \App\Models\BusinessSource::STATUS_PENDING
                                            ? route('businesses.sources.process', [$business, $source])
                                            : route('businesses.sources.retry', [$business, $source]);
                                    @endphp
                                    <form method="POST" action="{{ $actionRoute }}" class="mt-3 space-y-2.5">
                                        @csrf
                                        <label class="flex items-start gap-2 text-xs text-[#64748B]">
                                            <input
                                                type="checkbox"
                                                name="consent"
                                                value="1"
                                                required
                                                class="mt-0.5 h-3.5 w-3.5 rounded border-[#CBD5E1] text-[#4F46E5] focus:ring-[#4F46E5]"
                                            >
                                            <span>I confirm external processing consent for this source.</span>
                                        </label>
                                        <button
                                            type="submit"
                                            class="inline-flex items-center justify-center rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3 py-1.5 text-xs font-semibold text-[#0F172A] shadow-2xs transition-colors hover:bg-[#EEF2FF] hover:text-[#4F46E5] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                                        >
                                            {{ $source->status === \App\Models\BusinessSource::STATUS_PENDING ? 'Process Source' : 'Retry Source' }}
                                        </button>
                                    </form>
                                @endif
                            </article>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Discovered Web Search Candidates --}}
            <div class="mt-8 rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                <h2 class="text-lg font-semibold text-[#0F172A]">Discovered Web Search Snippets</h2>
                <p class="mt-1 text-sm text-[#64748B]">
                    Search snippets are unverified candidates returned by web search and may include businesses with similar names.
                </p>

                @if ($searchSources->isEmpty())
                    <p class="mt-4 text-sm text-[#64748B]">No web search results have been stored yet.</p>
                @else
                    <div class="mt-5 space-y-4">
                        @foreach ($searchSources as $result)
                            @php
                                $scheme = strtolower((string) parse_url((string) $result->url, PHP_URL_SCHEME));
                                $isSafeHttpUrl = in_array($scheme, ['http', 'https'], true);
                            @endphp
                            <article class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-4">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div class="min-w-0 flex-1">
                                        <p class="text-xs font-semibold uppercase tracking-wide text-[#4F46E5]">Web Search Snippet (Unverified)</p>
                                        <h3 class="mt-1 text-sm font-semibold text-[#0F172A]">{{ $result->original_name }}</h3>
                                        @if ($isSafeHttpUrl)
                                            <a
                                                href="{{ $result->url }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="mt-1 block break-all text-xs font-medium text-[#4F46E5] hover:underline"
                                            >
                                                {{ $result->url }}
                                            </a>
                                        @endif
                                    </div>
                                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $statusBadgeClass($result->status) }}">
                                        {{ ucfirst($result->status) }}
                                    </span>
                                </div>

                                @if ($result->extracted_text)
                                    <p class="mt-2.5 whitespace-pre-line text-xs leading-relaxed text-[#64748B]">{{ $result->extracted_text }}</p>
                                @endif
                            </article>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Manual Fallback Controls --}}
            <div class="mt-8 rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                <h2 class="text-lg font-semibold text-[#0F172A]">Manual Fallback for Blocked Links or Extra Details</h2>
                <p class="mt-1 text-sm text-[#64748B]">
                    If a social profile or website blocked automated access, paste the visible business details or upload a screenshot here.
                </p>

                <form
                    method="POST"
                    action="{{ route('businesses.sources.manual', $business) }}"
                    enctype="multipart/form-data"
                    class="mt-5 space-y-4"
                >
                    @csrf

                    <div>
                        <label for="source_label" class="block text-sm font-medium text-[#0F172A]">Source label (optional)</label>
                        <input
                            id="source_label"
                            name="source_label"
                            type="text"
                            value="{{ old('source_label') }}"
                            placeholder="e.g., Instagram bio & opening hours"
                            class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2 text-sm text-[#0F172A] shadow-xs focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                        >
                    </div>

                    <div>
                        <label for="manual_text" class="block text-sm font-medium text-[#0F172A]">Pasted business information</label>
                        <textarea
                            id="manual_text"
                            name="manual_text"
                            rows="4"
                            placeholder="Paste opening hours, phone number, address, services, or menu details..."
                            class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2 text-sm text-[#0F172A] shadow-xs focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                        >{{ old('manual_text') }}</textarea>
                    </div>

                    <div>
                        <label for="screenshot" class="block text-sm font-medium text-[#0F172A]">Optional screenshot (JPG, JPEG, PNG, WebP, max 5 MB)</label>
                        <input
                            id="screenshot"
                            name="screenshot"
                            type="file"
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                            class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] p-2 text-sm text-[#0F172A] file:mr-4 file:rounded-md file:border-0 file:bg-[#4F46E5] file:px-3.5 file:py-2 file:text-xs file:font-semibold file:text-white hover:file:bg-[#4338CA]"
                        >
                    </div>

                    <button
                        type="submit"
                        class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                    >
                        Save Manual Information
                    </button>
                </form>
            </div>

            {{-- Fact Verification Workflow Step --}}
            <div class="mt-8 rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#4F46E5]">Next Step &middot; Phase 5 Verification</p>
                <h2 class="mt-1 text-lg font-semibold text-[#0F172A]">Confirm Business Identity &amp; Verify Facts</h2>
                <p class="mt-2 text-sm text-[#64748B]">
                    Collected evidence remains unverified. Next, confirm which sources belong to your business, extract structured facts, and resolve any conflicting details before generating your website.
                </p>

                <div class="mt-5 flex flex-wrap gap-3">
                    <a
                        href="{{ route('businesses.identity.show', $business) }}"
                        class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                    >
                        Confirm Business Identity
                    </a>
                    <a
                        href="{{ route('businesses.facts.show', $business) }}"
                        class="inline-flex items-center justify-center rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-5 py-2.5 text-sm font-semibold text-[#0F172A] transition-colors hover:bg-[#F8FAFC]"
                    >
                        Review Business Facts
                    </a>
                </div>
            </div>
        </div>
    </section>
@endsection
