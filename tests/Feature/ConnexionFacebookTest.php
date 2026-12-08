<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ConnexionSociale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as FacebookUser;
use Mockery;
use Tests\TestCase;

/** « Continuer avec Facebook » : même parcours que Google, et cas du compte sans e-mail. */
class ConnexionFacebookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.facebook.client_id', 'fb-id');
        config()->set('services.facebook.client_secret', 'fb-secret');
    }

    private function facebook(?string $email, string $id = 'fb-1'): void
    {
        $f = (new FacebookUser)->setRaw([])->map(['id' => $id, 'email' => $email, 'name' => 'Kevin Hoarau']);
        $driver = Mockery::mock(\Laravel\Socialite\Two\FacebookProvider::class);
        $driver->shouldReceive('user')->andReturn($f);
        Socialite::shouldReceive('driver')->with('facebook')->andReturn($driver);
    }

    public function test_bouton_visible_sur_le_site_seulement(): void
    {
        $this->get(route('register'))->assertSee('Continuer avec Facebook');
        $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14; wv) SwapilesApp')->get(route('login'))->assertSee('data-connexion="facebook" hidden data-connexion-cachee', false)->assertSee('js/connexion-appli.js', false);
    }

    public function test_nouveau_membre_et_membre_existant(): void
    {
        $this->facebook('kevin@hotmail.fr');
        $this->get(route('auth.facebook.retour'))->assertRedirect(route('register'));
        $this->assertSame('facebook', session(ConnexionSociale::SESSION)['fournisseur']);
        $this->post(route('register.store'), ['name' => 'Kevin Hoarau', 'territoire' => 'La Réunion'])->assertRedirect(route('account.dashboard'));
        $u = User::where('email', 'kevin@hotmail.fr')->firstOrFail();
        $this->assertSame('fb-1', $u->facebook_id);

        $this->post('/deconnexion');
        $this->get(route('auth.facebook.retour'))->assertRedirect(route('account.dashboard'));
        $this->assertAuthenticatedAs($u);
    }

    public function test_compte_facebook_sans_email_refuse_avec_explication(): void
    {
        $this->facebook(null, 'fb-2');
        $this->get(route('auth.facebook.retour'))->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Ton compte Facebook n’a pas d’adresse e-mail. Inscris-toi avec ton e-mail et un mot de passe.']);
        $this->assertGuest();
    }
}
