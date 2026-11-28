<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * « Tirer vers le bas pour rafraîchir » : la mise en page pose le repère
 * [data-tirer-rafraichir] sur les listes (accueil, lives, notifications,
 * favoris, profils…), jamais sur le paiement ni la connexion.
 */
class TirerPourRafraichirTest extends TestCase
{
    use RefreshDatabase;

    private const REPERE = '<span data-tirer-rafraichir hidden></span>';

    private function membre(array $plus = []): User
    {
        return User::create(array_merge([
            'name' => 'Membre', 'email' => 'm_'.uniqid().'@ex.com',
            'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion',
        ], $plus));
    }

    public function test_repere_present_sur_les_listes_publiques(): void
    {
        $this->get('/')->assertOk()->assertSee(self::REPERE, false);
        $this->get(route('live.index'))->assertOk()->assertSee(self::REPERE, false);
        $this->get(route('profiles.show', $this->membre()))->assertOk()->assertSee(self::REPERE, false);
    }

    public function test_repere_present_sur_les_listes_du_compte(): void
    {
        $moi = $this->membre();

        $this->actingAs($moi)->get(route('account.notifications.index'))->assertOk()->assertSee(self::REPERE, false);
        $this->actingAs($moi)->get(route('account.favorites.index'))->assertOk()->assertSee(self::REPERE, false);
    }

    public function test_repere_absent_du_paiement_et_de_la_connexion(): void
    {
        $this->get(route('login'))->assertOk()->assertDontSee(self::REPERE, false);

        $vendeur = $this->membre([
            'stripe_account_id' => 'acct_x', 'stripe_charges_enabled' => true,
            'stripe_payouts_enabled' => true, 'stripe_details_submitted' => true,
            'address_line1' => '10 rue des Îles', 'postal_code' => '97400', 'city' => 'Saint-Denis',
        ]);
        $annonce = Listing::create([
            'user_id' => $vendeur->id, 'title' => 'Sac', 'price' => 7.00,
            'status' => 'published', 'listing_type' => 'achat', 'territoire' => 'La Réunion',
            'requires_online_payment' => true, 'allows_hand_delivery' => true,
            'allows_colissimo' => true, 'pickup_enabled' => true,
        ]);

        $this->actingAs($this->membre())->get(route('checkout.show', $annonce))
            ->assertOk()->assertDontSee(self::REPERE, false);
    }
}
