Buongiorno {!! $appointment->name !!},

@if ($kind === 'confirmed')
il tuo appuntamento con {!! $site['name'] !!} è confermato.

Quando: {!! $appointment->whenLabel() !!}
@if ($appointment->vehicle_title)
Veicolo: {!! $appointment->vehicle_title !!}
@endif
@if ($site['address'])
Dove: {!! $site['address'] !!}
@endif
@if ($site['maps_href'])
Indicazioni: {!! $site['maps_href'] !!}
@endif

In allegato trovi l'appuntamento da aggiungere al tuo calendario.
@elseif ($kind === 'declined')
purtroppo non possiamo confermare l'appuntamento che hai chiesto per {!! $appointment->whenLabel() !!}{!! $appointment->vehicle_title ? ' per '.$appointment->vehicle_title : '' !!}.
@else
il tuo appuntamento previsto per {!! $appointment->whenLabel() !!}{!! $appointment->vehicle_title ? ' per '.$appointment->vehicle_title : '' !!} è stato annullato.
@endif
@if ($kind !== 'confirmed' && $appointment->decision_message)

{!! $appointment->decision_message !!}
@endif

@if ($kind === 'confirmed')
Se non puoi più venire, avvisaci{!! $site['phone'] ? ' al '.$site['phone'] : '' !!} o rispondi a questa email.
@else
Puoi scegliere un altro orario dal nostro sito{!! $site['phone'] ? ' o chiamarci al '.$site['phone'] : '' !!}, oppure rispondere a questa email.
@endif

{!! $site['name'] !!}
