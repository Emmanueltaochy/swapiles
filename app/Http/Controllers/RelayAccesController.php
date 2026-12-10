<?php

namespace App\Http\Controllers;

use App\Models\CandidatureRelais;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;

/**
 * Lien d'accès envoyé au commerçant validé : connexion directe à son espace
 * relais (lien signé, valable quelques jours). Le lien arrive sur son e-mail,
 * il prouve donc qu'il en est bien le propriétaire.
 */
class RelayAccesController extends Controller
{
    public function ouvrir(Request $request, CandidatureRelais $candidature)
    {
        $gerant = $candidature->relayPoint?->manager;

        abort_unless(
            in_array($candidature->statut, ['validee', 'point_relais_cree'], true) && $gerant,
            404
        );

        // Jamais de connexion automatique à un compte d'administration.
        if ($gerant->isAdmin() || $gerant->is_banned) {
            return redirect()->route('login')->with('status', 'Connectez-vous pour accéder à votre espace relais.');
        }

        if ($gerant->email_verified_at === null) {
            $gerant->forceFill(['email_verified_at' => now()])->save();
        }

        if (! Auth::check() || Auth::id() !== $gerant->id) {
            Auth::login($gerant, true);
            $request->session()->regenerate();
            \App\Models\UserSession::record($gerant->id, $request, 'login', 'relais');
            \App\Support\TerritoireContext::rememberForUser($gerant);
        }

        return redirect()->route('account.relay.dashboard');
    }

    /** Compte créé pour le commerçant : il choisit son mot de passe (formulaire habituel). */
    public function motDePasse(Request $request)
    {
        $user = $request->user();
        $jeton = Password::broker()->createToken($user);
        $request->session()->put('url.intended', route('account.relay.dashboard'));

        return redirect()->route('password.reset', ['token' => $jeton, 'email' => $user->email]);
    }
}
