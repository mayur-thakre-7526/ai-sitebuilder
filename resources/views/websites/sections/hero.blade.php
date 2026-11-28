@php
    $layout = $content['layout'] ?? 'centered';
    $ctaSection = $sections->firstWhere('type', \App\Models\WebsiteSection::TYPE_CONTACT)
        ?? $sections->firstWhere('type', \App\Models\WebsiteSection::TYPE_SERVICES)
        ?? $sections->firstWhere('type', \App\Models\WebsiteSection::TYPE_PRODUCTS)
        ?? $sections->firstWhere('type', \App\Models\WebsiteSection::TYPE_LOCATION);
@endphp

<section id="section-hero" class="{{ $themeConfig['hero_class'] }} py-14 sm:py-20">
    <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
        <div class="{{ $layout === 'split' ? 'grid grid-cols-1 items-center gap-8 lg:grid-cols-12' : 'mx-auto max-w-3xl text-center' }}">
            <div class="{{ $layout === 'split' ? 'lg:col-span-8' : '' }}">
                @if (! empty($content['category']))
                    <span class="inline-block rounded-full px-3 py-1 text-xs font-semibold uppercase tracking-wide {{ $themeConfig['badge_class'] }}">
                        {{ $content['category'] }}
                    </span>
                @endif

                <h1 class="mt-3 break-words text-3xl font-bold tracking-tight sm:text-5xl {{ $themeConfig['heading_class'] }}">
                    {{ $content['heading'] ?? 'Business Website' }}
                </h1>

                @if (! empty($content['location']))
                    <p class="mt-3 text-base font-medium {{ $themeConfig['accent_text_class'] }}">
                        {{ $content['location'] }}
                    </p>
                @endif

                @if (! empty($content['subtitle']))
                    <p class="mt-4 text-base leading-relaxed sm:text-lg {{ $themeConfig['muted_class'] }}">
                        {{ $content['subtitle'] }}
                    </p>
                @endif

                @if ($ctaSection !== null)
                    <div class="mt-7 {{ $layout === 'split' ? '' : 'flex justify-center' }}">
                        <a
                            href="#section-{{ $ctaSection->type }}"
                            class="inline-flex items-center justify-center rounded-lg px-6 py-3 text-sm font-semibold shadow-sm transition-colors {{ $themeConfig['button_class'] }}"
                        >
                            {{ $ctaSection->type === \App\Models\WebsiteSection::TYPE_CONTACT ? 'Contact Us' : 'Explore More' }}
                        </a>
                    </div>
                @endif
            </div>

            @if ($layout === 'split')
                <div class="rounded-2xl p-6 {{ $themeConfig['surface_class'] }} lg:col-span-4">
                    <p class="text-xs font-semibold uppercase tracking-wider {{ $themeConfig['accent_text_class'] }}">Overview</p>
                    <p class="mt-2 text-lg font-semibold {{ $themeConfig['heading_class'] }}">{{ $content['heading'] ?? '' }}</p>
                    @if (! empty($content['location']))
                        <p class="mt-1 text-sm {{ $themeConfig['muted_class'] }}">{{ $content['location'] }}</p>
                    @endif
                    @if (! empty($content['category']))
                        <p class="mt-2 text-xs {{ $themeConfig['muted_class'] }}">{{ $content['category'] }}</p>
                    @endif
                </div>
            @endif
        </div>
    </div>
</section>
