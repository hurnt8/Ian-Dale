<?php

namespace App\Services;

use App\Enums\CampaignStatus;
use App\Enums\RecipientStatus;
use App\Enums\VerificationStatus;
use App\Jobs\SendCampaignEmail;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\MessageTemplate;
use App\Models\Setting;
use App\Models\Unsubscribe;
use App\Models\User;
use App\Services\Verification\EmailVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

final class CampaignService
{
    public function __construct(private EmailVerifier $verifier) {}

    /**
     * Crée une campagne à partir d'une liste d'emails soumise par un propet.
     * Chaque adresse est vérifiée ; selon les paramètres, les adresses invalides ne sont pas envoyées.
     * Si la validation admin est désactivée, l'envoi démarre immédiatement.
     *
     * @param  list<string>  $emails  adresses déjà dédoublonnées
     */
    public function submit(User $propet, MessageTemplate $template, string $title, array $emails): Campaign
    {
        $results = $this->verifier->verifyMany($emails);
        $skipInvalid = Setting::bool('skip_invalid');
        $skipTypo = Setting::bool('skip_typo');
        $orangeOnly = \App\Support\OrangeDomains::enforced();

        $campaign = DB::transaction(function () use ($propet, $template, $title, $emails, $results, $skipInvalid, $skipTypo, $orangeOnly): Campaign {
            $campaign = Campaign::create([
                'user_id' => $propet->id,
                'message_template_id' => $template->id,
                'title' => $title,
                // Copie du message au moment de la soumission
                'subject' => $template->subject,
                'body' => $template->body,
                'logo_path' => $template->logo_path,
                'button_text' => $template->button_text,
                'button_url' => $template->button_url,
                'form' => $template->hasForm() ? $template->form : null,
                'status' => CampaignStatus::Pending,
                'total' => count($emails),
            ]);

            $unsubscribed = Unsubscribe::query()->whereIn('email', $emails)->pluck('email')->flip();
            $now = now();

            $rows = array_map(function ($r) use ($campaign, $unsubscribed, $now, $skipInvalid, $skipTypo, $orangeOnly) {
                $nonOrange = $orangeOnly && ! \App\Support\OrangeDomains::allows($r->email);

                $status = match (true) {
                    isset($unsubscribed[$r->email]) => RecipientStatus::Skipped,
                    $nonOrange => RecipientStatus::Skipped,
                    $skipInvalid && $r->status->isBlocking() => RecipientStatus::Invalid,
                    $skipTypo && $r->status === VerificationStatus::Typo => RecipientStatus::Invalid,
                    default => RecipientStatus::Pending,
                };

                return [
                    'campaign_id' => $campaign->id,
                    'email' => $r->email,
                    'token' => CampaignRecipient::newToken(),
                    'status' => $status->value,
                    'verification' => $r->status->value,
                    'verification_detail' => mb_substr($r->detail, 0, 255),
                    'error' => $nonOrange ? 'Hors Orange — non contactée' : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }, $results);

            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('campaign_recipients')->insert($chunk);
            }

            return $campaign;
        });

        if (! Setting::bool('require_approval')) {
            $this->dispatch($campaign);
        }

        return $campaign;
    }

    public function approve(Campaign $campaign, User $admin): void
    {
        $campaign->update([
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ]);

        $this->dispatch($campaign);
    }

    public function reject(Campaign $campaign, User $admin): void
    {
        $campaign->update([
            'status' => CampaignStatus::Rejected,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ]);
    }

    /** Met en file d'attente un job par destinataire en attente. */
    public function dispatch(Campaign $campaign): void
    {
        $campaign->update([
            'status' => CampaignStatus::Sending,
            'dispatched_at' => now(),
        ]);

        $campaign->recipients()
            ->where('status', RecipientStatus::Pending->value)
            ->select('id')
            ->chunkById(200, function ($recipients): void {
                foreach ($recipients as $recipient) {
                    SendCampaignEmail::dispatch($recipient->id);
                }
            });

        // Cas où aucun destinataire n'était envoyable
        $campaign->refreshCompletion();
    }

