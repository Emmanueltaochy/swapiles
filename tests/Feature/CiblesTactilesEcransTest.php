<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\ListingOffer;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Audit Fitts / Hick (iPhone) : ordre et regroupement des actions sur les
 * écrans recherche, messages (offre), Mon compte, menu, créer un live.
 */
class CiblesTactilesEcransTest extends TestCase
{
    use RefreshDatabase;

    private function membre(string $nom): User
    {
        return User::create(['name' => $nom, 'email' => mb_strtolower($nom) . '@ex.com', 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion', 'email_verified_at' => now()]);
    }

    private function annonce(User $vendeur): Listing
    {
        return Listing::create([
            'user_id' => $vendeur->id, 'title' => 'Robe fleurie', 'price' => 20, 'description' => 'Jolie robe',
            'status' => 'published', 'listing_type' => 'achat', 'territoire' => 'La Réunion',
        ]);
    }

    public function test_recherche_trois_raccourcis_avant_les_resultats_les_autres_dans_le_panneau(): void
    {
        $this->annonce($this->membre('Lea'));
        $html = $this->get(route('search'))->assertOk()->getContent();

        $panneau = strpos($html, 'id="panneau-filtres"');
        $avant = substr($html, 0, $panneau);
        foreach (['Dons', 'Paiement sécurisé', 'Moins de 10'] as $rapide) {
            $this->assertStringContainsString($rapide, $avant, "Raccourci manquant avant les résultats : {$rapide}");
        }
        foreach (['Négociable', 'Prix croissant', 'Location', '✨ Neuf'] as $deplace) {
            $this->assertStringNotContainsString($deplace, $avant, "« {$deplace} » doit être dans le panneau Filtres.");
        }
        // Dans le panneau, les raccourcis déplacés restent des liens qui appliquent le filtre.
        $this->assertStringContainsString('data-raccourci-filtre', $html);
        $this->assertStringContainsString(e(route('search', ['listing_type' => 'negoce-prix'])), $html);
    }

    public function test_recherche_un_filtre_actif_se_retire_d_un_toucher(): void
    {
        $this->annonce($this->membre('Lea'));
        $html = $this->get(route('search', ['q' => 'robe', 'listing_type' => 'negoce-prix']))->assertOk()->getContent();

        $this->assertStringContainsString('data-filtres-actifs', $html);
        $this->assertStringContainsString('Retirer le filtre', $html);
        // Le lien de retrait garde la recherche et enlève le filtre.
        $this->assertStringContainsString('href="' . e(route('search', ['q' => 'robe'])) . '"', $html);
    }

    public function test_offre_accepter_seul_en_grand_et_refuser_a_part(): void
    {
        $lea = $this->membre('Lea');
        $kevin = $this->membre('Kevin');
        $robe = $this->annonce($lea);
        ListingOffer::create(['listing_id' => $robe->id, 'buyer_id' => $kevin->id, 'seller_id' => $lea->id, 'amount' => 15, 'status' => 'pending']);
        Message::create(['listing_id' => $robe->id, 'sender_id' => $kevin->id, 'receiver_id' => $lea->id, 'body' => "💸 Nouvelle offre : 15 €\n\nAucun message ajouté."]);

        $html = $this->actingAs($lea)->get(route('account.messages.show', [$robe, $kevin]))->assertOk()->getContent();

        $accepter = strpos($html, 'Accepter 15');
        $contre = strpos($html, 'Contre-offre</button>');
        $refuser = strpos($html, 'Refuser l’offre');
        $this->assertNotFalse($accepter);
        $this->assertNotFalse($contre);
        $this->assertNotFalse($refuser);
        // Ordre : Accepter, puis Contre-offre, puis Refuser (jamais collé à Accepter).
        $this->assertLessThan($contre, $accepter);
        $this->assertLessThan($refuser, $contre);
        $this->assertStringContainsString('data-envoi-unique="Acceptation…"', $html);
        $this->assertStringContainsString('data-envoi-unique="Refus…"', $html);
    }

    public function test_menu_compte_puis_categories_puis_plus(): void
    {
        $html = $this->actingAs($this->membre('Marie'))->get('/')->assertOk()->getContent();
        $debut = strpos($html, 'id="menu-mobile"');
        $menu = substr($html, $debut);

        $notifications = strpos($menu, '🔔 Notifications');
        $categories = strpos($menu, 'data-menu-categories');
        $plus = strpos($menu, 'data-menu-plus');
        $this->assertNotFalse($notifications);
        $this->assertLessThan($categories, $notifications);
        $this->assertLessThan($plus, $categories);
        // Les pages « Swap'Îles » sont derrière « Plus ».
        $this->assertGreaterThan($plus, strpos($menu, 'Classement des dressings'));
        $this->assertGreaterThan($plus, strpos($menu, 'Enseignes partenaires'));
    }

    public function test_mon_compte_a_traiter_puis_raccourcis_puis_annonces(): void
    {
        $html = $this->actingAs($this->membre('Marie'))->get(route('account.dashboard'))->assertOk()->getContent();

        $raccourcis = strpos($html, 'aria-label="Raccourcis"');
        $annonces = strpos($html, 'id="mes-annonces"');
        $this->assertNotFalse($raccourcis);
        $this->assertLessThan($annonces, $raccourcis);
        if (($aTraiter = strpos($html, 'id="todo-title"')) !== false) {
            $this->assertLessThan($raccourcis, $aTraiter);
        }
        // Le rappel « profil » est une seule ligne qu'on peut masquer.
        $this->assertStringContainsString('data-masquer-incitation-profil', $html);
    }

    public function test_sondage_live_pose_une_seule_fois_sur_l_accueil(): void
    {
        $lea = $this->membre('Lea');

        $this->actingAs($lea)->get('/')->assertSee('Aimeriez-vous faire du live shopping ?');
        // Sur Mon compte, la carte n'est pas affichée (attribut hidden) : elle ne
        // s'ouvre que par le lien de la notification (#sondage-live).
        $html = $this->actingAs($lea)->get(route('account.dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="sondage-live" data-sondage-live\s+hidden data-sondage-ancre/', $html);

        // Une fois répondu : plus de question nulle part, la suite reste sur Mon compte.
        $this->actingAs($lea)->postJson(route('live.interet'), ['choix' => 'regarder'])->assertOk();
        $this->actingAs($lea)->get(route('account.dashboard'))
            ->assertDontSee('Aimeriez-vous faire du live shopping ?')
            ->assertSee('Demander à faire des lives');
    }
}
