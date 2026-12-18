{{-- Cornice HTML delle email degli appuntamenti: testata (logo o nome), foto del veicolo, scheda bianca, piè di pagina con i recapiti.
     Solo tabelle e stili in linea, per Gmail, Outlook e le app dei telefoni. --}}
@php
    $siteUrl = $siteUrl ?? null;
    $red = '#A63C32';
    $ink = '#171717';
    $embed = fn (?array $img, string $name) => $img && isset($message) ? $message->embedData($img['data'], $name, $img['mime']) : null;
    $logoSrc = $embed($logo ?? null, 'logo');
    $photoSrc = $embed(($photo ?? null) ? ['data' => $photo, 'mime' => 'image/jpeg'] : null, 'auto.jpg');
@endphp
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>{{ $title ?? $site['name'] }}</title>
</head>
<body style="margin:0;padding:0;background:#ececec;-webkit-text-size-adjust:100%">
<div style="display:none;max-height:0;overflow:hidden;opacity:0">{{ $preheader ?? '' }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#ececec">
<tr><td align="center" style="padding:24px 12px">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px">
    @if ($logoSrc)
    <tr><td style="background:#ffffff;border-radius:12px 12px 0 0;padding:20px 28px;border-bottom:3px solid {{ $red }}">
        <img src="{{ $logoSrc }}" alt="{{ $site['name'] }}" height="44" style="display:block;height:44px;width:auto;max-width:260px;border:0">
    </td></tr>
    @else
    <tr><td style="background:{{ $ink }};border-radius:12px 12px 0 0;padding:20px 28px;font-family:Arial,Helvetica,sans-serif;font-size:19px;font-weight:900;letter-spacing:1.5px;color:#ffffff">
        {{ $site['name'] }}
        <div style="width:40px;height:3px;background:{{ $red }};margin-top:8px;font-size:0;line-height:0">&nbsp;</div>
    </td></tr>
    @endif
    @if ($photoSrc)
    <tr><td style="background:#ffffff;padding:0;font-size:0;line-height:0">
        <img src="{{ $photoSrc }}" alt="{{ $appointment->vehicle_title }}" width="600" style="display:block;width:100%;max-width:600px;height:auto;border:0">
    </td></tr>
    @endif
    <tr><td style="background:#ffffff;border-radius:0 0 12px 12px;padding:26px 28px 28px;font-family:Arial,Helvetica,sans-serif;color:{{ $ink }}">
        @yield('content')
    </td></tr>
    <tr><td style="padding:18px 8px;text-align:center;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.6;color:#888888">
        {{ $site['name'] }}@if ($site['address']) · {{ $site['address'] }}@endif
        @if ($site['phone'] || $siteUrl)<br>@endif
        @if ($site['phone'])Tel. {{ $site['phone'] }}@endif
        @if ($siteUrl && $site['phone']) · @endif
        @if ($siteUrl)<a href="{{ $siteUrl }}" style="color:#888888">{{ preg_replace('#^https?://(www\.)?#', '', rtrim($siteUrl, '/')) }}</a>@endif
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
