<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Models\LiveEnchere;
use App\Models\LiveSession;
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
