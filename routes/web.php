<?php

use App\Http\Controllers\Account\TransactionDetailController;

use App\Http\Controllers\Account\TransactionController;

use App\Http\Controllers\ListingOfferController;

use App\Http\Controllers\Auth\PasswordResetController;

use App\Http\Controllers\SearchSuggestionController;

use App\Http\Controllers\PublicActivityController;

use App\Http\Controllers\Stripe\StripeConnectController;

use App\Http\Controllers\Transaction\TransactionWorkflowController;

use App\Http\Controllers\Checkout\CheckoutController;

use App\Http\Controllers\Stripe\StripeWebhookController;

use App\Http\Controllers\ProfileController;

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\MagicLinkController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\Account\ListingManageController;
use App\Http\Controllers\Account\MessageController;
use App\Http\Controllers\Account\FavoriteController;
use App\Http\Controllers\Account\WalletController;
use App\Http\Controllers\Account\ProfileSettingsController;

use App\Http\Controllers\HomeController;
use App\Http\Controllers\ListingController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
// Stories automatiques : les nouveautés d'un dressing (visionneuse de l'accueil).
Route::get('/stories/{user}', [\App\Http\Controllers\StoryController::class, 'show'])->middleware('throttle:120,1')->name('stories.show');
Route::post('/stories/{user}/vu', [\App\Http\Controllers\StoryController::class, 'vu'])->middleware(['auth', 'throttle:120,1'])->name('stories.vu');

// Fichiers de vérification permettant aux liens swapiles.com d'ouvrir
// directement l'application quand elle est installée (App Links / Universal
// Links). Doivent rester accessibles publiquement, sans redirection.
// L'application signale qu'elle est utilisée par le membre connecté : le
// site ne lui propose plus de la télécharger (bandeau).
Route::post('/appli/vue', function (\Illuminate\Http\Request $request) {
    $membre = $request->user();

    if ($membre && (! $membre->appli_vue_at || $membre->appli_vue_at->lt(now()->subHours(12)))) {
        $membre->forceFill(['appli_vue_at' => now()])->saveQuietly();
    }

    return response()->noContent();
})->middleware('throttle:30,1')->name('app.seen');

// Présence en direct : le navigateur confirme qu'un humain est sur la page
// (public/js/presence.js). Sert au compteur « en ligne » de l'administration.
Route::post('/presence', function (\Illuminate\Http\Request $request) {
    $donnees = $request->validate([
        'path' => ['nullable', 'string', 'max:500'],
        'appli' => ['nullable', 'boolean'],
        'utm' => ['nullable', 'string', 'max:100'],
        'ref' => ['nullable', 'string', 'max:500'],
        'page' => ['nullable', 'boolean'],
    ]);

    \App\Support\VisiteursEnDirect::enregistrer($request, $donnees);

    return response()->noContent();
})->middleware('throttle:30,1')->name('presence');

