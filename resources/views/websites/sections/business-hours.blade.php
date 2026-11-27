@if (! empty($content['hours']))
    <section id="section-business_hours" class="py-12 sm:py-16">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="rounded-2xl p-6 shadow-2xs sm:p-8 {{ $themeConfig['surface_class'] }}">
                <h2 class="text-2xl font-bold tracking-tight {{ $themeConfig['heading_class'] }}">
                    {{ $content['heading'] ?? 'Opening Hours' }}
                </h2>
                <p class="mt-3 whitespace-pre-line text-base {{ $themeConfig['muted_class'] }}">
                    {{ $content['hours'] }}
                </p>
            </div>
        </div>
    </section>
@endif
