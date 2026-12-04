# Collaudo 0.10.0 — VIES/B2B UE e /P, /R

26 novembre 2026. Implementazione locale; installazione e prove integrate ancora da eseguire. Nessuna fattura, email o operazione PayPal reale è stata eseguita in questa sessione. È stato interrogato soltanto il servizio ufficiale VIES di test con il numero dimostrativo `100`.

## Installazione e configurazione

1. Conservare un backup di plugin e database. Installare `artifacts/fatture-in-cloud-sync-0.10.0.zip` sostituendo il plugin esistente. Il pacchetto include codice, asset, catalogo e documentazione; esclude test e screenshot.
2. Verificare PayPal **Sandbox**, valuta **EUR**, prezzi netti dei piani e assenza di altra imposta PMPro. Abilitare **Prezzi netti e IVA al checkout** se non già attivo.
3. Nelle impostazioni di collegamento FIC usare **Verifica collegamento**, poi selezionare l’aliquota ordinaria italiana al 22% e l’aliquota separata **B2B UE (N2.1)**. L’elenco UE accetta soltanto aliquote allo 0% con natura `N2.1` (`2.1` nella variante API senza prefisso). Se manca, configurarla nell’azienda FIC e ripetere la verifica. Nessuna aliquota viene creata automaticamente.
4. Inserire la partita IVA dell’impresa italiana venditrice, corrispondente all’azienda selezionata, e abilitare **B2B UE con VIES**. Il servizio VIES consultato è quello ordinario anche per il checkout Sandbox: occorrono dati di prova autorizzati e verificabili, non numeri inventati. Il servizio dimostrativo non è usato per concedere il trattamento fiscale.
5. Per verificare i sezionali scegliere **/P — primo pagamento; /R — rinnovo**. La scelta riguarda soltanto i nuovi checkout e i relativi rinnovi autorizzati; i precedenti `/TEST` restano tali. Il progressivo non è impostato dal plugin.
6. Salvare. Cambiare le impostazioni FIC disattiva l’automazione secondo le protezioni esistenti: verificare e riattivare la configurazione della coda e le regole per piano per i nuovi acquisti di collaudo. Le vecchie autorizzazioni non vengono riassegnate alla nuova configurazione.
7. Controllare l’esecuzione affidabile di WP-Cron. La pagina **Rinnovi** mostra lo stato VIES e il comando **Ricontrolla VIES UE**. Non vengono inviate email di allarme: durante il collaudo monitorare il pannello e la prossima scadenza PayPal.

## Percorso del checkout

Il cliente sceglie Paese e azienda/professionista, inserisce ragione sociale, identificativo IVA, email e indirizzo, quindi dichiara l’uso professionale e lo stabilimento nel Paese indicato. Il codice ISO `GR` viene convertito nel prefisso IVA `EL`; `GB` e `XI` non rientrano nei servizi B2B UE abilitati. Non sono imposti CAP, provincia, codice fiscale o partita IVA nel formato italiano.

Il primo invio del modulo verifica VIES sul server e mostra il riepilogo iniziale e ricorrente. Occorre confermare nuovamente per proseguire con PayPal. Il token di conferma dura 15 minuti ed è vincolato a dati fiscali, utente, configurazione e importi: cambiare intestatario, partita IVA, indirizzo, piano o sconto richiede un nuovo riepilogo. Nessun esito VIES ricevuto dal browser è accettato come prova.

Si verifica anche la partita IVA italiana del venditore. Per il cliente devono essere confermati nome e indirizzo attraverso i riscontri del servizio oppure il confronto normalizzato dei dati restituiti. Dati mancanti o discordanti richiedono assistenza; il confronto è volutamente restrittivo e può mandare alla verifica manuale anche soggetti con partita IVA valida. Non viene concesso un bypass amministrativo della verifica nel checkout.

Un risultato negativo non viene presentato come errore tecnico. Per indisponibilità o risposta incoerente si effettua un solo ritentativo; poi si invita all’assistenza. Le verifiche positive vengono riutilizzate per 15 minuti sugli stessi dati. I fallimenti del cliente hanno una pausa di 60 secondi per evitare richieste ripetute immediate. Le evidenze fiscali persistono negli ordini, quindi vanno comprese nelle procedure di accesso e conservazione dei dati del sito.

## Prove integrate

