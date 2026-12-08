<?php

namespace Tests\Feature;

use App\Support\ConnexionSociale;
use App\Models\BlockedEmail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Tests\TestCase;

/** « Continuer avec Google » : connexion d'un membre existant ou inscription sans mot de passe. */
class ConnexionGoogleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.google.client_id', 'id-test');
        config()->set('services.google.client_secret', 'secret-test');
    }

    private function google(string $email, string $id = 'g-123', bool $verifie = true, string $nom = 'Léa Payet'): void
    {
        $g = (new GoogleUser)->setRaw(['email_verified' => $verifie])->map(['id' => $id, 'email' => $email, 'name' => $nom]);
        $driver = Mockery::mock(\Laravel\Socialite\Two\GoogleProvider::class);
        $driver->shouldReceive('user')->andReturn($g);
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);
    }

    public function test_bouton_visible_sur_le_site_mais_pas_dans_l_appli_ni_sans_configuration(): void
    {
        $this->get(route('register'))->assertOk()->assertSee('Continuer avec Google');
        $this->get(route('login'))->assertOk()->assertSee('Continuer avec Google');

        $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone) SwapilesApp')->get(route('login'))->assertSee('data-connexion="google" hidden data-connexion-cachee', false);

        config()->set('services.google.client_id', null);
        $this->withHeader('User-Agent', 'Mozilla/5.0')->get(route('login'))->assertDontSee('Continuer avec Google');
    }

    public function test_membre_existant_connecte_et_compte_relie(): void
    {
        $u = User::create(['name' => 'Léa', 'email' => 'lea@gmail.com', 'password' => bcrypt('secret1234'), 'territoire' => 'Martinique']);
        $this->google('Lea@Gmail.com');

        $this->get(route('auth.google.retour'))->assertRedirect(route('account.dashboard'));

        $this->assertAuthenticatedAs($u);
        $u->refresh();
        $this->assertSame('g-123', $u->google_id);
        $this->assertNotNull($u->email_verified_at);
    }

    public function test_nouveau_membre_choisit_son_ile_sans_mot_de_passe(): void
    {
        $this->google('nouveau@gmail.com');

        $this->get(route('auth.google.retour'))->assertRedirect(route('register'));
        $this->assertGuest();
        $this->get(route('register'))->assertOk()->assertSee('nouveau@gmail.com')->assertDontSee('Confirmer le mot de passe');

        $this->post(route('register.store'), ['name' => 'Léa Payet', 'territoire' => 'Guadeloupe', 'email' => 'pirate@ex.com'])
            ->assertRedirect(route('account.dashboard'));

        $u = User::where('email', 'nouveau@gmail.com')->firstOrFail();
        $this->assertAuthenticatedAs($u);
        $this->assertSame('g-123', $u->google_id);
        $this->assertSame('Guadeloupe', $u->territoire);
        $this->assertNotNull($u->email_verified_at);
        $this->assertFalse(User::where('email', 'pirate@ex.com')->exists());
        $this->assertNull(session(\App\Support\ConnexionSociale::SESSION));
    }

    public function test_adresse_non_verifiee_bloquee_ou_bannie_refusee(): void
    {
        $this->google('pasverifie@gmail.com', 'g-1', false);
        $this->get(route('auth.google.retour'))->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();

        BlockedEmail::block('bloque@gmail.com', 'test');
        $this->google('bloque@gmail.com', 'g-2');
        $this->get(route('auth.google.retour'))->assertRedirect(route('login'))->assertSessionHasErrors('email');

        $banni = User::create(['name' => 'B', 'email' => 'banni@gmail.com', 'password' => bcrypt('secret1234'), 'territoire' => 'Guyane']);
        $banni->forceFill(['is_banned' => true])->save();
        $this->google('banni@gmail.com', 'g-3');
        $this->get(route('auth.google.retour'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_inscription_classique_inchangee(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Paul', 'email' => 'paul@ex.com', 'password' => 'secret1234', 'password_confirmation' => 'secret1234', 'territoire' => 'Mayotte',
        ])->assertRedirect(route('account.dashboard'));
        $this->assertNull(User::where('email', 'paul@ex.com')->value('google_id'));

        $this->post('/deconnexion');
        $this->post(route('register.store'), ['name' => 'Sans Mdp', 'email' => 'sans@ex.com', 'territoire' => 'Mayotte'])->assertSessionHasErrors('password');
    }
}
