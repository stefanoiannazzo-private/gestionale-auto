# Schede di verifica integrazione portali (F0.5)

Stato al 13/12/2026. Nessuna API viene data per esistente: queste schede elencano cosa è stato verificato sulle fonti ufficiali e cosa va chiesto. L'implementazione locale (motore di pubblicazione, canale sito, simulatore di sviluppo) **non** dipende da queste risposte.

Regole comuni: nessuno scraping, nessuna automazione del login del rivenditore, nessun annuncio reale senza autorizzazione specifica, credenziali per tenant cifrate e fuori dal repository.

---

## Subito.it — stato: `blocked` (percorso di integrazione da ottenere)

**Fonti consultate**
- Condizioni PRO, art. 2.7 (citato dalla specifica): l'importazione avviene tramite Multigestionale o gestionali terzi espressamente autorizzati, con attivazione del flusso. <https://info.subito.it/policies/subito-condizioni-generali.htm>
- Elenco gestionali autorizzati per concessionarie auto (consultato il 13/12/2026): Multigestionale Motori, gestionaleauto.com, dealerk.it, mistermatic.it, ricambipro.it, visualsoftware.it, digitalitis.it, labycar.com, managercar.com, carmove.it. La pagina **non** pubblica documentazione tecnica né spiega come diventare gestionale autorizzato. <https://info.subito.it/gestionali-autorizzati.htm>

**Modalità possibili (da confermare)**
1. Accreditare il nuovo software come gestionale autorizzato (contatto commerciale Subito da individuare).
2. Passare da un intermediario già autorizzato (es. Multigestionale), che riceve i dati dal nostro software tramite il suo formato.

**Da chiedere / prerequisiti**
- Account PRO di Davide Gallo Garage e referente commerciale Subito.
- Procedura di autorizzazione per un nuovo gestionale, specifica tecnica (formato, trasporto, autenticazione), ambiente di test.
- Copertura auto **e** moto; limiti foto; campi obbligatori; gestione stato «in trattativa».
- Se si usa un intermediario: chi è responsabile del canale (per evitare doppioni con Automobile.it).

---

## AutoScout24 Italia — stato: `blocked` (specifica e abilitazione da richiedere)

**Fonti consultate**
- Pagina italiana «Servizi di interfaccia» (13/12/2026): importazione automatica da sistemi di gestione veicoli, sincronizzazione e report; nessuna documentazione tecnica pubblica né formati indicati; l'attivazione passa dall'email `servizio.clienti@autoscout24.it`. <https://www.autoscout24.it/partner-infoportal/schnittstellen/>
- Il portale sviluppatori su dominio `.ch` documenta API svizzere: **non** è prova di compatibilità con il mercato italiano e non va usato come base. <https://developers.autoscout24.ch/api-docs/api-reference.html>

**Da chiedere / prerequisiti**
- Specifica d'importazione valida per AutoScout24 **Italia** (feed o API), tassonomie marca/modello e categorie, campi obbligatori, foto, auto e moto.
- Account concessionario del tenant e identificativo cliente.
- Ambiente di prova o modalità di test concordata; capacità di aggiornamento/ritiro e riconciliazione.

---

## Automobile.it — stato: `blocked` (percorso tecnico da confermare)

**Fonti consultate**
- Condizioni concessionari (13/12/2026): nessuna menzione di API, feed o gestionali; vietati robot/scraper senza consenso scritto, aggiramento di protezioni e reverse engineering; servizi aggiuntivi regolati da accordi separati; annunci da aggiornare almeno ogni due settimane. <https://www.automobile.it/policies/condizioni-concessionari>
- Le condizioni PRO Subito includono servizi Automobile.it: **non** prova endpoint o credenziali condivisi. <https://info.subito.it/policies/subito-condizioni-generali.htm>

**Da chiedere / prerequisiti**
- Esiste un'interfaccia di importazione per gestionali o la copertura passa da un intermediario (anche lo stesso usato per Subito)?
- Contratto/abilitazione del tenant, specifica, tassonomie, copertura moto.
- Responsabilità del canale se il flusso Subito pubblica già anche su Automobile.it (evitare doppioni).

---

## Cosa serve dal rivenditore / COMETOWEB

Una richiesta per ciascun portale con: nome del software, ragione sociale COMETOWEB, tenant (Davide Gallo Garage), categorie auto+moto, richiesta di specifica tecnica e ambiente di test. Non inviata: richiede autorizzazione e referenti.
