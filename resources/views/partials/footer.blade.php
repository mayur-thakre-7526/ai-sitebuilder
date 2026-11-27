<footer class="border-t border-[#E2E8F0] bg-[#FFFFFF]">
    <div class="mx-auto max-w-6xl px-4 py-10 sm:px-6 lg:px-8">
        <div class="flex flex-col gap-8 md:flex-row md:items-start md:justify-between">
            <div class="max-w-md">
                <a
                    href="{{ route('home') }}"
                    class="inline-flex items-center gap-2 rounded-md text-[#0F172A] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                >
                    <span class="flex h-7 w-7 items-center justify-center rounded-md bg-[#4F46E5] text-white">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <rect x="3" y="4" width="18" height="16" rx="2.5" />
                            <path d="M3 9h18" />
                        </svg>
                    </span>
                    <span class="text-base font-semibold">AI SiteBuilder</span>
                </a>
                <p class="mt-3 text-sm leading-relaxed text-[#64748B]">
                    Turn your business information, documents and online presence into a professional website with AI.
                </p>
            </div>

            <nav aria-label="Footer navigation" class="flex flex-wrap gap-x-6 gap-y-3 text-sm font-medium text-[#64748B]">
                <a
                    href="#how-it-works"
                    class="rounded-md hover:text-[#0F172A] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                >
                    How It Works
                </a>
                <a
                    href="#features"
                    class="rounded-md hover:text-[#0F172A] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                >
                    Features
                </a>
                <a
                    href="#trust"
                    class="rounded-md hover:text-[#0F172A] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                >
                    Fact Verification
                </a>
                <a
                    href="#get-started"
                    class="rounded-md hover:text-[#0F172A] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                >
                    Get Started
                </a>
            </nav>
        </div>

        <div class="mt-8 border-t border-[#E2E8F0] pt-6 text-xs text-[#64748B]">
            <p>&copy; {{ date('Y') }} AI SiteBuilder. All rights reserved.</p>
        </div>
    </div>
</footer>
