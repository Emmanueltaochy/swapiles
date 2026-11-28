{{-- Remise des articles gagnés : réglages du vendeur (création du live et pendant le live). --}}
@php
    $l = $live ?? null;
    $rdv = old('remise_rdv', $l && filled($l->remise_rdv_lieu) ? '1' : '');
    $relais = old('remise_relais', $l && $l->remise_relais ? '1' : '');
    $livraison = old('remise_livraison', $l && $l->remise_livraison ? '1' : '');
    $relaisDispo = config('features.relay_points');
@endphp
<fieldset class="space-y-3 rounded-2xl border border-gray-200 p-4">
    <legend class="px-1 text-sm font-extrabold text-gray-900">Comment les acheteurs récupèrent leurs articles ?</legend>
    <p class="text-xs text-gray-500">Proposez un ou plusieurs choix. L’acheteur choisit le sien avant d’enchérir, et paie tout en même temps.</p>

    <div class="rounded-xl bg-gray-50 p-3">
        <label class="flex items-center gap-2 text-sm font-bold"><input type="checkbox" name="remise_rdv" value="1" @checked($rdv) class="h-5 w-5 rounded accent-teal-600"> 🤝 Rendez-vous (gratuit)</label>
        <div class="mt-3 grid gap-3">
            <div>
                <label for="remise_rdv_lieu" class="mb-1 block text-xs font-extrabold uppercase tracking-wide text-gray-600">📍 Lieu du rendez-vous</label>
                <input id="remise_rdv_lieu" name="remise_rdv_lieu" maxlength="160" value="{{ old('remise_rdv_lieu', $l?->remise_rdv_lieu) }}" placeholder="ex. parking du port de Saint-Pierre" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm">
            </div>
            <div>
                <label for="remise_rdv_quand" class="mb-1 block text-xs font-extrabold uppercase tracking-wide text-gray-600">🗓️ Jour et heure</label>
                <input id="remise_rdv_quand" name="remise_rdv_quand" maxlength="120" value="{{ old('remise_rdv_quand', $l?->remise_rdv_quand) }}" placeholder="ex. samedi 10h-12h" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm">
            </div>
        </div>
        @error('remise_rdv_lieu')<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
        @error('remise_rdv_quand')<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
    </div>

    @if($relaisDispo)
        <div class="rounded-xl bg-gray-50 p-3">
            <label class="flex items-center gap-2 text-sm font-bold"><input type="checkbox" name="remise_relais" value="1" @checked($relais) class="h-5 w-5 shrink-0 rounded accent-teal-600"> <span>📦 Point relais <span class="font-semibold text-gray-500">(+{{ \App\Support\TableauDeBord::euros(\App\Support\LiveRemise::fraisRelais()) }} pour l’acheteur)</span></span></label>
            <p class="mt-1 text-xs text-gray-500">L’acheteur voit la liste des points relais de votre île avant d’enchérir. Vous déposez ses articles au relais qu’il a choisi.</p>
        </div>
    @endif

    <div class="rounded-xl bg-gray-50 p-3">
        <label class="flex items-center gap-2 text-sm font-bold"><input type="checkbox" name="remise_livraison" value="1" @checked($livraison) class="h-5 w-5 rounded accent-teal-600"> 🚗 Je livre moi-même</label>
        <div class="mt-3 grid grid-cols-[1fr_6.5rem] gap-3">
            <div>
                <label for="remise_livraison_zone" class="mb-1 block text-xs font-extrabold uppercase tracking-wide text-gray-600">🗺️ Zone livrée</label>
                <input id="remise_livraison_zone" name="remise_livraison_zone" maxlength="120" value="{{ old('remise_livraison_zone', $l?->remise_livraison_zone) }}" placeholder="ex. tout le Sud" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm">
            </div>
            <div>
                <label for="remise_livraison_prix" class="mb-1 block text-xs font-extrabold uppercase tracking-wide text-gray-600">💶 Prix</label>
                <div class="flex items-center gap-1"><input id="remise_livraison_prix" name="remise_livraison_prix" type="number" min="0" max="100" step="0.5" value="{{ old('remise_livraison_prix', $l ? (float) $l->remise_livraison_prix : 0) }}" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-sm"><span class="text-sm">€</span></div>
            </div>
        </div>
        <p class="mt-1 text-xs text-gray-500">0 € = livraison offerte. Le prix est payé une seule fois par live, même si l’acheteur gagne plusieurs articles, et vous revient en entier.</p>
    </div>
</fieldset>
