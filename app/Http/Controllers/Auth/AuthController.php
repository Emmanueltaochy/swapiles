<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Jobs\SendEmailVerification;
use App\Jobs\SendWelcomeEmail;
use App\Models\User;
use App\Support\TerritoireContext;
use App\Support\ConnexionSociale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function showLogin(Request $request)
    {
        $this->rememberIntendedFrom($request);

        return view('auth.login');
    }

    public function showRegister(Request $request)
    {
        $this->rememberIntendedFrom($request);

        // Parrainage : code capté par un lien d'invitation (ou le lien différé).
        $capte = \App\Support\ParrainageService::codeCapte($request);
        $parrain = $capte['code'] ? \App\Support\ParrainageService::parrainDuCode($capte['code']) : null;
        if ($parrain && ! \App\Support\ParrainageService::actifPour($parrain)) {
            $parrain = null;
        }

        if ($request->boolean('sans_google')) {
            $request->session()->forget(ConnexionSociale::SESSION);
        }

        return view('auth.register', [
            // Inscription commencée avec Google / Apple : nom et e-mail déjà connus, pas de mot de passe.
            'google' => $request->session()->get(ConnexionSociale::SESSION),
            'territoirePreselect' => TerritoireContext::resolve($request),
            'parrainageVisible' => config('referral.enabled') || $parrain !== null,
            'codeParrainage' => $parrain?->code_parrainage,
            'parrainInvitant' => $parrain ? \App\Support\ParrainageService::prenom($parrain) : null,
        ]);
    }

    /**
     * Mémorise la page consultée avant l'auth pour y revenir après connexion /
     * inscription (redirect()->intended()). Presque toujours déclenchée par une
     * intention d'achat depuis une fiche annonce : on ne doit pas la perdre.
     */
    private function rememberIntendedFrom(Request $request): void
    {
        // Ne pas écraser une destination déjà mémorisée (ex. connexion -> inscription,
        // ou intended posé par le middleware auth sur une route protégée).
        if ($request->session()->has('url.intended')) {
            return;
        }

        // Aucune page précédente connue (ex. retour d'Apple, nouvelle session) : pas de destination.
        if (! $request->headers->has('referer') && ! $request->session()->has('_previous.url')) {
            return;
        }

        $previous = url()->previous();
        if (blank($previous) || ! str_starts_with($previous, (string) config('app.url'))) {
            return;
        }

        // Ne pas revenir sur une page d'auth (éviterait une boucle).
        $path = (string) parse_url($previous, PHP_URL_PATH);
        foreach (['/connexion', '/inscription', '/deconnexion', '/mot-de-passe', '/magic-link', '/admin', '/auth/'] as $authPath) {
            if (str_starts_with($path, $authPath)) {
                return;
            }
        }

        $request->session()->put('url.intended', $previous);
    }

    /**
     * Empêche un membre non administrateur d'être renvoyé vers /admin après
     * connexion (il y recevrait un accès refusé). On oublie alors la
     * destination mémorisée pour retomber sur son tableau de bord.
     */
    private function forgetAdminIntendedForNonAdmin(Request $request): void
    {
        $intended = (string) $request->session()->get('url.intended', '');
        if ($intended === '') {
            return;
        }

        $path = (string) parse_url($intended, PHP_URL_PATH);

        if (str_starts_with($path, '/admin') && ! optional(Auth::user())->isAdmin()) {
            $request->session()->forget('url.intended');
        }
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        // « Rester connecté » est coché par défaut (voir le formulaire). Sans
        // mémorisation, la session expire au bout de quelques heures et le
        // membre doit se reconnecter, ce qu'aucune app grand public ne fait.
        if (Auth::attempt($credentials, $request->boolean('remember', true))) {
            if (Auth::user()->is_banned || \App\Models\BlockedEmail::isBlocked(Auth::user()->email)) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors([
                    'email' => 'Votre compte a été suspendu. Contactez contact@swapiles.com.',
                ])->onlyInput('email');
            }

            \App\Models\UserSession::record(Auth::id(), $request, 'login', 'email');

            $request->session()->regenerate();

            // « Rester connecté » décoché (ordinateur partagé) : la connexion ne
            // sera pas prolongée automatiquement (voir KeepMemberSignedIn).
            if (! $request->boolean('remember', true)) {
                $request->session()->put(\App\Http\Middleware\KeepMemberSignedIn::SANS_MEMORISATION, true);
            }
            $this->forgetAdminIntendedForNonAdmin($request);

            // Le sélecteur d'île suit le compte qui vient de se connecter : sans
            // ça, l'île choisie par un autre compte sur le même appareil restait
            // active (membre réunionnais basculé sur une autre île).
            TerritoireContext::rememberForUser(Auth::user());

            return redirect()->intended(route('account.dashboard'));
        }

        return back()->withErrors([
            'email' => 'Identifiants incorrects.',
        ])->onlyInput('email');
    }

    public function register(Request $request)
    {
        // Inscription commencée avec Google / Apple : e-mail vérifié par eux, pas de mot de passe.
        $google = $request->session()->get(ConnexionSociale::SESSION);
        if (is_array($google) && filled($google['email'] ?? null)) {
            $request->merge(['email' => $google['email']]);
        } else {
            $google = null;
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email', function ($attribute, $value, $fail) {
                if (\App\Models\BlockedEmail::isBlocked($value)) {
                    $fail("Cette adresse e-mail n’est pas autorisée à s’inscrire.");
                }
            }],
            'password' => $google ? ['nullable'] : ['required', 'string', 'min:8', 'confirmed'],
            'comment_connu' => ['nullable', 'string', 'max:255'],
            'comment_connu_autre' => ['nullable', 'string', 'max:255'],
            'reseaux' => ['nullable', 'array'],
            'reseaux.*' => ['string', 'max:50'],
            'territoire' => ['required', 'string', 'in:La Réunion,Martinique,Guadeloupe,Guyane,Mayotte'],
            'code_parrainage' => ['nullable', 'string', 'max:20', function ($attribute, $value, $fail) {
                $parrain = \App\Support\ParrainageService::parrainDuCode($value);
                if (! $parrain || ! \App\Support\ParrainageService::actifPour($parrain)) {
                    $fail('Ce code de parrainage n’existe pas. Vérifie-le ou laisse le champ vide.');
                }
            }],
        ]);

        $commentConnu = $data['comment_connu'] ?? null;

        // Si « Réseaux sociaux » est choisi, on précise le(s)quel(s).
        if (is_string($commentConnu) && str_starts_with($commentConnu, 'Réseaux sociaux') && ! empty($data['reseaux'])) {
            $reseaux = array_slice(array_filter($data['reseaux']), 0, 8);
            $commentConnu = 'Réseaux sociaux : ' . implode(', ', $reseaux);
        }

        // Si « Autre » est choisi, on enregistre la précision saisie.
        if ($commentConnu === 'Autre' && ! empty($data['comment_connu_autre'])) {
            $commentConnu = 'Autre : ' . $data['comment_connu_autre'];
        }

        $commentConnu = $commentConnu ? mb_substr($commentConnu, 0, 255) : null;

        $user = User::create([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            // Compte Google / Apple : mot de passe aléatoire (connexion par Google ou « mot de passe oublié »).
            'password' => Hash::make($google ? \Illuminate\Support\Str::random(40) : $data['password']),
            'territoire' => $data['territoire'],
            'comment_connu' => $commentConnu,
            'rating' => 0,
            'transactions_count' => 0,
        ]);

        if ($google) {
            $colonne = ConnexionSociale::COLONNES[$google['fournisseur'] ?? 'google'] ?? 'google_id';
            $user->forceFill([$colonne => $google['id'], 'email_verified_at' => now(), 'inscrit_via' => $google['fournisseur'] ?? 'google'])->save();
            $request->session()->forget(ConnexionSociale::SESSION);
        } else {
            $user->forceFill(['inscrit_via' => 'email'])->save();
        }

        // Un membre qui vient de s'inscrire reste connecté : le renvoyer vers
        // l'écran de connexion quelques heures plus tard le ferait fuir.
        Auth::login($user, true);

        \App\Models\UserSession::record($user->id, $request, 'registration', $google['fournisseur'] ?? ($google ? 'google' : 'email'));

        // Parrainage : rattachement au parrain (jamais bloquant pour l'inscription).
        $parrainageGa = null;
        if (! empty($data['code_parrainage'])) {
            try {
                $capte = \App\Support\ParrainageService::codeCapte($request);
                $source = $capte['code'] === \App\Support\CodeParrainage::normaliser($data['code_parrainage']) ? $capte['source'] : 'saisie';
                if (\App\Support\ParrainageService::attacher($user, $data['code_parrainage'], $source) === null) {
                    $parrainageGa = ['event' => 'referral_signup', 'params' => ['source' => $source]];
                }
                $request->session()->forget(['parrainage_code', 'parrainage_source']);
                \Illuminate\Support\Facades\Cookie::queue(\Illuminate\Support\Facades\Cookie::forget(config('referral.cookie')));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        try {
            // Deux e-mails distincts, volontairement : la confirmation d'adresse
            // part seule (texte + HTML, un seul lien) pour arriver à coup sûr,
            // l'e-mail de bienvenue reste l'e-mail d'accueil.
            if (! $google) {
                SendEmailVerification::dispatch($user->id);
            }
            SendWelcomeEmail::dispatch($user->id);
        } catch (\Throwable $e) {
            report($e);
        }

        // Retour sur la page consultée avant l'inscription (fiche annonce le
        // plus souvent), sinon tableau de bord.
        return redirect()->intended(route('account.dashboard'))
            ->with('status', "Bienvenue sur Swap'Îles ! Un e-mail de bienvenue vient de vous être envoyé.")
            ->with('pixel_event', ['event' => 'CompleteRegistration', 'params' => []])
            ->with('ga_event', $parrainageGa)
            ->withCookie(TerritoireContext::cookie($data['territoire']));
    }

    public function verifyEmail(Request $request, $id, $hash)
    {
        $user = User::find($id);

        if (!$user || !hash_equals((string) $hash, sha1($user->email))) {
            abort(403);
        }

        if (is_null($user->email_verified_at)) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        if (Auth::check() && Auth::id() === $user->id) {
            return redirect()->route('account.dashboard')
                ->with('status', '✅ Votre adresse e-mail est confirmée, merci !');
        }

        return redirect()->route('login')
            ->with('status', '✅ Adresse e-mail confirmée. Vous pouvez vous connecter.');
    }

    public function resendVerification(Request $request)
    {
        $user = $request->user();

        if ($user && is_null($user->email_verified_at)) {
            try {
                SendEmailVerification::dispatch($user->id);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return back()->with('status', 'E-mail de confirmation renvoyé. Pensez à regarder dans vos indésirables.');
    }

    public function logout(Request $request)
    {
        // CET appareil seulement. Auth::logout() changeait le jeton de
        // mémorisation du compte : se déconnecter sur l'ordinateur faisait
        // perdre la connexion de l'appli sur le téléphone, quelques jours plus
        // tard, sans raison apparente pour le membre.
        Auth::logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
