<?php

/*
| Il modulo contenuti: post LinkedIn e Substack, intervista settimanale,
| digest da Personal Ticketing.
*/
return [

    /*
    | Le impostazioni di una persona (feed Substack, Personal Ticketing,
    | archivio pubblico, obiettivo settimanale) NON stanno qui: stanno su
    | content_profiles e si cambiano dal «Profilo editoriale». Nell'env
    | restano solo i segreti dell'applicazione.
    |
    | Dove stanno gli allegati dei post. Con un bucket configurato vanno su
    | S3: il disco dell'istanza è condiviso con TrackFlow e non è nei backup.
    | Si ricava dalle credenziali, che nell'env ci sono già, invece di
    | aggiungere una variabile che dice la stessa cosa.
    */
    'disk' => env('AWS_BUCKET') ? 's3' : 'local',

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
        // Ogni quanti secondi si richiede il digest mentre è in preparazione, e per quanto.
        'poll_every' => 5,
        'poll_for' => 120,
    ],

    'linkedin' => [
        'client_id' => env('LINKEDIN_CLIENT_ID'),
        'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
        /*
        | La versione dell'API «REST» di LinkedIn, nel formato AAAAMM. LinkedIn
        | ne tiene attive circa dodici: una versione troppo vecchia fa
        | rispondere 426. Sta nel codice perché va insieme al formato delle
        | chiamate in App\Content\LinkedIn: si aggiorna con un commit, almeno
        | una volta l'anno, dopo aver letto le note di rilascio.
        */
        'version' => '202606',
    ],
];
