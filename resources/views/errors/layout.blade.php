<!DOCTYPE html>
<html lang="it">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title>@yield('title')</title>
        <style>
            body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; font-family: ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; background: #fafafa; color: #171717; }
            main { max-width: 32rem; padding: 2rem; }
            p.code { color: #a63c32; font-weight: 700; letter-spacing: .05em; margin: 0; }
            h1 { font-size: 1.5rem; margin: .25rem 0 .75rem; }
            p { color: #525252; line-height: 1.5; }
            a { color: #8a3129; }
        </style>
    </head>
    <body>
        <main>
            <p class="code">@yield('code')</p>
            <h1>@yield('title')</h1>
            <p>@yield('message')</p>
            <p><a href="javascript:history.back()">Torna indietro</a></p>
        </main>
    </body>
</html>
