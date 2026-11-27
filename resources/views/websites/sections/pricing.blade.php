@php
    $layout = $content['layout'] ?? 'list';
    $items = $content['items'] ?? [];
@endphp

@if (count($items) > 0)
    <section id="section-pricing" class="py-12 sm:py-16">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <h2 class="text-2xl font-bold tracking-tight sm:text-3xl {{ $themeConfig['heading_class'] }}">
                {{ $content['heading'] ?? 'Pricing' }}
            </h2>

            @if ($layout === 'cards')
                <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($items as $item)
                        <div class="rounded-xl p-5 shadow-2xs {{ $themeConfig['surface_class'] }}">
                            <p class="text-sm font-semibold {{ $themeConfig['heading_class'] }}">{{ $item['label'] ?? '' }}</p>
                        </div>
                    @endforeach
                </div>
            @else
                <ul class="mt-6 divide-y rounded-xl {{ $themeConfig['surface_class'] }}">
                    @foreach ($items as $item)
                        <li class="px-5 py-3.5 text-sm font-medium">{{ $item['label'] ?? '' }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
@endif
