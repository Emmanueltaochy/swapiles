<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\ConnexionSociale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

/** « Continuer avec Google » (site uniquement, voir ConnexionSociale). */
class GoogleAuthController extends Controller
{
    /** Bouton affiché ? Oui si configuré, et pas dans l'appli (Google y refuse sa connexion). */
    public static function disponible(?Request $request = null): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'))
            && ! ConnexionSociale::dansAppli($request);
    }

    public function redirect(Request $request): RedirectResponse
    {
        if (! self::disponible($request)) {
            return ConnexionSociale::echec('La connexion avec Google n’est pas disponible ici. Utilise ton e-mail.');
        }

        return Socialite::driver('google')->scopes(['openid', 'email', 'profile'])->redirect();
    }

    public function retour(Request $request): RedirectResponse
    {
        if (! self::disponible($request)) {
            return redirect()->route('login');
        }

        try {
            $g = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            report($e);

            return ConnexionSociale::echec('La connexion avec Google n’a pas abouti. Réessaie, ou utilise ton e-mail.');
        }

        return ConnexionSociale::terminer($request, 'google', (string) $g->getId(), (string) $g->getEmail(),
            (bool) ($g->user['email_verified'] ?? $g->user['verified_email'] ?? false), $g->getName());
    }
}
