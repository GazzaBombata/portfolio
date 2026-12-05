<?php

/*
| Il modulo contenuti: post LinkedIn e Substack, intervista settimanale,
| digest da Personal Ticketing.
*/
return [

    // Dove stanno gli allegati dei post. In produzione va su S3: il disco
    // dell'istanza è condiviso con TrackFlow e non è nei backup.
    'disk' => env('CONTENT_DISK', 'local'),

    /*
    | L'archivio pubblico è di una persona sola. Le pagine pubbliche non hanno
    | un utente autenticato, quindi chi possiede l'archivio si dice qui.
    */
    'archive_owner_email' => env('CONTENT_ARCHIVE_OWNER_EMAIL'),

    // Quanti post stanno nella sezione in primo piano dell'archivio.
    'archive_featured' => 6,

    // Sotto questo numero di uscite programmate la settimana dopo, parte il promemoria.
    'weekly_target' => 2,

    /*
    | Il controllo delle bozze (App\Content\PostCheck). Le soglie di
    | lunghezza vengono dai post LinkedIn pubblicati fino al 28/11/2026: su 48
    | post la mediana è 240 parole, il 10% sta sotto 116 e il 10% sopra 378.
    | Fuori da questo intervallo è un avviso, non un errore.
    */
    'checks' => [
        'words_min' => 110,
        'words_max' => 380,
        'hook_lines_max' => 2,
        'emoji_max' => 4,
        'hashtag_max' => 3,
        // Una richiesta di commento nel testo abbassa il post agli occhi di chi legge.
        'forbidden' => ['commenta', 'commentate', 'scrivi nei commenti', 'scrivetemi nei commenti', 'fammi sapere nei commenti', 'lascia un commento'],
        // Le parole che stile-testi.md vieta, cercate a macchina.
        'ai_words' => ['fondamentale', 'cruciale', 'straordinario', 'rivoluzionario', 'rivoluzionare', 'potente', 'senza precedenti', 'incredibile', 'game changer', 'game-changer', 'punto di svolta', 'a portata di mano', 'la vera frontiera', 'al giorno d\'oggi', 'in un mondo in cui', 'nel panorama', 'sinergia', 'olistico', 'sbloccare', 'potenziare'],
    ],

    'personal_ticketing' => [
        'url' => env('PERSONAL_TICKETING_URL'),
        // Token Sanctum con il solo permesso content:read.
        'token' => env('PERSONAL_TICKETING_TOKEN'),
        // Ogni quanti secondi si richiede il digest mentre è in preparazione, e per quanto.
        'poll_every' => (int) env('PERSONAL_TICKETING_POLL_EVERY', 5),
        'poll_for' => (int) env('PERSONAL_TICKETING_POLL_FOR', 120),
    ],

    'linkedin' => [
        'client_id' => env('LINKEDIN_CLIENT_ID'),
        'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
        /*
        | La versione dell'API «REST» di LinkedIn, nel formato AAAAMM. LinkedIn
        | ne tiene attive circa dodici: una versione troppo vecchia fa
        | rispondere 426. Va aggiornata almeno una volta l'anno.
        */
        'version' => env('LINKEDIN_API_VERSION', '202606'),
    ],

    'substack' => [
        'feed_url' => env('SUBSTACK_FEED_URL', 'https://pmitlogisticatrasporti.substack.com/feed'),
    ],
];
