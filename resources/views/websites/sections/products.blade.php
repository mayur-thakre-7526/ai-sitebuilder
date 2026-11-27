@php
    $layout = $content['layout'] ?? 'cards';
    $items = $content['items'] ?? [];
@endphp

@if (count($items) > 0)
    <section id="section-products" class="py-12 sm:py-16">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <h2 class="text-2xl font-bold tracking-tight sm:text-3xl {{ $themeConfig['heading_class'] }}">
                {{ $content['heading'] ?? 'Our Products' }}
            </h2>

            @if ($layout === 'list')
                <ul class="mt-6 divide-y rounded-xl {{ $themeConfig['surface_class'] }}">
                    @foreach ($items as $item)
                        <li class="px-5 py-3.5 text-sm font-medium">{{ $item['name'] ?? '' }}</li>
                    @endforeach
                </ul>
            @else
                <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($items as $item)
                        <article class="rounded-xl p-5 shadow-2xs {{ $themeConfig['surface_class'] }}">
                            <h3 class="text-base font-semibold {{ $themeConfig['heading_class'] }}">{{ $item['name'] ?? '' }}</h3>
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endif
