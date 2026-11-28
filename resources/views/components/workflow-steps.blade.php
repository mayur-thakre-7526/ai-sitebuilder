@props([
    'business',
    'current' => 'business',
])

@php
    $website = $business->website;
    $hasProcessedSources = $business->sources->contains(
        fn ($s) => $s->status !== \App\Models\BusinessSource::STATUS_PENDING
    );
    $factsDone = $business->hasConfirmedFacts();
    $websiteGenerated = $website !== null;
    $websitePublished = $website?->isPublished() ?? false;

    $steps = [
        [
            'key' => 'business',
            'number' => 1,
            'label' => 'Business Info',
            'route' => route('businesses.show', $business),
            'done' => true,
            'accessible' => true,
        ],
        [
            'key' => 'research',
            'number' => 2,
            'label' => 'Research',
            'route' => route('businesses.research.show', $business),
            'done' => $hasProcessedSources || $business->hasConfirmedIdentity(),
            'accessible' => true,
        ],
        [
            'key' => 'facts',
            'number' => 3,
            'label' => 'Verify Facts',
            'route' => $business->hasConfirmedIdentity() ? route('businesses.facts.show', $business) : route('businesses.identity.show', $business),
            'done' => $factsDone,
            'accessible' => true,
        ],
        [
            'key' => 'generate',
            'number' => 4,
            'label' => 'Generate Website',
            'route' => $websiteGenerated ? route('websites.preview', $website) : ($factsDone ? route('businesses.website.create', $business) : null),
            'done' => $websiteGenerated,
            'accessible' => $websiteGenerated || $factsDone,
        ],
        [
            'key' => 'edit',
            'number' => 5,
            'label' => 'Edit',
            'route' => $websiteGenerated ? route('websites.edit', $website) : null,
            'done' => $websitePublished,
            'accessible' => $websiteGenerated,
        ],
        [
            'key' => 'publish',
            'number' => 6,
            'label' => 'Publish',
            'route' => $websitePublished ? route('sites.show', $website->slug) : ($websiteGenerated ? route('websites.edit', $website) : null),
            'done' => $websitePublished,
            'accessible' => $websiteGenerated,
            'external' => $websitePublished,
        ],
    ];
@endphp

<nav aria-label="Website creation workflow" class="mb-6 rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-3.5 shadow-xs sm:p-4">
    <ol class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">
        @foreach ($steps as $step)
            @php
                $isCurrent = $current === $step['key'];
                $isDone = $step['done'];
                $cardClass = $isCurrent
                    ? 'border-[#4F46E5] bg-[#EEF2FF]/70 text-[#0F172A]'
                    : ($isDone ? 'border-emerald-200 bg-emerald-50/60 text-[#0F172A]' : 'border-[#E2E8F0] bg-[#F8FAFC] text-[#64748B]');
                $badgeClass = $isCurrent
                    ? 'bg-[#4F46E5] text-white'
                    : ($isDone ? 'bg-emerald-600 text-white' : 'bg-[#E2E8F0] text-[#475569]');
            @endphp
            <li>
                @if ($step['accessible'] && $step['route'] !== null)
                    <a
                        href="{{ $step['route'] }}"
                        @if (! empty($step['external'])) target="_blank" rel="noopener noreferrer" @endif
                        @if ($isCurrent) aria-current="step" @endif
                        class="flex h-full items-center gap-2 rounded-xl border px-3 py-2 text-xs transition-colors hover:border-[#4F46E5] {{ $cardClass }}"
                    >
                        <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold {{ $badgeClass }}">
                            {{ $step['number'] }}
                        </span>
                        <span class="min-w-0 truncate font-semibold">{{ $step['label'] }}</span>
                    </a>
                @else
                    <div class="flex h-full items-center gap-2 rounded-xl border px-3 py-2 text-xs {{ $cardClass }}">
                        <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold {{ $badgeClass }}">
                            {{ $step['number'] }}
                        </span>
                        <span class="min-w-0 truncate font-medium">{{ $step['label'] }}</span>
                    </div>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
