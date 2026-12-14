@php
    $line = fn ($v) => $v !== null && $v !== '' ? e($v) : '<span class="blank">______________________</span>';
@endphp
@include('pdf._header')
<h1>Stato d’uso del veicolo</h1>
<h2 style="font-weight:normal">Dati del veicolo</h2>
<ul>
    <li>Marca: {!! $line($vehicle['make']) !!}</li>
    <li>Modello: {!! $line($vehicle['model']) !!}</li>
    <li>Alimentazione: {!! $line($vehicle['fuel']) !!}</li>
    <li>Targa: {!! $line($vehicle['plate']) !!}</li>
    <li>Km: {!! $line($vehicle['km']) !!}</li>
    <li>Data prima immatricolazione: {!! $line($vehicle['first_registration']) !!}</li>
    <li>Scadenza revisione: {!! $line($report['revision_due']) !!}</li>
</ul>
<p style="font-size:12pt;margin-bottom:1mm">Controlli a vista <span style="font-size:8pt">(controlli a vista per eventuali danni o perdite liquidi)</span></p>
<ul>
    <li>Carrozzeria: {!! $line($report['bodywork']) !!}</li>
    <li>Cristalli: {!! $line($report['glass']) !!}</li>
    <li>Stato gomme: {!! $line($report['tyres']) !!}</li>
    <li>Interni: {!! $line($report['interior']) !!}</li>
</ul>
<p style="margin-top:6mm">Firma Acquirente ……………………………</p>
<p style="font-size:12pt;margin-top:6mm">Verifiche tecniche</p>
<table class="box">
@foreach (['Motore' => $report['engine_grade'], 'Cambio' => $report['gearbox_grade'], 'Differenziale' => $report['differential_grade']] as $part => $grade)
    <tr><td class="n">{{ $part }}</td>
    @foreach (['A', 'B', 'C', 'D', 'E'] as $g)
        <td @if ($g === $grade) class="x" @endif>{{ $g === $grade ? '[X] '.$g : $g }}</td>
    @endforeach
    </tr>
@endforeach
</table>
<table class="box" style="margin-top:3mm">
    <tr><td>A</td><td class="n" style="width:90%">VEICOLO NUOVO DA IMMATRICOLARE</td></tr>
    <tr><td>B</td><td class="n">VEICOLO USATO MAX 5 ANNI O 100.000 KM</td></tr>
    <tr><td>C</td><td class="n">VEICOLO MAX 15 ANNI O 150.000 KM</td></tr>
    <tr><td>D</td><td class="n">VEICOLO OLTRE I 15 ANNI O 150.000 KM</td></tr>
    <tr><td>E</td><td class="n">VEICOLO GUASTO</td></tr>
</table>
<p>LEGENDA: A = 100% &nbsp; B = 50% &nbsp; C = 25% &nbsp; D= 10% &nbsp; E= (componente guasto)</p>
<p>(La sopraindicata garanzia legale di conformità sarà valida solo e unicamente nella nostra officina interna unicamente alle parti lubrificate: Motore, Cambio e differenziale in percentuale alla vetustà veicolo per 12 mesi.</p>
<p><b>NOTE:</b><br>
@if ($works !== [])
    Lavorazioni eseguite: {{ implode(' · ', $works) }}<br>
@endif
@if ($report['notes'])
    {!! nl2br(e($report['notes'])) !!}
@endif
@if ($works === [] && ! $report['notes'])
    <span class="blank">—</span>
@endif
</p>
<p style="margin-top:6mm">Firma Acquirente …………………………………………</p>
<div class="small" style="margin-top:4mm">
<p>1- L’acquirente dichiara che prende atto che il su riportato stato d’uso del veicolo è conforme al disposto di cui decreto legislativo 6.9.2005 n.206 (codice del consumo)<br>Più in particolare prende atto e riconosce, ai sensi dell’articolo 129 2° comma del codice consumo che</p>
<ul>
<li>Il veicolo acquistato è idoneo all’uso al quale abitualmente servono i beni dello stesso tipo</li>
<li>Il veicolo acquistato è del tutto conforme alla descrizione fatta dal venditore e possiede tutte le qualità del bene che questi ha presentato all’acquirente sia come modello in generale sta, specificatamente, come risultanti dalla scheda di stato d’uso su riportata e dall’ispezione, compresa prova su strada che l’acquirente ha effettuato</li>
<li>Il veicolo acquistato rappresenta le qualità e le prestazioni abituali di un bene dello stesso tipo che qualsiasi consumatore può ragionevolmente aspettarsi tenuto conto della natura del bene, anche in funzione delle caratteristiche dello stesso, così come enunciate dal produttore.</li>
<li>Il veicolo acquistato è del tutto idoneo all’uso particolare voluto dal compratore, anche a seguito dell’ispezione, compresa la prova su strada che lo stesso ha effettuato prima di determinarsi all’acquisto.</li>
</ul>
<p>2- L’acquirente, altresì, acconsente ed accetta, ai sensi dell’articolo 184 codice del consumo, che la durata della garanzia , in deroga della previsione di cui all’articolo 130 stesso codice, sia limitata al periodo di un anno dalla consegna e prende atto che ogni reclamo per eventuali difetti, dovrà essere effettuato, appena di decadenza, entro il termine di giorni 60 dalla loro scoperta</p>
<p>Ai sensi di legge le parti dichiarano di aver operato attento esame e discussione circa le dichiarazione le clausole indicate, consistenti nell’indicazione specifica dello stato d’uso quale risultante della scheda tecnica e della successiva ispezione, compresa la prova su strada, nella enunciazione dello stato di conformità del bene (clausola n.1) e della riduzione del termine di garanzia (clausola n.2)</p>
</div>
<p><b>{{ mb_strtoupper($company['city'] ?: '__________') }}, lì {{ $date ?? '____/____/________' }}</b></p>
<table class="f"><tr><td><b>IL VENDITORE ……………………</b></td><td class="r"><b>L’ACQUIRENTE ……………………</b></td></tr></table>
