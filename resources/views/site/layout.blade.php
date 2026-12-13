@php
    $pageTitle = ($meta['title'] ?? null) ? $meta['title'].' | '.$site['name'] : $site['name'].($site['tagline'] ? ' — '.$site['tagline'] : '');
    $description = $meta['description'] ?? ($site['tagline'] ?: 'Auto e moto usate presso '.$site['name'].'.');
@endphp
<!DOCTYPE html>
<html lang="it">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $pageTitle }}</title>
        <meta name="description" content="{{ $description }}">
        @if (! empty($meta['noindex']))
            <meta name="robots" content="noindex, follow">
        @endif
        @if (! empty($meta['canonical']))
            <link rel="canonical" href="{{ $meta['canonical'] }}">
        @endif
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="{{ $site['name'] }}">
        <meta property="og:title" content="{{ $pageTitle }}">
        <meta property="og:description" content="{{ $description }}">
        @if (! empty($meta['canonical']))
            <meta property="og:url" content="{{ $meta['canonical'] }}">
        @endif
        @if (! empty($meta['image']))
            <meta property="og:image" content="{{ $meta['image'] }}">
        @endif
        <meta name="twitter:card" content="{{ ! empty($meta['image']) ? 'summary_large_image' : 'summary' }}">
        @if (! empty($meta['jsonld']))
            <script type="application/ld+json">{!! json_encode($meta['jsonld'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
        @endif
        @vite(['resources/css/site.css', 'resources/js/site.ts'])
    </head>
    <body class="flex min-h-screen flex-col bg-white text-ink antialiased">
        <a href="#contenuto" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-white focus:px-4 focus:py-2 focus:shadow">Vai al contenuto</a>
        @include('site.partials.header')
        <main id="contenuto" class="flex-1">
            @yield('content')
        </main>
        @include('site.partials.footer')
    </body>
</html>
