@if (! empty($content['address']) || ! empty($content['city']))
    <section id="section-location" class="py-12 sm:py-16">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="rounded-2xl p-6 shadow-2xs sm:p-8 {{ $themeConfig['surface_class'] }}">
                <h2 class="text-2xl font-bold tracking-tight {{ $themeConfig['heading_class'] }}">
                    {{ $content['heading'] ?? 'Visit Us' }}
                </h2>

                @if (! empty($content['address']))
                    <p class="mt-3 whitespace-pre-line text-base">{{ $content['address'] }}</p>
                @endif

                @if (! empty($content['city']))
                    <p class="mt-1 text-sm {{ $themeConfig['muted_class'] }}">{{ $content['city'] }}</p>
                @endif
            </div>
        </div>
    </section>
@endif
