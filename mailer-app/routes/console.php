<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Envoi des emails en file d'attente.
 * Le débit est limité (« Emails par minute » dans Paramètres) : au-delà, les emails sont remis
 * en attente pour la minute suivante. Il faut donc qu'un « worker » repasse chaque minute.
 * Sur un hébergement sans worker permanent, une seule tâche cron suffit :
 *     * * * * * cd /chemin/vers/mailer-app && php artisan schedule:run >> /dev/null 2>&1
 * Chaque minute, le worker envoie ce qui est disponible puis s'arrête (55 s maximum).
 */
Schedule::command('queue:work --stop-when-empty --max-time=55 --sleep=1')
    ->everyMinute()
    ->withoutOverlapping(2)
    ->runInBackground();
