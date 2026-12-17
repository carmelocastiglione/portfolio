# Portfolio fotografico di f0rex

Applicazione Laravel con Livewire e PostgreSQL. Questa guida descrive il setup locale con PowerShell.

## Prerequisiti

- Git e Docker Desktop con Docker Compose.
- PHP 8.5 con le estensioni `pdo_pgsql`, `gd` ed `exif` abilitate e Composer.
- Node.js della serie 22 dalla versione 22.18, oppure della serie 24 dalla versione 24.11, e npm.

Verifica che Docker Desktop sia avviato e che la porta locale 5432 sia disponibile.

Per consentire JPEG fino a 50 MB, configura nel `php.ini` usato dal server web almeno `upload_max_filesize=64M` e `post_max_size=128M`, quindi riavvia il server PHP. Verifica anche eventuali limiti del proxy web: la validazione Laravel non può superare i limiti del server.

## Installazione

### 1. Clona il repository

Sostituisci `URL_DEL_REPOSITORY` con l'indirizzo del repository dopo averlo pubblicato:

```powershell
git clone "URL_DEL_REPOSITORY" portfolio
Set-Location portfolio
```

### 2. Configura l'ambiente

Crea `.env` solo se non esiste già:

```powershell
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
```

Nel file `.env` sostituisci la configurazione SQLite con:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=portfolio
DB_USERNAME=postgres
DB_PASSWORD=<PASSWORD_DI_POSTGRES>
```

Sostituisci il segnaposto della password con il valore `POSTGRES_PASSWORD` definito in `compose.yaml`. Queste credenziali sono destinate esclusivamente allo sviluppo locale: non usare credenziali reali o di produzione in file condivisi.

### 3. Installa le dipendenze

```powershell
composer install
npm ci
```

Su una nuova installazione, genera la chiave dell'applicazione:

```powershell
php artisan key:generate
```

Non rigenerare la chiave di un'installazione esistente: i dati cifrati con la chiave precedente potrebbero diventare illeggibili.

### 4. Avvia PostgreSQL

```powershell
docker compose up -d
docker compose ps
```

Attendi che il servizio `postgres` risulti `healthy`. Al primo avvio con un volume vuoto vengono creati i database `portfolio` e `portfolio_test`.

Il database usa un volume persistente: fermare o riavviare il container non cancella i dati. Eliminando il volume si perdono invece entrambi i database. La porta 5432 è esposta su tutte le interfacce: usa questa configurazione solo in un ambiente locale fidato.

### 5. Esegui le migration

```powershell
php artisan migrate
```

Il comando usa la connessione configurata nel `.env`, cioè `portfolio`. Per verificare lo stato:

```powershell
php artisan migrate:status
```

### 6. Crea l'utente

La registrazione pubblica è disabilitata. Per creare l'utente locale, esegui:

```powershell
php artisan user:create
```

Il comando interattivo chiede nome, email, password e conferma; la password non viene mostrata mentre la digiti. Usa una password robusta. Il comando crea l'utente soltanto nel database dell'ambiente a cui è collegato.

Il seeder predefinito non crea l'utente di test in produzione. Negli altri ambienti lo crea con credenziali note: non usarlo su ambienti accessibili pubblicamente.

L'accesso avviene con email e password. Passkey, registrazione pubblica, autenticazione a due fattori, verifica email e recupero password via email sono disabilitati.

## Avvio quotidiano

Avvia il database, se necessario, e poi i processi di sviluppo:

```powershell
docker compose up -d
composer run dev
```

Il comando avvia Laravel, il worker della coda e Vite. Con la configurazione predefinita, apri `http://localhost:8000` e accedi dalla pagina di login. Le pagine dell'area riservata usano il prefisso `/admin`. Usa `Ctrl+C` per fermare i processi di sviluppo.

