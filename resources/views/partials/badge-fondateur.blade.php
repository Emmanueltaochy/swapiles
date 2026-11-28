{{-- Badge « Vendeur fondateur » : les premiers vendeurs en live. --}}
@if(\App\Support\VendeurFondateur::est($vendeur ?? null))
    <span class="inline-flex items-center gap-1 rounded-full bg-gradient-to-r from-amber-400 to-yellow-300 px-2.5 py-1 text-xs font-extrabold text-amber-950 shadow-sm" title="Parmi les premiers vendeurs en live sur Swap’Îles">🌟 Vendeur fondateur</span>
@endif
