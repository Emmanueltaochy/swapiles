<?php

namespace App\Http\Controllers\Stripe;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Stripe\StripeClient;

class StripeConnectController extends Controller
{
    public function onboarding()
    {
        $user = Auth::user();

        try {
            $stripe = new StripeClient(env('STRIPE_SECRET'));
            $this->ensureStripeAccount($user, $stripe);
            if (! $user->fresh()->stripe_account_id) {
                return $this->echecActivation();
            }

            $accountLink = $stripe->accountLinks->create([
                'account' => $user->fresh()->stripe_account_id,
                'refresh_url' => route('stripe.connect.refresh'),
                'return_url' => route('stripe.connect.return'),
                'type' => 'account_onboarding',
            ]);
        } catch (\Throwable $e) {
            report($e);
            \App\Services\StripeConnectAccountService::noterEchec('lien_page_stripe', $e);

            return $this->echecActivation();
        }

        return redirect($accountLink->url);
    }

    /**
     * Page d'activation « façon Vinted » : le vendeur reste sur Swap'Îles et
     * remplit IBAN / adresse / contact dans le composant Stripe intégré.
     */
    public function activate()
    {
        $user = Auth::user();

        try {
            $stripe = new StripeClient(env('STRIPE_SECRET'));
            $this->ensureStripeAccount($user, $stripe);
        } catch (\Throwable $e) {
            report($e);
            \App\Services\StripeConnectAccountService::noterEchec('page_activation', $e);

            return $this->echecActivation();
        }

        // Compte Stripe impossible à créer : on le dit, au lieu d'un chargement sans fin.
        if (! $user->fresh()->stripe_account_id) {
            return $this->echecActivation();
        }

        $ua = (string) request()->userAgent();
        // Dans l'appli, le formulaire intégré de Stripe ne peut pas ouvrir sa
        // fenêtre de vérification : on passe par la page Stripe (navigateur).
        $dansAppli = str_contains($ua, 'SwapilesApp') || str_contains($ua, '; wv)');

        // Lien Stripe préparé dès l'affichage : le bouton ouvre Stripe tout de
        // suite, sans nouvel aller-retour (le lien vaut quelques minutes).
        $lienStripe = null;
        if ($dansAppli) {
            $lienStripe = app(\App\Services\StripeConnectAccountService::class)->lienPageStripe($user->fresh());
        }

        return view('account.wallet.activate', ['dansAppli' => $dansAppli, 'lienStripe' => $lienStripe]);
    }

    /**
     * Renvoie le client_secret d'une Account Session pour monter le composant
     * d'onboarding intégré côté navigateur.
     */
    public function accountSession()
    {
        $user = Auth::user();

        try {
            $stripe = new StripeClient(env('STRIPE_SECRET'));
            $this->ensureStripeAccount($user, $stripe);

            if (! $user->fresh()->stripe_account_id) {
                return response()->json(['error' => "Le compte de paiement n'a pas pu être créé."], 503);
            }

            $session = $stripe->accountSessions->create([
                'account' => $user->fresh()->stripe_account_id,
                'components' => [
                    'account_onboarding' => ['enabled' => true],
                ],
            ]);

            return response()->json(['client_secret' => $session->client_secret]);
        } catch (\Throwable $e) {
            report($e);
            \App\Services\StripeConnectAccountService::noterEchec('session_integree', $e);

            return response()->json(['error' => "Impossible de démarrer l'activation."], 500);
        }
    }

