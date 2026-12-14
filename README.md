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

L'accesso avviene con email e password. Passkey, registrazione pubblica, autenticazione a due fattori, verifica email e recupero password via email sono disabilitati.

## Avvio quotidiano

Avvia il database, se necessario, e poi i processi di sviluppo:

```powershell
docker compose up -d
composer run dev
```

Il comando avvia Laravel, il worker della coda e Vite. Con la configurazione predefinita, apri `http://localhost:8000` e accedi dalla pagina di login. Usa `Ctrl+C` per fermare i processi di sviluppo.

Nell'area riservata, la voce **Shooting** permette di creare e modificare shooting, ordinarli, pubblicarli o riportarli in bozza ed eliminarli previa conferma. I nuovi shooting compaiono in cima; puoi modificare l'ordine con i pulsanti **Su** e **Giù**. Il **Portfolio** pubblico mantiene lo stesso ordine per gli shooting pubblicati. Il pulsante **Anteprima** apre la pagina dello shooting in una nuova scheda, anche quando è in bozza; l'anteprima e le sue fotografie richiedono l'accesso. Da **Fotografie** puoi trascinare o selezionare più JPEG, ordinare le foto ed eliminarle. I file vengono caricati uno alla volta; la coda indica avanzamento ed eventuali errori. Tieni aperta la pagina fino al termine. L'eliminazione di uno shooting elimina anche le sue fotografie. Da **Fotografie** puoi scegliere la copertina dello shooting. Se non scegli una copertina, se la rimuovi o se elimini la foto scelta, viene usata la prima fotografia ordinata. La home mostra otto spazi per le foto scelte con **Evidenzia** nella pagina delle fotografie. Puoi selezionare fino a otto foto, anche da shooting diversi; quelle degli shooting in bozza occupano uno spazio ma restano nascoste finché non vengono pubblicate. Le anteprime sono ritagliate solo visivamente nel formato verticale; cliccandole si apre una galleria con la foto intera e le frecce di navigazione.

Nelle pagine dei singoli shooting le foto orizzontali occupano due colonne; le immagini sono ritagliate solo nella visualizzazione, senza modificare i file salvati. Per riempire gli spazi vuoti, le foto successive possono apparire prima nell'ordine visivo. Cliccando una foto si apre la galleria con l'immagine intera; le frecce seguono l'ordine impostato per lo shooting.

La pagina **In evidenza** mostra gli otto posti della home, anche quelli vuoti: usa **Su** e **Giù** per spostare una foto nel posto adiacente o scambiarla con quella presente. **Rimuovi** libera il posto senza eliminare la fotografia.

In **Immagini sito** puoi caricare separatamente la fotografia principale e quella secondaria della home e la fotografia verticale della pagina About me, indipendentemente dagli shooting. Dopo aver scelto un JPEG, trascina il rettangolo sull'anteprima completa e usa il cursore per ridimensionarlo: solo l'area selezionata viene salvata in formato ottimizzato. Il ritaglio della foto About me è verticale, in formato 2:3. Puoi spostare il rettangolo anche con le frecce della tastiera. La hero può subire un ulteriore ritaglio sugli schermi più stretti. Le immagini sono pubbliche, anche se non ci sono shooting pubblicati. Se non imposti un'immagine, la home usa la copertina del primo shooting pubblicato disponibile. Le immagini seguono gli stessi limiti e la stessa ottimizzazione delle fotografie degli shooting.

Nella stessa pagina puoi caricare il logo della home, del portfolio e dei singoli shooting come PNG statico non interlacciato e senza dati EXIF, anche trasparente. Il rettangolo è regolabile indipendentemente in larghezza e altezza: il ritaglio viene salvato in PNG senza ridimensionamento o compressione con perdita. Se non è impostato alcun logo, appare la scritta f0rex_.

Ogni JPEG può pesare al massimo 50 MB e viene caricato separatamente. La foto viene orientata, ridimensionata senza ingrandimenti a un massimo di 2400 pixel sul lato maggiore e ricodificata con qualità 85%; i metadati, incluso il profilo colore, vengono rimossi. Per ridurre le variazioni cromatiche esporta in sRGB. Conserva una copia degli originali: non vengono mantenuti come fotografie permanenti.

Il controllo della risoluzione limita le immagini a 60 megapixel e può rifiutarle prima anche in base alla memoria PHP disponibile. È una stima prudenziale, non una garanzia sulla memoria fisica del server.

I caricamenti temporanei usano il disco locale privato: vengono eliminati al termine dell'elaborazione; per le immagini della home, un caricamento con ritaglio non valido resta temporaneamente disponibile per correggere la selezione. I file temporanei non più usati sono rimossi dalla pulizia periodica di Livewire. Le fotografie delle bozze richiedono autenticazione. Quelle pubblicate sono servite tramite Laravel, che controlla lo stato dello shooting a ogni richiesta: riportandolo in bozza, i relativi indirizzi pubblici smettono di funzionare. I visitatori possono comunque conservare copie delle immagini già visualizzate.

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

Per eseguire anche formattazione e analisi statica PHP, come nella pipeline:

```powershell
composer ci:check
npm run test:js
```

Lo script che crea `portfolio_test` viene eseguito solo quando il volume PostgreSQL è inizializzato per la prima volta. Se il volume esisteva già e il database di test manca, crealo senza eliminare il volume:

```powershell
docker compose exec postgres createdb -U postgres portfolio_test
```

## Laravel Cloud

Il container Docker e il volume descritti sopra sono per lo sviluppo locale. Le fotografie usano il disco privato indicato da `PHOTOS_FILESYSTEM_DISK`, che predefinitamente è `local`: non usarlo come archiviazione permanente su Laravel Cloud. Per la produzione serviranno PostgreSQL persistente, un bucket privato, il relativo adattatore S3 e la configurazione delle credenziali e del disco; l'adattatore non è ancora installato. Prima del deployment bisogna anche verificare i limiti di upload, le estensioni PHP e la gestione dei file temporanei tra istanze. Le risorse e i relativi costi vanno configurati separatamente. Non caricare `.env` o credenziali di produzione nel repository.
