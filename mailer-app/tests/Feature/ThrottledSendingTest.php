<?php

namespace Tests\Feature;

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\MessageTemplate;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Au-delà du débit par minute, les emails restants ne sont pas perdus :
 * ils partent aux passages suivants du worker (planifié chaque minute).
 */
class ThrottledSendingTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_emails_are_sent_over_several_minutes(): void
    {
        config(['queue.default' => 'database']);
        Mail::fake();
        Setting::put('require_approval', '0');
        Setting::put('orange_only', '0');
        Setting::put('per_minute', '2');
        MessageTemplate::create(['name' => 'M', 'subject' => 's', 'body' => 'b', 'is_active' => true, 'is_default' => true]);
        $propet = User::factory()->create();

        $emails = collect(range(1, 5))->map(fn ($i) => "client$i@orange.fr")->implode(', ');
        $this->actingAs($propet)->post('/propet/campagnes', [
            'title' => 'Grosse liste', 'message_template_id' => MessageTemplate::first()->id, 'emails' => $emails,
        ])->assertSessionHasNoErrors();
        $campaign = Campaign::firstOrFail();

        $run = fn () => Artisan::call('queue:work', ['--stop-when-empty' => true, '--max-time' => 55, '--sleep' => 0]);

        // 1re minute : seulement 2 envoyés, les autres attendent (et la page l'explique)
        $run();
        $this->assertSame(2, $campaign->stats()['sent']);
        $this->assertSame(3, $campaign->stats()['pending']);
        $this->actingAs($propet)->get(route('propet.campaigns.show', $campaign))->assertSee('Envoi en cours')->assertSee('2 par minute');

        // Minutes suivantes : le reste part, rien n'est perdu
        foreach (range(1, 5) as $minute) {
            $this->travel(1)->minutes(); // passage suivant de la tâche cron
            $run();
        }

        $this->assertSame(5, $campaign->stats()['sent']);
        $this->assertSame(CampaignStatus::Completed, $campaign->fresh()->status);
    }

    public function test_send_next_button_sends_the_rest_without_worker(): void
    {
        config(['queue.default' => 'database']); // aucun worker ne tourne dans ce test
        Mail::fake();
        Setting::put('require_approval', '0');
        Setting::put('orange_only', '0');
        Setting::put('per_minute', '2');
        MessageTemplate::create(['name' => 'M', 'subject' => 's', 'body' => 'b', 'is_active' => true, 'is_default' => true]);
        $propet = User::factory()->create();
        $other = User::factory()->create();

        $emails = collect(range(1, 5))->map(fn ($i) => "client$i@orange.fr")->implode(', ');
        $this->actingAs($propet)->post('/propet/campagnes', [
            'title' => 'Liste', 'message_template_id' => MessageTemplate::first()->id, 'emails' => $emails,
        ]);
        $campaign = Campaign::firstOrFail();
        $show = route('propet.campaigns.show', $campaign);
        $button = route('propet.campaigns.send-next', $campaign);

        $this->actingAs($propet)->get($show)->assertSee('Envoyer la suite');
        $this->actingAs($other)->post($button)->assertForbidden();

        // 1er clic : 2 emails (limite par minute), 2e clic immédiat : rien, il faut attendre
        $this->actingAs($propet)->from($show)->post($button)->assertRedirect($show)->assertSessionHas('success', fn ($m) => str_contains($m, '2 email(s) envoyé(s)') && str_contains($m, 'reste 3'));
        $this->actingAs($propet)->from($show)->post($button)->assertSessionHas('success', fn ($m) => str_contains($m, '0 email(s) envoyé(s)') && str_contains($m, 'seconde'));
        $this->assertSame(2, $campaign->stats()['sent']);

        // Une minute plus tard, nouveaux clics jusqu'au bout
        $this->travel(61)->seconds();
        $this->actingAs($propet)->post($button);
        $this->travel(61)->seconds();
        $this->actingAs($propet)->post($button)->assertSessionHas('success', fn ($m) => str_contains($m, 'Tous les emails de la liste sont partis'));

        $this->assertSame(5, $campaign->stats()['sent']);
        $this->assertSame(CampaignStatus::Completed, $campaign->fresh()->status);

        // Si le worker passe ensuite, il ne renvoie rien en double
        $this->travel(5)->minutes();
        Artisan::call('queue:work', ['--stop-when-empty' => true, '--max-time' => 55, '--sleep' => 0]);
        Mail::assertSentCount(5);
    }

    public function test_worker_is_scheduled_every_minute(): void
    {
        Artisan::call('schedule:list');
        $this->assertStringContainsString('queue:work', Artisan::output());
    }
}
