@extends('layouts.app')

@section('title', $listing->title . ($listing->territoire ? ' — ' . $listing->territoire : '') . ' | Swap\'Îles')
@php
    $seoPrice = $listing->price > 0 ? number_format($listing->price, 0, ',', ' ') . ' €' : 'Gratuit';
    $seoDesc = trim(($listing->marque ? $listing->marque . ' — ' : '') . $seoPrice . '. ' . \Illuminate\Support\Str::limit(strip_tags($listing->description), 130));
@endphp
@section('meta_description', \Illuminate\Support\Str::limit($seoDesc, 155))
@section('og_type', 'product')
@if($listing->images->first())
    {{-- Photo principale demandée en priorité, avant même la lecture du corps de page. --}}
    @push('head')
        <link rel="preload" as="image" href="{{ $listing->images->sortBy('order')->first()->url }}" fetchpriority="high">
    @endpush
    @section('og_image', \Illuminate\Support\Str::startsWith($listing->images->first()->url, 'http') ? $listing->images->first()->url : url($listing->images->first()->url))
@endif

@php
    // Disponibilité et état au format Schema.org pour les rich results Google
    $schemaAvailability = $listing->status === 'sold'
        ? 'https://schema.org/SoldOut'
        : 'https://schema.org/InStock';
    $schemaCondition = in_array($listing->etat, ['Neuf avec étiquette', 'Neuf sans étiquette'], true)
        ? 'https://schema.org/NewCondition'
        : 'https://schema.org/UsedCondition';

    $schemaImages = $listing->images
        ->map(fn ($img) => \Illuminate\Support\Str::startsWith($img->url, 'http') ? $img->url : url($img->url))
        ->values()->all();

    $productSchema = array_filter([
        '@type' => 'Product',
        'name' => $listing->title,
        'description' => \Illuminate\Support\Str::limit(strip_tags($listing->description), 500) ?: $listing->title,
        'image' => $schemaImages ?: [asset('images/logo.png')],
        'sku' => 'SWP-' . $listing->id,
        'category' => trim(collect([$listing->category_level1, $listing->category_level2, $listing->category_level3])->filter()->implode(' > ')) ?: null,
        'brand' => $listing->marque ? ['@type' => 'Brand', 'name' => $listing->marque] : null,
        'color' => is_array($listing->couleurs) ? implode(', ', $listing->couleurs) : ($listing->couleurs ?: null),
        'itemCondition' => $schemaCondition,
    ]);

    if ($listing->price > 0) {
        $productSchema['offers'] = array_filter([
            '@type' => 'Offer',
            'url' => route('listings.show', $listing),
            'priceCurrency' => $listing->currency ?: 'EUR',
            'price' => number_format((float) $listing->price, 2, '.', ''),
            'availability' => $schemaAvailability,
            'itemCondition' => $schemaCondition,
            'seller' => $listing->user ? ['@type' => 'Person', 'name' => $listing->user->name] : null,
        ]);
    }

    $breadcrumbItems = collect([
        ['name' => 'Accueil', 'item' => url('/')],
        // Lien vers la CATÉGORIE (et non une recherche de texte « femme »,
        // qui ne trouvait rien : Google suivait ce lien).
        $listing->category_level1 ? [
            'name' => \App\Support\Categories::label($listing->category_level1) ?? $listing->category_level1,
            'item' => route('search', ['category' => \App\Support\Categories::niveau1DepuisTexte($listing->category_level1) ?? $listing->category_level1]),
        ] : null,
        ['name' => $listing->title, 'item' => route('listings.show', $listing)],
    ])->filter()->values();

    $breadcrumbSchema = [
        '@type' => 'BreadcrumbList',
        'itemListElement' => $breadcrumbItems->map(fn ($crumb, $i) => [
            '@type' => 'ListItem',
            'position' => $i + 1,
            'name' => $crumb['name'],
            'item' => $crumb['item'],
        ])->all(),
    ];
@endphp

