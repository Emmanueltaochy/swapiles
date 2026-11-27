<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Str;
use Stripe\StripeClient;

/**
 * Création / provisionnement d'un compte Stripe Connect (Express) vendeur.
 * Centralisé ici pour être réutilisé par l'onboarding (StripeConnectController)
 * ET par le provisionnement en arrière-plan à la publication (point 19).
 *
 * Le compte demande uniquement la capability « transfers » : Swap'Îles encaisse
 * l'acheteur sur le compte plateforme (separate charges and transfers) puis vire
 * le vendeur plus tard. Le vendeur n'a donc besoin d'un dossier complet qu'au
 * moment du virement, pas de la vente.
 */
class StripeConnectAccountService
{
    private ?StripeClient $stripe;

    public function __construct(?StripeClient $stripe = null)
    {
        $this->stripe = $stripe;
    }

    private function client(): StripeClient
    {
        return $this->stripe ??= new StripeClient(env('STRIPE_SECRET'));
    }

    /**
     * Garantit qu'un compte Connect existe pour ce vendeur, sans exiger de KYC.
     * Idempotent et best-effort : renvoie l'id du compte, ou null si la création
     * échoue (la publication d'annonce ne doit jamais être bloquée par Stripe).
     */
    public function ensureAccount(User $user): ?string
    {
        if ($user->stripe_account_id) {
            return $user->stripe_account_id;
        }

        $params = [
            'type' => 'express',
            'country' => 'FR',
            'email' => $user->email,
            'business_type' => 'individual',
            'business_profile' => $this->sellerBusinessProfile($user),
            'capabilities' => [
                'transfers' => ['requested' => true],
            ],
        ];

        try {
            try {
                $account = $this->client()->accounts->create($params);
            } catch (\Throwable $e) {
                // Filet : si le business_profile pose problème, on crée quand
                // même le compte (sans lui) pour ne jamais bloquer le vendeur.
                report($e);
                unset($params['business_profile']);
                $account = $this->client()->accounts->create($params);
            }
        } catch (\Throwable $e) {
            report($e);
            self::noterEchec('creation_compte', $e);

            return null;
        }

        $user->update(['stripe_account_id' => $account->id]);

        return $account->id;
    }

    /** Lien vers la page d'inscription Stripe (valable quelques minutes), ou null. */
    public function lienPageStripe(User $user): ?string
    {
        if (! $user->stripe_account_id) {
            return null;
        }

        try {
            return $this->client()->accountLinks->create([
                'account' => $user->stripe_account_id,
                'refresh_url' => route('stripe.connect.refresh'),
                'return_url' => route('stripe.connect.return'),
                'type' => 'account_onboarding',
            ])->url;
        } catch (\Throwable $e) {
            report($e);
            self::noterEchec('lien_page_stripe', $e);

            return null;
        }
    }

    /**
     * Garde la raison d'un échec Stripe (type, code, message sans e-mail ni
     * numéro) dans un carnet qui survit aux déploiements : visible dans le
     * diagnostic de déploiement, sans donnée personnelle.
     */
    public static function noterEchec(string $etape, \Throwable $e): void
    {
        $message = preg_replace(['/[\w.+-]+@[\w-]+\.[\w.]+/u', '/\b(acct|cus|pi|ch|tr|req|seti)_[A-Za-z0-9]+\b/', '/\d{4,}/'], ['[e-mail]', '$1_…', '…'], mb_substr($e->getMessage(), 0, 220));
        $ua = (string) request()?->userAgent();
        \App\Support\CarnetDiagnostic::ajouter('stripe-connect', [
            'quand' => now()->format('Y-m-d H:i'),
            'etape' => $etape,
            'type' => class_basename($e),
            'code' => method_exists($e, 'getStripeCode') ? $e->getStripeCode() : null,
            'statut_http' => method_exists($e, 'getHttpStatus') ? $e->getHttpStatus() : null,
            'message' => $message,
            'support' => str_contains($ua, 'SwapilesApp') || str_contains($ua, '; wv)') ? 'appli' : 'web',
        ]);
    }

    /**
     * Profil d'activité pré-rempli : le vendeur est un particulier qui revend
     * ses articles d'occasion. En fournissant l'URL (page profil) et une
     * description, Stripe ne réclame pas de « site web d'entreprise ».
     *
     * ⚠️ Stripe exige une URL ABSOLUE (https://…) pour business_profile[url].
     *
     * @return array<string,string>
     */
    public function sellerBusinessProfile(User $user): array
    {
        $url = route('profiles.show', $user);
        if (! Str::startsWith($url, ['http://', 'https://'])) {
            $url = rtrim((string) env('APP_CANONICAL_URL', 'https://swapiles.com'), '/') . '/' . ltrim($url, '/');
        }

        return [
            'mcc' => '5931', // Used Merchandise and Secondhand Stores
            'url' => $url,
            'product_description' => "Revente d'articles d'occasion entre particuliers sur la marketplace Swap'Îles.",
        ];
    }
}
