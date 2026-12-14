<!DOCTYPE html>
<html lang="it">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="robots" content="noindex, nofollow">
        @php($pwaBase = '/'.trim(config('platform.gestionale_path'), '/'))
        @if (request()->is(trim($pwaBase, '/'), trim($pwaBase, '/').'/*'))
            <link rel="manifest" href="{{ $pwaBase }}/manifest.webmanifest">
            <meta name="theme-color" content="{{ \App\Http\Controllers\Gestionale\PwaController::THEME }}">
            <meta name="mobile-web-app-capable" content="yes">
            <meta name="apple-mobile-web-app-capable" content="yes">
            <meta name="apple-mobile-web-app-status-bar-style" content="default">
            <meta name="apple-mobile-web-app-title" content="Gestionale">
            <link rel="apple-touch-icon" href="/pwa/apple-touch-icon.png">
            <link rel="icon" type="image/png" sizes="192x192" href="/pwa/icon-192.png">
            <script>
                if ('serviceWorker' in navigator) {
                    window.addEventListener('load', () => navigator.serviceWorker.register('{{ $pwaBase }}/sw.js', { scope: '{{ $pwaBase }}/' }).catch(() => {}));
                }
                // L'invito del browser arriva presto: lo teniamo da parte per il nostro pulsante «Installa app».
                window.addEventListener('beforeinstallprompt', (e) => {
                    e.preventDefault();
                    window.__installPrompt = e;
                    window.dispatchEvent(new Event('install-prompt-ready'));
                });
                window.addEventListener('appinstalled', () => {
                    window.__installPrompt = null;
                    window.__appInstalled = true;
                    window.dispatchEvent(new Event('install-done'));
                });
            </script>
        @endif
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        <x-inertia::head />
    </head>
    <body class="min-h-screen bg-neutral-50 text-neutral-900 antialiased">
        <x-inertia::app />
    </body>
</html>
