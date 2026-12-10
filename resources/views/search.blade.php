@extends('layouts.app')

@php
    $seoQ = trim((string) request('q'));
    // Paramètres de facettage qui multiplient les URLs quasi-dupliquées
    $seoFacetKeys = ['category_level1', 'category_level2', 'category_level3', 'etat', 'marque', 'prix_min', 'prix_max', 'page', 'sort'];
    $seoHasFacets = collect($seoFacetKeys)->contains(fn ($k) => filled(request($k)));

    if ($seoQ !== '') {
        $seoTitle = '« ' . $seoQ . ' » d\'occasion' . ($selectedTerritoire ? ' — ' . $selectedTerritoire : '') . ' | Swap\'Îles';
        $seoMeta = 'Achetez, vendez et échangez « ' . $seoQ . ' » d\'occasion' . ($selectedTerritoire ? ' à ' . $selectedTerritoire : ' dans les îles') . ' sur Swap\'Îles. Livraison Colissimo ou remise en main propre.';
    } else {
        $seoTitle = 'Rechercher un article d\'occasion' . ($selectedTerritoire ? ' à ' . $selectedTerritoire : '') . ' | Swap\'Îles';
        $seoMeta = 'Parcourez des milliers d\'articles de seconde main dans les îles : mode, maison, high-tech, enfants et plus. Achetez, vendez, échangez sur Swap\'Îles.';
    }
    // On indexe la recherche simple (mot-clé seul), on désindexe les combinaisons à facettes/pagination
    $seoRobots = $seoHasFacets ? 'noindex, follow' : 'index, follow, max-image-preview:large';
@endphp

@section('title', $seoTitle)
@section('meta_description', $seoMeta)
@section('robots', $seoRobots)
@section('canonical', $seoQ !== '' ? route('search', ['q' => $seoQ]) : route('search'))

@section('content')
@php
    $selectedCategory = request('category');
    $selectedLevel2 = request('category_level2');
    $selectedLevel3 = request('category_level3');

    // Les categories sont enregistrees en minuscules, mais les liens peuvent
    // arriver avec une majuscule (pastilles de l'accueil, anciens liens,
    // favoris du navigateur). Le filtrage les tolere deja ; la navigation par
    // sous-categorie, elle, ne s'affichait pas. On retrouve donc la cle reelle
    // de l'arbre, sans tenir compte de la casse.
    $cleReelle = function (?string $valeur, array $cles) {
        if (! $valeur) {
            return $valeur;
        }

        foreach ($cles as $cle) {
            if (mb_strtolower((string) $cle) === mb_strtolower($valeur)) {
                return $cle;
            }
        }

        return $valeur;
    };

    // On compare a l'arbre de reference, pas aux annonces publiees : une
    // categorie sans annonce doit rester navigable.
    $selectedCategory = $cleReelle($selectedCategory, array_keys(\App\Support\Categories::ARBRE));
    $selectedLevel2 = $cleReelle($selectedLevel2, array_keys(\App\Support\Categories::sousCategories($selectedCategory)));
    $selectedLevel3 = $cleReelle($selectedLevel3, array_keys(\App\Support\Categories::typesArticle($selectedCategory, $selectedLevel2)));

    // Le libelle lisible vient de l'arbre (« Jeans, pantalons, shorts ») ;
    // on ne retombe sur la cle formatee que pour une valeur inconnue.
    $prettyCategory = fn ($value) => \App\Support\Categories::label($value)
        ?? ucfirst(str_replace('-', ' ', (string) $value));
    $advancedActive = request()->filled('category_level2') || request()->filled('category_level3')
        || request()->filled('etat') || request()->filled('taille')
        || request()->filled('min_price') || request()->filled('max_price');

    // Lien vers un niveau de categorie, en conservant tous les autres filtres.
    $catUrl = function (?string $l1 = null, ?string $l2 = null, ?string $l3 = null) {
        $params = request()->except(['category', 'category_level2', 'category_level3', 'page']);

        if ($l1) { $params['category'] = $l1; }
        if ($l2) { $params['category_level2'] = $l2; }
        if ($l3) { $params['category_level3'] = $l3; }

        return route('search', $params);
    };

    $chip = 'inline-flex min-h-11 shrink-0 items-center rounded-full border px-3.5 text-sm font-medium transition';
    $chipOff = $chip . ' border-gray-200 bg-white text-gray-700 hover:border-teal-300 hover:bg-teal-50';
    $chipOn = $chip . ' border-teal-600 bg-teal-600 text-white';

    $pillSelect = 'min-h-11 shrink-0 rounded-full border border-gray-200 bg-white px-4 py-2 text-sm text-gray-700 focus:border-teal-500 focus:ring-2 focus:ring-teal-100 outline-none';
    $pillInput = 'min-h-11 rounded-full border border-gray-200 bg-white px-4 py-2 text-sm text-gray-700 focus:border-teal-500 focus:ring-2 focus:ring-teal-100 outline-none';
@endphp

{{-- L'entete est desormais collante en permanence : cette barre, collante
     elle aussi au meme endroit mais moins prioritaire, glissait simplement
     dessous et devenait invisible. On la laisse defiler normalement. --}}
