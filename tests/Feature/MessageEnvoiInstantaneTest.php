<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\Message;
use App\Models\Notification;
use App\Models\User;
use App\Support\MessageModeration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Envoi instantané d'un message (sans recharger la page) : le formulaire de
 * la conversation est envoyé avec « Accept: application/json ». Mêmes règles
 * que l'envoi classique, seule la réponse change.
 */
class MessageEnvoiInstantaneTest extends TestCase
{
    use RefreshDatabase;

    private const JSON = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];

    private function membre(string $nom, string $email): User
    {
        return User::create(['name' => $nom, 'email' => $email, 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);
    }

    private function annonce(User $vendeur): Listing
    {
        return Listing::create(['user_id' => $vendeur->id, 'title' => 'Robe rouge', 'description' => 'Description de test assez longue.', 'price' => 15, 'status' => 'published', 'listing_type' => 'achat', 'territoire' => 'La Réunion']);
    }

    public function test_envoi_json_renvoie_la_bulle_de_la_page_et_son_numero(): void
    {
        $vendeur = $this->membre('Léa', 'lea@ex.com');
        $acheteur = $this->membre('Paul', 'paul@ex.com');
        $annonce = $this->annonce($vendeur);

        $rep = $this->actingAs($acheteur)->withHeaders(self::JSON)
            ->post(route('account.messages.store', ['listing' => $annonce, 'user' => $vendeur]), ['body' => 'Toujours disponible ?']);

        $message = Message::sole();
        $rep->assertCreated()
            ->assertJsonPath('id', $message->id)
            ->assertJsonPath('jour', now()->toDateString())
            ->assertJsonPath('reponses_rapides', true);

        $html = $rep->json('html');
        $this->assertStringContainsString('data-message-id="' . $message->id . '"', $html);
        $this->assertStringContainsString('Toujours disponible ?', $html);
        $this->assertStringContainsString('bg-teal-600', $html, 'Bulle « à moi » : même style que la page.');
        $this->assertStringContainsString('Aujourd’hui', (string) $rep->json('separateur'));

        // La même bulle que celle de la page (gabarit partagé).
        $page = $this->actingAs($acheteur)->get(route('account.messages.show', ['listing' => $annonce, 'user' => $vendeur]))->getContent();
        $this->assertStringContainsString('data-message-id="' . $message->id . '"', $page);
        $this->assertStringContainsString(trim(explode('data-message-id', $html)[0]), $page);

        // Deuxième message du jour : pas de nouveau séparateur.
        $this->actingAs($acheteur)->withHeaders(self::JSON)
            ->post(route('account.messages.store', ['listing' => $annonce, 'user' => $vendeur]), ['body' => 'Merci'])
            ->assertCreated()->assertJsonPath('separateur', null);
    }

    public function test_envoi_json_avec_photo_et_reponse_a_un_message(): void
    {
        Storage::fake('public');
        $lea = $this->membre('Léa', 'lea@ex.com');
        $paul = $this->membre('Paul', 'paul@ex.com');
        $question = Message::create(['sender_id' => $paul->id, 'receiver_id' => $lea->id, 'body' => 'Elle taille comment ?']);

        $rep = $this->actingAs($lea)->withHeaders(self::JSON)->post(route('account.messages.store.general', $paul), [
            'body' => 'Du 38',
            'reply_to_id' => $question->id,
            'attachment' => UploadedFile::fake()->image('robe.jpg'),
        ])->assertCreated();

        $message = Message::latest('id')->first();
        $this->assertSame($question->id, $message->reply_to_id);
        $this->assertTrue($message->hasAttachment());
        $this->assertStringContainsString('data-aller-a="' . $question->id . '"', $rep->json('html'));
        $this->assertStringContainsString($message->attachmentUrl(), $rep->json('html'));
        $this->assertNull($rep->json('separateur'), 'Déjà un message aujourd’hui.');
    }

    public function test_notification_et_email_toujours_crees_en_json(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $lea = $this->membre('Léa', 'lea@ex.com');
        $paul = $this->membre('Paul', 'paul@ex.com');

        $this->actingAs($lea)->withHeaders(self::JSON)
            ->post(route('account.messages.store.general', $paul), ['body' => 'Coucou'])->assertCreated();

        $this->assertTrue(Notification::where('user_id', $paul->id)->where('type', 'message_received')->exists());
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SendMessageReceivedEmail::class);
    }

    public function test_moderation_paiement_refuse_en_json_avec_le_message_de_la_page(): void
    {
        config(['features.moderation_keyword_block' => true, 'features.moderation_block_mode' => 'A']);
        $lea = $this->membre('Léa', 'lea@ex.com');
        $paul = $this->membre('Paul', 'paul@ex.com');

        $this->actingAs($lea)->withHeaders(self::JSON)
            ->post(route('account.messages.store.general', $paul), ['body' => 'tu peux me payer par paypal ?'])
            ->assertStatus(422)
            ->assertJsonPath('moderation', 'paiement')
            ->assertJsonPath('message', MessageModeration::PAYMENT_WARNING_TITLE)
            ->assertJsonPath('lignes', MessageModeration::paymentWarningLines());
        $this->assertSame(0, Message::count());

        // « Envoyer quand même » : le message part, signalé.
        $this->actingAs($lea)->withHeaders(self::JSON)
            ->post(route('account.messages.store.general', $paul), ['body' => 'tu peux me payer par paypal ?', 'moderation_confirm' => '1'])
            ->assertCreated();
        $this->assertSame('payment_forced', Message::sole()->flag_kind);
    }

    public function test_moderation_option_b_refuse_en_json(): void
    {
        config(['features.moderation_keyword_block' => true, 'features.moderation_block_mode' => 'B']);
        $lea = $this->membre('Léa', 'lea@ex.com');
        $paul = $this->membre('Paul', 'paul@ex.com');

        $this->actingAs($lea)->withHeaders(self::JSON)
            ->post(route('account.messages.store.general', $paul), ['body' => 'paiement par wero ?'])
            ->assertStatus(422)
            ->assertJsonPath('message', MessageModeration::PAYMENT_WARNING_TITLE . ". Utilise le paiement sécurisé Swap'Îles ou les espèces en main propre.");
        $this->assertSame(0, Message::count());
    }

    public function test_validation_refusee_en_json(): void
    {
        $lea = $this->membre('Léa', 'lea@ex.com');
        $paul = $this->membre('Paul', 'paul@ex.com');

        $this->actingAs($lea)->withHeaders(self::JSON)
            ->post(route('account.messages.store.general', $paul), ['body' => ''])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Écris un message ou ajoute une photo/vidéo.')
            ->assertJsonPath('erreur', 'Écris un message ou ajoute une photo/vidéo.');
        $this->assertSame(0, Message::count());
    }

    public function test_membre_bloque_refuse_en_json_403(): void
    {
        $lea = $this->membre('Léa', 'lea@ex.com');
        $paul = $this->membre('Paul', 'paul@ex.com');
        $paul->blockedUsers()->attach($lea->id);

        $this->actingAs($lea)->withHeaders(self::JSON)
            ->post(route('account.messages.store.general', $paul), ['body' => 'Coucou'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Vous ne pouvez plus échanger avec ce membre.');

        $this->actingAs($paul)->withHeaders(self::JSON)
            ->post(route('account.messages.store.general', $lea), ['body' => 'Coucou'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Vous avez bloqué ce membre. Débloquez-le depuis son profil pour lui écrire.');

        $this->assertSame(0, Message::count());
    }

    public function test_envoi_classique_redirige_toujours_comme_avant(): void
    {
        $vendeur = $this->membre('Léa', 'lea@ex.com');
        $acheteur = $this->membre('Paul', 'paul@ex.com');
        $annonce = $this->annonce($vendeur);

        $this->actingAs($acheteur)
            ->post(route('account.messages.store', ['listing' => $annonce, 'user' => $vendeur]), ['body' => 'Bonjour'])
            ->assertRedirect(route('account.messages.show', ['listing' => $annonce, 'user' => $vendeur]));
        $this->assertSame(1, Message::count());

        // Erreur classique : retour à la page avec l'erreur en session (pas de JSON).
        $this->actingAs($acheteur)->from(route('account.messages.show', ['listing' => $annonce, 'user' => $vendeur]))
            ->post(route('account.messages.store', ['listing' => $annonce, 'user' => $vendeur]), ['body' => ''])
            ->assertRedirect()->assertSessionHasErrors('body');
    }

    public function test_reponses_rapides_retirees_quand_la_conversation_est_lancee(): void
    {
        $lea = $this->membre('Léa', 'lea@ex.com');
        $paul = $this->membre('Paul', 'paul@ex.com');
        for ($i = 0; $i < \App\Http\Controllers\Account\MessageController::REPONSES_RAPIDES_MAX_MESSAGES; $i++) {
            Message::create(['sender_id' => $paul->id, 'receiver_id' => $lea->id, 'body' => 'Message ' . $i]);
        }

        $this->actingAs($lea)->withHeaders(self::JSON)
            ->post(route('account.messages.store.general', $paul), ['body' => 'Merci !'])
            ->assertCreated()->assertJsonPath('reponses_rapides', false);
    }

    public function test_la_page_charge_l_envoi_instantane(): void
    {
        $lea = $this->membre('Léa', 'lea@ex.com');
        $paul = $this->membre('Paul', 'paul@ex.com');

        $this->actingAs($lea)->get(route('account.messages.show.general', $paul))->assertOk()
            ->assertSee('id="compose-form"', false)
            ->assertSee('data-fil-vide', false)
            ->assertSee("'Accept': 'application/json'", false);
    }
}
