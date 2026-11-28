<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Photos de la fiche annonce : carrousel glissable, double toucher = favori,
 * visionneuse plein écran (public/js/fiche-photos.js). Le script s'appuie sur
 * ces attributs : ils doivent rester dans la page.
 */
class FichePhotosTest extends TestCase
{
    use RefreshDatabase;

    private function annonce(): Listing
    {
        $vendeur = User::create(['name' => 'Léa', 'email' => 'lea@ex.com', 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);
        $annonce = Listing::create([
            'user_id' => $vendeur->id, 'title' => 'Robe', 'description' => 'Description de test assez longue.',
            'price' => 10, 'currency' => 'EUR', 'listing_type' => 'achat', 'status' => 'published', 'territoire' => 'La Réunion',
        ]);
        $annonce->images()->create(['url' => 'https://example.com/1.jpg', 'order' => 0]);
        $annonce->images()->create(['url' => 'https://example.com/2.jpg', 'order' => 1]);

        return $annonce;
    }

    public function test_connecte_galerie_et_favori_au_double_toucher(): void
    {
        $annonce = $this->annonce();
        $fan = User::create(['name' => 'Tom', 'email' => 'tom@ex.com', 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);

        $this->actingAs($fan)->get(route('listings.show', $annonce))
            ->assertOk()
            ->assertSee('data-fiche-photos data-nb-photos="2"', false)
            ->assertSee('data-favori-url="' . route('account.favorites.toggle', $annonce) . '"', false)
            ->assertDontSee('data-connexion-url=', false)
            ->assertSee('style="touch-action:pan-x pan-y', false)
            ->assertSee('data-gallery-main data-index="1"', false)
            ->assertSee('id="favorite-toggle"', false)
            ->assertSee('aria-pressed="false"', false)
            // Visionneuse plein écran : une diapo par photo, chargée à la demande.
            ->assertSee('data-visionneuse', false)
            ->assertSee('style="touch-action:none;overscroll-behavior:contain"', false)
            ->assertSee('data-src="https://example.com/2.jpg"', false)
            ->assertSee('js/fiche-photos.js', false);
    }

    public function test_visiteur_est_envoye_a_la_connexion(): void
    {
        $annonce = $this->annonce();

        $this->get(route('listings.show', $annonce))
            ->assertOk()
            ->assertSee('data-connexion-url="' . route('login') . '"', false)
            ->assertDontSee('data-favori-url=', false)
            ->assertSee('data-visionneuse', false);
    }

    public function test_la_route_du_double_toucher_ajoute_le_favori(): void
    {
        $annonce = $this->annonce();
        $fan = User::create(['name' => 'Tom', 'email' => 'tom@ex.com', 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);

        $this->actingAs($fan)->postJson(route('account.favorites.toggle', $annonce))
            ->assertOk()->assertJson(['favorited' => true]);
        $this->assertTrue($fan->favorites()->where('listing_id', $annonce->id)->exists());
    }
}
