<?php

namespace App\Providers;

use App\Models\Setting;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        // Débit d'envoi des emails de campagne (configurable par l'admin), compté séparément
        // pour chaque compte d'envoi : chaque agent avec son propre compte a sa propre limite.
        RateLimiter::for(\App\Jobs\SendCampaignEmail::LIMITER, fn ($job) => Limit::perMinute(max(1, Setting::int('per_minute')))
            ->by(\App\Support\MailAccounts::limitKeyForRecipient($job->recipientId)));
    }
}
