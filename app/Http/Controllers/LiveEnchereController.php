<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Models\LiveEnchere;
use App\Models\LiveSession;
use App\Services\StripePaymentIntentService;
use App\Support\LiveEncheres;
use App\Support\LiveService;
use Illuminate\Http\Request;

/** Enchères pendant un live : le vendeur lance et valide, les spectateurs enchérissent. */
class LiveEnchereController extends Controller
{
    private function enchereDuLive(LiveSession $live, LiveEnchere $enchere): void
    {
        abort_unless((int) $enchere->live_session_id === (int) $live->id, 404);
    }

    /** Vendeur : article en vente fixe ou aux enchères. */
    public function mode(Request $request, LiveSession $live, Listing $listing)
    {
        abort_unless($live->estVendeur($request->user()), 403);
        abort_unless(\App\Support\LiveAcces::encheres($request->user()), 403, 'Les enchères sont en test.');
        abort_unless($live->articles()->whereKey($listing->id)->exists(), 404);
        $data = $request->validate(['mode' => ['required', 'in:fixe,enchere']]);
        $live->articles()->updateExistingPivot($listing->id, ['mode' => $data['mode']]);
        LiveService::oublierEtat($live);

        return response()->json(['ok' => true]);
    }

    /** Vendeur : lance le compte à rebours. */
    public function lancer(Request $request, LiveSession $live)
    {
        abort_unless($live->estVendeur($request->user()), 403);
        $data = $request->validate([
            'listing_id' => ['required', 'integer'],
            'depart' => ['required', 'numeric', 'min:1', 'max:100000'],
            'pas' => ['required', 'integer'],
            'duree' => ['required', 'integer'],
            'mort_subite' => ['nullable', 'boolean'],
        ]);
        $article = $live->articles()->whereKey($data['listing_id'])->firstOrFail();

        try {
            $e = LiveEncheres::lancer($live, $article, LiveEncheres::centimes($data['depart']), (int) $data['pas'], (int) $data['duree'], (bool) ($data['mort_subite'] ?? false));
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $ex) {
            return response()->json(['ok' => false, 'message' => $ex->getMessage()], $ex->getStatusCode());
        }

        return response()->json(['ok' => true, 'enchere' => $e->id]);
    }

    public function accepter(Request $request, LiveSession $live, LiveEnchere $enchere)
    {
        abort_unless($live->estVendeur($request->user()), 403);
        $this->enchereDuLive($live, $enchere);
        LiveEncheres::accepter($enchere);

        return response()->json(['ok' => true]);
    }

    public function refuser(Request $request, LiveSession $live, LiveEnchere $enchere)
    {
        abort_unless($live->estVendeur($request->user()), 403);
        $this->enchereDuLive($live, $enchere);
        LiveEncheres::refuser($enchere);

        return response()->json(['ok' => true]);
    }

    /** Spectateur : « je m'engage à payer si je gagne » (une fois). */
    public function conditions(Request $request)
    {
        abort_unless($request->user(), 401);
        $request->user()->forceFill(['encheres_conditions_at' => now()])->save();

        return response()->json(['ok' => true]);
    }

