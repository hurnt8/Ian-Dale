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

    public function test_worker_is_scheduled_every_minute(): void
    {
        Artisan::call('schedule:list');
        $this->assertStringContainsString('queue:work', Artisan::output());
    }
}
