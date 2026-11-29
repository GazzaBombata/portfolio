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
