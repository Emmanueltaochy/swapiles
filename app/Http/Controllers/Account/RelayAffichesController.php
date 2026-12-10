<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\RelayPoint;
use App\Support\AffichesRelais;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Espace relais › Affiches à imprimer (vitrine, comptoir, autocollants, flyers). */
class RelayAffichesController extends Controller
{
    public function index(Request $request)
    {
        $points = Auth::user()->managedRelayPoints()->orderBy('name')->get();
        abort_if($points->isEmpty(), 403);

        $point = $points->firstWhere('id', (int) $request->query('point')) ?? $points->first();

        return view('account.relay.affiches', [
            'points' => $points,
            'point' => $point,
            'affiches' => AffichesRelais::AFFICHES,
        ]);
    }

    public function show(Request $request, RelayPoint $point, string $affiche)
    {
        abort_unless(Auth::user()->managedRelayPoints()->whereKey($point->id)->exists(), 403);
        abort_unless(AffichesRelais::existe($affiche), 404);
        $a = AffichesRelais::AFFICHES[$affiche];

        if ($request->query('vue') === 'html') {
            return response(AffichesRelais::html($affiche, $point));
        }
        // Dans l'appli : aperçu dans une page Swap'Îles (pdf-appli.js).
        if ($request->query('vue') === 'apercu') {
            return view('account.relay.releve-apercu', [
                'titre' => $a['titre'] . ' (' . $a['format'] . ')',
                'contenu' => route('account.relay.affiche', [$point, $affiche, 'vue' => 'html']),
                'pdf' => route('account.relay.affiche', [$point, $affiche]),
                'fichier' => AffichesRelais::nomFichier($affiche, $point),
                'retour' => route('account.relay.affiches', ['point' => $point->id]),
                'retourTexte' => '← Retour aux affiches',
                'largeur' => AffichesRelais::pixels($a['l']),
                'hauteur' => AffichesRelais::pixels($a['h']),
            ]);
        }

        return response()->streamDownload(
            fn () => print(AffichesRelais::pdf($affiche, $point)),
            AffichesRelais::nomFichier($affiche, $point),
            ['Content-Type' => 'application/pdf'],
        );
    }
}
