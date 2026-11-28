@extends('layouts.app')

@section('title', 'Review Business Information — AI SiteBuilder')

@section('content')
    @php
        $pendingCount = $pendingFacts->count();
        $conflictCount = $conflictingGroups->flatten()->count();
        $confirmedCount = $confirmedFacts->count();
    @endphp

    <section aria-labelledby="facts-heading" class="py-10 sm:py-14">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                <a
                    href="{{ route('businesses.identity.show', $business) }}"
                    class="inline-flex items-center gap-1.5 rounded-md text-sm font-medium text-[#64748B] hover:text-[#0F172A] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                    </svg>
                    Review Business Identity
                </a>

                <div class="flex items-center gap-4 text-sm">
                    <a href="{{ route('businesses.research.show', $business) }}" class="font-medium text-[#64748B] hover:text-[#0F172A]">Research</a>
                    <a href="{{ route('businesses.show', $business) }}" class="font-medium text-[#64748B] hover:text-[#0F172A]">Business Details</a>
                </div>
            </div>

            @if (session('status'))
                <div role="status" class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
                    {{ session('status') }}
                </div>
            @endif

            @if (session('extraction_warning'))
                <div role="alert" class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    {{ session('extraction_warning') }}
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

            <x-workflow-steps :business="$business" current="facts" />

            {{-- Summary & Fact Extraction Trigger --}}
            <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                <div class="flex flex-col gap-4 border-b border-[#E2E8F0] pb-6 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-[#4F46E5]">Fact Verification</p>
                        <h1 id="facts-heading" class="mt-1 text-2xl font-bold tracking-tight text-[#0F172A] sm:text-3xl">
                            Review your business information
                        </h1>
                        <p class="mt-1 text-sm text-[#64748B]">
                            {{ $business->name ?: 'Untitled business' }}@if ($business->city) &middot; {{ $business->city }}@endif
                        </p>
                    </div>

                    <span class="self-start rounded-full bg-[#EEF2FF] px-3 py-1 text-xs font-semibold text-[#4F46E5]">
                        {{ str_replace('_', ' ', ucfirst($business->status)) }}
                    </span>
                </div>

                <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3">
                        <p class="text-xs text-[#64748B]">Pending Review</p>
                        <p class="mt-1 text-lg font-bold text-[#0F172A]">{{ $pendingCount }}</p>
                    </div>
                    <div class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3">
                        <p class="text-xs text-[#64748B]">Conflicts</p>
                        <p class="mt-1 text-lg font-bold text-amber-700">{{ $conflictCount }}</p>
                    </div>
                    <div class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3">
                        <p class="text-xs text-[#64748B]">Confirmed</p>
                        <p class="mt-1 text-lg font-bold text-emerald-700">{{ $confirmedCount }}</p>
                    </div>
                    <div class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3">
                        <p class="text-xs text-[#64748B]">Accepted Sources</p>
                        <p class="mt-1 text-lg font-bold text-[#0F172A]">{{ $acceptedSourcesCount }}</p>
                    </div>
                </div>

                @if (! $business->hasConfirmedIdentity())
                    <div class="mt-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                        <p class="font-semibold">Confirm business identity first</p>
                        <p class="mt-1">
                            You must review and accept the sources belonging to your business before extracting structured facts.
                        </p>
                        <a
                            href="{{ route('businesses.identity.show', $business) }}"
                            class="mt-3 inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-4 py-2 text-xs font-semibold text-white hover:bg-[#4338CA]"
                        >
                            Confirm Business Identity
                        </a>
                    </div>
                @else
                    <form method="POST" action="{{ route('businesses.facts.extract', $business) }}" class="mt-6 space-y-3">
                        @csrf
                        <label class="flex items-start gap-2.5 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3.5 text-sm text-[#0F172A]">
                            <input
                                type="checkbox"
                                name="consent"
                                value="1"
                                required
                                class="mt-0.5 h-4 w-4 rounded border-[#CBD5E1] text-[#4F46E5] focus:ring-[#4F46E5]"
                            >
                            <span>
                                I confirm permission to send my <strong>accepted</strong> source text ({{ $acceptedSourcesCount }} source(s)) to Gemini to extract candidate facts. Unreviewed ({{ $unreviewedSourcesCount }}) and rejected sources will not be sent.
                            </span>
                        </label>

                        <button
                            type="submit"
                            class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                        >
                            Extract Business Facts
                        </button>
                    </form>
                @endif
            </div>

            {{-- SECTION A — Conflict Resolution --}}
            <div class="mt-8 rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                <h2 class="text-lg font-semibold text-[#0F172A]">Section A — Conflict Resolution</h2>
                <p class="mt-1 text-sm text-[#64748B]">
                    When accepted sources report different values for the same single-value field or comparable price, review the evidence side by side and choose the accurate value.
                </p>

                @if ($conflictingGroups->isEmpty())
                    <p class="mt-4 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-4 text-sm text-[#64748B]">
                        No unresolved conflicts detected.
                    </p>
                @else
                    <div class="mt-5 space-y-6">
                        @foreach ($conflictingGroups as $field => $candidates)
                            <div class="rounded-xl border border-amber-200 bg-amber-50/40 p-4 sm:p-5">
                                <h3 class="text-base font-semibold text-[#0F172A]">
                                    Conflicting {{ \App\Models\BusinessFact::fieldLabel((string) $field) }}
                                </h3>
                                @if ($field === 'phone')
                                    <p class="mt-1 text-xs text-[#64748B]">
                                        For the MVP website, choose one primary phone number (competing alternatives will be marked rejected while preserving evidence).
                                    </p>
                                @endif

                                <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
                                    @foreach ($candidates as $candidate)
                                        <article class="flex flex-col justify-between rounded-xl border border-[#E2E8F0] bg-[#FFFFFF] p-4 shadow-2xs">
                                            <div>
                                                <p class="text-sm font-semibold text-[#0F172A]">{{ $candidate->value }}</p>
                                                <p class="mt-1 text-xs text-[#64748B]">
                                                    Source:
                                                    @if ($candidate->source)
                                                        {{ $candidate->source->original_name ?: ($candidate->source->url ?: $candidate->source->type) }}
                                                    @else
                                                        {{ str_replace('_', ' ', ucfirst($candidate->origin)) }}
                                                    @endif
                                                </p>

                                                @if ($candidate->source?->url)
                                                    @php
                                                        $scheme = strtolower((string) parse_url($candidate->source->url, PHP_URL_SCHEME));
                                                    @endphp
                                                    @if (in_array($scheme, ['http', 'https'], true))
                                                        <a
                                                            href="{{ $candidate->source->url }}"
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            class="mt-1 block break-all text-xs text-[#4F46E5] hover:underline"
                                                        >
                                                            {{ $candidate->source->url }}
                                                        </a>
                                                    @endif
                                                @endif

                                                @if ($candidate->evidence)
                                                    <p class="mt-2 rounded-lg bg-[#F8FAFC] p-2.5 text-xs text-[#64748B]">
                                                        "{{ $candidate->evidence }}"
                                                    </p>
                                                @endif
                                            </div>

                                            <div class="mt-4 flex flex-wrap gap-2">
                                                <form method="POST" action="{{ route('businesses.facts.confirm', [$business, $candidate]) }}">
                                                    @csrf
                                                    <button
                                                        type="submit"
                                                        class="rounded-lg bg-[#4F46E5] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#4338CA]"
                                                    >
                                                        Confirm This Value
                                                    </button>
                                                </form>

                                                <form method="POST" action="{{ route('businesses.facts.reject', [$business, $candidate]) }}">
                                                    @csrf
                                                    <button
                                                        type="submit"
                                                        class="rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3 py-1.5 text-xs font-semibold text-[#0F172A] hover:bg-[#F8FAFC]"
                                                    >
                                                        Reject
                                                    </button>
                                                </form>
                                            </div>
                                        </article>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- SECTION B — Available Candidate Facts --}}
            <div class="mt-8 rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                <h2 class="text-lg font-semibold text-[#0F172A]">Section B — Pending Candidate Facts</h2>
                <p class="mt-1 text-sm text-[#64748B]">
                    Pending facts come from your inputs or accepted sources and are <strong>not verified</strong> until you explicitly confirm them.
                </p>

                @if ($pendingFacts->isEmpty())
                    <p class="mt-4 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-4 text-sm text-[#64748B]">
                        No pending candidate facts waiting for review.
                    </p>
                @else
                    <div class="mt-5 space-y-3">
                        @foreach ($pendingFacts as $fact)
                            <article class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-4">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div class="min-w-0 flex-1">
                                        <span class="text-xs font-semibold uppercase tracking-wide text-[#4F46E5]">
                                            {{ \App\Models\BusinessFact::fieldLabel($fact->field) }}
                                        </span>
                                        <p class="mt-1 text-sm font-semibold text-[#0F172A]">{{ $fact->value }}</p>
                                        <p class="mt-1 text-xs text-[#64748B]">
                                            Origin: {{ str_replace('_', ' ', $fact->origin) }}
                                            @if ($fact->source)
                                                &middot; Source: {{ $fact->source->original_name ?: ($fact->source->url ?: $fact->source->type) }}
                                            @endif
                                        </p>
                                        @if ($fact->evidence)
                                            <p class="mt-2 rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] p-2.5 text-xs text-[#64748B]">
                                                {{ $fact->evidence }}
                                            </p>
                                        @endif
                                    </div>

                                    <div class="flex shrink-0 gap-2">
                                        <form method="POST" action="{{ route('businesses.facts.confirm', [$business, $fact]) }}">
                                            @csrf
                                            <button
                                                type="submit"
                                                class="rounded-lg bg-[#4F46E5] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#4338CA]"
                                            >
                                                Confirm
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('businesses.facts.reject', [$business, $fact]) }}">
                                            @csrf
                                            <button
                                                type="submit"
                                                class="rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3 py-1.5 text-xs font-semibold text-[#0F172A] hover:bg-[#F8FAFC]"
                                            >
                                                Reject
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- SECTION C — Missing Information & Manual Entry --}}
            <div class="mt-8 rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                <h2 class="text-lg font-semibold text-[#0F172A]">Section C — Missing Information &amp; Manual Corrections</h2>
                <p class="mt-1 text-sm text-[#64748B]">
                    Unknown fields will never be invented. Enter a verified detail manually below, or leave optional fields omitted from the website.
                </p>

                @if (count($missingFields) > 0)
                    <div class="mt-4 flex flex-wrap gap-2">
                        @foreach ($missingFields as $item)
                            <span class="rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-3 py-1.5 text-xs text-[#0F172A]">
                                <strong>{{ $item['label'] }}:</strong>
                                {{ $item['required'] ? 'Required before approval' : 'Missing — optional (may omit from website)' }}
                            </span>
                        @endforeach
                    </div>
                @endif

                <form method="POST" action="{{ route('businesses.facts.manual', $business) }}" class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-12">
                    @csrf
                    <div class="sm:col-span-4">
                        <label for="manual_field" class="block text-sm font-medium text-[#0F172A]">Field</label>
                        <select
                            id="manual_field"
                            name="field"
                            class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3 py-2.5 text-sm text-[#0F172A] focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                        >
                            @foreach (\App\Models\BusinessFact::ALLOWED_FIELDS as $allowedField)
                                <option value="{{ $allowedField }}" {{ old('field') === $allowedField ? 'selected' : '' }}>
                                    {{ \App\Models\BusinessFact::fieldLabel($allowedField) }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="sm:col-span-8">
                        <label for="manual_value" class="block text-sm font-medium text-[#0F172A]">Accurate value</label>
                        <input
                            id="manual_value"
                            name="value"
                            type="text"
                            required
                            value="{{ old('value') }}"
                            placeholder="Enter exact business detail..."
                            class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#0F172A] focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                        >
                    </div>

                    <div class="sm:col-span-12 flex flex-wrap items-center justify-between gap-3">
                        <label class="inline-flex items-center gap-2 text-xs text-[#64748B]">
                            <input
                                type="checkbox"
                                name="resolve_conflicts"
                                value="1"
                                class="h-4 w-4 rounded border-[#CBD5E1] text-[#4F46E5] focus:ring-[#4F46E5]"
                            >
                            <span>Replace any existing candidate or conflicting values for this single-value field</span>
                        </label>

                        <button
                            type="submit"
                            class="inline-flex items-center justify-center rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-4 py-2 text-sm font-semibold text-[#0F172A] shadow-2xs hover:bg-[#F8FAFC]"
                        >
                            Add Manual Fact
                        </button>
                    </div>
                </form>
            </div>

            {{-- SECTION D — Final Review & Confirmation --}}
            <div class="mt-8 rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                <h2 class="text-lg font-semibold text-[#0F172A]">Section D — Confirmed Facts &amp; Final Approval</h2>
                <p class="mt-1 text-sm text-[#64748B]">
                    Only the owner-confirmed facts listed below are eligible for website generation and editing.
                </p>

                @if ($confirmedFacts->isEmpty())
                    <p class="mt-4 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-4 text-sm text-[#64748B]">
                        No facts have been confirmed yet.
                    </p>
                @else
                    <dl class="mt-5 divide-y divide-[#E2E8F0] rounded-xl border border-[#E2E8F0] bg-[#F8FAFC]">
                        @foreach ($confirmedFacts as $confirmed)
                            <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                                <div class="min-w-0 flex-1">
                                    <dt class="text-xs font-semibold uppercase tracking-wide text-[#64748B]">
                                        {{ \App\Models\BusinessFact::fieldLabel($confirmed->field) }}
                                    </dt>
                                    <dd class="mt-0.5 font-medium text-[#0F172A]">{{ $confirmed->value }}</dd>
                                </div>
                                <form method="POST" action="{{ route('businesses.facts.reject', [$business, $confirmed]) }}">
                                    @csrf
                                    <button type="submit" class="text-xs font-medium text-[#64748B] hover:text-red-700">
                                        Remove
                                    </button>
                                </form>
                            </div>
                        @endforeach
                    </dl>
                @endif

                @if ($business->hasConfirmedFacts())
                    <div class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
                        <p class="font-semibold">Business information confirmed ({{ $business->facts_confirmed_at->format('M j, Y g:i A') }})</p>
                        <p class="mt-1">
                            Your confirmed facts are saved and ready for website generation. Editing any fact or changing accepted sources will require re-approval.
                        </p>
                        <div class="mt-4 flex flex-wrap gap-2.5">
                            @if ($business->website !== null)
                                <a
                                    href="{{ route('websites.preview', $business->website) }}"
                                    class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-5 py-2 text-xs font-semibold text-white hover:bg-[#4338CA]"
                                >
                                    View Website Preview
                                </a>
                                <a
                                    href="{{ route('websites.edit', $business->website) }}"
                                    class="inline-flex items-center justify-center rounded-lg border border-[#4F46E5] bg-white px-5 py-2 text-xs font-semibold text-[#4F46E5] hover:bg-[#EEF2FF]"
                                >
                                    Edit Website &amp; Sync Draft
                                </a>
                            @else
                                <a
                                    href="{{ route('businesses.website.create', $business) }}"
                                    class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-5 py-2 text-xs font-semibold text-white hover:bg-[#4338CA]"
                                >
                                    Generate Website
                                </a>
                            @endif
                        </div>
                    </div>
                @elseif ($business->website !== null)
                    <div class="mt-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-950">
                        <strong>Website draft exists:</strong> After finishing edits below, click <strong>Confirm Information &amp; Continue</strong> and return to the
                        <a href="{{ route('websites.edit', $business->website) }}" class="font-semibold underline">Website Editor</a> to synchronize your draft.
                    </div>
                @endif

                @if (! $finalizeCheck['ready'])
                    <div class="mt-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                        <p class="font-semibold">Before final confirmation:</p>
                        <ul class="mt-1.5 list-disc space-y-1 pl-5">
                            @foreach ($finalizeCheck['reasons'] as $reason)
                                <li>{{ $reason }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('businesses.facts.finalize', $business) }}" class="mt-6 space-y-4">
                    @csrf
                    <label class="flex items-start gap-2.5 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3.5 text-sm text-[#0F172A]">
                        <input
                            type="checkbox"
                            name="final_approval"
                            value="1"
                            required
                            class="mt-0.5 h-4 w-4 rounded border-[#CBD5E1] text-[#4F46E5] focus:ring-[#4F46E5]"
                        >
                        <span>
                            I confirm that the approved facts above accurately represent my business and understand omitted fields will not be invented.
                        </span>
                    </label>

                    <button
                        type="submit"
                        class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                    >
                        Confirm Information &amp; Continue
                    </button>
                </form>
            </div>
        </div>
    </section>
@endsection