    /**
     * Fin de l'onboarding intégré : on synchronise l'état du compte et on
     * renvoie le vendeur vers son portefeuille.
     */
    public function activated()
    {
        $user = Auth::user();

        try {
            if ($user->stripe_account_id) {
                $stripe = new StripeClient(env('STRIPE_SECRET'));
                $account = $stripe->accounts->retrieve($user->stripe_account_id);

                $user->update([
                    'stripe_charges_enabled' => $account->charges_enabled,
                    'stripe_payouts_enabled' => $account->payouts_enabled,
                    'stripe_details_submitted' => $account->details_submitted,
                    'stripe_onboarding_complete' => (
                        $account->charges_enabled
                        && $account->payouts_enabled
                        && $account->details_submitted
                    ),
                ]);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $message = $user->stripe_payouts_enabled
            ? '✅ Votre portefeuille est activé, vous pouvez recevoir vos paiements.'
            : 'Merci ! La vérification de votre portefeuille est en cours, cela peut prendre quelques minutes.';

        return redirect()->route('account.wallet.index')->with('status', $message);
    }

    /** Le formulaire intégré n'a pas pu s'afficher dans le navigateur (raison notée, sans donnée personnelle). */
    public function diag(\Illuminate\Http\Request $request)
    {
        $ua = (string) $request->userAgent();
        \App\Support\CarnetDiagnostic::ajouter('stripe-connect', [
            'quand' => now()->format('Y-m-d H:i'),
            'etape' => 'navigateur',
            'type' => 'affichage',
            'code' => null,
            'statut_http' => null,
            'message' => mb_substr(preg_replace('/[\w.+-]+@[\w-]+\.[\w.]+/u', '[e-mail]', (string) $request->input('raison', '')), 0, 200),
            'support' => (str_contains($ua, 'SwapilesApp') || str_contains($ua, '; wv)') ? 'appli' : 'web')
                . (str_contains($ua, 'iPhone') ? ' iPhone' : (str_contains($ua, 'Android') ? ' Android' : '')),
        ]);

        return response()->noContent();
    }

    /** Activation impossible : message clair, Emmanuel prévenu (une fois par heure). */
    private function echecActivation()
    {
        if (\Illuminate\Support\Facades\Cache::add('stripe:echec-activation:alerte', 1, now()->addHour())) {
            $dernier = \App\Support\CarnetDiagnostic::dernier('stripe-connect');
            \App\Support\Agent\Alerte::envoyer(
                '⚠️ Activation du portefeuille impossible (Stripe)',
                "Un membre n'a pas pu activer son portefeuille.\n"
                . ($dernier ? 'Raison donnée par Stripe : ' . ($dernier['code'] ?: $dernier['type']) . ' — ' . $dernier['message'] : 'Raison inconnue.'),
                url('/admin'),
                'stripe_activation'
            );
        }

        return redirect()->route('account.wallet.index')
            ->withErrors(['stripe' => "L’activation du portefeuille est momentanément indisponible. Notre équipe est prévenue et revient vers vous très vite. Vos annonces restent en ligne."]);
    }

    private function ensureStripeAccount($user, StripeClient $stripe): void
    {
        $accounts = app(\App\Services\StripeConnectAccountService::class);

        if ($user->stripe_account_id) {
            // Compte déjà créé mais pas encore finalisé : on renseigne le profil
            // d'activité pour éviter que Stripe demande un « site web » au particulier.
            // Une fois par semaine suffit : chaque appel à Stripe ralentit la page.
            if (! $user->stripe_payouts_enabled
                && \Illuminate\Support\Facades\Cache::add('stripe_profil_' . $user->id, 1, now()->addWeek())) {
                try {
                    $stripe->accounts->update($user->stripe_account_id, [
                        'business_profile' => $accounts->sellerBusinessProfile($user),
                    ]);
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            return;
        }

        // Création centralisée (Express, capability transfers) — cf. point 19.
        $accounts->ensureAccount($user);
    }

    public function refresh()
    {
        if (! Auth::check()) {
            return view('account.wallet.retour-stripe', ['expire' => true]);
        }

        return redirect()->route('stripe.connect.onboarding');
    }

    public function returned()
    {
        $user = Auth::user();

        // Page Stripe ouverte depuis l'appli, dans le navigateur du téléphone :
        // on invite simplement à revenir dans l'appli (l'état s'y met à jour).
        if (! $user) {
            return view('account.wallet.retour-stripe', ['expire' => false]);
        }

        if (!$user->stripe_account_id) {
            if (
            empty(auth()->user()->address_line1) ||
            empty(auth()->user()->postal_code) ||
            empty(auth()->user()->city)
        ) {
            return redirect()->route('account.addresses.edit')
                ->with('status', 'Votre compte vendeur est presque prêt. Complétez votre adresse pour générer vos bordereaux Colissimo.');
        }

        if (empty(auth()->user()->address_line1) || empty(auth()->user()->postal_code) || empty(auth()->user()->city)) {
            return redirect()->route('account.addresses.edit')->with('status', 'Complétez votre adresse pour finaliser votre profil vendeur.');
        }

        return redirect()->route('account.dashboard');
        }

        $stripe = new StripeClient(env('STRIPE_SECRET'));

        $account = $stripe->accounts->retrieve($user->stripe_account_id);

        $user->update([
            'stripe_charges_enabled' => $account->charges_enabled,
            'stripe_payouts_enabled' => $account->payouts_enabled,
            'stripe_details_submitted' => $account->details_submitted,
            'stripe_onboarding_complete' => (
                $account->charges_enabled
                && $account->payouts_enabled
                && $account->details_submitted
            ),
        ]);

        return redirect()
            ->route('account.dashboard')
            ->with('status', 'Compte Stripe connecté.');
    }
}
