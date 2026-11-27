@extends('layouts.app')

@section('title', 'Create Account — AI SiteBuilder')

@section('content')
    <section aria-labelledby="register-heading" class="py-12 sm:py-16">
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

                    <h1 id="register-heading" class="mt-5 text-2xl font-bold tracking-tight text-[#0F172A]">
                        Create your account
                    </h1>
                    <p class="mt-2 text-sm text-[#64748B]">
                        Start building a source-verified website for your business.
                    </p>
                </div>

                <form method="POST" action="{{ route('register.store') }}" class="mt-8 space-y-5" novalidate>
                    @csrf

                    <div>
                        <label for="name" class="block text-sm font-medium text-[#0F172A]">
                            Full name
                        </label>
                        <input
                            id="name"
                            name="name"
                            type="text"
                            value="{{ old('name') }}"
                            required
                            autocomplete="name"
                            autofocus
                            aria-describedby="@error('name') name-error @enderror"
                            class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#0F172A] shadow-xs placeholder:text-[#64748B] focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                        >
                        @error('name')
                            <p id="name-error" class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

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
                            aria-describedby="@error('email') email-error @enderror"
                            class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#0F172A] shadow-xs placeholder:text-[#64748B] focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                        >
                        @error('email')
                            <p id="email-error" class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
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
                            autocomplete="new-password"
                            aria-describedby="password-hint @error('password') password-error @enderror"
                            class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#0F172A] shadow-xs placeholder:text-[#64748B] focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                        >
                        <p id="password-hint" class="mt-1 text-xs text-[#64748B]">Must be at least 8 characters.</p>
                        @error('password')
                            <p id="password-error" class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="password_confirmation" class="block text-sm font-medium text-[#0F172A]">
                            Confirm password
                        </label>
                        <input
                            id="password_confirmation"
                            name="password_confirmation"
                            type="password"
                            required
                            autocomplete="new-password"
                            class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#0F172A] shadow-xs placeholder:text-[#64748B] focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                        >
                    </div>

                    <button
                        type="submit"
                        class="inline-flex w-full items-center justify-center rounded-lg bg-[#4F46E5] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                    >
                        Register
                    </button>
                </form>

                <p class="mt-6 text-center text-sm text-[#64748B]">
                    Already have an account?
                    <a
                        href="{{ route('login') }}"
                        class="rounded font-semibold text-[#4F46E5] hover:text-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                    >
                        Log in
                    </a>
                </p>
            </div>
        </div>
    </section>
@endsection