Nell'area riservata, **Categorie** permette di creare, modificare, ordinare ed eliminare categorie. Non è possibile eliminare una categoria che contiene raccolte. Le categorie sono visibili nello stesso ordine nella gestione, nel menu laterale e nella navigazione pubblica; le nuove categorie vengono aggiunte in fondo.

Ogni categoria ha una propria pagina **Raccolte**, accessibile dal menu amministrativo o dalla pagina **Categorie**. Da lì puoi creare e modificare raccolte, ordinarle, pubblicarle o riportarle in bozza ed eliminarle previa conferma. Le raccolte appartengono alla categoria in cui vengono create e non possono essere spostate. Le nuove raccolte compaiono in cima alla categoria; puoi modificare l'ordine con i pulsanti **Su** e **Giù**. Ogni categoria pubblica mostra le sue raccolte pubblicate nello stesso ordine. L'ordinamento può anche influire sulle raccolte mostrate nella home. Il pulsante **Anteprima** apre la pagina della raccolta in una nuova scheda, anche quando è in bozza; l'anteprima e le sue fotografie richiedono l'accesso. Da **Fotografie** puoi trascinare o selezionare più JPEG, ordinare le foto ed eliminarle. I file vengono caricati uno alla volta; la coda indica avanzamento ed eventuali errori. Tieni aperta la pagina fino al termine. L'eliminazione di una raccolta elimina anche le sue fotografie. Da **Fotografie** puoi scegliere la copertina della raccolta. Se non scegli una copertina, se la rimuovi o se elimini la foto scelta, viene usata la prima fotografia ordinata. La home mostra otto spazi per le foto scelte con **Evidenzia** nella pagina delle fotografie. Puoi selezionare fino a otto foto, anche da raccolte diverse; quelle delle raccolte in bozza occupano uno spazio ma restano nascoste finché non vengono pubblicate. Le anteprime sono ritagliate solo visivamente nel formato verticale; cliccandole si apre una galleria con la foto intera e le frecce di navigazione.

Se l'eliminazione dei file di una fotografia o di una raccolta non si completa, gli elementi interessati restano nascosti e compaiono nella sezione **Eliminazioni in sospeso** della rispettiva pagina amministrativa. Usa **Riprova** dopo aver risolto il problema di archiviazione; la pulizia non viene ripetuta automaticamente. Mantieni configurato il disco usato al momento dell'eliminazione finché non sono completati tutti i tentativi. Una categoria con raccolte in sospeso non può essere eliminata e i loro slug restano occupati.

Se un caricamento si interrompe e la pulizia dei file non riesce, la fotografia resta nascosta nella sezione **Caricamenti incompleti** della raccolta. Usa **Completa pulizia** e, se vuoi ancora aggiungere la fotografia, seleziona nuovamente il file. Se il caricamento è stato interrotto senza segnalare un errore, attendi almeno 10 minuti prima di completare la pulizia o eliminare la raccolta. Non viene eseguito alcun nuovo tentativo automatico: il disco usato per il caricamento deve restare configurato fino al completamento della pulizia. L'eliminazione della raccolta elimina anche i file dei caricamenti incompleti.

Gli indirizzi pubblici seguono il formato `/categories/{slug-categoria}`, `/categories/{slug-categoria}/{slug-raccolta}` e `/categories/{slug-categoria}/{slug-raccolta}/photo/{id}`. Alla creazione viene suggerito uno slug modificabile, composto da lettere minuscole, numeri e trattini singoli. Lo slug della categoria deve essere unico; quello della raccolta deve essere unico nella categoria. Puoi modificarlo anche in seguito; cambiare nome o titolo non lo modifica automaticamente. Cambiando lo slug, i vecchi link pubblici non funzionano più: per una categoria cambiano anche quelli delle sue raccolte e foto, per una raccolta anche quelli delle sue foto. Non sono previsti redirect.

