<x-filament-panels::page>
    <style>
        .bs-ligne{display:flex;justify-content:space-between;gap:1rem;padding:.6rem 0;border-bottom:1px solid rgba(148,163,184,.15);font-size:.88rem;}
        .bs-ligne:last-child{border-bottom:0;}
        .bs-s{font-size:.75rem;opacity:.65;}
        .bs-err{color:#dc2626;font-weight:700;}
    </style>

    @if($erreurs > 0)
        <x-filament::section>
            <span class="bs-err">⚠️ {{ $erreurs }} vente(s) non envoyée(s) à Shopify</span>
            <span class="bs-s"> — onglet Ventes, fiche de la vente → « Renvoyer vers Shopify ».</span>
        </x-filament::section>
    @endif

    <x-filament::section>
        <x-slot name="heading">Boutiques ({{ $boutiques->count() }})</x-slot>
        @forelse($boutiques as $b)
            <div class="bs-ligne">
                <div>
                    <div><strong>{{ $b->nom_boutique ?? $b->domaine }}</strong> — {{ $b->user?->pro_raison_sociale ?? $b->user?->name ?? 'Pro supprimé' }}</div>
                    <div class="bs-s">{{ $b->domaine }} · connectée le {{ $b->connectee_at?->format('d/m/Y H:i') }}
                        · dernière synchro {{ $b->derniere_synchro_at?->format('d/m/Y H:i') ?? 'jamais' }}
                        @if($b->dernier_rapport) · {{ $b->dernier_rapport['crees'] ?? 0 }} créée(s), {{ $b->dernier_rapport['masquees'] ?? 0 }} masquée(s) @endif
                    </div>
                </div>
                <div style="text-align:right">
                    @if($b->derniere_erreur)
                        <span class="bs-err">{{ $b->derniere_erreur }}</span>
                    @else
                        <span class="bs-s">OK</span>
                    @endif
                </div>
            </div>
        @empty
            <p class="bs-s">Aucune boutique Shopify connectée. Un pro la connecte depuis son espace : Mon compte → 🛍️ Shopify.</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
