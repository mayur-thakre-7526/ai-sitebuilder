@php
    $layout = $content['layout'] ?? 'simple';
    $paragraphs = $content['paragraphs'] ?? [];
@endphp

@if (count($paragraphs) > 0 || ! empty($content['category']))
    <section id="section-about" class="py-12 sm:py-16">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="{{ $layout === 'centered' ? 'mx-auto max-w-3xl text-center' : 'max-w-3xl' }}">
                <h2 class="text-2xl font-bold tracking-tight sm:text-3xl {{ $themeConfig['heading_class'] }}">
                    {{ $content['heading'] ?? 'About Us' }}
                </h2>

                @if (! empty($content['category']))
                    <p class="mt-2 text-sm font-semibold {{ $themeConfig['accent_text_class'] }}">{{ $content['category'] }}</p>
                @endif

                @foreach ($paragraphs as $paragraph)
                    <p class="mt-4 whitespace-pre-line text-base leading-relaxed {{ $themeConfig['muted_class'] }}">
                        {{ $paragraph }}
                    </p>
                @endforeach
            </div>
        </div>
    </section>
@endif
