@extends('layouts.app')

@section('title', 'Tell Us About Your Business — AI SiteBuilder')

@section('content')
    <section aria-labelledby="onboarding-heading" class="py-10 sm:py-14">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <div class="mb-6">
                <a
                    href="{{ route('dashboard') }}"
                    class="inline-flex items-center gap-1.5 rounded-md text-sm font-medium text-[#64748B] hover:text-[#0F172A] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                    </svg>
                    Back to Dashboard
                </a>

                <h1 id="onboarding-heading" class="mt-3 text-2xl font-bold tracking-tight text-[#0F172A] sm:text-3xl">
                    Tell us about your business
                </h1>
                <p class="mt-2 text-base text-[#64748B]">
                    Share whatever you have. We'll use your information to help build your website.
                </p>
            </div>

            @if ($errors->any())
                <div role="alert" class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    <p class="font-semibold">Please fix the following before continuing:</p>
                    <ul class="mt-1.5 list-disc space-y-1 pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form
                method="POST"
                action="{{ route('businesses.store') }}"
                enctype="multipart/form-data"
                class="space-y-6"
                novalidate
            >
                @csrf

                {{-- A. Basic Information --}}
                <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                    <h2 class="text-lg font-semibold text-[#0F172A]">A. Basic Information</h2>
                    <p class="mt-1 text-sm text-[#64748B]">Optional if you prefer to share links or documents below.</p>

                    <div class="mt-5 space-y-5">
                        <div>
                            <label for="name" class="block text-sm font-medium text-[#0F172A]">Business name</label>
                            <input
                                id="name"
                                name="name"
                                type="text"
                                value="{{ old('name') }}"
                                placeholder="e.g., Green Valley Dental Clinic"
                                class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#0F172A] shadow-xs placeholder:text-[#64748B] focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                            >
                            @error('name')
                                <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="city" class="block text-sm font-medium text-[#0F172A]">City</label>
                            <input
                                id="city"
                                name="city"
                                type="text"
                                value="{{ old('city') }}"
                                placeholder="e.g., Pune"
                                class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#0F172A] shadow-xs placeholder:text-[#64748B] focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                            >
                            @error('city')
                                <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="description" class="block text-sm font-medium text-[#0F172A]">Additional business information</label>
                            <textarea
                                id="description"
                                name="description"
                                rows="4"
                                placeholder="Services offered, opening hours, contact notes, or anything else helpful..."
                                class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#0F172A] shadow-xs placeholder:text-[#64748B] focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                            >{{ old('description') }}</textarea>
                            @error('description')
                                <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>

                {{-- B. Online Presence --}}
                <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                    <h2 class="text-lg font-semibold text-[#0F172A]">B. Online Presence</h2>
                    <p class="mt-1 text-sm text-[#64748B]">Add valid http:// or https:// links.</p>

                    <div class="mt-5 space-y-5">
                        <div>
                            <label for="website_url" class="block text-sm font-medium text-[#0F172A]">Existing website URL</label>
                            <input
                                id="website_url"
                                name="website_url"
                                type="url"
                                value="{{ old('website_url') }}"
                                placeholder="https://yourbusiness.com"
                                class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#0F172A] shadow-xs placeholder:text-[#64748B] focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                            >
                            @error('website_url')
                                <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="google_business_url" class="block text-sm font-medium text-[#0F172A]">Google Business listing URL</label>
                            <input
                                id="google_business_url"
                                name="google_business_url"
                                type="url"
                                value="{{ old('google_business_url') }}"
                                placeholder="https://maps.google.com/..."
                                class="mt-1.5 block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#0F172A] shadow-xs placeholder:text-[#64748B] focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                            >
                            @error('google_business_url')
                                <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="block text-sm font-medium text-[#0F172A]">Social media links (up to 5)</span>
                                <button
                                    id="add-social-link"
                                    type="button"
                                    class="rounded-md text-xs font-semibold text-[#4F46E5] hover:text-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                                >
                                    + Add another link
                                </button>
                            </div>

                            @php
                                $oldSocialLinks = old('social_links', ['']);
                                if (! is_array($oldSocialLinks) || count($oldSocialLinks) === 0) {
                                    $oldSocialLinks = [''];
                                }
                            @endphp

                            <div id="social-links-container" class="mt-2 space-y-2.5">
                                @foreach ($oldSocialLinks as $index => $socialLink)
                                    <div data-social-row class="flex items-center gap-2">
                                        <input
                                            type="url"
                                            name="social_links[]"
                                            value="{{ is_string($socialLink) ? $socialLink : '' }}"
                                            placeholder="https://instagram.com/yourbusiness"
                                            class="block w-full rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3.5 py-2.5 text-sm text-[#0F172A] shadow-xs placeholder:text-[#64748B] focus:border-[#4F46E5] focus:outline-2 focus:outline-offset-0 focus:outline-[#4F46E5]"
                                        >
                                        <button
                                            type="button"
                                            data-remove-social
                                            class="{{ count($oldSocialLinks) <= 1 ? 'hidden' : '' }} shrink-0 rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-3 py-2.5 text-xs font-semibold text-[#64748B] transition-colors hover:bg-[#F8FAFC] hover:text-[#0F172A] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                                        >
                                            Remove
                                        </button>
                                    </div>
                                    @error("social_links.{$index}")
                                        <p class="text-xs font-medium text-red-600">{{ $message }}</p>
                                    @enderror
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

                {{-- C. Business Documents --}}
                <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                    <h2 class="text-lg font-semibold text-[#0F172A]">C. Business Documents</h2>
                    <p class="mt-1 text-sm text-[#64748B]">
                        Supported formats: PDF, TXT, CSV. Maximum 5 files, 10 MB per file (25 MB combined upload limit).
                    </p>

                    <div class="mt-4">
                        <label for="documents" class="block text-sm font-medium text-[#0F172A]">Upload brochures, menus, or price lists</label>
                        <input
                            id="documents"
                            name="documents[]"
                            type="file"
                            multiple
                            accept=".pdf,.txt,.csv,application/pdf,text/plain,text/csv"
                            class="mt-2 block w-full rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] p-2 text-sm text-[#0F172A] file:mr-4 file:rounded-md file:border-0 file:bg-[#4F46E5] file:px-3.5 file:py-2 file:text-xs file:font-semibold file:text-white hover:file:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                        >
                        @error('documents')
                            <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                        @error('documents.*')
                            <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror

                        <ul id="documents-preview" class="hidden mt-3 space-y-2"></ul>
                    </div>
                </div>

                {{-- D. Business Photos --}}
                <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                    <h2 class="text-lg font-semibold text-[#0F172A]">D. Business Photos</h2>
                    <p class="mt-1 text-sm text-[#64748B]">
                        Supported formats: JPG, JPEG, PNG, WebP. Maximum 5 photos, 5 MB per photo (25 MB combined upload limit).
                    </p>

                    <div class="mt-4">
                        <label for="photos" class="block text-sm font-medium text-[#0F172A]">Upload storefront, team, or product photos</label>
                        <input
                            id="photos"
                            name="photos[]"
                            type="file"
                            multiple
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                            class="mt-2 block w-full rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] p-2 text-sm text-[#0F172A] file:mr-4 file:rounded-md file:border-0 file:bg-[#4F46E5] file:px-3.5 file:py-2 file:text-xs file:font-semibold file:text-white hover:file:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                        >
                        @error('photos')
                            <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror
                        @error('photos.*')
                            <p class="mt-1.5 text-xs font-medium text-red-600">{{ $message }}</p>
                        @enderror

                        <div id="photos-preview" class="hidden mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3"></div>
                    </div>
                </div>

                {{-- E. Information Accuracy --}}
                <div class="rounded-2xl border border-[#E2E8F0] bg-[#FFFFFF] p-6 shadow-xs sm:p-8">
                    <h2 class="text-lg font-semibold text-[#0F172A]">E. Information Accuracy</h2>
                    <ul class="mt-3 list-disc space-y-2 pl-5 text-sm text-[#64748B]">
                        <li>Missing business details will remain unknown and will not be invented.</li>
                        <li>Any conflicting facts found across your sources will require your confirmation.</li>
                        <li>Please upload only documents and photos that you have permission to use.</li>
                    </ul>
                </div>

                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <a
                        href="{{ route('dashboard') }}"
                        class="inline-flex items-center justify-center rounded-lg border border-[#E2E8F0] bg-[#FFFFFF] px-5 py-2.5 text-sm font-semibold text-[#0F172A] shadow-xs transition-colors hover:bg-[#F8FAFC] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                    >
                        Back to Dashboard
                    </a>

                    <button
                        type="submit"
                        class="inline-flex items-center justify-center rounded-lg bg-[#4F46E5] px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#4338CA] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4F46E5]"
                    >
                        Save Business &amp; Continue
                    </button>
                </div>
            </form>
        </div>
    </section>
@endsection
