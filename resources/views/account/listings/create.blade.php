@extends('layouts.app')

@section('title', 'Déposer une annonce — Swap\'Îles')

{{-- Page à scripts lourds (paiement, photos, messagerie) : toujours ouverte
     par un rechargement complet, même si l'on y arrive sans recharger
     (redirection). Voir resources/js/app.js. --}}
@push('head')
    <meta name="turbo-visit-control" content="reload">
@endpush

@section('content')
@php
    $stripeReady = auth()->user()?->stripe_account_id
        && auth()->user()?->stripe_charges_enabled
        && auth()->user()?->stripe_payouts_enabled
        && auth()->user()?->stripe_details_submitted;

    $hasAddress = filled(auth()->user()?->address_line1)
        && filled(auth()->user()?->postal_code)
        && filled(auth()->user()?->city);

    // Par défaut, l'annonce est sur l'île du profil (là où se trouve l'article).
    $profileTerritoire = auth()->user()?->territoire ?: request()->cookie('swapiles_territoire', 'La Réunion');
    $allIslands = ['La Réunion' => '🇷🇪', 'Guadeloupe' => '🇬🇵', 'Martinique' => '🇲🇶', 'Guyane' => '🇬🇫', 'Mayotte' => '🇾🇹'];
    $oldAlso = (array) old('also_territoires', isset($listing) ? ($listing->also_territoires ?? []) : []);

    $territoireCookie = request('territoire', request()->cookie('swapiles_territoire', 'La Réunion'));

    $oldLevel1 = old('category_level1', isset($listing) ? $listing->category_level1 : '');
    $oldLevel2 = old('category_level2', isset($listing) ? $listing->category_level2 : '');
    $oldLevel3 = old('category_level3', isset($listing) ? $listing->category_level3 : '');

    // Champs adaptés au rayon choisi (voir Categories::fiche) : calculés ici
    // pour l'affichage initial, puis ajustés en direct par _fiche-champs.
    $fiche = \App\Support\Categories::fiche($oldLevel1, $oldLevel2);
    $choixEtat = \App\Support\Etat::choixFormulaire()[$fiche['etat']];

    // Par défaut, le paiement CB est coché si le vendeur a déjà activé Stripe
    // (IBAN OK) : il gagne la vente par carte + protection acheteur sans y penser.
    $oldCb = old('payment_cb', (isset($listing) ? $listing->requires_online_payment : $stripeReady) ? 1 : 0);
    $oldCash = old('payment_cash', 1);
    $oldExchange = old('payment_exchange', (isset($listing) && ($listing->allows_exchange || $listing->listing_type === 'echange-produits')) ? 1 : 0);
    $oldDon = old('payment_don', (isset($listing) ? $listing->listing_type : '') === 'don' ? 1 : 0);
    $oldNegociable = old('payment_negociable', (isset($listing) && ($listing->allows_offers || $listing->listing_type === 'negoce-prix')) ? 1 : 0);

    $inp = 'w-full rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm outline-none transition focus:border-teal-500 focus:ring-2 focus:ring-teal-100';
    $lbl = 'mb-1.5 block text-sm font-semibold text-gray-800';
@endphp

