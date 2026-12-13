Ciao {{ $userName }},

@if ($purpose === \App\Models\UserInvitation::PASSWORD_RESET)
è stato chiesto di reimpostare la password del gestionale di {{ $tenantName }}.
Apri questo link entro 2 ore per scegliere una nuova password:
@else
sei stato invitato nel gestionale di {{ $tenantName }}.
Apri questo link per scegliere la password e attivare l'accesso:
@endif

{{ $url }}

Il link si può usare una sola volta. Se non hai fatto tu questa richiesta, ignora il messaggio.
