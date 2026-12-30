<?php

namespace App\Mail;

use App\Models\Campaign;
use App\Models\Setting;
use App\Support\MailBranding;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class CampaignMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $unsubscribeUrl;

    /**
     * @param  string|null  $formUrl  lien personnel vers le formulaire de réponse (jeton du destinataire)
     * @param  string|null  $account  compte d'envoi utilisé (« compte_n ») ; null = premier compte de l'agent
     */
    public function __construct(public Campaign $campaign, public string $recipientEmail, public ?string $formUrl = null, public ?string $account = null)
    {
        $this->unsubscribeUrl = URL::signedRoute('unsubscribe.show', ['email' => $recipientEmail]);
    }

    public function envelope(): Envelope
    {
        $replyTo = Setting::get('mail_reply_to');
        // Expéditeur = compte d'envoi utilisé pour cet email, sinon l'expéditeur par défaut
        $account = $this->account !== null
            ? \App\Support\MailAccounts::from($this->account)
            : \App\Support\MailAccounts::fromFor($this->campaign->user);

        return new Envelope(
            from: $account
                ? new Address($account['from_address'], $account['from_name'] ?: Setting::get('mail_from_name') ?: config('mail.from.name'))
                : new Address(config('mail.from.address'), Setting::get('mail_from_name') ?: config('mail.from.name')),
            replyTo: $replyTo ? [new Address($replyTo)] : [],
            subject: self::fill($this->campaign->subject, $this->recipientEmail),
        );
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->unsubscribeUrl.'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.campaign',
            text: 'emails.campaign-text',
            with: self::viewData(
                body: $this->campaign->body,
                email: $this->recipientEmail,
                logoPath: $this->campaign->logo_path,
                buttonText: $this->campaign->button_text,
                buttonUrl: $this->campaign->button_url,
                unsubscribeUrl: $this->unsubscribeUrl,
                form: $this->campaign->hasForm() ? $this->campaign->form : null,
                formUrl: $this->formUrl,
            ),
        );
    }

    /**
     * Données de la vue, partagées entre l'envoi réel et l'aperçu.
     * Le logo du message est prioritaire sur le logo global.
     *
     * @param  array<string,mixed>  $brandingOverrides
     * @return array<string,mixed>
     */
    public static function viewData(
        string $body, string $email, ?string $logoPath, ?string $buttonText, ?string $buttonUrl,
        string $unsubscribeUrl, array $brandingOverrides = [], ?array $form = null, ?string $formUrl = null,
    ): array {
        $branding = MailBranding::current($brandingOverrides);
        $hasForm = $form !== null && \App\Support\ResponseForm::isActive($form) && $formUrl;

        // Les variables {email} {date} {app} sont résolues aussi dans le libellé du logo et le bloc d'infos.
        $branding['logo_label'] = $branding['logo_label'] ? self::fill($branding['logo_label'], $email) : null;
        $branding['info_lines'] = array_map(
            fn ($l) => ['label' => $l['label'], 'value' => self::fill($l['value'], $email)],
            $branding['info_lines'],
        );

        // Cible des marqueurs {lien} {lien:…} {bouton} : le bouton libre de l'agent s'il existe, sinon le formulaire.
        $link = $buttonUrl ?: ($hasForm ? $formUrl : null);
        $linkLabel = $buttonUrl ? ($buttonText ?: 'Cliquez ici') : ($hasForm ? $form['button_text'] : null);

        $filledBody = self::fill($body, $email, $link);
        $formButton = $hasForm ? $form['button_text'] : null;

        // L'agent peut poser le bouton/lien lui-même dans le corps : on n'ajoute alors plus le bouton à la fin.
        $buttonInBody = $link && preg_match('/\{bouton\}|\{lien:[^}]*\}/u', $filledBody);

        return [
            'body' => $filledBody,
            'bodyHtml' => self::bodyHtml($filledBody, $link, $linkLabel, $branding['primary']),
            'bodyText' => self::bodyText($filledBody, $link, $linkLabel),
            'formUrl' => $hasForm ? $formUrl : null,
            'formButton' => $formButton,
            'formButtonInBody' => (bool) $buttonInBody,
            'branding' => $branding,
            'logoFile' => MailBranding::absolutePath($logoPath) ?? MailBranding::absolutePath($branding['logo_path']),
            'buttonText' => $buttonText,
            'buttonUrl' => $buttonUrl,
            'unsubscribeUrl' => $unsubscribeUrl,
        ];
    }

    public static function fill(string $text, string $email, ?string $formUrl = null): string
    {
        return strtr($text, [
            '{lien}' => $formUrl ?? '',
            '{email}' => $email,
            '{date}' => now()->format('d/m/Y'),
            '{app}' => config('app.name'),
        ]);
    }

    /**
     * Corps en HTML sûr : le texte est échappé, puis on remplace les marqueurs du formulaire par du HTML.
     *   {bouton}        -> bouton coloré (libellé = texte du bouton du formulaire)
     *   {lien:texte}    -> lien souligné « texte » vers le formulaire
     */
    public static function bodyHtml(string $filledBody, ?string $url, ?string $label, string $primary): string
    {
        $html = nl2br(e($filledBody));

        if ($url) {
            $safeUrl = e($url);
            $button = '<a href="'.$safeUrl.'" style="display:inline-block;background:'.e($primary).';color:#ffffff;text-decoration:none;font-weight:bold;font-size:16px;padding:14px 28px;border-radius:8px;">'.e($label ?: 'Cliquez ici').'</a>';
            $html = str_replace('{bouton}', $button, $html);
            // {lien:texte libre} -> lien cliquable ; le texte a été échappé avec le reste du corps.
            $html = preg_replace_callback('/\{lien:([^}]*)\}/u', fn ($m) => '<a href="'.$safeUrl.'" style="color:'.e($primary).';font-weight:bold;">'.trim($m[1]).'</a>', $html);
        } else {
            // Pas de formulaire : on retire les marqueurs pour ne pas les laisser visibles.
            $html = preg_replace('/\{bouton\}|\{lien:[^}]*\}/u', '', $html);
        }

        return $html;
    }

    /** Version texte : les marqueurs deviennent « libellé : url ». */
    public static function bodyText(string $filledBody, ?string $url, ?string $label): string
    {
        if ($url) {
            $text = str_replace('{bouton}', ($label ?: 'Cliquez ici').' : '.$url, $filledBody);

            return preg_replace_callback('/\{lien:([^}]*)\}/u', fn ($m) => trim($m[1]).' : '.$url, $text);
        }

        return preg_replace('/\{bouton\}|\{lien:[^}]*\}/u', '', $filledBody);
    }
}
