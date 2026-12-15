@php
    $line = fn ($v) => $v !== null && $v !== '' ? e($v) : '<span class="blank">______________</span>';
@endphp
<!DOCTYPE html>
<html lang="it"><head><meta charset="utf-8"><title>Proposta d'acquisto</title>@include('pdf._style')</head>
<body>
@include('pdf._header')
<h1>PROPOSTA D’ACQUISTO</h1>
<h2>DATI ACQUIRENTE</h2>
<table class="f">
    <tr><td colspan="4"><span class="lbl">NOME:</span> {!! $line(mb_strtoupper($buyer['name'])) !!}</td></tr>
    <tr>
        <td><span class="lbl">NATO A:</span> {!! $line($buyer['birth_place'] ? mb_strtoupper($buyer['birth_place']) : null) !!}</td>
        <td><span class="lbl">IL:</span> {!! $line($buyer['birth_date']) !!}</td>
        <td><span class="lbl">TEL:</span> {!! $line($buyer['phone']) !!}</td>
        <td><span class="lbl">{{ $buyer['vat'] ? 'P. IVA' : 'CF' }}:</span> {!! $line($buyer['vat'] ?? $buyer['tax_code']) !!}</td>
    </tr>
    <tr><td colspan="4"><span class="lbl">{{ $buyer['company'] ? 'SEDE' : 'RESIDENZA' }}:</span> {!! $line($buyer['address'] ? mb_strtoupper($buyer['address']) : null) !!}</td></tr>
</table>
<h2 style="margin-top:6mm">VEICOLO</h2>
<table class="f">
    <tr>
        <td><span class="lbl">MARCA E MODELLO:</span> {!! $line(mb_strtoupper($vehicle['title'])) !!}</td>
        <td class="r"><span class="lbl">TARGA:</span> {!! $line($vehicle['plate']) !!}</td>
    </tr>
</table>
<table class="f big" style="margin-top:2mm">
    <tr><td class="lbl u">PREZZO VEICOLO:</td><td></td><td class="r">{{ $money['price'] }} euro</td></tr>
    @forelse ($terms['accessories'] as $i => $acc)
    <tr><td class="lbl">{{ $i === 0 ? 'ACCESSORI:' : '' }}</td><td>{{ $acc['description'] }}</td><td class="r">{{ $acc['amount'] }} euro</td></tr>
    @empty
    <tr><td class="lbl">ACCESSORI:</td><td></td><td class="r">0,00 euro</td></tr>
    @endforelse
    <tr><td class="lbl u">VOLTURA:</td><td></td><td class="r">{{ $money['transfer_fee'] }} euro</td></tr>
    <tr><td class="lbl">CONSULENZA <span style="font-weight:normal;font-size:8.5pt">(esente IVA)</span>:</td><td></td><td class="r">{{ $money['consulting'] }} euro</td></tr>
    <tr><td class="lbl">PERMUTA:</td><td>{{ $terms['trade_in_description'] }} &nbsp; <span class="lbl">VALORE</span></td><td class="r">{{ $money['trade_in'] !== '0,00' ? '– ' : '' }}{{ $money['trade_in'] }} euro</td></tr>
    <tr><td class="lbl u">TOTALE</td><td></td><td class="r"><b>{{ $money['total'] }}</b> euro</td></tr>
</table>
<table class="f" style="margin-top:4mm">
    <tr><td class="u">CAPARRA CONFIRMATORIA</td><td class="r">{{ $money['deposit'] }} euro</td></tr>
    <tr><td class="u">DA SALDARE PRIMA DELLA CONSEGNA</td><td class="r">{{ $money['balance'] }} euro</td></tr>
    <tr><td colspan="2" style="padding-top:3mm">LUOGO E DATA: {{ mb_strtoupper($company['city'] ?: '__________') }}, {{ $date ?? '____/____/________' }}</td></tr>
</table>
<table class="f sign"><tr><td>FIRMA ACQUIRENTE: ______________________</td><td class="r">FIRMA VENDITORE: ______________________</td></tr></table>
<div class="pb"></div>
@include('pdf._stato_uso')
</body></html>
