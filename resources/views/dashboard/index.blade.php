@extends('layouts.app')

@section('title', 'Dashboard — AI SiteBuilder')

@section('content')
    <section aria-labelledby="dashboard-heading" class="py-10 sm:py-14">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div
                    role="status"
                    class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800"
                >
                    {{ session('status') }}
                </div>
            @endif

            <div class="flex flex-col gap-4 border-b border-[#E2E8F0] pb-6 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-sm font-medium text-[#64748B]">
                        Welcome, <span class="font-semibold text-[#0F172A]">{{ auth()->user()->name }}</span>
                    </p>
                    <h1 id="dashboard-heading" class="mt-1 text-2xl font-bold tracking-tight text-[#0F172A] sm:text-3xl">
                        My Websites
                    </h1>
                </div>

                <div>
                    <button
                        type="button"
                        data-setup-cta
                        aria-controls="setup-notice"
                        aria-expanded="false"
                        class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                    >
                        Create Website
                    </button>
                </div>
            </div>

            <div
                id="setup-notice"
                role="status"
                aria-live="polite"
                class="hidden mt-6 rounded-xl border border-[#E2E8F0] bg-[#FFFFFF] px-5 py-4 text-sm text-[#0F172A] shadow-xs"
            >
                <p class="font-semibold text-[#4F46E5]">Business onboarding in progress</p>
                <p class="mt-1 text-[#64748B]">
                    Business intake, document extraction, and website generation are scheduled for the upcoming development phases.
                </p>
            </div>

            <div class="mt-8 rounded-2xl border border-dashed border-[#CBD5E1] bg-[#FFFFFF] p-8 text-center shadow-xs sm:p-12">
                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-[#EEF2FF] text-[#4F46E5]">
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <rect x="3" y="4" width="18" height="16" rx="2.5" />
                        <path d="M3 9h18" />
                        <path d="M12 13v4M10 15h4" />
                    </svg>
                </div>

                <h2 class="mt-4 text-lg font-semibold text-[#0F172A]">No websites created yet</h2>
                <p class="mx-auto mt-2 max-w-xl text-sm leading-relaxed text-[#64748B]">
                    When you create a website, you will share your business details, links, documents, and photos, verify the extracted facts, customize generated sections, and publish to a public URL.
                </p>

                <div class="mt-6">
                    <button
                        type="button"
                        data-setup-cta
                        aria-controls="setup-notice"
                        aria-expanded="false"
                        class="inline-flex items-center justify-center rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-4 py-2 text-sm font-semibold text-[#0F172A] transition-colors hover:bg-[#E2E8F0]/50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                    >
                        Create Website
                    </button>
                </div>
            </div>
        </div>
    </section>
@endsection
