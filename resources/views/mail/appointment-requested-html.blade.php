@extends('mail.layout')

@section('content')
@php $when = $appointment->startsAt()->locale('it'); @endphp
<div style="font-size:12px;font-weight:bold;letter-spacing:1.5px;text-transform:uppercase;color:#A63C32">Nuova richiesta di appuntamento</div>
<div style="font-size:24px;line-height:1.25;font-weight:bold;margin:6px 0 4px">{{ $appointment->vehicle_title ?: 'Visita in salone' }}</div>
<p style="font-size:15px;line-height:1.5;color:#555555;margin:6px 0 18px">Dal sito. L'orario resta occupato finché non decidi.</p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f6f6f6;border-radius:10px">
<tr>
    <td style="padding:16px 18px 8px;font-size:12px;color:#777777;vertical-align:top">DATA<br><b style="font-size:16px;color:#171717">{{ ucfirst($when->isoFormat('dddd D MMMM YYYY')) }}</b></td>
    <td style="padding:16px 18px 8px;font-size:12px;color:#777777;vertical-align:top;width:110px">ORA<br><b style="font-size:16px;color:#171717">{{ $appointment->startHm() }}–{{ $appointment->endHm() }}</b></td>
</tr>
<tr><td colspan="2" style="padding:8px 18px 16px;font-size:12px;color:#777777;line-height:1.6">CLIENTE<br>
    <b style="font-size:15px;color:#171717">{{ $appointment->name }}</b>
    @if ($appointment->phone)<br><a href="tel:{{ preg_replace('/[^\d+]/', '', $appointment->phone) }}" style="font-size:15px;color:#171717">{{ $appointment->phone }}</a>@endif
    @if ($appointment->email)<br><a href="mailto:{{ $appointment->email }}" style="font-size:15px;color:#171717">{{ $appointment->email }}</a>@endif
</td></tr>
</table>

@if ($appointment->notes)
<div style="margin:18px 0 0;padding:14px 16px;border-left:3px solid #A63C32;background:#fbf3f2;font-size:15px;line-height:1.5">{!! nl2br(e($appointment->notes)) !!}</div>
@endif

<div style="margin-top:20px">@include('mail.partials.button', ['href' => $manageUrl, 'label' => 'Conferma o rifiuta'])</div>
<p style="font-size:14px;line-height:1.5;color:#555555;margin:20px 0 0">Quando confermi, il cliente riceve l'email di conferma. Per scrivergli, rispondi a questa email.</p>
@endsection
