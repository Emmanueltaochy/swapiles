<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Connexion Google / Facebook / Apple depuis l'APPLI : Google et Facebook
 * refusent l'écran intégré, l'appli ouvre donc leur page dans le navigateur
 * du téléphone. Au retour, le navigateur ne connecte personne : il remet un
 * jeton à usage unique à l'appli (lien swapiles://connexion), qui l'échange
 * dans SA session.
 *
 * Protection : l'appli envoie au départ l'empreinte (SHA-256) d'un secret
 * qu'elle seule connaît, et doit présenter ce secret pour utiliser le jeton.
 * Une autre appli qui intercepterait le lien swapiles:// ne peut rien en faire.
 */
class ConnexionAppli
{
    public const COOKIE = 'swp_connexion_appli';

    public const SCHEMA = 'swapiles://connexion';

    private const DUREE_MINUTES = 5;

    /** Départ depuis l'appli : on retient l'empreinte du secret (cookie du navigateur). */
    public static function retenir(Request $request, RedirectResponse $reponse): RedirectResponse
    {
        $empreinte = (string) $request->query('appli', '');
        if (! preg_match('/^[a-f0-9]{64}$/', $empreinte)) {
            return $reponse->withCookie(Cookie::forget(self::COOKIE));
        }

        // SameSite=None : Apple revient par un POST depuis son propre site.
        return $reponse->withCookie(Cookie::make(self::COOKIE, $empreinte, 10, '/', null, true, true, false, 'none'));
    }

    public static function enCours(Request $request): bool
    {
        return (bool) preg_match('/^[a-f0-9]{64}$/', (string) $request->cookie(self::COOKIE));
    }

    /** Fin du parcours dans le navigateur : jeton remis à l'appli (aucune connexion ici). */
    public static function remettre(Request $request, array $identite): RedirectResponse
    {
        $jeton = Str::random(48);
        Cache::put('connexion-appli:' . $jeton, $identite + ['empreinte' => (string) $request->cookie(self::COOKIE)], now()->addMinutes(self::DUREE_MINUTES));

        return redirect()->route('auth.appli.ouvrir', $jeton)->withCookie(Cookie::forget(self::COOKIE));
    }

    /** Dans l'appli : jeton + secret → identité (une seule fois), sinon null. */
    public static function reprendre(string $jeton, string $secret): ?array
    {
        if ($jeton === '' || $secret === '') {
            return null;
        }
        $identite = Cache::pull('connexion-appli:' . $jeton);
        if (! is_array($identite) || ! hash_equals((string) ($identite['empreinte'] ?? ''), hash('sha256', $secret))) {
            return null;
        }

        return $identite;
    }
}
