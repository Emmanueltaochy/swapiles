<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\AppleAuthController;
use App\Models\User;
use App\Support\ConnexionSociale;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** « Continuer avec Apple » : flux web, retour en POST depuis Apple. */
class ConnexionAppleTest extends TestCase
{
    use RefreshDatabase;

    private string $publique;

    protected function setUp(): void
    {
        parent::setUp();
        $cle = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($cle, $prive);
        $this->publique = openssl_pkey_get_details($cle)['key'];
        $chemin = tempnam(sys_get_temp_dir(), 'apple');
        file_put_contents($chemin, $prive);

        config()->set('services.apple', [
            'client_id' => 'com.swapiles.web', 'team_id' => 'EQUIPE1234', 'key_id' => 'CLE1234567',
            'key_path' => $chemin, 'redirect' => 'https://swapiles.com/auth/apple/retour',
        ]);
    }

    private function jeton(array $plus = []): string
    {
        $infos = array_merge(['iss' => 'https://appleid.apple.com', 'aud' => 'com.swapiles.web', 'exp' => time() + 600,
            'sub' => '001234.abcd', 'email' => 'lea@privaterelay.appleid.com', 'email_verified' => 'true'], $plus);

        return 'xx.' . JWT::urlsafeB64Encode(json_encode($infos)) . '.yy';
    }

    private function retour(array $donnees = [], string $etat = 'etat-ok')
    {
        return $this->withCookie(AppleAuthController::COOKIE_ETAT, $etat)
            ->post(route('auth.apple.retour'), array_merge(['state' => 'etat-ok', 'code' => 'code-apple'], $donnees));
    }

    public function test_bouton_et_envoi_vers_apple(): void
    {
        $this->get(route('login'))->assertSee('Continuer avec Apple');

        $r = $this->get(route('auth.apple'));
        $this->assertStringStartsWith('https://appleid.apple.com/auth/authorize?', $r->headers->get('Location'));
        $this->assertStringContainsString('response_mode=form_post', $r->headers->get('Location'));
        $r->assertCookie(AppleAuthController::COOKIE_ETAT);

        $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone) SwapilesApp')->get(route('login'))->assertSee('data-connexion="apple" hidden data-connexion-cachee', false);
        config()->set('services.apple.key_id', null);
        $this->withHeader('User-Agent', 'Mozilla/5.0')->get(route('login'))->assertDontSee('Continuer avec Apple');
    }

    public function test_secret_client_signe_avec_la_cle(): void
    {
        $infos = JWT::decode(AppleAuthController::secretClient(), new Key($this->publique, 'ES256'));
        $this->assertSame('EQUIPE1234', $infos->iss);
        $this->assertSame('com.swapiles.web', $infos->sub);
    }

    public function test_nouveau_membre_puis_connexion_suivante_sans_email(): void
    {
        Http::fake(['appleid.apple.com/auth/token' => Http::response(['id_token' => $this->jeton()])]);

        $this->retour(['user' => json_encode(['name' => ['firstName' => 'Léa', 'lastName' => 'Payet']])])->assertRedirect(route('register'));
        $this->assertSame('apple', session(ConnexionSociale::SESSION)['fournisseur']);
        $this->get(route('register'))->assertSee('Compte Apple')->assertSee('Léa Payet', false);

        $this->post(route('register.store'), ['name' => 'Léa Payet', 'territoire' => 'Martinique'])->assertRedirect(route('account.dashboard'));
        $u = User::where('email', 'lea@privaterelay.appleid.com')->firstOrFail();
        $this->assertSame('001234.abcd', $u->apple_id);
        $this->assertNotNull($u->email_verified_at);

        // Connexion suivante : retrouvé par son identifiant Apple, même sans e-mail.
        $this->post('/deconnexion');
        Http::fake(['appleid.apple.com/auth/token' => Http::response(['id_token' => $this->jeton(['email' => null])])]);
        $this->retour()->assertRedirect(route('account.dashboard'));
        $this->assertAuthenticatedAs($u);
    }

    public function test_membre_existant_relie_par_email(): void
    {
        $u = User::create(['name' => 'Kevin', 'email' => 'kevin@icloud.com', 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);
        Http::fake(['appleid.apple.com/auth/token' => Http::response(['id_token' => $this->jeton(['email' => 'kevin@icloud.com', 'sub' => 'k-1'])])]);

        $this->retour()->assertRedirect(route('account.dashboard'));
        $this->assertAuthenticatedAs($u);
        $this->assertSame('k-1', $u->fresh()->apple_id);
    }

    public function test_etat_faux_jeton_d_un_autre_ou_annulation_refuses(): void
    {
        Http::fake(['appleid.apple.com/auth/token' => Http::response(['id_token' => $this->jeton(['aud' => 'autre.appli'])])]);

        $this->retour([], 'autre-etat')->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->retour()->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->withCookie(AppleAuthController::COOKIE_ETAT, 'etat-ok')
            ->post(route('auth.apple.retour'), ['error' => 'user_cancelled_authorize', 'state' => 'etat-ok'])
            ->assertRedirect(route('login'))->assertSessionHasNoErrors();
        $this->assertGuest();
        $this->assertSame(0, User::count());
    }
}
