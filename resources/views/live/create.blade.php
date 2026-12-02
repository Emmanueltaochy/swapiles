@extends('layouts.app')

@section('title', 'Créer un live — Swap\'Îles')

@section('content')
<section class="max-w-3xl mx-auto px-4 py-6 sm:py-10">
    <a href="{{ route('live.index') }}" class="-ml-2 inline-flex min-h-11 items-center rounded-xl px-2 text-sm font-bold text-teal-700">← Lives</a>
    <h1 class="mt-1 text-2xl font-extrabold text-gray-900">Créer un live</h1>
    <p class="mt-1 text-gray-600">Choisissez les articles que vous allez présenter. Ils restent <b>cachés</b> aux spectateurs : pendant le live, vous les dévoilez un par un (ou les mettez en avant à l’écran), et ils s’achètent en un clic.</p>

    <form method="POST" action="{{ route('live.store') }}" class="mt-6 space-y-5">
        @csrf
        <div>
            <label for="titre" class="mb-1 block text-sm font-semibold text-gray-700">Titre du live <span class="text-red-600">*</span></label>
            <input id="titre" name="titre" value="{{ old('titre') }}" required maxlength="120" placeholder="Ex : Vide-dressing de Marie 👗"
                   class="w-full rounded-xl border px-4 py-3 text-base @error('titre') border-red-500 @else border-gray-200 @enderror">
            @error('titre')<p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            @php $lancementAvant = \App\Support\LancementLive::avant(); @endphp
            <label for="debut" class="mb-1 block text-sm font-semibold text-gray-700">Date et heure prévues
                @if($lancementAvant)<span class="text-red-600">*</span>@else<span class="font-normal text-gray-400">(facultatif)</span>@endif</label>
            <input id="debut" name="debut_prevu_at" type="datetime-local" value="{{ old('debut_prevu_at') }}"
                   @if($lancementAvant) min="{{ \App\Support\LancementLive::date()->copy()->setTimezone(\App\Support\LancementLive::FUSEAU)->format('Y-m-d\TH:i') }}" @unless(\App\Support\LancementLive::peutDemarrer(auth()->user())) required @endunless @endif
                   class="w-full rounded-xl border border-gray-200 px-4 py-3 text-base">
            @if($lancementAvant)
                <p class="mt-1 text-xs font-semibold text-teal-800">🚀 Les lives commencent {{ \App\Support\LancementLive::texte() }} : choisis une date à partir de là.</p>
            @endif
            @error('debut_prevu_at')<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="description" class="mb-1 block text-sm font-semibold text-gray-700">Description <span class="font-normal text-gray-400">(facultatif)</span></label>
            <textarea id="description" name="description" rows="2" maxlength="1000" class="w-full rounded-xl border border-gray-200 px-4 py-3 text-base">{{ old('description') }}</textarea>
        </div>

        @if($encheresOk)
            {{-- Comment vendre pendant ce live : un choix clair, dès la création. --}}
            <fieldset>
                <legend class="mb-2 text-sm font-semibold text-gray-700">Comment vendez-vous pendant ce live ?</legend>
                @php $modeVente = old('mode_vente', 'fixe'); @endphp
                <div class="grid gap-2">
                    @foreach([
                        'fixe' => ['💶', 'Prix fixe', 'Chaque article à son prix : le premier qui achète l’emporte.'],
                        'enchere' => ['🔨', 'Enchères', 'Vous lancez une enchère sur chaque article ; à la fin, vous acceptez la meilleure offre.'],
                        'mixte' => ['🔀', 'Au choix, article par article', 'Certains à prix fixe, d’autres aux enchères : vous choisissez sous chaque article.'],
                    ] as $valeur => [$icone, $titre, $aide])
                        <label class="flex cursor-pointer gap-3 rounded-2xl border-2 border-gray-200 p-3 has-[:checked]:border-teal-600 has-[:checked]:bg-teal-50">
                            <input type="radio" name="mode_vente" value="{{ $valeur }}" @checked($modeVente === $valeur) class="mt-1 h-5 w-5 shrink-0 accent-teal-600">
                            <span><span class="block font-extrabold">{{ $icone }} {{ $titre }}</span><span class="block text-xs text-gray-600">{{ $aide }}</span></span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @endif

        <fieldset>
            <legend class="mb-2 text-sm font-semibold text-gray-700">Articles à présenter <span class="text-red-600">*</span></legend>
            @error('articles')<p class="mb-2 text-xs font-medium text-red-600">{{ $message }}</p>@enderror

            {{-- Exclusivité : un nouvel article, caché de tous jusqu'à son dévoilement en direct. --}}
            <a href="{{ route('account.listings.create', ['exclusivite_live' => 1, 'pour_live' => 1]) }}" data-ajout-exclusivite
               class="mb-3 flex items-center gap-3 rounded-2xl border-2 border-dashed border-fuchsia-300 bg-fuchsia-50 p-3.5 text-left hover:bg-fuchsia-100">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-fuchsia-600 text-xl font-bold text-white" aria-hidden="true">+</span>
                <span>
                    <span class="block text-sm font-extrabold text-fuchsia-900">Ajouter une exclusivité 🎬</span>
                    <span class="block text-xs text-fuchsia-800">Un nouvel article caché à tout le monde, que vous dévoilez en direct.</span>
                </span>
            </a>

            @if($articles->isEmpty())
                <p class="rounded-xl bg-gray-50 p-4 text-sm text-gray-600">Vous n’avez pas encore d’article : ajoutez une exclusivité ou publiez une annonce.</p>
            @else
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    @foreach($articles as $a)
                        <div>
                        <label class="cursor-pointer">
                            <input type="checkbox" name="articles[]" value="{{ $a->id }}" class="peer sr-only" @checked(in_array($a->id, old('articles', [])) || $a->id === $ajoute)>
                            <span class="relative block overflow-hidden rounded-xl border-2 border-gray-100 bg-white peer-checked:border-teal-600 peer-focus-visible:ring-2 peer-focus-visible:ring-teal-300">
                                @if($a->status === \App\Support\ExclusiviteLive::STATUT)
                                    <span class="absolute left-1.5 top-1.5 rounded-full bg-fuchsia-600 px-2 py-0.5 text-[10px] font-bold text-white shadow">🎬 Exclusivité</span>
                                @endif
                                <img src="{{ \App\Support\Vignette::url($a->images->sortBy('order')->first()?->url) }}" alt="{{ $a->title }}" class="aspect-square w-full object-cover bg-gray-100">
                                <span class="block truncate px-2 pt-1.5 text-xs font-semibold text-gray-800">{{ $a->title }}</span>
                                <span class="block px-2 pb-2 text-xs text-gray-500">{{ \App\Support\TableauDeBord::euros((float) $a->price) }}</span>
                            </span>
                        </label>
                        @if($encheresOk)
                            {{-- Mode « au choix » : prix fixe ou enchère, article par article. --}}
                            <div data-mode-article class="mt-1.5 hidden grid-cols-2 gap-1 rounded-xl bg-gray-100 p-1 text-[11px] font-extrabold">
                                <label class="cursor-pointer"><input type="radio" name="modes[{{ $a->id }}]" value="fixe" class="peer sr-only" @checked(old('modes.' . $a->id, 'fixe') === 'fixe')>
                                    <span class="flex min-h-11 items-center justify-center rounded-lg text-center text-gray-500 peer-checked:bg-white peer-checked:text-gray-900 peer-checked:shadow">💶 Fixe</span></label>
                                <label class="cursor-pointer"><input type="radio" name="modes[{{ $a->id }}]" value="enchere" class="peer sr-only" @checked(old('modes.' . $a->id) === 'enchere')>
                                    <span class="flex min-h-11 items-center justify-center rounded-lg text-center text-gray-500 peer-checked:bg-amber-500 peer-checked:text-white peer-checked:shadow">🔨 Enchère</span></label>
                            </div>
                        @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </fieldset>

        @if($encheresOk)
            @include('live.partials.remise-reglages')
        @endif

        {{-- Barre collante sur mobile (au-dessus du menu du bas) : le bouton est
             toujours à portée de pouce, avec le nombre d'articles choisis. --}}
        <div data-barre-creer class="sticky z-30 -mx-1 flex items-center gap-3 rounded-2xl bg-white/95 p-2 pl-4 shadow-[0_8px_30px_-6px_rgba(15,23,42,.3)] ring-1 ring-black/5 backdrop-blur lg:static lg:mx-0 lg:bg-transparent lg:p-0 lg:shadow-none lg:ring-0"
             style="bottom:calc(84px + env(safe-area-inset-bottom))">
            <p class="min-w-0 flex-1 text-sm font-semibold leading-tight text-gray-700 lg:hidden" aria-live="polite"><b data-nb-articles-choisis class="text-gray-900">0</b> <span data-libelle-articles-choisis>article choisi</span></p>
            <button class="h-[52px] shrink-0 rounded-2xl bg-teal-700 px-6 font-extrabold text-white hover:bg-teal-800 lg:w-full">Créer le live</button>
        </div>
    </form>
</section>

<script>
    // Ajouter une exclusivité fait quitter la page : le titre, la date et les
    // articles déjà cochés sont gardés, puis remis au retour.
    (function () {
        var form = document.querySelector('form[action="{{ route('live.store') }}"]');
        if (!form) return;
        var cle = 'swpLiveBrouillon';
        var lien = document.querySelector('[data-ajout-exclusivite]');
        if (lien) lien.addEventListener('click', function () {
            try {
                sessionStorage.setItem(cle, JSON.stringify({
                    titre: form.titre.value, debut: form.debut_prevu_at.value, description: form.description.value,
                    articles: Array.from(form.querySelectorAll('input[name="articles[]"]:checked')).map(function (c) { return c.value; })
                }));
            } catch (e) {}
        });
        var brouillon = null;
        try { brouillon = JSON.parse(sessionStorage.getItem(cle) || 'null'); sessionStorage.removeItem(cle); } catch (e) {}
        if (!brouillon) return;
        if (!form.titre.value) form.titre.value = brouillon.titre || '';
        if (!form.debut_prevu_at.value) form.debut_prevu_at.value = brouillon.debut || '';
        if (!form.description.value) form.description.value = brouillon.description || '';
        (brouillon.articles || []).forEach(function (id) {
            var c = form.querySelector('input[name="articles[]"][value="' + id + '"]');
            if (c) c.checked = true;
        });
    })();

(function () {
    var form = document.querySelector('form[action="{{ route('live.store') }}"]');
    if (!form) return;
    function maj() {
        var mode = (form.querySelector('[name=mode_vente]:checked') || {}).value;
        form.querySelectorAll('[data-mode-article]').forEach(function (b) {
            b.classList.toggle('hidden', mode !== 'mixte');
            b.classList.toggle('grid', mode === 'mixte');
        });
    }
    form.querySelectorAll('[name=mode_vente]').forEach(function (r) { r.addEventListener('change', maj); });
    maj();
    // Compteur de la barre collante : articles cochés.
    var nb = form.querySelector('[data-nb-articles-choisis]'), libelle = form.querySelector('[data-libelle-articles-choisis]');
    function compter() {
        var n = form.querySelectorAll('input[name="articles[]"]:checked').length;
        if (nb) nb.textContent = n;
        if (libelle) libelle.textContent = n > 1 ? 'articles choisis' : 'article choisi';
    }
    form.addEventListener('change', compter);
    compter();
})();
</script>
@endsection
