<?php

namespace App\Support;

use App\Models\BlockedEmail;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Fin commune de « Continuer avec Google / Apple / Facebook » : connexion d'un membre
 * existant (même compte relié, ou même e-mail), ou début d'inscription (l'île
 * et le parrainage se choisissent ensuite sur la page d'inscription).
 */
class ConnexionSociale
{
    /** Identité en attente de fin d'inscription : fournisseur, id, email, name. */
    public const SESSION = 'inscription_sociale';

    /** Colonne qui relie le compte, par fournisseur. */
    public const COLONNES = ['google' => 'google_id', 'apple' => 'apple_id', 'facebook' => 'facebook_id'];

    public const NOMS = ['google' => 'Google', 'apple' => 'Apple', 'facebook' => 'Facebook'];

    /**
     * Dans l'appli : les boutons ne marchent qu'à partir de la version qui sait
     * ouvrir le navigateur du téléphone (le script de la page les révèle alors).
     */
    public static function dansAppli(?Request $request = null): bool
    {
        $ua = (string) ($request ?? request())->userAgent();

        return str_contains($ua, 'SwapilesApp') || str_contains($ua, '; wv)');
    }

    public static function echec(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['email' => $message]);
    }

    public static function terminer(Request $request, string $fournisseur, string $id, string $email, bool $verifie, ?string $nom): RedirectResponse
    {
        // Parcours lancé depuis l'appli : le navigateur du téléphone remet un jeton à l'appli.
        if (ConnexionAppli::enCours($request) && ! $request->routeIs('auth.appli.retour', 'auth.apple.natif')) {
            return ConnexionAppli::remettre($request, compact('fournisseur', 'id', 'email', 'verifie', 'nom'));
        }

        $email = mb_strtolower(trim($email));
        $colonne = self::COLONNES[$fournisseur];

        if ($id === '') {
            return self::echec('La connexion avec ' . self::NOMS[$fournisseur] . ' n’a pas abouti. Réessaie, ou utilise ton e-mail.');
        }

        // Compte déjà relié : on le retrouve même sans e-mail (Apple peut ne pas le renvoyer).
        $user = User::where($colonne, $id)->first();
        if (! $user) {
            if ($email === '' || ! $verifie) {
                return self::echec($fournisseur === 'facebook' && $email === ''
                    ? 'Ton compte Facebook n’a pas d’adresse e-mail. Inscris-toi avec ton e-mail et un mot de passe.'
                    : 'Ton adresse ' . self::NOMS[$fournisseur] . ' n’est pas vérifiée. Utilise ton e-mail et un mot de passe.');
            }
            $user = User::where('email', $email)->first();
        }

        if (BlockedEmail::isBlocked($user?->email ?? $email) || $user?->is_banned) {
            return self::echec('Votre compte a été suspendu. Contactez contact@swapiles.com.');
        }

        if (! $user) {
            $request->session()->put(self::SESSION, [
                'fournisseur' => $fournisseur,
                'id' => $id,
                'email' => $email,
                'name' => mb_substr(trim((string) $nom) ?: strstr($email, '@', true), 0, 255),
            ]);

            return redirect()->route('register');
        }

        // Adresse vérifiée par Google / Apple : on relie le compte et on confirme l'e-mail.
        $user->forceFill([
            $colonne => $user->{$colonne} ?: $id,
            'email_verified_at' => $user->email_verified_at ?: now(),
        ])->save();

        Auth::login($user, true);
        \App\Models\UserSession::record($user->id, $request, 'login', $fournisseur);
        $request->session()->regenerate();
        TerritoireContext::rememberForUser($user);

        return redirect()->intended(route('account.dashboard'));
    }
}
