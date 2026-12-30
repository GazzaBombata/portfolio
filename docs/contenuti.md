# Modulo contenuti

Sostituisce il lavoro fatto con Scaling Tales fino al 26/11/2026: intervista
settimanale, bozze di post LinkedIn e newsletter Substack, revisione,
pubblicazione, archivio. Il piano completo sta nel documento «Modulo contenuti
su giorgiogiotto.it» (29/11/2026).

## Cosa c'è

| Parte | Dove |
|---|---|
| Board per stato, calendario, tabella di tutti i post | Pannello, gruppo «Contenuti» |
| Intervista e bozze | Chat «Editor contenuti» (`Topic::Content`) |
| Profilo editoriale, collegamenti LinkedIn e Personal Ticketing | Pannello, «Profilo editoriale» |
| Storico delle interviste | Pannello, «Interviste» |
| Archivio pubblico | `/contenuti` e `/contenuti/{slug}`. Mostra solo il testo uscito, la sezione «Copy»: spunti, note e titoli alternativi restano nel pannello (`App\Content\PublicBody`) |
| Import dalla board Notion | `content:import-notion` |
| Pubblicazione automatica su LinkedIn | `content:publish-due`, ogni 15 minuti |
| Link delle newsletter da RSS | `content:sync-substack`, ogni giorno alle 8:10 |
| Promemoria sulla cadenza | `content:remind-cadence`, il venerdì alle 9:00 |

Gli stati sono sei: Idea, Bozza, In revisione, Programmato, Pubblicato,
Scartato. Un post diventa Pubblicato solo con un link: dalla pubblicazione su
LinkedIn, dal feed Substack o dall'azione «Segna come pubblicato». Né la board
né l'assistente possono farlo spostando uno stato.

## Configurazione

Nell'Environment di Forge stanno solo i segreti dell'applicazione:

| Variabile | Valore |
|---|---|
| `LINKEDIN_CLIENT_ID`, `LINKEDIN_CLIENT_SECRET` | dall'app LinkedIn (sotto) |
| `AWS_*` | già presenti: con `AWS_BUCKET` valorizzato gli allegati vanno su S3, senza è il disco locale |

Tutto il resto è di una persona e si imposta dal pannello, «Profilo
editoriale»:

| Impostazione | Note |
|---|---|
| Uscite a settimana | obiettivo del promemoria del venerdì, di partenza 2 |
| Feed RSS di Substack | per Giorgio `https://pmitlogisticatrasporti.substack.com/feed`. Vuoto: niente abbinamento |
| Archivio pubblico | spunta che accende `/contenuti`. Una sola persona può averla; spenta, l'archivio risponde 404 |
| Post in primo piano | quanti dei più letti stanno in alto, di partenza 6 |
| Personal Ticketing | indirizzo (`https://osagent.eu`) e token `content:read`, salvato cifrato |

Il token di Personal Ticketing sta sul profilo e non nell'env perché apre le
riunioni e le email di una persona sola: in env avrebbe dato gli spunti di
quella persona all'intervista di chiunque usi il pannello.

La versione dell'API di LinkedIn sta in `config/content.php`: va insieme al
codice e si cambia con un commit. I tempi di attesa del digest stanno in
`App\Jobs\FetchDigestJob`.

### S3

Il disco `s3` richiede `league/flysystem-aws-s3-v3`, già installato, e le
variabili `AWS_*`. Il modulo lo sceglie da solo quando `AWS_BUCKET` è
valorizzato. Gli allegati non vanno sul disco dell'istanza: è
condiviso con TrackFlow e non è nei backup. Il bucket resta privato.

### LinkedIn

