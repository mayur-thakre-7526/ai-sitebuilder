@php
    $heroSection = $sections->firstWhere('type', \App\Models\WebsiteSection::TYPE_HERO);
    $siteName = $heroSection?->content['heading'] ?? ($businessName ?? ($business->name ?? 'Business Website'));

    $navLabels = [
        'about' => 'About',
        'services' => 'Services',
        'products' => 'Products',
        'pricing' => 'Pricing',
        'gallery' => 'Gallery',
        'business_hours' => 'Hours',
        'location' => 'Location',
        'contact' => 'Contact',
        'social_links' => 'Social',
    ];
@endphp

<div class="flex min-h-[calc(100vh-44px)] flex-col">
    {{-- Generated Site Navbar --}}
    <header class="{{ $themeConfig['nav_class'] }}">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:px-8">
            <a href="#section-hero" class="text-lg font-bold tracking-tight {{ $themeConfig['heading_class'] }}">
                {{ $siteName }}
            </a>

            <nav aria-label="Website sections" class="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm font-medium">
                @foreach ($sections as $section)
                    @if ($section->type !== \App\Models\WebsiteSection::TYPE_HERO && isset($navLabels[$section->type]))
                        <a href="#section-{{ $section->type }}" class="{{ $themeConfig['muted_class'] }} hover:underline underline-offset-4">
                            {{ $navLabels[$section->type] }}
                        </a>
                    @endif
                @endforeach
            </nav>
        </div>
    </header>

    {{-- Generated Site Sections --}}
    <main class="flex-1">
        @foreach ($sections as $section)
            @php
                $partialName = 'websites.sections.'.str_replace('_', '-', $section->type);
            @endphp
            @if (view()->exists($partialName))
                @include($partialName, [
                    'section' => $section,
                    'content' => $section->content ?? [],
                    'themeConfig' => $themeConfig,
                    'website' => $website,
                    'sections' => $sections,
                    'isPublic' => $isPublic ?? false,
                ])
            @endif
        @endforeach
    </main>

    {{-- Generated Site Footer --}}
    <footer class="{{ $themeConfig['footer_class'] }}">
        <div class="mx-auto flex max-w-6xl flex-col gap-4 px-4 py-8 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
            <p class="text-sm font-semibold {{ $themeConfig['heading_class'] }}">{{ $siteName }}</p>

            <nav aria-label="Footer sections" class="flex flex-wrap gap-x-5 gap-y-2 text-xs font-medium">
                @foreach ($sections as $section)
                    @if ($section->type !== \App\Models\WebsiteSection::TYPE_HERO && isset($navLabels[$section->type]))
                        <a href="#section-{{ $section->type }}" class="hover:underline underline-offset-4">
                            {{ $navLabels[$section->type] }}
                        </a>
                    @endif
                @endforeach
            </nav>

            <p class="text-xs">&copy; {{ date('Y') }} {{ $siteName }}</p>
        </div>
    </footer>
</div>
