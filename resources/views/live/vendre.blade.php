@extends('layouts.app')

@section('title', 'Vendre en live sur Swap’Îles — particuliers et pros')
@section('meta_description', 'Lancez votre live depuis votre téléphone : vos articles en vidéo, des enchères en direct, le paiement sécurisé et la remise près de chez vous. Pour les particuliers comme pour les pros.')

@section('content')
@php
    $nb = fn ($n) => number_format((int) $n, 0, ',', ' ');
    $membre = auth()->user();
    $peutLancer = \App\Support\LiveAcces::peutAnimer($membre);
    $peutDemander = \App\Support\InteretLive::peutDemander($membre);
    $enAttente = $membre?->live_demande_statut === 'en_attente';
    $tauxPro = round((float) config('pricing.pro_commission_rate', 0.05) * 100, 1);
    // Frais en live, retenus sur le vendeur (l'acheteur paie le prix annoncé).
    $fraisLive = str_replace('.', ',', round((float) config('pricing.live_commission_rate', 0.10) * 100, 1)) . ' % + '
        . \App\Support\TableauDeBord::euros((float) config('pricing.live_commission_fixe', 0.30));
    $protection = round((float) config('pricing.protection_rate', 0.10) * 100);
    $protectionMax = \App\Support\TableauDeBord::euros((float) config('pricing.protection_cap', 15));
@endphp

{{-- Bouton principal, selon qui regarde la page. --}}
@php
    $cta = function (string $classes) use ($membre, $peutLancer, $peutDemander, $enAttente) {
        if ($peutLancer) {
            return '<a href="' . e(route('live.create')) . '" class="' . $classes . '">🎥 Lancer mon live</a>';
        }
        if (! $membre) {
            return '<a href="' . e(route('register')) . '" class="' . $classes . '">Créer mon compte et vendre en live</a>';
        }
        if ($enAttente) {
            return '<span class="' . $classes . ' cursor-default opacity-90">⏳ Demande envoyée : réponse très vite</span>';
        }
        if ($peutDemander) {
            return '<form method="POST" action="' . e(route('live.demande')) . '" class="w-full sm:w-auto">' . csrf_field()
                . '<button class="w-full ' . $classes . '">🙋 Je veux vendre en live</button></form>';
        }

        return '';
    };
@endphp

