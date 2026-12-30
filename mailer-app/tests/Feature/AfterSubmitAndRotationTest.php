<?php

namespace Tests\Feature;

use App\Enums\CampaignStatus;
use App\Enums\RecipientStatus;
use App\Mail\CampaignMail;
use App\Models\Campaign;
use App\Models\MessageTemplate;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Services\CampaignService;
use App\Support\ResponseForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Après l'envoi : message ou redirection. Plusieurs adresses d'envoi par agent, en rotation. */
class AfterSubmitAndRotationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'mail.accounts' => [
                'compte_1' => ['label' => 'A', 'from_address' => 'a@exemple.fr', 'from_name' => null],
                'compte_2' => ['label' => 'B', 'from_address' => 'b@exemple.fr', 'from_name' => null],
                'compte_3' => ['label' => 'C', 'from_address' => 'c@exemple.fr', 'from_name' => null],
            ],
            'mail.mailers.compte_1' => ['transport' => 'array'],
            'mail.mailers.compte_2' => ['transport' => 'array'],
            'mail.mailers.compte_3' => ['transport' => 'array'],
        ]);
        Setting::put('require_approval', '0');
        Setting::put('orange_only', '0');
    }

    private function form(array $extra = []): array
    {
        return ResponseForm::normalize(array_merge([
            'enabled' => '1', 'title' => 'Avis', 'fields' => [['label' => 'Nom', 'type' => 'text']],
        ], $extra));
    }

    public function test_normalize_redirect_only_with_valid_url(): void
    {
        $this->assertSame('message', $this->form()['after_submit']);
        $this->assertSame('redirect', $this->form(['after_submit' => 'redirect', 'redirect_url' => 'https://exemple.fr/merci'])['after_submit']);
        // Adresse invalide ou dangereuse : on garde le message
        $this->assertSame('message', $this->form(['after_submit' => 'redirect', 'redirect_url' => 'javascript:alert(1)'])['after_submit']);
        $this->assertSame('message', $this->form(['after_submit' => 'redirect', 'redirect_url' => ''])['after_submit']);
        $this->assertNull(ResponseForm::redirectUrl($this->form(['redirect_url' => 'https://exemple.fr/merci'])));
    }

    public function test_view_redirects_or_shows_message(): void
    {
        $page = Page::create(['slug' => 'avis', 'is_published' => true, 'form' => $this->form(['after_submit' => 'redirect', 'redirect_url' => 'https://exemple.fr/merci'])]);
        $key = $page->form['fields'][0]['key'];
        $this->post(route('page.store', 'avis'), ['answers' => [$key => 'Zoé']])->assertRedirect('https://exemple.fr/merci');

        $page->update(['form' => $this->form(['thanks' => 'Merci beaucoup !'])]);
        $this->followingRedirects()->post(route('page.store', 'avis'), ['answers' => [$page->fresh()->form['fields'][0]['key'] => 'Léo']])
            ->assertSee('Merci beaucoup !');
    }

    public function test_email_form_redirects(): void
    {
        $propet = User::factory()->create();
        $form = $this->form(['after_submit' => 'redirect', 'redirect_url' => 'https://exemple.fr/merci']);
        $template = MessageTemplate::create(['name' => 'T', 'subject' => 's', 'body' => 'b', 'is_active' => true, 'form' => $form]);
        $campaign = Campaign::create(['user_id' => $propet->id, 'message_template_id' => $template->id, 'title' => 'L',
            'subject' => 's', 'body' => 'b', 'form' => $form, 'status' => CampaignStatus::Completed, 'total' => 1]);
        $recipient = $campaign->recipients()->create(['email' => 'client@orange.fr', 'status' => RecipientStatus::Sent]);

        $this->post(route('form.store', $recipient->token), ['answers' => [$form['fields'][0]['key'] => 'Zoé']])
            ->assertRedirect('https://exemple.fr/merci');
    }

    public function test_builder_shows_choice(): void
    {
        $propet = User::factory()->create();
        $this->actingAs($propet)->get(route('propet.templates.create'))->assertOk()
            ->assertSee('Rediriger vers une page')->assertSee('Afficher un message');
    }

    public function test_admin_assigns_several_accounts(): void
    {
        $admin = User::factory()->admin()->create();
        $agent = User::factory()->create(['name' => 'Alice']);

        $this->actingAs($admin)->put(route('admin.users.update', $agent), [
            'name' => 'Alice', 'email' => $agent->email, 'role' => 'propet', 'is_active' => '1', 'mailers' => ['compte_1', 'compte_3'],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['compte_1', 'compte_3'], $agent->fresh()->mailers);
        $this->actingAs($admin)->get(route('admin.users.edit', $agent))->assertSee('id="mailer_compte_3" class="form-check-input" checked', false);
        $this->actingAs($admin)->get(route('admin.users.index'))->assertSee('a@exemple.fr')->assertSee('c@exemple.fr');

        // Aucune case cochée : compte par défaut
        $this->actingAs($admin)->put(route('admin.users.update', $agent), [
            'name' => 'Alice', 'email' => $agent->email, 'role' => 'propet', 'is_active' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertNull($agent->fresh()->mailers);
        $this->assertNull($agent->fresh()->mailer);
    }

    public function test_list_emails_are_spread_across_accounts(): void
    {
        Mail::fake();
        MessageTemplate::create(['name' => 'M', 'subject' => 's', 'body' => 'b', 'is_active' => true, 'is_default' => true]);
        $agent = User::factory()->create(['mailers' => ['compte_1', 'compte_2']]);

        $this->actingAs($agent)->post('/propet/campagnes', [
            'title' => 'L', 'message_template_id' => MessageTemplate::first()->id,
            'emails' => 'c1@orange.fr, c2@orange.fr, c3@orange.fr, c4@orange.fr',
        ])->assertSessionHasNoErrors();

        Mail::assertSentCount(4);
        $byAccount = collect(Mail::sent(CampaignMail::class))->groupBy(fn ($m) => $m->mailer);
        $this->assertSame(2, $byAccount['compte_1']->count());
        $this->assertSame(2, $byAccount['compte_2']->count());
        // Chaque email porte l'adresse de son propre compte
        foreach ($byAccount as $key => $mails) {
            $from = $key === 'compte_1' ? 'a@exemple.fr' : 'b@exemple.fr';
            $mails->each(fn ($m) => $this->assertTrue($m->hasFrom($from)));
        }
    }

    public function test_send_next_uses_each_account_limit(): void
    {
        config(['queue.default' => 'database']);
        Mail::fake();
        Setting::put('per_minute', '1');
        MessageTemplate::create(['name' => 'M', 'subject' => 's', 'body' => 'b', 'is_active' => true, 'is_default' => true]);
        $agent = User::factory()->create(['mailers' => ['compte_1', 'compte_2']]);

        $this->actingAs($agent)->post('/propet/campagnes', [
            'title' => 'L', 'message_template_id' => MessageTemplate::first()->id,
            'emails' => 'c1@orange.fr, c2@orange.fr, c3@orange.fr, c4@orange.fr',
        ]);
        $campaign = Campaign::firstOrFail();

        // Limite 1/minute par compte, 2 comptes : 2 emails partent au premier clic
        $r = app(CampaignService::class)->sendNext($campaign);
        $this->assertSame(2, $r['sent']);
        $this->assertSame(2, $r['pending']);
        $this->assertGreaterThan(0, $r['wait']);
        $this->assertEqualsCanonicalizing(['compte_1', 'compte_2'], collect(Mail::sent(CampaignMail::class))->pluck('mailer')->all());
    }
}
