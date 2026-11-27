<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title>{{ ($business->name ?: 'Website Preview').' — Preview' }}</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen {{ $themeConfig['body_class'] }} overflow-x-hidden">
        {{-- Owner-only Preview Toolbar --}}
        <aside aria-label="Website preview toolbar" class="sticky top-0 z-50 border-b border-slate-700 bg-slate-900 text-white shadow-sm font-sans">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-2.5 sm:px-6 lg:px-8">
                <div class="flex flex-wrap items-center gap-2.5 text-xs">
                    <span class="font-semibold uppercase tracking-wider text-indigo-300">Website Preview</span>
                    <span class="rounded-full px-2.5 py-0.5 font-semibold {{ $publishingStatus['badge_class'] }}">
                        {{ $publishingStatus['label'] }}
                    </span>
                    <span class="rounded-full bg-slate-800 px-2.5 py-0.5 font-medium text-slate-200">
                        Theme: {{ $themeConfig['label'] ?? ucfirst($website->theme) }}
                    </span>
                </div>

                <div class="flex flex-wrap items-center gap-3 text-xs font-medium">
                    @if ($website->isPublished())
                        <a
                            href="{{ route('sites.show', $website->slug) }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="rounded-md bg-emerald-600 px-3 py-1.5 font-semibold text-white hover:bg-emerald-700"
                        >
                            Open Live Website
                        </a>
                        <button
                            type="button"
                            data-copy-url="{{ route('sites.show', $website->slug) }}"
                            data-copy-status-id="preview-copy-status"
                            class="rounded-md border border-slate-600 bg-slate-800 px-3 py-1.5 font-semibold text-slate-100 hover:bg-slate-700"
                        >
                            Copy Public URL
                        </button>
                    @endif
                    <a
                        href="{{ route('websites.edit', $website) }}"
                        class="rounded-md bg-[#4F46E5] px-3 py-1.5 font-semibold text-white hover:bg-[#4338CA]"
                    >
                        Edit Website
                    </a>
                    <a href="{{ route('businesses.facts.show', $business) }}" class="text-slate-200 hover:text-white underline-offset-4 hover:underline">
                        Review Business Facts
                    </a>
                    <a href="{{ route('dashboard') }}" class="text-slate-200 hover:text-white underline-offset-4 hover:underline">
                        Back to Dashboard
                    </a>
                </div>
            </div>
            <p id="preview-copy-status" class="hidden border-t border-slate-800 px-4 py-1.5 text-center text-xs" role="status"></p>
        </aside>

        @if (session('status'))
            <div role="status" class="border-b border-emerald-200 bg-emerald-50 px-4 py-2.5 text-center text-sm font-medium text-emerald-900 font-sans">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div role="alert" class="border-b border-red-200 bg-red-50 px-4 py-2.5 text-center text-sm text-red-700 font-sans">
                {{ $errors->first() }}
            </div>
        @endif

        @if ($isOutdated)
            <div role="alert" class="border-b border-amber-300 bg-amber-50 px-4 py-3 text-center text-sm text-amber-900 font-sans">
                <strong>Draft outdated:</strong> Your confirmed business facts have changed or require re-approval since this draft was generated.
                <a href="{{ route('websites.edit', $website) }}" class="ml-1 font-semibold underline">Update outdated website in Editor</a>
                &middot;
                <a href="{{ route('businesses.facts.show', $business) }}" class="ml-1 font-semibold underline">Review Business Facts</a>
            </div>
        @endif

        @include('websites.layouts.site', [
            'website' => $website,
            'business' => $business,
            'themeConfig' => $themeConfig,
            'sections' => $sections,
            'isPublic' => false,
        ])

        {{-- Quick Publish / Unpublish Action Bar for Owner --}}
        <section aria-label="Publishing actions" class="border-t border-[#E2E8F0] bg-[#FFFFFF] py-6 font-sans text-[#0F172A]">
            <div class="mx-auto flex max-w-6xl flex-col gap-4 px-4 sm:px-6 lg:flex-row lg:items-center lg:justify-between lg:px-8">
                <div class="text-xs text-[#64748B]">
                    <p class="font-semibold text-[#0F172A]">{{ $publishingStatus['label'] }}</p>
                    @if ($website->isPublished())
                        <p class="mt-0.5">
                            Public URL: <a href="{{ route('sites.show', $website->slug) }}" target="_blank" rel="noopener noreferrer" class="font-mono text-[#4F46E5] underline">{{ route('sites.show', $website->slug) }}</a>
                            @if ($website->published_at !== null)
                                &middot; Published {{ $website->published_at->format('M j, Y g:i A') }}
                            @endif
                        </p>
                    @else
                        <p class="mt-0.5">Public URL when published: <span class="font-mono text-[#0F172A]">{{ route('sites.show', $website->slug) }}</span></p>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    @if ($publishEligibility['eligible'])
                        <form method="POST" action="{{ route('websites.publish', $website) }}" data-publish-form class="flex flex-wrap items-center gap-2.5 text-xs">
                            @csrf
                            <input type="hidden" name="redirect_to" value="preview">
                            <label class="inline-flex cursor-pointer items-center gap-1.5 text-[#0F172A]">
                                <input type="checkbox" name="publish_consent" value="1" required class="h-4 w-4 rounded border-[#CBD5E1] text-[#4F46E5]">
                                <span>Your website and selected business details will become publicly accessible. Confirm that you have permission to publish them.</span>
                            </label>
                            <button type="submit" data-publish-submit class="rounded-lg bg-[#4F46E5] px-4 py-2 font-semibold text-white hover:bg-[#4338CA]">
                                {{ $website->isPublished() ? 'Publish Changes' : 'Publish Website' }}
                            </button>
                        </form>
                    @endif

                    @if ($website->isPublished())
                        <form method="POST" action="{{ route('websites.unpublish', $website) }}" data-unpublish-form class="flex flex-wrap items-center gap-2 text-xs">
                            @csrf
                            <input type="hidden" name="redirect_to" value="preview">
                            <label class="inline-flex cursor-pointer items-center gap-1.5 text-red-800">
                                <input type="checkbox" name="unpublish_confirm" value="1" required class="h-4 w-4 rounded border-red-300 text-red-600">
                                <span>Confirm unpublish</span>
                            </label>
                            <button type="submit" data-unpublish-submit class="rounded-lg border border-red-300 bg-white px-3.5 py-2 font-semibold text-red-700 hover:bg-red-50">
                                Unpublish Website
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        </section>
    </body>
</html>