| Caso | Risultato atteso |
| --- | --- |
| Italia privato o azienda, 100 EUR netti | 122 EUR al checkout, nel primo addebito e nel ricorrente; FIC 100 + 22; sezionale `/P` per il nuovo checkout configurato |
| Irlanda B2B verificata, 100 EUR netti | Riepilogo 100 EUR senza IVA italiana; stesso importo PayPal/FIC; Paese IE, partita IVA estera, `XXXXXXX`, aliquota N2.1 e causale art. 7-ter |
| Partita IVA negativa | Nessun avvio del pagamento; indicazione distinta di mancata validità VIES |
| VIES indisponibile | Un ritentativo tecnico, poi blocco prima del pagamento e assistenza; nessuna conversione automatica in privato |
| Nome/indirizzo discordante o non confermabile | Assistenza prima del pagamento, anche se il numero IVA è valido |
| Cambio dati o prezzo dopo verifica | Conferma precedente invalidata, nuovo riepilogo obbligatorio |
| Privato UE, cliente extra UE, Paese invalido | Acquisto assistito o errore di selezione; nessun pagamento automatico |
| Rinnovo UE autorizzato con ricontrollo idoneo | Nuova copia con evidenza VIES, importo ricorrente originale, documento `/R` unico |
| Ricontrollo VIES negativo/scaduto o cron assente | Stato da verificare; documento bloccato; controllare PayPal perché l’addebito non viene sospeso |
| Evento o worker ripetuto | Documento già associato, nessun duplicato |
| POST FIC incerto | Verifica esito remoto; nessun secondo POST automatico; sezionale originale conservato |
| Sezionale o totale remoto inatteso | Associazione conservata con anomalia, nessuna ricreazione |

Verificare nell’azienda FIC i progressivi distinti di `/P` e `/R`, anche con due lavori concorrenti, senza imporre un numero dal plugin. Non è sufficiente controllare il payload: il comportamento dei progressivi dell’account va collaudato. Il documento è reale nell’azienda di prova, ma resta **non elettronico**, senza invio SdI o email.

## Rinnovi: ciò che è implementato e ciò che resta

La normale autorizzazione del rinnovo avvia il monitor VIES, con ricontrolli ogni **12 ore**. L’evidenza positiva disponibile viene copiata nel nuovo ordine, senza chiamate HTTP nel webhook. Prima della fattura viene confrontata con la data dell’incasso letta da PayPal: deve essere precedente all’incasso di non oltre **24 ore**. Per queste prove gli intervalli sono scelte tecniche, non una durata fiscale già approvata.

La copia dell’ordine precedente e quella del rinnovo non vengono riscritte. Una verifica positiva ottenuta dopo l’incasso non sana automaticamente un rinnovo senza prova precedente. Anche un webhook molto tardivo può richiedere assistenza se la verifica disponibile è successiva all’incasso. Cambi di Paese, intestatario o status richiedono gestione assistita dei futuri pagamenti e non alterano gli ordini passati.

**Il monitor non sospende, modifica o riprende abbonamenti PayPal.** Per la produzione resta da definire e collaudare il processo che risolve le eccezioni prima dell’addebito. Disattivare la coda o la fatturazione non interrompe il mandato di pagamento. Live non è abilitato da questa release.

Restano aperti: conferma fiscale del bollo zero per l’estero e della qualificazione del servizio, durata delle verifiche VIES, data documento, gestione preventiva delle eccezioni, SdI e copie di cortesia. I documenti di questa release hanno bollo zero secondo l’indicazione ricevuta; ciò non costituisce conferma dell’esenzione fiscale.

## Verifiche locali e fonti

Suite specifica: `php plugins/fatture-in-cloud-sync/tests/vies-eu.php`. Include VIES, conferma del riepilogo, passaggio degli importi ai metodi PMPro/PayPal, documenti e rinnovo `/R`, impostazioni e anomalie. Le suite precedenti verificano ordini, coda, rinnovi, concorrenza e protezioni contro duplicati. WordPress, API e cron sono simulati; le operazioni atomiche sono provate su SQLite. Non certificano il sito, MySQL, le credenziali o gli addebiti reali.

Anteprima: `php plugins/fatture-in-cloud-sync/tests/vies-eu.php --preview`; verifica browser: `node plugins/fatture-in-cloud-sync/tests/vies-eu-browser.mjs` con Chrome locale CDP sulla porta 9222. Copre desktop/mobile da 320 a 1280 px e il modulo verificato senza JavaScript.

- [Specifica REST ufficiale VIES](https://ec.europa.eu/assets/taxud/vow-information/swagger_publicVAT.yaml): campi della richiesta e della risposta, riscontri sull’intestatario e riferimento della verifica.
- [Commissione europea: verifica VIES](https://europa.eu/youreurope/business/finance-and-tax/vat/check-vat-number-vies/index_en.htm): significato degli esiti e indisponibilità.
- [FIC: creazione fattura](https://developers.fattureincloud.it/docs/guides/invoice-creation/): numerazione e progressivo.
- [FIC: schema VatType](https://raw.githubusercontent.com/fattureincloud/openapi-fattureincloud/master/models/schemas/VatType.yaml): natura `ei_type`.
- [Camera di commercio di Torino: servizi elettronici B2B](https://www.to.camcom.it/book/export/html/8789): VIES, uso professionale e trattamento art. 7-ter.
