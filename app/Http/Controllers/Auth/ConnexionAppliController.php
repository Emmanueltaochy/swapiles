<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\ConnexionAppli;
use App\Support\ConnexionSociale;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;
use Throwable;

/** Connexion Google / Facebook / Apple dans l'appli (voir ConnexionAppli). */
class ConnexionAppliController extends Controller
{
    /** Dans le navigateur du téléphone : renvoie vers l'appli (lien swapiles://). */
    public function ouvrir(string $jeton): View
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{48}$/', $jeton), 404);

        return view('auth.appli-ouvrir', ['lien' => ConnexionAppli::SCHEMA . '?jeton=' . $jeton]);
    }

    /** Dans l'appli : échange du jeton (avec le secret de l'appli) contre la connexion. */
    public function retour(Request $request): RedirectResponse
    {
        $identite = ConnexionAppli::reprendre((string) $request->query('jeton', ''), (string) $request->query('v', ''));
        if (! $identite) {
            return ConnexionSociale::echec('La connexion a expiré. Réessaie.');
        }

        return ConnexionSociale::terminer($request, (string) $identite['fournisseur'], (string) $identite['id'],
            (string) $identite['email'], (bool) $identite['verifie'], $identite['nom'] ?? null);
    }

    /**
     * iPhone : « Se connecter avec Apple » intégré (Face ID). L'appli envoie le
     * jeton d'identité signé par Apple ; on vérifie la signature avec les clés
     * publiques d'Apple, l'émetteur, le destinataire (l'appli) et l'expiration.
     */
    public function appleNatif(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'identityToken' => ['required', 'string', 'max:4000'],
            'nonce' => ['nullable', 'string', 'max:200'],
            'nom' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $infos = self::verifierJetonApple($donnees['identityToken'], $donnees['nonce'] ?? null);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['erreur' => 'La connexion avec Apple n’a pas abouti. Réessaie.'], 422);
        }

        $reponse = ConnexionSociale::terminer($request, 'apple', (string) $infos['sub'], (string) ($infos['email'] ?? ''),
            in_array($infos['email_verified'] ?? false, [true, 'true'], true), $donnees['nom'] ?? null);
        $erreur = session('errors')?->first('email');

        return response()->json(['redirection' => $reponse->getTargetUrl(), 'erreur' => $erreur ?: null]);
    }

    /** @return array<string, mixed> */
    public static function verifierJetonApple(string $jeton, ?string $nonce): array
    {
        $cles = Cache::remember('apple-cles-publiques', now()->addHours(12),
            fn () => Http::timeout(8)->get('https://appleid.apple.com/auth/keys')->throw()->json());
        $infos = (array) JWT::decode($jeton, JWK::parseKeySet($cles, 'RS256'));

        if (($infos['iss'] ?? null) !== 'https://appleid.apple.com'
            || ($infos['aud'] ?? null) !== (string) config('services.apple.bundle_id')
            || blank($infos['sub'] ?? null)) {
            throw new \RuntimeException('Jeton Apple non destiné à l’appli.');
        }
        // Nonce : Apple renvoie celui donné par l'appli (tel quel ou haché selon la version).
        if (filled($nonce) && isset($infos['nonce']) && ! in_array($infos['nonce'], [$nonce, hash('sha256', $nonce)], true)) {
            throw new \RuntimeException('Nonce Apple différent.');
        }

        return $infos;
    }
}