{{-- 1. Accueil : l'écran d'un live, tel que le voient les acheteurs --}}
<section class="relative overflow-hidden bg-teal-950 text-white">
    {{-- Les montagnes de La Réunion, sous un voile bleu-vert pour lire le texte --}}
    <img src="{{ asset('images/pro/hero-montagnes.webp') }}" alt="" class="absolute inset-0 h-full w-full object-cover" aria-hidden="true">
    <div class="absolute inset-0 bg-gradient-to-br from-teal-950/90 via-teal-900/75 to-emerald-950/80" aria-hidden="true"></div>

    <div class="relative mx-auto grid max-w-6xl items-center gap-10 px-4 py-12 sm:py-20 lg:grid-cols-[1.1fr_1fr]">
        <div class="text-center lg:text-left">
            <span class="inline-flex items-center gap-2 rounded-full bg-red-500 px-4 py-1.5 text-sm font-extrabold">
                <span class="h-2 w-2 animate-pulse rounded-full bg-white" aria-hidden="true"></span> EN DIRECT
            </span>
            <h1 class="mt-5 text-4xl font-black leading-[1.05] sm:text-6xl">
                Vends en live.<br><span class="text-teal-300">Ton île est connectée.</span>
            </h1>
            <p class="mx-auto mt-5 max-w-xl text-base text-teal-50/90 sm:text-lg lg:mx-0">
                Ton téléphone suffit. Tu montres tes articles en vidéo, tu réponds aux questions en direct,
                et tes acheteurs achètent au prix fixe ou font monter les enchères. Vide-dressing ou boutique : c’est pour tout le monde.
            </p>
            <div class="mt-8 flex flex-col items-center gap-3 sm:flex-row lg:justify-start sm:justify-center">
                {!! $cta('inline-flex w-full items-center justify-center rounded-2xl bg-white px-7 py-4 text-base font-extrabold text-teal-900 shadow-xl hover:bg-teal-50 sm:w-auto sm:whitespace-nowrap') !!}
                <a href="{{ route('live.index') }}" class="w-full rounded-2xl border border-white/30 px-7 py-4 text-center font-bold text-white hover:bg-white/10 sm:w-auto sm:whitespace-nowrap">📅 Voir les prochains lives</a>
            </div>
            @include('live.partials.compte-a-rebours', ['classe' => 'mt-8'])
            <p class="mt-4 text-sm text-teal-100/80">Lancer un live est gratuit · {{ $fraisLive }} par article vendu · aucun frais pour l’acheteur</p>
        </div>

        {{-- Téléphone : un live avec une enchère en cours --}}
        <div class="mx-auto w-full max-w-[250px] sm:max-w-[270px]" aria-hidden="true">
            <div class="relative aspect-[9/19] overflow-hidden rounded-[2.2rem] border-[6px] border-gray-950 bg-gray-900 shadow-2xl ring-1 ring-white/10">
                <img src="{{ asset('images/pro/live-vendeuse.webp') }}" alt="" class="absolute inset-0 h-full w-full object-cover object-[45%_center]">
                <div class="absolute inset-x-0 top-0 h-24 bg-gradient-to-b from-black/60 to-transparent"></div>
                <div class="absolute inset-x-0 bottom-0 h-3/5 bg-gradient-to-t from-black/85 via-black/40 to-transparent"></div>

                <div class="absolute inset-x-0 top-0 flex items-center gap-2 p-3 pt-4">
                    <span class="grid h-7 w-7 place-items-center rounded-full bg-teal-600 text-[10px] font-bold text-white ring-2 ring-white">L</span>
                    <span class="min-w-0 truncate text-[11px] font-extrabold text-white">Lina · Vide-dressing</span>
                    <span class="ml-auto shrink-0 rounded-md bg-red-600 px-1.5 py-0.5 text-[10px] font-extrabold text-white">LIVE</span>
                    <span class="rounded-md bg-black/45 px-1.5 py-0.5 text-[10px] font-bold text-white">👁 214</span>
                </div>

                <div class="absolute bottom-[7.6rem] left-2.5 right-12 space-y-1.5 text-[10px] leading-tight">
                    <p class="flex items-center gap-1.5 text-white"><span class="grid h-5 w-5 shrink-0 place-items-center rounded-full bg-pink-500 text-[9px] font-bold">S</span><span><b class="block text-white/70">Sarah</b>La taille ? 😍</span></p>
                    <p class="flex items-center gap-1.5"><span class="grid h-5 w-5 shrink-0 place-items-center rounded-full bg-amber-500 text-[9px] font-bold text-white">K</span><span><b class="block text-white/70">Kévin</b><b class="text-teal-300">a enchéri 24 €</b></span></p>
                </div>

                <div class="swp-coeurs pointer-events-none absolute bottom-[7.6rem] right-1 h-32 w-11">
                    @foreach([['❤️', 0, 4], ['💚', 0.6, 16], ['🩵', 1.2, 8], ['❤️', 1.8, 20], ['💛', 2.4, 6]] as [$c, $delai, $x])
                        <span class="swp-coeur" style="left:{{ $x }}px;animation-delay:{{ $delai }}s">{{ $c }}</span>
                    @endforeach
                </div>

                <div class="absolute inset-x-2.5 bottom-2.5 space-y-1.5">
                    <p class="w-fit rounded-full bg-black/55 px-2 py-0.5 text-[10px] font-bold text-white">🔨 Kévin est en tête !</p>
                    <div class="flex items-center gap-2 text-white">
                        <img src="{{ asset('images/pro/live-basket.webp') }}" alt="" class="h-9 w-9 rounded-lg bg-white object-contain p-0.5">
                        <span class="min-w-0 flex-1 truncate text-[10px] font-bold">Baskets montantes · 40</span>
                        <span class="text-right"><b class="block text-sm leading-none">24 €</b><b class="swp-chrono text-[10px] text-red-300">00:07</b></span>
                    </div>
                    <div class="rounded-full bg-teal-400 py-1.5 text-center text-[11px] font-black text-teal-950">Enchérir 26 € ››</div>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- 2. Chiffres réels --}}
<section class="border-b border-gray-100 bg-white">
    <div class="mx-auto grid max-w-4xl grid-cols-3 gap-4 px-4 py-8 text-center">
        <div><p class="text-2xl font-black text-teal-700 sm:text-3xl">{{ $nb($membres) }}</p><p class="text-xs font-semibold text-gray-500 sm:text-sm">membres sur Swap’Îles</p></div>
        <div><p class="text-2xl font-black text-teal-700 sm:text-3xl">{{ $nb($annonces) }}</p><p class="text-xs font-semibold text-gray-500 sm:text-sm">articles en vente</p></div>
        <div><p class="text-2xl font-black text-teal-700 sm:text-3xl">0 €</p><p class="text-xs font-semibold text-gray-500 sm:text-sm">pour lancer un live</p></div>
    </div>