<section class="bg-gray-50 min-h-screen py-6 sm:py-8">
    <div class="max-w-2xl mx-auto px-4 sm:px-6">

        <div class="mb-6">
            <a href="{{ route('account.dashboard') }}" class="-ml-2 inline-flex min-h-11 items-center rounded-xl px-2 text-sm font-semibold text-teal-700 hover:text-teal-900">← Retour à mon compte</a>
            <h1 class="mt-3 text-2xl sm:text-3xl font-bold text-gray-900">Déposer une annonce</h1>
            <p class="mt-1 text-gray-500">Quelques étapes simples, et c'est en ligne.</p>
        </div>

        @if($errors->any())
            <div class="mb-6 rounded-xl bg-red-50 p-4 text-sm text-red-700">
                <strong>Oups, il y a une erreur :</strong><br>{{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('account.listings.store') }}" enctype="multipart/form-data" class="space-y-5" id="form-annonce" data-brouillon="depot-annonce" novalidate>
            {{-- Anti-doublon : identifie cet envoi de formulaire. Un deuxième envoi
                 du même formulaire (double tap, actualisation pendant l'envoi des
                 photos) renvoie sur l'annonce déjà publiée au lieu d'en créer une
                 seconde. --}}
            <input type="hidden" name="submission_token" value="{{ old('submission_token', (string) \Illuminate\Support\Str::uuid()) }}">
            @csrf

            {{-- Étape 1 : Photos --}}
            <div data-etape="1" class="rounded-2xl border border-gray-100 bg-white p-5 sm:p-6 shadow-sm">
                <div class="mb-4 flex items-center gap-2">
                    <span class="grid h-7 w-7 place-items-center rounded-full bg-teal-600 text-sm font-bold text-white">1</span>
                    <h2 class="font-semibold text-gray-900">📷 Photos</h2>
                </div>
                <span class="{{ $lbl }}">Ajoute tes photos</span>

                <input id="images" type="file" name="images[]" multiple accept="image/*" class="hidden">

                <div id="photo-previews" class="hidden grid grid-cols-3 sm:grid-cols-4 gap-3 mb-3"></div>

                <button type="button" id="photo-add-btn"
                        class="flex w-full flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed border-gray-300 bg-gray-50 px-4 py-8 text-center transition hover:border-teal-400 hover:bg-teal-50">
                    <span class="text-3xl" aria-hidden="true">📷</span>
                    <span class="font-semibold text-teal-700" id="photo-add-label">Ajouter des photos</span>
                    <span class="text-xs text-gray-500">Tu peux en ajouter plusieurs, une par une ou en lot.</span>
                </button>

                {{-- Appareil photo direct : marche toujours, même quand la galerie
                     n'arrive pas à fournir une photo restée dans le cloud. --}}
                <input id="images-camera" type="file" accept="image/*" capture="environment" class="hidden">
                <button type="button" id="photo-camera-btn"
                        class="mt-2 flex w-full items-center justify-center gap-2 rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm font-semibold text-gray-700 transition hover:border-teal-400 hover:bg-teal-50">
                    📸 Prendre une photo maintenant
                </button>

                <p id="photo-etat" class="mt-2 hidden rounded-xl px-3 py-2 text-sm" role="status" aria-live="polite"></p>

                <p class="mt-2 text-xs text-gray-500">Plusieurs photos possibles · elles sont allégées automatiquement. La 1ʳᵉ photo sera la photo principale.</p>

                {{-- IA dépôt : masqué tant que la clé Anthropic n'est pas renseignée. --}}
                @if(\App\Support\IaDepot::disponible())
                    <div class="mt-4 rounded-xl bg-violet-50 p-4" data-ia-depot data-url="{{ route('account.listings.ia') }}">
                        <button type="button" data-ia-bouton
                                class="flex w-full items-center justify-center gap-2 rounded-xl bg-violet-600 px-4 py-3 font-bold text-white transition hover:bg-violet-700 disabled:opacity-60">
                            ✨ Remplir la fiche avec l’IA
                        </button>
                        <p class="mt-2 text-xs text-violet-900/80" data-ia-message>Gagne du temps : l’IA regarde tes photos et remplit le titre, la description, la catégorie et un prix. Tu relis et tu corriges avant de publier.</p>
                    </div>
                @endif
            </div>

            {{-- Étape 2 : Ton article --}}
            <div data-etape="2" class="rounded-2xl border border-gray-100 bg-white p-5 sm:p-6 shadow-sm space-y-4">
                <div class="flex items-center gap-2">
                    <span class="grid h-7 w-7 place-items-center rounded-full bg-teal-600 text-sm font-bold text-white">2</span>
                    <h2 class="font-semibold text-gray-900">📝 Ton article</h2>
                </div>

                <div>
                    <label for="title" class="{{ $lbl }}">Titre de l'annonce</label>
                    <input id="title" type="text" name="title" value="{{ old('title') }}" required placeholder="{{ $fiche['titre'] }}" data-champ-titre class="{{ $inp }}">
                </div>

                <div>
                    <label for="description" class="{{ $lbl }}">Description</label>
                    <textarea id="description" name="description" rows="5" required placeholder="Décris l'état, la taille, les détails importants…" class="{{ $inp }}">{{ old('description') }}</textarea>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="category_level1" class="{{ $lbl }}">Catégorie</label>
                        <select name="category_level1" id="category_level1" required class="{{ $inp }}">
                            <option value="">Choisir</option>
                            {{-- Toutes les catégories de l'arbre (App\Support\Categories) :
                                 la liste était limitée à Femme / Homme / Enfant, alors que la
                                 navigation proposait déjà Maison, High-tech, Sport… Un vendeur ne
                                 pouvait donc pas ranger son annonce là où l'acheteur la cherche. --}}
                            @foreach(\App\Support\Categories::niveau1() as $cleCategorie => $categorie)
                                <option value="{{ $cleCategorie }}" @selected(mb_strtolower((string) $oldLevel1) === $cleCategorie)>{{ $categorie['emoji'] }} {{ $categorie['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="category_level2" class="{{ $lbl }}">Sous-catégorie</label>
                        <select name="category_level2" id="category_level2" required class="{{ $inp }}">
                            <option value="">Choisir d'abord une catégorie</option>
                        </select>
                    </div>
                    <div>
                        <label for="category_level3" class="{{ $lbl }}">Type d'article</label>
                        <select name="category_level3" id="category_level3" required class="{{ $inp }}">
                            <option value="">Choisir d'abord une sous-catégorie</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label for="etat" class="{{ $lbl }}">État</label>
                        <select id="etat" name="etat" data-champ-etat class="{{ $inp }}">
                            <option value="">Non renseigné</option>
                            @foreach($choixEtat as $valeurEtat => $libelleEtat)
                                <option value="{{ $valeurEtat }}" @selected(old('etat') === $valeurEtat)>{{ $libelleEtat }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div data-champ="marque" @if(! $fiche['marque']) hidden @endif>
                        <label for="marque" data-champ-label class="{{ $lbl }}">{{ $fiche['marque']['label'] ?? 'Marque' }}</label>
                        <input id="marque" type="text" name="marque" value="{{ old('marque') }}" placeholder="{{ $fiche['marque']['exemple'] ?? '' }}" @disabled(! $fiche['marque']) class="{{ $inp }}">
                    </div>
                    <div data-champ="taille" @if(! $fiche['taille']) hidden @endif>
                        <label for="taille" data-champ-label class="{{ $lbl }}">{{ $fiche['taille']['label'] ?? 'Taille' }}</label>
                        <input id="taille" type="text" name="taille" value="{{ old('taille') }}" placeholder="{{ $fiche['taille']['exemple'] ?? '' }}" @disabled(! $fiche['taille']) class="{{ $inp }}">
                    </div>
                </div>
            </div>

            {{-- Étape 3 : Prix & type --}}
            <div data-etape="3" class="rounded-2xl border border-gray-100 bg-white p-5 sm:p-6 shadow-sm space-y-4">
                <div class="flex items-center gap-2">
                    <span class="grid h-7 w-7 place-items-center rounded-full bg-teal-600 text-sm font-bold text-white">3</span>
                    <h2 class="font-semibold text-gray-900">💶 Prix & type</h2>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="listing_type" class="{{ $lbl }}">Type d'annonce</label>
                        <select id="listing_type" name="listing_type" required class="{{ $inp }}">
                            <option value="achat" @selected(old('listing_type') === 'achat')>Vente</option>
                            <option value="negoce-prix" @selected(old('listing_type') === 'negoce-prix')>Vente / prix négociable</option>
                            <option value="don" @selected(old('listing_type') === 'don')>Don</option>
                            <option value="echange-produits" @selected(old('listing_type') === 'echange-produits')>Échange</option>
                            <option value="location-vetements" data-option-location @selected(old('listing_type') === 'location-vetements') @if(! $fiche['location']) hidden disabled @endif>Location vêtement</option>
                        </select>
                    </div>
                    <div>
                        <label for="price" class="{{ $lbl }}">Prix en €</label>
                        <input id="price" type="number" name="price" value="{{ old('price') }}" min="0" placeholder="Ex : 15" class="{{ $inp }}">
                        <p id="price-ia" class="mt-1 hidden text-xs text-violet-700">💡 Prix suggéré par l’IA pour une vente rapide dans les îles : ajuste-le si besoin.</p>
                        {{-- Prix repères : à combien se vendent les articles de la même catégorie sur Swap'Îles. --}}
                        <p id="price-reperes" class="mt-1 hidden rounded-lg bg-teal-50 px-2.5 py-1.5 text-xs text-teal-900" data-url="{{ route('account.listings.prix-reperes') }}" aria-live="polite"></p>
                    </div>
                </div>
                <p class="text-xs text-gray-500">Pour un don, le prix sera automatiquement mis à 0 €.</p>

                <div class="rounded-xl border border-gray-100 bg-gray-50 p-4 space-y-3">
                    <p class="text-sm font-semibold text-gray-800">Options supplémentaires <span class="font-normal text-gray-500">(cumulables)</span></p>
                    <label class="flex cursor-pointer items-start gap-3">
                        <input type="checkbox" id="payment_negociable" name="payment_negociable" value="1" class="mt-1 rounded text-teal-600 focus:ring-teal-500" @checked((bool) $oldNegociable)>
                        <span>
                            <span class="block font-semibold text-gray-900">💬 Prix négociable</span>
                            <span class="block text-sm text-gray-500">Les acheteurs peuvent vous proposer un prix.</span>
                        </span>
                    </label>
                    <label class="flex cursor-pointer items-start gap-3">
                        <input type="checkbox" id="payment_exchange" name="payment_exchange" value="1" class="mt-1 rounded text-teal-600 focus:ring-teal-500" @checked((bool) $oldExchange)>
                        <span>
                            <span class="block font-semibold text-gray-900">🔄 Ouvert à l'échange</span>
                            <span class="block text-sm text-gray-500">Les acheteurs peuvent aussi proposer un échange en main propre.</span>
                        </span>
                    </label>
                    <p class="text-xs text-gray-400">Vous pouvez vendre votre article <strong>et</strong> accepter les offres <strong>et</strong> l'échange en même temps.</p>
                </div>
            </div>

            {{-- Étape 4 : Localisation — repliée en une ligne résumée quand le
                 profil la pré-remplit (ville + code postal). Les champs restent
                 dans le formulaire (envoyés même repliés) ; « Modifier » déplie. --}}
            @php
                $villeDepot = old('pickup_city', isset($listing) ? $listing->pickup_city : (auth()->user()->city ?? ''));
                $cpDepot = old('pickup_postal_code', isset($listing) ? $listing->pickup_postal_code : (auth()->user()->postal_code ?? ''));
                $ileDepot = old('territoire', isset($listing) ? $listing->territoire : $profileTerritoire);
                $localisationOuverte = blank($villeDepot) || blank($cpDepot)
                    || $errors->hasAny(['territoire', 'pickup_city', 'pickup_postal_code', 'location_address', 'also_territoires']);
            @endphp
            <details data-etape="4" data-repli="localisation" class="group/loc rounded-2xl border border-gray-100 bg-white p-5 sm:p-6 shadow-sm" @if($localisationOuverte) open @endif>
                <summary class="-m-2 flex min-h-12 cursor-pointer list-none items-center gap-2 rounded-xl p-2 hover:bg-gray-50 [&::-webkit-details-marker]:hidden">
                    <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-teal-600 text-sm font-bold text-white">4</span>
                    <div class="min-w-0 flex-1">
                        <h2 class="font-semibold text-gray-900">📍 Localisation</h2>
                        <span data-resume-localisation class="block truncate text-sm text-gray-500 group-open/loc:hidden">{{ trim($villeDepot . ' ' . $cpDepot) ?: 'À compléter' }} · {{ \App\Support\Territoires::display($ileDepot) }}</span>
                    </div>
                    <span class="shrink-0 text-sm font-semibold text-teal-700 group-open/loc:hidden">Modifier</span>
                    <span class="hidden shrink-0 text-sm font-semibold text-gray-500 group-open/loc:inline">Replier</span>
                </summary>
                <div class="mt-4 space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="territoire" class="{{ $lbl }}">Votre île <span class="text-gray-400 font-normal">(où se trouve l'article)</span></label>
                        <select id="territoire" name="territoire" required class="{{ $inp }}">
                            @foreach($allIslands as $islLabel => $islFlag)
                                <option value="{{ $islLabel }}" @selected(old('territoire', isset($listing) ? $listing->territoire : $profileTerritoire) === $islLabel)>{{ $islFlag }} {{ \App\Support\Territoires::display($islLabel) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="pickup_city" class="{{ $lbl }}">Ville <span class="text-red-500">*</span></label>
                        <input id="pickup_city" type="text" name="pickup_city" value="{{ old('pickup_city', isset($listing) ? $listing->pickup_city : (auth()->user()->city ?? '')) }}" placeholder="Ex : Saint-Pierre" class="{{ $inp }}">
                        @error('pickup_city')<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
                    </div>
                </div>

                {{-- Adresse de remise en main propre (situe l'annonce sur la carte) --}}
                <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="pickup_postal_code" class="{{ $lbl }}">Code postal <span class="text-red-500">*</span></label>
                        <input id="pickup_postal_code" type="text" inputmode="numeric" name="pickup_postal_code" value="{{ old('pickup_postal_code', isset($listing) ? $listing->pickup_postal_code : (auth()->user()->postal_code ?? '')) }}" placeholder="Ex : 97410" class="{{ $inp }}">
                        @error('pickup_postal_code')<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="location_address" class="{{ $lbl }}">Adresse exacte <span class="font-normal text-gray-400">(recommandé)</span></label>
                        <input id="location_address" type="text" name="location_address" value="{{ old('location_address', isset($listing) ? $listing->location_address : (auth()->user()->address_line1 ?? '')) }}" placeholder="Ex : 12 rue des Filaos" class="{{ $inp }}">
                        @error('location_address')<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="mt-2 flex items-start gap-2 rounded-xl border border-teal-100 bg-teal-50 px-3 py-2.5 text-xs text-teal-800">
                    <span class="text-sm leading-none">🔒</span>
                    <span>Votre <strong>adresse exacte n'est JAMAIS affichée</strong> publiquement. Sur la fiche, seule une <strong>zone approximative</strong> (au niveau de la commune) apparaît sur la carte, pour aider les acheteurs à se situer.</span>
                </div>

                {{-- Vendre aussi sur d'autres îles (nécessite Colissimo) --}}
                <div class="mt-4 rounded-xl border border-gray-200 p-4">
                    <p class="text-sm font-semibold text-gray-800">🌍 Vendre aussi sur d'autres îles <span class="font-normal text-gray-400">(optionnel)</span></p>
                    <p class="mt-1 text-xs text-gray-500">La remise en main propre n'est pas possible entre îles : proposer votre article à une autre île nécessite <strong>Colissimo</strong>.</p>
                    <div id="also-islands" class="mt-3 grid grid-cols-2 gap-2">
                        @foreach($allIslands as $islLabel => $islFlag)
                            <label data-island="{{ $islLabel }}" class="also-island flex items-center gap-2 rounded-xl border border-gray-200 px-3 py-2 text-sm text-gray-700 cursor-pointer hover:border-teal-400">
                                <input type="checkbox" name="also_territoires[]" value="{{ $islLabel }}" @checked(in_array($islLabel, $oldAlso, true)) class="also-island-cb rounded text-teal-600 focus:ring-teal-500">
                                {{ $islFlag }} {{ \App\Support\Territoires::display($islLabel) }}
                            </label>
                        @endforeach
                    </div>
                    <div id="also_colissimo_notice" class="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-3" style="display:none;">
                        <p class="text-sm font-semibold text-amber-900">📦 Colissimo requis pour vendre sur d'autres îles</p>
                        <p class="mt-1 text-xs text-amber-800">Cochez <strong>Colissimo</strong> dans les options de livraison ci-dessous (paiement CB sécurisé requis) pour proposer votre article aux autres îles.</p>
                    </div>
                    @error('also_territoires')<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
                </div>
                </div>
            </details>

            {{-- Étape 5 : Paiement & livraison — même principe : une ligne
                 « Main propre + CB · Modifier » tirée des réglages par défaut. --}}
            @php
                $mainPropreDepot = (bool) old('allows_hand_delivery', isset($listing) ? $listing->allows_hand_delivery : true);
                $colissimoDepot = (bool) old('allows_colissimo', isset($listing) ? $listing->allows_colissimo : false);
                $resumePaiement = collect([
                    $mainPropreDepot ? 'Main propre' : null,
                    $colissimoDepot ? 'Colissimo' : null,
                    ($oldCb && $stripeReady) ? 'CB' : null,
                    $oldCash ? 'Espèces' : null,
                ])->filter()->implode(' + ');
                $paiementOuvert = session('need_address')
                    || $errors->hasAny(['payment_cb', 'payment_cash', 'allows_hand_delivery', 'allows_colissimo', 'weight_g', 'relay_point_ids', 'relay_points']);
            @endphp
            <details data-etape="5" data-repli="paiement" class="group/pay rounded-2xl border border-gray-100 bg-white p-5 sm:p-6 shadow-sm" @if($paiementOuvert) open @endif>
                <summary class="-m-2 flex min-h-12 cursor-pointer list-none items-center gap-2 rounded-xl p-2 hover:bg-gray-50 [&::-webkit-details-marker]:hidden">
                    <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-teal-600 text-sm font-bold text-white">5</span>
                    <div class="min-w-0 flex-1">
                        <h2 class="font-semibold text-gray-900">🔒 Paiement & livraison</h2>
                        <span data-resume-paiement class="block truncate text-sm text-gray-500 group-open/pay:hidden">{{ $resumePaiement ?: 'À compléter' }}</span>
                    </div>
                    <span class="shrink-0 text-sm font-semibold text-teal-700 group-open/pay:hidden">Modifier</span>
                    <span class="hidden shrink-0 text-sm font-semibold text-gray-500 group-open/pay:inline">Replier</span>
                </summary>
                <div class="mt-5 space-y-5">

                <div>
                    <p class="mb-3 text-sm font-semibold text-gray-800">Moyens acceptés</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl p-4 {{ $stripeReady ? 'border border-teal-100 bg-teal-50' : 'bg-gray-50 opacity-70' }}">
                            <input type="checkbox" id="payment_cb" name="payment_cb" value="1" @disabled(!$stripeReady) class="mt-1 rounded text-teal-600 focus:ring-teal-500" @checked((bool) $oldCb)>
                            <span>
                                <span class="block font-semibold text-gray-900">CB sécurisé Swap'Îles</span>
                                <span class="block text-sm text-gray-500">Paiement protégé. Obligatoire pour Colissimo.</span>
                                <span class="mt-1 block text-xs font-semibold text-rose-700">🛍️ Permet aussi l’achat en lot avec votre remise : plus de chances de vendre.</span>
                            </span>
                        </label>
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl bg-gray-50 p-4">
                            <input type="checkbox" id="payment_cash" name="payment_cash" value="1" class="mt-1 rounded text-teal-600 focus:ring-teal-500" @checked((bool) $oldCash)>
                            <span>
                                <span class="block font-semibold text-gray-900">Espèces</span>
                                <span class="block text-sm text-gray-500">Uniquement en main propre.</span>
                            </span>
                        </label>
                    </div>
                    <p class="mt-2 text-xs text-gray-400">L'échange et le prix négociable se règlent à l'étape 3 « Prix &amp; type ».</p>

                    @if(!$stripeReady)
                        <div class="mt-3 rounded-xl border border-amber-100 bg-amber-50 p-4">
                            <p class="font-semibold text-amber-950">🔐 CB sécurisé non activé</p>
                            <p class="mt-1 text-sm text-amber-800">Connecte ton compte bancaire pour activer le paiement CB et Colissimo.</p>
                            <a href="{{ route('account.dashboard') }}" class="mt-3 inline-flex rounded-xl bg-amber-900 px-5 py-2.5 text-sm font-semibold text-white">Connecter mon compte bancaire</a>
                        </div>
                    @endif
                </div>

                <div>
                    <p class="mb-3 text-sm font-semibold text-gray-800">Remise / livraison</p>
                    <div class="space-y-3">
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-emerald-100 bg-emerald-50 p-4">
                            <input type="checkbox" id="allows_hand_delivery" name="allows_hand_delivery" value="1" class="mt-1 rounded text-teal-600 focus:ring-teal-500" @checked(old('allows_hand_delivery', isset($listing) ? $listing->allows_hand_delivery : true))>
                            <span>
                                <span class="block font-semibold text-emerald-950">🤝 Remise en main propre</span>
                                <span class="block text-sm text-emerald-700">Obligatoire si tu acceptes espèces, échange ou don.</span>
                            </span>
                        </label>

                        <label id="colissimo_box" class="flex cursor-pointer items-start gap-3 rounded-xl border border-blue-100 bg-blue-50 p-4">
                            <input type="checkbox" id="allows_colissimo" name="allows_colissimo" value="1" @disabled(!$stripeReady) class="mt-1 rounded text-teal-600 focus:ring-teal-500" @checked(old('allows_colissimo', isset($listing) ? $listing->allows_colissimo : false))>
                            <span>
                                <span class="block font-semibold text-blue-950">📦 Colissimo</span>
                                <span class="block text-sm text-blue-700">Avec CB sécurisé uniquement. Frais calculés au paiement.</span>
                            </span>
                        </label>

                        {{-- Colissimo exige l'adresse d'expédition du vendeur --}}
                        @if(!$hasAddress)
                            <div id="colissimo_address_notice" class="rounded-xl border border-amber-200 bg-amber-50 p-4" @unless(session('need_address') || old('allows_colissimo')) style="display:none;" @endunless>
                                <p class="text-sm font-semibold text-amber-900">📍 Renseignez votre adresse pour activer Colissimo</p>
                                <p class="mt-1 text-sm text-amber-800">Votre adresse sert d'adresse d'expédition pour générer le bordereau Colissimo. Elle est obligatoire pour proposer l'envoi.</p>
                                <a href="{{ route('account.addresses.edit') }}" class="mt-3 inline-flex items-center gap-1.5 rounded-xl bg-amber-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-amber-700">
                                    Renseigner mon adresse →
                                </a>
                            </div>
                        @endif

                        @error('allows_colissimo')<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror

                        @include('account.listings._relay_points')

                        <div id="weight_box">
                            <label for="weight_g" class="{{ $lbl }}">Poids du colis (en grammes) <span class="text-red-500">*</span></label>
                            <input id="weight_g" type="number" step="10" min="1" max="30000" name="weight_g" value="{{ old('weight_g', isset($listing) && $listing->weight_kg ? (int) round($listing->weight_kg * 1000) : '') }}" placeholder="Ex : 250" class="{{ $inp }}">
                            <p class="mt-1 text-xs text-gray-500">Obligatoire pour Colissimo — indiquez le poids <strong>en grammes</strong> (ex. 250 g). Il sert à calculer l'affranchissement.</p>
                            @error('weight_g')<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror

                            <details class="mt-2 rounded-xl border border-gray-200 bg-gray-50 p-3 text-xs">
                                <summary class="cursor-pointer font-semibold text-gray-700">📦 Guide des poids (aide à l'estimation)</summary>
                                <ul class="mt-2 space-y-1 text-gray-600">
                                    <li>👕 T-shirt / débardeur : <strong>~150–250 g</strong></li>
                                    <li>👚 Chemise / blouse : <strong>~200–300 g</strong></li>
                                    <li>👗 Robe : <strong>~300–500 g</strong></li>
                                    <li>👖 Jean / pantalon : <strong>~500–800 g</strong></li>
                                    <li>🧥 Pull / sweat : <strong>~400–700 g</strong></li>
                                    <li>🧥 Manteau / grosse veste : <strong>~900–1500 g</strong></li>
                                    <li>👟 Chaussures : <strong>~700–1200 g</strong></li>
                                    <li>👜 Sac : <strong>~300–800 g</strong></li>
                                    {{-- Repères pour les objets : le guide ne parlait que de vêtements. --}}
                                    <li class="pt-1 font-semibold text-gray-700">Objets</li>
                                    <li>📚 Livre / manga : <strong>~200–500 g</strong></li>
                                    <li>📱 Téléphone dans sa boîte : <strong>~400–600 g</strong></li>
                                    <li>🎮 Console avec manettes : <strong>~2–4 kg</strong></li>
                                    <li>☕ Petit électroménager (cafetière, mixeur) : <strong>~2–5 kg</strong></li>
                                    <li>💄 Parfum / soin : <strong>~200–400 g</strong></li>
                                    <li>📦 Au-delà de <strong>30 kg</strong>, Colissimo ne prend pas le colis : proposez la remise en main propre.</li>
                                </ul>
                                <p class="mt-2 text-gray-400">Pèse l'article emballé si tu peux. En cas de doute, arrondis au-dessus.</p>
                            </details>
                        </div>
                    </div>
                </div>
                </div>
            </details>

            @php
                // Visibilité au choix pour les vendeurs qui font des lives (pros, testeurs) :
                // publique tout de suite, exclusivité cachée jusqu'au live, ou cachée pour plus tard.
                $choixVisibilite = \App\Support\ExclusiviteLive::disponible(auth()->user())
                    && (! isset($listing) || in_array($listing->status, ['published', \App\Support\ExclusiviteLive::STATUT, 'draft'], true));
                $visibiliteActuelle = isset($listing)
                    ? match ($listing->status) { \App\Support\ExclusiviteLive::STATUT => 'live', 'draft' => 'cachee', default => 'public' }
                    : (request('exclusivite_live') ? 'live' : 'public');
                $visibiliteChoisie = old('visibilite', old('exclusivite_live') ? 'live' : $visibiliteActuelle);
            @endphp
            @if($choixVisibilite)
                <fieldset class="space-y-2 rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
                    <legend class="px-1 text-base font-bold text-gray-900">👀 Visibilité de l’annonce</legend>
                    @foreach([
                        'public' => ['🌍', 'Publique', 'Visible tout de suite dans votre dressing, la recherche et l’accueil.', 'has-[:checked]:border-teal-400 has-[:checked]:bg-teal-50', 'text-teal-600 focus:ring-teal-500'],
                        'live' => ['🎬', 'Exclusivité live', 'Cachée jusqu’à ce que vous la dévoiliez en direct. Pas dévoilée ? Elle passe en ligne à la fin du live.', 'has-[:checked]:border-fuchsia-400 has-[:checked]:bg-fuchsia-50', 'text-fuchsia-600 focus:ring-fuchsia-500'],
                        'cachee' => ['🔒', 'Cachée pour l’instant', 'Personne ne la voit. Vous la mettez en ligne quand vous voulez depuis votre tableau de bord.', 'has-[:checked]:border-gray-400 has-[:checked]:bg-gray-50', 'text-gray-700 focus:ring-gray-500'],
                    ] as $valeur => [$icone, $titre, $texte, $cadre, $bouton])
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border-2 border-gray-100 p-3 {{ $cadre }}">
                            <input type="radio" name="visibilite" value="{{ $valeur }}" class="mt-1 {{ $bouton }}" @checked($visibiliteChoisie === $valeur)>
                            <span>
                                <span class="block font-bold text-gray-900">{{ $icone }} {{ $titre }}</span>
                                <span class="mt-0.5 block text-sm text-gray-600">{{ $texte }}</span>
                            </span>
                        </label>
                    @endforeach
                </fieldset>
                @if(request('pour_live') || old('pour_live'))
                    <input type="hidden" name="pour_live" value="1">
                @endif
            @endif

            {{-- Ce qui manque avant de publier (vérifié dans la page, ou renvoyé par le serveur). --}}
            <div id="depot-erreurs" class="hidden rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert" aria-live="assertive"></div>

            {{-- Barre collante sur mobile, juste au-dessus du menu du bas : le
                 bouton « Publier » (le même, même envoi en arrière-plan) reste
                 à portée de pouce, avec l'étape où il reste quelque chose à faire.
                 Toucher l'étape amène au premier champ à compléter. --}}
            <div data-barre-publier class="sticky z-30 -mx-1 flex items-center gap-3 rounded-2xl bg-white/95 p-2 shadow-[0_8px_30px_-6px_rgba(15,23,42,.3)] ring-1 ring-black/5 backdrop-blur lg:static lg:mx-0 lg:bg-transparent lg:p-0 lg:shadow-none lg:ring-0"
                 style="bottom:calc(84px + env(safe-area-inset-bottom))">
                <button type="button" data-progression-depot class="flex min-h-[52px] min-w-0 flex-1 flex-col justify-center rounded-xl px-3 text-left lg:hidden" aria-live="polite">
                    <span data-progression-texte class="text-sm font-bold text-gray-900">Étape 1/5</span>
                    <span class="mt-1 block h-1.5 w-full overflow-hidden rounded-full bg-gray-100"><span data-progression-barre class="block h-full w-1/5 rounded-full bg-teal-500 transition-[width]"></span></span>
                </button>
                <button id="btn-publier" class="min-h-[52px] shrink-0 rounded-xl bg-teal-600 px-5 font-semibold text-white shadow-sm transition hover:bg-teal-700 focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-70 lg:w-full lg:py-4">
                    Publier mon annonce
                </button>
            </div>
        </form>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // L'arbre vient de App\Support\Categories : le menu de navigation et
    // la recherche lisent le meme, donc ce qu'un vendeur choisit est
    // exactement ce qu'un acheteur peut parcourir.
    const tree = @json(\App\Support\Categories::pourJavascript());

    const oldLevel1 = @json($oldLevel1);
    const oldLevel2 = @json($oldLevel2);
    const oldLevel3 = @json($oldLevel3);

    const l1 = document.getElementById('category_level1');
    const l2 = document.getElementById('category_level2');
    const l3 = document.getElementById('category_level3');

    const cb = document.getElementById('payment_cb');
    const cash = document.getElementById('payment_cash');
    const exchange = document.getElementById('payment_exchange');
    const don = document.getElementById('payment_don');
    const hand = document.getElementById('allows_hand_delivery');
    const coli = document.getElementById('allows_colissimo');
    const coliBox = document.getElementById('colissimo_box');
    const weightBox = document.getElementById('weight_box');
    const weight = document.getElementById('weight_g');
    const hasAddress = @json((bool) $hasAddress);
    const coliNotice = document.getElementById('colissimo_address_notice');
    const territoireSel = document.getElementById('territoire');
    const alsoLabels = Array.from(document.querySelectorAll('.also-island'));
    const alsoNotice = document.getElementById('also_colissimo_notice');

    function syncAlsoIslands() {
        const primary = territoireSel?.value;
        let anyOther = false;
        alsoLabels.forEach(function (lbl) {
            const island = lbl.getAttribute('data-island');
            const cb = lbl.querySelector('.also-island-cb');
            if (island === primary) {
                lbl.style.display = 'none';
                if (cb) cb.checked = false;
            } else {
                lbl.style.display = '';
                if (cb && cb.checked) anyOther = true;
            }
        });
        if (alsoNotice) {
            alsoNotice.style.display = (anyOther && !coli?.checked) ? 'block' : 'none';
        }
        return anyOther;
    }

    function normalize(v) {
        return (v || '').toString().toLowerCase();
    }

    function fillLevel2(selected = '') {
        const key = normalize(l1.value);
        l2.innerHTML = '<option value="">Choisir</option>';
        l3.innerHTML = '<option value="">Choisir d’abord une sous-catégorie</option>';

        if (!tree[key]) return;

        Object.entries(tree[key]).forEach(([value, item]) => {
            const opt = new Option(item.label, value);
            if (value === selected) opt.selected = true;
            l2.add(opt);
        });

        fillLevel3(oldLevel3);
    }

    function fillLevel3(selected = '') {
        const key1 = normalize(l1.value);
        const key2 = l2.value;
        l3.innerHTML = '<option value="">Choisir</option>';

        if (!tree[key1] || !tree[key1][key2]) return;

        Object.entries(tree[key1][key2].children).forEach(([value, label]) => {
            const opt = new Option(label, value);
            if (value === selected) opt.selected = true;
            l3.add(opt);
        });
    }

    function syncPaymentDelivery() {
        const localOnly = (cash?.checked || exchange?.checked || don?.checked);

        if (localOnly && hand) {
            hand.checked = true;
        }

        if (!cb?.checked && coli) {
            coli.checked = false;
            coli.disabled = true;
            coliBox.classList.add('opacity-50');
        } else if (coli) {
            coli.disabled = false;
            coliBox.classList.remove('opacity-50');
        }

        if (weightBox) {
            weightBox.style.display = coli?.checked ? 'block' : 'none';
        }

        // Point relais : réservé au CB sécurisé. Sans CB, on le laisse VISIBLE
        // mais grisé et désactivé (incite à activer la CB).
        const relayBox = document.getElementById('relay_box');
        if (relayBox) {
            const relayOn = !!cb?.checked;
            relayBox.classList.toggle('opacity-50', !relayOn);
            relayBox.classList.toggle('pointer-events-none', !relayOn);
            relayBox.querySelectorAll('input[type=checkbox]').forEach(c => { c.disabled = !relayOn; });
            const relayHint = document.getElementById('relay_cb_hint');
            if (relayHint) relayHint.classList.toggle('hidden', relayOn);
        }

        // Le poids n'est requis (et bloquant) que si Colissimo est coché.
        if (weight) {
            weight.required = !!coli?.checked;
        }

        // Colissimo exige une adresse d'expédition : on affiche l'alerte si besoin.
        if (coliNotice) {
            coliNotice.style.display = (coli?.checked && !hasAddress) ? 'block' : 'none';
        }
    }

    l1?.addEventListener('change', () => fillLevel2(''));
    l2?.addEventListener('change', () => fillLevel3(''));

    [cb, cash, exchange, don, coli].forEach(el => el?.addEventListener('change', function () { syncPaymentDelivery(); syncAlsoIslands(); }));
    territoireSel?.addEventListener('change', syncAlsoIslands);
    document.querySelectorAll('.also-island-cb').forEach(el => el.addEventListener('change', syncAlsoIslands));

    // On empêche la publication si Colissimo est coché sans adresse, ou si on vend
    // sur d'autres îles sans Colissimo activé.
    coli?.closest('form')?.addEventListener('submit', function (e) {
        if (coli?.checked && !hasAddress) {
            e.preventDefault();
            if (coliNotice) {
                coliNotice.style.display = 'block';
                coliNotice.closest('details[data-repli]')?.setAttribute('open', '');
                coliNotice.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            return;
        }
        if (syncAlsoIslands() && !coli?.checked) {
            e.preventDefault();
            if (alsoNotice) {
                alsoNotice.style.display = 'block';
                alsoNotice.closest('details[data-repli]')?.setAttribute('open', '');
                alsoNotice.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }
    });

    // Prix repères Swap'Îles : affichés dès que le type d'article est choisi (à la main ou par l'IA).
    const reperesEl = document.getElementById('price-reperes');
    const prixEl = document.getElementById('price');
    let reperes = null;
    let reperesCle = '';

    function euros(n) { return n.toLocaleString('fr-FR') + ' €'; }

    function afficherReperes(r) {
        if (r !== undefined) reperes = r;
        if (!reperesEl) return;
        if (!reperes) { reperesEl.classList.add('hidden'); reperesEl.textContent = ''; return; }
        const ou = reperes.ile ? ' (' + reperes.ile + ')' : '';
        let texte = reperes.bas === reperes.haut
            ? '💡 Sur Swap’Îles' + ou + ', « ' + reperes.libelle + ' » se vend autour de ' + euros(reperes.median) + '.'
            : '💡 Sur Swap’Îles' + ou + ', « ' + reperes.libelle + ' » se vend en général entre ' + euros(reperes.bas) + ' et ' + euros(reperes.haut) + ' (prix le plus courant : ' + euros(reperes.median) + ').';
        const prix = parseFloat(prixEl?.value || '');
        if (prix > 0 && prix > reperes.haut * 1.5) texte += ' Ton prix est au-dessus : l’article risque de partir moins vite.';
        reperesEl.textContent = texte;
        reperesEl.classList.remove('hidden');
    }
    window.swapPrixReperes = afficherReperes;

    function chargerReperes() {
        if (!reperesEl || !l1.value || !l2.value) { afficherReperes(null); return; }
        const params = new URLSearchParams({ c1: l1.value, c2: l2.value, c3: l3.value || '', territoire: territoireSel?.value || '' });
        const cle = params.toString();
        if (cle === reperesCle) return;
        reperesCle = cle;
        fetch(reperesEl.dataset.url + '?' + cle, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (j) { if (j && cle === reperesCle) afficherReperes(j.reperes || null); })
            .catch(function () { /* simple aide : rien à signaler */ });
    }

    l2.addEventListener('change', chargerReperes);
    l3.addEventListener('change', chargerReperes);
    territoireSel?.addEventListener('change', chargerReperes);
    prixEl?.addEventListener('input', function () { if (reperes) afficherReperes(); });

    if (oldLevel1) {
        const normalized = normalize(oldLevel1);
        if (tree[normalized]) l1.value = normalized; // toute catégorie de l'arbre, plus seulement les trois d'origine
    }

    fillLevel2(oldLevel2);
    syncPaymentDelivery();
    syncAlsoIslands();
    chargerReperes();
});
</script>

<script>
(function () {
    const input = document.getElementById('images');
    const addBtn = document.getElementById('photo-add-btn');
    const label = document.getElementById('photo-add-label');
    const previews = document.getElementById('photo-previews');

    if (!input || !addBtn || !previews) return;

    @if(\App\Support\IaDepot::disponible())
    // IA dépôt : envoie les photos choisies et remplit la fiche. Le vendeur relit avant de publier.
    (function () {
        const bloc = document.querySelector('[data-ia-depot]');
        if (!bloc) return;
        const bouton = bloc.querySelector('[data-ia-bouton]');
        const message = bloc.querySelector('[data-ia-message]');
        const jeton = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const l1 = document.getElementById('category_level1');
        const l2 = document.getElementById('category_level2');
        const l3 = document.getElementById('category_level3');
        const TEXTE_BOUTON = bouton.textContent.trim();
        let utilisee = false;
        let lancerApresPhotos = false;

        function dire(texte, ton) {
            message.textContent = texte;
            message.classList.toggle('text-red-700', ton === 'erreur');
            message.classList.toggle('font-semibold', ton === 'erreur' || ton === 'ok');
            message.classList.toggle('text-violet-900/80', ton !== 'erreur');
        }

        // Un champ vide, ou rempli par l'IA et pas retouché, peut recevoir la proposition :
        // relancer l'IA avec d'autres photos met donc la fiche à jour.
        function libre(champ) {
            return !champ.value || champ.value.trim() === '' || champ.value === champ.dataset.iaValeur;
        }

        function marquer(champ) {
            champ.dataset.iaValeur = champ.value;
            champ.classList.add('ring-2', 'ring-violet-400');
            if (champ.dataset.iaSuivi) return;
            champ.dataset.iaSuivi = '1';
            const retirer = () => { if (champ.value !== champ.dataset.iaValeur) champ.classList.remove('ring-2', 'ring-violet-400'); };
            champ.addEventListener('input', retirer);
            champ.addEventListener('change', retirer);
        }

        function remplir(id, valeur) {
            const champ = document.getElementById(id);
            if (!champ || champ.disabled || valeur === null || valeur === undefined || valeur === '') return false;
            if (!libre(champ)) return false;
            champ.value = valeur;
            if (champ.value === '') return false; // liste sans cette valeur
            champ.dispatchEvent(new Event('input', { bubbles: true }));
            champ.dispatchEvent(new Event('change', { bubbles: true }));
            marquer(champ);
            return true;
        }

        function choisir(select, valeur) {
            if (!select || !valeur) return false;
            select.value = valeur;
            if (select.value !== valeur) return false;
            select.dispatchEvent(new Event('change', { bubbles: true }));
            marquer(select);
            return true;
        }

        function attente(actif) {
            bouton.disabled = actif;
            bouton.classList.remove('animate-pulse');
            bouton.textContent = actif ? '⏳ L’IA regarde tes photos…' : (utilisee ? '✨ Relancer l’IA' : TEXTE_BOUTON);
        }

        function lancer() {
            const fichiers = Array.from(document.getElementById('images')?.files || []).slice(0, {{ (int) config('ia_depot.photos_max', 4) }});
            if (!fichiers.length) {
                // Pas encore de photo : on ouvre directement le choix des photos, l'IA part ensuite toute seule.
                lancerApresPhotos = true;
                dire('Choisis une ou plusieurs photos de l’article : l’IA démarre dès qu’elles sont ajoutées.');
                document.getElementById('photo-add-btn')?.click();
                return;
            }

            const donnees = new FormData();
            fichiers.forEach(function (f) { donnees.append('images[]', f); });
            // Relie cette utilisation à l'annonce publiée ensuite (suivi dans l'admin).
            const jetonDepot = document.querySelector('input[name="submission_token"]');
            if (jetonDepot) donnees.append('jeton', jetonDepot.value);
            const ileDepot = document.getElementById('territoire');
            if (ileDepot) donnees.append('territoire', ileDepot.value);
            attente(true);
            dire('Analyse des photos en cours (une dizaine de secondes)…');
            const relance = setTimeout(function () { dire('Presque fini : l’IA rédige le titre, la description et le prix…'); }, 5000);

            fetch(bloc.dataset.url, { method: 'POST', body: donnees, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': jeton(), 'Accept': 'application/json' } })
                .then(function (r) {
                    return r.text().then(function (t) {
                        let j = null;
                        try { j = JSON.parse(t); } catch (e) { /* page d'erreur HTML */ }
                        return { statut: r.status, ok: r.ok, j: j };
                    });
                })
                .then(function (res) {
                    if (res.statut === 419) throw new Error('Ta session a expiré : recharge la page, puis réessaie.');
                    if (!res.ok || !res.j || !res.j.champs) throw new Error((res.j && res.j.message) || 'L’IA est indisponible pour le moment. Remplis la fiche à la main.');
                    const c = res.j.champs;
                    const faits = [];
                    if (remplir('title', c.titre)) faits.push('titre');
                    if (remplir('description', c.description)) faits.push('description');
                    if (c.categorie_1 && libre(l1) && choisir(l1, c.categorie_1)) {
                        choisir(l2, c.categorie_2);
                        choisir(l3, c.categorie_3);
                        faits.push('catégorie');
                    }
                    // La catégorie peut faire apparaître les champs marque / taille : on attend un instant.
                    setTimeout(function () {
                        if (remplir('etat', c.etat)) faits.push('état');
                        if (remplir('marque', c.marque)) faits.push('marque');
                        if (remplir('taille', c.taille)) faits.push('taille');
                        if (remplir('price', c.prix)) {
                            faits.push('prix (' + c.prix + ' €)');
                            document.getElementById('price-ia')?.classList.remove('hidden');
                        }
                        if (res.j.reperes && typeof window.swapPrixReperes === 'function') window.swapPrixReperes(res.j.reperes);
                        // Poids rempli en réserve (utile si Colissimo est coché ensuite), cité seulement s'il est visible.
                        if (remplir('weight_g', c.poids_g) && document.getElementById('weight_box')?.style.display !== 'none') faits.push('poids');
                        utilisee = true;
                        attente(false);
                        if (!faits.length) {
                            dire('Tes champs étaient déjà remplis à la main : l’IA n’a rien changé.', 'ok');
                            return;
                        }
                        const reste = typeof window.swapDepotManques === 'function' ? window.swapDepotManques() : [];
                        dire('✅ L’IA a rempli : ' + faits.join(', ') + '. Relis les champs encadrés en violet et corrige si besoin.'
                            + (reste.length ? ' Il te reste : ' + reste.join(' ') : ' Tout est prêt : tu peux publier.'), 'ok');
                    }, 60);
                })
                .catch(function (e) {
                    attente(false);
                    dire(e.message, 'erreur');
                })
                .finally(function () { clearTimeout(relance); });
        }

        bouton.addEventListener('click', lancer);

        // Photos ajoutées et préparées : on invite à utiliser l'IA (ou on la lance si le vendeur l'avait demandée).
        document.getElementById('images')?.addEventListener('photos-pretes', function () {
            setTimeout(function () {
                const n = (document.getElementById('images')?.files || []).length;
                if (!n || bouton.disabled) return;
                if (lancerApresPhotos) {
                    lancerApresPhotos = false;
                    lancer();
                } else if (!utilisee) {
                    bouton.classList.add('animate-pulse');
                    dire('📸 Photos prêtes : touche le bouton violet, l’IA remplit la fiche pour toi.');
                }
            }, 0);
        });
    })();
    @endif

    // Repli : si DataTransfer n'est pas supporté, on garde l'input natif visible.
    let supportsDataTransfer = true;
    try { new DataTransfer(); } catch (e) { supportsDataTransfer = false; }

    if (!supportsDataTransfer) {
        input.classList.remove('hidden');
        addBtn.classList.add('hidden');
        document.getElementById('photo-camera-btn')?.classList.add('hidden');
        input.addEventListener('change', () => input.dispatchEvent(new CustomEvent('photos-pretes')));
        return;
    }

    const MAX_BYTES = 5 * 1024 * 1024;
    // Les photos sont réduites dans le téléphone avant l'envoi (1600 px, JPEG) :
    // l'envoi passe de plusieurs Mo par photo à quelques centaines de Ko, donc
    // plus de coupure en 4G ni de dépassement de la taille maximale du serveur.
    // Le serveur les réduisait déjà à 1600 px : aucune perte de qualité.
    const COTE_MAX = 1600;
    let files = [];
    let enPreparation = 0;
    window.swapPhotosEnPreparation = () => enPreparation > 0;

    addBtn.addEventListener('click', () => input.click());

    // Une étape qui ne répond pas (photo encore dans le cloud, téléphone à court
    // de mémoire) ne doit jamais bloquer le dépôt : on abandonne après un délai.
    function avecDelai(promesse, ms) {
        return Promise.race([promesse, new Promise((_, ko) => setTimeout(() => ko(new Error('delai')), ms))]);
    }

    // Lisible ? Une photo restée dans le cloud (Google Photos, iCloud) peut
    // être choisie mais pas lue : on le détecte maintenant, pas à l'envoi.
    function lire(f) {
        return new Promise((ok, ko) => {
            const r = new FileReader();
            r.onload = () => ok(true);
            r.onerror = () => ko(r.error || new Error('lecture'));
            r.readAsArrayBuffer(f.slice(0, 64));
        });
    }
    async function lisible(f) {
        try { return await avecDelai(lire(f), 20000); } catch (e) { return false; }
    }

    function parImage(f) {
        return new Promise((ok, ko) => {
            const url = URL.createObjectURL(f);
            const im = new Image();
            im.onload = () => { URL.revokeObjectURL(url); ok(im); };
            im.onerror = () => { URL.revokeObjectURL(url); ko(new Error('illisible')); };
            im.src = url;
        });
    }
    async function decoder(f, viaImage) {
        if (!viaImage && window.createImageBitmap) {
            try { return await avecDelai(createImageBitmap(f, { imageOrientation: 'from-image' }), 12000); } catch (e) { /* repli image */ }
        }
        return await avecDelai(parImage(f), 15000);
    }

    // Une seule toile, vidée après chaque photo : sur iPhone, la mémoire des
    // toiles est limitée et n'est pas toujours libérée entre deux photos.
    const toile = document.createElement('canvas');
    function enJpeg(qualite) {
        return avecDelai(new Promise(ok => toile.toBlob(ok, 'image/jpeg', qualite)), 15000);
    }
    async function reduireAvec(f, viaImage, cote) {
        const img = await decoder(f, viaImage);
        try {
            const l = img.width || img.naturalWidth, h = img.height || img.naturalHeight;
            if (!l || !h) throw new Error('vide');
            const r = Math.min(1, cote / Math.max(l, h));
            toile.width = Math.max(1, Math.round(l * r));
            toile.height = Math.max(1, Math.round(h * r));
            const ctx = toile.getContext('2d');
            if (!ctx) throw new Error('memoire');
            ctx.drawImage(img, 0, 0, toile.width, toile.height);
        } finally {
            if (img.close) img.close(); else img.src = '';
        }
        let blob = await enJpeg(0.85);
        if (blob && blob.size > 2 * 1024 * 1024) blob = (await enJpeg(0.7)) || blob;
        toile.width = 1; toile.height = 1;
        if (!blob || !blob.size) throw new Error('vide');
        return blob;
    }

    // Renvoie { fichier, etat } : 'reduite', 'deja_legere', 'non_lue' (format
    // que le téléphone ne sait pas ouvrir : on garde l'original, le serveur décide).
    async function reduire(f) {
        const essais = [[false, COTE_MAX], [true, COTE_MAX], [true, 1200]];
        for (const [viaImage, cote] of essais) {
            try {
                const blob = await reduireAvec(f, viaImage, cote);
                if (blob.size >= f.size && f.size <= MAX_BYTES && /^image\/(jpeg|png|webp)$/.test(f.type)) {
                    return { fichier: f, etat: 'deja_legere' };
                }
                const nom = (f.name || 'photo').replace(/\.[^.]+$/, '') + '.jpg';
                return { fichier: new File([blob], nom, { type: 'image/jpeg', lastModified: Date.now() }), etat: 'reduite' };
            } catch (e) {
                toile.width = 1; toile.height = 1;
                diag.erreurs.push((viaImage ? 'img:' : 'bmp:') + (e && (e.message || e.name) || '?').slice(0, 20));
            }
        }
        return { fichier: f, etat: 'non_lue' };
    }

    // Compte rendu anonyme (types, tailles, résultat) pour comprendre à
    // distance une photo qui ne s'ajoute pas. Aucune image n'est envoyée.
    let diag = { erreurs: [] };
    function signalerPhotos(r) {
        try {
            const url = @json(route('account.listings.photos-diag'));
            const d = new FormData();
            Object.entries(r).forEach(([k, v]) => d.append(k, Array.isArray(v) ? v.join(',') : String(v)));
            d.append('_token', document.querySelector('input[name="_token"]')?.value || '');
            if (!(navigator.sendBeacon && navigator.sendBeacon(url, d))) {
                fetch(url, { method: 'POST', body: d, credentials: 'same-origin', keepalive: true }).catch(() => {});
            }
        } catch (e) { /* simple suivi */ }
    }

    // Message sous les boutons photo (préparation, aide, problème).
    const etat = document.getElementById('photo-etat');
    function direPhoto(texte, ton) {
        if (!etat) return;
        if (!texte) { etat.classList.add('hidden'); return; }
        etat.textContent = texte;
        etat.className = 'mt-2 rounded-xl px-3 py-2 text-sm ' + (ton === 'aide' ? 'bg-amber-50 text-amber-900' : 'bg-teal-50 text-teal-800');
    }

    // Galerie ouverte mais aucune photo reçue : c'est ce qui arrive avec une
    // photo restée dans iCloud / Google Photos que le téléphone n'arrive pas à
    // télécharger (le site ne reçoit alors rien du tout). On l'explique.
    let attenteChoix = false, minuterie = null;
    function rienRecu() {
        if (!attenteChoix || enPreparation > 0) return;
        attenteChoix = false;
        direPhoto('Aucune photo reçue. Si tu en as choisi, elles sont sans doute encore dans le cloud (iCloud, Google Photos), souvent les photos plus anciennes : ouvre-les une fois dans ta galerie pour qu’elles se téléchargent, puis réessaie. Ou touche « Prendre une photo maintenant ».', 'aide');
        signalerPhotos({ choisies: 0, ajoutees: 0, erreur: 'rien_recu' });
    }
    function surveillerRetour() {
        attenteChoix = true;
        clearTimeout(minuterie);
    }
    addBtn.addEventListener('click', surveillerRetour);
    input.addEventListener('cancel', () => { clearTimeout(minuterie); minuterie = setTimeout(rienRecu, 4000); });
    const auRetour = () => {
        if (!attenteChoix || document.visibilityState === 'hidden') return;
        clearTimeout(minuterie);
        minuterie = setTimeout(rienRecu, 6000); // une photo du cloud peut mettre quelques secondes à arriver
    };
    window.addEventListener('focus', auRetour);
    document.addEventListener('visibilitychange', auRetour);

    const camera = document.getElementById('images-camera');
    document.getElementById('photo-camera-btn')?.addEventListener('click', () => camera?.click());
    camera?.addEventListener('change', () => {
        const prises = Array.from(camera.files || []);
        camera.value = '';
        if (prises.length) ajouter(prises);
    });

    input.addEventListener('change', () => {
        attenteChoix = false;
        clearTimeout(minuterie);
        const choisies = Array.from(input.files || []).filter(f => !files.includes(f));
        if (!choisies.length) { try { sync(); } catch (e) {} return; } // annulation : on garde les photos déjà prêtes
        ajouter(choisies);
    });

    async function ajouter(choisies) {
        enPreparation++;
        const debut = Date.now();
        diag = { erreurs: [] };
        const bilan = { choisies: choisies.length, ajoutees: 0, reduites: 0, non_lues: 0, illisibles: 0, trop_lourdes: 0, pas_images: 0, doublons: 0, erreur: '' };
        const types = new Set();
        let plusGrosse = 0;
        try {
            let n = 0;
            for (const f of choisies) {
                n++;
                label.textContent = 'Préparation des photos… ' + n + '/' + choisies.length;
                direPhoto('⏳ Préparation de la photo ' + n + ' sur ' + choisies.length + '… (quelques secondes)');
                types.add((f.type || 'vide').slice(0, 20));
                plusGrosse = Math.max(plusGrosse, f.size || 0);
                // Une vidéo ou un document : pas une photo. Un type vide (fréquent
                // depuis Google Photos) : on essaie quand même.
                if (f.type && !f.type.startsWith('image/')) { bilan.pas_images++; continue; }
                // évite les doublons (même nom + taille)
                if (files.some(x => x.nomOrigine === f.name && x.tailleOrigine === f.size)) { bilan.doublons++; continue; }
                if (!(await lisible(f))) { bilan.illisibles++; continue; }
                const { fichier, etat } = await reduire(f);
                if (etat === 'reduite') bilan.reduites++;
                if (etat === 'non_lue') bilan.non_lues++;
                if (fichier.size > MAX_BYTES) { bilan.trop_lourdes++; continue; }
                fichier.nomOrigine = f.name;
                fichier.tailleOrigine = f.size;
                files.push(fichier);
                bilan.ajoutees++;
            }
        } catch (e) {
            bilan.erreur = (e && (e.name || e.message) || '?').slice(0, 30);
        } finally {
            enPreparation--;
            try { sync(); } catch (e) { bilan.erreur = bilan.erreur || 'sync:' + (e && e.name); }
            render();
            input.dispatchEvent(new CustomEvent('photos-pretes'));
        }

        signalerPhotos(Object.assign(bilan, {
            types: Array.from(types), plus_grosse_ko: Math.round(plusGrosse / 1024),
            duree_ms: Date.now() - debut, etapes: diag.erreurs.slice(0, 6),
        }));

        const msgs = [];
        if (bilan.illisibles > 0) {
            msgs.push(bilan.illisibles + ' photo(s) n’ont pas pu être lues : elles ne sont sans doute pas encore téléchargées sur le téléphone (Google Photos, iCloud). Ouvre-les une fois dans ta galerie, puis choisis-les à nouveau.');
        }
        if (bilan.trop_lourdes > 0) {
            msgs.push(bilan.trop_lourdes + ' photo(s) n’ont pas pu être préparées (trop lourdes pour le téléphone). Fais une capture d’écran de la photo et ajoute la capture : ça marche à tous les coups.');
        }
        if (bilan.pas_images > 0) {
            msgs.push(bilan.pas_images + ' fichier(s) ignoré(s) : ce ne sont pas des photos (vidéo ou document).');
        }
        if (bilan.erreur) {
            msgs.push('Un souci est survenu pendant la préparation des photos. Réessaie, ou ajoute-les une par une.');
        }
        if (msgs.length) {
            direPhoto(msgs.join(' '), 'aide');
            alert(msgs.join('\n\n'));
        } else {
            direPhoto(bilan.ajoutees ? '✅ ' + bilan.ajoutees + ' photo(s) ajoutée(s).' : '');
        }
    }

    function sync() {
        const dt = new DataTransfer();
        files.forEach(f => dt.items.add(f));
        input.files = dt.files;
    }

    function render() {
        previews.innerHTML = '';
        if (files.length === 0) {
            previews.classList.add('hidden');
            label.textContent = 'Ajouter des photos';
            return;
        }
        previews.classList.remove('hidden');
        label.textContent = 'Ajouter d’autres photos';

        files.forEach((file, i) => {
            const url = URL.createObjectURL(file);
            const cell = document.createElement('div');
            cell.className = 'relative aspect-square overflow-hidden rounded-xl border border-gray-200 bg-gray-100';

            const img = document.createElement('img');
            img.src = url;
            img.className = 'h-full w-full object-cover';
            img.onload = () => URL.revokeObjectURL(url);
            cell.appendChild(img);

            if (i === 0) {
                const badge = document.createElement('span');
                badge.textContent = 'Principale';
                badge.className = 'absolute left-1 top-1 rounded-full bg-teal-600 px-2 py-0.5 text-[10px] font-bold text-white';
                cell.appendChild(badge);
            }

            const rm = document.createElement('button');
            rm.type = 'button';
            rm.dataset.i = i;
            rm.textContent = '✕';
            rm.setAttribute('aria-label', 'Supprimer cette photo');
            rm.className = 'remove-photo absolute right-1 top-1 grid h-6 w-6 place-items-center rounded-full bg-black/60 text-xs font-bold text-white hover:bg-black';
            cell.appendChild(rm);

            previews.appendChild(cell);
        });
    }

    previews.addEventListener('click', (e) => {
        const btn = e.target.closest('.remove-photo');
        if (!btn) return;
        files.splice(Number(btn.dataset.i), 1);
        sync();
        render();
    });
})();

/**
 * Publication : la fiche est vérifiée avant l'envoi, puis envoyée sans recharger
 * la page. En cas d'erreur, tout reste en place, photos comprises : un
 * rechargement effaçait les photos (un navigateur ne peut pas les remettre) et
 * beaucoup abandonnaient là. Le serveur bloque aussi le doublon (jeton d'envoi).
 */
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('form-annonce');
    const btn = document.getElementById('btn-publier');
    const boite = document.getElementById('depot-erreurs');
    if (!form || !btn || !boite) return;
    const TEXTE = btn.textContent.trim();
    const $ = (id) => document.getElementById(id);
    const vide = (el) => !el || !el.value || el.value.trim() === '';

    // Ce qui manque encore, dans l'ordre de la page (mêmes règles que le serveur).
    function manques() {
        const m = [];
        const photos = $('images');
        if (!photos || !photos.files || photos.files.length === 0) {
            m.push({ cible: $('photo-add-btn'), texte: 'Ajoute au moins une photo de l’article.', photo: true });
        }
        if (vide($('title'))) m.push({ cible: $('title'), texte: 'Donne un titre à ton annonce.' });
        if (vide($('description'))) m.push({ cible: $('description'), texte: 'Ajoute une description (état, taille, détails).' });
        const categorie = ['category_level1', 'category_level2', 'category_level3'].map($).find(vide);
        if (categorie) m.push({ cible: categorie, texte: 'Choisis la catégorie, la sous-catégorie et le type d’article.' });
        if (['achat', 'negoce-prix', 'location-vetements'].includes($('listing_type')?.value) && vide($('price'))) {
            m.push({ cible: $('price'), texte: 'Indique ton prix (ou choisis « Don »).' });
        }
        const cb = $('payment_cb');
        if (($('allows_hand_delivery')?.checked || !cb?.checked) && (vide($('pickup_city')) || vide($('pickup_postal_code')))) {
            m.push({ cible: vide($('pickup_city')) ? $('pickup_city') : $('pickup_postal_code'), texte: 'Indique la ville et le code postal de remise en main propre (ton adresse exacte n’est jamais affichée).' });
        }
        if ($('allows_colissimo')?.checked && vide($('weight_g'))) {
            m.push({ cible: $('weight_g'), texte: 'Indique le poids du colis pour Colissimo.' });
        }
        return m;
    }
    // Utilisé par l'IA pour dire ce qu'il reste à faire après son remplissage.
    window.swapDepotManques = () => manques().filter((x) => !x.photo).map((x) => x.texte);
    // Utilisé par la barre collante « Étape n/5 » (voir plus bas).
    window.swapDepotCibles = () => manques().map((x) => x.cible).filter(Boolean);

    function effacer() {
        boite.classList.add('hidden');
        boite.replaceChildren();
        form.querySelectorAll('[data-erreur-direct]').forEach((n) => n.remove());
        form.querySelectorAll('[data-en-erreur]').forEach((n) => { n.classList.remove('ring-2', 'ring-red-400'); delete n.dataset.enErreur; });
    }

    function afficher(liste) {
        effacer();
        const titre = document.createElement('p');
        titre.className = 'font-semibold';
        titre.textContent = liste.length > 1 ? 'Encore ' + liste.length + ' choses avant de publier :' : 'Encore une chose avant de publier :';
        const ul = document.createElement('ul');
        ul.className = 'mt-2 space-y-1.5';
        liste.forEach(function (x) {
            const li = document.createElement('li');
            const lien = document.createElement('button');
            lien.type = 'button';
            lien.className = 'text-left underline decoration-red-300 underline-offset-2 hover:text-red-900';
            lien.textContent = '→ ' + x.texte;
            lien.addEventListener('click', () => aller(x.cible));
            li.appendChild(lien);
            ul.appendChild(li);
            if (x.cible && !x.cible.dataset.enErreur) {
                x.cible.dataset.enErreur = '1';
                x.cible.classList.add('ring-2', 'ring-red-400');
                const p = document.createElement('p');
                p.dataset.erreurDirect = '1';
                p.className = 'mt-1 text-xs font-semibold text-red-600';
                p.textContent = x.texte;
                x.cible.insertAdjacentElement('afterend', p);
            }
        });
        boite.append(titre, ul);
        boite.classList.remove('hidden');
        aller(liste[0].cible || boite);
    }

    function aller(el) {
        if (!el) return;
        // Section repliée (Localisation, Paiement) : on la déplie d'abord.
        const repli = el.closest && el.closest('details[data-repli]');
        if (repli && !repli.open) repli.open = true;
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (typeof el.focus === 'function') setTimeout(() => el.focus({ preventScroll: true }), 350);
    }

    // Le champ est corrigé : son message d'erreur disparaît.
    ['input', 'change'].forEach(function (type) {
        form.addEventListener(type, function (e) {
            const champ = e.target;
            if (!champ?.dataset?.enErreur || vide(champ)) return;
            champ.classList.remove('ring-2', 'ring-red-400');
            delete champ.dataset.enErreur;
            if (champ.nextElementSibling?.dataset.erreurDirect) champ.nextElementSibling.remove();
        });
    });
    $('images')?.addEventListener('change', function () {
        const bouton = $('photo-add-btn');
        if (!bouton?.dataset.enErreur) return;
        bouton.classList.remove('ring-2', 'ring-red-400');
        delete bouton.dataset.enErreur;
        if (bouton.nextElementSibling?.dataset.erreurDirect) bouton.nextElementSibling.remove();
    });

    // Erreurs renvoyées par le serveur : affichées au bon endroit, sans recharger.
    const CHAMPS = {
        images: 'photo-add-btn', title: 'title', description: 'description', category_level1: 'category_level1',
        category_level2: 'category_level2', category_level3: 'category_level3', price: 'price', listing_type: 'listing_type',
        territoire: 'territoire', pickup_city: 'pickup_city', pickup_postal_code: 'pickup_postal_code', weight_g: 'weight_g',
        allows_colissimo: 'colissimo_box', also_territoires: 'also-islands', payment_cb: 'payment_cb',
    };
    function afficherServeur(j) {
        const liste = [];
        Object.entries(j.errors || {}).forEach(function ([cle, messages]) {
            let cible = $(CHAMPS[cle.split('.')[0]] || cle.split('.')[0]);
            if (cible && cible.type === 'checkbox') cible = cible.closest('label');
            liste.push({ cible: cible, texte: (messages && messages[0]) || j.message });
        });
        if (j.need_address && $('colissimo_address_notice')) $('colissimo_address_notice').style.display = 'block';
        afficher(liste.length ? liste : [{ cible: null, texte: j.message || 'La publication n’a pas abouti. Réessaie.' }]);
    }

    function rearmer() {
        delete form.dataset.envoiEnCours;
        btn.disabled = false;
        btn.textContent = TEXTE;
    }

    function envoyer() {
        form.dataset.envoiEnCours = '1';
        btn.disabled = true;
        btn.textContent = 'Publication en cours…';
        const xhr = new XMLHttpRequest();
        xhr.open('POST', form.action);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Depot-Direct', '1');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.upload.onprogress = function (ev) {
            if (ev.lengthComputable && ev.total > 200000) btn.textContent = 'Envoi des photos… ' + Math.round((ev.loaded / ev.total) * 100) + ' %';
        };
        xhr.upload.onload = function () { btn.textContent = 'Publication en cours…'; };
        xhr.onload = function () {
            let j = null;
            try { j = JSON.parse(xhr.responseText); } catch (e) { /* page HTML */ }
            if (xhr.status >= 200 && xhr.status < 300 && j && j.redirect) {
                btn.textContent = '✅ Annonce publiée';
                window.location.assign(j.redirect);
                return;
            }
            rearmer();
            if (xhr.status === 422 && j) return afficherServeur(j);
            if (xhr.status === 419) return afficher([{ cible: null, texte: 'Ta session a expiré. Recharge la page, puis publie à nouveau.' }]);
            if (xhr.status === 413) return afficher([{ cible: $('photo-add-btn'), texte: 'Les photos sont trop lourdes pour être envoyées ensemble. Retire une ou deux photos, puis réessaie.' }]);
            // Réponse inattendue : envoi classique du formulaire (le jeton empêche tout doublon).
            form.dataset.envoiEnCours = '1';
            HTMLFormElement.prototype.submit.call(form);
        };
        xhr.onerror = function () {
            // Coupure passagère (4G, changement de réseau) : un second essai
            // automatique, sans doublon grâce au jeton d'envoi.
            if (!essaiRepris) {
                essaiRepris = true;
                btn.textContent = 'Nouvel essai…';
                setTimeout(envoyer, 1500);
                return;
            }
            rearmer();
            signalerEchec(xhr, envoye, total);
            afficher([{ cible: null, texte: 'L’envoi a été coupé. Vérifie ta connexion puis touche à nouveau « Publier » : tes photos sont toujours là. Si ça recommence, retire une ou deux photos.' }]);
        };
        let envoye = 0, total = 0;
        xhr.upload.addEventListener('progress', function (ev) { envoye = ev.loaded; total = ev.total || total; });
        xhr.send(new FormData(form));
    }

    let essaiRepris = false;

    // Échec d'envoi : un signalement anonyme (nombre et poids des photos,
    // avancement, appareil) pour comprendre et corriger.
    function signalerEchec(xhr, envoye, total) {
        try {
            const photos = Array.from($('images')?.files || []);
            const donnees = new FormData();
            donnees.append('_token', form.querySelector('input[name=_token]')?.value || '');
            donnees.append('photos', String(photos.length));
            donnees.append('poids_ko', String(Math.round(photos.reduce((t, f) => t + f.size, 0) / 1024)));
            donnees.append('avancement', total ? String(Math.round((envoye / total) * 100)) : '0');
            donnees.append('statut', String(xhr.status || 0));
            navigator.sendBeacon(@json(route('account.listings.echec-envoi')), donnees);
        } catch (e) { /* jamais bloquant */ }
    }

    form.addEventListener('submit', function (e) {
        // Colissimo sans adresse, autres îles sans Colissimo : déjà signalé plus haut.
        if (e.defaultPrevented) return;
        e.preventDefault();
        if (form.dataset.envoiEnCours === '1') return;
        // Photos encore en préparation : on publie dès qu'elles sont prêtes.
        if (typeof window.swapPhotosEnPreparation === 'function' && window.swapPhotosEnPreparation()) {
            btn.textContent = 'Préparation des photos…';
            $('images')?.addEventListener('photos-pretes', function () { btn.textContent = TEXTE; form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true })); }, { once: true });
            return;
        }
        essaiRepris = false;
        const liste = manques();
        if (liste.length) {
            afficher(liste);
            return;
        }
        effacer();
        envoyer();
    });
});
</script>
<script>
/**
 * Barre collante « Étape n/5 · Publier » (mobile).
 * - L'étape affichée est la première qui a encore un champ à remplir
 *   (validité HTML des champs + vérifications de la page).
 * - Toucher « Publier » : s'il reste un champ requis invalide (validité HTML),
 *   on l'amène à l'écran (section dépliée) ; sinon le bouton suit exactement
 *   le chemin d'envoi existant (envoi en arrière-plan, progression, fête).
 * - Les lignes résumées « Localisation » et « Paiement & livraison » suivent
 *   les champs en direct.
 */
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('form-annonce');
    const btn = document.getElementById('btn-publier');
    const barre = document.querySelector('[data-barre-publier]');
    if (!form || !btn || !barre) return;
    const $ = (id) => document.getElementById(id);
    const texte = barre.querySelector('[data-progression-texte]');
    const jauge = barre.querySelector('[data-progression-barre]');

    function invalidesHtml() {
        return Array.from(form.querySelectorAll('input, select, textarea')).filter(function (el) {
            if (el.disabled || el.type === 'hidden' || el.type === 'file' || !el.willValidate || el.checkValidity()) return false;
            if (el.getClientRects().length) return true;
            // Invisible seulement parce que sa section est repliée : il compte.
            // Masqué pour une autre raison (champ non applicable) : il ne bloque pas.
            const repli = el.closest('details[data-repli]');
            return !!(repli && !repli.open && !el.closest('.hidden, [hidden], [style*="display:none"], [style*="display: none"]'));
        });
    }
    function etapeDe(el) {
        const bloc = el && el.closest && el.closest('[data-etape]');
        return bloc ? parseInt(bloc.dataset.etape, 10) : null;
    }
    function premierManque() {
        const cibles = invalidesHtml().concat(typeof window.swapDepotCibles === 'function' ? window.swapDepotCibles() : []);
        let meilleur = null;
        cibles.forEach(function (el) {
            const n = etapeDe(el);
            if (n && (!meilleur || n < meilleur.n)) meilleur = { n: n, el: el };
        });
        return meilleur;
    }
    function maj() {
        const m = premierManque();
        if (texte) texte.textContent = m ? 'Étape ' + m.n + '/5' : '✓ Prêt';
        barre.querySelector('[data-progression-depot]')?.setAttribute('aria-label', m ? 'Étape ' + m.n + ' sur 5 : aller au premier champ à compléter' : 'Tout est prêt : publier');
        if (jauge) jauge.style.width = (m ? Math.max(1, m.n - 1) : 5) * 20 + '%';
    }
    function amener(el) {
        const repli = el.closest('details[data-repli]');
        if (repli && !repli.open) repli.open = true;
        // Champ caché (ex. fichier) : on vise ce que la personne voit.
        const visible = el.getClientRects().length ? el : (el.id === 'images' ? $('photo-add-btn') : el.closest('[data-etape]'));
        if (!visible) return;
        visible.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (typeof visible.focus === 'function') setTimeout(() => visible.focus({ preventScroll: true }), 350);
    }

    // Avant l'envoi : un champ requis invalide (validité HTML) passe en premier.
    btn.addEventListener('click', function (e) {
        if (form.dataset.envoiEnCours === '1') return;
        const invalide = invalidesHtml()[0];
        if (!invalide) return; // chemin d'envoi existant, inchangé
        e.preventDefault();
        amener(invalide);
        if (typeof invalide.reportValidity === 'function' && invalide.getClientRects().length) setTimeout(() => invalide.reportValidity(), 400);
    });
    barre.querySelector('[data-progression-depot]')?.addEventListener('click', function () {
        const m = premierManque();
        if (m) amener(m.el); else btn.click();
    });

    // Résumés des sections repliées.
    const resumeLoc = document.querySelector('[data-resume-localisation]');
    const resumePay = document.querySelector('[data-resume-paiement]');
    function majResumes() {
        if (resumeLoc) {
            const ile = $('territoire');
            const lieu = [($('pickup_city')?.value || '').trim(), ($('pickup_postal_code')?.value || '').trim()].filter(Boolean).join(' ');
            resumeLoc.textContent = (lieu || 'À compléter') + (ile ? ' · ' + ile.options[ile.selectedIndex].text.replace(/^\S+\s/, '') : '');
        }
        if (resumePay) {
            const coche = (id) => !!($(id) && $(id).checked && !$(id).disabled);
            const parts = [coche('allows_hand_delivery') && 'Main propre', coche('allows_colissimo') && 'Colissimo', coche('payment_cb') && 'CB', coche('payment_cash') && 'Espèces'].filter(Boolean);
            resumePay.textContent = parts.join(' + ') || 'À compléter';
        }
    }
    ['input', 'change'].forEach((t) => form.addEventListener(t, function () { maj(); majResumes(); }));
    $('images')?.addEventListener('photos-pretes', maj);
    maj();
});
</script>
@include('account.listings._fiche-champs')

@endsection
