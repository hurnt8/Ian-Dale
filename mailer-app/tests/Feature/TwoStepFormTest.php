<?php

namespace Tests\Feature;

use App\Enums\CampaignStatus;
use App\Enums\RecipientStatus;
use App\Models\Campaign;
use App\Models\MessageTemplate;
use App\Models\Page;
use App\Models\Response;
use App\Models\User;
use App\Support\ResponseForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Formulaire configurable en deux étapes, avec le texte du bouton « étape suivante » choisi. */
class TwoStepFormTest extends TestCase
{
    use RefreshDatabase;

    private function twoStepInput(array $extra = []): array
    {
        return array_merge([
            'enabled' => '1', 'title' => 'Inscription', 'two_steps' => '1', 'next_label' => 'Je continue',
            'submit_label' => 'Valider mon inscription',
            'fields' => [
                ['label' => 'Votre nom', 'type' => 'text', 'required' => '1', 'step' => '1'],
                ['label' => 'Votre note', 'type' => 'rating', 'required' => '1', 'step' => '2'],
            ],
        ], $extra);
    }

    public function test_normalize_keeps_two_steps_and_button_names(): void
    {
        $form = ResponseForm::normalize($this->twoStepInput());

        $this->assertTrue($form['two_steps']);
        $this->assertSame('Je continue', $form['next_label']);
        $this->assertSame('Valider mon inscription', $form['submit_label']);
        $this->assertSame([1, 2], array_column($form['fields'], 'step'));

        // Toutes les questions dans la même étape : retour à une seule étape
        $single = ResponseForm::normalize($this->twoStepInput(['fields' => [
            ['label' => 'A', 'type' => 'text', 'step' => '2'], ['label' => 'B', 'type' => 'text', 'step' => '2'],
        ]]));
        $this->assertFalse($single['two_steps']);
        $this->assertSame([1, 1], array_column($single['fields'], 'step'));
    }

    public function test_propet_configures_two_steps_and_recipient_sees_them(): void
    {
        $propet = User::factory()->create();
        $this->actingAs($propet)->get(route('propet.templates.create'))->assertOk()
            ->assertSee('Formulaire en deux étapes')->assertSee("Texte du bouton pour passer à l'étape 2", false);

        $this->actingAs($propet)->post(route('propet.templates.store'), [
            'name' => 'Inscription', 'subject' => 's', 'body' => 'b {lien}', 'is_active' => '1', 'form' => $this->twoStepInput(),
        ])->assertSessionHasNoErrors();
        $template = MessageTemplate::firstOrFail();

        $this->actingAs($propet)->get(route('preview.form', $template))->assertOk()
            ->assertDontSee('sur 2') // plus d'indicateur « Étape 1 sur 2 » en haut
            ->assertSeeInOrder(['Votre nom', 'Je continue', 'Votre note'])
            ->assertDontSee('type="submit"', false); // formulaire de l'email : pas de bouton d'envoi (choix voulu)

        // Une vue en deux étapes, elle, garde son bouton d'envoi
        $page = Page::create(['slug' => 'inscription', 'is_published' => true, 'form' => ResponseForm::normalize($this->twoStepInput())]);
        $this->get(route('page.show', $page->slug))->assertOk()
            ->assertSeeInOrder(['Votre nom', 'Je continue', 'Votre note', 'Valider mon inscription']);
    }

    public function test_email_form_has_no_submit_button_and_two_steps_submit_works(): void
    {
        $propet = User::factory()->create();
        $form = ResponseForm::normalize($this->twoStepInput());
        $template = MessageTemplate::create(['name' => 'T', 'subject' => 's', 'body' => 'b', 'is_active' => true, 'form' => $form]);
        $campaign = Campaign::create(['user_id' => $propet->id, 'message_template_id' => $template->id, 'title' => 'L',
            'subject' => 's', 'body' => 'b', 'form' => $form, 'status' => CampaignStatus::Completed, 'total' => 1]);
        $recipient = $campaign->recipients()->create(['email' => 'client@orange.fr', 'status' => RecipientStatus::Sent]);
        [$nom, $note] = array_column($form['fields'], 'key');

        $this->get(route('form.show', $recipient->token))->assertOk()
            ->assertSee('Je continue')->assertDontSee('type="submit"', false);

        // Étape 2 oubliée : erreur, et la page rouvre directement l'étape 2
        $this->from(route('form.show', $recipient->token))
            ->post(route('form.store', $recipient->token), ['answers' => [$nom => 'Zoé']])
            ->assertSessionHasErrors("answers.$note");
        $this->get(route('form.show', $recipient->token))->assertSee('show(2, false)', false);

        // Tout rempli : réponse enregistrée
        $this->post(route('form.store', $recipient->token), ['answers' => [$nom => 'Zoé', $note => 4]])->assertSessionHasNoErrors();
        $this->assertSame('Zoé', collect(Response::firstOrFail()->answers)->firstWhere('key', $nom)['value']);
    }

    public function test_single_step_form_is_unchanged(): void
    {
        $page = Page::create(['slug' => 'avis', 'is_published' => true, 'form' => ResponseForm::normalize([
            'enabled' => true, 'title' => 'Avis', 'fields' => [['label' => 'Nom', 'type' => 'text']],
        ])]);

        $this->get(route('page.show', $page->slug))->assertOk()
            ->assertDontSee('sur 2')->assertDontSee('data-next', false)
            ->assertSee('<button type="submit" class="pub-submit">Envoyer ma réponse</button>', false);
    }
}