1. Su [LinkedIn Developers](https://www.linkedin.com/developers/apps) creare
   un'app collegata a una pagina aziendale (G8 Labs va bene: serve solo come
   proprietaria dell'app).
2. Nella scheda Products aggiungere «Share on LinkedIn» e «Sign In with
   LinkedIn using OpenID Connect». Entrambi si attivano senza revisione.
3. Nella scheda Auth aggiungere come redirect
   `https://giorgiogiotto.it/admin/contenuti/linkedin/callback`.
4. Copiare Client ID e Client Secret nell'Environment, poi dal pannello
   «Profilo editoriale» → «Collega LinkedIn».

Il token dura 60 giorni. Alla scadenza la pagina del profilo lo segnala e la
pubblicazione si ferma con un errore leggibile sul canale: si ricollega con
lo stesso pulsante.

Un post porta su LinkedIn un allegato solo: il primo che sia un'immagine
(png, jpg, gif) o un video (mp4, mov). Gli altri restano nel pannello, e la
finestra di conferma di «Pubblica ora» dice quale esce. Il video si carica a
pezzi con l'API Videos e il post si crea solo quando LinkedIn lo dichiara
elaborato (`AVAILABLE`), con un'attesa massima di tre minuti. Per questo
«Pubblica ora» con un video passa dalla coda (`PublishToLinkedInJob`): una
richiesta del pannello non resta aperta così a lungo. Il caricamento del
video dal 10/12/2026 è stato provato solo contro risposte simulate: alla
prima pubblicazione vera conviene guardare il post uscito.

I tag si scrivono nel testo con la chiocciola (@Fedespedi, @Stefano
Brambilla) e si risolvono con la «Rubrica dei tag» del pannello, che
l'assistente legge e scrive con `rubrica_tag` e `salva_tag`. Ogni voce ha il
testo dopo la chiocciola, il nome esatto su LinkedIn e l'identificativo:

- persona: aprire il profilo, sorgente della pagina, cercare `fsd_profile:` e
  incollare l'urn intero (`urn:li:fsd_profile:ACoAA…`);
- azienda: il numero nell'indirizzo della pagina di amministrazione, oppure
  `fsd_company:` nel sorgente.

Il sito li riconduce a `urn:li:person:…` e `urn:li:organization:…`. Per le
aziende il nome deve essere quello intero, altrimenti LinkedIn non crea il
tag. Una chiocciola senza voce blocca la pubblicazione e lo dice; gli
indirizzi email non contano.

Gli allegati salvati si vedono nella scheda «Fonti e allegati» come lettore
video, immagine o link firmato. Il campo di caricamento non li scarica più
dal browser (`fetchFileInformation(false)`): il bucket non ha una regola CORS
per il sito, e senza quella i file comparivano vuoti.

Le statistiche dei post personali non sono fra i permessi a configurazione
libera di LinkedIn. Si importano dalla tabella «Tutti i post» →
«Importa statistiche», caricando l'export XLSX di LinkedIn così com'è
(Analisi → Contenuti → Esporta). Il foglio dei post migliori ha due tabelle
affiancate, interazioni e impressioni: si leggono tutte e due. In alternativa
va bene un CSV con il link del post e le colonne impressioni, interazioni,
reazioni, commenti, condivisioni, data di pubblicazione.

Un post si abbina per link. Nella board molti link sono quelli brevi
(`lnkd.in`) importati da Notion, mentre l'export usa quelli lunghi: in quel
caso si abbina per data di pubblicazione, ma solo se quel giorno su LinkedIn
è uscito un post solo. Dopo l'abbinamento il link lungo sostituisce quello
breve. Ogni import è una lettura con la data del giorno: le letture si
accumulano e la scheda del post mostra l'ultima.

### Personal Ticketing

Il token si genera in Personal Ticketing con il permesso `content:read` e si
incolla nel «Profilo editoriale». All'avvio dell'intervista giorgiogiotto.it
chiama `POST /api/content-digests` con i pilastri, il profilo editoriale e i
titoli degli ultimi 30 post. Poi `FetchDigestJob` chiama
`GET /api/content-digests/{id}` ogni 30 secondi, per al massimo mezz'ora.
L'intervista intanto comincia dal resto, e gli spunti entrano nel contesto
appena arrivano.

Dal 07/12/2026 Personal Ticketing sceglie da tre a cinque argomenti con Opus
5.5, uno per fonte, e per ciascuno scrive una **scheda**: contesto, fatti,
dettagli, problema di fondo, precedenti degli ultimi dodici mesi, tesi
possibili, obiezioni, domande per l'intervista. La scheda **non è anonima**: ha
nomi e dettagli veri, che si tolgono quando si scrive il post. Si salva in
`content_sources.payload.dossier`, si legge nella pagina «Interviste» e va nel
contesto dell'intervista. Personal Ticketing continua a escludere i clienti
segnati.

Se Personal Ticketing non risponde, l'intervista va avanti senza spunti e lo
dice in una riga.

Dall'11/12/2026 la richiesta porta anche `exclude`: le riunioni e i ticket già
diventati una card (`session:686`, `ticket:12592`), letti dalle
`content_sources` di tipo `personal_ticketing` con `reference`. Una card
scartata libera la sua fonte. Personal Ticketing restituisce `source_ref` per
ogni spunto, e `FetchDigestJob` lo salva in `reference`: quando lo spunto
diventa una card, il digest successivo lo salta.

### Server MCP

Dall'11/12/2026 giorgiogiotto.it espone la board dei contenuti come server
MCP, su `/mcp/portfolio` (`app/Mcp`, pacchetto `laravel/mcp`). Lo usa il giro
notturno dell'assistente di Personal Ticketing: quando una riunione o un
ticket può diventare un post, legge il profilo e i post e crea una card nella
colonna Idea.

- **Token.** Si crea dal «Profilo editoriale», riquadro «Collegamenti» →
  «Server MCP». Si vede una volta sola, e del token si salva solo l'hash
  (`content_profiles.mcp_token_hash`). Apre i contenuti di chi l'ha creato e
  di nessun altro (`AuthenticateMcpToken`). Niente Sanctum: un token per
  persona non ne ha bisogno.
- **Strumenti.** `read-profile`, `search-posts`, `read-post`,
  `reference-posts` e `list-used-sources` sono di sola lettura
  (`#[IsReadOnly]`): Personal Ticketing li usa senza chiedere proprio per
  quell'annotazione. `create-idea-card` crea un `ContentPost` in stato Idea e
  una `ContentSource` di tipo `personal_ticketing` con la fonte in
  `reference`, e rifiuta una seconda card dalla stessa fonte finché la prima
  non è scartata.
- **Prova a mano.** `sail artisan mcp:inspector mcp/portfolio`, con
  l'intestazione `Authorization: Bearer <token>`.

Il contesto di una card creata di notte non è anonimo, come la scheda del
digest: si rilegge prima di pubblicare.

### Scheduler

I tre comandi pianificati richiedono il cron di Laravel. Su Forge: sito →
Scheduler → `php8.4 /home/giorgiogiotto/giorgiogiotto.it/current/artisan schedule:run`
ogni minuto, come utente `giorgiogiotto`. Il percorso esatto va verificato
sul server.

## Intervista fuori dal sito

Dal 09/12/2026 l'intervista si può fare anche su ChatGPT o claude.ai, con gli
abbonamenti a forfait invece che a token. La chat del sito resta disponibile.

1. **Interviste → Prepara intervista esterna.** Apre l'intervista di oggi e
   chiede il digest a Personal Ticketing, come `avvia_intervista`. La pagina si
   aggiorna ogni 20 secondi finché gli spunti sono in preparazione.
2. **Scarica pacchetto.** Un file Markdown (`App\Content\InterviewPackage`)
   con le istruzioni dell'intervista e le regole di stile, il profilo
   editoriale, la board con i testi dei post in lavorazione, gli ultimi 12 post
   pubblicati, gli impegni aperti, gli spunti **con le schede intere** e il
   formato del file di ritorno.
3. L'intervista si fa nella chat esterna. Alla fine la chat crea un file JSON
   (`intervista-contenuti/1`): idee nuove (con la bozza, se approvata), modifiche
   ai post della board, riassunto e impegni.
4. **Importa risultato.** Si carica il file o si incolla la risposta (il blocco
   di codice si trova da solo). Prima l'anteprima, poi la conferma
   (`App\Content\InterviewImport`).

Regole dell'import:
- un errore blocca tutto, prima di toccare qualunque riga: un post che non
  esiste, una data fuori formato, un canale inventato;
- `published` non è ammesso e un post già pubblicato non si modifica;
  `scheduled` richiede una data;
- l'import chiude l'intervista, e un'intervista chiusa non si reimporta: è ciò
  che impedisce di creare due volte le stesse idee;
- una fonte di Personal Ticketing che non appartiene all'intervista è un
  avviso: l'idea si crea senza collegarla;
- il controllo delle bozze gira sui testi importati e le sue voci «da
  correggere» compaiono nell'anteprima.

Le schede contengono nomi veri di clienti: il pacchetto li porta fuori dal
sito. È una scelta di Giorgio; sulle chat esterne conviene tenere spento
l'uso delle conversazioni per l'addestramento.

## Controllo delle bozze

`App\Content\PostCheck` conta quello che si può contare: lunghezza, righe del
gancio, richieste di commento, parole e trattini lunghi vietati da
`stile-testi.md`, contrapposizioni del tipo «non è X, è Y», emoji, hashtag,
link nel testo, numeri in un post senza fonti. Gira sulla scheda del post,
sotto il testo, e dentro `salva_bozza`, così l'assistente corregge prima di
mostrare la bozza.

Le soglie stanno in `config/content.php` (`checks`) e vengono dai post
pubblicati fino al 28/11/2026: su 48 post LinkedIn la mediana è 240 parole,
il 10% sta sotto 116 e il 10% sopra 378. Passato sugli stessi 48 post, il
controllo non segnala niente su 20. Le segnalazioni più frequenti sono il
link nel testo (11) e la contrapposizione (10): sono post scritti prima che
la regola esistesse.

L'idea viene dal pacchetto «Team LinkedIn» (script `controlla_post.py`), qui
riscritta e tarata sui dati propri. Dello stesso pacchetto si è ripreso anche
il modo di leggere l'export XLSX di LinkedIn.

## Import da Notion in produzione

```bash
# dal portatile
scp Giorgio-Giotto-Content-Vault-export.zip giorgiogiotto@resilient-field:/tmp/
# sul server, come utente del sito
php8.4 artisan content:import-notion /tmp/Giorgio-Giotto-Content-Vault-export.zip --user=<email>
rm /tmp/Giorgio-Giotto-Content-Vault-export.zip
```

Lo zip pesa circa 130 MB e l'estrazione avviene in `storage/app/private`:
cancellare la cartella `notion-import` dopo l'import. Il comando si può
rilanciare: le schede si riconoscono dal nome del file e vengono aggiornate,
non duplicate. Un post modificato nel pannello e poi reimportato torna come
nell'export.

Sui dati veri del 28/11/2026 l'import produce 97 post (52 pubblicati, 27
idee, 10 scartati, 8 in lavorazione), 48 allegati, 10 rilevazioni dalle
tabelle dell'analisi di Scaling Tales e 7 post di riferimento.
