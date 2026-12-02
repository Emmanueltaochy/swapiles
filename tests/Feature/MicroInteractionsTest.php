<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Confirmation animée (resources/js/micro-interactions.js).
 *
 * Un formulaire classique change de page : la pulsation et la coche ✓ se
 * jouent sur la page suivante. La mise en page pose donc deux repères
 * invisibles : le message de réussite à animer, et « envoi refusé » (erreurs
 * de saisie, message d'erreur) pour ne jamais afficher de coche à tort.
 */
class MicroInteractionsTest extends TestCase
{
    use RefreshDatabase;

    private function membre(): User
    {
        return User::create([
            'name' => 'Marie',
            'email' => 'marie' . uniqid() . '@ex.com',
            'password' => bcrypt('secret1234'),
            'territoire' => 'La Réunion',
        ]);
    }

    public function test_le_message_de_reussite_est_repere_pour_la_page_suivante(): void
    {
        $this->actingAs($this->membre())
            ->withSession(['status' => 'Profil mis à jour.'])
            ->get(route('account.profile.edit'))
            ->assertOk()
            ->assertSee('data-swp-flash="Profil mis à jour."', false)
            ->assertDontSee('data-swp-echec', false);
    }

    public function test_un_envoi_refuse_est_signale_sans_coche(): void
    {
        // Saisie invalide : retour sur le formulaire avec les erreurs.
        $this->actingAs($this->membre())
            ->from(route('account.profile.edit'))
            ->followingRedirects()
            ->put(route('account.profile.update'), ['name' => ''])
            ->assertOk()
            ->assertSee('data-swp-echec', false)
            ->assertDontSee('data-swp-flash=', false);

        // Message d'erreur explicite.
        $this->actingAs($this->membre())
            ->withSession(['error' => 'Impossible.'])
            ->get(route('account.profile.edit'))
            ->assertSee('data-swp-echec', false);
    }

    public function test_sans_message_aucun_repere(): void
    {
        $this->actingAs($this->membre())
            ->get(route('account.profile.edit'))
            ->assertOk()
            ->assertDontSee('data-swp-flash=', false)
            ->assertSee('data-swp-confirme="profil-enregistrer"', false);
    }
}
