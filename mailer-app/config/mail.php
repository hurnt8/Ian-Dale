<?php

/*
|--------------------------------------------------------------------------
| Comptes d'envoi des agents
|--------------------------------------------------------------------------
| Chaque compte est déclaré dans le .env avec un numéro (1 à 20) :
|   MAIL_ACCOUNT_1_NAME="Agent Paris"          (nom affiché dans l'admin)
|   MAIL_ACCOUNT_1_HOST=smtp.exemple.fr
|   MAIL_ACCOUNT_1_PORT=587
|   MAIL_ACCOUNT_1_USERNAME=paris@exemple.fr
|   MAIL_ACCOUNT_1_PASSWORD=secret
|   MAIL_ACCOUNT_1_SCHEME=null                 (null = STARTTLS sur 587, smtps = SSL sur 465)
|   MAIL_ACCOUNT_1_FROM_ADDRESS=paris@exemple.fr   (obligatoire : sans lui le compte est ignoré)
|   MAIL_ACCOUNT_1_FROM_NAME="Agence de Paris"
| L'admin attribue ensuite un compte à chaque agent (Utilisateurs → Modifier).
| Les mots de passe restent dans le .env : ils ne sont jamais enregistrés en base ni affichés.
*/
$accountMailers = [];
$accounts = [];
for ($i = 1; $i <= 20; $i++) {
    $from = env("MAIL_ACCOUNT_{$i}_FROM_ADDRESS");
    if (! $from) {
        continue;
    }

    $key = 'compte_'.$i;
    $transport = env("MAIL_ACCOUNT_{$i}_MAILER", 'smtp'); // « log » possible pour tester sans envoyer
    $accountMailers[$key] = $transport === 'log'
        ? ['transport' => 'log', 'channel' => env('MAIL_LOG_CHANNEL')]
        : [
            'transport' => 'smtp',
            'scheme' => env("MAIL_ACCOUNT_{$i}_SCHEME"),
            'host' => env("MAIL_ACCOUNT_{$i}_HOST", '127.0.0.1'),
            'port' => env("MAIL_ACCOUNT_{$i}_PORT", 587),
            'username' => env("MAIL_ACCOUNT_{$i}_USERNAME"),
            'password' => env("MAIL_ACCOUNT_{$i}_PASSWORD"),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ];
    $accounts[$key] = [
        'label' => env("MAIL_ACCOUNT_{$i}_NAME", 'Compte '.$i),
        'from_address' => $from,
        'from_name' => env("MAIL_ACCOUNT_{$i}_FROM_NAME"),
    ];
}

return [

    /* Comptes d'envoi attribuables aux agents (sans mot de passe) : clé => label, from_address, from_name */
    'accounts' => $accounts,

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send all email
    | messages unless another mailer is explicitly specified when sending
    | the message. All additional mailers can be configured within the
    | "mailers" array. Examples of each type of mailer are provided.
    |
    */

    'default' => env('MAIL_MAILER', 'log'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers that can be used
    | when delivering an email. You may specify which one you're using for
    | your mailers below. You may also add additional mailers if needed.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses", "ses-v2",
    |            "postmark", "resend", "log", "array",
    |            "failover", "roundrobin"
    |
    */

    'mailers' => $accountMailers + [

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
            // 'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID'),
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        'resend' => [
            'transport' => 'resend',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
            'retry_after' => 60,
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
            'retry_after' => 60,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all emails sent by your application to be sent from
    | the same address. Here you may specify a name and address that is
    | used globally for all emails that are sent by your application.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Laravel')),
    ],

];
