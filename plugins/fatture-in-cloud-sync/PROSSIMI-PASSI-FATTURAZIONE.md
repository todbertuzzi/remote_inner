# Prossimi passi per la fatturazione della piattaforma

Aggiornato il 26 novembre 2026. Stato: incremento locale 0.10.0 implementato per VIES/B2B UE e numerazioni `/P` e `/R`, da installare e collaudare. Restano le verifiche fiscali specifiche e il rinnovo nella nuova configurazione.

L’obiettivo è arrivare a fatture automatiche per acquisti e rinnovi pagati, con corretti importi al checkout, gestione dei clienti italiani ed esteri, trasmissione allo SdI e copie di cortesia. Questo documento raccoglie requisiti e attività; non attiva funzionalità né modifica la configurazione del plugin.

## Decisioni e informazioni raccolte

- La piattaforma consente acquisti sia come privato sia come azienda o professionista.
- L’abbonamento comprende contenuti formativi digitali e strumenti utilizzabili nell’attività professionale, tra cui mini giochi e tool carte. La qualifica fiscale dell’intero pacchetto va confermata; non dipende soltanto dalla professione dell’acquirente.
- Welcome è gratuito e non deve generare fatture. Per gli abbonamenti a pagamento il commercialista ha indicato una fattura per ogni acquisto o rinnovo.
- Prezzi confermati dall’utente: netto più IVA italiana al 22% per i casi italiani ordinari. Un’eventuale esenzione per formazione è un approfondimento futuro, non una regola attiva.
- Descrizione del servizio: usare le descrizioni per piano già previste nelle impostazioni del plugin, modificabili dal cliente amministratore. Non occorre ricavare nuovi testi dalla home page. Le modifiche varranno per i documenti futuri, senza riscrivere quelli già emessi.
- Numerazione richiesta: `/P` per i pagamenti iniziali e `/R` per i rinnovi. Le API FIC consentono di specificare il sezionale tramite `numeration`; la selezione automatica è implementata nella 0.10.0 mediante opzione separata, da collaudare sui due progressivi FIC. `/TEST` resta il valore predefinito e quello degli ordini e abbonamenti precedenti.
- Bollo: secondo quanto riferito dall’utente, la cliente indica che non è previsto. Registrare questa indicazione come requisito operativo di bollo zero, distinguendola dalla verifica dell’eventuale esenzione per le fatture estere non soggette, descritta sotto.
- Claudia vuole un processo ordinario automatico. Le verifiche umane iniziali vanno concordate con lei negli orari disponibili.
- Il perimetro della prima versione comprende anche l’automazione degli acquisti e rinnovi B2B di clienti stabiliti in altri Paesi UE, con posizione fiscale e uso professionale verificati. L’utente conferma verifica VIES e fattura senza IVA italiana con dicitura «articolo 7»: per questa casistica il riferimento specifico previsto è l’art. 7-ter, con inversione contabile. I privati UE e i clienti extra UE restano eccezioni da gestire manualmente finché non vengono abilitate regole specifiche.
- Sono stati segnalati un cliente privato in Svizzera e un cliente con partita IVA in Irlanda. L’utente conferma che l’impresa venditrice è attualmente sotto la soglia mondiale rilevante di 100.000 CHF annui per l’assoggettamento IVA svizzero.
- Claudia ha chiesto una copia via email delle fatture estere. Confermare se debba riceverla lei, il commercialista o entrambi, oltre alla copia destinata all’acquirente.

## Stato tecnico e verifiche ancora necessarie

Il codice locale **0.10.0** estende la 0.9.0 con un’opzione separata per B2B UE: verifica VIES del venditore italiano e dell’acquirente, confronto dei dati dell’intestatario, dichiarazione di uso professionale e stabilimento, riepilogo senza IVA italiana da confermare prima del pagamento. Sono salvati regola art. 7-ter, natura `N2.1`, evidenze VIES e componenti fiscali. I casi negativi, non verificabili e le altre casistiche estere restano assistiti. Guida: [COLLAUDO-0.10.0.md](COLLAUDO-0.10.0.md).

Il documento FIC resta non elettronico (`e_invoice = false`) e con bollo zero secondo il requisito ricevuto. Il B2B UE richiede un’aliquota FIC distinta allo 0% con natura `N2.1`, controllata anche tramite API; Paese e partita IVA esteri, destinatario `XXXXXXX` e causale art. 7-ter sono trasferiti al documento. La descrizione commerciale del piano resta separata dalla causale fiscale. Il totale dell’ordine continua a essere verificato al centesimo con il preflight FIC.

