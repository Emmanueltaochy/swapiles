{{--
    Vitrine d'un vendeur pro sur sa page boutique : ouvert / fermé en ce
    moment, horaires, adresse avec carte, boutons Appeler / WhatsApp /
    Itinéraire, modes de remise. Réglée par le pro dans « Ma vitrine ».
--}}
@php
    $etat = \App\Support\Horaires::etat($pro->pro_horaires, $pro->territoire);
    $aujourdhui = \App\Support\Horaires::cleJour(now()->toImmutable()->setTimezone(\App\Support\Horaires::fuseau($pro->territoire)));
    $appel = $pro->pro_telephone_public ? \App\Support\Telephone::lienAppel($pro->pro_telephone) : null;
    $whatsapp = $pro->pro_whatsapp ? \App\Support\Telephone::international($pro->pro_telephone) : null;
    $carte = $pro->pro_latitude !== null && $pro->pro_longitude !== null;
    $itineraire = $carte
        ? 'https://www.google.com/maps/dir/?api=1&destination=' . $pro->pro_latitude . ',' . $pro->pro_longitude
        : ($pro->pro_adresse ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($pro->pro_adresse) : null);
    $retrait = \App\Support\ComptePro::retraitBoutique($pro);
    $livraison = \App\Support\ComptePro::livraison($pro);
    $bouton = 'inline-flex min-h-11 flex-1 items-center justify-center gap-1 whitespace-nowrap rounded-xl px-3 text-sm font-bold sm:flex-none sm:px-4';
@endphp
@if($etat || $pro->pro_adresse || $appel || $whatsapp)
<section class="mt-6 overflow-hidden rounded-2xl border border-indigo-100 bg-white shadow-sm" aria-labelledby="vitrine-titre" data-vitrine-pro>
    <div class="p-4 sm:p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="vitrine-titre" class="text-base font-extrabold text-gray-900">🏬 La boutique</h2>
            @if($etat)
                <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-bold {{ $etat['ouvert'] ? 'bg-emerald-50 text-emerald-800' : 'bg-gray-100 text-gray-700' }}">
                    <span class="h-2 w-2 rounded-full {{ $etat['ouvert'] ? 'bg-emerald-500' : 'bg-gray-400' }}" aria-hidden="true"></span>
                    {{ $etat['texte'] }}
                </span>
            @endif
        </div>

        @if($pro->pro_adresse)
            <p class="mt-2 text-sm text-gray-700">📍 {{ $pro->pro_adresse }}</p>
        @endif

        @if($retrait || $livraison)
            <div class="mt-2 flex flex-wrap gap-1.5 text-xs font-semibold">
                @if($retrait)<span class="rounded-full bg-teal-50 px-2.5 py-1 text-teal-800">✅ Retrait gratuit en boutique</span>@endif
                @if($livraison)<span class="rounded-full bg-teal-50 px-2.5 py-1 text-teal-800">🚚 Livraison par la boutique</span>@endif
            </div>
        @endif

        @if($appel || $whatsapp || $itineraire)
            <div class="mt-3 flex flex-wrap gap-2">
                @if($appel)
                    <a href="{{ $appel }}" class="{{ $bouton }} bg-teal-600 text-white hover:bg-teal-700">📞 Appeler</a>
                @endif
                @if($whatsapp)
                    <a href="https://wa.me/{{ $whatsapp }}?text={{ rawurlencode('Bonjour, je vous contacte depuis votre boutique Swap’Îles.') }}" target="_blank" rel="noopener"
                       class="{{ $bouton }} bg-[#25D366] text-white hover:brightness-95">💬 WhatsApp</a>
                @endif
                @if($itineraire)
                    <a href="{{ $itineraire }}" target="_blank" rel="noopener" class="{{ $bouton }} border border-gray-200 bg-white text-gray-800 hover:bg-gray-50">🧭 Itinéraire</a>
                @endif
            </div>
        @endif

        @if($pro->pro_horaires)
            <details class="mt-3 rounded-xl bg-gray-50 px-3 py-2" @if(! $etat) open @endif>
                <summary class="flex min-h-9 cursor-pointer items-center text-sm font-semibold text-gray-800">🕘 Horaires d’ouverture</summary>
                <dl class="mt-1 space-y-1 pb-1 text-sm">
                    @foreach(\App\Support\Horaires::JOURS as $cle => $jour)
                        <div class="flex justify-between gap-3 {{ $cle === $aujourdhui ? 'font-bold text-gray-900' : 'text-gray-600' }}">
                            <dt>{{ $jour }}@if($cle === $aujourdhui) <span class="text-xs font-semibold text-teal-700">(aujourd’hui)</span>@endif</dt>
                            <dd class="text-right">{{ \App\Support\Horaires::jourTexte($pro->pro_horaires[$cle] ?? null) }}</dd>
                        </div>
                    @endforeach
                </dl>
            </details>
        @endif
    </div>

    @if($carte)
        <div id="vitrine-carte" class="h-48 w-full border-t border-gray-100 bg-gray-100"
             data-lat="{{ $pro->pro_latitude }}" data-lng="{{ $pro->pro_longitude }}" data-label="{{ $pro->pro_raison_sociale ?: $pro->name }}"
             role="img" aria-label="Carte : {{ $pro->pro_adresse }}"></div>
        @include('partials.leaflet')
        <script>
            swpLeaflet(function () {
                var el = document.getElementById('vitrine-carte');
                if (!el || el._leaflet_id || typeof L === 'undefined') return;
                var pos = [parseFloat(el.dataset.lat), parseFloat(el.dataset.lng)];
                var map = L.map(el, { scrollWheelZoom: false, dragging: !L.Browser.mobile, tap: false }).setView(pos, 16);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(map);
                L.circleMarker(pos, { radius: 10, color: '#ffffff', weight: 3, fillColor: '#0f766e', fillOpacity: 1 })
                    .addTo(map).bindPopup(el.dataset.label || '');
            });
        </script>
    @endif
</section>
@endif
