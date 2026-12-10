@extends('layouts.app')

@php
    $fee = number_format($merchantFee, 0, ',', ' ');
    $joursMin = (int) $conditions['jours_min'];
    $heuresMin = rtrim(rtrim(number_format((float) $conditions['heures_min'], 1, ',', ''), '0'), ',');
    $capaciteMin = (int) $conditions['capacite_min'];
    $poidsMax = rtrim(rtrim(number_format((float) config('relais.poids_max_kg', 15), 1, ',', ''), '0'), ',');
@endphp

@section('title', 'Devenir point relais — des clients en plus dans votre commerce | Swap\'Îles')
@section('meta_description', 'Devenez point relais Swap\'Îles : les membres de votre île déposent et retirent leurs colis chez vous. ' . $fee . ' € par colis, du passage en boutique, zéro investissement. Candidature en 5 minutes.')

@section('content')

{{-- 1. ACCROCHE : ce que le commerçant y gagne, tout de suite --}}
<section class="relative overflow-hidden bg-teal-950">
    <img src="{{ asset('images/relais-accueil.jpg') }}" alt="Commerçant remettant un colis à une cliente dans sa boutique"
         class="absolute inset-0 h-full w-full object-cover -scale-x-100" fetchpriority="high">
    <div class="absolute inset-0 bg-gradient-to-r from-teal-950/95 via-teal-950/80 to-teal-900/30"></div>
    <div class="relative max-w-6xl mx-auto px-4 py-14 sm:py-24">
        <div class="max-w-xl text-white">
            <span class="inline-flex items-center gap-2 rounded-full bg-white/15 px-4 py-1.5 text-sm font-semibold backdrop-blur">🏪 Commerçants des îles</span>
            <h1 class="mt-5 text-3xl sm:text-5xl font-extrabold leading-tight">Des clients en plus qui poussent votre porte.</h1>
            <p class="mt-4 text-base sm:text-lg text-teal-50/90">
                Devenez point relais Swap'Îles : les membres de votre quartier déposent et récupèrent leurs colis chez vous.
                <strong class="text-white">{{ $fee }} € par colis</strong>, du passage en boutique, et <strong class="text-white">0 € à investir</strong>.
            </p>
            <div class="mt-8 flex flex-col sm:flex-row gap-3">
                <a href="#candidature" data-suivi="devenir"
                   class="w-full sm:w-auto rounded-2xl bg-white px-7 py-3.5 text-center font-extrabold text-teal-800 shadow-lg hover:bg-teal-50 transition">
                    Je deviens point relais
                </a>
                <a href="#gains" data-suivi="comment"
                   class="w-full sm:w-auto rounded-2xl border border-white/40 px-7 py-3.5 text-center font-bold text-white hover:bg-white/10 transition">
                    Combien je peux gagner ?
                </a>
            </div>
            <p class="mt-4 text-sm text-teal-100/80">Gratuit · sans engagement · réponse sous 48 h</p>
        </div>
    </div>
</section>

{{-- 2. PREUVE : il y a déjà du monde --}}
<section class="bg-white border-b border-gray-100">
    <div class="max-w-5xl mx-auto px-4 py-8 grid grid-cols-3 gap-4 text-center">
        <div>
            <p class="text-2xl sm:text-4xl font-extrabold text-teal-700">{{ $membres >= 100 ? '+' . number_format($membres, 0, ',', ' ') : '5' }}</p>
            <p class="mt-1 text-xs sm:text-sm font-semibold text-gray-500">{{ $membres >= 100 ? 'membres Swap’Îles' : 'îles : Réunion, Antilles, Guyane, Mayotte' }}</p>
        </div>
        <div>
            <p class="text-2xl sm:text-4xl font-extrabold text-teal-700">{{ $fee }} €</p>
            <p class="mt-1 text-xs sm:text-sm font-semibold text-gray-500">par colis remis</p>
        </div>
        <div>
            <p class="text-2xl sm:text-4xl font-extrabold text-teal-700">0 €</p>
            <p class="mt-1 text-xs sm:text-sm font-semibold text-gray-500">d’investissement</p>
        </div>
    </div>
    @if($showStats)
        <p class="pb-6 text-center text-sm text-gray-500">
            Déjà <strong>{{ number_format($parcelsDelivered, 0, ',', ' ') }} colis</strong> remis par nos {{ number_format($activeRelays, 0, ',', ' ') }} commerçants partenaires,
            soit <strong>{{ number_format($merchantEarned, 0, ',', ' ') }} €</strong> reversés.
        </p>
    @endif
</section>

