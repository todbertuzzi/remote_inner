# Collaudo 0.9.0 — prezzi netti e IVA italiana

Preparata localmente il 25 novembre 2026. Nessun aggiornamento del sito, acquisto,
addebito, documento o email reale effettuato durante lo sviluppo.

## Perimetro del primo incremento

Nuovi checkout italiani di privati e aziende/professionisti, PayPal Sandbox, EUR,
IVA al 22%, primo incasso positivo e rinnovi ordinari. Welcome gratuito è escluso.
I piani con prova, anche gratuita, o primo incasso differito richiedono uno sviluppo
distinto e vengono bloccati quando il nuovo calcolo è attivo.

VIES, automazione B2B UE, sezionali `/P` e `/R`, modalità Live, SdI e copie di
cortesia restano da implementare. Sono previsti nel piano complessivo; questo
incremento non li abilita. La scelta di un Paese estero porta all’assistenza
prima del pagamento, senza applicare automaticamente IVA italiana o IVA zero.

## Installazione e attivazione

1. Aggiornare il plugin completo alla 0.9.0 nell’ambiente di collaudo. È necessaria
   anche la nuova classe `includes/class-pmpro-fic-checkout-tax.php`.
2. Verificare il gateway **PayPal** dell’addon moderno, ambiente **Sandbox** e
   valuta **EUR**. I metodi di riferimento verificati sono PMPro 3.8.9 e addon
   PayPal 1.1.4: annotare le versioni realmente installate.
3. Verificare che i prezzi iniziali e ricorrenti dei piani siano **netti**. Se un
   piano contiene già un lordo, correggere il prezzo del piano di collaudo prima
   di attivare il nuovo calcolo. Non modificare in massa gli abbonamenti esistenti.
4. Controllare in PMPro che non sia già impostata l’imposta standard. Una tariffa
   non nulla impedisce l’attivazione e i nuovi checkout. Verificare anche altri
   plugin fiscali: un calcolo incompatibile blocca il pagamento.
5. In Fatture in Cloud Sync scegliere l’aliquota FIC **22%** per i documenti.
   L’aliquota non viene modificata automaticamente. Se occorre cambiarla, seguire
   le verifiche della configurazione/coda: il cambio può invalidare il contesto
   dell’automazione esistente e non migra i vecchi lavori.
6. In **Impostazioni → Prezzi netti e IVA al checkout**, selezionare **Abilita
   netto + IVA 22% sui nuovi checkout italiani Sandbox** e salvare. Le regole per
   piano che abilitano fatture e rinnovi restano un’impostazione distinta.
7. Svuotare la cache delle pagine e degli asset. Verificare che il checkout sia
   escluso dalla cache di pagina e che le nuove stringhe siano disponibili in Loco.

L’opzione è disattivata per impostazione predefinita. Installare il pacchetto non
la attiva e non richiede di risalvare credenziali o autorizzazioni già corrette.

## Prova acquisto e rinnovo

1. Usare un piano di collaudo da **100 euro netti iniziali e 100 euro netti a ogni
   rinnovo**, senza prova gratuita o differimento del primo incasso.
2. Nel checkout italiano verificare il riepilogo **100 + 22 = 122 euro**, sia
   iniziale sia ricorrente. Controllare una volta come privato e una come azienda;
   codice destinatario e PEC restano facoltativi per l’azienda italiana.
3. Completare il checkout Sandbox. In PayPal verificare importo iniziale e importo
   dei futuri rinnovi: **122 euro**. In PMPro verificare **subtotal 100**, **tax 22**,
   **total 122** sull’ordine iniziale.
4. Attendere il cron: un solo documento `/TEST`, imponibile 100, IVA 22, totale
   122, con la descrizione configurata per il piano e i dati del checkout.
5. Se abilitata la regola per i rinnovi, verificare l’autorizzazione automatica
   e attendere il rinnovo: nuovo ordine e nuovo incasso, un solo documento da 122.
   Il rinnovo reale nella nuova configurazione FIC resta una prova da completare.
6. Verificare anche un primo prezzo scontato: **50 + 11 = 61 euro** iniziali e
   **100 + 22 = 122 euro** ricorrenti. Applicare un codice sconto tramite il
   checkout e controllare che il riepilogo aggiornato preceda il pagamento.
