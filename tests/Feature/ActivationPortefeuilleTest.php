<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\User;
use App\Services\StripeConnectAccountService;
use App\Support\CarnetDiagnostic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Activation du portefeuille (Stripe) : quand Stripe refuse, le membre voit
 * un message clair au lieu d'un chargement sans fin, et Emmanuel est prévenu.
 */
class ActivationPortefeuilleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
        Storage::fake('local');
        foreach (['STRIPE_SECRET' => 'sk_test_faux', 'STRIPE_KEY' => 'pk_test_faux'] as $k => $v) {
            putenv("$k=$v");
            $_ENV[$k] = $v;
            $_SERVER[$k] = $v;
        }
    }

    private function membre(string $email = 'lea@ex.com'): User
    {
        return User::create(['name' => 'Lea', 'email' => $email, 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion', 'email_verified_at' => now()]);
    }

    public function test_compte_stripe_impossible_a_creer_message_clair_et_alerte(): void
    {
        $admin = $this->membre('cabinet@taochyconsulting.fr');
        $lea = $this->membre();
        $this->mock(StripeConnectAccountService::class, function ($m) {
            $m->shouldReceive('ensureAccount')->andReturnUsing(function () {
                StripeConnectAccountService::noterEchec('creation_compte', new \RuntimeException('Your platform needs approval for accounts in FR. Contact lea@ex.com'));

                return null;
            });
        });

        $this->actingAs($lea)->get(route('stripe.connect.activate'))
            ->assertRedirect(route('account.wallet.index'))
            ->assertSessionHasErrors('stripe');
        $this->actingAs($lea)->get(route('stripe.connect.onboarding'))->assertRedirect(route('account.wallet.index'));
        $this->actingAs($lea)->postJson(route('stripe.connect.account-session'))->assertStatus(503)->assertJsonStructure(['error']);

        // Une seule alerte par heure, avec la raison donnée par Stripe (sans e-mail).
        $alertes = Notification::where('user_id', $admin->id)->where('type', 'stripe_activation')->get();
        $this->assertCount(1, $alertes);
        $this->assertStringContainsString('needs approval', $alertes->first()->message);
        $this->assertStringNotContainsString('lea@ex.com', json_encode(CarnetDiagnostic::lire('stripe-connect')));

        // Le message s'affiche sur « Mon argent ».
        $this->actingAs($lea)->get(route('stripe.connect.activate'));
        $this->actingAs($lea)->followingRedirects()->get(route('stripe.connect.activate'))
            ->assertSee('momentanément indisponible', false);
    }

    public function test_le_navigateur_peut_signaler_un_formulaire_qui_ne_s_affiche_pas(): void
    {
        $lea = $this->membre();
        $this->actingAs($lea)->postJson(route('stripe.connect.diag'), ['raison' => 'chargement impossible'], ['User-Agent' => 'Mozilla/5.0 (iPhone) SwapilesApp'])
            ->assertNoContent();

        $c = CarnetDiagnostic::dernier('stripe-connect');
        $this->assertSame('navigateur', $c['etape']);
        $this->assertSame('appli iPhone', $c['support']);
    }

    public function test_dans_l_appli_on_passe_par_la_page_stripe(): void
    {
        $lea = $this->membre();
        $lea->forceFill(['stripe_account_id' => 'acct_test', 'stripe_payouts_enabled' => true])->save();
        $this->mock(StripeConnectAccountService::class, fn ($m) => $m->shouldReceive('lienPageStripe')->andReturn('https://connect.stripe.com/setup/e/lien-prepare'));

        // Lien Stripe préparé à l'avance : le bouton l'ouvre sans attendre.
        $this->actingAs($lea)->get(route('stripe.connect.activate'), ['User-Agent' => 'Mozilla/5.0 (iPhone) AppleWebKit SwapilesApp'])
            ->assertOk()->assertSee('navigateur de votre téléphone', false)->assertDontSee('onboarding-mount')
            ->assertSee('https://connect.stripe.com/setup/e/lien-prepare', false);
        $this->actingAs($lea)->get(route('stripe.connect.activate'), ['User-Agent' => 'Mozilla/5.0 (Macintosh) Safari'])
            ->assertOk()->assertSee('onboarding-mount');
    }

    public function test_retour_de_stripe_dans_le_navigateur_sans_session(): void
    {
        $this->get(route('stripe.connect.return'))->assertOk()->assertSee('Retournez dans l’appli', false);
        $this->get(route('stripe.connect.refresh'))->assertOk()->assertSee('a expiré', false);
    }

    public function test_diagnostic_de_deploiement_sans_cle(): void
    {
        $this->artisan('stripe:activation-diagnostic')->assertSuccessful();
    }
}
