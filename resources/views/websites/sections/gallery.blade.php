@php
    $layout = $content['layout'] ?? 'cards';
    $items = $content['items'] ?? [];
@endphp

@if (count($items) > 0)
    <section id="section-gallery" class="py-12 sm:py-16">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <h2 class="text-2xl font-bold tracking-tight sm:text-3xl {{ $themeConfig['heading_class'] }} {{ $layout === 'centered' ? 'text-center' : '' }}">
                {{ $content['heading'] ?? 'Gallery' }}
            </h2>

            <div class="mt-6 {{ $layout === 'centered' ? 'mx-auto grid max-w-4xl grid-cols-1 gap-6 sm:grid-cols-2' : 'grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3' }}">
                @foreach ($items as $item)
                    @if (! empty($item['source_id']))
                        <figure class="overflow-hidden rounded-xl shadow-2xs {{ $themeConfig['surface_class'] }}">
                            <img
                                src="{{ route('websites.images.show', [$website, $item['source_id']]) }}"
                                alt="{{ $item['alt'] ?? 'Business photo' }}"
                                class="h-56 w-full object-cover"
                            >
                        </figure>
                    @endif
                @endforeach
            </div>
        </div>
    </section>
@endif
