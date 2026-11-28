<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\LiveSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Mini-lecteur du live (resources/js/mini-live.js) : le conteneur gardé par
 * Turbo est dans la mise en page, et seule la page d'un live en direct vue
 * par un spectateur le déclenche.
 */
class MiniLecteurLiveTest extends TestCase
{
    use RefreshDatabase;

    private User $vendeur;

    private User $spectateur;

    protected function setUp(): void
    {
        parent::setUp();
        config(['live.ouvert_a_tous' => true]);
        $this->vendeur = $this->user('vendeuse@ex.com', 'Lina');
        $this->spectateur = $this->user('kevin@ex.com', 'Kévin');
    }

    private function user(string $email, string $nom): User
    {
        return User::create(['name' => $nom, 'email' => $email, 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);
    }

    private function live(string $statut = 'en_direct'): LiveSession
    {
        $article = Listing::create([
            'user_id' => $this->vendeur->id, 'title' => 'Baskets', 'description' => 'Description de test assez longue.',
            'price' => 30, 'currency' => 'EUR', 'listing_type' => 'achat', 'status' => 'published', 'territoire' => 'La Réunion',
        ]);
        $live = LiveSession::create(['user_id' => $this->vendeur->id, 'titre' => 'Vide-dressing', 'statut' => $statut]);
        $live->articles()->attach($article->id, ['ordre' => 0, 'visible' => true]);

        return $live;
    }

    public function test_le_conteneur_persistant_est_dans_la_mise_en_page(): void
    {
        $conteneur = '<div id="swp-mini-live" data-mini-live data-turbo-permanent></div>';

        $this->get('/')->assertOk()->assertSee($conteneur, false);
        $this->actingAs($this->spectateur)->get('/')->assertOk()->assertSee($conteneur, false);
    }

    public function test_page_du_live_en_direct_marquee_pour_le_spectateur_seulement(): void
    {
        $live = $this->live();

        $this->actingAs($this->spectateur)->get('/live/' . $live->id)->assertOk()
            ->assertSee('data-mini="1"', false)
            ->assertSee('data-mini-nom="Lina"', false)
            ->assertSee('data-quitter-live', false)
            ->assertSee('<div id="swp-mini-live" data-mini-live data-turbo-permanent></div>', false);

        $this->actingAs($this->vendeur)->get('/live/' . $live->id)->assertOk()
            ->assertDontSee('data-mini="1"', false);
    }

    public function test_pas_de_mini_lecteur_hors_direct(): void
    {
        $live = $this->live('termine');

        $this->actingAs($this->spectateur)->get('/live/' . $live->id)->assertOk()
            ->assertDontSee('data-mini="1"', false);
    }

    public function test_retour_depuis_le_mini_lecteur_ouvert_par_turbo(): void
    {
        $live = $this->live();
        $rechargement = '<meta name="turbo-visit-control" content="reload">';

        // Ouverture normale : rechargement complet, comme avant.
        $this->actingAs($this->spectateur)->get('/live/' . $live->id)->assertSee($rechargement, false);

        // Retour depuis le mini-lecteur : la page est rendue par Turbo (connexion reprise).
        $this->actingAs($this->spectateur)->get('/live/' . $live->id, ['X-Swp-Mini-Live' => '1'])
            ->assertDontSee($rechargement, false)
            ->assertSee('<meta name="turbo-cache-control" content="no-cache">', false);

        // Le vendeur garde toujours le rechargement complet (caméra).
        $this->actingAs($this->vendeur)->get('/live/' . $live->id, ['X-Swp-Mini-Live' => '1'])->assertSee($rechargement, false);
    }
}