L’opzione **Numerazione nuovi acquisti e rinnovi** può selezionare `/P` e `/R`. La scelta viene fissata nel nuovo checkout, ereditata dal rinnovo autorizzato e conservata nei tentativi/ripristini. I progressivi sono assegnati da FIC; una risposta con sezionale diverso viene segnalata senza ricreare il documento. Nessuna migrazione automatica dei precedenti `/TEST`.

I nuovi abbonamenti B2B UE autorizzati programmano un ricontrollo VIES ogni 12 ore. Per il collaudo si richiede evidenza positiva nelle 24 ore precedenti l’incasso verificato; l’evidenza viene conservata nella copia del rinnovo. Questi intervalli sono una scelta tecnica di prova, da validare prima della produzione. Il pannello mostra lo stato e consente un ricontrollo manuale. **Il monitor non sospende gli addebiti PayPal**: ritardi del cron, esiti negativi o dati non confermabili richiedono intervento prima dell’addebito. Un rinnovo senza evidenza idonea viene indirizzato alla gestione assistita, senza riqualificarlo automaticamente come privato o applicare il 22% dopo l’incasso. Un webhook tardivo può richiedere gestione assistita se l’ultima evidenza disponibile è successiva all’incasso.

Le opzioni restano disattivate dopo il semplice aggiornamento. Il perimetro eseguibile è PayPal Sandbox, EUR, acquisti iniziali con incasso immediato e rinnovi già autorizzati. Live, SdI, copie di cortesia e sospensione/ripresa degli addebiti in base all’esito VIES restano successivi. Sono presenti test locali; l’installazione remota e i progressivi effettivi FIC non sono stati verificati in questa sessione.

Riferimenti locali: [dati fiscali e checkout](includes/class-pmpro-fic-billing.php), [preparazione dei documenti](includes/class-pmpro-fic-orders.php), [guida del plugin](README.md).

Nel nuovo account FIC l’utente ha confermato la creazione di un documento associato a un nuovo acquisto pagato. Il 25 novembre l’utente conferma che il rinnovo nella nuova configurazione non è ancora stato verificato.

I vecchi lavori che mostrano «Il lavoro appartiene a una configurazione diversa» richiedono una gestione separata. Le vecchie autorizzazioni dei rinnovi non vengono migrate automaticamente cambiando account o configurazione. L’ordine #395 in attesa non dimostra un blocco generale della coda; il checkout abbandonato resta un’ipotesi, non una causa definitivamente accertata.

## Matrice fiscale da confermare

La matrice presuppone un venditore italiano in regime IVA ordinario e un abbonamento qualificato come servizio elettronico. Non si estende automaticamente a lezioni dal vivo, prestazioni individuali o giochi da tavolo fisici.

| Cliente | Trattamento IVA di riferimento | Documenti e controlli |
| --- | --- | --- |
| Italia, azienda o professionista | 22% attualmente | Fattura via SdI; partita IVA e dati fiscali. Codice destinatario o PEC facoltativi. |
| Italia, privato | 22% attualmente | Per servizi elettronici, fattura su richiesta tempestiva o volontaria; se non emessa, gestione dei corrispettivi. |
| Altro Paese UE, acquisto professionale verificato | Non soggetta a IVA italiana, art. 7-ter; inversione contabile | Verifica VIES e uso professionale; fattura, trasmissione dati allo SdI, Intrastat ove dovuto. |
| Altro Paese UE, privato | IVA italiana entro le condizioni della soglia UE; altrimenti IVA del Paese del cliente | Regime OSS o identificazione locale quando si applica l’IVA a destinazione; obblighi documentali secondo il regime adottato. |
| Extra UE, acquisto professionale verificato | Non soggetta a IVA italiana, art. 7-ter | Prova dello status economico; fattura e codice `XXXXXXX`; eventuali obblighi locali da verificare. |
| Extra UE, privato | Non soggetta a IVA italiana, art. 7-octies; eventuale imposta locale | Esonero italiano dalla fattura nei casi ammessi, con verifica degli obblighi nel Paese del cliente. |

