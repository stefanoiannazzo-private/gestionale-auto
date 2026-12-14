<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Nessuna connessione · {{ $name }}</title>
    <style>
        body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;font-family:system-ui,-apple-system,sans-serif;background:#fafafa;color:#171717;padding:24px;box-sizing:border-box}
        main{max-width:22rem;text-align:center}
        img{width:72px;height:72px;border-radius:18px}
        h1{font-size:1.25rem;margin:16px 0 8px}
        p{color:#525252;line-height:1.5;margin:0 0 20px}
        button{background:#a63c32;color:#fff;border:0;border-radius:999px;padding:12px 24px;font-weight:600;font-size:1rem}
    </style>
</head>
<body>
<main>
    <img src="/pwa/icon-192.png" alt="">
    <h1>Nessuna connessione</h1>
    <p>Il gestionale di {{ $name }} ha bisogno di internet. Controlla la connessione e riprova.</p>
    <button type="button" onclick="location.reload()">Riprova</button>
</main>
</body>
</html>