</section>

{{-- Acheteurs : être prêt le jour J --}}
<section class="bg-white">
    <div class="mx-auto max-w-3xl px-4 pb-4 pt-8">
        <p class="mb-2 text-center text-sm font-extrabold uppercase tracking-wider text-gray-500">Tu viens pour acheter ?</p>
        @include('live.partials.prepare-toi')
        <a href="{{ route('live.index') }}" class="mt-3 flex w-full items-center justify-center gap-2 rounded-2xl border-2 border-teal-700 px-6 py-3.5 font-extrabold text-teal-800 hover:bg-teal-50">
            📅 Voir les prochains lives
            @if(\App\Support\LancementLive::avant())<span class="rounded-full bg-amber-300 px-2 py-0.5 text-[11px] font-extrabold text-amber-950">bientôt disponibles</span>@endif
        </a>
    </div>
</section>

{{-- 3. Pour qui --}}
<section class="bg-gray-50">
    <div class="mx-auto max-w-5xl px-4 py-14">
        <h2 class="text-center text-2xl font-black text-gray-900 sm:text-4xl">Fait pour toi, que tu vendes un peu ou beaucoup</h2>
        <div class="mt-8 grid gap-4 sm:grid-cols-2">
            <div class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-gray-100">
                <p class="text-4xl" aria-hidden="true">👗</p>
                <h3 class="mt-3 text-xl font-extrabold text-gray-900">Particuliers</h3>
                <p class="mt-1 text-sm text-gray-600">Vide ton dressing, la chambre des enfants ou ton garage en une soirée, au lieu d’attendre des semaines qu’une annonce parte.</p>
                <ul class="mt-4 space-y-2 text-sm text-gray-700">
                    <li>✅ <b>Le prix que tu annonces est le prix payé</b> : aucun frais pour l’acheteur</li>
                    <li>✅ Les enchères font monter les prix des pièces recherchées</li>
                    <li>✅ Un rendez-vous unique pour remettre tous les articles</li>
                </ul>
            </div>
            <div class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-gray-100">
                <p class="text-4xl" aria-hidden="true">🏪</p>
                <h3 class="mt-3 text-xl font-extrabold text-gray-900">Boutiques et pros</h3>
                <p class="mt-1 text-sm text-gray-600">Ta boutique ouverte à toute l’île, le soir, depuis ton comptoir. Nouveautés, fins de série, ventes privées : tes clients te voient et achètent en direct.</p>
                <ul class="mt-4 space-y-2 text-sm text-gray-700">
                    <li>✅ <b>{{ $fraisLive }}</b> par article vendu en live, aucun frais pour tes clients</li>
                    <li>✅ Retrait dans ta boutique ou livraison par toi</li>
                    <li>✅ Le replay continue de vendre après le direct</li>
                </ul>
            </div>
        </div>
    </div>
</section>

{{-- 4. Comment ça marche --}}
<section id="comment" class="bg-white">
    <div class="mx-auto max-w-5xl px-4 py-14">
        <h2 class="text-center text-2xl font-black text-gray-900 sm:text-4xl">Ton premier live en 3 étapes</h2>
        <ol class="mt-10 grid gap-6 sm:grid-cols-3">
            @foreach([
                ['📸', 'Prépare', 'Choisis les articles à présenter et, pour chacun, prix fixe ou enchère. Indique comment les acheteurs les récupèrent.'],
                ['🎥', 'Passe en direct', 'Un bouton, et tu es en live. Tes abonnés sont prévenus. Tu montres, tu réponds au chat, tu lances les enchères.'],
                ['💸', 'Encaisse', 'Tu acceptes la meilleure offre : l’acheteur est débité tout de suite. L’argent t’est versé une fois l’article remis.'],
            ] as $i => [$icone, $titre, $texte])
                <li class="relative rounded-3xl bg-teal-50/60 p-6 text-center">
                    <span class="absolute -top-3 left-1/2 grid h-7 w-7 -translate-x-1/2 place-items-center rounded-full bg-teal-700 text-sm font-black text-white">{{ $i + 1 }}</span>
                    <p class="text-4xl" aria-hidden="true">{{ $icone }}</p>
                    <h3 class="mt-2 text-lg font-extrabold text-gray-900">{{ $titre }}</h3>
                    <p class="mt-1 text-sm text-gray-600">{{ $texte }}</p>
                </li>
            @endforeach
        </ol>
    </div>
