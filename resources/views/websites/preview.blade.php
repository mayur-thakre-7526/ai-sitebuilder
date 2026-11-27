<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ ($business->name ?: 'Website Preview').' — Preview' }}</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen {{ $themeConfig['body_class'] }} overflow-x-hidden">
        {{-- Owner-only Preview Toolbar --}}
        <aside aria-label="Website preview toolbar" class="sticky top-0 z-50 border-b border-slate-700 bg-slate-900 text-white shadow-sm font-sans">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-2.5 sm:px-6 lg:px-8">
                <div class="flex flex-wrap items-center gap-2.5 text-xs">
                    <span class="font-semibold uppercase tracking-wider text-indigo-300">Website Preview</span>
                    <span class="rounded-full bg-amber-500/20 px-2.5 py-0.5 font-semibold text-amber-200">
                        {{ ucfirst($website->status) }}
                    </span>
                    <span class="rounded-full bg-slate-800 px-2.5 py-0.5 font-medium text-slate-200">
                        Theme: {{ $themeConfig['label'] ?? ucfirst($website->theme) }}
                    </span>
                </div>

                <div class="flex flex-wrap items-center gap-3 text-xs font-medium">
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
        </aside>

        @if (session('status'))
            <div role="status" class="border-b border-emerald-200 bg-emerald-50 px-4 py-2.5 text-center text-sm font-medium text-emerald-900 font-sans">
                {{ session('status') }}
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
        ])
    </body>
</html>
