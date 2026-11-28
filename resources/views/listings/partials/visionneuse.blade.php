{{-- Visionneuse plein écran des photos d'une annonce.
     Glisser à gauche / à droite : photo suivante ou précédente.
     Deux doigts ou double toucher : zoom, puis un doigt pour se déplacer.
     Glisser vers le bas : fermer. Le comportement est dans public/js/fiche-photos.js. --}}
<div id="listing-gallery-modal" data-visionneuse
     class="fixed inset-0 z-[9999] hidden select-none overflow-hidden text-white"
     style="touch-action:none;overscroll-behavior:contain"
     role="dialog" aria-modal="true" aria-label="Photos de l’annonce">
    <div data-visionneuse-fond class="absolute inset-0 bg-black"></div>

    <div data-visionneuse-piste class="absolute inset-0 flex" style="will-change:transform">
        @foreach($images->values() as $i => $image)
            <div data-visionneuse-diapo class="relative h-full w-full shrink-0 overflow-hidden">
                <img data-src="{{ $image->url }}" alt="{{ $listing->title }} — photo {{ $i + 1 }}" draggable="false" decoding="async"
                     class="h-full w-full object-contain" style="transform-origin:center center;will-change:transform;-webkit-user-drag:none">
            </div>
        @endforeach
    </div>

    <div data-visionneuse-commandes class="pointer-events-none absolute inset-0 transition-opacity duration-200">
        <button type="button" id="gallery-close" data-visionneuse-fermer
                class="pointer-events-auto absolute right-3 grid h-11 w-11 place-items-center rounded-full bg-black/50 text-2xl font-bold ring-1 ring-white/20 backdrop-blur hover:bg-black/70"
                style="top:calc(env(safe-area-inset-top, 0px) + 12px)" aria-label="Fermer">×</button>
        @if($images->count() > 1)
            <button type="button" id="gallery-prev" data-visionneuse-prec
                    class="pointer-events-auto absolute left-3 top-1/2 hidden h-12 w-12 -translate-y-1/2 place-items-center rounded-full bg-black/50 text-3xl ring-1 ring-white/20 hover:bg-black/70 sm:grid" aria-label="Photo précédente">‹</button>
            <button type="button" id="gallery-next" data-visionneuse-suiv
                    class="pointer-events-auto absolute right-3 top-1/2 hidden h-12 w-12 -translate-y-1/2 place-items-center rounded-full bg-black/50 text-3xl ring-1 ring-white/20 hover:bg-black/70 sm:grid" aria-label="Photo suivante">›</button>
            <div class="absolute inset-x-0 flex flex-col items-center gap-2" style="bottom:calc(env(safe-area-inset-bottom, 0px) + 16px)">
                <div class="flex gap-1.5" aria-hidden="true">
                    @foreach($images->values() as $i => $image)
                        <span data-visionneuse-point class="h-1.5 w-1.5 rounded-full bg-white/40 transition-all duration-300"></span>
                    @endforeach
                </div>
                <div id="gallery-counter" data-visionneuse-compteur class="rounded-full bg-black/50 px-3 py-1 text-xs font-semibold">1 / {{ $images->count() }}</div>
            </div>
        @endif
    </div>
</div>