{{-- 3. CE QUE ÇA RAPPORTE À VOTRE COMMERCE --}}
<section class="bg-gray-50">
    <div class="max-w-6xl mx-auto px-4 py-14 sm:py-16">
        <h2 class="text-center text-2xl sm:text-3xl font-extrabold text-gray-900">Ce que ça change pour votre commerce</h2>
        <p class="mt-3 text-center mx-auto max-w-2xl text-gray-500">Un colis, c'est surtout quelqu'un qui entre chez vous.</p>

        <div class="mt-10 grid grid-cols-1 md:grid-cols-2 gap-6 items-center">
            <div class="overflow-hidden rounded-3xl shadow-lg">
                <img src="{{ asset('images/relais-vente-en-plus.jpg') }}" alt="Une cliente venue chercher son colis achète aussi à la caisse"
                     class="h-64 w-full object-cover sm:h-80" loading="lazy">
            </div>
            <div class="space-y-5">
                <div class="flex gap-4">
                    <div class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-teal-100 text-2xl">🚶</div>
                    <div>
                        <h3 class="font-extrabold text-gray-900">Du passage, sans publicité</h3>
                        <p class="mt-1 text-sm text-gray-600">Chaque dépôt et chaque retrait, c'est une personne de plus dans votre boutique. Beaucoup en profitent pour acheter une boisson, un journal, un petit cadeau.</p>
                    </div>
                </div>
                <div class="flex gap-4">
                    <div class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-teal-100 text-2xl">💶</div>
                    <div>
                        <h3 class="font-extrabold text-gray-900">{{ $fee }} € par colis, versés chaque mois</h3>
                        <p class="mt-1 text-sm text-gray-600">Virement mensuel dès {{ number_format((float) config('relais.versement_minimum', 10), 0, ',', ' ') }} €. Nous faisons la facture à votre place : rien à rédiger.</p>
                    </div>
                </div>
                <div class="flex gap-4">
                    <div class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-teal-100 text-2xl">📍</div>
                    <div>
                        <h3 class="font-extrabold text-gray-900">Votre commerce mis en avant</h3>
                        <p class="mt-1 text-sm text-gray-600">Nom, adresse et horaires affichés sur la carte des points relais et proposés aux acheteurs de votre secteur, sur le site et l'appli.</p>
                    </div>
                </div>
                <div class="flex gap-4">
                    <div class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-teal-100 text-2xl">🔒</div>
                    <div>
                        <h3 class="font-extrabold text-gray-900">Zéro argent à manipuler, zéro risque</h3>
                        <p class="mt-1 text-sm text-gray-600">Tout est payé en ligne avant le dépôt. Vous gardez le colis et le remettez contre un code. Arrêt quand vous voulez.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- 4. SIMULATEUR DE GAINS --}}
