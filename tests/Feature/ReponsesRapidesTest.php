<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\Message;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Réponses rapides dans une conversation : puces selon le rôle (acheteur,
 * vendeur, message direct), envoyées par le formulaire normal.
 */
class ReponsesRapidesTest extends TestCase
{
    use RefreshDatabase;

    private function membre(string $nom): User
    {
        return User::create(['name' => $nom, 'email' => mb_strtolower($nom) . '@ex.com', 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion', 'email_verified_at' => now()]);
    }

    private function annonce(User $vendeur, array $attrs = []): Listing
    {
        return Listing::create(array_merge([
            'user_id' => $vendeur->id, 'title' => 'Vélo', 'description' => 'Description de test assez longue.', 'price' => 30,
            'status' => 'published', 'listing_type' => 'achat', 'territoire' => 'La Réunion',
            'requires_online_payment' => false, 'allows_hand_delivery' => true, 'pickup_enabled' => true,
            'allows_colissimo' => false,
        ], $attrs));
    }

    private function page(User $moi, Listing $annonce, User $autre)
    {
        return $this->actingAs($moi)->get(route('account.messages.show', ['listing' => $annonce, 'user' => $autre]))->assertOk();
    }

    public function test_puces_acheteur(): void
    {
        $lea = $this->membre('Lea');
        $paul = $this->membre('Paul');
        $velo = $this->annonce($lea);

        $this->page($paul, $velo, $lea)
            ->assertSee('aria-label="Réponses rapides"', false)
            ->assertSee('aria-label="Réponses rapides"', false)
            ->assertSee('Toujours disponible ?')
            ->assertSee('Je le prends !')
            ->assertSee('C’est votre dernier prix ?')
            ->assertSee('On peut se voir où ?')
            ->assertSee('Merci !')
            ->assertDontSee('Vous envoyez par Colissimo ?')
            ->assertDontSee('Oui, toujours disponible ✅')
            ->assertDontSee('Je vous envoie le lien pour payer');

        $velo->update(['allows_colissimo' => true]);
        $this->page($paul, $velo, $lea)->assertSee('Vous envoyez par Colissimo ?');
    }

    public function test_puces_vendeur(): void
    {
        $lea = $this->membre('Lea');
        $paul = $this->membre('Paul');
        $velo = $this->annonce($lea, ['allows_colissimo' => true]);
        Message::create(['listing_id' => $velo->id, 'sender_id' => $paul->id, 'receiver_id' => $lea->id, 'body' => 'Bonjour']);

        $this->page($lea, $velo, $paul)
            ->assertSee('Oui, toujours disponible ✅')
            ->assertSee('Désolé, c’est vendu')
            ->assertSee('Je vous envoie le lien pour payer')
            ->assertSee('On se voit où ?')
            ->assertSee('Merci !')
            ->assertDontSee('Toujours disponible ?')
            ->assertDontSee('Je le prends !')
            ->assertDontSee('Vous envoyez par Colissimo ?');
    }

    public function test_annonce_vendue_masque_la_disponibilite(): void
    {
        $lea = $this->membre('Lea');
        $paul = $this->membre('Paul');
        $velo = $this->annonce($lea, ['status' => 'sold']);

        $this->page($paul, $velo, $lea)
            ->assertDontSee('Toujours disponible ?')
            ->assertDontSee('Je le prends !')
            ->assertSee('Merci !');
        $this->page($lea, $velo, $paul)
            ->assertDontSee('Oui, toujours disponible ✅')
            ->assertSee('Désolé, c’est vendu');
    }

    public function test_message_direct_puces_neutres(): void
    {
        $lea = $this->membre('Lea');
        $paul = $this->membre('Paul');

        $this->actingAs($paul)->get(route('account.messages.show.general', $lea))->assertOk()
            ->assertSee('aria-label="Réponses rapides"', false)
            ->assertSee('Bonjour !')
            ->assertSee('Merci !')
            ->assertDontSee('Toujours disponible ?')
            ->assertDontSee('Oui, toujours disponible ✅');
    }

    public function test_puces_masquees_apres_plusieurs_messages(): void
    {
        $lea = $this->membre('Lea');
        $paul = $this->membre('Paul');
        $velo = $this->annonce($lea);

        for ($i = 0; $i < 6; $i++) {
            Message::create(['listing_id' => $velo->id, 'sender_id' => $i % 2 ? $lea->id : $paul->id, 'receiver_id' => $i % 2 ? $paul->id : $lea->id, 'body' => 'Message ' . $i]);
        }
        $this->page($paul, $velo, $lea)->assertSee('aria-label="Réponses rapides"', false);

        Message::create(['listing_id' => $velo->id, 'sender_id' => $paul->id, 'receiver_id' => $lea->id, 'body' => 'Encore un']);
        $this->page($paul, $velo, $lea)->assertDontSee('aria-label="Réponses rapides"', false)->assertDontSee('Toujours disponible ?');
    }

    public function test_pas_de_puces_si_membre_bloque(): void
    {
        $lea = $this->membre('Lea');
        $paul = $this->membre('Paul');
        $velo = $this->annonce($lea);
        $this->actingAs($paul)->post(route('users.block.toggle', $lea));
        $this->assertTrue($paul->fresh()->hasBlocked($lea));

        $this->page($paul, $velo, $lea)->assertDontSee('aria-label="Réponses rapides"', false);
    }

    public function test_une_puce_passe_par_l_envoi_normal(): void
    {
        $lea = $this->membre('Lea');
        $paul = $this->membre('Paul');
        $velo = $this->annonce($lea);

        // La page envoie la puce par le formulaire de saisie (champ « body »).
        $page = $this->page($paul, $velo, $lea);
        $page->assertSee('action="' . route('account.messages.store', ['listing' => $velo, 'user' => $lea]) . '"', false)
            ->assertSee('data-reponse-rapide="Toujours disponible ?"', false);

        $this->actingAs($paul)
            ->post(route('account.messages.store', ['listing' => $velo, 'user' => $lea]), ['body' => 'Toujours disponible ?'])
            ->assertRedirect(route('account.messages.show', ['listing' => $velo, 'user' => $lea]));

        $this->assertDatabaseHas('messages', [
            'listing_id' => $velo->id, 'sender_id' => $paul->id, 'receiver_id' => $lea->id,
            'body' => 'Toujours disponible ?', 'flag_kind' => null,
        ]);
        $this->assertTrue(Notification::where('user_id', $lea->id)->where('type', 'message_received')->exists());

        // Message vendeur « lien pour payer » : pas bloqué par la modération.
        $this->actingAs($lea)
            ->post(route('account.messages.store', ['listing' => $velo, 'user' => $paul]), ['body' => 'Je vous envoie le lien pour payer'])
            ->assertRedirect();
        $this->assertDatabaseHas('messages', ['sender_id' => $lea->id, 'body' => 'Je vous envoie le lien pour payer', 'flag_kind' => null]);
    }
}
