@extends('layouts.app')

@section('title', 'Ma vitrine pro — Swap’Îles')
@section('robots', 'noindex, nofollow')

@section('content')
@php
    $champ = 'mt-1 w-full rounded-xl border border-gray-200 bg-white px-3.5 py-3 text-[15px] focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20';
    $etiquette = 'block text-sm font-semibold text-gray-800';
    $erreur = 'mt-1 text-xs font-semibold text-red-600';
    $heure = 'w-full min-w-0 rounded-lg border border-gray-200 bg-white px-2 py-2 text-sm focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20';
    $logo = \App\Support\Vignette::avatar($pro->avatar);
@endphp
<div class="mx-auto max-w-2xl space-y-6 px-4 py-8">
    <div>
        <a href="{{ route('account.pro.ventes') }}" class="text-sm font-semibold text-teal-700 hover:underline">← Espace professionnel</a>
        <h1 class="mt-2 text-2xl font-extrabold text-gray-900">🏪 Ma vitrine</h1>
        <p class="mt-1 text-sm text-gray-600">Ce que vos clients voient sur votre page boutique : logo, présentation, adresse avec la carte, horaires et téléphone. Gratuit, modifiable à tout moment.</p>
        <a href="{{ route('profiles.show', $pro) }}" class="mt-3 inline-flex min-h-11 items-center gap-1 rounded-xl bg-gray-100 px-3 text-sm font-semibold text-gray-800 hover:bg-gray-200">👀 Voir ma page boutique ›</a>
    </div>

    @if(session('status'))
        <div class="rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800" role="status">{{ session('status') }}</div>
    @endif
    @if($errors->any())
        <div class="rounded-2xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-700" role="alert">Quelques champs sont à corriger ci-dessous.</div>
    @endif

    <form method="POST" action="{{ route('account.pro.vitrine.update') }}" enctype="multipart/form-data" class="space-y-5" data-vitrine-pro>
        @csrf
        @method('PUT')

        {{-- Logo et présentation --}}
        <section class="rounded-3xl border border-gray-100 bg-white p-5 shadow-sm">
            <h2 class="text-lg font-extrabold text-gray-900">Logo et présentation</h2>
            <div class="mt-4 flex items-center gap-4">
                <div class="grid h-20 w-20 shrink-0 place-items-center overflow-hidden rounded-2xl bg-teal-100 text-3xl font-bold text-teal-800" data-apercu-logo>
                    @if($logo)<img src="{{ $logo }}" alt="Logo actuel" class="h-full w-full object-cover">@else{{ mb_strtoupper(mb_substr($pro->name, 0, 1)) }}@endif
                </div>
                <div class="min-w-0">
                    <label for="logo" class="{{ $etiquette }}">Logo de la boutique</label>
                    <input id="logo" name="logo" type="file" accept="image/*" class="mt-1 block w-full text-sm text-gray-600 file:mr-3 file:min-h-11 file:rounded-xl file:border-0 file:bg-teal-50 file:px-4 file:font-semibold file:text-teal-800">
                    <p class="mt-1 text-xs text-gray-500">C’est aussi votre photo de profil. Carré de préférence.</p>
                    @error('logo')<p class="{{ $erreur }}">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="mt-4">
                <label for="bio" class="{{ $etiquette }}">Présentation courte</label>
                <textarea id="bio" name="bio" rows="3" maxlength="{{ \App\Support\Bio::MAX }}" class="{{ $champ }}" placeholder="Ex : Friperie à Saint-Pierre, vêtements de marque à petits prix, arrivages chaque semaine.">{{ old('bio', $pro->bio) }}</textarea>
                @error('bio')<p class="{{ $erreur }}">{{ $message }}</p>@enderror
            </div>
        </section>

        {{-- Adresse et contact --}}
        <section class="rounded-3xl border border-gray-100 bg-white p-5 shadow-sm">
            <h2 class="text-lg font-extrabold text-gray-900">Adresse et contact</h2>
            <div class="mt-4">
                <label for="pro_adresse" class="{{ $etiquette }}">Adresse de la boutique</label>
                <input id="pro_adresse" name="pro_adresse" maxlength="255" value="{{ old('pro_adresse', $pro->pro_adresse) }}" autocomplete="street-address"
                       class="{{ $champ }}" placeholder="12 rue de la République, 97410 Saint-Pierre">
                <p class="mt-1 text-xs text-gray-500">Avec le code postal et la ville : elle s’affiche sur une carte, et sert au retrait en boutique.</p>
                @error('pro_adresse')<p class="{{ $erreur }}">{{ $message }}</p>@enderror
                @if($pro->pro_adresse && $pro->pro_latitude === null)
                    <p class="mt-1 text-xs font-semibold text-amber-700">⚠️ Cette adresse n’a pas été trouvée sur la carte : vérifiez le numéro, la rue et le code postal.</p>
                @endif
            </div>
            <div class="mt-4">
                <label for="pro_telephone" class="{{ $etiquette }}">Téléphone de la boutique</label>
                <input id="pro_telephone" name="pro_telephone" type="tel" maxlength="40" value="{{ old('pro_telephone', $pro->pro_telephone) }}" autocomplete="tel"
                       class="{{ $champ }}" placeholder="0262 00 00 00">
                @error('pro_telephone')<p class="{{ $erreur }}">{{ $message }}</p>@enderror
            </div>
            <div class="mt-3 space-y-2">
                <label class="flex min-h-11 items-center gap-3 text-sm text-gray-800">
                    <input type="hidden" name="pro_telephone_public" value="0">
                    <input type="checkbox" name="pro_telephone_public" value="1" @checked(old('pro_telephone_public', $pro->pro_telephone_public)) class="h-5 w-5 rounded border-gray-300 text-teal-600 focus:ring-teal-500">
                    Afficher un bouton « Appeler » sur ma page boutique
                </label>
                <label class="flex min-h-11 items-center gap-3 text-sm text-gray-800">
                    <input type="hidden" name="pro_whatsapp" value="0">
                    <input type="checkbox" name="pro_whatsapp" value="1" @checked(old('pro_whatsapp', $pro->pro_whatsapp)) class="h-5 w-5 rounded border-gray-300 text-teal-600 focus:ring-teal-500">
                    Ce numéro est sur WhatsApp (bouton « WhatsApp »)
                </label>
            </div>
        </section>

        {{-- Horaires --}}
        <section class="rounded-3xl border border-gray-100 bg-white p-5 shadow-sm">
            <h2 class="text-lg font-extrabold text-gray-900">Horaires d’ouverture</h2>
            <p class="text-sm text-gray-500">Laissez vide les jours de fermeture. Pas de coupure le midi ? Remplissez seulement la première ligne (ex. 08:00 → 19:00). Vos clients voient « Ouvert » ou « Fermé » en temps réel.</p>
            @error('horaires')<p class="{{ $erreur }}">{{ $message }}</p>@enderror
            <div class="mt-4 space-y-3">
                @foreach(\App\Support\Horaires::JOURS as $cle => $jour)
                    @php $h = old("horaires.$cle", $saisie[$cle] ?? []); @endphp
                    <div class="rounded-2xl bg-gray-50 p-3" data-jour="{{ $cle }}">
                        <p class="text-sm font-bold text-gray-800">{{ $jour }}</p>
                        <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <div class="flex items-center gap-1.5">
                                <input type="time" step="900" name="horaires[{{ $cle }}][m1]" value="{{ $h['m1'] ?? '' }}" aria-label="{{ $jour }} : ouverture" class="{{ $heure }}">
                                <span class="text-gray-400" aria-hidden="true">→</span>
                                <input type="time" step="900" name="horaires[{{ $cle }}][m2]" value="{{ $h['m2'] ?? '' }}" aria-label="{{ $jour }} : fermeture (ou pause de midi)" class="{{ $heure }}">
                            </div>
                            <div class="flex items-center gap-1.5">
                                <input type="time" step="900" name="horaires[{{ $cle }}][a1]" value="{{ $h['a1'] ?? '' }}" aria-label="{{ $jour }} : réouverture après la pause" class="{{ $heure }}">
                                <span class="text-gray-400" aria-hidden="true">→</span>
                                <input type="time" step="900" name="horaires[{{ $cle }}][a2]" value="{{ $h['a2'] ?? '' }}" aria-label="{{ $jour }} : fermeture du soir" class="{{ $heure }}">
                            </div>
                        </div>
                        @error("horaires.$cle.*")<p class="{{ $erreur }}">{{ $message }}</p>@enderror
                        @if($cle === 'lundi')
                            <button type="button" data-copier-lundi class="mt-2 min-h-9 text-xs font-bold text-teal-700 underline-offset-2 hover:underline">↓ Mêmes horaires du mardi au samedi</button>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        <button type="submit" data-envoi class="flex min-h-12 w-full items-center justify-center rounded-2xl bg-teal-700 px-5 text-base font-bold text-white shadow-sm hover:bg-teal-800 disabled:opacity-60">
            Enregistrer ma vitrine
        </button>
    </form>
</div>

<script>
(function () {
    var form = document.querySelector('[data-vitrine-pro]');
    if (!form) return;

    var bouton = form.querySelector('[data-copier-lundi]');
    if (bouton) bouton.addEventListener('click', function () {
        ['m1', 'm2', 'a1', 'a2'].forEach(function (c) {
            var valeur = form.querySelector('[name="horaires[lundi][' + c + ']"]').value;
            ['mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'].forEach(function (j) {
                form.querySelector('[name="horaires[' + j + '][' + c + ']"]').value = valeur;
            });
        });
    });

    // Aperçu du logo choisi.
    var logo = form.querySelector('#logo');
    if (logo) logo.addEventListener('change', function () {
        var f = logo.files && logo.files[0];
        if (!f) return;
        var cadre = form.querySelector('[data-apercu-logo]');
        var img = document.createElement('img');
        img.src = URL.createObjectURL(f);
        img.alt = 'Nouveau logo';
        img.className = 'h-full w-full object-cover';
        cadre.innerHTML = '';
        cadre.appendChild(img);
    });

    form.addEventListener('submit', function () {
        var b = form.querySelector('[data-envoi]');
        b.disabled = true;
        b.textContent = 'Enregistrement…';
    });
})();
</script>
@endsection
