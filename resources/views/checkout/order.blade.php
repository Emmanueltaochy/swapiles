@extends('layouts.app')

@section('title', 'Commande — Swap\'Îles')

{{-- Page à scripts lourds (paiement, photos, messagerie) : toujours ouverte
     par un rechargement complet, même si l'on y arrive sans recharger
     (redirection). Voir resources/js/app.js. --}}
@push('head')
    <meta name="turbo-visit-control" content="reload">
@endpush

@section('content')
@php
    $itemAmount = $itemAmount ?? ($offer ? (int) $offer->amount : (int) $listing->price);
    // Colissimo n'est proposé que si le VENDEUR a une adresse d'expédition :
    // une option qu'on ne peut pas honorer (pas d'origine d'envoi) est pire
    // que pas d'option du tout.
    $sellerHasAddress = filled($listing->user->address_line1 ?? null)
        || filled($listing->user->postal_code ?? null);
    $canColissimo = ($listing->requires_online_payment ?? false)
        && ($listing->allows_colissimo ?? false)
        && $sellerHasAddress;
    // Vendeur professionnel : retrait dans sa boutique et/ou sa propre livraison.
    $vendeurPro = $vendeurPro ?? null;
    $proRetrait = $vendeurPro && \App\Support\ComptePro::retraitBoutique($vendeurPro);
    $proLivraison = $vendeurPro && \App\Support\ComptePro::livraison($vendeurPro);
    $canHandDelivery = $proRetrait || ($listing->allows_hand_delivery ?? $listing->pickup_enabled ?? true);
    // Main propre présélectionnée par défaut (gratuite ; l'expédition coûte
    // souvent plus cher que l'article en intra-DOM).
    $defaultDelivery = old('delivery_method', $canHandDelivery ? 'hand_delivery' : ($proLivraison ? 'livraison_pro' : ($canColissimo ? 'colissimo' : '')));
    // Barre du bas (mobile) : total estimé = article + protection (comme sur la
    // fiche) + frais du mode de remise choisi. Le montant exact (port Colissimo,
    // crédit) est calculé à l'étape suivante, comme avant.
    $protectionEstimee = ($protectionOfferte ?? false) ? 0 : \App\Support\OrderPricing::fromEuros((float) $itemAmount)->protectionEuros();
    $totalEstime = (float) $itemAmount + $protectionEstimee;
@endphp

