@php
    $seo = $page['props']['seo'] ?? app(\App\Services\SeoService::class)->default();
    $og = is_array($seo['og'] ?? null) ? $seo['og'] : [];
    $twitter = is_array($seo['twitter'] ?? null) ? $seo['twitter'] : [];
    $jsonLdList = is_array($seo['json_ld'] ?? null) ? $seo['json_ld'] : [];
    $jsonFlags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
    $googleVerification = config('partnership.seo.google_site_verification');
    $bingVerification = config('partnership.seo.bing_site_verification');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <title data-inertia="">{{ $seo['title'] ?? config('partnership.seo.default_title') }}</title>
        <meta name="theme-color" content="#20534f" />
        @if (filled($googleVerification))
            <meta name="google-site-verification" content="{{ $googleVerification }}" />
        @endif
        @if (filled($bingVerification))
            <meta name="msvalidate.01" content="{{ $bingVerification }}" />
        @endif
        <meta data-inertia="description" name="description" content="{{ $seo['description'] ?? '' }}" />
        <meta data-inertia="robots" name="robots" content="{{ $seo['robots'] ?? 'index, follow' }}" />
        @if (! empty($seo['canonical']))
            <link data-inertia="canonical" rel="canonical" href="{{ $seo['canonical'] }}" />
        @endif
        <meta data-inertia="og:type" property="og:type" content="{{ $og['type'] ?? 'website' }}" />
        <meta data-inertia="og:site_name" property="og:site_name" content="{{ $og['site_name'] ?? '' }}" />
        <meta data-inertia="og:locale" property="og:locale" content="{{ $og['locale'] ?? 'en_US' }}" />
        <meta data-inertia="og:title" property="og:title" content="{{ $og['title'] ?? ($seo['title'] ?? '') }}" />
        <meta data-inertia="og:description" property="og:description" content="{{ $og['description'] ?? ($seo['description'] ?? '') }}" />
        @if (! empty($og['url']))
            <meta data-inertia="og:url" property="og:url" content="{{ $og['url'] }}" />
        @endif
        @if (! empty($og['image']))
            <meta data-inertia="og:image" property="og:image" content="{{ $og['image'] }}" />
        @endif
        @if (! empty($og['image_alt']))
            <meta data-inertia="og:image:alt" property="og:image:alt" content="{{ $og['image_alt'] }}" />
        @endif
        @if (! empty($og['published_time']))
            <meta data-inertia="article:published_time" property="article:published_time" content="{{ $og['published_time'] }}" />
        @endif
        @if (! empty($og['modified_time']))
            <meta data-inertia="article:modified_time" property="article:modified_time" content="{{ $og['modified_time'] }}" />
        @endif
        @if (! empty($og['section']))
            <meta data-inertia="article:section" property="article:section" content="{{ $og['section'] }}" />
        @endif
        <meta data-inertia="twitter:card" name="twitter:card" content="{{ $twitter['card'] ?? 'summary_large_image' }}" />
        @if (! empty($twitter['site']))
            <meta data-inertia="twitter:site" name="twitter:site" content="{{ $twitter['site'] }}" />
        @endif
        <meta data-inertia="twitter:title" name="twitter:title" content="{{ $twitter['title'] ?? ($seo['title'] ?? '') }}" />
        <meta data-inertia="twitter:description" name="twitter:description" content="{{ $twitter['description'] ?? ($seo['description'] ?? '') }}" />
        @if (! empty($twitter['image']))
            <meta data-inertia="twitter:image" name="twitter:image" content="{{ $twitter['image'] }}" />
        @endif
        @if (! empty($twitter['image_alt']))
            <meta data-inertia="twitter:image:alt" name="twitter:image:alt" content="{{ $twitter['image_alt'] }}" />
        @endif
        @foreach ($jsonLdList as $index => $schema)
            <script data-inertia="json-ld-{{ $index }}" type="application/ld+json">{!! json_encode($schema, $jsonFlags) !!}</script>
        @endforeach
        <link rel="icon" href="/favicon.ico" sizes="any" />
        <link rel="icon" type="image/png" href="/images/legacy/logo.png" />
        <link rel="apple-touch-icon" href="/images/legacy/logo.png" />
        <link rel="manifest" href="/site.webmanifest" />
        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin="anonymous" />
        <link href="https://fonts.googleapis.com/css2?family=Kaushan+Script&family=Outfit:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased bg-background text-foreground">
        @inertia
    </body>
</html>