Anche gli indirizzi delle raccolte nell'area riservata usano gli slug: `/admin/categories/{slug-categoria}/collections` e `/admin/categories/{slug-categoria}/{slug-raccolta}/photos` (o `/preview` per l'anteprima). Cambiando uno slug cambiano anche questi indirizzi amministrativi.

Nelle pagine delle singole raccolte le foto orizzontali occupano due colonne; le immagini sono ritagliate solo nella visualizzazione, senza modificare i file salvati. Per riempire gli spazi vuoti, le foto successive possono apparire prima nell'ordine visivo. Cliccando una foto si apre la galleria con l'immagine intera; le frecce seguono l'ordine impostato per la raccolta.

La pagina **In evidenza** mostra gli otto posti della home, anche quelli vuoti: usa **Su** e **Giù** per spostare una foto nel posto adiacente o scambiarla con quella presente. **Rimuovi** libera il posto senza eliminare la fotografia.

In **Immagini sito** puoi caricare separatamente la fotografia principale e quella secondaria della home e la fotografia verticale della pagina About me, indipendentemente dalle raccolte. Dopo aver scelto un JPEG, trascina il rettangolo sull'anteprima completa e usa il cursore per ridimensionarlo: solo l'area selezionata viene salvata in formato ottimizzato. Il ritaglio della foto About me è verticale, in formato 2:3. Puoi spostare il rettangolo anche con le frecce della tastiera. La hero può subire un ulteriore ritaglio sugli schermi più stretti. Le immagini sono pubbliche, anche se non ci sono raccolte pubblicate. Se non imposti un'immagine, la home usa la copertina della prima raccolta pubblicata disponibile. Le immagini seguono gli stessi limiti e la stessa ottimizzazione delle fotografie delle raccolte.

Nella stessa pagina puoi caricare il logo della home, del portfolio e delle singole raccolte come PNG statico non interlacciato e senza dati EXIF, anche trasparente. Il rettangolo è regolabile indipendentemente in larghezza e altezza: il ritaglio viene salvato in PNG senza ridimensionamento o compressione con perdita. Se non è impostato alcun logo, appare la scritta f0rex_.

Ogni JPEG può pesare al massimo 50 MB e viene caricato separatamente. La foto viene orientata, ridimensionata senza ingrandimenti a un massimo di 2400 pixel sul lato maggiore e ricodificata con qualità 95%; i metadati, incluso il profilo colore, vengono rimossi. Per ridurre le variazioni cromatiche esporta in sRGB. Conserva una copia degli originali: non vengono mantenuti come fotografie permanenti.

Per ogni fotografia caricata in una raccolta viene creata anche una miniatura JPEG, senza ingrandimenti, fino a 1200 pixel sul lato maggiore e con qualità 85%. Il file usa lo stesso identificativo della fotografia con suffisso `-thumb`. Le griglie e le copertine usano la miniatura; la galleria e la hero della home usano la fotografia intera. Le foto caricate prima di questa funzionalità non hanno una miniatura: ricaricale per generarne una.

Il controllo della risoluzione limita le immagini a 60 megapixel e può rifiutarle prima anche in base alla memoria PHP disponibile. Per contenere l'uso di memoria, il ritaglio e il ridimensionamento precedono la rotazione dell'immagine. Il controllo è una stima, non una garanzia sulla memoria fisica del server o sui caricamenti simultanei.

In sviluppo i caricamenti temporanei usano il disco locale privato e quelli abbandonati vengono rimossi da Livewire. Vengono eliminati al termine dell'elaborazione; per le immagini della home, un caricamento con ritaglio non valido resta temporaneamente disponibile per correggere la selezione. Per lo storage condiviso in produzione vedi la sezione Laravel Cloud. Le fotografie e le miniature delle bozze richiedono autenticazione e non vengono memorizzate nella cache. Quelle pubblicate sono servite tramite Laravel, che controlla lo stato della raccolta a ogni richiesta: riportandola in bozza, i relativi indirizzi pubblici smettono di funzionare. Il browser può conservare le immagini pubbliche per un giorno e mostrarle anche dopo l'eliminazione o il ritorno in bozza; i visitatori possono comunque conservarne copie. Anche le immagini del sito sono conservabili per un giorno, ma il loro indirizzo cambia quando vengono sostituite.