{{-- Tunnel d'achat : la barre de paiement remplace la barre de navigation du bas. --}}
@push('head')
    <style>@media (max-width: 1023px) { [data-barre-bas] { display: none; } }</style>
@endpush

<section class="bg-gray-50 min-h-screen py-8 sm:py-10">
    <div class="max-w-5xl mx-auto px-4 sm:px-6">

        <a href="{{ route('listings.show', $listing) }}" class="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-gray-500 hover:text-gray-700">
            ← Retour à l'annonce
        </a>

        <h1 class="mb-6 text-2xl sm:text-3xl font-bold text-gray-900">Vérifier ma commande</h1>

        @if($errors->any())
            <div class="mb-6 rounded-xl bg-red-50 p-4 text-sm font-medium text-red-700">
                Il manque des informations pour l'expédition. Corrige les champs en rouge ci-dessous.
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

            {{-- Article (1er mobile, à droite desktop, sticky) --}}
            <aside class="order-1 lg:order-2">
                <div class="lg:sticky lg:top-24 space-y-4">
                    <div class="rounded-2xl border border-gray-100 bg-white p-5 sm:p-6 shadow-sm">
                        <h2 class="mb-4 font-semibold text-gray-900">Article</h2>
                        <div class="flex gap-4">
                            <div class="h-28 w-24 shrink-0 overflow-hidden rounded-xl bg-gray-100">
                                @if($listing->images->first())
                                    <img src="{{ \App\Support\Vignette::url($listing->images->first()->url) }}" alt="{{ $listing->title }}" class="h-full w-full object-cover">
                                @else
                                    <div class="grid h-full w-full place-items-center text-4xl text-gray-300" aria-hidden="true">📦</div>
                                @endif
                            </div>
                            <div class="min-w-0">
                                <h3 class="font-semibold text-gray-900">{{ $listing->title }}</h3>
                                @if($vendeurPro)
                                    <p class="mt-1 text-sm text-gray-500">Vendu par <span class="font-semibold text-gray-700">{{ $vendeurPro->pro_raison_sociale }}</span></p>
                                    <span class="mt-1 inline-flex items-center gap-1 rounded-full bg-indigo-50 px-2 py-0.5 text-xs font-bold text-indigo-700">🏬 Vendeur professionnel</span>
                                @else
                                    <p class="mt-1 text-sm text-gray-500">Vendu par {{ $listing->user->name ?? 'un membre Swap’Îles' }}</p>
                                @endif
                                @if($offer)
                                    <p class="mt-3 text-xs font-semibold text-emerald-700">✅ Offre acceptée</p>
                                    <p class="text-sm text-gray-400 line-through">{{ number_format($listing->price, 0, ',', ' ') }} €</p>
                                @endif
                                <p class="mt-1 text-2xl font-bold text-teal-700">{{ number_format($itemAmount, 0, ',', ' ') }} €</p>
                            </div>
                        </div>

                        <div class="mt-5 space-y-2 border-t border-gray-100 pt-4 text-sm">
                            <div class="flex justify-between">
                                <span class="text-gray-500">Prix article</span>
                                <span class="font-semibold text-gray-900">{{ number_format($itemAmount, 0, ',', ' ') }} €</span>
                            </div>
                            @if($protectionOfferte ?? false)
                                <div class="flex justify-between">
                                    <span class="text-gray-500">Protection acheteur 🛡️</span>
                                    <span class="font-semibold text-emerald-700">offerte (parrainage) 🎁</span>
                                </div>
                                <p class="text-xs text-gray-400">Livraison calculée à l'étape suivante.</p>
                            @else
                                <p class="text-xs text-gray-400">Protection acheteur et livraison calculées à l'étape suivante.</p>
                            @endif
                        </div>
                    </div>
                </div>
            </aside>

            {{-- Mode de remise (2e mobile, à gauche desktop) --}}
            <div class="order-2 lg:order-1">
                <div class="rounded-2xl border border-gray-100 bg-white p-5 sm:p-6 shadow-sm">
                    <h2 class="mb-4 font-semibold text-gray-900">Mode de remise</h2>

                    <form method="POST" action="{{ route('checkout.start', $listing) }}" class="space-y-4" id="form-commande" data-envoi-unique="Préparation du paiement…">
                        @csrf
                        @if($offer)
                            <input type="hidden" name="offer" value="{{ $offer->id }}">
                        @endif

                        <div class="space-y-3">
                            @if($canHandDelivery)
                                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-4 transition has-[:checked]:border-teal-500 has-[:checked]:bg-teal-50/40">
                                    <input type="radio" name="delivery_method" value="hand_delivery" data-delivery data-frais="0"
                                           class="mt-1 text-teal-600 focus:ring-teal-500" @checked($defaultDelivery === 'hand_delivery')>
                                    <span class="min-w-0 flex-1">
                                        <span class="flex items-center justify-between gap-2">
                                            <span class="font-semibold text-gray-900">{{ $proRetrait ? '🏬 Retrait en boutique' : '🤝 Remise en main propre' }}</span>
                                            <span class="shrink-0 rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-bold text-emerald-800">Gratuit</span>
                                        </span>
                                        <span class="mt-1 block text-sm text-gray-500">
                                            @if($proRetrait)
                                                <span class="font-medium text-gray-700">{{ $vendeurPro->pro_adresse }}</span><br>Un code de retrait vous sera donné après le paiement.
                                            @else
                                                Rendez-vous proposé :
                                                <span class="font-medium text-gray-700">{{ $listing->hand_delivery_location ?: $listing->location_address ?: 'à définir avec le vendeur' }}</span>
                                            @endif
                                        </span>
                                    </span>
                                </label>
                            @endif

                            @if($proLivraison)
                                @php $prixLivPro = \App\Support\ComptePro::prixLivraison($vendeurPro); @endphp
                                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-4 transition has-[:checked]:border-teal-500 has-[:checked]:bg-teal-50/40">
                                    <input type="radio" name="delivery_method" value="livraison_pro" data-delivery data-frais="{{ (float) $prixLivPro }}"
                                           class="mt-1 text-teal-600 focus:ring-teal-500" @checked($defaultDelivery === 'livraison_pro')>
                                    <span class="min-w-0 flex-1">
                                        <span class="flex items-center justify-between gap-2">
                                            <span class="font-semibold text-gray-900">🚚 Livraison par la boutique</span>
                                            <span class="shrink-0 rounded-full {{ $prixLivPro > 0 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' }} px-2.5 py-0.5 text-xs font-bold">{{ $prixLivPro > 0 ? '+' . number_format($prixLivPro, 2, ',', ' ') . ' €' : 'Offerte' }}</span>
                                        </span>
                                        <span class="mt-1 block text-sm text-gray-500">Livrée chez vous par {{ $vendeurPro->pro_raison_sociale }}@if($vendeurPro->pro_livraison_delai) · {{ $vendeurPro->pro_livraison_delai }}@endif.</span>
                                    </span>
                                </label>
                            @endif

                            @if($canColissimo)
                                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-4 transition has-[:checked]:border-teal-500 has-[:checked]:bg-teal-50/40">
                                    <input type="radio" name="delivery_method" value="colissimo" data-delivery data-frais=""
                                           class="mt-1 text-teal-600 focus:ring-teal-500" @checked($defaultDelivery === 'colissimo')>
                                    <span class="min-w-0 flex-1">
                                        <span class="flex items-center justify-between gap-2">
                                            <span class="font-semibold text-gray-900">📦 Livraison Colissimo</span>
                                            <span class="shrink-0 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-bold text-amber-800">Frais en plus</span>
                                        </span>
                                        <span class="mt-1 block text-sm text-gray-500">Livraison à domicile. Le <span class="font-medium text-gray-700">tarif réel</span> (selon poids et destination) s'affiche avant le paiement — aucun montant caché.</span>
                                    </span>
                                </label>
                            @endif

                            @if($relayPoints->isNotEmpty())
                                @php $relayFee = (float) config('pricing.relay_fee', 3.00); @endphp
                                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-4 transition has-[:checked]:border-teal-500 has-[:checked]:bg-teal-50/40">
                                    <input type="radio" name="delivery_method" value="relay" data-delivery data-relay data-frais="{{ $relayFee }}"
                                           class="mt-1 text-teal-600 focus:ring-teal-500" @checked($defaultDelivery === 'relay')>
                                    <span class="min-w-0 flex-1">
                                        <span class="flex items-center justify-between gap-2">
                                            <span class="font-semibold text-gray-900">🏪 Point relais</span>
                                            <span class="shrink-0 rounded-full bg-teal-100 px-2.5 py-0.5 text-xs font-bold text-teal-800">+{{ number_format($relayFee, 2, ',', ' ') }} €</span>
                                        </span>
                                        <span class="mt-1 block text-sm text-gray-500">Retire ton colis chez un commerçant partenaire, quand tu veux, dans un lieu neutre. Paiement sécurisé jusqu'au retrait.</span>
                                    </span>
                                </label>
                            @endif
                        </div>

                        {{-- Choix du point relais (affiché seulement si Point relais) --}}
                        @if($relayPoints->isNotEmpty())
                            @php
                                $relayGeo = $relayPoints->map(function ($rp) {
                                    $c = $rp->coordinates();
                                    return $c ? [
                                        'id' => $rp->id,
                                        'name' => $rp->name,
                                        'address' => $rp->fullAddress(),
                                        'lat' => $c[0],
                                        'lng' => $c[1],
                                    ] : null;
                                })->filter()->values();
                            @endphp
                            <div id="relay-select-block" class="space-y-2 rounded-xl border border-gray-100 bg-gray-50 p-4 {{ $defaultDelivery === 'relay' ? '' : 'hidden' }}">
                                <label for="relay_point_id" class="block text-sm font-semibold text-gray-700">Point relais <span class="text-red-600">*</span></label>
                                <p class="text-xs text-gray-500">Choisis le point relais le plus proche de chez toi — clique un repère sur la carte ou utilise la liste.</p>

                                @if($relayGeo->isNotEmpty())
                                    <div id="relay-map" class="h-56 w-full overflow-hidden rounded-xl border border-gray-200 bg-gray-100"
                                         data-points='@json($relayGeo)'></div>
                                @endif

                                <select id="relay_point_id" name="relay_point_id"
                                        class="w-full rounded-xl bg-white px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-teal-100 border @error('relay_point_id') border-red-500 ring-2 ring-red-100 @else border-gray-200 focus:border-teal-500 @enderror">
                                    <option value="">— Choisir un point relais —</option>
                                    @foreach($relayPoints as $rp)
                                        <option value="{{ $rp->id }}" @selected((string) old('relay_point_id') === (string) $rp->id)>
                                            {{ $rp->name }}@if($rp->city) — {{ $rp->city }}@endif @if($rp->estPartenaire()) · 🤝 Partenaire @endif
                                        </option>
                                    @endforeach
                                </select>
                                @error('relay_point_id')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                                <p class="text-xs text-gray-400">Tu recevras un code de retrait à présenter au commerçant.</p>
                            </div>

                            @if($relayGeo->isNotEmpty())
                                @include('partials.leaflet')
                                <script>
                                    swpLeaflet(function () {
                                        var el = document.getElementById('relay-map');
                                        var select = document.getElementById('relay_point_id');
                                        if (!el || el._leaflet_id || typeof L === 'undefined') return;

                                        var points;
                                        try { points = JSON.parse(el.dataset.points); } catch (e) { return; }
                                        if (!points || !points.length) return;

                                        var map = L.map(el, { scrollWheelZoom: false });
                                        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                                            maxZoom: 18, attribution: '© OpenStreetMap'
                                        }).addTo(map);

                                        var markers = {}, bounds = [];
                                        points.forEach(function (p) {
                                            var m = L.marker([p.lat, p.lng]).addTo(map);
                                            var html = '<strong>' + p.name + '</strong>'
                                                + (p.address ? '<br>' + p.address : '')
                                                + '<br><button type="button" data-relay="' + p.id
                                                + '" class="relay-pick" style="margin-top:6px;padding:4px 10px;background:#0d9488;color:#fff;border:none;border-radius:8px;font-weight:700;cursor:pointer;">Choisir ce relais</button>';
                                            m.bindPopup(html);
                                            markers[p.id] = m;
                                            bounds.push([p.lat, p.lng]);
                                        });

                                        if (bounds.length === 1) { map.setView(bounds[0], 14); }
                                        else { map.fitBounds(bounds, { padding: [30, 30] }); }

                                        function selectRelay(id) {
                                            if (select) { select.value = String(id); select.dispatchEvent(new Event('change')); }
                                            if (markers[id]) { markers[id].openPopup(); }
                                        }

                                        // Clic sur le bouton « Choisir » dans le popup.
                                        map.on('popupopen', function (e) {
                                            var btn = e.popup.getElement().querySelector('.relay-pick');
                                            if (btn) btn.addEventListener('click', function () { selectRelay(btn.dataset.relay); });
                                        });

                                        // Sélection depuis la liste -> ouvre le repère correspondant.
                                        if (select) {
                                            select.addEventListener('change', function () {
                                                var m = markers[select.value];
                                                if (m) { map.panTo(m.getLatLng()); m.openPopup(); }
                                            });
                                            if (select.value && markers[select.value]) { markers[select.value].openPopup(); }
                                        }

                                        // Recalcule la taille quand le bloc devient visible.
                                        var relayBlock = document.getElementById('relay-select-block');
                                        if (relayBlock) {
                                            new MutationObserver(function () {
                                                if (!relayBlock.classList.contains('hidden')) {
                                                    setTimeout(function () { map.invalidateSize(); }, 50);
                                                }
                                            }).observe(relayBlock, { attributes: true, attributeFilter: ['class'] });
                                        }
                                    });
                                </script>
                            @endif
                        @endif

                        {{-- Adresse (affichée seulement pour une livraison) --}}
                        @if($canColissimo || $proLivraison)
                            <div id="colissimo-address-block" class="space-y-3 rounded-xl border border-gray-100 bg-gray-50 p-4 {{ in_array($defaultDelivery, ['colissimo', 'livraison_pro'], true) ? '' : 'hidden' }}">
                                <p class="font-semibold text-gray-900">Informations de livraison</p>
                                <p class="text-xs text-gray-400">Les champs marqués d'un <span class="text-red-600">*</span> sont obligatoires.</p>
                                <input type="hidden" name="colissimo_delivery_type" value="home">

                                <div data-field>
                                    <label for="buyer_full_name" class="mb-1 block text-sm font-semibold text-gray-700">Nom complet <span class="text-red-600">*</span></label>
                                    <input id="buyer_full_name" name="buyer_full_name" value="{{ old('buyer_full_name', auth()->user()->name) }}" autocomplete="name" @error('buyer_full_name') aria-invalid="true" @enderror
                                           class="w-full rounded-xl bg-white px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-teal-100 border @error('buyer_full_name') border-red-500 ring-2 ring-red-100 @else border-gray-200 focus:border-teal-500 @enderror">
                                    @error('buyer_full_name')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                                </div>

                                <div data-field>
                                    <label for="buyer_phone" class="mb-1 block text-sm font-semibold text-gray-700">Téléphone <span class="text-red-600">*</span></label>
                                    <input id="buyer_phone" name="buyer_phone" value="{{ old('buyer_phone', auth()->user()->phone ?? '') }}" autocomplete="tel" inputmode="tel" @error('buyer_phone') aria-invalid="true" @enderror
                                           class="w-full rounded-xl bg-white px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-teal-100 border @error('buyer_phone') border-red-500 ring-2 ring-red-100 @else border-gray-200 focus:border-teal-500 @enderror">
                                    @error('buyer_phone')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                                </div>

                                <div data-field>
                                    <label for="shipping_address_line1" class="mb-1 block text-sm font-semibold text-gray-700">Adresse <span class="text-red-600">*</span></label>
                                    <input id="shipping_address_line1" name="shipping_address_line1" value="{{ old('shipping_address_line1', auth()->user()->address_line1 ?? '') }}" autocomplete="address-line1" @error('shipping_address_line1') aria-invalid="true" @enderror
                                           class="w-full rounded-xl bg-white px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-teal-100 border @error('shipping_address_line1') border-red-500 ring-2 ring-red-100 @else border-gray-200 focus:border-teal-500 @enderror">
                                    @error('shipping_address_line1')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                                </div>

                                <div data-field>
                                    <label for="shipping_address_line2" class="mb-1 block text-sm font-semibold text-gray-700">Complément d'adresse</label>
                                    <input id="shipping_address_line2" name="shipping_address_line2" value="{{ old('shipping_address_line2', auth()->user()->address_line2 ?? '') }}" autocomplete="address-line2"
                                           class="w-full rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-100">
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div data-field>
                                        <label for="shipping_postal_code" class="mb-1 block text-sm font-semibold text-gray-700">Code postal <span class="text-red-600">*</span></label>
                                        <input id="shipping_postal_code" name="shipping_postal_code" value="{{ old('shipping_postal_code', auth()->user()->postal_code ?? '') }}" autocomplete="postal-code" inputmode="numeric" @error('shipping_postal_code') aria-invalid="true" @enderror
                                               class="w-full rounded-xl bg-white px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-teal-100 border @error('shipping_postal_code') border-red-500 ring-2 ring-red-100 @else border-gray-200 focus:border-teal-500 @enderror">
                                        @error('shipping_postal_code')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                                    </div>
                                    <div data-field>
                                        <label for="shipping_city" class="mb-1 block text-sm font-semibold text-gray-700">Ville <span class="text-red-600">*</span></label>
                                        <input id="shipping_city" name="shipping_city" value="{{ old('shipping_city', auth()->user()->city ?? '') }}" autocomplete="address-level2" @error('shipping_city') aria-invalid="true" @enderror
                                               class="w-full rounded-xl bg-white px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-teal-100 border @error('shipping_city') border-red-500 ring-2 ring-red-100 @else border-gray-200 focus:border-teal-500 @enderror">
                                        @error('shipping_city')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                                    </div>
                                </div>

                                <div data-field>
                                    <label for="shipping_territory" class="mb-1 block text-sm font-semibold text-gray-700">Territoire de livraison <span class="text-red-600">*</span></label>
                                    <select id="shipping_territory" name="shipping_territory" required @error('shipping_territory') aria-invalid="true" @enderror
                                            class="w-full rounded-xl bg-white px-4 py-3 text-sm outline-none focus:ring-2 focus:ring-teal-100 border @error('shipping_territory') border-red-500 ring-2 ring-red-100 @else border-gray-200 focus:border-teal-500 @enderror">
                                        <option value="reunion" @selected(old('shipping_territory', auth()->user()->territoire ?? 'reunion') === 'La Réunion' || old('shipping_territory', auth()->user()->territoire ?? 'reunion') === 'reunion')>La Réunion</option>
                                        <option value="guyane" @selected(old('shipping_territory', auth()->user()->territoire ?? '') === 'Guyane' || old('shipping_territory') === 'guyane')>Guyane</option>
                                        <option value="martinique" @selected(old('shipping_territory', auth()->user()->territoire ?? '') === 'Martinique' || old('shipping_territory') === 'martinique')>Martinique</option>
                                        <option value="guadeloupe" @selected(old('shipping_territory', auth()->user()->territoire ?? '') === 'Guadeloupe' || old('shipping_territory') === 'guadeloupe')>Guadeloupe</option>
                                        <option value="mayotte" @selected(old('shipping_territory', auth()->user()->territoire ?? '') === 'Mayotte' || old('shipping_territory') === 'mayotte')>Mayotte</option>
                                        <option value="metropole" @selected(old('shipping_territory') === 'metropole')>France métropolitaine</option>
                                        <option value="international" @selected(old('shipping_territory') === 'international')>International</option>
                                    </select>
                                    @error('shipping_territory')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                                    <input type="hidden" name="shipping_country" value="France">
                                </div>
                            </div>
                        @endif

                        @if(($creditDisponible ?? 0) > 0)
                            <label class="flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
                                <input type="hidden" name="utiliser_credit" value="0">
                                <input type="checkbox" name="utiliser_credit" value="1" checked class="mt-0.5 h-5 w-5 rounded border-emerald-300 text-emerald-600 focus:ring-emerald-500">
                                <span><strong>Utiliser mon crédit Swap’Îles 💚</strong> ({{ number_format($creditDisponible / 100, 2, ',', ' ') }} € disponibles)<br>
                                    <span class="text-xs text-emerald-800">Déduit du total ; il reste au minimum 0,50 € à payer par carte.</span></span>
                            </label>
                        @endif

                        @if($vendeurPro)
                            @include('partials.pro-mentions', ['pro' => $vendeurPro])
                        @endif

                        {{-- Sur téléphone, c'est la barre du bas qui soumet ce formulaire. --}}
                        <button type="submit" class="hidden w-full rounded-xl bg-teal-600 px-6 py-4 font-semibold text-white shadow-sm transition hover:bg-teal-700 focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:ring-offset-2 lg:block">
                            Continuer vers le paiement
                        </button>

                        <p class="text-center text-xs text-gray-400">🔒 Paiement sécurisé à l'étape suivante</p>
                    </form>
                </div>
            </div>

        </div>
    </div>
</section>

{{-- Barre du bas (mobile) : total + bouton sous le pouce. Le bouton soumet le
     formulaire ci-dessus (attribut form=) : même envoi, même validation. --}}
<div data-barre-paiement class="lg:hidden fixed inset-x-0 bottom-0 z-40 border-t border-gray-100 bg-white/95 px-3 pt-3 shadow-[0_-8px_24px_-12px_rgba(15,23,42,.25)] backdrop-blur-xl"
     style="padding-bottom:calc(12px + env(safe-area-inset-bottom))">
    <div class="mx-auto flex max-w-xl items-center gap-3">
        <div class="min-w-0 shrink-0">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Total</p>
            <p class="text-lg font-extrabold leading-tight text-gray-900"><span data-total-commande data-base="{{ $totalEstime }}">{{ number_format($totalEstime, 2, ',', ' ') }}</span> €</p>
            <p class="text-[10px] leading-tight text-gray-500" data-total-detail>protection incluse</p>
        </div>
        <button type="submit" form="form-commande" data-cta-paiement
                class="flex h-[52px] min-w-0 flex-1 items-center justify-center rounded-2xl bg-teal-600 px-3 text-[15px] font-bold text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-700 active:scale-[.98]">
            Continuer vers le paiement
        </button>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Afficher le bloc adresse uniquement quand "Colissimo" est sélectionné,
    // et le sélecteur de point relais uniquement quand "Point relais" l'est.
    const addressBlock = document.getElementById('colissimo-address-block');
    const relayBlock = document.getElementById('relay-select-block');
    const radios = document.querySelectorAll('[data-delivery]');

    // GA4 : entrée dans le tunnel (point 11).
    window.SWP && window.SWP.ga4('begin_checkout', {
        currency: 'EUR',
        value: {{ (float) $itemAmount }},
        items: [{ item_id: '{{ $listing->id }}', item_name: @json($listing->title), price: {{ (float) $itemAmount }} }]
    });

    // Barre du bas : total estimé selon le mode de remise choisi.
    const totalEl = document.querySelector('[data-total-commande]');
    const detailEl = document.querySelector('[data-total-detail]');
    const euros = (n) => n.toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const majTotal = function () {
        if (!totalEl) return;
        const base = parseFloat(totalEl.dataset.base) || 0;
        const selected = document.querySelector('[data-delivery]:checked');
        const frais = selected ? selected.dataset.frais : '0';
        if (frais === '' || frais === undefined) {
            totalEl.textContent = euros(base);
            if (detailEl) detailEl.textContent = '+ port Colissimo';
            return;
        }
        totalEl.textContent = euros(base + (parseFloat(frais) || 0));
        if (detailEl) detailEl.textContent = (parseFloat(frais) || 0) > 0 ? 'livraison et protection incluses' : 'protection incluse';
    };
    majTotal();

    if (radios.length) {
        const sync = function () {
            const selected = document.querySelector('[data-delivery]:checked');
            const value = selected ? selected.value : null;
            if (addressBlock) addressBlock.classList.toggle('hidden', value !== 'colissimo' && value !== 'livraison_pro');
            if (relayBlock) relayBlock.classList.toggle('hidden', value !== 'relay');
        };
        // GA4 : choix du mode de livraison (point 11).
        const trackShipping = function () {
            const selected = document.querySelector('[data-delivery]:checked');
            if (selected && window.SWP) {
                const tier = selected.value === 'colissimo' ? 'Colissimo'
                    : (selected.value === 'relay' ? 'Point relais' : 'Main propre');
                window.SWP.ga4('add_shipping_info', {
                    currency: 'EUR',
                    value: {{ (float) $itemAmount }},
                    shipping_tier: tier
                });
            }
        };
        radios.forEach(r => r.addEventListener('change', function () { sync(); trackShipping(); majTotal(); }));
        sync();
    }

    // Défilement automatique vers le PREMIER champ en erreur (indispensable sur
    // mobile où le champ fautif est souvent hors écran), puis focus.
    const firstInvalid = document.querySelector('[aria-invalid="true"]');
    if (firstInvalid) {
        if (addressBlock) addressBlock.classList.remove('hidden');
        firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
        setTimeout(() => firstInvalid.focus({ preventScroll: true }), 300);
    }
});
</script>
@endsection
