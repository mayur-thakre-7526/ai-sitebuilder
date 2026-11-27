<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $businessName }}</title>
        @if (! empty($metaDescription))
            <meta name="description" content="{{ $metaDescription }}">
        @endif
        <link rel="canonical" href="{{ route('sites.show', $website->slug) }}">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen {{ $themeConfig['body_class'] }} overflow-x-hidden">
        @include('websites.layouts.site', [
            'website' => $website,
            'businessName' => $businessName,
            'themeConfig' => $themeConfig,
            'sections' => $sections,
            'isPublic' => true,
        ])
    </body>
</html>
