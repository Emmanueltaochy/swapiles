<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Jobs\EnvoyerCommandeShopify;
use App\Jobs\SynchroniserShopify;
use App\Models\Listing;
use App\Models\ShopifyBoutique;
use App\Models\Transaction;
use App\Services\ShopifyClient;
use App\Services\ShopifyException;
use App\Support\ComptePro;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Espace pro : connexion de la boutique Shopify (app du Dev Dashboard :
 * identifiant client + secret), import du catalogue, renvoi d'une commande en
 * erreur. Le secret et le jeton ne sont jamais réaffichés ni journalisés.
 */
class ShopifyController extends Controller
{
    public function show(Request $request)
    {
        $pro = $this->pro($request);
        $boutique = ShopifyBoutique::where('user_id', $pro->id)->first();

        return view('account.pro.shopify', [
            'pro' => $pro,
            'boutique' => $boutique,
            'annoncesEnLigne' => $boutique ? Listing::where('user_id', $pro->id)->whereNotNull('shopify_variant_id')->where('status', 'published')->count() : 0,
            'ventesEnErreur' => $boutique ? Transaction::with('listing')->where('seller_id', $pro->id)->where('shopify_statut', 'erreur')->latest()->limit(20)->get() : collect(),
        ]);
    }

    public function connecter(Request $request, ShopifyClient $client)
    {
        $pro = $this->pro($request);
        $request->merge(['domaine' => ShopifyClient::normaliserDomaine($request->input('domaine'))]);
        $data = $request->validate([
            'domaine' => ['required', 'string', 'max:255', 'regex:' . ShopifyClient::DOMAINE_REGEX],
            'client_id' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/'],
            'client_secret' => ['required', 'string', 'min:16', 'max:255'],
        ], [
            'domaine.required' => 'Indiquez l’adresse de votre boutique (….myshopify.com).',
            'domaine.regex' => 'L’adresse doit être de la forme ma-boutique.myshopify.com.',
            'client_id.required' => 'Collez l’identifiant client (Client ID) de l’app.',
            'client_id.min' => 'Cet identifiant paraît incomplet : copiez-le en entier.',
            'client_id.regex' => 'L’identifiant client ne contient que des lettres et des chiffres : copiez-le à nouveau.',
            'client_secret.required' => 'Collez le secret client (Client secret) de l’app.',
            'client_secret.min' => 'Ce secret paraît incomplet : copiez-le en entier.',
        ]);
        $clientId = trim($data['client_id']);
        $secret = trim($data['client_secret']);

        try {
            $infos = $client->verifier($data['domaine'], $clientId, $secret);
        } catch (ShopifyException $e) {
            Log::info('Shopify : connexion refusée', ['user_id' => $pro->id, 'erreur' => $e->codeCourt]);

            return back()->withInput($request->except('client_secret'))
                ->withErrors(['client_secret' => ShopifyException::libelle($e->codeCourt)]);
        }

        ShopifyBoutique::updateOrCreate(['user_id' => $pro->id], [
            'domaine' => $data['domaine'],
            'client_id' => $clientId,
            'client_secret' => $secret,
            'jeton' => $infos['jeton'],
            'jeton_expire_at' => $infos['expire_at'],
            'location_id' => $infos['location_id'],
            'nom_boutique' => $infos['nom'],
            'connectee_at' => now(),
            'derniere_erreur' => null,
        ]);
        Log::info('Shopify : boutique connectée', ['user_id' => $pro->id]);

        return redirect()->route('account.pro.shopify')
            ->with('status', '✅ Boutique « ' . $infos['nom'] . ' » connectée. Vous pouvez importer vos produits.');
    }

    public function deconnecter(Request $request)
    {
        $pro = $this->pro($request);
        ShopifyBoutique::where('user_id', $pro->id)->delete();
        Log::info('Shopify : boutique déconnectée', ['user_id' => $pro->id]);

        return redirect()->route('account.pro.shopify')
            ->with('status', 'Boutique Shopify déconnectée. Vos annonces restent en ligne, mais leur stock n’est plus suivi.');
    }

    public function importer(Request $request)
    {
        $pro = $this->pro($request);
        $boutique = ShopifyBoutique::where('user_id', $pro->id)->firstOrFail();
        SynchroniserShopify::dispatch($boutique->id);

        return redirect()->route('account.pro.shopify')
            ->with('status', 'Import lancé 🛍️ Vos produits en stock apparaissent dans quelques minutes.');
    }

    /** Renvoie vers Shopify une vente dont la commande n'a pas pu être créée. */
    public function renvoyer(Request $request, Transaction $transaction)
    {
        $pro = $this->pro($request);
        abort_unless((int) $transaction->seller_id === (int) $pro->id, 403);
        abort_unless($transaction->shopify_statut === 'erreur' && blank($transaction->shopify_order_id), 409);
        EnvoyerCommandeShopify::dispatch($transaction->id);

        return back()->with('status', 'Vente renvoyée vers Shopify.');
    }

    private function pro(Request $request)
    {
        $pro = $request->user();
        abort_unless(ComptePro::estPro($pro), 404);

        return $pro;
    }
}
