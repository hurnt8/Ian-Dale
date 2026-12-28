<?php

namespace App\Support;

use App\Models\CampaignRecipient;
use App\Models\User;

/**
 * Comptes d'envoi déclarés dans le .env (MAIL_ACCOUNT_n_…) et attribués aux agents.
 * Un agent sans compte, ou dont le compte a été retiré du .env, envoie avec le compte par défaut (MAIL_…).
 */
final class MailAccounts
{
    /** @return array<string, array{label:string, from_address:string, from_name:?string}> */
    public static function all(): array
    {
        return config('mail.accounts', []);
    }

    /**
     * Compte d'envoi de l'agent (ex. « compte_2 », c'est aussi le nom du mailer Laravel),
     * ou null = compte par défaut.
     */
    public static function keyFor(?User $user): ?string
    {
        $key = $user?->mailer;

        return $key && array_key_exists($key, self::all()) ? $key : null;
    }

    /** Expéditeur (adresse + nom) de l'agent, ou null pour garder l'expéditeur par défaut. */
    public static function fromFor(?User $user): ?array
    {
        $key = self::keyFor($user);

        return $key ? self::all()[$key] : null;
    }

    /** Clé utilisée pour la limite « Emails par minute » : chaque compte a sa propre limite. */
    public static function limitKeyForRecipient(int $recipientId): string
    {
        $user = CampaignRecipient::with('campaign.user')->find($recipientId)?->campaign?->user;

        return self::keyFor($user) ?? 'default';
    }

    /** Libellé lisible d'un compte pour l'admin (« Agent Paris — paris@exemple.fr »). */
    public static function label(string $key): string
    {
        $a = self::all()[$key] ?? null;

        return $a ? $a['label'].' — '.$a['from_address'] : 'Compte par défaut — '.config('mail.from.address');
    }
}
