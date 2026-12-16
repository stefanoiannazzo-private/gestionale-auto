Nuova richiesta di appuntamento dal sito di {!! $dealerName !!}.

Quando: {!! $appointment->whenLabel() !!} (fino alle {!! $appointment->endHm() !!})
@if ($appointment->vehicle_title)
Veicolo: {!! $appointment->vehicle_title !!}
@endif
Nome: {!! $appointment->name !!}
@if ($appointment->email)
Email: {!! $appointment->email !!}
@endif
@if ($appointment->phone)
Telefono: {!! $appointment->phone !!}
@endif
@if ($appointment->notes)

Note del cliente:
{!! $appointment->notes !!}
@endif

L'orario resta occupato finché non decidi. Conferma o rifiuta dall'agenda del gestionale:
{!! $manageUrl !!}

Quando confermi, il cliente riceve un'email di conferma.
