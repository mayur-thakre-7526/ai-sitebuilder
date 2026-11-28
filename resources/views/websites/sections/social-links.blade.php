@php
    $links = $content['links'] ?? [];
@endphp

@if (count($links) > 0)
    <section id="section-social_links" class="py-10 sm:py-12">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <h2 class="text-xl font-bold tracking-tight {{ $themeConfig['heading_class'] }}">
                {{ $content['heading'] ?? 'Connect With Us' }}
            </h2>

            <ul class="mt-4 flex flex-wrap gap-3">
                @foreach ($links as $item)
                    @php
                        $url = $item['url'] ?? '';
                        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
                    @endphp
                    @if ($url !== '' && in_array($scheme, ['http', 'https'], true))
                        <li>
                            <a
                                href="{{ $url }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex max-w-full break-all items-center rounded-lg px-4 py-2 text-xs font-semibold {{ $themeConfig['button_secondary_class'] }}"
                            >
                                {{ parse_url($url, PHP_URL_HOST) ?: $url }}
                            </a>
                        </li>
                    @endif
                @endforeach
            </ul>
        </div>
    </section>
@endif
