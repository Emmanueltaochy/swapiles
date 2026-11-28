<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\LiveCadeau;
use App\Models\LiveSession;
use App\Models\Notification;
use App\Models\User;
use App\Support\ComptePro;
use App\Support\LiveCadeaux;
use App\Support\OrderPricing;
use App\Support\VendeurFondateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Cadeaux gratuits en live (tirage au sort) et vendeurs fondateurs (badge, commission offerte). */
class LiveCadeauxEtFondateursTest extends TestCase
{
    use RefreshDatabase;

    private User $vendeuse;

    private LiveSession $live;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['live.encheres_ouvert' => true, 'live.ouvert_a_tous' => true]);
        Carbon::setTestNow(Carbon::parse('2026-11-28 18:00:00'));
        $this->vendeuse = $this->membre('Mélissa');
        $this->live = LiveSession::create(['user_id' => $this->vendeuse->id, 'titre' => 'Vide-dressing', 'statut' => 'en_direct', 'demarre_at' => now()]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function membre(string $nom): User
    {
        return User::create(['name' => $nom, 'email' => strtolower($nom) . '@ex.com', 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);
    }

    public function test_cadeau_gratuit_tirage_parmi_les_participants(): void
    {
        $kevin = $this->membre('Kevin');
        $sarah = $this->membre('Sarah');
        $c = LiveCadeaux::lancer($this->live, 'Un bracelet', 60);

        // Gratuit : ni carte, ni règle des enchères, ni achat demandés.
        $this->assertTrue(LiveCadeaux::participer($c, $kevin)['ok']);
        $this->assertSame('deja', LiveCadeaux::participer($c, $kevin)['erreur'], 'Une seule participation par personne.');
        $this->assertTrue(LiveCadeaux::participer($c, $sarah)['ok']);
        $this->assertSame('vendeur', LiveCadeaux::participer($c, $this->vendeuse)['erreur']);
        $this->assertSame('connexion', LiveCadeaux::participer($c, null)['erreur']);
        $this->assertSame(2, $c->fresh()->nb_participants);

        $etat = LiveCadeaux::etat($this->live, $kevin);
        $this->assertSame('ouvert', $etat['statut']);
        $this->assertTrue($etat['moi_participe']);
        $this->assertGreaterThan(50000, $etat['fin_dans_ms']);

        // Fin du chrono : un seul gagnant, parmi les participants, prévenu (ainsi que la vendeuse).
        Carbon::setTestNow(now()->addSeconds(61));
        $c = LiveCadeaux::cloturerSiFini($c->fresh());
        $this->assertSame('tire', $c->statut);
        $this->assertContains($c->gagnant_id, [$kevin->id, $sarah->id]);
        $this->assertSame(1, Notification::where('user_id', $c->gagnant_id)->where('type', 'live_cadeau_gagne')->count());
        $this->assertSame(1, Notification::where('user_id', $this->vendeuse->id)->where('type', 'live_cadeau_gagne')->count());
        $this->assertSame('termine', LiveCadeaux::participer($c, $this->membre('Zoe'))['erreur']);

        $gagnant = User::find($c->gagnant_id);
        $this->assertTrue(LiveCadeaux::etat($this->live, $gagnant)['moi_gagnant']);
        $this->assertNotNull(LiveCadeaux::etat($this->live, $gagnant)['contact_url']);

        // Tirage une seule fois.
        LiveCadeaux::cloturerSiFini($c->fresh());
        $this->assertSame(1, Notification::where('user_id', $c->gagnant_id)->where('type', 'live_cadeau_gagne')->count());
    }

    public function test_cadeau_sans_participant_et_un_seul_a_la_fois(): void
    {
        $c = LiveCadeaux::lancer($this->live, 'Un t-shirt', 30);
        $this->expectExceptionMessage('Un cadeau est déjà en cours.');
        try {
            LiveCadeaux::lancer($this->live, 'Autre', 30);
        } finally {
            Carbon::setTestNow(now()->addSeconds(31));
            $this->assertSame('sans_participant', LiveCadeaux::cloturerSiFini($c->fresh())->statut);
        }
    }

    public function test_parcours_http_cadeau(): void
    {
        $kevin = $this->membre('Kevin');
        $this->actingAs($kevin)->postJson(route('live.cadeau.lancer', $this->live), ['titre' => 'X', 'duree' => 60])->assertForbidden();
        $this->actingAs($this->vendeuse)->postJson(route('live.cadeau.lancer', $this->live), ['titre' => 'Un bracelet', 'duree' => 60])->assertOk();
        $c = LiveCadeau::sole();

        $this->actingAs($kevin)->postJson(route('live.cadeau.participer', [$this->live, $c]))->assertOk()->assertJsonPath('etat.moi_participe', true);
        $etat = $this->actingAs($kevin)->getJson(route('live.etat', $this->live))->assertOk()->json();
        $this->assertSame('Un bracelet', $etat['cadeau']['titre']);
        $this->assertSame(1000, $etat['intervalle'], 'Chrono du cadeau : mise à jour chaque seconde.');
    }

    public function test_cadeaux_en_test_reserves_aux_comptes_autorises(): void
    {
        config(['live.encheres_ouvert' => false]);
        $c = LiveCadeau::create(['live_session_id' => $this->live->id, 'titre' => 'X', 'statut' => 'ouvert', 'fin_at' => now()->addMinute()]);
        $this->assertSame('test', LiveCadeaux::participer($c, $this->membre('Kevin'))['erreur']);
    }

    public function test_vendeur_fondateur_badge_et_commission_offerte_aux_pros(): void
    {
        $pro = $this->membre('Boutique');
        $pro->forceFill(['is_pro' => true, 'pro_valide_at' => now(), 'pro_siret' => '12345678901234', 'pro_raison_sociale' => 'Boutique SARL'])->save();
        $this->assertTrue(ComptePro::estPro($pro->fresh()));
        $this->assertEqualsWithDelta(0.05, ComptePro::taux($pro->fresh()), 0.0001);

        VendeurFondateur::activer($pro->fresh());
        $pro = $pro->fresh();
        $this->assertTrue(VendeurFondateur::est($pro));
        $this->assertSame(0.0, ComptePro::taux($pro), 'Fondateur pro : 0 % de commission.');
        // 100 € vendus : la boutique touche 100 €, Swap'Îles 0 €.
        $p = OrderPricing::proFromEuros(100.0, 0.0, 0.0, ComptePro::taux($pro), false);
        $this->assertSame(0, $p->commissionCents());
        $this->assertSame(10000, $p->sellerCents());
        $this->assertSame(1, Notification::where('user_id', $pro->id)->where('type', 'vendeur_fondateur')->count());

        // Après 3 mois : la commission normale revient.
        Carbon::setTestNow(now()->addMonths(3)->addDays(2));
        $this->assertEqualsWithDelta(0.05, ComptePro::taux($pro->fresh()), 0.0001);

        // Particulier : badge seulement, rien à offrir côté commission.
        $part = $this->membre('Lina');
        VendeurFondateur::activer($part);
        $this->assertTrue(VendeurFondateur::est($part->fresh()));
        $this->assertNull($part->fresh()->pro_commission_offerte_jusqua);
        $this->get(route('profiles.show', $part))->assertOk()->assertSee('Vendeur fondateur');

        VendeurFondateur::retirer($part->fresh());
        $this->assertFalse(VendeurFondateur::est($part->fresh()));
    }

    public function test_page_des_lives_onglets_particuliers_et_pros(): void
    {
        $pro = $this->membre('Boutique');
        $pro->forceFill(['is_pro' => true, 'pro_valide_at' => now(), 'pro_siret' => '12345678901234', 'pro_raison_sociale' => 'Boutique SARL'])->save();
        LiveSession::create(['user_id' => $pro->id, 'titre' => 'Nouveautés boutique', 'statut' => 'en_direct', 'demarre_at' => now()]);

        $this->get(route('live.index'))->assertOk()
            ->assertSee('Particuliers')->assertSee('Pros')
            ->assertSee('Vide-dressing')->assertDontSee('Nouveautés boutique');
        $this->get(route('live.index', ['vendeurs' => 'pros']))->assertOk()
            ->assertSee('Nouveautés boutique')->assertDontSee('Vide-dressing');
    }
}