    /** Acheteur : comment il récupère ses articles gagnés dans ce live. */
    public function remise(Request $request, LiveSession $live)
    {
        $user = $request->user();
        abort_unless($user, 401);
        abort_if($live->estVendeur($user), 403);
        $data = $request->validate([
            'mode' => ['required', 'string', 'in:rdv,relais,livraison'],
            'relay_point_id' => ['nullable', 'integer'],
            'nom' => ['nullable', 'string', 'max:120'],
            'telephone' => ['nullable', 'string', 'max:40'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'code_postal' => ['nullable', 'string', 'max:20'],
            'ville' => ['nullable', 'string', 'max:120'],
        ]);

        if ($erreur = \App\Support\LiveRemise::choisir($live, $user, $data)) {
            return response()->json(['ok' => false, 'message' => $erreur], 422);
        }

        return response()->json(['ok' => true, 'choix' => \App\Support\LiveRemise::libelleChoix($live, \App\Support\LiveRemise::choix($live, $user))]);
    }

    /** Vendeur : modes de remise proposés pour ce live. */
    public function remiseReglages(Request $request, LiveSession $live)
    {
        abort_unless($live->estVendeur($request->user()), 403);
        $live->forceFill(self::reglagesRemise($request))->save();
        \App\Support\LiveService::oublierEtat($live);

        return back()->with('status', 'Remise des articles enregistrée ✅');
    }

    /** Lit et valide les réglages de remise (formulaire de création ou du live). */
    public static function reglagesRemise(Request $request): array
    {
        $data = $request->validate([
            'remise_rdv' => ['nullable', 'boolean'],
            'remise_rdv_lieu' => ['nullable', 'required_if:remise_rdv,1', 'string', 'max:160'],
            'remise_rdv_quand' => ['nullable', 'required_if:remise_rdv,1', 'string', 'max:120'],
            'remise_relais' => ['nullable', 'boolean'],
            'remise_livraison' => ['nullable', 'boolean'],
            'remise_livraison_prix' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'remise_livraison_zone' => ['nullable', 'string', 'max:120'],
        ], [
            'remise_rdv_lieu.required_if' => 'Indiquez le lieu du rendez-vous.',
            'remise_rdv_quand.required_if' => 'Indiquez le jour et l’heure du rendez-vous.',
        ]);
        $rdv = (bool) ($data['remise_rdv'] ?? false);

        return [
            'remise_rdv_lieu' => $rdv ? $data['remise_rdv_lieu'] : null,
            'remise_rdv_quand' => $rdv ? $data['remise_rdv_quand'] : null,
            'remise_relais' => (bool) ($data['remise_relais'] ?? false),
            'remise_livraison' => (bool) ($data['remise_livraison'] ?? false),
            'remise_livraison_prix' => round((float) ($data['remise_livraison_prix'] ?? 0), 2),
            'remise_livraison_zone' => $data['remise_livraison_zone'] ?? null,
        ];
    }

    /** Prépare l'enregistrement de la carte (formulaire sécurisé Stripe, rien n'est débité). */
    public function cartePreparer(Request $request, StripePaymentIntentService $stripe)
    {
        $user = $request->user();
        abort_unless($user, 401);
        abort_if(blank(env('STRIPE_KEY')) || blank(env('STRIPE_SECRET')), 503, 'Paiement indisponible pour le moment.');

        $client = $stripe->resolveCustomerId($user);
        abort_unless($client, 503, 'Paiement indisponible pour le moment.');

        try {
            $si = $stripe->creerSetupIntent($client);
        } catch (\Throwable $e) {
            report($e);
            abort(503, 'Paiement indisponible pour le moment.');
        }

        return response()->json(['client_secret' => $si->client_secret, 'cle' => env('STRIPE_KEY')]);
    }

    /** La carte est enregistrée : on le vérifie chez Stripe, puis on la garde pour les enchères. */
    public function carteConfirmer(Request $request, StripePaymentIntentService $stripe)
    {
        $user = $request->user();
        abort_unless($user, 401);
        $data = $request->validate(['setup_intent' => ['required', 'string', 'max:255']]);

        $carte = $user->stripe_customer_id ? $stripe->carteEnregistree($data['setup_intent'], $user->stripe_customer_id) : null;
        if (! $carte) {
            return response()->json(['ok' => false, 'message' => 'La carte n’a pas pu être enregistrée. Réessaie.'], 422);
        }

        $user->forceFill([
            'encheres_carte_pm' => $carte['pm'],
            'encheres_carte_libelle' => $carte['libelle'],
            // Enregistrer sa carte, c'est accepter la règle affichée juste au-dessus.
            'encheres_conditions_at' => $user->encheres_conditions_at ?? now(),
        ])->save();

        return response()->json(['ok' => true, 'carte' => $carte['libelle']]);
    }

    public function encherir(Request $request, LiveSession $live, LiveEnchere $enchere)
    {
        abort_unless($request->user(), 401);
        $this->enchereDuLive($live, $enchere);
        $data = $request->validate(['montant' => ['nullable', 'numeric', 'min:1', 'max:100000']]);

        $r = LiveEncheres::encherir($enchere, $request->user(), isset($data['montant']) ? LiveEncheres::centimes($data['montant']) : null);

        return response()->json($r + [
            'message' => $r['erreur'] ? (LiveEncheres::MESSAGES_REFUS[$r['erreur']] ?? 'Offre impossible.') : null,
            'etat' => LiveEncheres::etat($live, $request->user()),
        ], $r['ok'] ? 200 : 422);
    }

    public function preEncherir(Request $request, LiveSession $live, Listing $listing)
    {
        abort_unless($request->user(), 401);
        $data = $request->validate(['montant' => ['required', 'numeric', 'min:1', 'max:10000']]);
        $r = LiveEncheres::preEncherir($live, $listing, $request->user(), LiveEncheres::centimes($data['montant']));

        return response()->json($r + [
            'message' => $r['erreur'] ? (LiveEncheres::MESSAGES_REFUS[$r['erreur']] ?? 'Pré-enchère impossible.') : null,
        ], $r['ok'] ? 200 : 422);
    }
}
