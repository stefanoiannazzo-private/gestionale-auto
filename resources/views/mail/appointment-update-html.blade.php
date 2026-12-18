@extends('mail.layout')

@section('content')
@php
    $when = $appointment->startsAt()->locale('it');
    $label = match ($kind) { 'confirmed' => 'Appuntamento confermato', 'declined' => 'Appuntamento non disponibile', default => 'Appuntamento annullato' };
@endphp
<div style="font-size:12px;font-weight:bold;letter-spacing:1.5px;text-transform:uppercase;color:{{ $kind === 'confirmed' ? '#A63C32' : '#666666' }}">{{ $label }}</div>
@if ($appointment->vehicle_title)
<div style="font-size:24px;line-height:1.25;font-weight:bold;margin:6px 0 4px">{{ $appointment->vehicle_title }}</div>
@endif
<p style="font-size:15px;line-height:1.5;color:#555555;margin:6px 0 18px">
@if ($kind === 'confirmed')
    Ciao {{ $appointment->name }}, la tua visita è fissata.{{ $appointment->vehicle_title ? ' L\'auto sarà pronta per te.' : ' Ti aspettiamo.' }}
@elseif ($kind === 'declined')
    Ciao {{ $appointment->name }}, purtroppo non possiamo confermare l'orario che hai chiesto.
@else
    Ciao {{ $appointment->name }}, il tuo appuntamento è stato annullato.
@endif
</p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f6f6f6;border-radius:10px">
<tr>
    <td style="padding:16px 18px 8px;font-size:12px;color:#777777;vertical-align:top">DATA<br><b style="font-size:16px;color:#171717;{{ $kind === 'confirmed' ? '' : 'text-decoration:line-through' }}">{{ ucfirst($when->isoFormat('dddd D MMMM YYYY')) }}</b></td>
    <td style="padding:16px 18px 8px;font-size:12px;color:#777777;vertical-align:top;width:110px">ORA<br><b style="font-size:16px;color:#171717;{{ $kind === 'confirmed' ? '' : 'text-decoration:line-through' }}">{{ $appointment->startHm() }}</b></td>
</tr>
@if ($kind === 'confirmed' && $site['address'])
<tr><td colspan="2" style="padding:8px 18px 16px;font-size:12px;color:#777777">DOVE<br><b style="font-size:15px;color:#171717">{{ $site['address'] }}</b></td></tr>
@else
<tr><td colspan="2" style="padding:0 0 8px;font-size:0;line-height:0">&nbsp;</td></tr>
@endif
</table>

@if ($kind !== 'confirmed' && $appointment->decision_message)
<div style="margin:18px 0 0;padding:14px 16px;border-left:3px solid #A63C32;background:#fbf3f2;font-size:15px;line-height:1.5;color:#171717">{!! nl2br(e($appointment->decision_message)) !!}</div>
@endif

<div style="margin-top:20px">
@if ($kind === 'confirmed')
    @if ($site['maps_href'])@include('mail.partials.button', ['href' => $site['maps_href'], 'label' => 'Indicazioni stradali'])@endif
    @include('mail.partials.button', ['href' => $calendarUrl, 'label' => 'Aggiungi al calendario', 'primary' => ! $site['maps_href']])
@else
    @include('mail.partials.button', ['href' => $rebookUrl, 'label' => 'Scegli un altro orario'])
    @if ($site['phone_href'])@include('mail.partials.button', ['href' => $site['phone_href'], 'label' => 'Chiama '.$site['phone'], 'primary' => false])@endif
@endif
</div>

<p style="font-size:14px;line-height:1.5;color:#555555;margin:20px 0 0">
@if ($kind === 'confirmed')
    Imprevisti? {!! $site['phone'] ? 'Chiamaci al <b style="color:#171717">'.e($site['phone']).'</b> o rispondi' : 'Rispondi' !!} a questa email.
    <br><span style="font-size:13px;color:#888888">In allegato trovi anche l'evento per Apple Calendario e Outlook.</span>
@else
    Puoi anche rispondere a questa email: ti aiutiamo a trovare un momento che vada bene.
@endif
</p>
@endsection
