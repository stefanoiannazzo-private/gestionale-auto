Nuova richiesta di informazioni dal sito di {{ $dealerName }}.

@if ($inquiry->vehicle_title)
Veicolo: {{ $inquiry->vehicle_title }}
@endif
Nome: {{ $inquiry->name }}
@if ($inquiry->email)
Email: {{ $inquiry->email }}
@endif
@if ($inquiry->phone)
Telefono: {{ $inquiry->phone }}
@endif

Messaggio:
{{ $inquiry->message }}

Gestisci la richiesta nel gestionale: {{ $manageUrl }}
