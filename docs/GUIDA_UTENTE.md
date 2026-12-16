# Guida d'uso

## Superadmin (COMETOWEB)
Si entra da `https://admin.DOMINIO-PIATTAFORMA/admin`.
- **Nuovo rivenditore:** Tenant › «Nuovo tenant». Si indicano nome, sottodominio e amministratore; parte un link di attivazione (valido 72 ore, rigenerabile dalla scheda del tenant).
- **Dominio personalizzato:** nella scheda del tenant si aggiunge il dominio, si fa puntare il DNS, si controlla che risponda e si preme «Segna verificato», poi «Rendi principale».
- **Sospensione:** chiude le sessioni degli utenti, il sito mostra «temporaneamente non disponibile» e gli annunci sui portali vengono ritirati. Riattivando, il sito torna online; i portali vanno ripubblicati dalla scheda veicolo.
- Il superadmin vede i dati di tutti i rivenditori (Panoramica, Veicoli, Clienti, Pratiche, Registro attività) e può entrare nel gestionale di un rivenditore con «Entra come assistente»: una barra gialla ricorda la modalità e permette di uscire; ogni azione resta nel registro attività del rivenditore con il nome del superadmin.

## Amministratore del rivenditore
Si entra da `https://<dominio del rivenditore>/gestionale`.
- **Bacheca:** attività da fare, contatori dei veicoli, richieste, lavorazioni in ritardo, problemi di pubblicazione e, solo per chi ha il permesso, i dati economici.
- **Utenti:** invito di operatori, disattivazione, link di accesso. I permessi economici («dati economici») si concedono a parte.
- **Impostazioni:** dati del rivenditore mostrati sul sito, logo (PNG, JPEG o WebP), slogan, testi privacy e cookie, scelta se mostrare i veicoli in trattativa.
- **Registro attività:** chi ha fatto cosa e quando.

## Lavoro quotidiano
1. **Nuovo veicolo:** Veicoli › Nuovo, oppure **Importa documento** dal documento di acquisto: i dati letti sono proposte da controllare, nulla viene creato prima della conferma.
2. **Foto e scheda:** carica le foto (la prima è la copertina, si riordinano trascinandole o con i pulsanti), completa i dati e premi «Segna come pronta». Il salvataggio non è mai bloccato dai requisiti di un canale.
3. **Costi:** in «Costi e lavori» registra lavorazioni presso i fornitori (con data di rilascio prevista: se scade diventa «in ritardo») e spese di voltura, trasporto e altro, con o senza IVA. Le stime restano separate dai consuntivi.
4. **Pubblicazione:** nella sezione Canali scegli il canale e il prezzo (quello base o uno specifico). Il sito mostra i veicoli dal più recente; cambiare il prezzo non riporta un annuncio in cima.
5. **Richieste dal sito:** arrivano in «Richieste dal sito» e per email. Segnale come gestite quando hai ricontattato il cliente.
6. **Agenda:** in Agenda › Disponibilità imposti i giorni e gli orari in cui ricevi i clienti e i giorni di chiusura. Dal sito il cliente sceglie un orario libero dalla scheda del veicolo: la richiesta arriva in Agenda › Da confermare (e per email) con il veicolo collegato. Con «Conferma» il cliente riceve l'email di conferma; con «Rifiuta» riceve un'email con il tuo messaggio e l'orario torna libero. Gli appuntamenti presi al telefono si aggiungono con «Nuovo appuntamento».
7. **Vendita:** Pratiche di vendita › Nuova, allega contratto e documenti, poi «Conferma». Il veicolo diventa venduto e viene ritirato in automatico dal sito e dai portali; la scheda sul sito risponde «non più disponibile». Rettifiche e annullamenti richiedono un motivo e il permesso apposito.

## Domande frequenti
- **Un annuncio è in errore:** la sezione Pubblicazioni mostra il motivo; il sistema ritenta da solo, poi serve «Riprova».
- **L'email delle richieste non arriva:** controlla l'email in Impostazioni; la richiesta resta comunque nel gestionale.
- **Dati economici non visibili:** servono il permesso «dati economici», concesso dall'amministratore.
