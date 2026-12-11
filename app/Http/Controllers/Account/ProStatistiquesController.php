<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Support\ComptePro;
use App\Support\StatistiquesPro;
use Illuminate\Http\Request;

/** Statistiques du vendeur pro : vues, favoris et messages par annonce, sur 7 ou 30 jours. */
class ProStatistiquesController extends Controller
{
    public function index(Request $request)
    {
        $pro = $request->user();
        abort_unless(ComptePro::estPro($pro), 404);

        return view('account.pro.statistiques', ['pro' => $pro] + StatistiquesPro::calculer($pro, (int) $request->query('jours', 7)));
    }
}
