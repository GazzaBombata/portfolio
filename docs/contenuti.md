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
| Archivio pubblico | `/contenuti` e `/contenuti/{slug}` |
| Import dalla board Notion | `content:import-notion` |
| Pubblicazione automatica su LinkedIn | `content:publish-due`, ogni 15 minuti |
| Link delle newsletter da RSS | `content:sync-substack`, ogni giorno alle 8:10 |
| Promemoria sulla cadenza | `content:remind-cadence`, il venerdì alle 9:00 |

Gli stati sono sei: Idea, Bozza, In revisione, Programmato, Pubblicato,
Scartato. Un post diventa Pubblicato solo con un link: dalla pubblicazione su
LinkedIn, dal feed Substack o dall'azione «Segna come pubblicato». Né la board
né l'assistente possono farlo spostando uno stato.

## Configurazione

Variabili dell'Environment su Forge:

| Variabile | Valore |
|---|---|
| `CONTENT_DISK` | `s3` in produzione, `local` in sviluppo |
| `CONTENT_ARCHIVE_OWNER_EMAIL` | l'email dell'utente a cui appartiene l'archivio pubblico. Vuota: `/contenuti` risponde 404 |
| `PERSONAL_TICKETING_URL` | `https://osagent.eu` |
| `PERSONAL_TICKETING_TOKEN` | token con il solo permesso `content:read`, generato in Personal Ticketing |
| `LINKEDIN_CLIENT_ID`, `LINKEDIN_CLIENT_SECRET` | dall'app LinkedIn (sotto) |
| `LINKEDIN_API_VERSION` | versione dell'API REST nel formato AAAAMM, da tenere entro gli ultimi dodici mesi |
| `SUBSTACK_FEED_URL` | `https://pmitlogisticatrasporti.substack.com/feed` |

### S3

Il disco `s3` richiede `league/flysystem-aws-s3-v3` e le variabili `AWS_*`
già presenti nel `.env`. Gli allegati non vanno sul disco dell'istanza: è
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

Le statistiche dei post personali non sono fra i permessi a configurazione
libera di LinkedIn. Si inseriscono nella scheda del post o si importano da
CSV dalla tabella «Tutti i post»: una riga per post con il link e le colonne
impressioni, reazioni, commenti, condivisioni, data (nomi in italiano o
inglese, separatore virgola o punto e virgola).

### Personal Ticketing

Il token si genera in Personal Ticketing con il permesso `content:read`.
giorgiogiotto.it chiama `POST /api/content-digests` all'avvio dell'intervista
e poi `GET /api/content-digests/{id}` ogni 5 secondi, per al massimo 120
secondi. Il digest contiene solo tema, angolo, pilastro e tipo di fonte;
trascrizioni ed email restano in Personal Ticketing, che esclude i clienti
segnati e scarta gli spunti con nomi riconoscibili.

Se Personal Ticketing non risponde, l'intervista va avanti senza spunti e lo
dice in una riga.

### Scheduler

I tre comandi pianificati richiedono il cron di Laravel. Su Forge: sito →
Scheduler → `php8.4 /home/giorgiogiotto/giorgiogiotto.it/current/artisan schedule:run`
ogni minuto, come utente `giorgiogiotto`. Il percorso esatto va verificato
sul server.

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
