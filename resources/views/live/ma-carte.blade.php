@extends('layouts.app')

@section('title', 'Ma carte pour les lives — Swap’Îles')
@section('robots', 'noindex, nofollow')

@section('content')
@php $u = auth()->user(); @endphp
<section class="mx-auto max-w-lg px-4 py-8">
    <a href="{{ route('live.index') }}" class="text-sm font-bold text-teal-700">← Les lives</a>
    <h1 class="mt-3 text-2xl font-black text-gray-900 sm:text-3xl">💳 Ma carte pour les lives</h1>
    <p class="mt-1 text-gray-600">Enregistre ta carte une fois : pendant les lives, tu achètes et tu enchéris d’un geste, sans ressaisir quoi que ce soit.</p>

    @include('live.partials.compte-a-rebours', ['classe' => 'mt-6 rounded-3xl bg-teal-950 p-5', 'clair' => false])

    <div class="mt-6 rounded-3xl border border-gray-100 bg-white p-5 shadow-sm">
        @if($u->encheres_carte_pm)
            <p class="text-lg font-extrabold text-gray-900">✅ Tu es prêt !</p>
            <p class="mt-1 text-gray-700">Carte enregistrée : <b>{{ $u->encheres_carte_libelle ?: 'carte bancaire' }}</b></p>
            <p class="mt-1 text-sm text-gray-500">Tu peux la remplacer ci-dessous, ou la retirer.</p>
            <form method="POST" action="{{ route('live.carte.retirer') }}" class="mt-2" onsubmit="return confirm('Retirer ta carte ? Tu ne pourras plus enchérir ni acheter en un geste avant d’en enregistrer une nouvelle.')">
                @csrf
                <button class="text-sm font-bold text-red-700 underline">Retirer ma carte</button>
            </form>
        @endif

        <ul class="{{ $u->encheres_carte_pm ? 'mt-4 border-t border-gray-100 pt-4' : '' }} space-y-2 text-sm text-gray-700">
            <li>✅ Ton offre <b>t’engage</b> : si tu as la meilleure offre et que le vendeur accepte, l’article va dans ton <b>panier du live</b>, au prix de ton offre : aucun frais en plus.</li>
            <li>🧺 Tes achats et enchères gagnées sont <b>payés en une seule fois</b>, à la fin du live.</li>
            <li>💳 <b>Rien n’est débité maintenant</b> : tu ne paies que ce que tu achètes ou gagnes.</li>
            <li>🔒 Ta carte est gardée par <b>Stripe</b>, notre prestataire de paiement : Swap’Îles ne voit jamais son numéro.</li>
        </ul>

        <div data-zone-carte class="mt-5">
            <div data-element class="min-h-[120px]"><p class="py-8 text-center text-sm text-gray-500">Chargement du formulaire sécurisé…</p></div>
            <p data-erreur class="mt-2 hidden rounded-xl bg-red-50 px-3 py-2 text-sm font-semibold text-red-700"></p>
            <p data-succes class="mt-2 hidden rounded-xl bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-800"></p>
            <p class="mt-3 text-xs text-gray-500">En enregistrant ta carte, tu autorises Swap’Îles, via Stripe, à la débiter des enchères que tu remportes et des achats en un geste que tu confirmes, selon les <a href="{{ route('legal.cgv') }}#carte" class="font-semibold text-teal-700 underline">CGV (articles 9 et 10)</a>.</p>
            <button type="button" data-enregistrer disabled class="mt-4 w-full rounded-full bg-teal-600 py-3.5 text-base font-extrabold text-white active:scale-[.98] disabled:opacity-60">
                {{ $u->encheres_carte_pm ? 'Remplacer ma carte' : 'Enregistrer ma carte' }}
            </button>
        </div>
    </div>
</section>

<script>
(function () {
    var zone = document.querySelector('[data-zone-carte]');
    if (!zone) return;
    var bouton = zone.querySelector('[data-enregistrer]'), erreur = zone.querySelector('[data-erreur]'), succes = zone.querySelector('[data-succes]');
    var jeton = document.querySelector('meta[name="csrf-token"]').content;
    function poster(url, donnees) {
        return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': jeton }, body: JSON.stringify(donnees || {}) });
    }
    function montrer(el, t) { el.textContent = t; el.classList.toggle('hidden', !t); }
    var stripe, elements;
    var script = document.createElement('script');
    script.src = 'https://js.stripe.com/v3/';
    script.onerror = function () { montrer(erreur, 'Le formulaire sécurisé ne se charge pas. Vérifie ta connexion. (code : stripe_js)'); };
    script.onload = function () {
        poster(@json(route('live.enchere.carte.preparer', [], false))).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw { code: j.code || ('http_' + r.status) }; return j; });
        }).then(function (j) {
            stripe = Stripe(j.cle);
            elements = stripe.elements({ clientSecret: j.client_secret, appearance: { variables: { colorPrimary: '#0d9488', borderRadius: '12px' } } });
            zone.querySelector('[data-element]').innerHTML = '';
            elements.create('payment', { wallets: { applePay: 'never', googlePay: 'never' } }).mount(zone.querySelector('[data-element]'));
            bouton.disabled = false;
        }).catch(function (err) { montrer(erreur, 'Le paiement est indisponible pour le moment. Réessaie dans un instant. (code : ' + ((err && (err.code || err.message)) || 'inconnu') + ')'); });
    };
    document.head.appendChild(script);

    bouton.addEventListener('click', function () {
        if (!stripe) return;
        bouton.disabled = true; montrer(erreur, ''); var libelle = bouton.textContent; bouton.textContent = 'Vérification de la carte…';
        stripe.confirmSetup({ elements: elements, redirect: 'if_required', confirmParams: { return_url: location.href } })
            .then(function (res) {
                if (res.error) throw { message: res.error.message };
                return poster(@json(route('live.enchere.carte.confirmer', [], false)), { setup_intent: res.setupIntent.id }).then(function (r) { return r.json(); });
            })
            .then(function (j) {
                if (!j.ok) throw { message: j.message };
                montrer(succes, '✅ Carte ' + j.carte + ' enregistrée : tu es prêt pour les lives !');
                zone.querySelector('[data-element]').classList.add('hidden');
                bouton.classList.add('hidden');
            })
            .catch(function (err) { montrer(erreur, (err && err.message) || 'La carte n’a pas pu être enregistrée.'); bouton.disabled = false; bouton.textContent = libelle; });
    });
})();
</script>
@endsection
