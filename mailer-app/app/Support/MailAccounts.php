<?php

namespace App\Support;

use App\Models\CampaignRecipient;
use App\Models\User;

/**
 * Comptes d'envoi déclarés dans le .env (MAIL_ACCOUNT_n_…) et attribués aux agents.
 * Un agent peut en avoir plusieurs : les emails d'une liste sont alors répartis entre eux (rotation).
 * Un agent sans compte, ou dont les comptes ont été retirés du .env, envoie avec le compte par défaut (MAIL_…).
 */
final class MailAccounts
{
    /** @return array<string, array{label:string, from_address:string, from_name:?string}> */
    public static function all(): array
    {
        return config('mail.accounts', []);
    }

    /**
     * Comptes d'envoi valides de l'agent (ex. ["compte_1", "compte_3"], ce sont aussi les noms des mailers Laravel).
     * Liste vide = compte par défaut.
     *
     * @return list<string>
     */
    public static function keysFor(?User $user): array
    {
        if (! $user) {
            return [];
        }

        $keys = is_array($user->mailers) && $user->mailers !== [] ? $user->mailers : [$user->mailer];

        return array_values(array_unique(array_filter($keys, fn ($k) => is_string($k) && array_key_exists($k, self::all()))));
    }

    /** Premier compte de l'agent, ou null = compte par défaut. */
    public static function keyFor(?User $user): ?string
    {
        return self::keysFor($user)[0] ?? null;
    }

    /** Rotation : le destinataire n° id part avec le compte keys[id % nombre de comptes]. */
    public static function rotate(array $keys, int $recipientId): ?string
    {
        return $keys === [] ? null : $keys[$recipientId % count($keys)];
    }

    /** Compte qui envoie l'email de ce destinataire, ou null = compte par défaut. */
    public static function keyForRecipient(CampaignRecipient $recipient): ?string
    {
        return self::rotate(self::keysFor($recipient->campaign?->user), $recipient->id);
    }

    /** Expéditeur (adresse + nom) d'un compte, ou null pour garder l'expéditeur par défaut. */
    public static function from(?string $key): ?array
    {
        return $key !== null ? (self::all()[$key] ?? null) : null;
    }

    /** Expéditeur du premier compte de l'agent (aperçus), ou null. */
    public static function fromFor(?User $user): ?array
    {
        return self::from(self::keyFor($user));
    }

    /** Clé utilisée pour la limite « Emails par minute » : chaque compte a sa propre limite. */
    public static function limitKeyForRecipient(int $recipientId): string
    {
        $recipient = CampaignRecipient::with('campaign.user')->find($recipientId);

        return ($recipient ? self::keyForRecipient($recipient) : null) ?? 'default';
    }

    /** Adresses d'envoi de l'agent, pour l'affichage. @return list<string> */
    public static function addressesFor(User $user): array
    {
        $keys = self::keysFor($user);

        return $keys === [] ? [config('mail.from.address')] : array_map(fn ($k) => self::all()[$k]['from_address'], $keys);
    }

    /** Libellé lisible d'un compte pour l'admin (« Agent Paris — paris@exemple.fr »). */
    public static function label(string $key): string
    {
        $a = self::all()[$key] ?? null;

        return $a ? $a['label'].' — '.$a['from_address'] : 'Compte par défaut — '.config('mail.from.address');
    }
}
