@if ($company['logo'])
<img src="{{ $company['logo'] }}" class="logo" alt="">
@else
<div class="brand">{{ $company['name'] }}</div>
@endif
<div class="az">
    {{ mb_strtoupper($company['name']) }}<br>
    @if ($company['address']){{ mb_strtoupper($company['address']) }}<br>@endif
    @if ($company['vat'])P. IVA: {{ $company['vat'] }}<br>@endif
    @if ($company['iban'])IBAN: {{ $company['iban'] }}@endif
</div>