7. Ripetere la notifica o il controllo dell’ordine: nessuna seconda fattura.

La copia fiscale aggiunge `tax` al metadato `_pmpro_fic_billing_snapshot` e conserva
regola `it_standard_22_v1`, aliquota, Paese, valuta e componenti iniziali/ricorrenti
in centesimi. Le copie precedenti senza questo campo mantengono il flusso storico.
Nei nuovi documenti vengono verificati anche imponibile e IVA, oltre al totale.

## Errori, Paesi e compatibilità

- Selezionare Irlanda + azienda, Francia + privato e Svizzera + privato: messaggio
  per l’assistenza, nessun avvio del pagamento; non vengono imposti i campi
  italiani ai clienti esteri nell’interfaccia JavaScript. Anche una richiesta
  costruita senza JavaScript viene rifiutata sul server. Il Paese selezionato
  resta visibile dopo un errore di invio.
- Tornare a Italia: ripristino dei campi obbligatori corretti per privato/azienda.
- Controllare Welcome: nessun modulo fiscale e nessuna imposta.
- Controllare un pagamento abbandonato: nessuna fattura; gli altri ordini continuano.
- Simulare in ambiente isolato un mancato salvataggio fiscale o un filtro che
  altera l’IVA: pagamento fermato prima della richiesta PayPal.
- Un’aliquota FIC diversa dal 22%, una ripartizione imponibile/IVA diversa o un
  rinnovo con importo diverso dalla copia fiscale bloccano la nuova fattura.
  Non correggere l’ordine pagato per forzare l’emissione: verificare la causa.
- Disattivare il nuovo calcolo: i checkout futuri tornano al comportamento
  precedente; ordini già salvati e rinnovi autorizzati conservano la regola. La
  disattivazione non annulla addebiti PayPal né sospende la coda di fatturazione.
- Non effettuare rollback a una versione che ignora la nuova regola mentre
  esistono checkout fiscali in corso. Per sospendere la fatturazione usare i
  comandi esistenti, tenendo distinti documenti e pagamenti.

## Verifiche locali

Esito del 25 novembre: **2.081 controlli PHP** nelle suite del plugin, **156
controlli browser** tra checkout e backend, sintassi valida in **31 file PHP** e
verifiche delle traduzioni superate. I test e le fixture restano nel repository;
il pacchetto installabile contiene solo plugin, risorse e guide.

`php plugins/fatture-in-cloud-sync/tests/checkout-tax.php`

`php plugins/fatture-in-cloud-sync/tests/renewals.php`

La suite fiscale usa i metodi upstream originali `getTaxForPrice()` e `process()`
nelle fixture, con persistenza WordPress, API e creazione piani simulate. La suite
rinnovi esegue il worker reale e verifica la copia dei nuovi importi, un importo
ricorrente diverso dall’iniziale, ritentativi e blocco di un rinnovo incoerente.

Anteprima e verifica browser:

`php plugins/fatture-in-cloud-sync/tests/checkout-tax.php --preview`

`node plugins/fatture-in-cloud-sync/tests/checkout-tax-browser.mjs`

Il browser richiede Chrome locale con CDP sulla porta 9222. Usa esclusivamente la
pagina PHP simulata in `artifacts/fic-checkout-0.9.0`, con dati fittizi; controlla
larghezze 320–1280 pixel, cambio tipo/Paese e visualizzazione senza JavaScript.
Le prove locali non sostituiscono WordPress/MySQL, addon installato, cache e
incasso/rinnovo Sandbox effettivi.

Riferimenti tecnici: [filtro fiscale PMPro](https://www.paidmembershipspro.com/hook/pmpro_tax/),
[gateway PayPal 1.1.4](https://github.com/strangerstudios/pmpro-paypal/blob/1.1.4/classes/class-pmprogateway-paypal.php),
[checkout PMPro 3.8.9](https://github.com/strangerstudios/paid-memberships-pro/blob/3.8.9/preheaders/checkout.php),
[aggiornamento codici sconto](https://github.com/strangerstudios/paid-memberships-pro/blob/3.8.9/includes/services.php).
