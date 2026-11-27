<header class="sticky top-0 z-40 border-b border-[#E2E8F0] bg-[#FFFFFF]/95 backdrop-blur-sm">
    <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
        <div class="flex h-16 items-center justify-between gap-4">
            <a
                href="{{ route('home') }}"
                class="inline-flex items-center gap-2.5 rounded-lg text-[#0F172A] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
            >
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#4F46E5] text-white shadow-sm">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <rect x="3" y="4" width="18" height="16" rx="2.5" />
                        <path d="M3 9h18" />
                        <path d="M8 14h4" />
                        <path d="M8 17h7" />
                    </svg>
                </span>
                <span class="text-base sm:text-lg font-semibold tracking-tight">AI SiteBuilder</span>
            </a>

            <nav aria-label="Primary navigation" class="hidden md:flex items-center gap-8">
                <a
                    href="#how-it-works"
                    class="rounded-md px-1 py-1 text-sm font-medium text-[#64748B] transition-colors hover:text-[#0F172A] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                >
                    How It Works
                </a>
                <a
                    href="#features"
                    class="rounded-md px-1 py-1 text-sm font-medium text-[#64748B] transition-colors hover:text-[#0F172A] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                >
                    Features
                </a>
                <a
                    href="#get-started"
                    class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-4 py-2 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                >
                    Get Started
                </a>
            </nav>

            <button
                id="mobile-menu-toggle"
                type="button"
                class="inline-flex md:hidden items-center justify-center rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] p-2 text-[#0F172A] transition-colors hover:bg-[#F8FAFC] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                aria-expanded="false"
                aria-controls="mobile-menu"
                aria-label="Toggle navigation menu"
            >
                <svg id="menu-icon-open" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
                <svg id="menu-icon-close" class="hidden h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <nav id="mobile-menu" aria-label="Mobile navigation" class="hidden md:hidden border-t border-[#E2E8F0] py-4">
            <div class="flex flex-col gap-2">
                <a
                    href="#how-it-works"
                    class="rounded-lg px-3 py-2 text-sm font-medium text-[#0F172A] hover:bg-[#F8FAFC] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                >
                    How It Works
                </a>
                <a
                    href="#features"
                    class="rounded-lg px-3 py-2 text-sm font-medium text-[#0F172A] hover:bg-[#F8FAFC] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                >
                    Features
                </a>
                <a
                    href="#get-started"
                    class="mt-1 inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                >
                    Get Started
                </a>
            </div>
        </nav>
    </div>
</header>
