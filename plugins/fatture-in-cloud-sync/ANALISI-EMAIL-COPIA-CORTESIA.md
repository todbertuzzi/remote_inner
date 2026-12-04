# Invio email della copia di cortesia della fattura

Analisi del **25 novembre 2026**. Stato: **proposta da riprendere e definire**.
L’invio delle copie di cortesia non è implementato nel plugin. La proposta
provvisoria è affidare la spedizione a Fatture in Cloud, con mittente aziendale
e PDF allegato, aggiungendo successivamente lo storico nell’area cliente.
La scelta resta subordinata al collaudo delle funzionalità disponibili.

## Stato attuale del plugin

Il plugin crea e associa documenti non elettronici nel sezionale `/TEST`,
per acquisti e rinnovi PayPal Sandbox ammessi dai controlli. Non invia copie
di cortesia via email e non trasmette documenti allo SdI.
**Documento associato non significa email inviata.**

Le email di conferma acquisto e ricevuta di PMPro sono un flusso separato:
non contengono automaticamente il documento Fatture in Cloud. Inoltre,
l’email dell’account PMPro può differire dall’email di fatturazione salvata
nell’ordine. Riferimento: [inventario delle email transazionali](../../docs/analisi-email-transazionali.md).

## Risultati della ricerca

### PDF allegato e link rispondono a esigenze diverse

