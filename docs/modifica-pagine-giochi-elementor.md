# Area editoriale dei giochi con Elementor

Aggiornamento locale del 26 novembre 2026. Da pubblicare e verificare con WordPress/Elementor sul sito.

## Come modificare un gioco

1. Aprire **WordPress → Giochi → Tutti i giochi** e scegliere il gioco, per esempio *Dadi Storytelling*.
2. Usare **Modifica con Elementor** per aggiungere testi, immagini, video esplicativi e istruzioni nell’area editoriale. Il tema abilita il supporto Elementor per `gioco`, senza riscrivere le impostazioni salvate del plugin. Restano necessari i permessi di modifica del contenuto e quelli previsti dai ruoli Elementor.
3. Salvare/pubblicare e aprire il permalink del gioco per controllare il risultato. In Elementor viene mostrato un segnaposto al posto di Unity: la modifica non crea sessioni di gioco e funziona anche su una bozza priva di build.

L’ordine della pagina è **titolo → area editoriale → gioco Unity**. Il titolo continua a provenire da `titolo_gioco`, oppure dal titolo WordPress se il campo è vuoto. Non serve ripeterlo con un altro H1 nell’area editoriale.

Ogni gioco ha i propri contenuti. È utilizzabile anche l’editor WordPress standard. L’integrazione non richiede funzionalità Elementor Pro; i singoli widget dipendono dalla versione installata.

Quando l’area editoriale è assente viene mostrata `descrizione_gioco`, come prima. Se è presente, sostituisce la descrizione senza cancellarla. Un layout Elementor con sole immagini o video conta come contenuto; eliminando tutti gli elementi torna la descrizione originale. Eventuali contenuti WordPress già salvati e prima non mostrati diventeranno visibili: controllarli prima della pubblicazione. La lettura REST anonima dei due giochi indicati, effettuata il 26 novembre, restituisce attualmente contenuto vuoto per entrambi (ID 1554 e 1551); questo non certifica eventuali bozze o dati Elementor non pubblicati.

## Parti gestite dal sistema

- Unity resta sotto l’area editoriale; build, altezza del player e collegamento alla sessione sono gestiti dal template. `unity_build_url` continua a indicare la build.
- Accesso alla pagina pubblicata, anteprime personali, invitati, revoche e scadenze seguono i controlli esistenti. Solo chi può modificare quello specifico gioco può aprire l’anteprima editoriale senza una sessione di gioco.
- Anche selezionando Canvas/Full Width, le schede gioco mantengono `single-gioco.php`, così non vengono sostituiti i controlli e il player. Header/footer e titolo restano fuori dall’area modificabile.
- Contenuto ed estratto non vengono esposti nella risposta REST del catalogo ai lettori; gli editor autorizzati continuano a riceverli per la modifica. Gli estratti pubblici e il corpo dei feed dei giochi non pubblicano il testo editoriale. Titolo e ID restano disponibili. Questa modifica non rende privati gli URL dei file caricati nella libreria media.

Non inserire un secondo iframe Unity o credenziali di sessione dentro Elementor. Per provare il gioco usare il permalink normale dopo aver salvato.

## File da pubblicare

Aggiornare insieme questi file dentro `wp-content/themes/hello-theme-child-master/`, mantenendo gli altri file del tema:

- `functions.php`
- `single-gioco.php`
- `inc/game-editorial.php` (nuovo; creare la cartella `inc`)
- `style.css`
- `languages/hello-elementor-child.pot` e `languages/frontend-js.php`, coerenti con la preparazione multilingua già presente nel codice locale.

Il pacchetto `artifacts/giochi-elementor-editoriale.zip` contiene questi file e questa guida. È un aggiornamento parziale da estrarre e copiare nel tema esistente, **non un tema completo da installare dalla schermata Aspetto**. Contiene le versioni locali dei file, comprese le modifiche precedenti già presenti nel workspace. Conservare il backup del tema e pubblicare i file come un unico aggiornamento.

Non sono stati modificati contenuti, impostazioni o file sul server in questa sessione. Nessuna modifica alle build Unity o ai plugin è richiesta da questo incremento; servono i plugin di accesso e inviti già previsti dalla configurazione corrente. Svuotare la cache degli asset; le pagine di gioco restano escluse dalla cache.

## Collaudo sul sito

1. Aprire i due giochi senza contenuti editoriali e verificare la descrizione attuale e l’avvio Unity.
2. Aggiungere in Elementor un testo e un’immagine a un gioco: devono apparire sopra Unity, senza duplicare la descrizione o cambiare l’altro gioco.
3. Verificare un layout con sola immagine; eliminare tutti gli elementi e verificare il ritorno della descrizione.
4. Aprire una bozza vuota in Elementor, anche senza build: area modificabile presente, segnaposto Unity, nessuna sessione o email generata.
5. Provare amministratore, abbonato ammesso, abbonato non ammesso, visitatore anonimo e invitato senza abbonamento. Verificare anche invito revocato e scaduto. I casi negati non devono ricevere contenuto editoriale o player.
6. Verificare desktop e telefono con i widget scelti, il caricamento degli stili e il ritorno al gioco dal link dell’invito. Non applicare ulteriori restrizioni PMPro al contenuto che impediscano la visualizzazione agli invitati autorizzati.

Verifiche locali: `php plugins/innerplay-inviti-manager/tests/admin-game-preview.php` (template reale, accessi e sostituti WordPress/Elementor) e `php plugins/innerplay-inviti-manager/tests/game-preview-invites.php` (esclusione delle anteprime dagli inviti su SQLite). Non sostituiscono il collaudo con l’editor Elementor effettivamente installato.

Riferimenti: [area contenuto Elementor](https://elementor.com/help/the-content-area-was-not-found-error/), [sorgente dell’anteprima](https://github.com/elementor/elementor/blob/main/includes/preview.php), [rendering tramite the_content](https://github.com/elementor/elementor/blob/main/includes/frontend.php).