<section class="bg-white border-b border-gray-200">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
        <form method="GET" action="{{ route('search') }}" data-turbo="true" class="space-y-3">

            {{-- Recherche --}}
            <div class="flex gap-2">
                <label for="q" class="sr-only">Rechercher</label>
                <input id="q" type="text" name="q" value="{{ request('q') }}" placeholder="Rechercher un article, une marque…"
                       class="min-w-0 flex-1 rounded-full border-0 bg-gray-100 px-5 py-3 text-sm outline-none focus:ring-2 focus:ring-teal-500">
                @include('partials.recherche-photo')
                <button class="shrink-0 rounded-full bg-teal-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-teal-700">Rechercher</button>
            </div>

            {{-- BARRE DE FILTRES COMPACTE.
                 Les filtres occupaient sept rangees et la moitie de l'ecran avant
                 le premier produit. Ils tiennent desormais derriere un bouton, et
                 seule la navigation par categorie — le chemin principal — reste
                 visible. Sur grand ecran, tout reste affiche : la place ne manque pas. --}}
            @php
                $filtresActifs = collect(request()->except(['q', 'page', 'category', 'category_level2', 'category_level3']))
                    ->flatMap(fn ($v) => is_array($v) ? $v : [$v])
                    ->filter(fn ($v) => filled($v) && $v !== '0')
                    ->count();
            @endphp

            {{-- Pastilles de filtre rapide.
                 Ouvrir le panneau pour un seul reglage demande quatre gestes.
                 Les envies les plus frequentes tiennent en un clic, dans une
                 rangee qui defile : c'est ce que font les grandes places de
                 marche. Chaque pastille est un lien, et un second clic la
                 retire. --}}
            @php
                // Loi de Hick : trois raccourcis seulement avant les résultats.
                // Les autres sont dans le panneau « Filtres » ($pastillesPanneau).
                $pastillesRapides = [
                    ['cle' => 'listing_type', 'valeur' => 'don',              'label' => '🎁 Dons'],
                    ['cle' => 'payment',      'valeur' => 'cb',               'label' => '🔒 Paiement sécurisé'],
                    ['cle' => 'max_price',    'valeur' => '10',               'label' => '💶 Moins de 10 €'],
                ];
                $pastillesPanneau = [
                    ['cle' => 'listing_type', 'valeur' => 'negoce-prix',      'label' => '💬 Négociable'],
                    ['cle' => 'listing_type', 'valeur' => 'echange-produits', 'label' => '🔄 Échange'],
                    ['cle' => 'etat',         'valeur' => 'Neuf avec étiquette', 'label' => '✨ Neuf'],
                    ['cle' => 'sort',         'valeur' => 'price_asc',        'label' => '↕️ Prix croissant'],
                    ['cle' => 'listing_type', 'valeur' => 'location-vetements', 'label' => '👗 Location'],
                    ['cle' => 'inter_iles',   'valeur' => '1',                'label' => '🌍 Inter-îles'],
                ];

                // « payment » accepte plusieurs valeurs : on ajoute ou on retire
                // de la liste. Les autres cles n'en portent qu'une seule.
                $pastilleActive = function (string $cle, string $valeur): bool {
                    if ($cle === 'payment') {
                        return in_array($valeur, (array) request('payment', []), true);
                    }

                    return (string) request($cle, '') === $valeur;
                };

                $pastilleUrl = function (string $cle, string $valeur) use ($pastilleActive): string {
                    $params = request()->query();
                    unset($params['page']);

                    if ($cle === 'payment') {
                        $choisis = array_values((array) ($params['payment'] ?? []));
                        $params['payment'] = $pastilleActive($cle, $valeur)
                            ? array_values(array_diff($choisis, [$valeur]))
                            : array_values(array_unique(array_merge($choisis, [$valeur])));

                        if (empty($params['payment'])) {
                            unset($params['payment']);
                        }
                    } elseif ($pastilleActive($cle, $valeur)) {
                        unset($params[$cle]);
                    } else {
                        $params[$cle] = $valeur;
                    }

                    return route('search', $params);
                };
            @endphp

            <div class="-mx-4 flex items-center gap-2 overflow-x-auto px-4 pb-0.5 no-scrollbar sm:-mx-6 sm:px-6 lg:hidden">
                <button type="button" data-filtres-ouvrir
                        aria-expanded="false" aria-controls="panneau-filtres"
                        class="inline-flex min-h-11 shrink-0 items-center gap-2 rounded-full border px-4 text-sm font-semibold transition
                               {{ $filtresActifs ? 'border-teal-600 bg-teal-600 text-white' : 'border-gray-200 bg-white text-gray-700' }}">
                    <span aria-hidden="true">⚙️</span> Filtres
                    @if($filtresActifs)
                        <span class="grid h-5 min-w-5 place-items-center rounded-full bg-white px-1 text-xs font-bold text-teal-700">{{ $filtresActifs }}</span>
                    @endif
                </button>

                @if($filtresActifs)
                    <a href="{{ route('search', array_filter(['q' => request('q')])) }}" data-filtres-effacer
                       class="inline-flex min-h-11 shrink-0 items-center gap-1 rounded-full border border-gray-200 bg-white px-3.5 text-sm font-semibold text-gray-500">
                        <span aria-hidden="true">✕</span> Effacer
                    </a>
                @endif

                <span class="h-6 w-px shrink-0 bg-gray-200" aria-hidden="true"></span>

                @foreach($pastillesRapides as $pastille)
                    @php $active = $pastilleActive($pastille['cle'], $pastille['valeur']); @endphp
                    <a href="{{ $pastilleUrl($pastille['cle'], $pastille['valeur']) }}"
                       @if($active) aria-current="true" @endif
                       class="inline-flex min-h-11 shrink-0 items-center rounded-full border px-3.5 text-sm font-semibold transition
                              {{ $active ? 'border-teal-600 bg-teal-600 text-white' : 'border-gray-200 bg-white text-gray-700 hover:border-teal-300' }}">
                        {{ $pastille['label'] }}
                    </a>
                @endforeach
            </div>

            {{-- NAVIGATION PAR CATEGORIE, EN TETE.
                 C'est le chemin principal : on cherche « une robe », pas
                 « un don negociable ». La rangee de categories passe donc
                 avant les filtres, et elle est toujours la — au niveau
                 racine comme au fond d'une sous-categorie.

                 L'arbre vient de App\Support\Categories, la meme source que
                 le formulaire de depot : une categorie sans annonce reste
                 visible et affiche son message de resultat vide, au lieu de
                 disparaitre du chemin de navigation. --}}
            @php
                $racineCategories = \App\Support\Categories::niveau1();
                $sousCategories = \App\Support\Categories::sousCategories($selectedCategory);
                $typesArticle = \App\Support\Categories::typesArticle($selectedCategory, $selectedLevel2);
            @endphp

            {{-- Cette rangee-ci reste a portee de doigt quand on fait defiler :
                 changer de rayon est le geste le plus frequent, et il ne doit
                 pas demander de remonter en haut de page (surtout avec le
                 defilement infini). Les autres filtres, eux, defilent.

                 Un « position: sticky » ne colle que DANS le bloc qui le
                 contient : ici l'en-tete de recherche, qui sort vite de
                 l'ecran, et la rangee partait avec lui. Une copie de la rangee
                 (data-rangee-fixe, juste avant les resultats) prend le relais sous
                 l'entete des que l'originale disparait. --}}
            @php ob_start(); @endphp

                <a href="{{ $catUrl() }}" class="{{ $selectedCategory ? $chipOff : $chipOn }}">Tout</a>

                @foreach($racineCategories as $cle => $categorie)
                    <a href="{{ $catUrl($cle) }}"
                       @if($selectedCategory === $cle) aria-current="true" @endif
                       class="{{ $selectedCategory === $cle ? $chipOn : $chipOff }}">
                        {{ $categorie['emoji'] }} {{ $categorie['label'] }}
                    </a>
                @endforeach
            @php $pastillesCategories = ob_get_clean(); @endphp
            <div data-rangee-categories class="-mx-4 flex gap-2 overflow-x-auto bg-white px-4 py-2 no-scrollbar sm:-mx-6 sm:px-6">
{!! $pastillesCategories !!}            </div>

            @if($selectedCategory && count($sousCategories))
                {{-- Fil d'Ariane : on voit ou on est, et on remonte d'un clic. --}}
                <nav class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-sm" aria-label="Fil d'Ariane des catégories">
                    <a href="{{ $catUrl() }}" class="font-semibold text-teal-700 hover:underline">Toutes catégories</a>
                    <span class="text-gray-300" aria-hidden="true">›</span>

                    @if($selectedLevel2)
                        <a href="{{ $catUrl($selectedCategory) }}" class="font-semibold text-teal-700 hover:underline">{{ $prettyCategory($selectedCategory) }}</a>
                        <span class="text-gray-300" aria-hidden="true">›</span>
                    @else
                        <span class="font-bold text-gray-900">{{ $prettyCategory($selectedCategory) }}</span>
                    @endif

                    @if($selectedLevel2)
                        @if($selectedLevel3)
                            <a href="{{ $catUrl($selectedCategory, $selectedLevel2) }}" class="font-semibold text-teal-700 hover:underline">{{ $prettyCategory($selectedLevel2) }}</a>
                            <span class="text-gray-300" aria-hidden="true">›</span>
                            <span class="font-bold text-gray-900">{{ $prettyCategory($selectedLevel3) }}</span>
                        @else
                            <span class="font-bold text-gray-900">{{ $prettyCategory($selectedLevel2) }}</span>
                        @endif
                    @endif
                </nav>

                {{-- Niveau suivant, en pastilles. On n'affiche que ce qui est
                     pertinent la ou l'on se trouve. --}}
                @if(! $selectedLevel2)
                    <div class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-0.5 no-scrollbar sm:-mx-6 sm:px-6">
                        @foreach($sousCategories as $cle2 => $label2)
                            <a href="{{ $catUrl($selectedCategory, $cle2) }}" class="{{ $chipOff }}">{{ $label2 }}</a>
                        @endforeach
                    </div>
                @else
                    <div class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-0.5 no-scrollbar sm:-mx-6 sm:px-6">
                        <a href="{{ $catUrl($selectedCategory) }}" class="{{ $chipOff }}">← Tout {{ $prettyCategory($selectedCategory) }}</a>
                        @foreach($typesArticle as $cle3 => $label3)
                            <a href="{{ $catUrl($selectedCategory, $selectedLevel2, $cle3) }}"
                               class="{{ $selectedLevel3 === $cle3 ? $chipOn : $chipOff }}">{{ $label3 }}</a>
                        @endforeach
                    </div>
                @endif
            @endif


            {{-- Panneau : feuille qui monte du bas sur telephone (comme les applis),
                 colonne ordinaire sur grand ecran. --}}
            <div data-filtres-fond class="hidden fixed inset-0 z-[9997] bg-black/40 lg:hidden" aria-hidden="true"></div>
            <div id="panneau-filtres" data-filtres-panneau role="dialog" aria-label="Filtres"
                 class="hidden lg:block fixed inset-x-0 bottom-0 z-[9998] max-h-[88vh] overflow-y-auto overscroll-contain rounded-t-[28px] bg-white px-5 pb-0 pt-2 shadow-[0_-12px_40px_-10px_rgba(0,0,0,.35)]
                        lg:static lg:inset-auto lg:z-auto lg:max-h-none lg:overflow-visible lg:rounded-none lg:bg-transparent lg:p-0 lg:shadow-none">

                {{-- Poignée : glisser vers le bas pour fermer. --}}
                <div data-filtres-poignee class="-mx-5 mb-1 flex justify-center pb-2 pt-1 lg:hidden" aria-hidden="true">
                    <span class="h-1.5 w-10 rounded-full bg-gray-300"></span>
                </div>

                <div class="mb-4 flex items-center justify-between lg:hidden">
                    <span class="text-base font-bold text-gray-900">Filtres</span>
                    <button type="button" data-filtres-fermer aria-label="Fermer les filtres"
                            class="grid h-11 w-11 place-items-center rounded-full text-gray-400 transition hover:bg-gray-100">✕</button>
                </div>

                <div class="space-y-3">
            {{-- Raccourcis déplacés de la barre du haut : un toucher les applique
                 (ou les retire), comme avant. Sur grand écran, les listes
                 ci-dessous font le même travail. --}}
            <div class="lg:hidden">
                <p class="mb-2 text-xs font-bold uppercase tracking-wide text-gray-400">Raccourcis</p>
                <div class="flex flex-wrap gap-2">
                    @foreach($pastillesPanneau as $pastille)
                        @php $active = $pastilleActive($pastille['cle'], $pastille['valeur']); @endphp
                        <a href="{{ $pastilleUrl($pastille['cle'], $pastille['valeur']) }}" data-raccourci-filtre
                           @if($active) aria-current="true" @endif
                           class="inline-flex min-h-11 shrink-0 items-center rounded-full border px-3.5 text-sm font-semibold transition
                                  {{ $active ? 'border-teal-600 bg-teal-600 text-white' : 'border-gray-200 bg-white text-gray-700 hover:border-teal-300' }}">
                            {{ $pastille['label'] }}
                        </a>
                    @endforeach
                </div>
            </div>

            {{-- Filtres principaux --}}
            <div class="flex flex-wrap gap-2">
                <select name="category" id="category_level1_select" class="{{ $pillSelect }}">
                    <option value="">Toutes catégories</option>
                    @foreach(\App\Support\Categories::niveau1() as $level1 => $categorie)
                        <option value="{{ $level1 }}" @selected($selectedCategory === $level1)>{{ $categorie['label'] }}</option>
                    @endforeach
                </select>

                <select name="listing_type" class="{{ $pillSelect }}">
                    <option value="">Tous types</option>
                    <option value="achat" @selected(request('listing_type') === 'achat')>🛍️ Achat / Vente</option>
                    <option value="negoce-prix" @selected(request('listing_type') === 'negoce-prix')>💬 Prix négociable</option>
                    <option value="don" @selected(request('listing_type') === 'don')>🎁 Don</option>
                    <option value="echange-produits" @selected(request('listing_type') === 'echange-produits')>🔄 Échange</option>
                    <option value="location-vetements" @selected(request('listing_type') === 'location-vetements')>👗 Location</option>
                </select>

                <select name="territoire" class="{{ $pillSelect }}">
                    <option value="" @selected(($selectedTerritoire ?? null) === '')>🌍 Tous les territoires</option>
                    <option value="La Réunion" @selected(($selectedTerritoire ?? request('territoire')) === 'La Réunion')>🇷🇪 La Réunion</option>
                    <option value="Guadeloupe" @selected(($selectedTerritoire ?? request('territoire')) === 'Guadeloupe')>🇬🇵 Guadeloupe</option>
                    <option value="Martinique" @selected(($selectedTerritoire ?? request('territoire')) === 'Martinique')>🇲🇶 Martinique</option>
                    <option value="Guyane" @selected(($selectedTerritoire ?? request('territoire')) === 'Guyane')>🇬🇫 Guyane</option>
                    <option value="Mayotte" @selected(($selectedTerritoire ?? request('territoire')) === 'Mayotte')>🇾🇹 Mayotte</option>
                </select>

                <select name="sort" class="{{ $pillSelect }}">
                    <option value="">Plus récents</option>
                    <option value="price_asc" @selected(request('sort') === 'price_asc')>Prix croissant</option>
                    <option value="price_desc" @selected(request('sort') === 'price_desc')>Prix décroissant</option>
                    <option value="oldest" @selected(request('sort') === 'oldest')>Plus anciens</option>
                </select>

                <label class="inline-flex min-h-11 shrink-0 cursor-pointer items-center gap-2 rounded-full border border-emerald-200 bg-emerald-50 px-4 text-sm font-semibold text-emerald-800">
                    <input type="checkbox" name="inter_iles" value="1" @checked(request()->boolean('inter_iles')) class="rounded text-emerald-600 focus:ring-emerald-500">
                    🌍 Inter-îles
                </label>
            </div>

            {{-- Facette PAIEMENT (choix multiple) : distincte du type d'annonce --}}
            @php $selPayments = (array) request('payment', []); @endphp
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <span class="text-xs font-bold uppercase tracking-wide text-gray-400">Paiement :</span>
                @foreach([
                    'cb' => '🔒 Carte sécurisée',
                    'cash' => '💵 Espèces / main propre',
                    'exchange' => '🔄 Échange',
                    'don' => '🎁 Don',
                ] as $pKey => $pLabel)
                    <label class="inline-flex min-h-11 shrink-0 cursor-pointer items-center gap-2 rounded-full border px-3.5 text-sm font-semibold transition
                                  {{ in_array($pKey, $selPayments, true) ? 'border-teal-600 bg-teal-600 text-white' : 'border-gray-200 bg-white text-gray-700 hover:border-teal-300' }}">
                        <input type="checkbox" name="payment[]" value="{{ $pKey }}" @checked(in_array($pKey, $selPayments, true)) class="hidden">
                        {{ $pLabel }}
                    </label>
                @endforeach
            </div>

            {{-- Filtres avancés (repliables) --}}
            <div>
                <p class="mb-1 text-xs font-bold uppercase tracking-wide text-gray-400">Détail</p>

                <div class="mt-3 flex flex-wrap gap-2">
                    {{-- Les sous-categories sont desormais accessibles par la
                         navigation visible plus haut (fil d'Ariane + pastilles) :
                         ces deux listes faisaient doublon et etaient introuvables. --}}

                    <select name="etat" class="{{ $pillSelect }}">
                        <option value="">État</option>
                        <option value="Neuf avec étiquette" @selected(request('etat') === 'Neuf avec étiquette')>Neuf avec étiquette</option>
                        <option value="Neuf sans étiquette" @selected(request('etat') === 'Neuf sans étiquette')>Neuf sans étiquette</option>
                        <option value="Très bon état" @selected(request('etat') === 'Très bon état')>Très bon état</option>
                        <option value="Bon état" @selected(request('etat') === 'Bon état')>Bon état</option>
                        <option value="Satisfaisant" @selected(request('etat') === 'Satisfaisant')>Satisfaisant</option>
                    </select>

                    <input name="taille" value="{{ request('taille') }}" type="text" placeholder="Taille" class="{{ $pillInput }} w-24">
                    <input name="min_price" value="{{ request('min_price') }}" type="number" placeholder="Min €" class="{{ $pillInput }} w-24">
                    <input name="max_price" value="{{ request('max_price') }}" type="number" placeholder="Max €" class="{{ $pillInput }} w-24">
                </div>
            </div>

                </div>

                <div class="swp-safe-bottom sticky bottom-0 mt-5 -mx-5 border-t border-gray-100 bg-white px-5 py-4 lg:hidden">
                    <button class="w-full rounded-xl bg-teal-600 px-5 py-3 text-sm font-bold text-white">
                        Voir les résultats
                    </button>
                </div>
            </div>

            {{-- Filtres actifs --}}
            @php
                // On aplatit les paramètres (certains sont des tableaux, ex. payment[])
                // pour ne jamais passer un tableau à une fonction attendant une chaîne.
                $paymentLabels = ['cb' => 'Carte sécurisée', 'cash' => 'Espèces / main propre', 'exchange' => 'Échange', 'don' => 'Don'];
                // Chaque filtre actif est une pastille qui se retire d'un toucher.
                $sortLabels = ['price_asc' => 'Prix croissant', 'price_desc' => 'Prix décroissant', 'oldest' => 'Plus anciens'];
                $sansFiltre = function (string $key, string $v): string {
                    $params = request()->query();
                    unset($params['page']);
                    if (is_array($params[$key] ?? null)) {
                        $params[$key] = array_values(array_diff($params[$key], [$v]));
                        if (empty($params[$key])) { unset($params[$key]); }
                    } else {
                        unset($params[$key]);
                    }
                    // Retirer une catégorie retire aussi ses sous-niveaux.
                    if ($key === 'category') { unset($params['category_level2'], $params['category_level3']); }
                    if ($key === 'category_level2') { unset($params['category_level3']); }

                    return route('search', $params);
                };
                $activeChips = [];
                foreach (request()->query() as $key => $value) {
                    if (in_array($key, ['page', 'q'], true)) { continue; }
                    foreach ((is_array($value) ? $value : [$value]) as $v) {
                        if (! is_string($v) || ! filled($v) || $v === '0') { continue; }
                        if ($key === 'inter_iles') { $label = 'Inter-îles'; }
                        elseif ($key === 'payment') { $label = $paymentLabels[$v] ?? $prettyCategory($v); }
                        elseif ($key === 'sort') { $label = $sortLabels[$v] ?? $prettyCategory($v); }
                        elseif ($key === 'max_price') { $label = 'Max ' . $v . ' €'; }
                        elseif ($key === 'min_price') { $label = 'Min ' . $v . ' €'; }
                        else { $label = $prettyCategory($v); }
                        $activeChips[] = ['label' => $label, 'url' => $sansFiltre($key, $v)];
                    }
                }
            @endphp
            @if(! empty($activeChips))
                <div class="flex flex-wrap items-center gap-2 pt-1 text-sm" data-filtres-actifs>
                    @foreach($activeChips as $chipActif)
                        <a href="{{ $chipActif['url'] }}" aria-label="Retirer le filtre {{ $chipActif['label'] }}"
                           class="inline-flex min-h-11 items-center gap-1.5 rounded-full bg-gray-100 pl-3.5 pr-3 font-medium text-gray-700 hover:bg-gray-200">
                            {{ $chipActif['label'] }} <span aria-hidden="true" class="text-gray-400">✕</span>
                        </a>
                    @endforeach
                    <a href="{{ route('search', array_filter(['q' => request('q')])) }}" class="inline-flex min-h-11 items-center px-2 font-semibold text-teal-700 hover:text-teal-900">Réinitialiser</a>
                </div>
            @endif
        </form>
    </div>
</section>

{{-- Copie de la rangee de categories, accrochee sous l'entete pendant le
     defilement (voir plus haut). Cachee tant que l'originale est visible. --}}
<div data-rangee-fixe hidden class="fixed inset-x-0 z-40 border-b border-gray-100 bg-white/95 shadow-sm backdrop-blur" style="top: var(--swp-entete, 64px)">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <nav aria-label="Catégories" class="-mx-4 flex gap-2 overflow-x-auto px-4 py-2 no-scrollbar sm:-mx-6 sm:px-6">
{!! $pastillesCategories !!}        </nav>
    </div>
</div>

<section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">

    @if(($localCount ?? 0) === 0 && ($selectedTerritoire ?? '') !== '' && $listings->total() > 0)
        <div class="mb-5 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            📍 Pas encore d'annonce autour de vous ({{ $selectedTerritoire }}) — mais découvrez ci-dessous les annonces des autres îles. Cliquez sur un article pour demander au vendeur d'activer la livraison.
        </div>
    @endif

    <div class="mb-5">
        <h1 class="text-xl font-bold text-gray-900">Articles</h1>
        <p class="mt-0.5 text-sm text-gray-500">{{ $listings->total() }} résultat{{ $listings->total() > 1 ? 's' : '' }}</p>
        @if(request()->boolean('photo') && filled(request('q')))
            <p class="mt-2 rounded-2xl bg-violet-50 px-4 py-2.5 text-sm text-violet-900">📷 Recherche à partir de ta photo : « <strong>{{ request('q') }}</strong> ». Pas tout à fait ça ? Modifie les mots dans la barre de recherche.</p>
        @endif
    </div>

    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-3 sm:gap-5" data-defilement-infini data-page-suivante="{{ $listings->nextPageUrl() }}">
        @forelse($listings as $listing)
            <a href="{{ route('listings.show', $listing) }}" class="group block">
                <div class="relative aspect-[4/5] overflow-hidden rounded-2xl bg-gray-100">
                    @if($listing->images->first())
                        <img loading="lazy" decoding="async" src="{{ \App\Support\Vignette::url($listing->images->first()->url) }}" alt="{{ $listing->title }}"
                             class="h-full w-full object-cover transition duration-500 group-hover:scale-105">
                    @else
                        <div class="grid h-full w-full place-items-center text-5xl text-gray-300" aria-hidden="true">📦</div>
                    @endif

                    @include('partials.favorite-heart', ['listing' => $listing])

                    @if($listing->listing_type === 'don')
                        <span class="absolute left-2 top-2 rounded-full bg-green-600 px-2 py-1 text-[11px] font-semibold text-white">🎁 Don</span>
                    @elseif($listing->listing_type === 'echange-produits')
                        <span class="absolute left-2 top-2 rounded-full bg-blue-600 px-2 py-1 text-[11px] font-semibold text-white">🔄 Échange</span>
                    @elseif($listing->isOnlinePayable())
                        <span class="absolute left-2 top-2 rounded-full bg-teal-700 px-2 py-1 text-[11px] font-semibold text-white">🔒 Protégé</span>
                    @endif

                    @php
                        $buyerT = $selectedTerritoire ?? null;
                        $cardAlsoT = is_array($listing->also_territoires ?? null) ? $listing->also_territoires : [];
                        $cardShippable = $listing->isOnlinePayable() && ($listing->allows_colissimo ?? false);
                        $cardLocal = $buyerT && ($listing->territoire === $buyerT || in_array($buyerT, $cardAlsoT));
                        $cardNeedsColissimo = $buyerT && ! $cardLocal && ! $cardShippable;
                    @endphp
                    @if($cardNeedsColissimo && $listing->status !== 'sold')
                        <span class="absolute inset-x-2 bottom-2 flex flex-col items-center gap-1">
                            <span class="w-full rounded-lg bg-amber-500/95 px-2 py-1 text-center text-[11px] font-semibold text-white">
                                📍 {{ $listing->territoire }} : demander la livraison
                            </span>
                            <span class="inline-flex items-center rounded bg-gray-900/75 px-1.5 py-0.5 text-[10px] font-medium text-white/90">
                                🚫 livraison désactivée
                            </span>
                        </span>
                    @elseif($cardShippable && $listing->status !== 'sold')
                        <span class="absolute inset-x-2 bottom-2 rounded-lg bg-emerald-600/95 px-2 py-1 text-center text-[11px] font-semibold text-white">
                            📦 Expédiable Colissimo
                        </span>
                    @endif
                </div>

                <div class="pt-2">
                    <p class="line-clamp-1 text-sm font-medium text-gray-900">{{ $listing->title }}</p>
                    @if($listing->user)
                        <p class="mt-0.5 line-clamp-1 text-xs text-gray-500">{{ $listing->user->name }}</p>
                    @endif
                    @if($listing->territoire)
                        <p class="mt-0.5 line-clamp-1 text-xs text-gray-400">📍 {{ $listing->territoire }}</p>
                    @endif
                    <p class="mt-0.5 line-clamp-1 text-xs text-gray-400">
                        {{ $listing->resumeCaracteristiques() }}
                    </p>
                    <p class="mt-1 text-sm font-bold text-gray-900">
                        @if($listing->price > 0)
                            {{ number_format($listing->price, 0, ',', ' ') }} €
                        @else
                            <span class="text-green-600">Gratuit</span>
                        @endif
                    </p>
                </div>
            </a>
        @empty
            <div class="col-span-full rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center">
                <div class="text-5xl" aria-hidden="true">🔍</div>
                <h3 class="mt-3 text-lg font-bold text-gray-900">Aucune annonce trouvée</h3>
                <p class="mt-1 text-gray-500">Essaie un autre mot-clé ou enlève certains filtres.</p>

                {{-- Point 17b : « préviens-moi » quand le terme cherché est publié. --}}
                @if(session('alert_saved'))
                    <div class="mx-auto mt-6 max-w-md rounded-xl bg-teal-50 border border-teal-200 p-4 text-left">
                        <p class="text-sm font-semibold text-teal-800">✅ C'est noté !</p>
                        <p class="mt-1 text-sm text-teal-700">
                            On te préviendra dès qu'une annonce « {{ session('alert_saved') }} » sera publiée
                            @if($selectedTerritoire ?? false) à {{ $selectedTerritoire }} @endif.
                        </p>
                    </div>
                @elseif(!empty($noResultTerm))
                    <div class="mx-auto mt-6 max-w-md rounded-2xl bg-gray-50 border border-gray-200 p-5 text-left">
                        <p class="text-sm font-semibold text-gray-900">
                            🔔 Préviens-moi quand « {{ $noResultTerm }} » arrive
                        </p>
                        <p class="mt-1 text-xs text-gray-500">
                            Laisse ton e-mail : on t'écrit dès qu'une annonce correspondante est publiée. Pas de spam.
                        </p>
                        <form method="POST" action="{{ route('search.alert.store') }}" class="mt-3">
                            @csrf
                            <input type="hidden" name="term" value="{{ $noResultTerm }}">
                            <input type="hidden" name="territoire" value="{{ $selectedTerritoire ?? '' }}">
                            <div class="flex flex-col gap-2 sm:flex-row">
                                <input
                                    type="email"
                                    name="email"
                                    required
                                    value="{{ old('email', optional(auth()->user())->email) }}"
                                    placeholder="ton@email.com"
                                    class="w-full rounded-xl border @error('email') border-red-400 @else border-gray-300 @enderror px-4 py-2.5 text-sm focus:border-teal-500 focus:ring-teal-500"
                                >
                                <button type="submit" class="shrink-0 rounded-xl bg-teal-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-teal-700">
                                    Me prévenir
                                </button>
                            </div>
                            @error('email')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </form>
                    </div>
                @endif

                <a href="{{ route('search', ['territoire' => '']) }}" class="mt-6 inline-flex rounded-xl bg-white border border-gray-300 px-5 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">Voir toutes les annonces</a>
            </div>
        @endforelse
    </div>

    @if($listings->hasPages())
        <div class="mt-10" data-pagination>{{ $listings->links() }}</div>
    @endif
</section>

<script>
// Rangee de categories accrochee sous l'entete : la copie apparait quand
// l'originale passe sous l'entete, et disparait quand on remonte.
(function () {
    var originale = document.querySelector('[data-rangee-categories]');
    var copie = document.querySelector('[data-rangee-fixe]');
    if (!originale || !copie) return;

    var defilante = copie.querySelector('nav');
    var prevu = false;

    function hauteurEntete() {
        return parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--swp-entete')) || 64;
    }

    function mettreAJour() {
        prevu = false;
        var cachee = originale.getBoundingClientRect().bottom <= hauteurEntete();
        if (cachee && copie.hidden) {
            copie.hidden = false;
            // Même position horizontale que la rangée qu'on vient de quitter.
            defilante.scrollLeft = originale.scrollLeft;
        } else if (!cachee && !copie.hidden) {
            copie.hidden = true;
        }
    }

    function surveiller() {
        if (prevu) return;
        prevu = true;
        window.requestAnimationFrame(mettreAJour);
    }

    var options = { passive: true, signal: window.swpPage() };
    window.addEventListener('scroll', surveiller, options);
    window.addEventListener('resize', surveiller, options);
    mettreAJour();
})();
</script>

<script>
// « var » et non « const » : sans rechargement de page, ce script est
// réexécuté à chaque visite de la recherche, et redéclarer une « const »
// globale est une erreur qui bloquait tout le script.
var categoryTree = @json($categoryTree);

function prettyCategory(value) {
    if (!value) return '';
    return String(value).replaceAll('-', ' ').replace(/\b\w/g, c => c.toUpperCase());
}

function rebuildCategoryOptions() {
    const level1 = document.getElementById('category_level1_select');
    const level2 = document.getElementById('category_level2_select');
    const level3 = document.getElementById('category_level3_select');
    if (!level1 || !level2 || !level3) return;

    const selectedLevel1 = level1.value;
    const previousLevel2 = level2.value;
    const previousLevel3 = level3.value;

    level2.innerHTML = '<option value="">Sous-catégorie</option>';
    level3.innerHTML = '<option value="">Type précis</option>';

    Object.entries(categoryTree).forEach(([level1Key, level2Items]) => {
        if (selectedLevel1 && level1Key !== selectedLevel1) return;
        Object.entries(level2Items).forEach(([level2Key, level3Items]) => {
            const option = document.createElement('option');
            option.value = level2Key;
            option.textContent = selectedLevel1
                ? prettyCategory(level2Key)
                : prettyCategory(level1Key) + ' — ' + prettyCategory(level2Key);
            if (previousLevel2 === level2Key) option.selected = true;
            level2.appendChild(option);
        });
    });

    rebuildLevel3Options(previousLevel3);
}

function rebuildLevel3Options(previousLevel3 = '') {
    const level1 = document.getElementById('category_level1_select');
    const level2 = document.getElementById('category_level2_select');
    const level3 = document.getElementById('category_level3_select');
    if (!level1 || !level2 || !level3) return;

    const selectedLevel1 = level1.value;
    const selectedLevel2 = level2.value;

    level3.innerHTML = '<option value="">Type précis</option>';

    Object.entries(categoryTree).forEach(([level1Key, level2Items]) => {
        if (selectedLevel1 && level1Key !== selectedLevel1) return;
        Object.entries(level2Items).forEach(([level2Key, level3Items]) => {
            if (selectedLevel2 && level2Key !== selectedLevel2) return;
            level3Items.forEach(level3Key => {
                const option = document.createElement('option');
                option.value = level3Key;
                if (selectedLevel2) {
                    option.textContent = prettyCategory(level3Key);
                } else if (selectedLevel1) {
                    option.textContent = prettyCategory(level2Key) + ' — ' + prettyCategory(level3Key);
                } else {
                    option.textContent = prettyCategory(level1Key) + ' — ' + prettyCategory(level2Key) + ' — ' + prettyCategory(level3Key);
                }
                if (previousLevel3 === level3Key) option.selected = true;
                level3.appendChild(option);
            });
        });
    });
}

document.addEventListener('DOMContentLoaded', () => {
    rebuildCategoryOptions();
});

// Les listes de sous-categories ont ete remplacees par la navigation visible
// (fil d'Ariane + pastilles) : ces fonctions doivent donc tolerer leur absence.
// requestSubmit() déclenche l'envoi « normal » du formulaire, que Turbo
// intercepte pour ne pas recharger la page ; submit() le contournait.
function envoyer(form) {
    if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
    } else {
        form.submit();
    }
}

function resetSubCategoriesAndSubmit() {
    const level1 = document.getElementById('category_level1_select');
    const level2 = document.getElementById('category_level2_select');
    const level3 = document.getElementById('category_level3_select');

    if (level2) { level2.value = ''; }
    if (level3) { level3.value = ''; }
    rebuildCategoryOptions();

    if (level1) { envoyer(level1.form); }
}

function resetLevel3AndSubmit() {
    const level2 = document.getElementById('category_level2_select');
    const level3 = document.getElementById('category_level3_select');

    if (level3) { level3.value = ''; }
    rebuildLevel3Options();

    if (level2) { envoyer(level2.form); }
}
</script>

{{-- PANNEAU DE FILTRES.
     Sur telephone il s'ouvre par-dessus la page : on regle ce qu'on veut, puis
     « Voir les resultats » envoie le formulaire une seule fois. Sur ordinateur
     le panneau est toujours visible, et chaque changement relance la recherche
     tout de suite, comme avant. --}}
<script>
(function () {
    const panneau = document.querySelector('[data-filtres-panneau]');
    const ouvrir  = document.querySelector('[data-filtres-ouvrir]');
    const fermer  = document.querySelector('[data-filtres-fermer]');
    if (! panneau) { return; }

    const grandEcran = () => window.matchMedia('(min-width: 1024px)').matches;

    const fond = document.querySelector('[data-filtres-fond]');

    function ouvre() {
        panneau.classList.remove('hidden');
        panneau.style.transform = '';
        if (! grandEcran()) {
            panneau.classList.remove('swp-feuille-monte');
            void panneau.offsetWidth;
            panneau.classList.add('swp-feuille-monte');
            if (fond) { fond.classList.remove('hidden'); }
        }
        document.body.style.overflow = 'hidden';
        if (ouvrir) { ouvrir.setAttribute('aria-expanded', 'true'); }
        const premier = panneau.querySelector('select, input:not([type=hidden]):not(.hidden), button');
        if (premier) { premier.focus({ preventScroll: true }); }
    }

    function ferme() {
        // Sur grand ecran le panneau fait partie de la page : on ne le cache pas.
        if (! grandEcran()) { panneau.classList.add('hidden'); }
        if (fond) { fond.classList.add('hidden'); }
        panneau.style.transform = '';
        document.body.style.overflow = '';
        if (ouvrir) { ouvrir.setAttribute('aria-expanded', 'false'); }
        if (ouvrir) { ouvrir.focus({ preventScroll: true }); }
    }

    if (ouvrir) { ouvrir.addEventListener('click', ouvre); }
    if (fermer) { fermer.addEventListener('click', ferme); }
    if (fond) { fond.addEventListener('click', ferme); }

    // Glisser la feuille vers le bas (depuis le haut) pour la fermer.
    let departY = null;
    let descente = 0;
    panneau.addEventListener('touchstart', (e) => {
        departY = (grandEcran() || panneau.scrollTop > 0) ? null : e.touches[0].clientY;
        descente = 0;
    }, { passive: true });
    panneau.addEventListener('touchmove', (e) => {
        if (departY === null) { return; }
        descente = Math.max(0, e.touches[0].clientY - departY);
        if (descente > 0 && panneau.scrollTop <= 0) {
            panneau.style.transition = 'none';
            panneau.style.transform = 'translateY(' + descente + 'px)';
        }
    }, { passive: true });
    panneau.addEventListener('touchend', () => {
        if (departY === null) { return; }
        departY = null;
        panneau.style.transition = 'transform .22s ease';
        if (descente > 110) {
            panneau.style.transform = 'translateY(100%)';
            setTimeout(() => { panneau.style.transition = ''; ferme(); }, 200);
        } else {
            panneau.style.transform = '';
            setTimeout(() => { panneau.style.transition = ''; }, 230);
        }
    }, { passive: true });

    // swpPage() : retirés au changement de page (voir le socle, layouts/app).
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && ! panneau.classList.contains('hidden') && ! grandEcran()) {
            ferme();
        }
    }, { signal: window.swpPage() });

    // Si on passe d'un telephone a un ecran large (rotation, fenetre
    // redimensionnee), le panneau doit redevenir une colonne normale.
    window.addEventListener('resize', () => {
        if (grandEcran()) {
            panneau.classList.remove('hidden');
            document.body.style.overflow = '';
        } else if (ouvrir && ouvrir.getAttribute('aria-expanded') !== 'true') {
            panneau.classList.add('hidden');
        }
    }, { signal: window.swpPage() });

    // Sur ordinateur, on garde l'envoi automatique : le panneau est ouvert en
    // permanence, il n'y a donc pas de bouton « Voir les resultats ».
    // Les pastilles « Paiement » cachent leur case a cocher : sans retour visuel,
    // sur telephone on ne voit pas ce qu'on vient de choisir.
    const PASTILLE_ON  = ['border-teal-600', 'bg-teal-600', 'text-white'];
    const PASTILLE_OFF = ['border-gray-200', 'bg-white', 'text-gray-700', 'hover:border-teal-300'];

    panneau.querySelectorAll('input[name="payment[]"]').forEach((case_) => {
        case_.addEventListener('change', () => {
            const pastille = case_.closest('label');
            if (! pastille) { return; }
            pastille.classList.remove(...(case_.checked ? PASTILLE_OFF : PASTILLE_ON));
            pastille.classList.add(...(case_.checked ? PASTILLE_ON : PASTILLE_OFF));
        });
    });

    panneau.querySelectorAll('select, input[type=checkbox]').forEach((champ) => {
        champ.addEventListener('change', () => {
            if (! grandEcran()) { return; }
            if (champ.id === 'category_level1_select') {
                resetSubCategoriesAndSubmit();
                return;
            }
            envoyer(champ.form);
        });
    });
})();
</script>
@endsection
