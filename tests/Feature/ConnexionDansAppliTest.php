<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\ConnexionAppliController;
use App\Models\User;
use App\Support\ConnexionAppli;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Tests\TestCase;

/**
 * Connexion sociale dans l'appli : le navigateur du téléphone remet un jeton à
 * usage unique, échangé dans l'appli avec le secret de départ ; Apple intégré
 * à l'iPhone vérifié par signature.
 */
class ConnexionDansAppliTest extends TestCase
{
    use RefreshDatabase;

    private function google(string $email): void
    {
        config()->set('services.google.client_id', 'x');
        config()->set('services.google.client_secret', 'y');
        $g = (new GoogleUser)->setRaw(['email_verified' => true])->map(['id' => 'g-55', 'email' => $email, 'name' => 'Léa']);
        $driver = Mockery::mock(\Laravel\Socialite\Two\GoogleProvider::class);
        $driver->shouldReceive('user')->andReturn($g);
        $driver->shouldReceive('scopes')->andReturnSelf();
        $driver->shouldReceive('redirect')->andReturn(redirect()->away('https://accounts.google.com/o/oauth2/auth'));
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);
    }

    public function test_parcours_complet_navigateur_puis_appli(): void
    {
        $u = User::create(['name' => 'Léa', 'email' => 'lea@gmail.com', 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);
        $this->google('lea@gmail.com');
        $secret = str_repeat('ab', 32);
        $empreinte = hash('sha256', $secret);

        // 1. Départ depuis l'appli : l'empreinte est retenue dans le navigateur.
        $this->get(route('auth.google', ['appli' => $empreinte]))->assertCookie(ConnexionAppli::COOKIE);

        // 2. Retour de Google dans le navigateur : personne n'y est connecté, un jeton part vers l'appli.
        $r = $this->withCookie(ConnexionAppli::COOKIE, $empreinte)->get(route('auth.google.retour'));
        $this->assertGuest();
        $this->assertStringContainsString('/auth/appli/ouvrir/', $r->headers->get('Location'));
        $jeton = basename(parse_url($r->headers->get('Location'), PHP_URL_PATH));
        $this->get(route('auth.appli.ouvrir', $jeton))->assertOk()->assertSee('swapiles://connexion?jeton=' . $jeton, false);

        // 3. Sans le bon secret (autre appli qui aurait intercepté le lien) : refusé, et le jeton est brûlé.
        $this->get(route('auth.appli.retour', ['jeton' => $jeton, 'v' => str_repeat('cd', 32)]))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('auth.appli.retour', ['jeton' => $jeton, 'v' => $secret]))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_jeton_echange_dans_l_appli_avec_le_bon_secret(): void
    {
        $u = User::create(['name' => 'Léa', 'email' => 'lea@gmail.com', 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);
        $this->google('lea@gmail.com');
        $secret = str_repeat('ef', 32);

        $r = $this->withCookie(ConnexionAppli::COOKIE, hash('sha256', $secret))->get(route('auth.google.retour'));
        $jeton = basename(parse_url($r->headers->get('Location'), PHP_URL_PATH));

        $this->get(route('auth.appli.retour', ['jeton' => $jeton, 'v' => $secret]))->assertRedirect(route('account.dashboard'));
        $this->assertAuthenticatedAs($u);
        $this->assertSame('g-55', $u->fresh()->google_id);
    }

    public function test_apple_integre_iphone_jeton_signe_verifie(): void
    {
        $cle = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        openssl_pkey_export($cle, $prive);
        $d = openssl_pkey_get_details($cle)['rsa'];
        $b64 = fn ($x) => rtrim(strtr(base64_encode($x), '+/', '-_'), '=');
        Http::fake(['appleid.apple.com/auth/keys' => Http::response(['keys' => [
            ['kty' => 'RSA', 'kid' => 'k1', 'use' => 'sig', 'alg' => 'RS256', 'n' => $b64($d['n']), 'e' => $b64($d['e'])],
        ]])]);
        $jeton = fn (array $plus = []) => JWT::encode(array_merge([
            'iss' => 'https://appleid.apple.com', 'aud' => 'com.swapiles.app', 'exp' => time() + 600, 'iat' => time(),
            'sub' => '000999.apple', 'email' => 'kevin@icloud.com', 'email_verified' => 'true', 'nonce' => 'n123',
        ], $plus), $prive, 'RS256', 'k1');

        // Jeton d'une autre appli : refusé.
        $this->postJson(route('auth.apple.natif'), ['identityToken' => $jeton(['aud' => 'com.autre.appli']), 'nonce' => 'n123'])->assertStatus(422);
        // Faux jeton (autre clé) : refusé.
        $this->postJson(route('auth.apple.natif'), ['identityToken' => JWT::encode(['sub' => 'x'], 'secret-quelconque-tres-long-pour-hs256', 'HS256'), 'nonce' => 'n123'])->assertStatus(422);
        $this->assertGuest();

        $u = User::create(['name' => 'Kevin', 'email' => 'kevin@icloud.com', 'password' => bcrypt('secret1234'), 'territoire' => 'Martinique']);
        $this->postJson(route('auth.apple.natif'), ['identityToken' => $jeton(), 'nonce' => 'n123', 'nom' => 'Kevin H'])
            ->assertOk()->assertJsonPath('redirection', route('account.dashboard'));
        $this->assertAuthenticatedAs($u);
        $this->assertSame('000999.apple', $u->fresh()->apple_id);
    }

    public function test_fichier_apple_exclut_les_pages_de_connexion(): void
    {
        config()->set('deeplinks.ios.team_id', 'Z68H8V9222');
        $this->get('/.well-known/apple-app-site-association')->assertOk()->assertJsonFragment(['paths' => ['NOT /admin/*', 'NOT /.well-known/*', 'NOT /auth/*', '*']]);
    }
}