    /**
     * Bouton « Envoyer la suite » : envoie tout de suite le prochain paquet d'emails en attente,
     * sans attendre le worker, dans la limite « Emails par minute » (compteur partagé avec le worker).
     *
     * @return array{sent:int, errors:int, pending:int, wait:int} wait = secondes avant de pouvoir recliquer
     */
    public function sendNext(Campaign $campaign): array
    {
        @set_time_limit(180);

        // Limite par minute de chaque compte d'envoi de l'agent (la même que celle du worker)
        $accounts = \App\Support\MailAccounts::keysFor($campaign->user);
        $limiterFor = fn (int $id) => SendCampaignEmail::limiterKey(\App\Support\MailAccounts::rotate($accounts, $id) ?? 'default');
        $limiters = array_map(fn ($k) => SendCampaignEmail::limiterKey($k), $accounts ?: ['default']);
        $max = max(1, Setting::int('per_minute'));
        $allFull = fn () => collect($limiters)->every(fn ($l) => RateLimiter::tooManyAttempts($l, $max));
        $started = microtime(true);
        $errors = 0;
        $sentBefore = $campaign->recipients()->where('status', RecipientStatus::Sent->value)->count();

        if ($campaign->status === CampaignStatus::Completed) {
            $campaign->update(['status' => CampaignStatus::Sending]); // destinataires restés en attente
        }

        $ids = $campaign->recipients()
            ->where('status', RecipientStatus::Pending->value)
            ->orderBy('id')
            ->limit($max * count($limiters))
            ->pluck('id');

        foreach ($ids as $id) {
            // Tous les comptes ont atteint leur limite par minute, ou requête trop longue (hébergeurs : ~60 s max)
            if ($allFull() || microtime(true) - $started > 45) {
                break;
            }
            $key = $limiterFor($id);
            if (RateLimiter::tooManyAttempts($key, $max)) {
                continue; // ce compte est plein : l'adresse partira au prochain clic
            }
            RateLimiter::hit($key, 60);

            try {
                (new SendCampaignEmail($id))->handle();
            } catch (\Throwable $e) {
                // Erreur temporaire (SMTP...) : l'adresse reste en attente pour un prochain essai
                $errors++;
                CampaignRecipient::whereKey($id)->update(['error' => mb_substr($e->getMessage(), 0, 1000)]);

                continue;
            }
        }

        $sent = $campaign->recipients()->where('status', RecipientStatus::Sent->value)->count() - $sentBefore;
        $campaign->refreshCompletion();
        $pending = $campaign->recipients()->where('status', RecipientStatus::Pending->value)->count();

        return [
            'sent' => $sent,
            'errors' => $errors,
            'pending' => $pending,
            'wait' => collect($limiters)->filter(fn ($l) => RateLimiter::tooManyAttempts($l, $max))
                ->map(fn ($l) => RateLimiter::availableIn($l))->min() ?? 0,
        ];
    }

    /** Message affiché après un clic sur « Envoyer la suite ». */
    public static function sendNextMessage(array $r): string
    {
        $msg = $r['sent'].' email(s) envoyé(s).';
        if ($r['errors'] > 0) {
            $msg .= ' '.$r['errors'].' erreur(s) temporaire(s) : ces adresses seront réessayées.';
        }
        if ($r['pending'] === 0) {
            return $msg.' Tous les emails de la liste sont partis.';
        }
        $msg .= ' Il en reste '.$r['pending'].'.';

        return $r['wait'] > 0
            ? $msg.' Limite par minute atteinte : recliquez sur « Envoyer la suite » dans '.$r['wait'].' seconde(s).'
            : $msg.' Cliquez de nouveau sur « Envoyer la suite » pour continuer.';
    }

    /** Relance les envois en échec. */
    public function retryFailed(Campaign $campaign): int
    {
        $count = $campaign->recipients()
            ->where('status', RecipientStatus::Failed->value)
            ->update(['status' => RecipientStatus::Pending->value, 'error' => null]);

        if ($count > 0) {
            $this->dispatch($campaign);
        }

        return $count;
    }
}
