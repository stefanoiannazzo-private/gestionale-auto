<!DOCTYPE html>
<html lang="it">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title>@yield('title', $tenant->name)</title>
        @vite(['resources/css/app.css'])
    </head>
    <body class="min-h-screen bg-white text-neutral-900 antialiased">
        <main class="mx-auto flex min-h-screen max-w-2xl flex-col justify-center px-6 py-16">
            @yield('content')
        </main>
    </body>
</html>
