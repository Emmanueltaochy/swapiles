<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\ConnexionSociale;
use Firebase\JWT\JWT;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * « Continuer avec Apple » sur le site (Sign in with Apple, flux web).
 * Apple renvoie le membre par un POST depuis appleid.apple.com : le cookie de
 * session (SameSite=Lax) n'y est pas joint, d'où un cookie dédié pour l'état.
 */
class AppleAuthController extends Controller
{
    public const COOKIE_ETAT = 'swp_apple_etat';

    private const ISSUER = 'https://appleid.apple.com';

    public static function disponible(?Request $request = null): bool
    {
        return filled(config('services.apple.client_id')) && filled(config('services.apple.team_id'))
            && filled(config('services.apple.key_id')) && filled(self::clePrivee())
            && ! ConnexionSociale::dansAppli($request);
    }

    private static function clePrivee(): ?string
    {
        $chemin = (string) config('services.apple.key_path');

        return $chemin !== '' && is_readable($chemin) ? (string) file_get_contents($chemin) : null;
    }

    /** « Mot de passe » de l'appli auprès d'Apple : jeton signé avec la clé, valable 5 minutes. */
    public static function secretClient(): string
    {
        return JWT::encode([
            'iss' => (string) config('services.apple.team_id'),
            'iat' => time(),
            'exp' => time() + 300,
            'aud' => self::ISSUER,
            'sub' => (string) config('services.apple.client_id'),
        ], (string) self::clePrivee(), 'ES256', (string) config('services.apple.key_id'));
    }

    public function redirect(Request $request): RedirectResponse
    {
        if (! self::disponible($request)) {
            return ConnexionSociale::echec('La connexion avec Apple n’est pas disponible ici. Utilise ton e-mail.');
        }

        $etat = Str::random(40);
        $url = self::ISSUER . '/auth/authorize?' . http_build_query([
            'response_type' => 'code',
            'response_mode' => 'form_post',
            'client_id' => config('services.apple.client_id'),
            'redirect_uri' => config('services.apple.redirect'),
            'scope' => 'name email',
            'state' => $etat,
        ]);

        return redirect()->away($url)
            ->withCookie(Cookie::make(self::COOKIE_ETAT, $etat, 10, '/', null, true, true, false, 'none'));
    }

    public function retour(Request $request): RedirectResponse
    {
        $oublier = Cookie::forget(self::COOKIE_ETAT);
        if (! self::disponible($request)) {
            return redirect()->route('login')->withCookie($oublier);
        }
        if ($request->input('error') === 'user_cancelled_authorize') {
            return redirect()->route('login')->withCookie($oublier);
        }

        $etat = (string) $request->cookie(self::COOKIE_ETAT);
        if ($etat === '' || ! hash_equals($etat, (string) $request->input('state')) || blank($request->input('code'))) {
            return ConnexionSociale::echec('La connexion avec Apple a expiré. Réessaie.')->withCookie($oublier);
        }

        try {
            $jeton = Http::asForm()->timeout(10)->post(self::ISSUER . '/auth/token', [
                'client_id' => config('services.apple.client_id'),
                'client_secret' => self::secretClient(),
                'code' => (string) $request->input('code'),
                'grant_type' => 'authorization_code',
                'redirect_uri' => config('services.apple.redirect'),
            ])->throw()->json('id_token');
            $infos = self::lireJeton((string) $jeton);
        } catch (Throwable $e) {
            report($e);

            return ConnexionSociale::echec('La connexion avec Apple n’a pas abouti. Réessaie, ou utilise ton e-mail.')->withCookie($oublier);
        }

        // Nom : envoyé par Apple uniquement à la toute première connexion.
        $u = json_decode((string) $request->input('user', ''), true);
        $nom = is_array($u) ? trim(($u['name']['firstName'] ?? '') . ' ' . ($u['name']['lastName'] ?? '')) : null;
        $verifie = in_array($infos['email_verified'] ?? false, [true, 'true'], true);

        return ConnexionSociale::terminer($request, 'apple', (string) ($infos['sub'] ?? ''), (string) ($infos['email'] ?? ''), $verifie, $nom)
            ->withCookie($oublier);
    }

    /**
     * Contenu du jeton d'identité. Il vient directement d'Apple (échange du code
     * avec notre secret, en HTTPS) : on contrôle l'émetteur, le destinataire et
     * l'expiration.
     *
     * @return array<string, mixed>
     */
    public static function lireJeton(string $jeton): array
    {
        $parties = explode('.', $jeton);
        $infos = count($parties) === 3 ? json_decode((string) JWT::urlsafeB64Decode($parties[1]), true) : null;
        if (! is_array($infos) || ($infos['iss'] ?? null) !== self::ISSUER
            || ($infos['aud'] ?? null) !== config('services.apple.client_id') || (int) ($infos['exp'] ?? 0) < time()) {
            throw new \RuntimeException('Jeton Apple invalide.');
        }

        return $infos;
    }
}