Riferimenti: Camera di commercio di Torino, [servizi elettronici B2B](https://www.to.camcom.it/book/export/html/8789) e [guida ai servizi elettronici B2C, sezione 4.2](https://www.to.camcom.it/book/export/html/8770).

### Condizioni da rendere esplicite

- **Soglia UE:** 10.000 euro complessivi, al netto IVA, nell’anno corrente e precedente, per servizi elettronici B2C transfrontalieri e vendite intracomunitarie a distanza di beni. L’applicazione dell’IVA italiana richiede, tra l’altro, lo stabilimento in un solo Stato membro e l’assenza di opzione per la tassazione a destinazione. Non è una soglia per singolo Paese e non coincide con quella svizzera. Verificare vendite dell’impresa anche fuori dalla piattaforma. [Revenue](https://www.revenue.ie/en/vat/vat-on-services/electronic-services/vat-and-electronically-supplied-services/index.aspx)
- **Svizzera B2C:** con servizio elettronico e impresa sotto la soglia mondiale rilevante dichiarata, l’ipotesi è assenza di IVA italiana e di IVA svizzera, salvo registrazione volontaria o condizioni diverse. Riesaminare la posizione se cambia il fatturato; non estendere questa conclusione agli altri Paesi extra UE. [AFC, esempi](https://www.estv.admin.ch/en/questions-answers-vat), [assoggettamento delle imprese estere](https://www.estv.admin.ch/en/vat-liability-foreign-companies)
- **Esenzione formativa:** non attivare l’art. 10, n. 20 soltanto perché il piano contiene corsi o il cliente è un insegnante. Confermare requisiti e perimetro dell’eventuale agevolazione per l’offerta concreta. [Agenzia delle Entrate, requisiti dell’esenzione](https://def.finanze.it/DocTribFrontend/getPrassiDetail.do?id=%7BC9BDCDFA-7879-4C37-B003-F37FEA5BBC8F%7D)
- **Bollo:** l’utente riferisce l’indicazione della cliente «non previsto»; il requisito operativo richiesto è bollo zero. La guida camerale, ricontrollata il 25 novembre, indica però 2 euro per i servizi B2B UE non soggetti ex art. 7-ter oltre 77,47 euro. Prima di applicare l’esclusione in produzione a queste fatture, chiarire con il commercialista il motivo dell’esenzione nel caso concreto. Non equiparare l’assenza di addebito al cliente all’assenza dell’obbligo. [Guida camerale B2B](https://www.to.camcom.it/43-vendita-di-prodotti-digitali-consumatori-finali)
- **Fattura volontaria:** mantenere come proposta operativa una fattura per ogni acquisto o rinnovo pagato, coerentemente con l’indicazione del commercialista. L’esonero B2C non comporta automaticamente la soppressione delle fatture. Un passaggio alla sola fattura su richiesta richiederebbe un flusso distinto per richiesta, rinnovi e corrispettivi.

## Ordine delle attività

Per la prima versione operativa, l’indirizzo concordato è: Welcome escluso, una fattura per ogni acquisto o rinnovo pagato, automazione dei casi italiani regolari al 22% e dei casi B2B di altri Paesi UE verificati senza IVA italiana ex art. 7-ter. Le altre casistiche restano a gestione manuale; la matrice estesa è il riferimento per gli sviluppi successivi. Le eccezioni che incidono sul prezzo devono essere risolte prima dell’addebito.

### 1 Confermare le regole con il commercialista

Preparare un’unica scheda da validare contenente:

- Qualificazione dell’abbonamento; per i testi usare le descrizioni per piano già configurabili nel plugin, come confermato dall’utente.
- Matrice IVA, gestione VIES e trattamento dei clienti UE con verifica negativa o temporaneamente indisponibile.
- Soglia UE e opzioni OSS già eventualmente esercitate dall’impresa.
- Caso svizzero, altri Paesi ammessi e trattamento dei casi ancora non classificati.
- Verifica specifica dell’esclusione del bollo indicata dalla cliente per i casi esteri non soggetti; dati fiscali necessari per ciascun tipo di cliente. La numerazione richiesta è `/P` per pagamenti iniziali e `/R` per rinnovi.
- Data fiscale del documento: chiarire cosa significhi «data dell’ordine» quando checkout, incasso e creazione della fattura avvengono in giorni diversi, oppure durante un recupero tardivo.
- Conferma della fattura per ogni pagamento e modalità di gestione di rimborsi, annullamenti e note di credito.

**Risultato atteso:** regole esplicite per le casistiche abilitate, comprese le eccezioni, da usare come specifica per checkout e fatturazione.

### 2 Completare il collaudo della configurazione corrente

- Verificare un nuovo acquisto pagato e il suo successivo rinnovo, con corrispondenza tra PMPro, incasso PayPal e documento FIC.
- Verificare che il pagamento non completato non produca una fattura né impedisca l’elaborazione degli altri ordini.
- Inventariare vecchi lavori e autorizzazioni legati alla precedente configurazione; definire recupero o archiviazione con tracciabilità.
- Conservare associazioni ai documenti e protezioni contro duplicati durante qualsiasi recupero. Non riassegnare indiscriminatamente vecchi lavori al nuovo account.

**Risultato atteso:** un ciclo acquisto e rinnovo verificato nella configurazione corrente e una destinazione definita per i lavori storici.

### 3 Allineare checkout e calcolo degli importi

- Calcolare il trattamento fiscale prima del pagamento, in base a piano, Paese e tipo di acquisto.
- Estendere il campo obbligatorio **Paese di fatturazione** già presente, attualmente limitato a Italia, con un elenco di Paesi e codici ISO coerenti (per esempio IT, IE, CH). Il dato indica il Paese dell’intestatario, non la cittadinanza; conservarlo nel profilo, nella copia fiscale dell’ordine e nei dati trasmessi a FIC.
- Usare Paese e scelta **Privato / Azienda o professionista** per individuare la casistica fiscale. Il solo Paese non basta: le regole possono richiedere verifica VIES, soglie, opzioni fiscali ed evidenze della localizzazione.
- Nella prima versione, instradare i casi italiani ordinari al 22% e i casi B2B di altri Paesi UE verificati al trattamento non soggetto ex art. 7-ter. Privati UE, extra UE e casi non classificabili richiedono verifica manuale prima del pagamento. Definire il percorso di acquisto assistito e il messaggio al cliente: la sola selezione di un Paese estero non deve applicare automaticamente né il 22% né IVA zero.
- Validare il Paese e ricalcolare il totale anche sul server, senza affidarsi soltanto al browser. Alla modifica del Paese o del tipo cliente, aggiornare i campi richiesti e il riepilogo prima della conferma di pagamento.
- Rendere coerenti prezzo netto, imposta, totale mostrato, addebito PayPal e fattura, con bollo zero secondo l’indicazione ricevuta e verifica fiscale dell’esclusione nei casi esteri. Esempio per l’aliquota italiana concordata: 100 euro netti + 22 euro IVA = 122 euro sia al checkout sia nell’addebito e in fattura. Controllare prima le impostazioni fiscali PMPro esistenti per evitare di applicare due volte l’IVA. Non correggere soltanto la fattura dopo avere incassato un importo diverso.
- Estendere indirizzi e identificativi fiscali all’estero senza imporre CAP, provincia, codice fiscale o partita IVA nel formato italiano.
- Registrare esito e data della verifica VIES, prova dell’uso professionale quando necessaria ed evidenze appropriate della localizzazione del consumatore.
- Conservare per ogni ordine i dati e la regola fiscale applicata. Definire come aggiornare i rinnovi futuri quando cambiano Paese, status o aliquota, senza riscrivere il passato.
- Mantenere codice destinatario e PEC facoltativi per le aziende italiane, spiegando il recapito alternativo nell’area riservata.

**Risultato atteso:** ogni caso abilitato produce un totale verificabile prima dell’addebito e riproducibile nel documento.

### Automazione B2B negli altri Paesi UE

Il percorso automatico riguarda acquisti effettuati come azienda o professionista da un soggetto stabilito in un altro Paese UE e destinati alla sua attività economica. Prima dell’attivazione, verificare anche l’iscrizione VIES dell’impresa italiana venditrice. Il trattamento di riferimento è «Operazione non soggetta a IVA italiana ai sensi dell’art. 7-ter del DPR 633/1972 — inversione contabile», con natura `N2.1` e codice destinatario `XXXXXXX`. Non utilizzare una generica aliquota zero priva di causale. [Guida camerale B2B](https://www.to.camcom.it/book/export/html/8789)

Requisiti del percorso UE (implementazione Sandbox disponibile nella 0.10.0; completamento produttivo e collaudo ancora necessari):

- Raccogliere Paese, ragione sociale, indirizzo, identificativo IVA estero e dichiarazione di acquisto per l’attività professionale; gestire formati nazionali e prefissi IVA senza imporre le 11 cifre italiane.
- Verificare VIES sul server prima di confermare il totale e avviare il pagamento. Conservare numero verificato, data, esito, riferimento della verifica se disponibile ed evidenze dell’associazione all’intestatario. Se i dati restituiti non permettono di risolvere una discordanza, prevedere verifica manuale.
- Distinguere numero valido, esito negativo e indisponibilità tecnica. Un esito negativo può dipendere anche dalla mancata attivazione intracomunitaria; un errore tecnico non significa partita IVA inesistente. Prevedere un ritentativo e poi assistenza, senza concedere automaticamente il trattamento senza IVA né convertire il cliente in privato. [Commissione europea, verifica VIES](https://europa.eu/youreurope/business/finance-and-tax/vat/check-vat-number-vies/index_en.htm)
- In caso di cambio Paese, intestatario o partita IVA, rieseguire i controlli prima del pagamento. Associare all’ordine la versione dei dati e della regola utilizzati per il totale approvato.
- Dopo la conferma dell’incasso, creare una sola fattura con la causale appropriata. Il requisito ricevuto è bollo zero; completare la verifica specifica dell’esclusione prima della produzione, come indicato nella scheda fiscale.
- Definire con il commercialista durata di validità delle verifiche e ricontrolli per i rinnovi. Programmare la rivalutazione prima dei futuri addebiti e stabilire il percorso di eccezione quando i requisiti cambiano: mettere in attesa una fattura non ferma da solo il pagamento ricorrente PayPal. Non modificare automaticamente gli addebiti senza un flusso esplicito e collaudato.
- Prevedere copia di cortesia al cliente estero secondo il flusso email scelto e dati consultabili o esportabili per il commercialista ai fini degli adempimenti Intrastat ove dovuti. L’automazione della fattura non comprende automaticamente l’invio di dichiarazioni Intrastat.

**Risultato atteso:** primo acquisto e rinnovo B2B UE regolari elaborati automaticamente, con verifica tracciata, incasso coerente e documento non duplicato. Restano manuali le eccezioni fiscali o anagrafiche.

### 4 Introdurre la fatturazione elettronica

- Sostituire le impostazioni di collaudo con data, numerazione, natura IVA, bollo e dati cliente appropriati.
- Usare `/P` per il pagamento iniziale e `/R` per il rinnovo, selezionandoli dalla provenienza verificata dell’ordine; il codice già distingue le copie fiscali con `origin = renewal`. Non dedurre il rinnovo dal solo fatto che l’utente abbia ordini precedenti. Salvare il sezionale scelto con il tentativo di creazione e conservarlo durante ritentativi e recuperi. Le API espongono `numeration` e assegnano automaticamente `number` se omesso: lasciare il progressivo a FIC e verificare sul conto di prova la progressione dei due sezionali, anche con lavorazioni concorrenti. [Guida API FIC](https://developers.fattureincloud.it/docs/guides/invoice-creation/)
- Riutilizzare le descrizioni per piano esistenti. Tenere separata la causale fiscale B2B UE dalla descrizione commerciale modificabile, così che una modifica al testo del piano non elimini la dicitura prevista per il trattamento IVA.
- Gestire `0000000` per clienti italiani senza codice e `XXXXXXX` per clienti esteri; valorizzare la PEC quando presente. Lo SdI dà precedenza all’indirizzo telematico registrato dall’acquirente presso l’Agenzia. [Guida FIC](https://www.fattureincloud.it/guida-fatturazione-elettronica/compilazione-fattura-elettronica/)
- Distinguere creazione del documento, verifica XML, invio allo SdI, accettazione, scarto e mancato recapito. «Documento associato» non equivale a «fattura trasmessa».
- Gestire ritentativi e risposte incerte senza generare nuovi documenti per lo stesso pagamento.
- Definire segnalazioni, responsabilità e azioni per dati mancanti, incasso non verificabile, scarto e mancata consegna.
- Conservare una sospensione tecnica della fatturazione separata da stato dell’abbonamento e addebiti PayPal.

**Risultato atteso:** stato fiscale del documento comprensibile e gestione delle anomalie senza verifiche manuali su ogni fattura ordinaria.

### 5 Collaudare su Fatture in Cloud

Le indicazioni FIC consultate prevedono un account ordinario con azienda di prova; non un sandbox API separato. Verificare con il supporto disponibilità ed eventuale estensione del periodo di prova. `/TEST` è una numerazione e non impedisce, da sola, effetti reali sull’account. [Account per sviluppatori](https://developers.fattureincloud.it/docs/developer-account/)

Per la fatturazione elettronica, verificare piano e attivazione del servizio: anche la chiamata di invio con `dry_run` richiede le condizioni previste da FIC. Il `dry_run` verifica il documento senza trasmetterlo allo SdI e non sostituisce il collaudo delle ricevute reali. [Attivazione API](https://developers.fattureincloud.it/docs/basics/activation/), [gestione fattura elettronica](https://developers.fattureincloud.it/docs/guides/e-invoice-management/)

Concordare con Claudia e il commercialista gli eventuali pochi test reali e la loro gestione contabile. La richiesta di limitarsi a due o tre documenti è un obiettivo di collaudo, non un’autorizzazione a emettere documenti fittizi o note di credito automatiche.

### 6 Aggiungere le copie di cortesia

Riprendere l’[analisi email già salvata](ANALISI-EMAIL-COPIA-CORTESIA.md). Restano da scegliere mittente FIC o sito, PDF o link, momento di invio e destinatari delle copie estere.

Prevedere un solo invio per l’evento previsto, ritentativi tracciati e coordinamento con le email PMPro. Gestire la comunicazione al cliente quando l’originale è disponibile soltanto nell’area riservata dell’Agenzia. Nessuna email viene attivata con questo documento.

### 7 Affrontare separatamente le rate

Il commercialista ha indicato una fattura iniziale per l’intero importo con scadenze e, in caso di mancati incassi, una possibile nota di credito per la differenza. Confermare condizioni contrattuali e fiscali prima dello sviluppo: un rinnovo periodico non coincide con una rata di un acquisto già fatturato.

Occorre un modello con fattura unica, scadenze, incassi parziali e riconciliazione; non riutilizzare la regola «una fattura per ogni rinnovo» né emettere note di credito automaticamente per il solo fallimento di un pagamento.

## Criteri per il passaggio in produzione

- Regole fiscali delle casistiche abilitate confermate, compresi bollo e data del documento.
- Acquisto, rinnovo, mancato pagamento e ritentativo verificati senza duplicati.
- Totali identici tra checkout, PayPal e FIC, con verifica delle componenti fiscali.
- Prove per Italia B2B con codice, con sola PEC e senza entrambi; Italia B2C; Irlanda B2B con acquisto e rinnovo automatici. Verificare l’instradamento manuale di privati UE e clienti extra UE, incluso il privato svizzero.
- Per il B2B UE: verifiche VIES positiva, negativa, indisponibile e con dati discordanti; modifica della partita IVA dopo una verifica; ricontrollo per rinnovo; totale, causale art. 7-ter, natura `N2.1`, destinatario `XXXXXXX` ed eventuale bollo coerenti.
- Verifica del cambio Paese durante il checkout, persistenza dopo errori del modulo, corrispondenza tra Paese dell’ordine e documento FIC, rifiuto di codici Paese non validi e instradamento delle eccezioni prima dell’addebito.
- Gestione verificata di VIES indisponibile, dati incompleti, cambio configurazione, errore API, scarto SdI e mancato recapito.
- Ambiente, numerazione, credenziali, gestione dei lavori storici e procedura di sospensione chiaramente identificati; verificare `/P` sul primo pagamento e `/R` sul rinnovo, progressivi corretti e conservazione del sezionale nei recuperi.
- Collaudo finale concordato con Claudia e commercialista; attivazione delle copie di cortesia dopo la scelta del relativo flusso.

Il prossimo passo concreto è installare e collaudare la 0.10.0 secondo [la guida dedicata](COLLAUDO-0.10.0.md), verificando acquisto e rinnovo con `/P` e `/R`. In parallelo completare la scheda fiscale, inclusi bollo e validità dei controlli VIES, e definire la gestione delle eccezioni prima degli addebiti. Lo sviluppo locale non equivale al completamento del collaudo o all’abilitazione Live.
