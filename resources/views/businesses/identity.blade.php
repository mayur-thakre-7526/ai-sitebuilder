@extends('layouts.app')

@section('title', 'Confirm Business Identity — AI SiteBuilder')

@section('content')
    @php
        $badgeClass = static function (string $identityStatus): string {
            return match ($identityStatus) {
                \App\Models\BusinessSource::IDENTITY_ACCEPTED => 'bg-emerald-50 text-emerald-700',
                \App\Models\BusinessSource::IDENTITY_REJECTED => 'bg-red-50 text-red-700',
                default => 'bg-slate-100 text-slate-700',
            };
        };
    @endphp

    <section aria-labelledby="identity-heading" class="py-10 sm:py-14">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                <a
                    href="{{ route('businesses.research.show', $business) }}"
                    class="inline-flex items-center gap-1.5 rounded-md text-sm font-medium text-[#64748B] hover:text-[#0F172A] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                    </svg>
                    Back to Research Results
                </a>

                @if ($business->hasConfirmedIdentity())
                    <a
                        href="{{ route('businesses.facts.show', $business) }}"
                        class="text-sm font-semibold text-[#4F46E5] hover:underline"
                    >
                        Go to Fact Review &rarr;
                    </a>
                @endif
            </div>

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

            <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#4F46E5]">Step 1 of Verification</p>
                <h1 id="identity-heading" class="mt-1 text-2xl font-bold tracking-tight text-[#0F172A] sm:text-3xl">
                    Confirm your business identity
                </h1>
                <p class="mt-2 text-sm text-[#64748B]">
                    Review each collected source below and accept only the sources that actually belong to your business.
                </p>

                <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    <strong>Watch for similarly named businesses:</strong> Search results or public directories may belong to a different business with the same name or a branch in another city. Only sources you mark as <strong>Accepted</strong> will be used for fact extraction.
                </div>

                <div class="mt-6 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-[#64748B]">Original Business Input</p>
                    <p class="mt-1 text-base font-semibold text-[#0F172A]">{{ $business->name ?: 'Not provided yet' }}</p>
                    @if ($business->city)
                        <p class="mt-0.5 text-sm text-[#64748B]">City: {{ $business->city }}</p>
                    @endif
                </div>

                <form method="POST" action="{{ route('businesses.identity.confirm', $business) }}" class="mt-8 space-y-8">
                    @csrf

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="business_name" class="block text-sm font-medium text-[#0F172A]">
                                Confirm or enter your business name
                            </label>
                            <input
                                id="business_name"
                                name="business_name"
                                type="text"
                                value="{{ old('business_name', $business->name) }}"
                                placeholder="e.g., Sunrise Bakery"
                                class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#0F172A] shadow-xs focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                            >
                        </div>

                        <div>
                            <label for="city" class="block text-sm font-medium text-[#0F172A]">
                                City / location (optional)
                            </label>
                            <input
                                id="city"
                                name="city"
                                type="text"
                                value="{{ old('city', $business->city) }}"
                                placeholder="e.g., Pune"
                                class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#0F172A] shadow-xs focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                            >
                        </div>
                    </div>

                    @if ($sources->isEmpty())
                        <div class="rounded-xl border border-dashed border-[#CBD5E1] bg-[#F8FAFC] p-6 text-center">
                            <p class="text-sm font-semibold text-[#0F172A]">No sources are available for review yet</p>
                            <p class="mt-1 text-sm text-[#64748B]">
                                You can confirm your business name manually above, or return to the research page to add links or upload files.
                            </p>
                        </div>
                    @else
                        <div class="space-y-4">
                            <h2 class="text-lg font-semibold text-[#0F172A]">Candidate Sources &amp; Evidence Excerpts</h2>

                            @foreach ($sources as $source)
                                @php
                                    $selectedStatus = old("decisions.{$source->id}", $source->identity_status);
                                    $scheme = strtolower((string) parse_url((string) $source->url, PHP_URL_SCHEME));
                                    $isSafeHttpUrl = in_array($scheme, ['http', 'https'], true);
                                @endphp
                                <article class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-4 sm:p-5">
                                    <div class="flex flex-wrap items-start justify-between gap-3">
                                        <div class="min-w-0 flex-1">
                                            <span class="text-xs font-semibold uppercase tracking-wide text-[#64748B]">
                                                {{ str_replace('_', ' ', $source->type) }} &middot; Source status: {{ $source->status }}
                                            </span>
                                            <h3 class="mt-1 text-sm font-semibold text-[#0F172A]">
                                                {{ $source->original_name ?: ($source->url ?: 'Submitted source') }}
                                            </h3>
                                            @if ($source->url && $isSafeHttpUrl)
                                                <a
                                                    href="{{ $source->url }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="mt-1 block break-all text-xs font-medium text-[#4F46E5] hover:underline"
                                                >
                                                    {{ $source->url }}
                                                </a>
                                            @endif
                                        </div>

                                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $badgeClass($source->identity_status) }}">
                                            {{ ucfirst($source->identity_status) }}
                                        </span>
                                    </div>

                                    @if ($source->extracted_text)
                                        <div class="mt-3 rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] p-3">
                                            <p class="text-xs leading-relaxed text-[#0F172A]">
                                                {{ \Illuminate\Support\Str::limit($source->extracted_text, 400) }}
                                            </p>
                                        </div>
                                    @endif

                                    <fieldset class="mt-4">
                                        <legend class="sr-only">Identity decision for source {{ $source->id }}</legend>
                                        <div class="flex flex-wrap gap-4 text-sm">
                                            <label class="inline-flex items-center gap-2 text-[#0F172A]">
                                                <input
                                                    type="radio"
                                                    name="decisions[{{ $source->id }}]"
                                                    value="{{ \App\Models\BusinessSource::IDENTITY_ACCEPTED }}"
                                                    {{ $selectedStatus === \App\Models\BusinessSource::IDENTITY_ACCEPTED ? 'checked' : '' }}
                                                    class="h-4 w-4 border-[#CBD5E1] text-[#4F46E5] focus:ring-[#4F46E5]"
                                                >
                                                <span>Accept (this is my business)</span>
                                            </label>

                                            <label class="inline-flex items-center gap-2 text-[#0F172A]">
                                                <input
                                                    type="radio"
                                                    name="decisions[{{ $source->id }}]"
                                                    value="{{ \App\Models\BusinessSource::IDENTITY_REJECTED }}"
                                                    {{ $selectedStatus === \App\Models\BusinessSource::IDENTITY_REJECTED ? 'checked' : '' }}
                                                    class="h-4 w-4 border-[#CBD5E1] text-[#4F46E5] focus:ring-[#4F46E5]"
                                                >
                                                <span>Reject (different business / irrelevant)</span>
                                            </label>

                                            <label class="inline-flex items-center gap-2 text-[#64748B]">
                                                <input
                                                    type="radio"
                                                    name="decisions[{{ $source->id }}]"
                                                    value="{{ \App\Models\BusinessSource::IDENTITY_UNREVIEWED }}"
                                                    {{ $selectedStatus === \App\Models\BusinessSource::IDENTITY_UNREVIEWED ? 'checked' : '' }}
                                                    class="h-4 w-4 border-[#CBD5E1] text-[#4F46E5] focus:ring-[#4F46E5]"
                                                >
                                                <span>Keep Unreviewed</span>
                                            </label>
                                        </div>
                                    </fieldset>
                                </article>
                            @endforeach
                        </div>
                    @endif

                    <label class="flex items-start gap-2.5 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3.5 text-sm text-[#0F172A]">
                        <input
                            type="checkbox"
                            name="none_match"
                            value="1"
                            class="mt-0.5 h-4 w-4 rounded border-[#CBD5E1] text-[#4F46E5] focus:ring-[#4F46E5]"
                        >
                        <span>
                            None of the unreviewed web search candidates match my business (reject remaining web search candidates and continue with manual/accepted sources).
                        </span>
                    </label>

                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <a
                            href="{{ route('businesses.research.show', $business) }}"
                            class="inline-flex items-center justify-center rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-5 py-2.5 text-sm font-semibold text-[#0F172A] hover:bg-[#F8FAFC]"
                        >
                            Return to Research
                        </a>

                        <button
                            type="submit"
                            class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                        >
                            Save Identity Selection &amp; Continue
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </section>
@endsection
