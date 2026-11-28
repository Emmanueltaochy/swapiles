<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\LiveSession;
use App\Models\User;
use App\Support\LancementLive;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Lancement officiel des lives : compte à rebours, carte à enregistrer, lives programmés à partir de la date. */
class LancementLiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['live.ouvert_a_tous' => true, 'live.encheres_ouvert' => true]);
        Carbon::setTestNow(Carbon::parse('2026-11-28 18:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function membre(string $nom, array $plus = []): User
    {
        $u = User::create(['name' => $nom, 'email' => strtolower($nom) . '@ex.com', 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);
        $u->forceFill($plus)->save();

        return $u;
    }

    public function test_compte_a_rebours_et_message_carte_avant_le_lancement(): void
    {
        $this->get(route('live-shopping'))->assertOk()->assertDontSee('data-compte-a-rebours', false);

        LancementLive::fixer('2026-12-12 19:00');
        $this->assertTrue(LancementLive::avant());
        $this->assertSame('samedi 12 décembre à 19h00', LancementLive::texte());

        $this->get(route('live-shopping'))->assertOk()
            ->assertSee('data-compte-a-rebours', false)
            ->assertSee('Lancement des lives')
            ->assertSee('Prépare-toi : enregistre ta carte maintenant');

        $kevin = $this->membre('Kevin');
        $this->actingAs($kevin)->get(route('live.index'))->assertOk()->assertSee('data-compte-a-rebours', false)->assertSee('Enregistrer ma carte');
        $this->actingAs($kevin)->get(route('live.carte'))->assertOk()->assertSee('Ma carte pour les lives');

        $kevin->forceFill(['encheres_carte_pm' => 'pm_1', 'encheres_carte_libelle' => 'Visa ••4242'])->save();
        $this->actingAs($kevin->fresh())->get(route('live.index'))->assertSee('Tu es prêt pour les lives')->assertSee('Visa ••4242');

        // Le jour J : plus de compte à rebours.
        Carbon::setTestNow(Carbon::parse('2026-12-12 19:00:01'));
        $this->assertFalse(LancementLive::avant());
        $this->get(route('live-shopping'))->assertDontSee('data-compte-a-rebours', false);
    }

    public function test_avant_le_lancement_les_lives_se_programment_a_partir_de_la_date(): void
    {
        LancementLive::fixer('2026-12-12 19:00');
        $vendeuse = $this->membre('Lina', ['live_autorise' => true]);
        $a = Listing::create(['user_id' => $vendeuse->id, 'title' => 'Sac', 'description' => 'Description de test assez longue.',
            'price' => 30, 'currency' => 'EUR', 'listing_type' => 'achat', 'status' => 'published', 'territoire' => 'La Réunion']);

        $this->actingAs($vendeuse)->post(route('live.store'), ['titre' => 'Trop tôt', 'articles' => [$a->id], 'debut_prevu_at' => '2026-12-05T19:00'])
            ->assertSessionHasErrors('debut_prevu_at');
        $this->actingAs($vendeuse)->post(route('live.store'), ['titre' => 'Sans date', 'articles' => [$a->id]])
            ->assertSessionHasErrors('debut_prevu_at');
        $this->actingAs($vendeuse)->post(route('live.store'), ['titre' => 'Grand lancement', 'articles' => [$a->id], 'debut_prevu_at' => '2026-12-12T19:30'])
            ->assertRedirect();
        $live = LiveSession::where('titre', 'Grand lancement')->sole();

        // Pas encore de direct pour un vendeur ; l'admin peut faire des essais.
        $this->actingAs($vendeuse)->post(route('live.demarrer', $live));
        $this->assertSame('programme', $live->fresh()->statut);
        $this->assertTrue(LancementLive::peutDemarrer($this->membre('Admin', ['email' => 'cabinet@taochyconsulting.fr'])));

        // Même l'admin ne programme rien avant la date ; sans date = live d'essai immédiat, permis à l'admin.
        $admin = User::where('email', 'cabinet@taochyconsulting.fr')->first();
        $b = Listing::create(['user_id' => $admin->id, 'title' => 'Robe', 'description' => 'Description de test assez longue.',
            'price' => 20, 'currency' => 'EUR', 'listing_type' => 'achat', 'status' => 'published', 'territoire' => 'La Réunion']);
        $this->actingAs($admin)->post(route('live.store'), ['titre' => 'Admin trop tôt', 'articles' => [$b->id], 'debut_prevu_at' => '2026-12-05T19:00'])
            ->assertSessionHasErrors('debut_prevu_at');
        $this->actingAs($admin)->post(route('live.store'), ['titre' => 'Essai admin', 'articles' => [$b->id]])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($admin)->get(route('live.create'))->assertSee('min="2026-12-12T19:00"', false)->assertSee('Les lives commencent');

        Carbon::setTestNow(Carbon::parse('2026-12-12 19:31:00'));
        $this->actingAs($vendeuse)->post(route('live.demarrer', $live));
        $this->assertSame('en_direct', $live->fresh()->statut);
    }

    public function test_conditions_a_jour_et_retrait_de_la_carte(): void
    {
        $this->get(route('legal.cgv'))->assertOk()
            ->assertSee('aucune commission')->assertSee('10 % du prix', false)
            ->assertSee('courtage en ligne')->assertSee('Toute offre est ferme')
            ->assertSee("autorise Swap'Îles, via Stripe, à la débiter", false)
            ->assertDontSee('Commission : 10 %', false);
        $this->get(route('legal.cgu'))->assertOk()
            ->assertSee('Règlement des cadeaux gratuits en live')->assertSee("Gratuit et sans obligation d'achat", false);

        $kevin = $this->membre('Kevin', ['encheres_carte_pm' => 'pm_1', 'encheres_carte_libelle' => 'Visa ••4242', 'encheres_carte_at' => now()]);
        $this->actingAs($kevin)->get(route('live.carte'))->assertSee('Retirer ma carte')->assertSee('CGV (articles 9 et 10)');
        $this->actingAs($kevin)->post(route('live.carte.retirer'))->assertRedirect(route('live.carte'));
        $kevin->refresh();
        $this->assertNull($kevin->encheres_carte_pm);
        $this->assertNull($kevin->encheres_carte_libelle);
        $this->assertSame('carte', \App\Support\LiveEncheres::refus($kevin, LiveSession::create(['user_id' => $this->membre('Lina')->id, 'titre' => 'Live', 'statut' => 'en_direct'])));
    }
}
