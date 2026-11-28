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
        <div class="mt-2 grid gap-2">
            <input name="remise_rdv_lieu" maxlength="160" value="{{ old('remise_rdv_lieu', $l?->remise_rdv_lieu) }}" placeholder="Lieu : ex. parking du port de Saint-Pierre" aria-label="Lieu du rendez-vous" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm">
            <input name="remise_rdv_quand" maxlength="120" value="{{ old('remise_rdv_quand', $l?->remise_rdv_quand) }}" placeholder="Quand : ex. samedi 10h-12h" aria-label="Jour et heure du rendez-vous" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm">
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
        <div class="mt-2 grid grid-cols-[1fr_auto] items-center gap-2">
            <input name="remise_livraison_zone" maxlength="120" value="{{ old('remise_livraison_zone', $l?->remise_livraison_zone) }}" placeholder="Zone : ex. tout le Sud" aria-label="Zone de livraison" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm">
            <label class="flex items-center gap-1 text-sm"><input name="remise_livraison_prix" type="number" min="0" max="100" step="0.5" value="{{ old('remise_livraison_prix', $l ? (float) $l->remise_livraison_prix : 0) }}" aria-label="Prix de la livraison" class="w-20 rounded-xl border border-gray-200 px-3 py-2.5 text-sm"> €</label>
        </div>
        <p class="mt-1 text-xs text-gray-500">0 € = livraison offerte. Le prix est payé une seule fois par live, même si l’acheteur gagne plusieurs articles, et vous revient en entier.</p>
    </div>
</fieldset>