</section>

{{-- 5. Enchères --}}
<section class="bg-gray-950 text-white">
    <div class="mx-auto grid max-w-5xl items-center gap-8 px-4 py-14 lg:grid-cols-2">
        <div>
            <p class="text-sm font-extrabold uppercase tracking-wider text-amber-300">🔨 Nouveau</p>
            <h2 class="mt-2 text-3xl font-black sm:text-4xl">Les enchères en direct</h2>
            <p class="mt-3 text-white/80">Tu fixes un prix de départ et une durée (30 s, 1 min ou 2 min). Les acheteurs font monter le prix, le chrono tourne, et c’est toi qui acceptes la meilleure offre à la fin.</p>
            <ul class="mt-5 space-y-2.5 text-sm text-white/90">
                <li>⏱️ <b>Dernières secondes</b> : une offre au dernier moment rajoute 10 secondes, pour que tout le monde ait sa chance</li>
                <li>💳 <b>Paiement automatique</b> : la carte du gagnant est enregistrée avant sa première offre et débitée à la fin du live, en une fois pour tout ce qu’il a acheté</li>
                <li>🙋 <b>Pré-enchères</b> : tes abonnés peuvent placer une offre avant même le début</li>
                <li>🛡️ <b>Mauvais payeurs écartés</b> : deux enchères gagnées sans payer, et c’est fini pour eux</li>
            </ul>
        </div>
        <div class="grid grid-cols-2 gap-3 text-center">
            @foreach([['💶', 'Prix fixe', 'Le premier qui achète l’emporte'], ['🔨', 'Enchère', 'Le prix monte en direct'], ['🔀', 'Au choix', 'Certains articles en enchère, d’autres non'], ['🎬', 'Exclusivités', 'Des articles dévoilés seulement en live']] as [$i, $t, $d])
                <div class="rounded-2xl bg-white/5 p-4 ring-1 ring-white/10">
                    <p class="text-3xl" aria-hidden="true">{{ $i }}</p>
                    <p class="mt-1 font-extrabold">{{ $t }}</p>
                    <p class="text-xs text-white/70">{{ $d }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- 6. Remise des articles --}}
<section class="bg-white">
    <div class="mx-auto max-w-5xl px-4 py-14">
        <h2 class="text-center text-2xl font-black text-gray-900 sm:text-4xl">La remise, pensée pour nos îles</h2>
        <p class="mx-auto mt-2 max-w-2xl text-center text-gray-600">Pas besoin de poster des colis : tu choisis ce qui t’arrange, l’acheteur choisit avant d’enchérir et paie tout en une fois.</p>
        <div class="mt-8 grid gap-4 sm:grid-cols-3">
            @foreach([
                ['🤝', 'Rendez-vous', 'Un lieu, une heure : tous tes acheteurs du live au même endroit. Gratuit.'],
                ['📦', 'Point relais', 'Tu déposes au commerce choisi par l’acheteur, près de chez lui.'],
                ['🚗', 'Ta livraison', 'Tu livres toi-même, gratuitement ou au prix que tu fixes : payé une seule fois par live.'],
            ] as [$i, $t, $d])
                <div class="rounded-3xl border border-gray-100 p-6 text-center">
                    <p class="text-4xl" aria-hidden="true">{{ $i }}</p>
                    <h3 class="mt-2 text-lg font-extrabold text-gray-900">{{ $t }}</h3>
                    <p class="mt-1 text-sm text-gray-600">{{ $d }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- 7. Tout est inclus --}}
<section class="bg-gray-50">
    <div class="mx-auto max-w-5xl px-4 py-14">
        <h2 class="text-center text-2xl font-black text-gray-900 sm:text-4xl">Tout est inclus</h2>
        <div class="mt-8 grid grid-cols-2 gap-3 sm:grid-cols-4">
            @foreach([
                ['💬', 'Chat en direct'], ['❤️', 'Cœurs et réactions'], ['🔔', 'Abonnés prévenus'], ['📤', 'Partage du live'],
                ['🛡️', 'Protection acheteur'], ['💳', 'Paiement sécurisé'], ['🎞️', 'Replay'], ['📱', 'Depuis ton téléphone'],
            ] as [$i, $t])
                <div class="rounded-2xl bg-white p-4 text-center shadow-sm ring-1 ring-gray-100">
                    <p class="text-2xl" aria-hidden="true">{{ $i }}</p>
                    <p class="mt-1 text-sm font-bold text-gray-800">{{ $t }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- 8. Questions fréquentes --}}
