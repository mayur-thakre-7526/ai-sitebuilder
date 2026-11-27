@extends('layouts.app')

@section('title', 'Log In — AI SiteBuilder')

@section('content')
    <section aria-labelledby="login-heading" class="py-12 sm:py-16">
        <div class="mx-auto max-w-md px-4 sm:px-6">
            <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-sm sm:p-8">
                <div class="text-center">
                    <a
                        href="{{ route('home') }}"
                        class="inline-flex items-center gap-2 rounded-lg text-[#0F172A] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                    >
                        <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-[#4F46E5] text-white shadow-sm">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <rect x="3" y="4" width="18" height="16" rx="2.5" />
                                <path d="M3 9h18" />
                                <path d="M8 14h4" />
                                <path d="M8 17h7" />
                            </svg>
                        </span>
                        <span class="text-base font-semibold tracking-tight">AI SiteBuilder</span>
                    </a>

                    <h1 id="login-heading" class="mt-5 text-2xl font-bold tracking-tight text-[#0F172A]">
                        Welcome back
                    </h1>
                    <p class="mt-2 text-sm text-[#64748B]">
                        Sign in to access your AI SiteBuilder dashboard.
                    </p>
                </div>

                @if ($errors->any())
                    <div role="alert" class="mt-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                        <ul class="space-y-1">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-5" novalidate>
                    @csrf

                    <div>
                        <label for="email" class="block text-sm font-medium text-[#0F172A]">
                            Email address
                        </label>
                        <input
                            id="email"
                            name="email"
                            type="email"
                            value="{{ old('email') }}"
                            required
                            autocomplete="email"
                            autofocus
                            class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#0F172A] shadow-xs placeholder:text-[#64748B] focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                        >
                    </div>

                    <div>
                        <label for="password" class="block text-sm font-medium text-[#0F172A]">
                            Password
                        </label>
                        <input
                            id="password"
                            name="password"
                            type="password"
                            required
                            autocomplete="current-password"
                            class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#0F172A] shadow-xs placeholder:text-[#64748B] focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                        >
                    </div>

                    <button
                        type="submit"
                        class="inline-flex w-full items-center justify-center rounded-lg bg-[#4F46E5] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                    >
                        Log in
                    </button>
                </form>

                <p class="mt-6 text-center text-sm text-[#64748B]">
                    Don&rsquo;t have an account?
                    <a
                        href="{{ route('register') }}"
                        class="rounded font-semibold text-[#4F46E5] hover:text-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                    >
                        Create one
                    </a>
                </p>
            </div>
        </div>
    </section>
@endsection
