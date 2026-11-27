@php
    $phone = $content['phone'] ?? null;
    $email = $content['email'] ?? null;
    $websiteUrl = $content['website'] ?? null;
@endphp

@if ($phone || $email || $websiteUrl)
    <section id="section-contact" class="py-12 sm:py-16">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="rounded-2xl p-6 shadow-2xs sm:p-8 {{ $themeConfig['surface_alt_class'] }}">
                <h2 class="text-2xl font-bold tracking-tight {{ $themeConfig['heading_class'] }}">
                    {{ $content['heading'] ?? 'Contact Us' }}
                </h2>

                <dl class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-3">
                    @if ($phone)
                        @php
                            $telHref = 'tel:'.preg_replace('/[^0-9+]/', '', $phone);
                        @endphp
                        <div class="rounded-xl p-4 {{ $themeConfig['surface_class'] }}">
                            <dt class="text-xs font-semibold uppercase tracking-wide {{ $themeConfig['muted_class'] }}">Phone</dt>
                            <dd class="mt-1 text-sm font-semibold">
                                <a href="{{ $telHref }}" class="{{ $themeConfig['accent_text_class'] }} hover:underline">{{ $phone }}</a>
                            </dd>
                        </div>
                    @endif

                    @if ($email)
                        <div class="rounded-xl p-4 {{ $themeConfig['surface_class'] }}">
                            <dt class="text-xs font-semibold uppercase tracking-wide {{ $themeConfig['muted_class'] }}">Email</dt>
                            <dd class="mt-1 break-all text-sm font-semibold">
                                <a href="mailto:{{ $email }}" class="{{ $themeConfig['accent_text_class'] }} hover:underline">{{ $email }}</a>
                            </dd>
                        </div>
                    @endif

                    @if ($websiteUrl)
                        <div class="rounded-xl p-4 {{ $themeConfig['surface_class'] }}">
                            <dt class="text-xs font-semibold uppercase tracking-wide {{ $themeConfig['muted_class'] }}">Website</dt>
                            <dd class="mt-1 break-all text-sm font-semibold">
                                <a href="{{ $websiteUrl }}" target="_blank" rel="noopener noreferrer" class="{{ $themeConfig['accent_text_class'] }} hover:underline">
                                    {{ $websiteUrl }}
                                </a>
                            </dd>
                        </div>
                    @endif
                </dl>
            </div>
        </div>
    </section>
@endif