<section class="bg-white">
    <div class="mx-auto max-w-3xl px-4 py-14">
        <h2 class="text-center text-2xl font-black text-gray-900 sm:text-4xl">Questions fréquentes</h2>
        <div class="mt-8 divide-y divide-gray-100 rounded-3xl border border-gray-100">
            @foreach([
                ['Combien ça coûte ?', 'Lancer un live est gratuit. Pendant le live, l’acheteur paie exactement le prix annoncé, sans frais (la protection acheteur est comprise). Swap’Îles retient ' . $fraisLive . ' par article vendu sur ce que tu reçois, que tu sois particulier ou pro. Exemple : article vendu 10 €, tu reçois ' . \App\Support\TableauDeBord::euros(\App\Support\OrderPricing::live(1000, 0, 0, false)->sellerEuros()) . '.'],
                ['De quoi ai-je besoin ?', 'De ton téléphone et d’une bonne connexion (wifi ou 4G). Tout se passe dans l’appli ou sur le site Swap’Îles.'],
                ['Quand suis-je payé ?', 'Chaque acheteur paie tous ses articles en une seule fois à la fin du live, avec sa carte enregistrée. L’argent t’est versé sur ton portefeuille Swap’Îles une fois l’article remis, comme pour une vente classique.'],
                ['Et si le gagnant d’une enchère ne paie pas ?', 'Sa carte est enregistrée avant sa première offre et débitée à la fin du live pour tout ce qu’il a gagné. Si sa banque refuse, il a 15 minutes pour payer ; sinon l’article est proposé à la 2e meilleure offre.'],
                ['Je suis obligé d’accepter la meilleure offre ?', 'Non. À la fin du chrono, c’est toi qui acceptes la vente ou qui gardes l’article.'],
                ['Les enchères, c’est légal ?', 'Oui. Swap’Îles met en relation acheteurs et vendeurs : c’est le vendeur qui accepte l’offre de son choix, la plateforme ne vend rien elle-même.'],
            ] as [$q, $r])
                <details class="group p-5">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-extrabold text-gray-900">
                        {{ $q }}<span class="text-xl text-teal-700 transition group-open:rotate-45" aria-hidden="true">+</span>
                    </summary>
                    <p class="mt-2 text-sm text-gray-600">{{ $r }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>

{{-- 9. Appel final --}}
<section id="contact" class="bg-gradient-to-br from-teal-900 to-emerald-800 text-white">
    <div class="mx-auto max-w-3xl px-4 py-16 text-center">
        <h2 class="text-3xl font-black sm:text-5xl">Prêt pour ton premier live ?</h2>
        <p class="mt-3 text-teal-50/90">On t’accompagne pour le premier : préparation des articles, annonce à tes abonnés, et un essai avant le jour J.</p>
        <div class="mt-8 flex flex-col items-center justify-center gap-3 sm:flex-row">
            {!! $cta('inline-flex w-full items-center justify-center rounded-2xl bg-white px-7 py-4 font-extrabold text-teal-900 shadow-lg hover:bg-teal-50 sm:w-auto') !!}
            <a href="https://wa.me/262692323233?text={{ rawurlencode('Bonjour, je voudrais vendre en live sur Swap’Îles.') }}" class="w-full rounded-2xl bg-emerald-500 px-7 py-4 font-extrabold text-white shadow-lg hover:bg-emerald-400 sm:w-auto">💬 Une question ? WhatsApp</a>
        </div>
    </div>
</section>

<style>
    .swp-coeur { position: absolute; bottom: 0; font-size: 16px; opacity: 0; animation: swp-coeur 3.5s ease-out infinite; filter: drop-shadow(0 2px 3px rgba(0,0,0,.3)); }
    @keyframes swp-coeur {
        0% { transform: translateY(0) scale(.6); opacity: 0; }
        15% { opacity: 1; transform: translateY(-14px) scale(1); }
        100% { transform: translateY(-120px) scale(.9) rotate(12deg); opacity: 0; }
    }
    .swp-chrono { animation: swp-chrono 1s steps(1) infinite; }
    @keyframes swp-chrono { 50% { opacity: .45; } }
    @media (prefers-reduced-motion: reduce) { .swp-coeur, .swp-chrono { animation: none; } .swp-coeur:first-child { opacity: 1; } }
</style>
@endsection