Postmark raccomanda una versione stampabile per facilitare archiviazione,
note spese e contabilità. Stripe documenta l’uso di PDF allegati insieme alla
pagina online della fattura. Sono indicazioni favorevoli al PDF per clienti
come associazioni e professionisti, senza costituire una regola universale.
Fonti: [guida Postmark alle ricevute e fatture](https://postmarkapp.com/guides/receipt-and-invoice-email-best-practices),
[funzionalità di fatturazione Stripe](https://stripe.com/blog/new-invoicing-features).

Gli allegati possono incontrare filtri e limiti di dimensione. Un PDF leggero,
con nome comprensibile e un messaggio riconoscibile, è preferibile a file
pesanti o compressi. Il corpo dell’email deve spiegare cosa contiene il
documento. Fonte: [Postmark sugli allegati](https://postmarkapp.com/blog/automate-python-emails-with-attachments-that-get-delivered).

Il link riduce il peso del messaggio e permette di gestire l’accesso online.
La guida FIC indica che il collegamento nell’email vale sette giorni; dopo
la scadenza il cliente può richiedere un nuovo accesso. Indica anche che il
link mostra il documento aggiornato se questo viene modificato, mentre il
PDF già allegato resta la versione ricevuta. Fonte:
[invio documenti via email in FIC](https://help.fattureincloud.it/help/articolo/317-invia-documento-via-email).

Anche gli URL dei documenti restituiti dalle API FIC scadono dopo sette giorni:
per un download successivo occorre recuperarne uno nuovo. Un futuro storico
nel sito dovrà conservare i riferimenti del documento e verificare l’accesso
del cliente, recuperando un URL valido quando necessario. Non dovrà trattare
l’URL API come un collegamento permanente. Fonte:
[scadenza degli URL API FIC](https://developers.fattureincloud.it/blog/url-expiration/).

### Il servizio di spedizione deve essere riconoscibile e monitorabile

Non emerge un obbligo tecnico di spedire dal gestionale o dal sito.
FIC permette di programmare l’invio via API e di usare il proprio servizio
oppure un SMTP configurato. Sono personalizzabili destinatario, oggetto e
corpo; l’API prevede anche l’opzione PDF allegato. Fonte:
[guida API FIC alla creazione e spedizione](https://developers.fattureincloud.it/docs/guides/invoice-creation/).

Per il recapito conta l’autenticazione del dominio effettivamente usato:
Google raccomanda SPF, DKIM e DMARC, distinguendo i requisiti minimi per tutti
i mittenti da quelli per grandi volumi. Impostare soltanto il nome del
mittente non dimostra che l’autenticazione sia corretta. Fonte:
[linee guida Google per i mittenti](https://support.google.com/mail/answer/81126?hl=it).

### Invio, consegna e apertura non sono equivalenti

FIC espone l’evento `issued_documents.invoices.email_sent`, utilizzabile per
seguire la spedizione. L’accettazione della richiesta di invio e la notifica
di spedizione devono essere rappresentate separatamente nel plugin. Fonte:
[eventi webhook FIC](https://developers.fattureincloud.it/docs/webhooks/notification-types/).

Una conferma di consegna di un provider normalmente indica l’accettazione
da parte del server destinatario, non la presenza nella posta in arrivo né
la lettura. Il tracciamento delle aperture può inoltre produrre falsi positivi,
per esempio con le protezioni di Apple Mail. Fonti:
[significato della consegna](https://postmarkapp.com/developer/webhooks/delivery-webhook),
[limiti del tracciamento con Apple Mail](https://postmarkapp.com/support/article/1257-open-tracking-and-apple-mail).

FIC indica limiti di tracciamento quando il PDF è allegato; le informazioni
su apertura e download dipendono anche da licenza e impostazioni. La scelta
PDF o link non dovrebbe dipendere soltanto dalla possibilità di tracciare.
Fonti: [modalità di invio FIC](https://help.fattureincloud.it/help/articolo/317-invia-documento-via-email),
[monitoraggio email FIC](https://help.fattureincloud.it/help/articolo/121-traccia-mail-che-invii-tuoi-clienti).

### Le comunicazioni devono avere uno scopo chiaro

La guida Postmark segnala la confusione generata da fattura, ricevuta e
conferma inviate quasi contemporaneamente. Suggerisce informazioni utili
nel corpo, accesso al documento e un contatto di assistenza facilmente
raggiungibile. Fonte:
[best practice per ricevute e fatture](https://postmarkapp.com/guides/receipt-and-invoice-email-best-practices).

Per Inplayce Tools va rivisto il coordinamento tra messaggi PMPro e FIC,
evitando di aggiungere un’altra email senza valutarne le sovrapposizioni.
Accorpare i messaggi è una possibilità solo quando tempi e destinatari lo
consentono. La conferma dell’accesso al servizio non dovrebbe dipendere
dalla disponibilità del documento fiscale. Per un pagamento già verificato,
il messaggio della fattura dovrebbe chiarire che non occorre pagare di nuovo.

### La copia di cortesia va coordinata con la fatturazione elettronica

Quando è obbligatoria la fatturazione elettronica tramite SdI, l’email del
PDF non la sostituisce. La guida dell’Agenzia delle Entrate prevede, nei casi
indicati tra cui il consumatore finale, una copia informatica o analogica,
informando il cliente della disponibilità dell’originale nell’area riservata
dell’Agenzia. Fonte: [guida Agenzia delle Entrate, dicembre 2025, pubblicata da ANCE](https://ance.it/wp-content/uploads/allegati/La_Fattura_Elettronica.pdf),
pagine 4 e 7.

Prima della produzione va concordato con il commercialista il momento
appropriato per l’invio della copia definitiva e il comportamento in caso
di scarto o mancato recapito SdI. La semplice creazione del documento in FIC
non dimostra il completamento di questo percorso. I documenti `/TEST`
attuali restano distinti dal futuro flusso di produzione.

## Confronto delle alternative

| Soluzione | Vantaggio | Aspetto da gestire |
| --- | --- | --- |
| FIC con PDF allegato | Copia subito archiviabile e inoltrabile; spedizione legata al documento nel gestionale | Mittente, esiti disponibili, limiti degli allegati e versione inviata |
| FIC con link | Messaggio leggero e accesso gestito da FIC | Scadenza e recupero dell’accesso; eventuali modifiche al documento |
| Sito con PDF allegato | Controllo completo su messaggi e coordinamento con PMPro | Download del PDF, file temporanei, trasporto email, errori e reinvii |
| Sito con link all’area cliente | Storico integrato e download riservato | Realizzazione dell’area fatture, autorizzazione del cliente e rinnovo degli URL |

La preferenza provvisoria per **FIC con mittente aziendale e PDF allegato**
deriva dalla minore gestione documentale da aggiungere al plugin. Non è una
garanzia di recapito migliore rispetto a un servizio email usato dal sito.
Lo storico nell’area cliente è un miglioramento successivo, complementare
all’invio della copia.

## Requisiti proposti per il futuro sviluppo

- Usare il documento FIC già associato e verificato; nessuna nuova fattura
  durante un reinvio dell’email.
- Usare l’email di fatturazione salvata nell’ordine. Definire una procedura
  esplicita per indirizzi errati, variazioni e destinatari aggiuntivi.
- Applicare lo stesso criterio a primo acquisto e rinnovi, con contenuti
  adeguati all’evento e allo stato effettivo del pagamento.
- Separare lo stato del documento da quello dell’email. Mostrare soltanto
  esiti dimostrabili dal servizio scelto, senza equiparare spedizione e lettura.
- Registrare documento, azienda FIC, destinatario, data e tentativo di invio,
  con i riferimenti remoti disponibili e protezioni contro invii duplicati.
- Distinguere errori temporanei, rifiuti definitivi ed esiti incerti. Verificare
  un esito incerto prima di ripetere la richiesta; non attivare un secondo
  canale di invio alla cieca.
- Gestire un futuro cambio di account o configurazione FIC senza trasferire
  automaticamente vecchi documenti o invii alla nuova azienda.
- Definire un’abilitazione con decorrenza esplicita: l’attivazione delle email
  non deve spedire automaticamente tutte le fatture storiche o di test.

Questi requisiti sono proposte progettuali, non funzionalità già disponibili.

## Decisioni aperte e collaudo da riprendere

1. Confermare FIC oppure sito come responsabile della spedizione, e PDF,
   link o combinazione dei due come modalità di accesso.
2. Verificare sul piano FIC utilizzato permessi API, SMTP, mittente,
   personalizzazione e informazioni disponibili su invii ed errori.
3. Definire oggetto, testo, indirizzo di risposta e coordinamento con le
   email PMPro, considerando eventuali destinatari diversi.
4. Definire l’evento che autorizza l’invio in collaudo e in produzione,
   incluso il rapporto con gli stati SdI.
5. Provare su caselle dedicate PDF, resa su desktop e mobile, autenticazione
   del mittente, errori di destinatario e comportamento dei link scaduti.
6. Verificare il recupero di un invio fallito o incerto senza duplicare
   messaggi o documenti, anche dopo notifiche ripetute o cambio configurazione.
7. Valutare in una fase successiva lo storico fatture nell’area cliente.

Le funzionalità dei servizi e le indicazioni fiscali vanno ricontrollate
quando si riprenderà questa attività. Questo documento conserva l’analisi;
non abilita invii né modifica il comportamento del plugin.
