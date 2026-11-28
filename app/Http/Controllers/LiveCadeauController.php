<?php

namespace App\Http\Controllers;

use App\Models\LiveCadeau;
use App\Models\LiveSession;
use App\Support\LiveCadeaux;
use App\Support\LiveService;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Cadeaux gratuits pendant les lives : lancement (vendeur) et participation. */
class LiveCadeauController extends Controller
{
    public function lancer(Request $request, LiveSession $live)
    {
        abort_unless($live->estVendeur($request->user()), 403);
        $data = $request->validate([
            'titre' => ['required', 'string', 'max:120'],
            'duree' => ['required', 'integer', 'in:' . implode(',', LiveCadeaux::DUREES)],
            'listing_id' => ['nullable', 'integer'],
        ], ['titre.required' => 'Indique ce que tu offres.']);

        try {
            LiveCadeaux::lancer($live, $data['titre'], (int) $data['duree'], $data['listing_id'] ?? null);
        } catch (HttpException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage() ?: 'Impossible de lancer le cadeau.'], $e->getStatusCode());
        }

        return response()->json(['ok' => true]);
    }

    public function participer(Request $request, LiveSession $live, LiveCadeau $cadeau)
    {
        abort_unless((int) $cadeau->live_session_id === (int) $live->id, 404);
        $r = LiveCadeaux::participer($cadeau, $request->user());

        return response()->json($r + [
            'message' => $r['erreur'] ? (LiveCadeaux::MESSAGES[$r['erreur']] ?? 'Impossible.') : '🤞 Tu participes ! Tirage à la fin du chrono.',
            'etat' => LiveCadeaux::etat($live, $request->user()),
        ], $r['ok'] || $r['erreur'] === 'deja' ? 200 : 422);
    }
}
