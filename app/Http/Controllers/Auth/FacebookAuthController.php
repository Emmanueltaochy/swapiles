<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\ConnexionSociale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

/** « Continuer avec Facebook » (site uniquement, voir ConnexionSociale). */
class FacebookAuthController extends Controller
{
    public static function disponible(?Request $request = null): bool
    {
        return filled(config('services.facebook.client_id')) && filled(config('services.facebook.client_secret'))
            && ! ConnexionSociale::dansAppli($request);
    }

    public function redirect(Request $request): RedirectResponse
    {
        if (! self::disponible($request)) {
            return ConnexionSociale::echec('La connexion avec Facebook n’est pas disponible ici. Utilise ton e-mail.');
        }

        return Socialite::driver('facebook')->scopes(['email', 'public_profile'])->redirect();
    }

    public function retour(Request $request): RedirectResponse
    {
        if (! self::disponible($request) || $request->filled('error')) {
            return redirect()->route('login');
        }

        try {
            $f = Socialite::driver('facebook')->user();
        } catch (Throwable $e) {
            report($e);

            return ConnexionSociale::echec('La connexion avec Facebook n’a pas abouti. Réessaie, ou utilise ton e-mail.');
        }

        // Facebook ne donne que des adresses confirmées ; certains comptes (créés avec un
        // numéro de téléphone) n'en ont pas : ConnexionSociale demande alors l'e-mail classique.
        $email = (string) $f->getEmail();

        return ConnexionSociale::terminer($request, 'facebook', (string) $f->getId(), $email, $email !== '', $f->getName());
    }
}