<section id="gains" class="bg-white scroll-mt-20">
    <div class="max-w-3xl mx-auto px-4 py-14 sm:py-16">
        <h2 class="text-center text-2xl sm:text-3xl font-extrabold text-gray-900">Combien ça peut vous rapporter ?</h2>
        <div class="mt-8 rounded-3xl border border-teal-100 bg-teal-50/60 p-6 sm:p-8" data-simulateur data-tarif="{{ $merchantFee }}">
            <label for="sim-colis" class="block text-sm font-bold text-gray-700">
                Colis remis par semaine : <span class="text-teal-700" data-sim-colis>10</span>
            </label>
            <input id="sim-colis" type="range" min="2" max="60" step="1" value="10" class="mt-3 w-full accent-teal-700" data-sim-curseur>
            <div class="mt-6 grid grid-cols-2 gap-4 text-center">
                <div class="rounded-2xl bg-white p-4 shadow-sm">
                    <p class="text-3xl font-extrabold text-teal-700" data-sim-euros>43 €</p>
                    <p class="mt-1 text-xs font-semibold text-gray-500">de commissions par mois</p>
                </div>
                <div class="rounded-2xl bg-white p-4 shadow-sm">
                    <p class="text-3xl font-extrabold text-teal-700" data-sim-visites>86</p>
                    <p class="mt-1 text-xs font-semibold text-gray-500">passages en boutique par mois</p>
                </div>
            </div>
            <p class="mt-4 text-center text-xs text-gray-500">
                Estimation : {{ $fee }} € par colis remis, et 2 passages par colis (dépôt du vendeur, retrait de l'acheteur).
                Le nombre de colis dépend de l'activité de votre quartier.
            </p>
        </div>
    </div>
</section>

{{-- 5. COMMENT ÇA MARCHE --}}
<section id="comment-ca-marche" class="bg-gray-50">
    <div class="max-w-6xl mx-auto px-4 py-14 sm:py-16">
        <h2 class="text-center text-2xl sm:text-3xl font-extrabold text-gray-900">Simple comme un code</h2>
        <p class="mt-3 text-center mx-auto max-w-2xl text-gray-500">Depuis votre téléphone, dans votre espace relais. Moins de 30 secondes par colis.</p>

        <div class="mt-10 grid grid-cols-1 md:grid-cols-3 gap-5">
            <div class="overflow-hidden rounded-3xl border border-gray-100 bg-white shadow-sm">
                <img src="{{ asset('images/relais-etagere.jpg') }}" alt="Colis rangés sur une étagère derrière le comptoir" class="h-44 w-full object-cover" loading="lazy">
                <div class="p-6">
                    <p class="text-xs font-extrabold uppercase tracking-wide text-teal-700">Étape 1</p>
                    <h3 class="mt-1 font-extrabold text-gray-900">📥 Le vendeur dépose</h3>
                    <p class="mt-1.5 text-sm text-gray-500">Vous confirmez la réception d'un clic et rangez le colis dans votre coin dédié.</p>
                </div>
            </div>
            <div class="overflow-hidden rounded-3xl border border-gray-100 bg-white shadow-sm">
                <img src="{{ asset('images/relais-code.jpg') }}" alt="Le commerçant saisit le code de retrait sur son téléphone" class="h-44 w-full object-cover" loading="lazy">
                <div class="p-6">
                    <p class="text-xs font-extrabold uppercase tracking-wide text-teal-700">Étape 2</p>
                    <h3 class="mt-1 font-extrabold text-gray-900">📤 L'acheteur retire</h3>
                    <p class="mt-1.5 text-sm text-gray-500">Il vous donne son code de retrait, vous le saisissez, vous lui remettez le colis. C'est tout.</p>
                </div>
            </div>
            <div class="overflow-hidden rounded-3xl border border-gray-100 bg-white shadow-sm">
                <div class="grid h-44 place-items-center bg-gradient-to-br from-teal-600 to-emerald-700 text-white">
                    <div class="text-center">
                        <p class="text-5xl font-extrabold">+{{ $fee }} €</p>
                        <p class="mt-1 text-sm font-semibold text-teal-50">à chaque colis remis</p>
                    </div>
                </div>
                <div class="p-6">
                    <p class="text-xs font-extrabold uppercase tracking-wide text-teal-700">Étape 3</p>
                    <h3 class="mt-1 font-extrabold text-gray-900">💶 Vous êtes payé</h3>
                    <p class="mt-1.5 text-sm text-gray-500">Votre solde grandit à chaque colis, versé par virement chaque mois.</p>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- 6. CE QU'ON VOUS DEMANDE (transparence : ce sont les règles vérifiées) --}}
<section class="bg-white">
    <div class="max-w-3xl mx-auto px-4 py-14 sm:py-16">
        <h2 class="text-center text-2xl sm:text-3xl font-extrabold text-gray-900">Qui peut devenir point relais ?</h2>
        <p class="mt-3 text-center text-gray-500">Pour que les membres trouvent toujours porte ouverte :</p>
        <ul class="mt-8 space-y-3">
            @foreach([
                ['🏪', 'Un commerce ouvert au public', 'Avec un SIRET actif (épicerie, tabac, boutique, pressing, station…).'],
                ['🕘', 'Ouvert au moins ' . $joursMin . ' jours sur 7' . ($conditions['samedi_obligatoire'] ? ', samedi compris' : ''), 'Et au moins ' . $heuresMin . ' h par semaine, pour que chacun puisse passer après le travail ou le week-end.'],
                ['📦', 'Un petit coin pour ' . $capaciteMin . ' colis ou plus', 'Une étagère derrière le comptoir suffit. Colis de ' . $poidsMax . ' kg maximum.'],
                ['📱', 'Un téléphone ou un ordinateur', 'Pour confirmer les dépôts et saisir les codes de retrait.'],
            ] as [$icone, $titre, $texte])
                <li class="flex gap-4 rounded-2xl border border-gray-100 bg-gray-50 p-4">
                    <span class="text-2xl">{{ $icone }}</span>
                    <div>
                        <p class="font-bold text-gray-900">{{ $titre }}</p>
                        <p class="text-sm text-gray-600">{{ $texte }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</section>

{{-- 7. CANDIDATURE --}}
@include('relay.partials.candidature')

{{-- 8. QUESTIONS FRÉQUENTES --}}
<section class="bg-white">
    <div class="max-w-3xl mx-auto px-4 py-14 sm:py-16">
        <h2 class="text-center text-2xl sm:text-3xl font-extrabold text-gray-900">Questions fréquentes</h2>
        <div class="mt-8 space-y-3">
            @foreach([
                ['Est-ce que ça me coûte quelque chose ?', 'Non. C\'est 100 % gratuit : aucun matériel, aucun abonnement, aucune commission prélevée sur vous. Vous êtes rémunéré, pas l\'inverse.'],
                ['Combien de temps pour être validé ?', 'Nous vérifions votre dossier (entreprise, adresse, horaires, photos) et vous répondons sous 48 h ouvrées. Une fois validé, vous recevez un lien vers votre espace relais : vous acceptez la charte et votre commerce apparaît aussitôt sur la carte.'],
                ['Dois-je encaisser de l\'argent ?', 'Jamais. L\'acheteur paie en ligne avant même le dépôt. Vous gardez le colis et le remettez contre un code de retrait.'],
                ['Comment suis-je payé ?', 'Vous gagnez ' . $fee . ' € par colis remis. Le solde est visible à tout moment dans votre espace relais et vous est versé par virement chaque mois, dès ' . number_format((float) config('relais.versement_minimum', 10), 0, ',', ' ') . ' €. Nous faisons la facture à votre place (autofacturation).'],
                ['Et si un colis est perdu ou abîmé ?', 'L\'acheteur est toujours remboursé tout de suite par la protection acheteur Swap\'Îles. Si le colis a été perdu dans votre commerce ou remis sans code, seul le prix réel de l\'article peut vous être retenu (' . number_format((float) config('relais.plafond_responsabilite', 100), 0, ',', ' ') . ' € maximum par colis), et uniquement sur vos commissions. En cas de vol avec effraction ou de sinistre, rien ne vous est demandé sur justificatif.'],
                ['Combien de temps je garde un colis ?', 'L\'acheteur a ' . (int) config('relais.delai_garde_jours', 10) . ' jours pour venir le chercher. Ensuite, le vendeur vient le récupérer. Colis de ' . $poidsMax . ' kg maximum.'],
                ['Suis-je engagé ?', 'Non. Vous arrêtez quand vous voulez, sans frais, avec un préavis de ' . (int) config('relais.preavis_jours', 15) . ' jours pour les colis en stock.'],
            ] as [$q, $a])
                <details class="group rounded-2xl border border-gray-100 bg-white p-5">
                    <summary class="flex cursor-pointer items-center justify-between gap-3 font-bold text-gray-900 list-none [&::-webkit-details-marker]:hidden">
                        {{ $q }}
                        <span class="shrink-0 text-teal-700 transition group-open:rotate-45">＋</span>
                    </summary>
                    <p class="mt-3 text-sm text-gray-600">{{ $a }}</p>
                </details>
            @endforeach
        </div>
        <p class="mt-6 text-center text-sm text-gray-500">
            Toutes les règles sont dans la <a href="{{ route('relay.charte') }}" class="font-semibold text-teal-700 underline-offset-2 hover:underline">charte des points relais</a>.
        </p>
    </div>
</section>

<script>
// Simulateur de gains : colis par semaine → commissions et passages par mois.
(function () {
    var bloc = document.querySelector('[data-simulateur]');
    if (!bloc) return;
    var tarif = parseFloat(bloc.dataset.tarif) || 1;
    var curseur = bloc.querySelector('[data-sim-curseur]');
    function majSimulateur() {
        var n = parseInt(curseur.value, 10) || 0;
        var parMois = n * 52 / 12;
        bloc.querySelector('[data-sim-colis]').textContent = n;
        bloc.querySelector('[data-sim-euros]').textContent = Math.round(parMois * tarif).toLocaleString('fr-FR') + ' €';
        bloc.querySelector('[data-sim-visites]').textContent = Math.round(parMois * 2).toLocaleString('fr-FR');
    }
    curseur.addEventListener('input', majSimulateur);
    majSimulateur();
})();
</script>

@if(\App\Http\Controllers\ProspectionRelaisController::prospectSuivi())
    {{-- Commerce venu d'un mail de prospection : boutons touchés et lecture notés dans son suivi. --}}
    <script>
    (function () {
        const url = '{{ route('relais.prospection.action') }}';
        const jeton = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const deja = {};
        function noter(a) {
            if (deja[a]) return;
            deja[a] = true;
            const d = new FormData();
            d.append('a', a);
            d.append('_token', jeton);
            if (navigator.sendBeacon) navigator.sendBeacon(url, d);
            else fetch(url, { method: 'POST', body: d, credentials: 'same-origin', keepalive: true });
        }
        document.querySelectorAll('[data-suivi]').forEach(function (el) {
            el.addEventListener('click', function () { noter(el.dataset.suivi); });
        });
        document.querySelector('[data-suivi-formulaire]')?.addEventListener('focusin', function () { noter('formulaire'); });
        window.addEventListener('scroll', function () {
            const vu = (window.scrollY + window.innerHeight) / Math.max(1, document.documentElement.scrollHeight);
            if (vu > 0.5) noter('moitie');
            if (vu > 0.92) noter('bas');
        }, { passive: true, signal: window.swpPage ? window.swpPage() : undefined });
    })();
    </script>
@endif
@endsection