// L'appli signale chaque lancement (identifiant anonyme tiré au hasard) :
// nombre réel d'installations iPhone / Android utilisées.
Route::post('/appli/installation', function (\Illuminate\Http\Request $request) {
    $donnees = $request->validate([
        'id' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{16,64}$/'],
        'plateforme' => ['required', 'in:ios,android'],
    ]);

    $ile = \App\Support\TerritoireContext::fromCookie($request) ?? \App\Support\TerritoireContext::fromProfile($request);
    $nouvelle = \App\Support\InstallationsAppli::ouverture($donnees['id'], $donnees['plateforme'], $ile);

    // Parrainage, lien différé : l'appli vient d'être installée après un
    // clic sur un lien d'invitation (même connexion) → code pré-rempli.
    if ($nouvelle) {
        try {
            \App\Support\ParrainageService::apparierInstallation($request, $donnees['plateforme']);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    return response()->noContent();
})->middleware('throttle:20,1')->name('app.installation');

Route::get('/.well-known/assetlinks.json', [\App\Http\Controllers\DeepLinkController::class, 'android'])
    ->name('deeplinks.android');
Route::get('/.well-known/apple-app-site-association', [\App\Http\Controllers\DeepLinkController::class, 'apple'])
    ->name('deeplinks.apple');

Route::get('/territoire/{territoire}', function (\Illuminate\Http\Request $request, string $territoire) {
    $territoires = \App\Support\TerritoireContext::CLES;

    abort_unless(isset($territoires[$territoire]), 404);

    // Lien de pub (« /territoire/reunion?utm_source=meta&fbclid=… ») : on garde
    // les paramètres, sinon Meta et Google perdent la trace du clic.
    return redirect()
        ->route('home', $request->query())
        ->withCookie(\App\Support\TerritoireContext::cookie($territoires[$territoire]));
})->name('territoire.switch');
Route::get('/recherche', [HomeController::class, 'search'])->name('search');
Route::post('/recherche/photo', [\App\Http\Controllers\RecherchePhotoController::class, 'chercher'])
    ->middleware('throttle:6,1')->name('search.photo');

// Jeton de sécurité frais, demandé par l'appli quand elle revient au premier
// plan : une page ouverte depuis des jours garderait sinon un jeton périmé, et
// le premier envoi échouerait. Cet appel prolonge aussi la session.
Route::get('/jeton', function () {
    return response()->json(['jeton' => csrf_token()])
        ->header('Cache-Control', 'no-store, private');
})->middleware('throttle:60,1')->name('csrf.refresh');

// Point 17b : alerte « préviens-moi » sur une recherche sans résultat (capture e-mail).
Route::post('/recherche/alerte', [\App\Http\Controllers\SearchAlertController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('search.alert.store');

// Suivi newsletter (ouvertures + clics) — accès public, sans authentification
Route::get('/n/o/{token}', [\App\Http\Controllers\NewsletterTrackingController::class, 'open'])->name('newsletter.open');
Route::get('/n/c/{token}', [\App\Http\Controllers\NewsletterTrackingController::class, 'click'])->name('newsletter.click');

// Pages de destination SEO : catalogue par territoire et par catégorie
Route::get('/iles/{territoire}', [\App\Http\Controllers\CatalogController::class, 'territoire'])->name('catalog.territoire');
Route::get('/iles/{territoire}/{categorie}', [\App\Http\Controllers\CatalogController::class, 'category'])->name('catalog.category');

// Pages légales
Route::get('/mentions-legales', [\App\Http\Controllers\LegalController::class, 'mentions'])->name('legal.mentions');
Route::get('/cgu', [\App\Http\Controllers\LegalController::class, 'cgu'])->name('legal.cgu');
Route::get('/cgv', [\App\Http\Controllers\LegalController::class, 'cgv'])->name('legal.cgv');
Route::view('/vendeurs-professionnels', 'legal.vendeurs-pro')->name('legal.vendeurs-pro');
Route::get('/confidentialite', [\App\Http\Controllers\LegalController::class, 'confidentialite'])->name('legal.privacy');
Route::get('/faq', [\App\Http\Controllers\LegalController::class, 'faq'])->name('faq');
Route::view('/comment-ca-marche', 'comment-ca-marche')->name('comment-ca-marche');
// Vendre en live : présentation pour les particuliers ET les pros.
Route::get('/vendre-en-live', function () {
    $chiffres = \Illuminate\Support\Facades\Cache::remember('pro:live-shopping:chiffres', 600, fn () => [
        'membres' => \App\Models\User::count(),
        'annonces' => \App\Models\Listing::where('status', 'published')->count(),
    ]);

    return view('live.vendre', $chiffres);
})->name('live-shopping');
// Ancienne adresse (liens déjà envoyés aux pros).
Route::get('/pro/live-shopping', fn () => redirect()->route('live-shopping', status: 301))->name('pro.live-shopping');
// Présentation aux collectivités et services de l'État (réemploi, pouvoir
// d'achat) : lien envoyé à la main, hors menus, plan du site et Google.
Route::get('/collectivites', function () {
    $chiffres = \Illuminate\Support\Facades\Cache::remember('institutions:reemploi:chiffres', 600, function () {
        $enLigne = fn () => \App\Models\Listing::where('status', 'published');

        return [
            'membres' => \App\Models\User::count(),
            'annonces' => $enLigne()->count(),
            'dons' => $enLigne()->where(fn ($q) => $q->where('listing_type', 'don')->orWhere('price', '<=', 0))->count(),
            'echanges' => $enLigne()->where(fn ($q) => $q->where('listing_type', 'echange-produits')->orWhere('allows_exchange', true))->count(),
            'impact' => \App\Support\ImpactReemploi::bilan()['total'],
        ];
    });

    return view('institutions.reemploi', $chiffres);
})->name('institutions.reemploi');
Route::get('/meilleurs-dressings', [\App\Http\Controllers\LeaderboardController::class, 'index'])->name('dressings.top');
// Parrainage (désactivé par défaut : REFERRAL_ENABLED ; admins et testeurs en avance).
// Lien unique vers l'appli (bio Instagram, affiches) : le bon store selon le téléphone.
Route::get('/app', \App\Http\Controllers\AppLienController::class)->name('app.lien');
Route::get('/installer', \App\Http\Controllers\AppLienController::class);
Route::get('/install', \App\Http\Controllers\AppLienController::class);
Route::get('/telecharger', \App\Http\Controllers\AppLienController::class);
Route::get('/noter', \App\Http\Controllers\AppNoteController::class)->name('app.noter');
Route::post('/noter/natif', [\App\Http\Controllers\AppNoteController::class, 'natif'])->middleware(['auth', 'throttle:10,1'])->name('app.noter.natif');
Route::get('/invite/{code}', [\App\Http\Controllers\ParrainageController::class, 'invite'])
    ->where('code', '[A-Za-z0-9]{2,20}')->middleware('throttle:60,1')->name('parrainage.invite');
Route::get('/conditions-parrainage', [\App\Http\Controllers\ParrainageController::class, 'conditions'])->name('parrainage.conditions');
Route::middleware('auth')->group(function () {
    Route::get('/mon-compte/parrainage', [\App\Http\Controllers\ParrainageController::class, 'index'])->name('parrainage.index');
    Route::post('/mon-compte/parrainage/code', [\App\Http\Controllers\ParrainageController::class, 'saisir'])->middleware('throttle:10,1')->name('parrainage.saisir');
    Route::post('/mon-compte/parrainage/personnaliser', [\App\Http\Controllers\ParrainageController::class, 'personnaliser'])->middleware('throttle:10,1')->name('parrainage.personnaliser');
    Route::post('/mon-compte/parrainage/partage', [\App\Http\Controllers\ParrainageController::class, 'partage'])->middleware('throttle:30,1')->name('parrainage.partage');
    Route::get('/mon-compte/portefeuille', [\App\Http\Controllers\ParrainageController::class, 'portefeuille'])->name('parrainage.portefeuille');
});

// Vente en direct (live shopping). Phase de test : réservé aux admins et
// testeurs (LiveVisible), introuvable pour tous les autres.
Route::prefix('live')->middleware(\App\Http\Middleware\LiveVisible::class)->name('live.')->group(function () {
    Route::get('/', [\App\Http\Controllers\LiveController::class, 'index'])->name('index');
    Route::get('/{live}/etat', [\App\Http\Controllers\LiveController::class, 'etat'])->whereNumber('live')->middleware('throttle:120,1,live-etat')->name('etat');
    Route::post('/{live}/coeur', [\App\Http\Controllers\LiveController::class, 'coeur'])->whereNumber('live')->middleware('throttle:60,1,live-coeur')->name('coeur');
    Route::get('/{live}/jeton', [\App\Http\Controllers\LiveController::class, 'jeton'])->whereNumber('live')->middleware('throttle:30,1,live-jeton')->name('jeton');

    Route::middleware('auth')->group(function () {
        // Lancer un live : seulement les membres autorisés (voir LiveAcces).
        Route::get('/nouveau', [\App\Http\Controllers\LiveController::class, 'create'])->middleware(\App\Http\Middleware\LivePeutAnimer::class)->name('create');
        Route::post('/', [\App\Http\Controllers\LiveController::class, 'store'])->middleware(\App\Http\Middleware\LivePeutAnimer::class)->name('store');
        Route::post('/{live}/demarrer', [\App\Http\Controllers\LiveController::class, 'demarrer'])->name('demarrer');
        Route::post('/{live}/terminer', [\App\Http\Controllers\LiveController::class, 'terminer'])->name('terminer');
        Route::post('/{live}/epingler', [\App\Http\Controllers\LiveController::class, 'epingler'])->name('epingler');
        Route::post('/{live}/messages', [\App\Http\Controllers\LiveController::class, 'envoyerMessage'])->middleware('throttle:20,1,live-message')->name('message');
        Route::post('/{live}/messages/{message}/masquer', [\App\Http\Controllers\LiveController::class, 'masquerMessage'])->name('masquer');
        Route::post('/{live}/messages/{message}/exclure', [\App\Http\Controllers\LiveController::class, 'exclure'])->name('exclure');
        Route::post('/{live}/acheter/{listing}', [\App\Http\Controllers\LiveController::class, 'acheter'])->name('acheter');
        Route::post('/{live}/articles/{listing}/visibilite', [\App\Http\Controllers\LiveController::class, 'visibilite'])->name('visibilite');
        Route::post('/{live}/enregistrer', [\App\Http\Controllers\LiveController::class, 'enregistrer'])->middleware('throttle:10,1,live-enregistrer')->name('enregistrer');
        Route::post('/{live}/replay', [\App\Http\Controllers\LiveController::class, 'publierReplay'])->name('replay');
        Route::post('/{live}/replay/supprimer', [\App\Http\Controllers\LiveController::class, 'supprimerReplay'])->name('replay.supprimer');
        Route::post('/{live}/rappel', [\App\Http\Controllers\LiveController::class, 'rappel'])->middleware('throttle:30,1,live-rappel')->name('rappel');

        // Enchères (courtage en ligne : le vendeur valide la meilleure offre).
        Route::post('/{live}/articles/{listing}/mode', [\App\Http\Controllers\LiveEnchereController::class, 'mode'])->name('enchere.mode');
        Route::post('/{live}/encheres', [\App\Http\Controllers\LiveEnchereController::class, 'lancer'])->name('enchere.lancer');
        Route::post('/{live}/encheres/{enchere}/accepter', [\App\Http\Controllers\LiveEnchereController::class, 'accepter'])->name('enchere.accepter');
        Route::post('/{live}/encheres/{enchere}/refuser', [\App\Http\Controllers\LiveEnchereController::class, 'refuser'])->name('enchere.refuser');
        Route::post('/{live}/encheres/{enchere}/offre', [\App\Http\Controllers\LiveEnchereController::class, 'encherir'])->middleware('throttle:60,1,live-enchere-offre')->name('enchere.offre');
        Route::post('/{live}/articles/{listing}/pre-enchere', [\App\Http\Controllers\LiveEnchereController::class, 'preEncherir'])->middleware('throttle:20,1,live-enchere-pre')->name('enchere.pre');
        Route::post('/{live}/cadeaux', [\App\Http\Controllers\LiveCadeauController::class, 'lancer'])->middleware('throttle:10,1,live-cadeau-lancer')->name('cadeau.lancer');
        Route::post('/{live}/cadeaux/{cadeau}/participer', [\App\Http\Controllers\LiveCadeauController::class, 'participer'])->middleware('throttle:20,1,live-cadeau-participer')->name('cadeau.participer');
        Route::post('/{live}/acheter/{listing}/devis', [\App\Http\Controllers\LiveEnchereController::class, 'devisAchat'])->middleware('throttle:30,1,live-achat-devis')->name('achat.devis');
        Route::post('/{live}/acheter/{listing}/carte', [\App\Http\Controllers\LiveEnchereController::class, 'acheterCarte'])->middleware('throttle:10,1,live-achat-carte')->name('achat.carte');
        Route::post('/{live}/remise', [\App\Http\Controllers\LiveEnchereController::class, 'remise'])->middleware('throttle:20,1,live-remise')->name('remise');
        Route::post('/{live}/remise/reglages', [\App\Http\Controllers\LiveEnchereController::class, 'remiseReglages'])->name('remise.reglages');
        Route::post('/encheres/conditions', [\App\Http\Controllers\LiveEnchereController::class, 'conditions'])->name('enchere.conditions');
        Route::get('/ma-carte', fn () => view('live.ma-carte'))->name('carte');
        Route::post('/ma-carte/retirer', [\App\Http\Controllers\LiveEnchereController::class, 'carteRetirer'])->name('carte.retirer');
        Route::post('/encheres/carte/preparer', [\App\Http\Controllers\LiveEnchereController::class, 'cartePreparer'])->middleware('throttle:10,1,live-enchere-carte-preparer')->name('enchere.carte.preparer');
        Route::post('/encheres/carte/confirmer', [\App\Http\Controllers\LiveEnchereController::class, 'carteConfirmer'])->middleware('throttle:10,1,live-enchere-carte-confirmer')->name('enchere.carte.confirmer');
    });

    Route::get('/{live}', [\App\Http\Controllers\LiveController::class, 'show'])->whereNumber('live')->name('show');
});

// Nos points relais : la liste, et la demande d'un point relais plus proche.
Route::get('/points-relais', [\App\Http\Controllers\RelayPointsController::class, 'index'])->name('relay.points');
Route::post('/points-relais/demande', [\App\Http\Controllers\RelayPointsController::class, 'demander'])
    ->middleware('throttle:5,1')->name('relay.points.request');
Route::get('/devenir-point-relais', [\App\Http\Controllers\RelayPartnerController::class, 'show'])->name('relay.partner');
// Bouton des mails de prospection des points relais (clic noté dans l'admin).
Route::get('/points-relais/decouvrir/{jeton}', [\App\Http\Controllers\ProspectionRelaisController::class, 'clic'])
    ->where('jeton', '[A-Za-z0-9]{40}')->middleware('throttle:30,1')->name('relais.prospection.clic');
Route::post('/points-relais/decouvrir/suivi', [\App\Http\Controllers\ProspectionRelaisController::class, 'action'])
    ->middleware('throttle:60,1')->name('relais.prospection.action');
// Lien « Ne plus être contacté » des mails de prospection des points relais.
Route::get('/points-relais/ne-plus-me-contacter/{jeton}', [\App\Http\Controllers\ProspectionRelaisController::class, 'desinscrire'])
    ->where('jeton', '[A-Za-z0-9]{40}')->middleware('throttle:30,1')->name('relais.prospection.desinscription');
Route::view('/points-relais/charte', 'relay.charte')->name('relay.charte');
// Lien d'accès du commerçant validé (e-mail de bienvenue) : connexion directe à son espace relais.
Route::get('/points-relais/acces/{candidature}', [\App\Http\Controllers\RelayAccesController::class, 'ouvrir'])
    ->middleware(['signed', 'throttle:20,1'])->name('relay.acces');
// Liens des mails de prospection des organismes publics (agent directeur).
Route::get('/collectivites/decouvrir/{jeton}', [\App\Http\Controllers\ProspectionRseController::class, 'clic'])
    ->where('jeton', '[A-Za-z0-9]{40}')->middleware('throttle:30,1')->name('rse.prospection.clic');
Route::match(['get', 'post'], '/collectivites/ne-plus-me-contacter/{jeton}', [\App\Http\Controllers\ProspectionRseController::class, 'desinscrire'])
    ->where('jeton', '[A-Za-z0-9]{40}')->middleware('throttle:30,1')->name('rse.prospection.desinscription');
// Enseignes partenaires (RSE) : présentation et rapport d'impact mensuel (lien privé).
Route::get('/partenaires', [\App\Http\Controllers\PartenairesController::class, 'index'])->name('partenaires.index');
Route::get('/partenaires/rapport/{jeton}', [\App\Http\Controllers\PartenairesController::class, 'rapport'])
    ->where('jeton', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('partenaires.rapport');
Route::post('/devenir-point-relais', [\App\Http\Controllers\RelayPartnerController::class, 'submit'])
    ->middleware('throttle:6,1')->name('relay.partner.contact');

Route::get('/annonce/{listing}', [ListingController::class, 'show'])->name('listings.show');
// Vue signalée par une page préchargée, au moment où elle s'affiche vraiment.
Route::post('/annonce/{listing}/vue', [ListingController::class, 'recordView'])
    ->middleware('throttle:60,1')->name('listings.view');


Route::middleware('guest')->group(function () {
    Route::get('/connexion', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/connexion', [AuthController::class, 'login'])->middleware('throttle:8,1')->name('login.store');

    Route::get('/inscription', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/inscription', [AuthController::class, 'register'])->middleware('throttle:5,1')->name('register.store');

    // « Continuer avec Google »
    Route::get('/auth/google', [\App\Http\Controllers\Auth\GoogleAuthController::class, 'redirect'])->middleware('throttle:20,1')->name('auth.google');
    Route::get('/auth/google/retour', [\App\Http\Controllers\Auth\GoogleAuthController::class, 'retour'])->middleware('throttle:20,1')->name('auth.google.retour');
    Route::get('/auth/facebook', [\App\Http\Controllers\Auth\FacebookAuthController::class, 'redirect'])->middleware('throttle:20,1')->name('auth.facebook');
    Route::get('/auth/facebook/retour', [\App\Http\Controllers\Auth\FacebookAuthController::class, 'retour'])->middleware('throttle:20,1')->name('auth.facebook.retour');
    // Connexion sociale dans l'appli : retour du navigateur du téléphone, puis échange du jeton.
    Route::get('/auth/appli/ouvrir/{jeton}', [\App\Http\Controllers\Auth\ConnexionAppliController::class, 'ouvrir'])->middleware('throttle:30,1')->name('auth.appli.ouvrir');
    Route::get('/auth/appli/retour', [\App\Http\Controllers\Auth\ConnexionAppliController::class, 'retour'])->middleware('throttle:30,1')->name('auth.appli.retour');
    Route::post('/auth/apple/natif', [\App\Http\Controllers\Auth\ConnexionAppliController::class, 'appleNatif'])->middleware('throttle:20,1')->name('auth.apple.natif');
    // « Continuer avec Apple » (retour en POST depuis appleid.apple.com)
    Route::get('/auth/apple', [\App\Http\Controllers\Auth\AppleAuthController::class, 'redirect'])->middleware('throttle:20,1')->name('auth.apple');
    Route::post('/auth/apple/retour', [\App\Http\Controllers\Auth\AppleAuthController::class, 'retour'])->middleware('throttle:20,1')->name('auth.apple.retour');
});

// Confirmation d'adresse e-mail (lien signé, accessible même déconnecté).
Route::get('/email/verifier/{id}/{hash}', [AuthController::class, 'verifyEmail'])
    ->middleware('signed')
    ->name('verification.verify');

Route::middleware('auth')->group(function () {
    Route::get('/mon-compte', [AccountController::class, 'dashboard'])->name('account.dashboard');
    // Sondage « Aimeriez-vous faire du live shopping ? » et demande d'accès aux lives.
    Route::post('/live-shopping/interet', [\App\Http\Controllers\InteretLiveController::class, 'repondre'])->middleware('throttle:20,1')->name('live.interet');
    Route::post('/live-shopping/demande', [\App\Http\Controllers\InteretLiveController::class, 'demander'])->middleware('throttle:10,1')->name('live.demande');
    Route::get('/mon-wallet', [WalletController::class, 'index'])->name('account.wallet.index');
    // Sommaire des reglages : chaque reglage a son entree nommee, au lieu
    // d'une seule page ou tout s'empilait.
    Route::get('/mon-compte/reglages', [ProfileSettingsController::class, 'settings'])->name('account.settings');
    Route::get('/mon-compte/notifications/preferences', [ProfileSettingsController::class, 'notificationPreferences'])->name('account.notifications.preferences');
    Route::get('/mon-profil/modifier', [ProfileSettingsController::class, 'edit'])->name('account.profile.edit');
    Route::put('/mon-profil/modifier', [ProfileSettingsController::class, 'update'])->name('account.profile.update');
    Route::post('/mon-profil/photo', [ProfileSettingsController::class, 'photo'])->name('account.profile.photo');
    Route::patch('/mon-profil/bio', [ProfileSettingsController::class, 'bio'])->name('account.profile.bio');
    Route::get('/mon-compte/remise-lot', [\App\Http\Controllers\Account\RemiseLotController::class, 'edit'])->name('account.remise-lot.edit');
    Route::put('/mon-compte/remise-lot', [\App\Http\Controllers\Account\RemiseLotController::class, 'update'])->name('account.remise-lot.update');
    Route::post('/mon-compte/paiement-en-ligne', [\App\Http\Controllers\Account\RemiseLotController::class, 'activerPaiementEnLigne'])->name('account.paiement-en-ligne.activer');
    Route::get('/mon-compte/vacances', [\App\Http\Controllers\Account\VacancesController::class, 'edit'])->name('account.vacances.edit');
    Route::post('/mon-compte/vacances', [\App\Http\Controllers\Account\VacancesController::class, 'activer'])->name('account.vacances.activer');
    Route::delete('/mon-compte/vacances', [\App\Http\Controllers\Account\VacancesController::class, 'terminer'])->name('account.vacances.terminer');

    Route::get('/deposer-une-annonce', [ListingManageController::class, 'create'])->name('account.listings.create');
    Route::post('/deposer-une-annonce', [ListingManageController::class, 'store'])->name('account.listings.store');
    Route::post('/deposer-une-annonce/ia', [\App\Http\Controllers\Account\IaDepotController::class, 'remplir'])
        ->middleware('throttle:10,1')->name('account.listings.ia');
    Route::get('/deposer-une-annonce/prix-reperes', [\App\Http\Controllers\Account\IaDepotController::class, 'prixReperes'])
        ->middleware('throttle:60,1')->name('account.listings.prix-reperes');

    Route::get('/mes-annonces/{listing}/modifier', [ListingManageController::class, 'edit'])->name('account.listings.edit');
    Route::put('/mes-annonces/{listing}', [ListingManageController::class, 'update'])->name('account.listings.update');
    Route::patch('/mes-annonces/{listing}/masquer', [ListingManageController::class, 'hide'])->name('account.listings.hide');
    Route::patch('/mes-annonces/{listing}/vendue', [ListingManageController::class, 'markSold'])->name('account.listings.sold');
    Route::post('/deposer-une-annonce/echec-envoi', [ListingManageController::class, 'echecEnvoi'])->middleware('throttle:10,1')->name('account.listings.echec-envoi');
    Route::post('/deposer-une-annonce/photos-diag', [ListingManageController::class, 'photosDiag'])->middleware('throttle:20,1')->name('account.listings.photos-diag');
    Route::get('/mes-annonces/{listing}/acheteurs', [ListingManageController::class, 'chercherAcheteur'])->middleware('throttle:40,1')->name('account.listings.acheteurs');
    Route::patch('/mes-annonces/{listing}/publier', [ListingManageController::class, 'publish'])->name('account.listings.publish');
    Route::patch('/mes-annonces/{listing}/photos/{image}/principale', [ListingManageController::class, 'makeMainImage'])->name('account.listings.images.main');
    Route::delete('/mes-annonces/{listing}/photos/{image}', [ListingManageController::class, 'destroyImage'])->name('account.listings.images.destroy');
    Route::delete('/mes-annonces/{listing}', [ListingManageController::class, 'destroy'])->name('account.listings.destroy');


    
    Route::get('/messages', [MessageController::class, 'index'])->name('account.messages.index');
    Route::get('/messages/annonce/{listing}/start', [MessageController::class, 'start'])->name('account.messages.start');
    Route::get('/messages/avec/{user}', [MessageController::class, 'showGeneral'])->name('account.messages.show.general');
    Route::post('/messages/avec/{user}', [MessageController::class, 'storeGeneral'])->name('account.messages.store.general');
    // Conversation en direct : nouveaux messages et « en train d'écrire ».
    Route::get('/messages/avec/{user}/etat', [MessageController::class, 'etatGeneral'])->middleware('throttle:60,1')->name('account.messages.etat.general');
    Route::post('/messages/avec/{user}/ecrit', [MessageController::class, 'ecritGeneral'])->middleware('throttle:40,1')->name('account.messages.ecrit.general');
    Route::get('/messages/annonce/{listing}/avec/{user}/etat', [MessageController::class, 'etat'])->middleware('throttle:60,1')->name('account.messages.etat');
    Route::post('/messages/annonce/{listing}/avec/{user}/ecrit', [MessageController::class, 'ecrit'])->middleware('throttle:40,1')->name('account.messages.ecrit');
    Route::get('/messages/annonce/{listing}/avec/{user}', [MessageController::class, 'show'])->name('account.messages.show');
    Route::post('/messages/annonce/{listing}/avec/{user}', [MessageController::class, 'store'])->name('account.messages.store');

    
    Route::post('/vendeurs/{user}/suivre', [\App\Http\Controllers\Account\SellerFollowController::class, 'toggle'])->name('account.seller-follow.toggle');
    Route::get('/vendeurs-suivis', [\App\Http\Controllers\Account\FollowedSellerController::class, 'index'])->name('account.followed-sellers.index');
    Route::get('/mes-abonnes', [\App\Http\Controllers\Account\FollowerController::class, 'index'])->name('account.followers.index');
    Route::get('/favoris', [FavoriteController::class, 'index'])->name('account.favorites.index');
    Route::get('/pour-vous', [\App\Http\Controllers\Account\RecommendationController::class, 'index'])->name('account.recommendations');
    Route::post('/favoris/{listing}/toggle', [FavoriteController::class, 'toggle'])->name('account.favorites.toggle');
    Route::get('/favoris/{listing}/toggle', [FavoriteController::class, 'toggle'])->name('account.favorites.toggle.get');

    // Sécurité contenu utilisateur : signalement + blocage (exigence stores).
    Route::post('/annonce/{listing}/signaler', [\App\Http\Controllers\ReportController::class, 'listing'])->name('reports.listing');
    Route::post('/membre/{user}/signaler', [\App\Http\Controllers\ReportController::class, 'user'])->name('reports.user');
    Route::post('/membre/{user}/bloquer', [\App\Http\Controllers\BlockController::class, 'toggle'])->name('users.block.toggle');

    // Suppression de compte (RGPD + stores) : action réservée à l'utilisateur connecté.
    Route::delete('/mon-compte/supprimer', [\App\Http\Controllers\AccountDeletionController::class, 'destroy'])->name('account.delete');

    Route::post('/deconnexion', [AuthController::class, 'logout'])->name('logout');

    Route::post('/email/renvoyer-confirmation', [AuthController::class, 'resendVerification'])
        ->name('verification.send');
});


Route::middleware('guest')->group(function () {
    Route::get('/magic-link', [MagicLinkController::class, 'show'])->name('magic.login');
    Route::post('/magic-link', [MagicLinkController::class, 'send'])->name('magic.login.send');
    Route::get('/magic-link/{token}', [MagicLinkController::class, 'verify'])->name('magic.login.verify');
});

// Page publique de suppression de compte (URL déclarée sur les stores).
Route::get('/suppression-compte', [\App\Http\Controllers\AccountDeletionController::class, 'show'])->name('account.deletion.info');

// Enregistrement du jeton d'appareil pour les notifications push (app mobile).
Route::post('/push/register', [\App\Http\Controllers\PushController::class, 'register'])->name('push.register');

Route::get('/profil/{user}', [ProfileController::class, 'show'])->name('profiles.show');

Route::post('/stripe/webhook', [StripeWebhookController::class, 'handle'])->name('stripe.webhook');


Route::middleware('auth')->group(function () {
    Route::get('/checkout/{listing}', [CheckoutController::class, 'start'])->name('checkout.show');
    Route::post('/checkout/{listing}', [CheckoutController::class, 'start'])->name('checkout.start');

    // Lots : plusieurs articles du même dressing, un seul paiement.
    Route::post('/lot/ajouter/{listing}', [\App\Http\Controllers\LotController::class, 'ajouter'])->name('lots.ajouter');
    Route::delete('/lot/retirer/{listing}', [\App\Http\Controllers\LotController::class, 'retirer'])->name('lots.retirer');
    Route::get('/lot/{vendeur}', [\App\Http\Controllers\LotController::class, 'show'])->name('lots.show');
    Route::post('/lot/{vendeur}/payer', [\App\Http\Controllers\LotController::class, 'payer'])->name('lots.payer');
    Route::get('/checkout/success/{transaction}', [CheckoutController::class, 'success'])->name('checkout.success');
    Route::get('/checkout/cancel/{transaction}', [CheckoutController::class, 'cancel'])->name('checkout.cancel');
});



Route::middleware('auth')->group(function () {

    Route::patch('/transactions/{transaction}/expediee', [TransactionWorkflowController::class, 'shipped'])
        ->name('transactions.shipped');

    Route::patch('/transactions/{transaction}/recue', [TransactionWorkflowController::class, 'received'])
        ->name('transactions.received');

    Route::patch('/transactions/{transaction}/depose-relais', [TransactionWorkflowController::class, 'relayDeposited'])
        ->name('transactions.relay-deposited');

    // Vendeur professionnel : le client présente son code en boutique.
    Route::post('/transactions/{transaction}/retrait-boutique', [TransactionWorkflowController::class, 'retraitBoutique'])
        ->middleware('throttle:20,1')->name('transactions.retrait-boutique');

    // Espace commerçant (gérant de point relais).
    Route::get('/mon-relais', [\App\Http\Controllers\Account\RelayDashboardController::class, 'index'])
        ->name('account.relay.dashboard');
    Route::patch('/mon-relais/{transaction}/receptionner', [\App\Http\Controllers\Account\RelayDashboardController::class, 'confirmDeposit'])
        ->name('account.relay.deposit');
    Route::patch('/mon-relais/{transaction}/remettre', [\App\Http\Controllers\Account\RelayDashboardController::class, 'confirmPickup'])
        ->name('account.relay.pickup');
    // Saisie du seul code de retrait : on retrouve le colis parmi ceux du relais.
    Route::post('/mon-relais/retrait', [\App\Http\Controllers\Account\RelayDashboardController::class, 'retraitParCode'])
        ->middleware('throttle:30,1')->name('account.relay.pickup.code');
    Route::patch('/mon-relais/{transaction}/rendre-au-vendeur', [\App\Http\Controllers\Account\RelayDashboardController::class, 'confirmReturn'])
        ->name('account.relay.return');
    Route::post('/mon-relais/charte', [\App\Http\Controllers\Account\RelayDashboardController::class, 'accepterCharte'])
        ->name('account.relay.charte');
    Route::get('/mon-relais/mot-de-passe', [\App\Http\Controllers\RelayAccesController::class, 'motDePasse'])
        ->middleware('throttle:5,1')->name('account.relay.password');
    Route::get('/mon-relais/releve/{point}/{mois}', [\App\Http\Controllers\Account\RelayDashboardController::class, 'releve'])
        ->name('account.relay.releve');
    Route::get('/mon-relais/affiches', [\App\Http\Controllers\Account\RelayAffichesController::class, 'index'])
        ->name('account.relay.affiches');
    Route::get('/mon-relais/affiches/{point}/{affiche}', [\App\Http\Controllers\Account\RelayAffichesController::class, 'show'])
        ->middleware('throttle:30,1')->name('account.relay.affiche');
});


// Retour de la page Stripe : souvent ouverte dans le navigateur du téléphone
// (depuis l'appli), où le membre n'est pas connecté.
Route::get('/stripe/connect/refresh', [StripeConnectController::class, 'refresh'])
    ->name('stripe.connect.refresh');
Route::get('/stripe/connect/return', [StripeConnectController::class, 'returned'])
    ->name('stripe.connect.return');

Route::middleware('auth')->group(function () {

    Route::get('/stripe/connect', [StripeConnectController::class, 'onboarding'])
        ->name('stripe.connect.onboarding');


    // Activation du portefeuille façon Vinted : onboarding Stripe intégré (embedded)
    Route::get('/portefeuille/activer', [StripeConnectController::class, 'activate'])
        ->name('stripe.connect.activate');
    Route::post('/portefeuille/session', [StripeConnectController::class, 'accountSession'])
        ->name('stripe.connect.account-session');
    Route::get('/portefeuille/active', [StripeConnectController::class, 'activated'])
        ->name('stripe.connect.activated');
    Route::post('/portefeuille/diag', [StripeConnectController::class, 'diag'])
        ->middleware('throttle:10,1')->name('stripe.connect.diag');
});

Route::get('/activity/recent', [PublicActivityController::class, 'recent'])->name('activity.recent');

Route::get('/search-suggestions', SearchSuggestionController::class)->name('search.suggestions');


Route::middleware('guest')->group(function () {
    Route::get('/mot-de-passe-oublie', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/mot-de-passe/email', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/mot-de-passe/reinitialiser/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/mot-de-passe/reset', [PasswordResetController::class, 'update'])->name('password.update');
});

Route::post('/annonce/{listing}/offre', [ListingOfferController::class, 'store'])->middleware('auth')->name('offers.store');
Route::post('/annonce/{listing}/offre-favoris', [ListingOfferController::class, 'offreFavoris'])->middleware(['auth', 'throttle:10,1'])->name('offers.favoris');

Route::post('/offres/{offer}/accepter', [ListingOfferController::class, 'accept'])->middleware('auth')->name('offers.accept');
Route::post('/offres/{offer}/refuser', [ListingOfferController::class, 'refuse'])->middleware('auth')->name('offers.refuse');

Route::get('/mon-compte/transactions', [TransactionController::class, 'index'])->middleware('auth')->name('account.transactions.index');

Route::get('/mon-compte/transactions/{transaction}', [TransactionDetailController::class, 'show'])->middleware('auth')->name('account.transactions.show');
// Vendeurs professionnels : ventes du mois, bon de commande de chaque vente.
Route::get('/mon-compte/ventes-pro', [\App\Http\Controllers\Account\ProController::class, 'ventes'])->middleware('auth')->name('account.pro.ventes');
Route::middleware('auth')->group(function () {
    Route::get('/mon-compte/vitrine-pro', [\App\Http\Controllers\Account\ProVitrineController::class, 'edit'])->name('account.pro.vitrine');
    Route::put('/mon-compte/vitrine-pro', [\App\Http\Controllers\Account\ProVitrineController::class, 'update'])->middleware('throttle:20,1')->name('account.pro.vitrine.update');
    Route::get('/mon-compte/statistiques', [\App\Http\Controllers\Account\ProStatistiquesController::class, 'index'])->name('account.pro.stats');
});
Route::get('/mon-compte/transactions/{transaction}/bon-de-commande', [\App\Http\Controllers\Account\ProController::class, 'bonDeCommande'])->middleware('auth')->name('transactions.bon-de-commande');
// Espace pro : boutique Shopify (connexion, import du catalogue, commandes).
Route::middleware('auth')->prefix('/mon-compte/shopify')->controller(\App\Http\Controllers\Account\ShopifyController::class)->group(function () {
    Route::get('/', 'show')->name('account.pro.shopify');
    Route::post('/', 'connecter')->middleware('throttle:10,1')->name('account.pro.shopify.connecter');
    Route::delete('/', 'deconnecter')->name('account.pro.shopify.deconnecter');
    Route::post('/importer', 'importer')->middleware('throttle:6,1')->name('account.pro.shopify.importer');
    Route::post('/ventes/{transaction}/renvoyer', 'renvoyer')->middleware('throttle:10,1')->name('account.pro.shopify.renvoyer');
});
// Vente en main propre déclarée par le vendeur : l'acheteur désigné confirme ou conteste.
Route::patch('/mon-compte/transactions/{transaction}/confirmer-achat', [TransactionDetailController::class, 'confirmerAchat'])->middleware('auth')->name('account.transactions.confirm-purchase');
Route::patch('/mon-compte/transactions/{transaction}/contester-achat', [TransactionDetailController::class, 'contesterAchat'])->middleware('auth')->name('account.transactions.dispute-purchase');

// Avis mutuels acheteur ↔ vendeur après une transaction terminée.
Route::post('/mon-compte/transactions/{transaction}/avis', [\App\Http\Controllers\Account\ReviewController::class, 'store'])
    ->middleware('auth')
    ->name('account.reviews.store');


Route::get('/recherche/live', function (\Illuminate\Http\Request $request) {
    $q = trim($request->get('q', ''));

    if (strlen($q) < 2) {
        return response('');
    }

    $listings = \App\Models\Listing::with(['images', 'user'])
        ->where('status', 'published')
        ->where(fn ($query) => \App\Support\RechercheTexte::appliquer($query, $q))
        ->latest()
        ->take(6)
        ->get();

    return view('partials.live-search-results', compact('listings'));
})->name('search.live');


Route::post('/annonce/{listing}/contre-offre/{user}', [ListingOfferController::class, 'counter'])->middleware('auth')->name('offers.counter');



Route::get('/favoris/alertes/{alert}/read', function (\App\Models\FavoriteAlert $alert) {

    abort_unless(auth()->check() && $alert->user_id === auth()->id(), 403);

    $alert->update([
        'read_at' => now(),
    ]);

    if ($alert->listing) {
        return redirect()->route('listings.show', $alert->listing);
    }

    return redirect()->route('account.favorites.index');

})->middleware('auth')->name('favorite-alerts.read');

use App\Http\Controllers\Account\ColissimoController;

Route::middleware(['auth'])->group(function () {
    Route::post('/transactions/{transaction}/colissimo/generer', [ColissimoController::class, 'generate'])->name('colissimo.generate');
    Route::get('/transactions/{transaction}/colissimo/etiquette', [ColissimoController::class, 'download'])->name('colissimo.download');
});

Route::get('/api/colissimo/points-relais', [\App\Http\Controllers\ColissimoPickupController::class, 'search'])
    ->middleware('auth')
    ->name('colissimo.pickup.search');

Route::middleware(['auth'])->group(function () {
    Route::post('/mon-compte/ventes/{transaction}/colissimo/generer', [\App\Http\Controllers\Account\ColissimoLabelController::class, 'generate'])->name('account.colissimo.generate');
    Route::get('/mon-compte/ventes/{transaction}/colissimo/telecharger', [\App\Http\Controllers\Account\ColissimoLabelController::class, 'download'])->name('account.colissimo.download');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/mon-compte/adresses', [\App\Http\Controllers\Account\AddressController::class, 'edit'])->name('account.addresses.edit');
    Route::post('/mon-compte/adresses', [\App\Http\Controllers\Account\AddressController::class, 'update'])->name('account.addresses.update');
});


Route::middleware('auth')->group(function () {
    Route::get('/notifications', [\App\Http\Controllers\Account\NotificationController::class, 'index'])->name('account.notifications.index');
    Route::post('/notifications/read', [\App\Http\Controllers\Account\NotificationController::class, 'markAllAsRead'])->name('account.notifications.read');
});

Route::get('/robots.txt', function () {
    return response(
"User-agent: *
Allow: /

Sitemap: " . url('/sitemap.xml') . "
", 200)->header('Content-Type', 'text/plain');
})->name('robots');

Route::get('/sitemap.xml', function () {
    $urls = collect([
        ['loc' => url('/'), 'priority' => '1.0', 'changefreq' => 'daily'],
        ['loc' => route('search'), 'priority' => '0.9', 'changefreq' => 'daily'],
    ]);

    // Pages légales (confiance / E-E-A-T)
    foreach (['legal.mentions', 'legal.cgu', 'legal.cgv', 'legal.privacy', 'faq'] as $legalRoute) {
        $urls->push(['loc' => route($legalRoute), 'priority' => '0.4', 'changefreq' => 'monthly']);
    }

    // Page vitrine « Devenir point relais partenaire »
    $urls->push(['loc' => route('relay.partner'), 'priority' => '0.6', 'changefreq' => 'monthly']);
    $urls->push(['loc' => route('relay.points'), 'priority' => '0.6', 'changefreq' => 'weekly']);
    $urls->push(['loc' => route('relay.charte'), 'priority' => '0.4', 'changefreq' => 'monthly']);
    $urls->push(['loc' => route('comment-ca-marche'), 'priority' => '0.6', 'changefreq' => 'monthly']);

    // Classement « Meilleurs dressings »
    $urls->push(['loc' => route('dressings.top'), 'priority' => '0.6', 'changefreq' => 'weekly']);
    $urls->push(['loc' => route('live-shopping'), 'priority' => '0.7', 'changefreq' => 'monthly']);

    // Pages de destination par territoire + catégorie (fort levier SEO)
    $territoiresMap = [
        'la-reunion' => 'La Réunion',
        'martinique' => 'Martinique',
        'guadeloupe' => 'Guadeloupe',
        'guyane' => 'Guyane',
        'mayotte' => 'Mayotte',
    ];
    foreach ($territoiresMap as $slug => $label) {
        $urls->push(['loc' => route('catalog.territoire', $slug), 'priority' => '0.9', 'changefreq' => 'daily']);

        $cats = \App\Models\Listing::where('status', 'published')
            ->where('territoire', $label)
            ->whereNotNull('category_level1')
            ->where('category_level1', '!=', '')
            ->distinct()
            ->pluck('category_level1');

        foreach ($cats as $cat) {
            $urls->push([
                'loc' => route('catalog.category', [$slug, \Illuminate\Support\Str::slug($cat)]),
                'priority' => '0.7',
                'changefreq' => 'weekly',
            ]);
        }
    }

    // Annonces publiées
    $listings = \App\Models\Listing::where('status', 'published')
        ->latest('updated_at')
        ->limit(5000)
        ->get(['id', 'updated_at']);

    foreach ($listings as $listing) {
        $urls->push([
            'loc' => route('listings.show', $listing),
            'lastmod' => optional($listing->updated_at)->toAtomString(),
            'priority' => '0.8',
            'changefreq' => 'weekly',
        ]);
    }

    // Profils vendeurs ayant au moins une annonce publiée
    $sellerIds = \App\Models\Listing::where('status', 'published')
        ->distinct()
        ->limit(2000)
        ->pluck('user_id')
        ->filter();

    if ($sellerIds->isNotEmpty()) {
        $sellers = \App\Models\User::whereIn('id', $sellerIds)
            ->get(['id', 'updated_at']);

        foreach ($sellers as $seller) {
            $urls->push([
                'loc' => route('profiles.show', $seller),
                'lastmod' => optional($seller->updated_at)->toAtomString(),
                'priority' => '0.5',
                'changefreq' => 'weekly',
            ]);
        }
    }

    $xml = view('sitemap', compact('urls'))->render();

    return response($xml, 200)->header('Content-Type', 'application/xml');
})->name('sitemap');


Route::post('/annonce/{listing}/demande/{mode}', [\App\Http\Controllers\ListingController::class, 'requestMode'])
    ->middleware('auth')
    ->name('listings.request-mode');

// Gestion des photos d'annonce (admin uniquement)
Route::get('/gestion-annonces/{listing}/photos', [\App\Http\Controllers\Admin\ListingPhotosController::class, 'edit'])
    ->middleware('auth')
    ->name('admin.listing-photos.edit');
Route::post('/gestion-annonces/{listing}/photos', [\App\Http\Controllers\Admin\ListingPhotosController::class, 'update'])
    ->middleware('auth')
    ->name('admin.listing-photos.update');

// Demande d'intérêt inter-îles (vendeur sans Colissimo)
Route::post('/annonce/{listing}/interesse', [\App\Http\Controllers\ListingInterestController::class, 'store'])
    ->middleware('auth')
    ->name('listings.interest');

// Système d'échange
Route::get('/annonce/{listing}/proposer-echange', [\App\Http\Controllers\ExchangeController::class, 'create'])
    ->name('exchange.create');
Route::post('/annonce/{listing}/proposer-echange', [\App\Http\Controllers\ExchangeController::class, 'store'])
    ->middleware('auth')
    ->name('exchange.store');
Route::post('/echanges/{proposal}/accepter', [\App\Http\Controllers\ExchangeController::class, 'accept'])
    ->middleware('auth')
    ->name('exchange.accept');
Route::post('/echanges/{proposal}/refuser', [\App\Http\Controllers\ExchangeController::class, 'refuse'])
    ->middleware('auth')
    ->name('exchange.refuse');

Route::patch('/mes-annonces/{listing}/paiement-especes-recu', [\App\Http\Controllers\Account\ListingManageController::class, 'markCashPaid'])
    ->middleware('auth')
    ->name('account.listings.cash-paid');

Route::patch('/mes-annonces/{listing}/echange-effectue', [\App\Http\Controllers\Account\ListingManageController::class, 'markExchanged'])
    ->middleware('auth')
    ->name('account.listings.exchanged');

Route::patch('/mes-annonces/{listing}/don-remis', [\App\Http\Controllers\Account\ListingManageController::class, 'markGiven'])
    ->middleware('auth')
    ->name('account.listings.given');
