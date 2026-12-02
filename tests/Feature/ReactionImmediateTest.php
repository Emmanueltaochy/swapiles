<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Réaction immédiate (seuil de Doherty) : resources/js/optimiste.js change
 * l'écran sans attendre le serveur, puis s'aligne sur sa réponse JSON.
 * Ces tests gardent le contrat entre le serveur et ce script.
 */
class ReactionImmediateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function membre(string $nom): User
    {
        return User::create([
            'name' => $nom,
            'email' => strtolower($nom) . uniqid() . '@ex.com',
            'password' => bcrypt('secret1234'),
            'territoire' => 'La Réunion',
        ]);
    }

    private function annonce(User $vendeur, array $en_plus = []): Listing
    {
        return Listing::create($en_plus + [
            'user_id' => $vendeur->id,
            'title' => 'Robe fleurie',
            'description' => 'Description de test suffisamment longue.',
            'price' => 20,
            'currency' => 'EUR',
            'listing_type' => 'achat',
            'status' => 'published',
            'territoire' => 'La Réunion',
            'category_level1' => 'femme',
        ]);
    }

    public function test_le_script_est_charge_par_l_application(): void
    {
        $this->assertStringContainsString("import './optimiste';", file_get_contents(resource_path('js/app.js')));

        $js = file_get_contents(resource_path('js/optimiste.js'));
        $this->assertStringContainsString('Pas de connexion, réessaie', $js);
        $this->assertStringContainsString('prefers-reduced-motion', $js);
    }

    public function test_la_bascule_favori_renvoie_l_etat_pour_se_recaler(): void
    {
        $vendeur = $this->membre('Vendeur');
        $acheteur = $this->membre('Acheteur');
        $annonce = $this->annonce($vendeur);

        $this->actingAs($acheteur)->postJson(route('account.favorites.toggle', $annonce))
            ->assertOk()->assertExactJson(['favorited' => true, 'count' => 1]);
        $this->actingAs($acheteur)->postJson(route('account.favorites.toggle', $annonce))
            ->assertOk()->assertExactJson(['favorited' => false, 'count' => 0]);
    }

    public function test_la_bascule_suivre_renvoie_l_etat_pour_se_recaler(): void
    {
        $vendeur = $this->membre('Vendeur');
        $acheteur = $this->membre('Acheteur');

        $this->actingAs($acheteur)->postJson(route('account.seller-follow.toggle', $vendeur))
            ->assertOk()->assertExactJson(['following' => true, 'count' => 1]);
        $this->actingAs($acheteur)->postJson(route('account.seller-follow.toggle', $vendeur))
            ->assertOk()->assertExactJson(['following' => false, 'count' => 0]);
    }

    public function test_le_formulaire_d_offre_bloque_le_double_envoi(): void
    {
        $vendeur = $this->membre('Vendeur');
        $acheteur = $this->membre('Acheteur');
        $annonce = $this->annonce($vendeur, ['allows_offers' => true]);

        $this->actingAs($acheteur)->get(route('listings.show', $annonce))
            ->assertOk()
            ->assertSee('data-envoi-unique="Envoi de ton offre…"', false);
    }
}
