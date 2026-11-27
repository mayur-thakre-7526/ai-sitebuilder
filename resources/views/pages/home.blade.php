@extends('layouts.app')

@section('title', 'AI SiteBuilder — Your business deserves a website')

@section('content')
    {{-- Hero Section --}}
    <section aria-labelledby="hero-heading" class="border-b border-[#E2E8F0] bg-[#FFFFFF]">
        <div class="mx-auto max-w-6xl px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
            <div class="grid grid-cols-1 items-center gap-12 lg:grid-cols-12">
                <div class="lg:col-span-6">
                    <p class="inline-flex items-center gap-2 rounded-full border border-[#E2E8F0] bg-[#F8FAFC] px-3.5 py-1 text-xs font-semibold uppercase tracking-wide text-[#4F46E5]">
                        AI-powered website builder
                    </p>
                    <h1 id="hero-heading" class="mt-4 text-3xl font-bold tracking-tight text-[#0F172A] sm:text-4xl lg:text-5xl lg:leading-tight">
                        Your business deserves a website.
                    </h1>
                    <p class="mt-5 text-base leading-relaxed text-[#64748B] sm:text-lg">
                        Turn your business information, documents and online presence into a professional website with AI.
                    </p>

                    <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:items-center">
                        @auth
                            <a
                                href="{{ route('dashboard') }}"
                                class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-6 py-3 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                            >
                                Go to Dashboard
                            </a>
                        @else
                            <a
                                href="{{ route('register') }}"
                                class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-6 py-3 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                            >
                                Build My Website
                            </a>
                        @endauth
                        <a
                            href="#how-it-works"
                            class="inline-flex items-center justify-center rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-6 py-3 text-sm font-semibold text-[#0F172A] shadow-sm transition-colors hover:bg-[#F8FAFC] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                        >
                            See How It Works
                        </a>
                    </div>
                </div>

                {{-- Clean Website Builder Preview Illustration --}}
                <div class="lg:col-span-6">
                    <div class="rounded-2xl border border-[#E2E8F0] bg-[#F8FAFC] p-4 shadow-sm sm:p-6" aria-label="Website builder preview illustration">
                        <div class="overflow-hidden rounded-xl border border-[#E2E8F0] bg-[#FFFFFF] shadow-sm">
                            <div class="flex items-center justify-between border-b border-[#E2E8F0] bg-[#F8FAFC] px-4 py-2.5">
                                <div class="flex items-center gap-1.5" aria-hidden="true">
                                    <span class="h-2.5 w-2.5 rounded-full bg-[#CBD5E1]"></span>
                                    <span class="h-2.5 w-2.5 rounded-full bg-[#CBD5E1]"></span>
                                    <span class="h-2.5 w-2.5 rounded-full bg-[#CBD5E1]"></span>
                                </div>
                                <span class="rounded-md border border-[#E2E8F0] bg-[#FFFFFF] px-3 py-0.5 text-[11px] font-medium text-[#64748B]">
                                    Website Preview
                                </span>
                                <span class="text-[11px] font-semibold text-[#4F46E5]">Draft</span>
                            </div>

                            <div class="space-y-4 p-5">
                                <div class="rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] p-4">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="text-xs font-semibold uppercase tracking-wide text-[#4F46E5]">Hero Section</span>
                                        <span class="rounded-full bg-[#EEF2FF] px-2.5 py-0.5 text-[11px] font-medium text-[#4F46E5]">Source Verified</span>
                                    </div>
                                    <div class="mt-3 h-4 w-3/4 rounded bg-[#0F172A]/15"></div>
                                    <div class="mt-2 h-3 w-full rounded bg-[#64748B]/15"></div>
                                    <div class="mt-1.5 h-3 w-5/6 rounded bg-[#64748B]/15"></div>
                                </div>

                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div class="rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] p-3.5">
                                        <div class="flex items-center gap-2">
                                            <svg class="h-4 w-4 shrink-0 text-[#4F46E5]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                            </svg>
                                            <span class="text-xs font-semibold text-[#0F172A]">Documents &amp; Info</span>
                                        </div>
                                        <div class="mt-2.5 h-2.5 w-4/5 rounded bg-[#64748B]/15"></div>
                                        <div class="mt-1.5 h-2.5 w-2/3 rounded bg-[#64748B]/15"></div>
                                    </div>

                                    <div class="rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] p-3.5">
                                        <div class="flex items-center gap-2">
                                            <svg class="h-4 w-4 shrink-0 text-[#4F46E5]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                            </svg>
                                            <span class="text-xs font-semibold text-[#0F172A]">Editable Sections</span>
                                        </div>
                                        <div class="mt-2.5 h-2.5 w-4/5 rounded bg-[#64748B]/15"></div>
                                        <div class="mt-1.5 h-2.5 w-3/5 rounded bg-[#64748B]/15"></div>
                                    </div>
                                </div>

                                <div class="flex items-center justify-between rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-4 py-2.5 text-xs text-[#64748B]">
                                    <span>Ready for review &amp; publishing</span>
                                    <span class="rounded bg-[#4F46E5] px-2.5 py-1 text-[11px] font-semibold text-white">Publish</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- How It Works Section --}}
    <section id="how-it-works" aria-labelledby="how-it-works-heading" class="py-16 sm:py-20">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="max-w-2xl">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#4F46E5]">How It Works</p>
                <h2 id="how-it-works-heading" class="mt-2 text-2xl font-bold tracking-tight text-[#0F172A] sm:text-3xl">
                    Four straightforward steps from business info to a published site
                </h2>
                <p class="mt-3 text-base text-[#64748B]">
                    You stay in control at every stage—from uploading your files to reviewing facts and publishing.
                </p>
            </div>

            <ol class="mt-10 grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-4">
                <li class="rounded-xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-sm">
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-[#EEF2FF] text-sm font-bold text-[#4F46E5]">1</span>
                    <h3 class="mt-4 text-lg font-semibold text-[#0F172A]">Share Your Business</h3>
                    <p class="mt-2 text-sm leading-relaxed text-[#64748B]">
                        Provide business details, links, documents and photos.
                    </p>
                </li>

                <li class="rounded-xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-sm">
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-[#EEF2FF] text-sm font-bold text-[#4F46E5]">2</span>
                    <h3 class="mt-4 text-lg font-semibold text-[#0F172A]">Review Your Information</h3>
                    <p class="mt-2 text-sm leading-relaxed text-[#64748B]">
                        Confirm collected facts and resolve conflicting information.
                    </p>
                </li>

                <li class="rounded-xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-sm">
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-[#EEF2FF] text-sm font-bold text-[#4F46E5]">3</span>
                    <h3 class="mt-4 text-lg font-semibold text-[#0F172A]">Customize Your Website</h3>
                    <p class="mt-2 text-sm leading-relaxed text-[#64748B]">
                        Generate and edit website sections.
                    </p>
                </li>

                <li class="rounded-xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-sm">
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-[#EEF2FF] text-sm font-bold text-[#4F46E5]">4</span>
                    <h3 class="mt-4 text-lg font-semibold text-[#0F172A]">Publish Online</h3>
                    <p class="mt-2 text-sm leading-relaxed text-[#64748B]">
                        Make the completed website available through a public URL.
                    </p>
                </li>
            </ol>
        </div>
    </section>

    {{-- Features (Planned Product Workflow) Section --}}
    <section id="features" aria-labelledby="features-heading" class="border-y border-[#E2E8F0] bg-[#FFFFFF] py-16 sm:py-20">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="max-w-2xl">
                <p class="text-xs font-semibold uppercase tracking-wider text-[#4F46E5]">Planned Workflow</p>
                <h2 id="features-heading" class="mt-2 text-2xl font-bold tracking-tight text-[#0F172A] sm:text-3xl">
                    Capabilities designed for small businesses
                </h2>
                <p class="mt-3 text-base text-[#64748B]">
                    Each stage of the planned AI SiteBuilder workflow focuses on accuracy, clarity, and easy editing.
                </p>
            </div>

            <div class="mt-10 grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
                <article class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-6">
                    <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-[#EEF2FF] text-[#4F46E5]">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                        </svg>
                    </div>
                    <h3 class="mt-4 text-lg font-semibold text-[#0F172A]">Smart Information Collection</h3>
                    <p class="mt-2 text-sm leading-relaxed text-[#64748B]">
                        Gather business details, social links, Google Business information, PDFs, price lists, and photos in one guided flow.
                    </p>
                </article>

                <article class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-6">
                    <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-[#EEF2FF] text-[#4F46E5]">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
                        </svg>
                    </div>
                    <h3 class="mt-4 text-lg font-semibold text-[#0F172A]">AI Website Generation</h3>
                    <p class="mt-2 text-sm leading-relaxed text-[#64748B]">
                        Transform verified business materials into structured page copy and organized website sections.
                    </p>
                </article>

                <article class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-6">
                    <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-[#EEF2FF] text-[#4F46E5]">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                        </svg>
                    </div>
                    <h3 class="mt-4 text-lg font-semibold text-[#0F172A]">Fact Verification</h3>
                    <p class="mt-2 text-sm leading-relaxed text-[#64748B]">
                        Cross-check extracted details and surface conflicts for you to confirm before anything goes onto your site.
                    </p>
                </article>

                <article class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-6">
                    <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-[#EEF2FF] text-[#4F46E5]">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                        </svg>
                    </div>
                    <h3 class="mt-4 text-lg font-semibold text-[#0F172A]">Section Editing and Regeneration</h3>
                    <p class="mt-2 text-sm leading-relaxed text-[#64748B]">
                        Update individual headlines, descriptions, or blocks manually, or regenerate a specific section without starting over.
                    </p>
                </article>

                <article class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-6">
                    <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-[#EEF2FF] text-[#4F46E5]">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                        </svg>
                    </div>
                    <h3 class="mt-4 text-lg font-semibold text-[#0F172A]">Responsive Website Design</h3>
                    <p class="mt-2 text-sm leading-relaxed text-[#64748B]">
                        Built to display cleanly across desktop monitors, laptops, tablets, and mobile phones.
                    </p>
                </article>

                <article class="rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-6">
                    <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-[#EEF2FF] text-[#4F46E5]">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9" />
                        </svg>
                    </div>
                    <h3 class="mt-4 text-lg font-semibold text-[#0F172A]">One-click Publishing</h3>
                    <p class="mt-2 text-sm leading-relaxed text-[#64748B]">
                        Publish your approved website to a shareable public URL once you are satisfied with every section.
                    </p>
                </article>
            </div>
        </div>
    </section>

    {{-- Trust Section --}}
    <section id="trust" aria-labelledby="trust-heading" class="py-16 sm:py-20">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-sm sm:p-10">
                <div class="max-w-2xl">
                    <p class="text-xs font-semibold uppercase tracking-wider text-[#4F46E5]">Fact Verification Approach</p>
                    <h2 id="trust-heading" class="mt-2 text-2xl font-bold tracking-tight text-[#0F172A] sm:text-3xl">
                        Real information. Not invented facts.
                    </h2>
                    <p class="mt-3 text-base text-[#64748B]">
                        AI SiteBuilder is designed around transparent verification so your published website reflects accurate details from your own sources.
                    </p>
                </div>

                <ul class="mt-8 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <li class="flex items-start gap-3 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-4">
                        <svg class="mt-0.5 h-5 w-5 shrink-0 text-[#4F46E5]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                        </svg>
                        <div>
                            <h3 class="text-sm font-semibold text-[#0F172A]">Source-backed business information</h3>
                            <p class="mt-1 text-sm text-[#64748B]">Content is grounded in the documents, links, and details you provide or verify.</p>
                        </div>
                    </li>

                    <li class="flex items-start gap-3 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-4">
                        <svg class="mt-0.5 h-5 w-5 shrink-0 text-[#4F46E5]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                        </svg>
                        <div>
                            <h3 class="text-sm font-semibold text-[#0F172A]">User confirmation for conflicting details</h3>
                            <p class="mt-1 text-sm text-[#64748B]">When sources disagree on hours, addresses, or services, you choose what is right.</p>
                        </div>
                    </li>

                    <li class="flex items-start gap-3 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-4">
                        <svg class="mt-0.5 h-5 w-5 shrink-0 text-[#4F46E5]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                        </svg>
                        <div>
                            <h3 class="text-sm font-semibold text-[#0F172A]">No invented prices, ratings or contact details</h3>
                            <p class="mt-1 text-sm text-[#64748B]">Missing fields are flagged instead of filled with guessed numbers or fabricated claims.</p>
                        </div>
                    </li>

                    <li class="flex items-start gap-3 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] p-4">
                        <svg class="mt-0.5 h-5 w-5 shrink-0 text-[#4F46E5]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                        </svg>
                        <div>
                            <h3 class="text-sm font-semibold text-[#0F172A]">User control before publishing</h3>
                            <p class="mt-1 text-sm text-[#64748B]">Review and edit every section before your site goes live on a public URL.</p>
                        </div>
                    </li>
                </ul>
            </div>
        </div>
    </section>

    {{-- Final CTA Section --}}
    <section id="get-started" aria-labelledby="cta-heading" class="pb-16 sm:pb-20">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] px-6 py-12 text-center shadow-sm sm:px-10">
                <h2 id="cta-heading" class="text-2xl font-bold tracking-tight text-[#0F172A] sm:text-3xl">
                    Ready to build your business website?
                </h2>
                <p class="mx-auto mt-3 max-w-xl text-base text-[#64748B]">
                    Start organizing your business details, documents, and photos into a clean, verifiable website.
                </p>

                <div class="mt-7 flex flex-col items-center justify-center gap-3 sm:flex-row">
                    @auth
                        <a
                            href="{{ route('dashboard') }}"
                            class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-6 py-3 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                        >
                            Go to Dashboard
                        </a>
                    @else
                        <a
                            href="{{ route('register') }}"
                            class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-6 py-3 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                        >
                            Build My Website
                        </a>
                    @endauth
                    <a
                        href="#how-it-works"
                        class="inline-flex items-center justify-center rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-6 py-3 text-sm font-semibold text-[#0F172A] transition-colors hover:bg-[#F8FAFC] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                    >
                        Review Workflow Steps
                    </a>
                </div>
            </div>
        </div>
    </section>
@endsection