Per fermare il database senza eliminare il volume:

```powershell
docker compose stop
```

## Test e controlli

Con PostgreSQL avviato, esegui i test:

```powershell
php artisan test --compact
npm run test:js
```

I test PHP usano `portfolio_test`, configurato in `phpunit.xml`, e gestiscono automaticamente le proprie migration. La suite può ricreare le tabelle di questo database: non usarlo per dati importanti. Il secondo comando verifica la coda JavaScript di caricamento.

Le credenziali dei test sono definite in `phpunit.xml` e devono corrispondere a quelle del container. Le variabili `POSTGRES_*` inizializzano il database solo quando il volume è nuovo: modificarle in seguito non cambia automaticamente le credenziali già presenti.

Per eseguire anche i controlli locali di formattazione e analisi statica PHP:

```powershell
composer ci:check
npm run test:js
```

Lo script che crea `portfolio_test` viene eseguito solo quando il volume PostgreSQL è inizializzato per la prima volta. Se il volume esisteva già e il database di test manca, crealo senza eliminare il volume:

```powershell
docker compose exec postgres createdb -U postgres portfolio_test
```

## Laravel Cloud

Il container Docker e il volume descritti sopra sono per lo sviluppo locale. Su Laravel Cloud collega un bucket privato come disco predefinito e imposta queste variabili nell'ambiente:

```env
PHOTOS_FILESYSTEM_DISK=private-photos
LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK=shared-uploads
```

Le foto permanenti, le miniature, il logo e le immagini del sito usano `private-photos`; i caricamenti temporanei usano `shared-uploads`. Entrambi usano il disco S3 predefinito, oppure rispettivamente quelli indicati da `PHOTOS_STORAGE_DISK` e `LIVEWIRE_TEMPORARY_STORAGE_DISK` se specificati. I dischi sottostanti devono usare il driver `s3` e puntare a bucket privati. Non assegnare al bucket in Laravel Cloud i nomi disco `private-photos` o `shared-uploads` e non impostare direttamente il suo nome come disco delle foto o temporaneo Livewire. L'adattatore S3 è incluso nelle dipendenze.

I file transitano dal server autenticato, che applica il limite di 50 MB, e vengono salvati sotto `livewire-tmp/` nel bucket. Ogni istanza scarica una copia locale temporanea per elaborare l'immagine e la elimina al termine. Configura sul bucket una regola di lifecycle che elimini dopo 24 ore solo gli oggetti nel prefisso `livewire-tmp/` (inclusi i file `.json`), tenendo conto dell'eventuale prefisso radice del disco; configura anche l'abbandono degli upload multipart incompleti. Verifica con il provider come impostare queste regole: non sono configurate automaticamente. La pulizia automatica di Livewire è disattivata per questo disco. Verifica che il limite delle richieste della piattaforma e i valori PHP `upload_max_filesize` e `post_max_size` consentano il caricamento: quest'ultimo deve superare 50 MB.

Le immagini restano private nel bucket e vengono servite da Laravel, che controlla l'accesso alle bozze. Cambiare disco non trasferisce eventuali foto, bozze o immagini del sito già presenti: per conservarle, occorre copiarle mantenendo i percorsi originali. Completa eventuali eliminazioni o pulizie in sospeso prima di modificare la destinazione di un disco esistente. Servono inoltre PostgreSQL persistente, credenziali e backup separati per database e file. L'integrazione non è stata verificata con un bucket Cloud reale. Le risorse e i relativi costi vanno configurati separatamente. Non caricare `.env` o credenziali di produzione nel repository.
