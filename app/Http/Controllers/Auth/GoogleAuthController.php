<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\BlockedEmail;
use App\Models\User;
use App\Support\TerritoireContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

/**
 * « Continuer avec Google » : connexion d'un membre existant (même e-mail),
 * ou début d'inscription (l'île et le parrainage se choisissent ensuite sur
 * la page d'inscription, sans mot de passe).
 */
class GoogleAuthController extends Controller
{
    /** Identité Google en attente de fin d'inscription. */
    public const SESSION = 'inscription_google';

    /** Bouton affiché ? Oui si configuré, et pas dans l'appli (Google y refuse sa connexion). */
    public static function disponible(?Request $request = null): bool
    {
        $ua = (string) ($request ?? request())->userAgent();

        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'))
            && ! str_contains($ua, 'SwapilesApp') && ! str_contains($ua, '; wv)');
    }

    public function redirect(Request $request): RedirectResponse
    {
        if (! self::disponible($request)) {
            return redirect()->route('login')->withErrors(['email' => 'La connexion avec Google n’est pas disponible ici. Utilise ton e-mail.']);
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

            return redirect()->route('login')->withErrors(['email' => 'La connexion avec Google n’a pas abouti. Réessaie, ou utilise ton e-mail.']);
        }

        $email = mb_strtolower(trim((string) $g->getEmail()));
        $verifie = (bool) ($g->user['email_verified'] ?? $g->user['verified_email'] ?? false);
        if ($email === '' || ! $verifie) {
            return redirect()->route('login')->withErrors(['email' => 'Ton adresse Google n’est pas vérifiée. Utilise ton e-mail et un mot de passe.']);
        }
        if (BlockedEmail::isBlocked($email)) {
            return redirect()->route('login')->withErrors(['email' => 'Votre compte a été suspendu. Contactez contact@swapiles.com.']);
        }

        $googleId = (string) $g->getId();
        $user = User::where('google_id', $googleId)->first() ?? User::where('email', $email)->first();

        if (! $user) {
            $request->session()->put(self::SESSION, [
                'id' => $googleId,
                'email' => $email,
                'name' => mb_substr(trim((string) $g->getName()) ?: strstr($email, '@', true), 0, 255),
            ]);

            return redirect()->route('register');
        }

        if ($user->is_banned) {
            return redirect()->route('login')->withErrors(['email' => 'Votre compte a été suspendu. Contactez contact@swapiles.com.']);
        }

        // Google a vérifié l'adresse : on relie le compte et on confirme l'e-mail.
        $user->forceFill([
            'google_id' => $user->google_id ?: $googleId,
            'email_verified_at' => $user->email_verified_at ?: now(),
        ])->save();

        Auth::login($user, true);
        \App\Models\UserSession::record($user->id, $request, 'login');
        $request->session()->regenerate();
        TerritoireContext::rememberForUser($user);

        return redirect()->intended(route('account.dashboard'));
    }
}
