@props([
    'title' => 'Laverie Nails',
    'overlayNavigation' => false,
    'description' => __('ui.meta.description'),
    'ogImage' => null,
    'jsonLd' => null,
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="description" content="{{ $description }}">
        <link rel="canonical" href="{{ url()->current() }}">
        <meta property="og:title" content="{{ $title }} | {{ config('app.name') }}">
        <meta property="og:description" content="{{ $description }}">
        <meta property="og:image" content="{{ $ogImage ?: asset('images/hero-banner.png') }}">
        <meta property="og:url" content="{{ url()->current() }}">
        <meta property="og:type" content="{{ $ogImage ? 'product' : 'website' }}">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $title }} | {{ config('app.name') }}">
        <meta name="twitter:description" content="{{ $description }}">
        <meta name="twitter:image" content="{{ $ogImage ?: asset('images/hero-banner.png') }}">

        <title>{{ $title }} | {{ config('app.name') }}</title>

        @if ($jsonLd)
            <script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
        @endif

        <meta name="laverie-i18n" content="{{ json_encode(__('ui.js'), JSON_UNESCAPED_UNICODE | JSON_HEX_QUOT | JSON_HEX_APOS) }}">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-[#F8FAFC] font-sans text-[#0C1C39] antialiased">
        <x-storefront.announcement />

        @if ($overlayNavigation)
            <div class="relative">
                <x-navbar overlay />
                <main>
                    {{ $slot }}
                </main>
            </div>
        @else
            <x-navbar />
            <main>
                {{ $slot }}
            </main>
        @endif

        <x-storefront.cart-drawer />
        <x-storefront.footer />
    </body>
</html>