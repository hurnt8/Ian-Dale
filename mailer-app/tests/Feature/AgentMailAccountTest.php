<?php

namespace Tests\Feature;

use App\Mail\CampaignMail;
use App\Models\Campaign;
use App\Models\MessageTemplate;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Chaque agent envoie ses listes avec son propre compte d'envoi (déclaré dans le .env). */
class AgentMailAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Équivalent de MAIL_ACCOUNT_1_… et MAIL_ACCOUNT_2_… dans le .env
        config([
            'mail.accounts' => [
                'compte_1' => ['label' => 'Agent Paris', 'from_address' => 'paris@exemple.fr', 'from_name' => 'Agence de Paris'],
                'compte_2' => ['label' => 'Agent Lyon', 'from_address' => 'lyon@exemple.fr', 'from_name' => null],
            ],
            'mail.mailers.compte_1' => ['transport' => 'array'],
            'mail.mailers.compte_2' => ['transport' => 'array'],
        ]);
        Setting::put('require_approval', '0');
        Setting::put('orange_only', '0');
        MessageTemplate::create(['name' => 'M', 'subject' => 's', 'body' => 'b', 'is_active' => true, 'is_default' => true]);
    }

    public function test_admin_assigns_an_account_to_an_agent(): void
    {
        $admin = User::factory()->admin()->create();
        $agent = User::factory()->create(['name' => 'Alice']);

        $this->actingAs($admin)->get(route('admin.users.edit', $agent))->assertOk()
            ->assertSee("Adresses d'envoi", false)->assertSee('Agent Paris — paris@exemple.fr')->assertDontSee('PASSWORD');

        $this->actingAs($admin)->put(route('admin.users.update', $agent), [
            'name' => 'Alice', 'email' => $agent->email, 'role' => 'propet', 'is_active' => '1', 'mailers' => ['compte_1'],
        ])->assertSessionHasNoErrors();
        $this->assertSame('compte_1', $agent->fresh()->mailer);

        // Un compte qui n'existe pas dans le .env est refusé
        $this->actingAs($admin)->put(route('admin.users.update', $agent), [
            'name' => 'Alice', 'email' => $agent->email, 'role' => 'propet', 'is_active' => '1', 'mailers' => ['compte_9'],
        ])->assertSessionHasErrors('mailers.0');

        $this->actingAs($admin)->get(route('admin.users.index'))->assertSee('paris@exemple.fr');
    }

    public function test_each_agent_sends_with_own_account_and_sender(): void
    {
        Mail::fake();
        $alice = User::factory()->create(['mailer' => 'compte_1']);
        $bob = User::factory()->create(['mailer' => 'compte_2']);
        $zoe = User::factory()->create(); // aucun compte : compte par défaut

        foreach ([$alice, $bob, $zoe] as $i => $agent) {
            $this->actingAs($agent)->post('/propet/campagnes', [
                'title' => "Liste $i", 'message_template_id' => MessageTemplate::first()->id, 'emails' => "client$i@orange.fr",
            ])->assertSessionHasNoErrors();
        }

        Mail::assertSent(CampaignMail::class, fn (CampaignMail $m) => $m->hasTo('client0@orange.fr')
            && $m->mailer === 'compte_1' && $m->hasFrom('paris@exemple.fr', 'Agence de Paris'));
        Mail::assertSent(CampaignMail::class, fn (CampaignMail $m) => $m->hasTo('client1@orange.fr')
            && $m->mailer === 'compte_2' && $m->hasFrom('lyon@exemple.fr'));
        Mail::assertSent(CampaignMail::class, fn (CampaignMail $m) => $m->hasTo('client2@orange.fr')
            && $m->mailer === null && $m->hasFrom(config('mail.from.address')));
    }

    public function test_account_removed_from_env_falls_back_to_default(): void
    {
        Mail::fake();
        $agent = User::factory()->create(['mailer' => 'compte_7']); // n'existe plus dans le .env

        $this->actingAs($agent)->post('/propet/campagnes', [
            'title' => 'L', 'message_template_id' => MessageTemplate::first()->id, 'emails' => 'x@orange.fr',
        ]);

        Mail::assertSent(CampaignMail::class, fn (CampaignMail $m) => $m->mailer === null && $m->hasFrom(config('mail.from.address')));
        $this->assertSame(1, Campaign::first()->stats()['sent']);
    }

    public function test_per_minute_limit_is_counted_per_account(): void
    {
        config(['queue.default' => 'database']);
        Mail::fake();
        Setting::put('per_minute', '1');
        $alice = User::factory()->create(['mailer' => 'compte_1']);
        $bob = User::factory()->create(['mailer' => 'compte_2']);

        foreach ([$alice, $bob] as $agent) {
            $this->actingAs($agent)->post('/propet/campagnes', [
                'title' => 'L', 'message_template_id' => MessageTemplate::first()->id, 'emails' => "a{$agent->id}@orange.fr, b{$agent->id}@orange.fr",
            ]);
        }

        // Limite = 1 par minute, mais par compte : Alice ET Bob envoient chacun 1 email la 1re minute
        $this->artisan('queue:work', ['--stop-when-empty' => true, '--max-time' => 55, '--sleep' => 0]);
        Mail::assertSentCount(2);
        Mail::assertSent(CampaignMail::class, fn ($m) => $m->mailer === 'compte_1');
        Mail::assertSent(CampaignMail::class, fn ($m) => $m->mailer === 'compte_2');
    }
}