@push('structured_data')
<script type="application/ld+json">
{!! json_encode(['@context' => 'https://schema.org'] + $productSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
</script>
<script type="application/ld+json">
{!! json_encode(['@context' => 'https://schema.org'] + $breadcrumbSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
</script>
@endpush

@section('content')

<script>
    if (window.SWP && window.SWP.loaded) {
        window.SWP.track('ViewContent', {
            content_name: @json($listing->title),
            content_ids: [@json($listing->id)],
            content_type: 'product',
            value: {{ (float) $listing->price }},
            currency: 'EUR'
        });
    }
</script>

@php
    $images = $listing->images ?? collect();
    $mainImage = $images->first();

    $annoncePro = \App\Support\ComptePro::annonceDePro($listing);
    $protectionFee = ($listing->requires_online_payment ?? false)
        ? \App\Support\OrderPricing::fromEuros($listing->price)->protectionEuros()
        : 0;

    $protectedTotal = $listing->price + $protectionFee;

    $sellerOtherListings = $listing->user
        ? $listing->user->listings()
            ->with('images')
            ->where('status', 'published')
            ->where('id', '!=', $listing->id)
            ->latest()
            ->limit(4)
            ->get()
        : collect();

    $similarListings = \App\Models\Listing::query()
        ->with(['images', 'user'])
        ->where('status', 'published')
        ->where('id', '!=', $listing->id)
        ->where('territoire', $listing->territoire)
        ->where(function ($q) use ($listing) {
            $q->where('category_level3', $listing->category_level3)
              ->orWhere('category_level2', $listing->category_level2)
              ->orWhere('category_level1', $listing->category_level1);
        })
        ->orderByRaw(
            "CASE
                WHEN title LIKE ? THEN 0
                WHEN category_level3 = ? THEN 1
                WHEN category_level2 = ? THEN 2
                WHEN category_level1 = ? THEN 3
                ELSE 4
            END",
            ['%' . strtok($listing->title, ' ') . '%', $listing->category_level3, $listing->category_level2, $listing->category_level1]
        )
        ->latest()
        ->limit(8)
        ->get();
@endphp

{{-- Barre de navigation --}}
<section data-barre-retour class="bg-white border-b border-gray-100">
    {{-- Cibles d'au moins 44 px de haut (doigt), sans grossir la bande. --}}
    <div class="max-w-6xl mx-auto px-2 sm:px-4 lg:px-6 py-0.5 flex items-center justify-between gap-3">
        <a href="{{ url()->previous() }}"
           onclick="if (window.history.length > 1) { event.preventDefault(); window.history.back(); }"
           class="inline-flex min-h-11 items-center rounded-lg px-2 text-sm font-semibold text-gray-500 hover:text-teal-700">← Retour</a>
        @if($listing->territoire)
            <a href="{{ route('search', ['territoire' => $listing->territoire]) }}" class="inline-flex min-h-11 items-center rounded-lg px-2 text-sm font-semibold text-teal-700 hover:text-teal-900">
                Annonces à {{ $listing->territoire }} →
            </a>
        @endif
    </div>
</section>

{{-- Retour flottant (mobile) : quand « ← Retour » sort de l'écran, une flèche ronde
     reste sous l'en-tête, en haut à gauche, pour revenir sans remonter la page. --}}
<a href="{{ url()->previous() }}" data-retour-flottant aria-label="Retour" tabindex="-1"
   onclick="if (window.history.length > 1) { event.preventDefault(); window.history.back(); }"
   class="lg:hidden fixed left-3 z-40 grid h-11 w-11 place-items-center rounded-full bg-white/90 text-gray-900 shadow-lg shadow-black/15 ring-1 ring-black/5 backdrop-blur-md transition duration-200 opacity-0 -translate-x-3 pointer-events-none"
   style="top:72px">
    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
</a>
<script>
    (function () {
        var bouton = document.querySelector('[data-retour-flottant]');
        var barre = document.querySelector('[data-barre-retour]');
        if (!bouton || !barre || !('IntersectionObserver' in window)) return;
        var entete = document.querySelector('[data-entete]');
        var placer = function () {
            var bas = entete ? Math.max(0, entete.getBoundingClientRect().bottom) : 0;
            bouton.style.top = (bas + 10) + 'px';
        };
        var obs = new IntersectionObserver(function (entrees) {
            var cache = entrees[0].isIntersecting;
            placer();
            bouton.classList.toggle('opacity-0', cache);
            bouton.classList.toggle('-translate-x-3', cache);
            bouton.classList.toggle('pointer-events-none', cache);
            bouton.tabIndex = cache ? -1 : 0;
        }, { rootMargin: '-' + (entete ? entete.offsetHeight : 0) + 'px 0px 0px 0px' });
        obs.observe(barre);
        var page = window.swpPage ? window.swpPage() : null;
        window.addEventListener('scroll', placer, { passive: true, signal: page || undefined });
        document.addEventListener('turbo:before-render', function () { obs.disconnect(); }, { once: true });
    })();
</script>

<section class="bg-gray-50 min-h-screen">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8">

        @if(session('status'))
            <div class="mb-6 rounded-2xl bg-teal-50 text-teal-800 p-4 text-sm font-medium">
                {{ session('status') }}
            </div>
        @endif

        @if($listing->status === \App\Support\ExclusiviteLive::STATUT)
            <div class="mb-6 flex flex-col gap-3 rounded-2xl border border-fuchsia-200 bg-fuchsia-50 p-4 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-fuchsia-900"><strong>🎬 Exclusivité live :</strong> vous seul voyez cet article. Il apparaîtra quand vous le dévoilerez en direct.</p>
                <a href="{{ route('live.create', ['ajoute' => $listing->id]) }}" class="whitespace-nowrap rounded-xl bg-fuchsia-600 px-4 py-2 text-center text-sm font-bold text-white hover:bg-fuchsia-700">Préparer un live</a>
            </div>
        @endif

        @if(session('report_sent'))
            <div class="mb-6 rounded-2xl border border-emerald-100 bg-emerald-50 p-4 text-sm font-medium text-emerald-800">
                ✅ Merci, votre signalement a bien été transmis à notre équipe.
            </div>
        @endif
        @if(session('error'))
            <div class="mb-6 rounded-2xl border border-red-100 bg-red-50 p-4 text-sm font-medium text-red-700">
                {{ session('error') }}
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8">

            {{-- GALERIE (gauche desktop / 1er mobile) --}}
            <div class="order-1 lg:col-span-7 space-y-3">
                <div class="relative rounded-2xl border border-gray-100 bg-white shadow-sm overflow-hidden"
                     @if($mainImage)
                         data-fiche-photos data-nb-photos="{{ $images->count() }}"
                         @auth data-favori-url="{{ route('account.favorites.toggle', $listing) }}" @else data-connexion-url="{{ route('login') }}" @endauth
                     @endif>
                    @if($mainImage)
                        {{-- Carrousel : la photo suit le doigt (défilement natif aimanté).
                             Toucher : plein écran. Double toucher : favori ❤️ (public/js/fiche-photos.js).
                             touch-action pan-x pan-y : défilement horizontal ET vertical natifs, sans zoom de la page. --}}
                        {{-- Photo instantanée : la vignette 480 px (déjà chargée par la carte
                             de la liste) est peinte en fond de chaque photo, puis l'originale
                             se dessine par-dessus. data-sans-revele : le fondu global des
                             photos (micro-interactions.js) ne doit pas masquer l'image pendant
                             son téléchargement. La visionneuse garde les originales. --}}
                        <div data-carrousel data-sans-revele class="no-scrollbar flex snap-x snap-mandatory overflow-x-auto overscroll-x-contain bg-white select-none"
                             style="touch-action:pan-x pan-y;-webkit-tap-highlight-color:transparent">
                            @foreach($images->values() as $i => $image)
                                @php $vignetteFond = \App\Support\Vignette::url($image->url); @endphp
                                <img @if($i === 0) id="main-listing-image" loading="eager" fetchpriority="high" @else loading="lazy" @endif decoding="{{ $i === 0 ? 'sync' : 'async' }}"
                                     src="{{ $image->url }}" data-gallery-main data-index="{{ $i }}"
                                     @if($vignetteFond && $vignetteFond !== $image->url) style="background:url('{{ $vignetteFond }}') center / contain no-repeat" @endif
                                     alt="{{ $listing->title }}{{ $listing->marque ? ' — ' . $listing->marque : '' }}{{ $listing->territoire ? ' — ' . $listing->territoire : '' }}{{ $i > 0 ? ' — photo ' . ($i + 1) : '' }}"
                                     class="aspect-[4/5] w-full shrink-0 snap-center snap-always object-contain cursor-zoom-in sm:aspect-square lg:max-h-[720px]">
                            @endforeach
                        </div>
                        @if($images->count() > 1)
                            <div class="pointer-events-none absolute inset-x-0 bottom-3 flex justify-center gap-1.5" aria-hidden="true">
                                @foreach($images->values() as $i => $image)
                                    <span data-point class="h-1.5 rounded-full shadow transition-all duration-300 {{ $i === 0 ? 'w-4 bg-teal-600' : 'w-1.5 bg-white/90 ring-1 ring-black/10' }}"></span>
                                @endforeach
                            </div>
                            <span data-compteur class="pointer-events-none absolute right-3 top-3 rounded-full bg-black/55 px-2.5 py-1 text-xs font-bold text-white">1 / {{ $images->count() }}</span>
                        @endif
                    @else
                        <div class="aspect-[4/5] flex items-center justify-center text-7xl text-gray-300" aria-hidden="true">📦</div>
                    @endif
                </div>

                @if($images->count() > 1)
                    <div class="flex gap-2.5 overflow-x-auto pb-1 no-scrollbar">
                        @foreach($images as $image)
                            <button type="button"
                                    class="listing-thumb shrink-0 w-20 h-20 sm:w-24 sm:h-24 overflow-hidden rounded-xl border border-gray-200 bg-white transition hover:border-teal-500"
                                    data-src="{{ $image->url }}" aria-label="Voir la photo">
                                <img loading="lazy" decoding="async" src="{{ \App\Support\Vignette::url($image->url) }}" alt="{{ $listing->title }}" class="h-full w-full object-cover">
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- ENCADRÉ D'ACHAT (droite desktop sticky / 2e mobile) --}}
            <aside class="order-2 lg:col-span-5 lg:row-span-2">
                <div class="lg:sticky lg:top-24 space-y-4">

                    <div class="rounded-2xl border border-gray-100 bg-white p-5 sm:p-6 shadow-sm">
                        @if($listing->status === 'sold')
                            <span class="mb-3 inline-flex items-center gap-1.5 rounded-full bg-red-100 px-3 py-1 text-sm font-semibold text-red-700">🔴 Vendu</span>
                        @endif

                        <div class="flex items-start justify-between gap-3">
                            <h1 class="text-2xl font-bold leading-tight text-gray-900">{{ $listing->title }}</h1>

                            @auth
                                <button type="button" id="favorite-toggle"
                                        data-url="{{ route('account.favorites.toggle', $listing) }}"
                                        data-favorited="{{ auth()->user()->favorites()->where('listing_id', $listing->id)->exists() ? '1' : '0' }}"
                                        aria-label="Ajouter aux favoris"
                                        aria-pressed="{{ auth()->user()->favorites()->where('listing_id', $listing->id)->exists() ? 'true' : 'false' }}"
                                        class="grid h-11 w-11 shrink-0 place-items-center rounded-full border border-gray-200 text-xl shadow-sm transition hover:bg-gray-50 active:scale-90">
                                    {{ auth()->user()->favorites()->where('listing_id', $listing->id)->exists() ? '❤️' : '🤍' }}
                                </button>
                            @else
                                <a href="{{ route('login') }}" aria-label="Ajouter aux favoris"
                                   class="grid h-11 w-11 shrink-0 place-items-center rounded-full border border-gray-200 text-xl shadow-sm hover:bg-gray-50">🤍</a>
                            @endauth
                        </div>

                        {{-- Méta (allégé) --}}
                        <div class="mt-3 flex flex-wrap gap-2 text-xs font-medium">
                            @if($listing->territoire)
                                <span class="rounded-full bg-teal-50 px-2.5 py-1 text-teal-700">📍 {{ $listing->territoire }}</span>
                            @endif
                            <span class="rounded-full bg-gray-100 px-2.5 py-1 text-gray-600">
                                👀 {{ number_format((int) $listing->views_count, 0, ',', ' ') }} vue{{ (int) $listing->views_count > 1 ? 's' : '' }}
                            </span>
                            <span id="favorite-count-badge" class="rounded-full bg-rose-50 px-2.5 py-1 text-rose-600">
                                ❤️ <span id="favorite-count">{{ number_format((int) ($listing->favorited_by_count ?? 0), 0, ',', ' ') }}</span> favori<span id="favorite-plural">{{ (int) ($listing->favorited_by_count ?? 0) > 1 ? 's' : '' }}</span>
                            </span>
                            <span class="rounded-full bg-gray-100 px-2.5 py-1 text-gray-500">📅 {{ $listing->created_at->diffForHumans() }}</span>
                        </div>

                        {{-- Prix --}}
                        <div class="mt-5 rounded-xl bg-gray-50 border border-gray-100 p-4">
                            <p class="text-sm font-medium text-gray-500">Prix</p>
                            <p class="mt-0.5 text-3xl font-bold text-gray-900">
                                {{ $listing->price > 0 ? number_format($listing->price, 0, ',', ' ') . ' €' : 'Gratuit' }}
                            </p>

                            @if(($listing->requires_online_payment ?? false) && $annoncePro)
                                {{-- Pro : prix TTC + protection acheteur, comme partout. --}}
                                <div class="mt-3 space-y-0.5">
                                    <span class="block text-lg font-bold text-teal-700">{{ number_format($protectedTotal, 2, ',', ' ') }} € payés, protégés 🛡️</span>
                                    <span class="block text-xs text-gray-600">🏬 Prix TTC {{ number_format($listing->price, 2, ',', ' ') }} € + {{ number_format($protectionFee, 2, ',', ' ') }} € de protection acheteur</span>
                                    @if(\App\Support\ComptePro::retraitBoutique($listing->user))
                                        <span class="block text-xs font-semibold text-emerald-700">Retrait gratuit en boutique</span>
                                    @endif
                                    @if(\App\Support\ComptePro::livraison($listing->user))
                                        @php $plp = \App\Support\ComptePro::prixLivraison($listing->user); @endphp
                                        <span class="block text-xs text-gray-500">🚚 Livraison par la boutique : {{ $plp > 0 ? number_format($plp, 2, ',', ' ') . ' €' : 'offerte' }}</span>
                                    @endif
                                </div>
                            @elseif($listing->requires_online_payment ?? false)
                                @php
                                    $canHandDeliv = $listing->allows_hand_delivery ?? $listing->pickup_enabled ?? true;
                                    $canColisDeliv = $listing->allows_colissimo ?? false;
                                @endphp
                                <button type="button" class="prix-protege mt-3 block w-full text-left"
                                        data-title="{{ e($listing->title) }}"
                                        data-price="{{ number_format($listing->price, 2, ',', ' ') }}"
                                        data-fee="{{ number_format($protectionFee, 2, ',', ' ') }}"
                                        data-total="{{ number_format($protectedTotal, 2, ',', ' ') }}">
                                    <span class="block text-lg font-bold text-teal-700">{{ number_format($protectedTotal, 2, ',', ' ') }} € payés, protégés 🛡️</span>
                                    <span class="mt-0.5 block text-xs text-gray-600">
                                        {{ number_format($listing->price, 2, ',', ' ') }} € article + {{ number_format($protectionFee, 2, ',', ' ') }} € de protection acheteur
                                    </span>
                                    @if($canHandDeliv)
                                        <span class="mt-1 block text-xs font-semibold text-emerald-700">🤝 Remise en main propre : livraison gratuite</span>
                                    @endif
                                    @if($canColisDeliv)
                                        <span class="mt-0.5 block text-xs text-gray-500">📦 Colissimo : frais de port réels en plus (calculés au paiement)</span>
                                    @endif
                                </button>
                            @endif
                        </div>

                        {{-- Caractéristiques --}}
                        @if($listing->marque || $listing->taille || $listing->etat || $listing->category_level3)
                            <div class="mt-4 grid grid-cols-2 gap-2.5 text-sm">
                                @if($listing->marque)
                                    <div class="rounded-xl border border-gray-100 p-3"><p class="text-gray-500">{{ $listing->libelleMarque() }}</p><p class="font-semibold text-gray-900">{{ $listing->marque }}</p></div>
                                @endif
                                @if($listing->taille)
                                    <div class="rounded-xl border border-gray-100 p-3"><p class="text-gray-500">{{ $listing->libelleTaille() }}</p><p class="font-semibold text-gray-900">{{ $listing->tailleAffichee() }}</p></div>
                                @endif
                                @if($listing->etat)
                                    <div class="rounded-xl border border-gray-100 p-3"><p class="text-gray-500">État</p><p class="font-semibold text-gray-900">{{ $listing->etatAffiche() }}</p></div>
                                @endif
                                @if($listing->category_level3)
                                    <div class="rounded-xl border border-gray-100 p-3"><p class="text-gray-500">Catégorie</p><p class="font-semibold text-gray-900">{{ \App\Support\Categories::label($listing->category_level3) ?? str_replace('-', ' ', $listing->category_level3) }}</p></div>
                                @endif
                            </div>
                        @endif

                        {{-- Modes de livraison --}}
                        @php $listingOnlinePayable = $listing->isOnlinePayable(); @endphp
                        <div class="mt-4 flex flex-wrap gap-2 text-xs font-medium">
                            @if(($listing->allows_colissimo ?? false) && $listingOnlinePayable)
                                <span class="rounded-full bg-blue-50 px-2.5 py-1 text-blue-700">📦 Colissimo</span>
                            @endif
                            @if($listingOnlinePayable)
                                <span class="rounded-full bg-teal-50 px-2.5 py-1 text-teal-700">🔒 CB sécurisé</span>
                            @endif
                            @if($annoncePro && \App\Support\ComptePro::retraitBoutique($listing->user))
                                <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-emerald-700">🏬 Retrait en boutique</span>
                            @elseif($listing->pickup_enabled ?? true)
                                <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-emerald-700">🤝 Main propre</span>
                            @endif
                        </div>

                        {{-- Secteur de remise en main propre (répond à « vous êtes de quel secteur ? ») --}}
                        @php
                            $pickupWhere = $listing->hand_delivery_location ?: ($listing->pickup_city ?: null);
                        @endphp
                        @if($annoncePro && \App\Support\ComptePro::retraitBoutique($listing->user))
                            <div class="mt-3 flex items-start gap-2 rounded-xl border border-emerald-100 bg-emerald-50/60 px-3 py-2.5 text-sm">
                                <span class="text-base leading-none">📍</span>
                                <span class="text-gray-700">Retrait en boutique : <span class="font-semibold text-gray-900">{{ $listing->user->pro_adresse }}</span></span>
                            </div>
                        @elseif(($listing->pickup_enabled ?? true) && ($pickupWhere || $listing->territoire))
                            <div class="mt-3 flex items-start gap-2 rounded-xl border border-emerald-100 bg-emerald-50/60 px-3 py-2.5 text-sm">
                                <span class="text-base leading-none">📍</span>
                                <span class="text-gray-700">
                                    Remise en main propre :
                                    <span class="font-semibold text-gray-900">{{ $pickupWhere ?: $listing->territoire }}</span>
                                    @if($pickupWhere && $listing->territoire)
                                        <span class="text-gray-500">· {{ $listing->territoire }}</span>
                                    @endif
                                </span>
                            </div>
                        @endif

                        {{-- Actions --}}
                        @php
                            $isSold = $listing->status === 'sold';
                            $canBuyOnline = in_array($listing->listing_type, ['achat', 'negoce-prix'], true) && $listing->isOnlinePayable() && $listing->price > 0;
                            $canCash = in_array($listing->listing_type, ['achat', 'negoce-prix'], true) && $listing->allows_hand_delivery && $listing->price > 0;
                            // Pro payable par carte : la vente passe par Swap’Îles (prix TTC, retrait en boutique).
                            $canCash = $canCash && ! ($annoncePro && $canBuyOnline);
                            $canOffer = ($listing->allows_offers || $listing->listing_type === 'negoce-prix') && $listing->price > 0;
                            $canExchange = $listing->allows_exchange || $listing->listing_type === 'echange-produits';
                            $canDon = $listing->listing_type === 'don' || $listing->price <= 0;

                            // Acheteur d'une autre île + vendeur sans Colissimo (ou non prêt) -> demande d'intérêt.
                            $isShippable = $listing->isOnlinePayable() && $listing->allows_colissimo;
                            $isCrossIsland = auth()->check() && auth()->id() !== $listing->user_id
                                && auth()->user()->territoire && auth()->user()->territoire !== $listing->territoire;
                            $showInterest = $isCrossIsland && ! $isShippable && ! $isSold;
                            $alreadyInterested = $showInterest && \App\Models\ListingInterest::where('listing_id', $listing->id)
                                ->where('buyer_id', auth()->id())->exists();

                            // Hiérarchie des actions (lois de Fitts et de Hick) : une action
                            // principale, « Faire une offre » et « Message » en second, le
                            // reste derrière « Plus d'options ». Si l'une d'elles est la SEULE
                            // façon d'obtenir l'article (don, échange pur), elle devient principale.
                            $estAcheteur = auth()->check() && auth()->id() !== $listing->user_id;
                            $enVacances = $listing->status === \App\Support\Vacances::STATUT;
                            $offreSpeciale = ($estAcheteur && $canBuyOnline && ! $isSold && ! $showInterest)
                                ? \App\Support\OffreFavoris::offreActive($listing, auth()->user())
                                : null;
                            $actionPrincipale = match (true) {
                                $canBuyOnline => 'acheter',
                                $listing->listing_type === 'don' => 'don',
                                $listing->listing_type === 'echange-produits' && $canExchange => 'echange',
                                $canDon => 'don',
                                $canCash => 'especes',
                                default => 'message',
                            };
                            $lotPossible = $estAcheteur && $canBuyOnline && \App\Support\Lots::eligible($listing);
                            $optionsSecondaires = array_values(array_filter([
                                $lotPossible ? 'lot' : null,
                                $canCash && $actionPrincipale !== 'especes' ? 'especes' : null,
                                $canExchange && $actionPrincipale !== 'echange' ? 'echange' : null,
                                $canDon && $actionPrincipale !== 'don' ? 'don' : null,
                            ]));
                            // Le lien « Message » est rendu dans le bloc acheteur ; plus bas sinon (article vendu, vacances).
                            $messageDansBloc = $estAcheteur && ! $isSold && ! $enVacances;

                            // Barre d'achat collante (mobile) : jamais pour le vendeur, ni pour un article vendu ou en pause.
                            $barreAchat = ! $isSold && ! $enVacances && ! (auth()->check() && auth()->id() === $listing->user_id);
                            $actionBarre = match (true) {
                                ! auth()->check() => 'connexion',
                                $showInterest => $alreadyInterested ? 'message' : 'interet',
                                default => $actionPrincipale,
                            };
                            $offreBarre = $estAcheteur && $canOffer && ! $showInterest;
                        @endphp
                        <div class="mt-6 space-y-3" data-zone-achat>
                            @if($listing->status === \App\Support\Vacances::STATUT)
                                {{-- Vendeur en vacances : article visible, mais pas d'achat ni d'offre. --}}
                                <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                                    <p class="font-bold">🌴 {{ $listing->user->name ?? 'Le vendeur' }} est en vacances</p>
                                    <p class="mt-0.5">De retour le {{ $listing->user ? \App\Support\Vacances::retour($listing->user) : 'bientôt' }}. Ajoutez l’article à vos favoris pour le retrouver à son retour.</p>
                                    @if($listing->user?->vacances_message)
                                        <p class="mt-2 italic">« {{ $listing->user->vacances_message }} »</p>
                                    @endif
                                </div>
                            @elseif(!$isSold)
                                @auth
                                    @if(auth()->id() !== $listing->user_id)
                                        @if($showInterest)
                                            <div class="rounded-xl border-2 border-amber-300 bg-amber-50 p-4">
                                                <p class="text-sm font-bold text-amber-900">🌍 Ce vendeur est sur une autre île</p>
                                                <p class="mt-1 text-sm text-amber-800">
                                                    Il n'a pas activé la livraison (Colissimo). Comme vous êtes sur une autre île, la remise en main propre est impossible.
                                                    En demandant la livraison, un message est envoyé au vendeur (et un e-mail) pour qu'il active Colissimo — vous serez prévenu dès que ce sera possible.
                                                </p>
                                                @if($alreadyInterested)
                                                    <p class="mt-3 rounded-lg bg-amber-100 px-3 py-2 text-sm font-semibold text-amber-800">✅ Demande de livraison envoyée ! Le produit est dans vos favoris — vous serez notifié dès qu'il sera livrable.</p>
                                                @else
                                                    <form method="POST" action="{{ route('listings.interest', $listing) }}" class="mt-3" id="form-interet-livraison">
                                                        @csrf
                                                        <button class="min-h-[52px] w-full rounded-xl bg-amber-500 px-6 py-3.5 font-semibold text-white shadow-sm transition hover:bg-amber-600">
                                                            📩 Demander la livraison
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                            <a href="{{ route('account.messages.start', $listing) }}" class="flex min-h-[52px] w-full items-center justify-center gap-2 rounded-xl border-2 border-teal-600 px-6 py-3 text-center font-semibold text-teal-700 transition hover:bg-teal-50">
                                                💬 Envoyer un message
                                            </a>
                                        @else
                                        @if($offreSpeciale)
                                            {{-- Offre du vendeur (offre aux favoris ou offre acceptée) : prix réduit, durée limitée. --}}
                                            <div class="rounded-2xl border-2 border-rose-300 bg-rose-50 p-4">
                                                <p class="font-bold text-rose-900">🎁 Offre spéciale pour vous</p>
                                                <p class="mt-0.5 text-sm text-rose-900">
                                                    <span class="text-2xl font-extrabold">{{ $offreSpeciale->amount }} €</span>
                                                    <span class="ml-1 text-gray-500 line-through">{{ number_format((float) $listing->price, 0, ',', ' ') }} €</span>
                                                    @if($offreSpeciale->expire_at)
                                                        <span class="block text-xs font-semibold">⏳ Encore {{ $offreSpeciale->expire_at->locale('fr')->diffForHumans(now(), \Carbon\CarbonInterface::DIFF_ABSOLUTE) }}</span>
                                                    @endif
                                                </p>
                                                <a href="{{ route('checkout.show', ['listing' => $listing, 'offer' => $offreSpeciale->id]) }}" class="mt-3 flex min-h-[52px] w-full items-center justify-center rounded-xl bg-rose-600 px-6 py-3.5 text-center font-bold text-white hover:bg-rose-700">
                                                    Acheter à {{ $offreSpeciale->amount }} €
                                                </a>
                                            </div>
                                        @endif

                                        {{-- 1. Action principale --}}
                                        @include('listings.partials.action-principale', [
                                            'action' => $actionPrincipale,
                                            // L'offre spéciale a déjà son bouton juste au-dessus.
                                            'offreSpeciale' => null,
                                            'classes' => 'flex min-h-[52px] w-full items-center justify-center gap-2 rounded-xl bg-teal-600 px-6 py-3.5 text-center text-base font-bold text-white shadow-sm transition hover:bg-teal-700 active:scale-[.98] focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:ring-offset-2',
                                        ])

                                        {{-- 2. Faire une offre (feuille du bas) + message --}}
                                        @if($canOffer || $actionPrincipale !== 'message')
                                        <div class="grid {{ $canOffer && $actionPrincipale !== 'message' ? 'grid-cols-2' : 'grid-cols-1' }} gap-2">
                                            @if($canOffer)
                                                <button type="button" data-ouvrir-offre aria-haspopup="dialog" aria-controls="feuille-offre"
                                                        class="flex min-h-[52px] items-center justify-center gap-1.5 rounded-xl border-2 border-gray-900 px-3 text-center font-semibold text-gray-900 transition hover:bg-gray-50 active:scale-[.98]">
                                                    Faire une offre
                                                </button>
                                            @endif
                                            @if($actionPrincipale !== 'message')
                                                <a href="{{ route('account.messages.start', $listing) }}"
                                                   class="flex min-h-[52px] items-center justify-center gap-1.5 rounded-xl border-2 border-teal-600 px-3 text-center font-semibold text-teal-700 transition hover:bg-teal-50 active:scale-[.98]">
                                                    💬 {{ $canOffer ? 'Message' : 'Envoyer un message' }}
                                                </a>
                                            @endif
                                        </div>
                                        @endif

                                        {{-- 3. Plus d'options : lot, espèces, échange, don --}}
                                        @if(count($optionsSecondaires))
                                            @php $dansLeLot = $lotPossible && \App\Support\Lots::contient(auth()->user(), $listing); @endphp
                                            <details data-plus-options class="group rounded-xl border border-gray-200 bg-white" @if($dansLeLot) open @endif>
                                                <summary class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-2 rounded-xl px-4 text-sm font-semibold text-gray-700 hover:bg-gray-50 [&::-webkit-details-marker]:hidden">
                                                    <span>Plus d’options <span class="font-normal text-gray-400">({{ count($optionsSecondaires) }})</span></span>
                                                    <svg class="h-5 w-5 text-gray-400 transition-transform group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.17l3.71-3.94a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd"/></svg>
                                                </summary>
                                                <div class="space-y-2 border-t border-gray-100 p-3">
                                                    {{-- Lot : plusieurs articles de ce dressing, un seul paiement et une seule livraison. --}}
                                                    @if($lotPossible)
                                                        @php $tailleLot = \App\Support\Lots::resume(auth()->user())->get($listing->user_id, 0); @endphp
                                                        @if($dansLeLot)
                                                            <div class="flex gap-2">
                                                                <a href="{{ route('lots.show', $listing->user_id) }}" class="flex min-h-12 flex-1 items-center justify-center rounded-xl bg-gray-900 px-4 text-center font-semibold text-white hover:bg-black">🛍️ Voir mon lot ({{ $tailleLot }})</a>
                                                                <form method="POST" action="{{ route('lots.retirer', $listing) }}">
                                                                    @csrf
                                                                    @method('DELETE')
                                                                    <button class="h-full min-h-12 rounded-xl border-2 border-gray-200 px-4 font-semibold text-gray-700 hover:bg-gray-50" aria-label="Retirer du lot">Retirer</button>
                                                                </form>
                                                            </div>
                                                        @else
                                                            <form method="POST" action="{{ route('lots.ajouter', $listing) }}">
                                                                @csrf
                                                                <button class="min-h-12 w-full rounded-xl border-2 border-gray-900 px-6 py-3 font-semibold text-gray-900 transition hover:bg-gray-50">
                                                                    🛍️ Ajouter au lot{{ $tailleLot > 0 ? ' (' . $tailleLot . ' déjà)' : '' }}
                                                                </button>
                                                            </form>
                                                            @if((int) ($listing->user->lot_remise_pct ?? 0) > 0)
                                                                <p class="text-center text-xs font-bold text-rose-700">🎁 −{{ $listing->user->lot_remise_pct }} % dès {{ max(2, (int) $listing->user->lot_remise_min) }} articles de ce dressing, un seul envoi.</p>
                                                            @elseif($tailleLot === 0)
                                                                <p class="text-center text-xs text-gray-500">Plusieurs articles de ce dressing ? Un seul paiement et une seule livraison.</p>
                                                            @endif
                                                        @endif
                                                    @endif

                                                    @if(in_array('especes', $optionsSecondaires, true))
                                                        <form method="POST" action="{{ route('listings.request-mode', ['listing' => $listing, 'mode' => 'cash']) }}">
                                                            @csrf
                                                            <button class="min-h-12 w-full rounded-xl border-2 border-gray-900 px-6 py-3 font-semibold text-gray-900 transition hover:bg-gray-50">💵 Payer en espèces</button>
                                                        </form>
                                                    @endif

                                                    @if(in_array('echange', $optionsSecondaires, true))
                                                        <a href="{{ route('exchange.create', $listing) }}" class="flex min-h-12 w-full items-center justify-center rounded-xl border-2 border-indigo-500 px-6 py-3 text-center font-semibold text-indigo-600 transition hover:bg-indigo-50">🔄 Proposer un échange</a>
                                                    @endif

                                                    @if(in_array('don', $optionsSecondaires, true))
                                                        <form method="POST" action="{{ route('listings.request-mode', ['listing' => $listing, 'mode' => 'don']) }}">
                                                            @csrf
                                                            <button class="min-h-12 w-full rounded-xl border-2 border-emerald-500 px-6 py-3 font-semibold text-emerald-600 transition hover:bg-emerald-50">🎁 Demander ce don</button>
                                                        </form>
                                                    @endif
                                                </div>
                                            </details>
                                        @endif
                                        @endif {{-- fin @if($showInterest) --}}
                                    @endif
                                @else
                                    <a href="{{ route('login') }}" class="flex min-h-[52px] w-full items-center justify-center rounded-xl bg-teal-600 px-6 py-3.5 text-center font-semibold text-white shadow-sm transition hover:bg-teal-700">
                                        Se connecter pour acheter
                                    </a>
                                @endauth
                            @endif

                            {{-- Objet cher : rappel anti-arnaque (jamais d'acompte avant de voir l'article). --}}
                            @if(! $isSold && (float) $listing->price >= (float) config('features.rappel_acompte_des', 150) && auth()->id() !== $listing->user_id)
                                <div class="rounded-xl border border-teal-200 bg-teal-50 px-4 py-3 text-sm text-teal-900">
                                    <p class="font-bold">🔒 Achetez en toute sécurité</p>
                                    <p class="mt-0.5">Ne versez <strong>jamais d’acompte</strong> avant de voir l’article. En main propre, payez à la remise ; à distance, payez <strong>par carte dans l’appli</strong> : votre argent est protégé jusqu’à la réception.</p>
                                </div>
                            @endif

                            @auth
                                @if(auth()->id() !== $listing->user_id)
                                    @unless($messageDansBloc)
                                        <a href="{{ route('account.messages.start', $listing) }}" class="flex min-h-[52px] w-full items-center justify-center rounded-xl border-2 border-teal-600 px-6 py-3 text-center font-semibold text-teal-700 transition hover:bg-teal-50">
                                            💬 Envoyer un message
                                        </a>
                                    @endunless
                                @else
                                    <a href="{{ route('account.listings.edit', $listing) }}" class="block w-full rounded-xl border-2 border-gray-300 px-6 py-3.5 text-center font-semibold text-gray-700 transition hover:bg-gray-50">
                                        Modifier mon annonce
                                    </a>

                                    {{-- Offre aux favoris : une réduction de 48 h pour ceux qui ont aimé l'article. --}}
                                    @php
                                        $nbFans = $listing->status === 'published' ? \App\Support\OffreFavoris::destinataires($listing)->count() : 0;
                                        $empechementOffre = \App\Support\OffreFavoris::empechement($listing);
                                    @endphp
                                    @if($nbFans > 0)
                                        <div id="offre-favoris" class="scroll-mt-24 rounded-2xl border border-rose-200 bg-rose-50 p-4">
                                            <p class="font-bold text-gray-900">❤️ {{ $nbFans }} personne{{ $nbFans > 1 ? 's ont' : ' a' }} aimé cet article</p>
                                            @if($empechementOffre)
                                                <p class="mt-1 text-sm text-gray-600">{{ $empechementOffre }}</p>
                                            @else
                                                <p class="mt-1 text-sm text-gray-700">Proposez-leur une réduction pendant 48 h : ce sont vos acheteurs les plus intéressés.</p>
                                                <form method="POST" action="{{ route('offers.favoris', $listing) }}" class="mt-3 space-y-2" data-envoi-unique="Envoi de l’offre…"
                                                      onsubmit="return confirm('Envoyer cette offre à {{ $nbFans }} personne{{ $nbFans > 1 ? 's' : '' }} ?');">
                                                    @csrf
                                                    <div class="grid grid-cols-3 gap-2">
                                                        @foreach(\App\Support\OffreFavoris::REDUCTIONS as $pct)
                                                            <label class="cursor-pointer rounded-xl border border-gray-200 bg-white px-2 py-2 text-center text-sm has-[:checked]:border-rose-500 has-[:checked]:bg-rose-100">
                                                                <input type="radio" name="reduction" value="{{ $pct }}" class="sr-only" @checked($pct === 10)>
                                                                <span class="block font-bold text-gray-900">−{{ $pct }} %</span>
                                                                <span class="block text-xs text-gray-500">{{ \App\Support\OffreFavoris::prix($listing, $pct) }} €</span>
                                                            </label>
                                                        @endforeach
                                                    </div>
                                                    <button class="w-full rounded-xl bg-rose-600 px-5 py-3 font-bold text-white hover:bg-rose-700">🎁 Envoyer l’offre</button>
                                                </form>
                                            @endif
                                        </div>
                                    @endif

                                    <div class="grid grid-cols-1 gap-2" id="fin-annonce">
                                        <p class="text-sm font-semibold text-gray-700">L’article est parti ? Dites-nous comment :</p>
                                        @if($listing->price > 0)
                                            @php $cashCandidates = $listing->cashBuyerCandidates(); @endphp
                                            <form method="POST" action="{{ route('account.listings.cash-paid', $listing) }}" class="space-y-2">
                                                @csrf @method('PATCH')
                                                <label for="cash-buyer" class="block text-sm font-medium text-gray-700">Qui a acheté ? <span class="font-normal text-gray-400">(facultatif)</span></label>
                                                <select id="cash-buyer" name="buyer_id" data-acheteur-choix class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:border-teal-500 focus:ring-teal-500">
                                                    <option value="">— Quelqu’un hors Swap’Îles —</option>
                                                    @foreach($cashCandidates as $cand)
                                                        <option value="{{ $cand->id }}">{{ $cand->name }}@if($cand->territoire) — {{ $cand->territoire }}@endif</option>
                                                    @endforeach
                                                    <option value="autre">🔎 Un autre membre de Swap’Îles…</option>
                                                </select>
                                                {{-- Recherche d'un membre par son nom --}}
                                                <div data-acheteur-recherche data-url="{{ route('account.listings.acheteurs', $listing) }}" class="hidden space-y-1.5">
                                                    <label for="cash-buyer-nom" class="sr-only">Nom du membre</label>
                                                    <input id="cash-buyer-nom" type="search" autocomplete="off" placeholder="Tape le nom du membre…" class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:border-teal-500 focus:ring-teal-500">
                                                    <input type="hidden" name="buyer_autre_id" value="">
                                                    <div data-acheteur-resultats class="divide-y divide-gray-100 overflow-hidden rounded-xl border border-gray-100 bg-white empty:hidden"></div>
                                                    <p data-acheteur-choisi class="hidden rounded-xl bg-teal-50 px-3 py-2 text-sm font-semibold text-teal-800"></p>
                                                </div>
                                                <p class="text-xs text-gray-400">La liste montre ceux qui ont mis l’annonce en favori, t’ont écrit, fait une offre ou commenté ton live. L’acheteur reçoit une demande de confirmation et pourra te laisser un avis.</p>
                                                <button class="w-full rounded-xl bg-gray-900 px-5 py-3 font-semibold text-white hover:bg-black">💵 Paiement espèces reçu</button>
                                            </form>
                                        @endif
                                        <script>
                                        (function () {
                                            var choix = document.querySelector('[data-acheteur-choix]');
                                            var zone = document.querySelector('[data-acheteur-recherche]');
                                            if (!choix || !zone || choix.dataset.branche) return;
                                            choix.dataset.branche = '1';
                                            var champ = zone.querySelector('input[type=search]');
                                            var cache = zone.querySelector('input[name=buyer_autre_id]');
                                            var liste = zone.querySelector('[data-acheteur-resultats]');
                                            var choisi = zone.querySelector('[data-acheteur-choisi]');
                                            var minuteur = null;
                                            choix.addEventListener('change', function () {
                                                var autre = choix.value === 'autre';
                                                zone.classList.toggle('hidden', !autre);
                                                if (autre) { champ.focus(); } else { cache.value = ''; }
                                            });
                                            function afficher(membres) {
                                                liste.innerHTML = '';
                                                membres.forEach(function (m) {
                                                    var b = document.createElement('button');
                                                    b.type = 'button';
                                                    b.className = 'block w-full px-4 py-2.5 text-left text-sm hover:bg-gray-50';
                                                    b.textContent = m.nom + (m.ile ? ' — ' + m.ile : '');
                                                    b.addEventListener('click', function () {
                                                        cache.value = m.id;
                                                        choisi.textContent = '✓ ' + b.textContent;
                                                        choisi.classList.remove('hidden');
                                                        liste.innerHTML = '';
                                                        champ.value = m.nom;
                                                    });
                                                    liste.appendChild(b);
                                                });
                                                if (!membres.length && champ.value.trim().length >= 2) {
                                                    liste.innerHTML = '<p class="px-4 py-2.5 text-sm text-gray-500">Aucun membre trouvé avec ce nom.</p>';
                                                }
                                            }
                                            champ.addEventListener('input', function () {
                                                cache.value = ''; choisi.classList.add('hidden');
                                                clearTimeout(minuteur);
                                                var q = champ.value.trim();
                                                if (q.length < 2) { liste.innerHTML = ''; return; }
                                                minuteur = setTimeout(function () {
                                                    fetch(zone.dataset.url + '?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                                                        .then(function (r) { return r.ok ? r.json() : { membres: [] }; })
                                                        .then(function (d) { afficher(d.membres || []); })
                                                        .catch(function () {});
                                                }, 250);
                                            });
                                        })();
                                        </script>
                                        <form method="POST" action="{{ route('account.listings.exchanged', $listing) }}">
                                            @csrf @method('PATCH')
                                            <button class="w-full rounded-xl bg-indigo-600 px-5 py-3 font-semibold text-white hover:bg-indigo-700">🔄 Échange effectué</button>
                                        </form>
                                        <form method="POST" action="{{ route('account.listings.given', $listing) }}">
                                            @csrf @method('PATCH')
                                            <button class="w-full rounded-xl bg-emerald-600 px-5 py-3 font-semibold text-white hover:bg-emerald-700">🎁 Don remis</button>
                                        </form>
                                        @if($listing->status === 'published')
                                            {{-- Pas une vente : l'annonce est seulement retirée (masquée). --}}
                                            <form method="POST" action="{{ route('account.listings.hide', $listing) }}">
                                                @csrf @method('PATCH')
                                                <button class="w-full rounded-xl border-2 border-gray-300 px-5 py-3 font-semibold text-gray-700 hover:bg-gray-50" data-retirer-annonce>🙈 Plus disponible : retirer l’annonce</button>
                                            </form>
                                        @endif
                                    </div>

                                    <form method="POST" action="{{ route('account.listings.destroy', $listing) }}"
                                          onsubmit="return confirm('Supprimer définitivement cette annonce ? Cette action est irréversible.');">
                                        @csrf @method('DELETE')
                                        <button class="w-full rounded-xl border-2 border-red-200 px-5 py-3 font-semibold text-red-600 transition hover:bg-red-50">🗑️ Supprimer mon produit</button>
                                    </form>
                                @endif
                            @else
                                <a href="{{ route('login') }}" class="block w-full rounded-xl border-2 border-teal-600 px-6 py-3.5 text-center font-semibold text-teal-700 transition hover:bg-teal-50">
                                    Se connecter pour envoyer un message
                                </a>
                            @endauth
                        </div>
                    </div>

                    {{-- Partage sur les réseaux sociaux (promotion par la communauté) --}}
                    @php
                        $shareBase = route('listings.show', $listing);
                        $shareText = 'Découvrez « ' . $listing->title . ' » sur Swap\'Îles 🌴';
                        $shareCampaign = 'annonce_' . $listing->id;
                    @endphp
                    <div class="rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
                        <p class="mb-3 text-sm font-semibold text-gray-900">📣 Partager cette annonce</p>
                        {{-- Un seul bouton « Partager » (menu du téléphone) ; les réseaux un par un derrière lui sur le web. --}}
                        @include('partials.share-buttons', [
                            'shareBase' => $shareBase,
                            'shareText' => $shareText,
                            'campaign' => $shareCampaign,
                            'compact' => true,
                        ])
                        {{-- Image verticale prête pour une story Instagram / WhatsApp. --}}
                        @php $photoStory = $listing->images->sortBy('order')->first()?->url; @endphp
                        <button type="button" data-story-partage
                                data-id="{{ $listing->id }}"
                                data-photo="{{ $photoStory }}"
                                data-logo="{{ asset('images/logo.png') }}"
                                data-titre="{{ $listing->title }}"
                                data-prix-texte="{{ (float) $listing->price > 0 ? number_format((float) $listing->price, 0, ',', ' ') . ' €' : 'Gratuit' }}"
                                data-ile="{{ $listing->territoire }}"
                                data-vendeur="{{ $listing->user->name ?? '' }}"
                                data-texte="{{ $shareText }}"
                                data-lien="{{ $shareBase . (str_contains($shareBase, '?') ? '&' : '?') . 'utm_source=story&utm_medium=share&utm_campaign=' . $shareCampaign }}"
                                class="mt-2 flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-fuchsia-600 via-rose-500 to-amber-400 px-4 py-2.5 text-sm font-bold text-white shadow-sm hover:opacity-95">
                            📸 Partager en story<span class="font-semibold opacity-90">· Insta / WhatsApp</span>
                        </button>
                        <script defer src="{{ asset('js/story-partage.js') }}?v={{ @filemtime(public_path('js/story-partage.js')) }}"></script>
                    </div>

                    {{-- Vendeur professionnel : identité et droits de l'acheteur --}}
                    @if($annoncePro)
                        @include('partials.pro-mentions', ['pro' => $listing->user])
                    @endif

                    {{-- Protection acheteur --}}
                    @if($canBuyOnline && !$isSold && ! $annoncePro)
                        <div class="flex gap-3 rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
                            <div class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-teal-50 text-lg" aria-hidden="true">🛡️</div>
                            <div>
                                <h2 class="font-semibold text-gray-900">Protection acheteur</h2>
                                <p class="mt-0.5 text-sm text-gray-600">Pour les achats en ligne, Swap'Îles sécurise le paiement jusqu'à la bonne réception.</p>
                            </div>
                        </div>
                    @endif

                    {{-- Vendeur : son dressing, et le bouton pour le suivre (pas
                         de bouton DANS un lien : le lien couvre avatar et nom). --}}
                    @if($listing->user)
                        @php
                            $vendeur = $listing->user;
                            $abonnesVendeur = $vendeur->followers()->count();
                            // Même calcul que le profil et le classement : ventes en ligne
                            // ET en main propre (non contestées).
                            $ventesVendeur = (int) (\App\Support\DressingLeaderboard::ventes([$vendeur->id])[$vendeur->id] ?? 0);
                        @endphp
                        <div class="rounded-2xl border border-gray-100 bg-white p-4 shadow-sm" data-bloc-vendeur>
                            <div class="flex items-center gap-3">
                                <a href="{{ route('profiles.show', $vendeur) }}" class="flex min-w-0 flex-1 items-center gap-3">
                                    <div class="grid h-14 w-14 shrink-0 place-items-center overflow-hidden rounded-full bg-teal-100 text-lg font-bold text-teal-800">
                                        @if($vendeur->avatar)
                                            <img loading="lazy" decoding="async" src="{{ \App\Support\Vignette::avatar($vendeur->avatar) }}" alt="{{ $vendeur->name }}" class="h-full w-full object-cover">
                                        @else
                                            {{ strtoupper(substr($vendeur->name, 0, 1)) }}
                                        @endif
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <p class="font-semibold text-gray-900 truncate">{{ $vendeur->name }}</p>
                                        @if($annoncePro)
                                            <p class="truncate text-xs font-bold text-indigo-700">🏬 Vendeur professionnel · {{ $vendeur->pro_raison_sociale }}</p>
                                        @endif
                                        <p class="text-sm text-gray-500">⭐ {{ number_format((float) $vendeur->rating, 1, ',', ' ') }} · {{ number_format($ventesVendeur, 0, ',', ' ') }} vendue{{ $ventesVendeur > 1 ? 's' : '' }}</p>
                                        <p class="text-xs font-semibold text-gray-700"><span data-abonnes-de="{{ $vendeur->id }}">{{ number_format($abonnesVendeur, 0, ',', ' ') }} abonné{{ $abonnesVendeur > 1 ? 's' : '' }}</span></p>
                                        <div class="mt-1 flex flex-wrap gap-1.5">@include('partials.badge-reponse', ['vendeur' => $vendeur])@include('partials.remise-lot', ['vendeur' => $vendeur])</div>
                                    </div>
                                </a>
                                @include('partials.follow-button', ['seller' => $vendeur, 'classes' => 'shrink-0 px-3.5 py-2 text-sm'])
                            </div>
                            <a href="{{ route('profiles.show', $vendeur) }}" class="mt-3 block rounded-xl bg-gray-50 px-3 py-2 text-center text-sm font-semibold text-teal-700 hover:bg-teal-50">
                                Voir tout son dressing →
                            </a>
                        </div>
                    @endif

                    {{-- Signaler l'annonce (contenu généré par les utilisateurs) --}}
                    @auth
                        @if($listing->user && auth()->id() !== $listing->user_id)
                            <div class="mt-3 flex justify-end">
                                @include('partials.report', [
                                    'action' => route('reports.listing', $listing),
                                    'label' => 'cette annonce',
                                    'align' => 'right',
                                ])
                            </div>
                        @endif
                    @endauth

                </div>
            </aside>

            {{-- DESCRIPTION (gauche desktop, sous la galerie / 3e mobile) --}}
            <div class="order-3 lg:col-span-7">
                <div class="rounded-2xl border border-gray-100 bg-white p-5 sm:p-6 shadow-sm">
                    <h2 class="font-semibold text-gray-900">Description</h2>
                    <p class="mt-3 whitespace-pre-line leading-relaxed text-gray-700">{{ $listing->description ?: 'Aucune description renseignée.' }}</p>

                    @if($listing->territoire)
                        @php
                            // On situe l'annonce à partir de SA ville/code postal (repli
                            // sur le profil vendeur), au niveau de la commune uniquement —
                            // l'adresse exacte (location_address) n'est jamais utilisée ici.
                            $mapCity = $listing->pickup_city ?: ($listing->user->city ?? null);
                            $mapPostal = $listing->pickup_postal_code ?: ($listing->user->postal_code ?? null);
                            $mapCoords = \App\Support\DomTomGeo::coords($listing->territoire, $mapCity, $mapPostal);
                            $mapCenterRaw = \App\Support\DomTomGeo::center($listing->territoire);
                            $mapLat = $mapCoords[0] ?? $mapCenterRaw[0];
                            $mapLng = $mapCoords[1] ?? $mapCenterRaw[1];
                            $mapZoom = $mapCoords ? 13 : ($mapCenterRaw[2] ?? 10);
                            $mapLabel = $mapCity ?: $listing->territoire;
                        @endphp
                        <div class="mt-5">
                            <div class="mb-2 flex items-center gap-2 text-sm text-gray-700">
                                <span>📍</span>
                                <span>
                                    Se situe à <span class="font-semibold text-gray-900">{{ $mapLabel }}</span>@if($mapLabel !== $listing->territoire) · {{ $listing->territoire }}@endif
                                    <span class="text-gray-400">(zone approximative)</span>
                                </span>
                            </div>
                            <div id="listing-map" class="h-64 w-full overflow-hidden rounded-xl border border-gray-100 bg-gray-100"
                                 data-lat="{{ $mapLat }}" data-lng="{{ $mapLng }}" data-zoom="{{ $mapZoom }}"
                                 data-label="{{ e($mapLabel) }}"></div>
                            <p class="mt-1.5 text-xs text-gray-400">Emplacement indicatif — l'adresse exacte n'est jamais affichée publiquement.</p>
                        </div>

                        @include('partials.leaflet')
                        <script>
                            swpLeaflet(function () {
                                var el = document.getElementById('listing-map');
                                if (!el || el._leaflet_id || typeof L === 'undefined') return;
                                var lat = parseFloat(el.dataset.lat), lng = parseFloat(el.dataset.lng);
                                var zoom = parseInt(el.dataset.zoom, 10) || 12;
                                var map = L.map(el, { scrollWheelZoom: false }).setView([lat, lng], zoom);
                                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                                    maxZoom: 18,
                                    attribution: '© OpenStreetMap'
                                }).addTo(map);
                                L.circle([lat, lng], {
                                    radius: 1500, color: '#0d9488', weight: 2,
                                    fillColor: '#14b8a6', fillOpacity: 0.18
                                }).addTo(map).bindPopup(el.dataset.label || '');
                            });
                        </script>
                    @endif
                </div>
            </div>
        </div>

        {{-- Dressing du membre (pleine largeur) --}}
        @if($sellerOtherListings->count())
            <section class="mt-8">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-lg font-bold text-gray-900">Dressing de {{ $listing->user->name }}</h2>
                    <a href="{{ route('profiles.show', $listing->user) }}" class="text-sm font-semibold text-teal-700">Voir le profil →</a>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                    @foreach($sellerOtherListings as $other)
                        <a href="{{ route('listings.show', $other) }}" class="group">
                            <div class="aspect-[4/5] overflow-hidden rounded-2xl bg-gray-100">
                                @if($other->images->first())
                                    <img loading="lazy" decoding="async" src="{{ \App\Support\Vignette::url($other->images->first()->url) }}" alt="{{ $other->title }}" class="h-full w-full object-cover transition group-hover:scale-[1.03]">
                                @else
                                    <div class="grid h-full w-full place-items-center text-4xl text-gray-300" aria-hidden="true">📦</div>
                                @endif
                            </div>
                            <p class="mt-2 line-clamp-1 text-sm font-medium text-gray-900">{{ $other->title }}</p>
                            <p class="mt-0.5 text-sm font-bold text-gray-900">{{ $other->price > 0 ? number_format($other->price, 0, ',', ' ') . ' €' : 'Gratuit' }}</p>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Annonces similaires (pleine largeur) --}}
        @if($similarListings->count())
            <section class="mt-10">
                <div class="mb-5">
                    <p class="text-xs font-semibold uppercase tracking-wide text-teal-600">Vous pourriez aimer</p>
                    <h2 class="text-xl md:text-2xl font-bold text-gray-900">Annonces similaires</h2>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-4 md:gap-5">
                    @foreach($similarListings as $similar)
                        <a href="{{ route('listings.show', $similar) }}" class="group overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-sm transition hover:shadow-md">
                            <div class="aspect-[4/5] overflow-hidden bg-gray-100">
                                @if($similar->images->first())
                                    <img loading="lazy" decoding="async" src="{{ \App\Support\Vignette::url($similar->images->first()->url) }}" alt="{{ $similar->title }}" class="h-full w-full object-cover transition group-hover:scale-[1.03]">
                                @else
                                    <div class="grid h-full w-full place-items-center text-4xl text-gray-300" aria-hidden="true">📦</div>
                                @endif
                            </div>
                            <div class="p-3">
                                <p class="line-clamp-1 text-sm font-medium text-gray-900">{{ $similar->title }}</p>
                                <p class="mt-0.5 text-sm font-bold text-gray-900">{{ $similar->price > 0 ? number_format($similar->price, 0, ',', ' ') . ' €' : 'Gratuit' }}</p>
                            </div>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

    </div>
</section>

{{-- Photos : carrousel de la fiche, double toucher = favori, visionneuse plein écran (zoom, glisser). --}}
@if($mainImage)
    @include('listings.partials.visionneuse')
@endif
{{-- Toujours chargé : il gère aussi le bouton cœur, même sans photo. --}}
<script defer src="{{ asset('js/fiche-photos.js') }}?v={{ @filemtime(public_path('js/fiche-photos.js')) }}"></script>

{{-- GA4 e-commerce : consultation d'une annonce (point 11) --}}
<script>
    window.SWP && window.SWP.ga4('view_item', {
        currency: 'EUR',
        value: {{ (float) $listing->price }},
        items: [{ item_id: '{{ $listing->id }}', item_name: @json($listing->title), price: {{ (float) $listing->price }} }]
    });
</script>

{{-- Fenêtre « Annonce publiée » : proposée juste après le dépôt, pour lancer le
     partage tant que le vendeur est encore devant son écran. --}}
@php
    // Aussi via « ?publiee=1 » (le vendeur, annonce de moins de 30 min) : le
    // message de session peut se perdre entre la publication et l'affichage.
    $vientDePublier = session('just_published')
        || (request()->boolean('publiee') && auth()->id() && auth()->id() === $listing->user_id
            && $listing->created_at && $listing->created_at->gt(now()->subMinutes(30)));
@endphp
@if($vientDePublier)
    <div id="modal-publiee" class="fixed inset-0 z-[10000] flex items-center justify-center bg-black/60 p-4"
         role="dialog" aria-modal="true" aria-labelledby="modal-publiee-titre">
        <div class="w-full max-w-sm overflow-hidden rounded-2xl bg-white shadow-2xl">
            <div class="flex items-start justify-between px-5 pt-5">
                <div class="grid h-12 w-12 place-items-center rounded-full bg-emerald-50 text-2xl" aria-hidden="true">🎉</div>
                <button type="button" data-fermer-publiee aria-label="Fermer"
                        class="grid h-8 w-8 place-items-center rounded-full text-gray-400 transition hover:bg-gray-100 hover:text-gray-600">✕</button>
            </div>

            <div class="px-5 pb-5 pt-3">
                <p id="modal-publiee-titre" class="text-lg font-bold text-gray-900">Annonce publiée !</p>
                <p class="mt-1 text-sm text-gray-500">
                    Partagez-la sur vos réseaux pour maximiser vos chances de vente.
                </p>

                {{-- Les abonnés du dressing viennent d'être prévenus : on le dit,
                     c'est ce qui donne envie d'en avoir plus. --}}
                @php $abonnesPrevenus = $listing->user ? $listing->user->followers()->count() : 0; @endphp
                <p class="mt-3 rounded-xl bg-teal-50 px-3 py-2.5 text-sm text-teal-900" data-abonnes-prevenus>
                    @if($abonnesPrevenus > 0)
                        🔔 <strong>{{ number_format($abonnesPrevenus, 0, ',', ' ') }} abonné{{ $abonnesPrevenus > 1 ? 's' : '' }}</strong>
                        {{ $abonnesPrevenus > 1 ? 'viennent' : 'vient' }} d'être prévenu{{ $abonnesPrevenus > 1 ? 's' : '' }} de votre nouvel article.
                    @else
                        🔔 Astuce : partagez votre <strong>dressing</strong> — les personnes qui vous suivent seront prévenues à chaque nouvel article.
                    @endif
                </p>

                <div class="mt-4">
                    @include('partials.share-buttons', [
                        'shareBase' => route('listings.show', $listing),
                        'shareText' => 'Découvrez « ' . $listing->title . ' » sur Swap\'Îles 🌴',
                        'campaign' => 'publication_' . $listing->id,
                    ])
                </div>

                <button type="button" data-fermer-publiee
                        class="mt-3 w-full rounded-xl px-4 py-2.5 text-sm font-semibold text-gray-500 transition hover:bg-gray-50">
                    Plus tard
                </button>
            </div>
        </div>
    </div>

    <script>
        (function () {
            var modal = document.getElementById('modal-publiee');
            if (!modal) return;

            // Retire « publiee=1 » de l'adresse : pas de nouvelle fenêtre en rechargeant ou en partageant le lien.
            try {
                var u = new URL(window.location.href);
                if (u.searchParams.has('publiee')) {
                    u.searchParams.delete('publiee');
                    history.replaceState(history.state, '', u.pathname + u.search + u.hash);
                }
            } catch (e) {}

            function fermer() {
                modal.remove();
                document.body.style.overflow = '';
            }

            document.body.style.overflow = 'hidden';

            modal.querySelectorAll('[data-fermer-publiee]').forEach(function (b) {
                b.addEventListener('click', fermer);
            });

            // Clic sur le fond, en dehors de la carte.
            modal.addEventListener('click', function (e) {
                if (e.target === modal) fermer();
            });

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') fermer();
            }, { signal: window.swpPage() });
        })();
    </script>
@endif

{{-- Page préchargée : le serveur n'a rien compté (le doigt a peut-être
     seulement effleuré la carte en faisant défiler). La vue est signalée ici,
     au moment où la page s'affiche réellement — après l'activation si elle
     avait été entièrement préparée en arrière-plan. --}}
@if($vueACompter ?? false)
    <script>
        (function () {
            // Avec la navigation sans rechargement, la page est gardée en
            // mémoire pour le retour arrière et ses scripts y sont rejoués.
            // Le script s'efface donc dès son exécution : la copie en mémoire
            // ne signalera pas la vue une seconde fois.
            if (document.currentScript) document.currentScript.remove();

            var envoye = false;
            function signaler() {
                if (envoye) return;
                envoye = true;
                var jeton = document.querySelector('meta[name="csrf-token"]');
                fetch(@json(route('listings.view', $listing)), {
                    method: 'POST',
                    credentials: 'same-origin',
                    keepalive: true,
                    headers: {
                        'X-CSRF-TOKEN': jeton ? jeton.content : '',
                        'Accept': 'application/json'
                    }
                }).catch(function () {});
            }

            if (document.prerendering) {
                document.addEventListener('prerenderingchange', signaler, { once: true });
            } else {
                signaler();
            }
        })();
    </script>
@endif

{{-- Faire une offre : feuille qui monte du bas (fenêtre centrée sur ordinateur).
     Le formulaire est celui d'avant (data-envoi-unique), seulement déplacé ici. --}}
@php $feuilleOffre = $offreBarre && ! $isSold && ! $enVacances; @endphp
@if($feuilleOffre)
    @php $erreurOffre = $errors->has('amount') || $errors->has('message'); @endphp
    <dialog id="feuille-offre" data-feuille-offre aria-labelledby="feuille-offre-titre"
            @if($erreurOffre) data-ouvrir-auto @endif
            class="fixed inset-x-0 bottom-0 top-auto m-0 max-h-[90dvh] w-full max-w-none overflow-y-auto overscroll-contain rounded-t-3xl bg-white p-0 text-gray-900 shadow-2xl backdrop:bg-black/50 lg:inset-0 lg:m-auto lg:max-w-md lg:rounded-3xl">
        <div class="px-5 pt-2 lg:pt-5" style="padding-bottom:calc(20px + env(safe-area-inset-bottom))">
            <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-gray-200 lg:hidden" aria-hidden="true"></div>
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p id="feuille-offre-titre" class="text-lg font-bold text-gray-900">Faire une offre</p>
                    <p class="truncate text-sm text-gray-500">{{ $listing->title }} · prix affiché {{ number_format((float) $listing->price, 0, ',', ' ') }} €</p>
                </div>
                <button type="button" data-fermer-offre aria-label="Fermer"
                        class="grid h-11 w-11 shrink-0 place-items-center rounded-full text-xl text-gray-400 transition hover:bg-gray-100 hover:text-gray-600">✕</button>
            </div>

            <form method="POST" action="{{ route('offers.store', $listing) }}" class="mt-4 space-y-3" data-envoi-unique="Envoi de ton offre…">
                @csrf
                <div class="relative">
                    <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-lg font-bold text-teal-700">€</span>
                    <label for="offer_amount" class="sr-only">Montant de votre offre</label>
                    <input id="offer_amount" name="amount" type="number" step="1" min="1" inputmode="numeric" placeholder="Ex. {{ max(1, (int) round((float) $listing->price * 0.85)) }}" required
                           value="{{ old('amount') }}" @error('amount') aria-invalid="true" aria-describedby="offer_amount_erreur" @enderror
                           class="h-13 w-full rounded-xl border-2 bg-white py-3.5 pl-11 pr-4 text-lg font-semibold text-gray-900 shadow-sm outline-none transition placeholder:text-gray-400 focus:border-teal-600 focus:ring-4 focus:ring-teal-100 @error('amount') border-red-500 @else border-gray-200 @enderror">
                </div>
                @error('amount')
                    <p id="offer_amount_erreur" class="text-sm font-medium text-red-600">{{ $message }}</p>
                @enderror
                <label for="offer_message" class="sr-only">Message au vendeur</label>
                <textarea id="offer_message" name="message" rows="3" placeholder="Ajoutez un petit message au vendeur…"
                          class="w-full resize-none rounded-xl border-2 bg-white px-4 py-3 text-base text-gray-900 shadow-sm outline-none transition placeholder:text-gray-400 focus:border-teal-600 focus:ring-4 focus:ring-teal-100 @error('message') border-red-500 @else border-gray-200 @enderror">{{ old('message') }}</textarea>
                @error('message')
                    <p class="text-sm font-medium text-red-600">{{ $message }}</p>
                @enderror
                <button type="submit" class="min-h-[52px] w-full rounded-xl bg-gray-900 py-3.5 text-base font-semibold text-white shadow-sm transition hover:bg-black">
                    Envoyer mon offre
                </button>
                <p class="text-center text-xs text-gray-400">Le vendeur reçoit votre offre par message et peut l’accepter, la refuser ou faire une contre-offre.</p>
            </form>
        </div>
    </dialog>
@endif

{{-- Barre d'achat collante (mobile) : le prix et l'action principale sous le
     pouce dès l'arrivée sur la fiche. Elle remplace la barre de navigation du
     bas sur cette page, et s'efface quand l'encadré d'achat est à l'écran ou
     qu'une feuille est ouverte. --}}
@if($barreAchat)
    @push('head')
        <style>
            @media (max-width: 1023px) {
                body:has([data-barre-achat]) [data-barre-bas] { display: none; }
            }
            [data-barre-achat] { transition: transform .28s cubic-bezier(.2,.9,.3,1), opacity .2s; }
            [data-barre-achat]:not([data-visible]) { transform: translateY(calc(100% + 16px)); opacity: 0; pointer-events: none; }
            @media (prefers-reduced-motion: reduce) { [data-barre-achat] { transition: none; } }
        </style>
    @endpush
    <div data-barre-achat data-visible
         class="lg:hidden fixed inset-x-0 bottom-0 z-40 border-t border-gray-100 bg-white/95 px-2.5 pt-3 shadow-[0_-8px_24px_-12px_rgba(15,23,42,.25)] backdrop-blur-xl"
         style="padding-bottom:calc(12px + env(safe-area-inset-bottom))">
        <div class="mx-auto flex max-w-xl items-center gap-1.5">
            <div class="min-w-0 shrink-0 pl-0.5 pr-1">
                <p class="text-lg font-extrabold leading-tight text-gray-900">{{ $listing->price > 0 ? number_format((float) $listing->price, 0, ',', ' ') . ' €' : 'Gratuit' }}</p>
                @if($canBuyOnline)
                    <p class="text-[10px] font-semibold leading-tight text-teal-700">🛡️ Protégé</p>
                @endif
            </div>
            <div class="min-w-0 flex-1">
                @include('listings.partials.action-principale', [
                    'action' => $actionBarre,
                    'actionVisee' => $actionPrincipale,
                    'offreSpeciale' => $offreSpeciale,
                    'dansBarre' => true,
                    'classes' => 'flex h-[52px] w-full items-center justify-center gap-1.5 truncate rounded-2xl bg-teal-600 px-4 text-base font-bold text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-700 active:scale-[.98]',
                ])
            </div>
            @if($offreBarre)
                <button type="button" data-ouvrir-offre aria-haspopup="dialog" aria-controls="feuille-offre" aria-label="Faire une offre"
                        class="flex h-[52px] w-16 shrink-0 flex-col items-center justify-center rounded-2xl border-2 border-gray-900 text-[11px] font-bold leading-none text-gray-900 transition active:scale-[.98]">
                    <span class="text-lg leading-none" aria-hidden="true">🏷️</span>
                    <span class="mt-1" aria-hidden="true">Offre</span>
                </button>
            @elseif($actionBarre !== 'message')
                <a href="{{ auth()->check() ? route('account.messages.start', $listing) : route('login') }}" aria-label="Envoyer un message au vendeur"
                   class="grid h-[52px] w-[52px] shrink-0 place-items-center rounded-2xl border-2 border-teal-600 text-xl text-teal-700 transition active:scale-[.98]">💬</a>
            @endif
        </div>
    </div>
@endif

@if($barreAchat || $feuilleOffre)
    <script>
        (function () {
            var page = { signal: window.swpPage ? window.swpPage() : undefined };
            var barre = document.querySelector('[data-barre-achat]');
            var zone = document.querySelector('[data-zone-achat]');
            var feuille = document.getElementById('feuille-offre');
            var zoneVisible = false;

            function feuilleOuverte() {
                return !!document.querySelector('dialog[open]');
            }

            function majBarre() {
                if (!barre) return;
                var cacher = zoneVisible || feuilleOuverte();
                barre.toggleAttribute('data-visible', !cacher);
                barre.inert = cacher;
            }

            // L'encadré d'achat est à l'écran (au-dessus de la barre) : la barre s'efface.
            if (barre && zone && 'IntersectionObserver' in window) {
                var observateur = new IntersectionObserver(function (entrees) {
                    zoneVisible = entrees[entrees.length - 1].isIntersecting;
                    majBarre();
                }, { rootMargin: '0px 0px -96px 0px' });
                observateur.observe(zone);
                document.addEventListener('turbo:before-render', function () { observateur.disconnect(); }, { once: true });
            }

            function ouvrirOffre() {
                if (!feuille || feuille.open) return;
                if (typeof feuille.showModal === 'function') {
                    feuille.showModal();
                } else {
                    feuille.setAttribute('open', '');
                }
                feuille.classList.remove('swp-feuille-monte');
                void feuille.offsetWidth;
                feuille.classList.add('swp-feuille-monte');
                majBarre();
            }

            if (feuille) {
                feuille.addEventListener('close', majBarre);
                // Toucher le fond sombre : la feuille se ferme.
                feuille.addEventListener('click', function (e) {
                    if (e.target === feuille) feuille.close();
                });
                feuille.querySelectorAll('[data-fermer-offre]').forEach(function (b) {
                    b.addEventListener('click', function () { feuille.close(); });
                });
                // Glisser la feuille vers le bas (depuis la poignée / le haut) pour la fermer.
                var departY = null;
                feuille.addEventListener('touchstart', function (e) {
                    departY = (feuille.scrollTop <= 0 && e.touches.length === 1 && !e.target.closest('input, textarea, button')) ? e.touches[0].clientY : null;
                }, { passive: true });
                feuille.addEventListener('touchmove', function (e) {
                    if (departY === null) return;
                    var dy = Math.max(0, e.touches[0].clientY - departY);
                    feuille.style.transform = dy ? 'translateY(' + dy + 'px)' : '';
                }, { passive: true });
                feuille.addEventListener('touchend', function (e) {
                    if (departY === null) return;
                    var dy = e.changedTouches[0].clientY - departY;
                    feuille.style.transform = '';
                    departY = null;
                    if (dy > 90) feuille.close();
                });
                // Page gardée en cache par Turbo : la feuille est refermée avant.
                document.addEventListener('turbo:before-cache', function () { if (feuille.open) feuille.close(); }, { once: true });
                // L'offre envoyée était invalide : on rouvre la feuille sur l'erreur.
                if (feuille.hasAttribute('data-ouvrir-auto')) ouvrirOffre();
            }

            document.addEventListener('click', function (e) {
                if (e.target.closest('[data-ouvrir-offre]')) {
                    e.preventDefault();
                    ouvrirOffre();
                }
            }, page);

            majBarre();
        })();
    </script>
@endif

@if($listing->user)
    @include('partials.barre-lot', ['vendeur' => $listing->user])
@endif
@endsection
