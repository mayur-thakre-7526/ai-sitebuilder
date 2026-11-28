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
                    <p class="mt-1 text-sm text-[#64748B]">
                        Manage your businesses, verified business facts, website drafts, and published websites.
                    </p>
                </div>

                <div>
                    <a
                        href="{{ route('businesses.create') }}"
                        class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                    >
                        Create Website
                    </a>
                </div>
            </div>

            @if ($businesses->isEmpty())
                <div class="mt-8 rounded-2xl border border-dashed border-[#CBD5E1] bg-[#FFFFFF] p-8 text-center shadow-xs sm:p-12">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-[#EEF2FF] text-[#4F46E5]">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <rect x="3" y="4" width="18" height="16" rx="2.5" />
                            <path d="M3 9h18" />
                            <path d="M12 13v4M10 15h4" />
                        </svg>
                    </div>

                    <h2 class="mt-4 text-lg font-semibold text-[#0F172A]">No businesses added yet</h2>
                    <p class="mx-auto mt-2 max-w-xl text-sm leading-relaxed text-[#64748B]">
                        Share your business details, links, documents, and photos to begin preparing your website.
                    </p>

                    <div class="mt-6">
                        <a
                            href="{{ route('businesses.create') }}"
                            class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                        >
                            Add Business Details
                        </a>
                    </div>
                </div>
            @else
                <div class="mt-8 grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
                    @foreach ($businesses as $business)
                        <article class="flex flex-col justify-between rounded-xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs">
                            <div>
                                <div class="flex items-start justify-between gap-3">
                                    <h2 class="text-lg font-semibold text-[#0F172A]">
                                        {{ $business->name ?: 'Untitled business' }}
                                    </h2>
                                    <span class="shrink-0 rounded-full bg-[#EEF2FF] px-2.5 py-0.5 text-xs font-semibold text-[#4F46E5]">
                                        {{ str_replace('_', ' ', ucfirst($business->status)) }}
                                    </span>
                                </div>

                                @if ($business->city)
                                    <p class="mt-1 text-sm text-[#64748B]">{{ $business->city }}</p>
                                @endif

                                <p class="mt-3 text-xs text-[#64748B]">
                                    Created {{ $business->created_at->format('M j, Y') }}
                                </p>

                                @if ($business->website !== null)
                                    @php
                                        $pubStatus = $publishingStatuses[$business->id] ?? null;
                                    @endphp
                                    <p class="mt-2">
                                        <span class="inline-block rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $pubStatus['badge_class'] ?? 'bg-[#EEF2FF] text-[#4F46E5]' }}">
                                            {{ $pubStatus['label'] ?? ucfirst($business->website->status) }}
                                        </span>
                                    </p>
                                    @if ($business->website->isPublished())
                                        <p class="mt-1 truncate text-xs text-[#64748B]">
                                            Live:
                                            <a href="{{ route('sites.show', $business->website->slug) }}" target="_blank" rel="noopener noreferrer" class="font-mono text-[#4F46E5] hover:underline">
                                                /sites/{{ $business->website->slug }}
                                            </a>
                                        </p>
                                    @endif
                                @endif
                            </div>

                            <div class="mt-6 flex flex-col gap-2 border-t border-[#E2E8F0] pt-4">
                                <a
                                    href="{{ route('businesses.show', $business) }}"
                                    class="inline-flex w-full items-center justify-center rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-4 py-2 text-sm font-semibold text-[#0F172A] transition-colors hover:bg-[#E2E8F0]/60 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                                >
                                    View Business
                                </a>
                                @if ($business->website !== null)
                                    @if ($business->website->isPublished())
                                        <a
                                            href="{{ route('sites.show', $business->website->slug) }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="inline-flex w-full items-center justify-center rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white transition-colors hover:bg-emerald-700"
                                        >
                                            Open Live Website
                                        </a>
                                    @endif
                                    <div class="grid grid-cols-2 gap-2">
                                        <a
                                            href="{{ route('websites.preview', $business->website) }}"
                                            class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-3 py-2 text-xs font-semibold text-white transition-colors hover:bg-[#4338CA]"
                                        >
                                            Preview Website
                                        </a>
                                        <a
                                            href="{{ route('websites.edit', $business->website) }}"
                                            class="inline-flex items-center justify-center rounded-lg border border-[#4F46E5] bg-[#EEF2FF] px-3 py-2 text-xs font-semibold text-[#4F46E5] transition-colors hover:bg-[#E0E7FF]"
                                        >
                                            Edit Website
                                        </a>
                                    </div>
                                @elseif ($business->hasConfirmedFacts())
                                    <a
                                        href="{{ route('businesses.website.create', $business) }}"
                                        class="inline-flex w-full items-center justify-center rounded-lg bg-[#4F46E5] px-4 py-2 text-xs font-semibold text-white transition-colors hover:bg-[#4338CA]"
                                    >
                                        Generate Website
                                    </a>
                                @else
                                    <a
                                        href="{{ $business->hasConfirmedIdentity() ? route('businesses.facts.show', $business) : route('businesses.identity.show', $business) }}"
                                        class="inline-flex w-full items-center justify-center rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-4 py-2 text-xs font-semibold text-[#4F46E5] transition-colors hover:bg-[#EEF2FF]"
                                    >
                                        {{ $business->hasConfirmedIdentity() ? 'Review Facts' : 'Confirm Identity & Facts' }}
                                    </a>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endsection
