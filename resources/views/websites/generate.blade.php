@extends('layouts.app')

@section('title', 'Generate Website — '.($business->name ?: 'AI SiteBuilder'))

@section('content')
    @php
        $grouped = collect($facts)->groupBy('field');
        $businessName = $grouped->get('business_name')?->first()['value'] ?? $business->name;
    @endphp

    <section aria-labelledby="generate-heading" class="py-10 sm:py-14">
        <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8">
            <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                <a
                    href="{{ route('businesses.facts.show', $business) }}"
                    class="inline-flex items-center gap-1.5 rounded-md text-sm font-medium text-[#64748B] hover:text-[#0F172A] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                    </svg>
                    Back to Business Facts
                </a>

                <a href="{{ route('dashboard') }}" class="text-sm font-medium text-[#64748B] hover:text-[#0F172A]">
                    Dashboard
                </a>
            </div>

            @if ($errors->any())
                <div role="alert" class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    <p class="font-semibold">Unable to generate website:</p>
                    <ul class="mt-1.5 list-disc space-y-1 pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <x-workflow-steps :business="$business" current="generate" />

            <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#4F46E5]">Phase 6 &middot; Website Generation</p>
                <h1 id="generate-heading" class="mt-1 text-2xl font-bold tracking-tight text-[#0F172A] sm:text-3xl">
                    Your business website is ready to be created
                </h1>
                <p class="mt-2 text-sm text-[#64748B]">
                    Generating a website for <strong class="text-[#0F172A]">{{ $businessName }}</strong> using {{ count($facts) }} owner-confirmed fact(s).
                </p>

                <ul class="mt-5 grid grid-cols-1 gap-3 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-4 text-xs text-[#64748B] sm:grid-cols-2">
                    <li>&bull; Only your confirmed business facts will be used.</li>
                    <li>&bull; Missing fields will be omitted cleanly—nothing will be invented.</li>
                    <li>&bull; Gemini selects an appropriate theme, section order, and layout.</li>
                    <li>&bull; Your generated website remains a private draft until published.</li>
                </ul>

                {{-- Confirmed Facts Summary --}}
                <div class="mt-6">
                    <h2 class="text-base font-semibold text-[#0F172A]">Approved Information Summary</h2>
                    <dl class="mt-3 divide-y divide-[#E2E8F0] rounded-xl border border-[#E2E8F0] bg-[#F8FAFC]">
                        @foreach ($grouped as $field => $items)
                            <div class="px-4 py-3 text-sm sm:grid sm:grid-cols-3 sm:gap-4">
                                <dt class="text-xs font-semibold uppercase tracking-wide text-[#64748B]">
                                    {{ \App\Models\BusinessFact::fieldLabel((string) $field) }}
                                </dt>
                                <dd class="mt-1 text-[#0F172A] sm:col-span-2 sm:mt-0">
                                    @if ($items->count() === 1)
                                        {{ $items->first()['value'] }}
                                    @else
                                        <ul class="list-disc space-y-1 pl-4">
                                            @foreach ($items as $item)
                                                <li>{{ $item['value'] }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </div>

                <form
                    method="POST"
                    action="{{ route('businesses.website.generate', $business) }}"
                    data-generate-form
                    class="mt-8 space-y-6"
                >
                    @csrf

                    {{-- Optional Photo Selection --}}
                    <div>
                        <h2 class="text-base font-semibold text-[#0F172A]">Optional Business Photos for Gallery</h2>
                        <p class="mt-1 text-sm text-[#64748B]">
                            Select uploaded photos to display on your website. Original uploads stay private unless selected here.
                        </p>

                        @if ($availablePhotos->isEmpty())
                            <p class="mt-3 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-4 text-sm text-[#64748B]">
                                No uploaded business photos available. The gallery section will be omitted automatically.
                            </p>
                        @else
                            <div class="mt-3 space-y-2.5">
                                @foreach ($availablePhotos as $photo)
                                    <label class="flex items-center gap-3 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3.5 text-sm text-[#0F172A]">
                                        <input
                                            type="checkbox"
                                            name="selected_images[]"
                                            value="{{ $photo->id }}"
                                            {{ in_array($photo->id, (array) old('selected_images', []), true) ? 'checked' : '' }}
                                            class="h-4 w-4 rounded border-[#CBD5E1] text-[#4F46E5] focus:ring-[#4F46E5]"
                                        >
                                        <span class="font-medium">{{ $photo->original_name }}</span>
                                        <span class="text-xs text-[#64748B]">({{ $photo->mime_type }})</span>
                                    </label>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <label class="flex items-start gap-2.5 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-3.5 text-sm text-[#0F172A]">
                        <input
                            type="checkbox"
                            name="consent"
                            value="1"
                            required
                            class="mt-0.5 h-4 w-4 rounded border-[#CBD5E1] text-[#4F46E5] focus:ring-[#4F46E5]"
                        >
                        <span>
                            I confirm permission to send my confirmed business facts to Gemini to generate my website layout plan.
                        </span>
                    </label>

                    <div class="flex flex-wrap items-center gap-4">
                        <button
                            type="submit"
                            data-generate-submit
                            class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                        >
                            Generate Website
                        </button>

                        <span id="generate-loading" class="hidden text-sm font-medium text-[#4F46E5]" role="status" aria-live="polite">
                            Generating your website plan with Gemini&hellip; please wait.
                        </span>
                    </div>
                </form>
            </div>
        </div>
    </section>
@endsection
