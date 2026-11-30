@extends('layouts.app')

@section('title', 'Détail transaction — Swap\'Îles')

@section('content')
<section class="bg-gray-50 min-h-screen py-10">
    <div class="max-w-4xl mx-auto px-4">

        <a href="{{ route('account.transactions.index') }}" class="text-sm font-bold text-teal-700 hover:underline">
            ← Retour aux transactions
        </a>

        <div class="bg-white rounded-3xl border border-gray-100 shadow-sm p-6 mt-5">
            <h1 class="text-3xl font-extrabold text-gray-900">Transaction sécurisée</h1>
            <p class="text-gray-500 mt-2">Suivi de votre achat/vente Swap’Îles.</p>

            @php
                $lotVentes = $lotVentes ?? null;
                $totalPaye = $lotVentes ? (float) $lotVentes->sum(fn ($v) => (float) $v->amount) : (float) $transaction->amount;
                $totalProtection = $lotVentes ? (float) $lotVentes->sum(fn ($v) => (float) $v->buyer_protection_fee) : (float) ($transaction->buyer_protection_fee ?? 0);
                $totalVendeur = $lotVentes ? (float) $lotVentes->sum(fn ($v) => (float) $v->seller_amount) : (float) ($transaction->seller_amount ?? 0);
            @endphp
            @if($lotVentes)
                {{-- Lot : une commande, plusieurs articles. --}}
                <div class="mt-6">
                    <p class="font-extrabold text-gray-900">🛍️ Lot de {{ $lotVentes->count() }} articles</p>
                    <p class="text-sm text-gray-500 mt-1">Vendeur : {{ $transaction->seller->name ?? '-' }} · Acheteur : {{ $transaction->buyer->name ?? '-' }}</p>
                    @if(($transaction->lot->remise_montant ?? 0) > 0)
                        <p class="mt-1 text-sm font-semibold text-emerald-700">🎁 Remise lot −{{ $transaction->lot->remise_pct }} % : {{ number_format($transaction->lot->remise_montant, 2, ',', ' ') }} € économisés</p>
                    @endif
                    <div class="mt-3 divide-y divide-gray-100 rounded-2xl border border-gray-100">
                        @foreach($lotVentes as $vente)
                            <div class="flex items-center gap-3 p-3">
                                <div class="h-12 w-12 shrink-0 overflow-hidden rounded-xl bg-gray-100">
                                    @if($vente->listing?->images?->first())
                                        <img src="{{ \App\Support\Vignette::url($vente->listing->images->first()->url) }}" alt="" class="h-full w-full object-cover">
                                    @endif
                                </div>
                                <p class="min-w-0 flex-1 truncate text-sm font-semibold text-gray-900">{{ $vente->listing->title ?? 'Annonce supprimée' }}</p>
                                @if($vente->status === 'refunded')
                                    <span class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-bold text-red-700">Remboursé</span>
                                @endif
                                <p class="text-sm font-bold text-gray-900">{{ number_format((float) $vente->seller_amount, 2, ',', ' ') }} €</p>
                            </div>
                        @endforeach
                    </div>
                    <p class="text-2xl font-extrabold text-teal-700 mt-3">{{ number_format($totalPaye, 2, ',', ' ') }} €</p>
                </div>
            @else
            <div class="mt-6 flex gap-4">
                <div class="w-24 h-24 rounded-2xl bg-gray-100 overflow-hidden shrink-0">
                    @if($transaction->listing?->images?->first())
                        <img src="{{ \App\Support\Vignette::url($transaction->listing->images->first()->url) }}" class="w-full h-full object-cover">
                    @endif
                </div>

                <div>
                    <p class="font-extrabold text-gray-900">{{ $transaction->listing->title ?? 'Annonce supprimée' }}</p>
                    <p class="text-sm text-gray-500 mt-1">
                        Vendeur : {{ $transaction->seller->name ?? '-' }} · Acheteur : {{ $transaction->buyer->name ?? '-' }}
                    </p>
                    <p class="text-2xl font-extrabold text-teal-700 mt-2">
                        {{ number_format($transaction->amount, 2, ',', ' ') }} €
                    </p>
                </div>
            </div>
            @endif

            @if($transaction->buyer_id === auth()->id() && $transaction->attendReponseAcheteur())
                {{-- Vente en main propre déclarée par le vendeur : l'acheteur confirme. --}}
                <div class="mt-6 rounded-2xl border border-amber-200 bg-amber-50 p-5" data-confirmation-achat>
                    <p class="font-extrabold text-gray-900">Avez-vous bien acheté cet article ?</p>
                    <p class="mt-1 text-sm text-gray-600">
                        {{ $transaction->seller->name ?? 'Le vendeur' }} indique vous l’avoir vendu en main propre
                        pour {{ number_format($transaction->amount, 2, ',', ' ') }} €.
                    </p>
                    <div class="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <form method="POST" action="{{ route('account.transactions.confirm-purchase', $transaction) }}">
                            @csrf @method('PATCH')
                            <button class="w-full rounded-xl bg-teal-600 px-5 py-3 font-semibold text-white hover:bg-teal-700">✅ Oui, c’est bien moi</button>
                        </form>
                        <form method="POST" action="{{ route('account.transactions.dispute-purchase', $transaction) }}">
                            @csrf @method('PATCH')
                            <button class="w-full rounded-xl border-2 border-gray-300 bg-white px-5 py-3 font-semibold text-gray-700 hover:bg-gray-50">Non, ce n’est pas moi</button>
                        </form>
                    </div>
                </div>
            @endif

            <div class="mt-8 grid grid-cols-1 md:grid-cols-4 gap-3">
                <div class="rounded-2xl p-4 {{ in_array($transaction->status, ['paid','completed']) ? 'bg-teal-50 text-teal-800' : 'bg-gray-100 text-gray-500' }}">
                    <p class="font-extrabold">1. Paiement</p>
                    <p class="text-sm mt-1">{{ in_array($transaction->status, ['paid','completed']) ? 'Confirmé' : 'En attente' }}</p>
                </div>

                <div class="rounded-2xl p-4 {{ in_array($transaction->shipping_status, ['shipped','received']) ? 'bg-blue-50 text-blue-800' : 'bg-gray-100 text-gray-500' }}">
                    <p class="font-extrabold">2. Expédition</p>
                    <p class="text-sm mt-1">{{ in_array($transaction->shipping_status, ['shipped','received']) ? 'Expédié' : 'En attente' }}</p>
                </div>

                <div class="rounded-2xl p-4 {{ $transaction->shipping_status === 'received' ? 'bg-emerald-50 text-emerald-800' : 'bg-gray-100 text-gray-500' }}">
                    <p class="font-extrabold">3. Réception</p>
                    <p class="text-sm mt-1">{{ $transaction->shipping_status === 'received' ? 'Confirmée' : 'En attente' }}</p>
                </div>

                <div class="rounded-2xl p-4 {{ $transaction->released_at ? 'bg-purple-50 text-purple-800' : 'bg-gray-100 text-gray-500' }}">
                    <p class="font-extrabold">4. Versement</p>
                    <p class="text-sm mt-1">{{ $transaction->released_at ? 'Effectué' : 'À venir' }}</p>
                </div>
            </div>

            <div class="mt-8 rounded-3xl bg-gray-50 border border-gray-100 p-5">
                <h2 class="font-extrabold text-gray-900 mb-4">Détail du paiement</h2>

                <div class="space-y-3 text-sm">
                    <div class="flex justify-between">
                        <span class="text-gray-500">Total payé</span>
                        <span class="font-extrabold">{{ number_format($totalPaye, 2, ',', ' ') }} €</span>
                    </div>

                    @php
                        $venteLive = in_array($transaction->origine, ['live', 'enchere'], true) && $totalProtection <= 0;
                        $totalCommission = $lotVentes ? (float) $lotVentes->sum(fn ($v) => (float) $v->commission) : (float) ($transaction->commission ?? 0);
                    @endphp
                    <div class="flex justify-between">
                        <span class="text-gray-500">Protection acheteur</span>
                        <span class="font-extrabold text-teal-700">{{ $venteLive ? 'incluse 🛡️' : number_format($totalProtection, 2, ',', ' ') . ' €' }}</span>
                    </div>
                    @if(auth()->id() === $transaction->seller_id && $totalCommission > 0)
                        {{-- Frais retenus sur le vendeur (pro, ou vente en live) : visibles par lui seul. --}}
                        <div class="flex justify-between">
                            <span class="text-gray-500">{{ $venteLive ? 'Frais Swap’Îles (live)' : 'Commission Swap’Îles' }}</span>
                            <span class="font-extrabold">− {{ number_format($totalCommission, 2, ',', ' ') }} €</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-500">Vous recevez</span>
                            <span class="font-extrabold text-teal-700">{{ number_format($totalVendeur, 2, ',', ' ') }} €</span>
                        </div>
                    @elseif($transaction->vendeur_pro && auth()->id() !== $transaction->seller_id)
                        <p class="text-xs text-gray-500">🏬 Vendu par un professionnel. <a href="{{ route('transactions.bon-de-commande', $transaction) }}" class="font-semibold text-teal-700 underline">Bon de commande</a></p>
                    @else
                        <div class="flex justify-between">
                            <span class="text-gray-500">Montant vendeur estimé</span>
                            <span class="font-extrabold">{{ number_format($totalVendeur, 2, ',', ' ') }} €</span>
                        </div>
                    @endif
                </div>
            </div>

            @if(auth()->id() === $transaction->seller_id && $transaction->shopify_statut)
                {{-- Boutique Shopify du pro : état de la commande créée là-bas. --}}
                <div class="mt-6 flex flex-wrap items-center gap-3 rounded-3xl border p-4 {{ $transaction->shopify_statut === 'erreur' ? 'border-red-200 bg-red-50' : 'border-gray-100 bg-gray-50' }}">
                    <p class="min-w-0 flex-1 text-sm text-gray-700">🛍️ Shopify :
                        <strong>{{ ['envoyee' => 'commande créée ✅', 'annulee' => 'commande annulée, article remis en stock', 'erreur' => 'commande non créée ⚠️'][$transaction->shopify_statut] ?? $transaction->shopify_statut }}</strong>
                        @if($transaction->shopify_statut === 'erreur')<span class="block text-xs text-red-800">{{ \App\Services\ShopifyException::libelle($transaction->shopify_erreur) }}</span>@endif
                    </p>
                    @if($transaction->shopify_statut === 'erreur' && ! $transaction->shopify_order_id)
                        <form method="POST" action="{{ route('account.pro.shopify.renvoyer', $transaction) }}">
                            @csrf
                            <button type="submit" class="min-h-11 rounded-xl bg-gray-900 px-3 py-2 text-sm font-bold text-white">Renvoyer vers Shopify</button>
                        </form>
                    @endif
                </div>
            @endif

            <div class="mt-6 rounded-3xl bg-gray-50 border border-gray-100 p-5">
                <h2 class="font-extrabold text-gray-900 mb-3">Mode de remise</h2>

                @if($transaction->delivery_method === 'colissimo')
                    <p class="text-sm text-gray-600">
                        📦 Livraison Colissimo
                    </p>

                    @if($transaction->shipping_address_line1)
                        <div class="mt-3 text-sm text-gray-600">
                            <p class="font-bold text-gray-900">Adresse acheteur :</p>
                            <p>{{ $transaction->buyer_full_name }}</p>
                            <p>{{ $transaction->shipping_address_line1 }}</p>
                            @if($transaction->shipping_address_line2)
                                <p>{{ $transaction->shipping_address_line2 }}</p>
                            @endif
                            <p>{{ $transaction->shipping_postal_code }} {{ $transaction->shipping_city }}</p>
                            <p>{{ $transaction->shipping_country }}</p>
                            @if($transaction->buyer_phone)
                                <p>Tél : {{ $transaction->buyer_phone }}</p>
                            @endif
                        </div>
                    @endif
                @elseif($transaction->delivery_method === 'relay')
                    <p class="text-sm text-gray-600">🏪 Point relais</p>
                    @if($transaction->relayPoint)
                        <p class="mt-2 text-sm font-bold text-gray-900">{{ $transaction->relayPoint->name }}</p>
                        <p class="text-sm text-gray-600">{{ $transaction->relayPoint->fullAddress() }}</p>
                        @if($transaction->relayPoint->opening_hours)
                            <p class="mt-1 text-xs text-gray-500">Horaires : {{ $transaction->relayPoint->opening_hours }}</p>
                        @endif
                    @endif
                @elseif($transaction->delivery_method === 'livraison_pro')
                    <p class="text-sm text-gray-600">🚚 Livraison par {{ $transaction->vendeur_pro ? 'la boutique' : 'le vendeur' }}</p>
                    @if($transaction->seller?->pro_livraison_delai)
                        <p class="mt-1 text-xs text-gray-500">Délai annoncé : {{ $transaction->seller->pro_livraison_delai }}</p>
                    @endif
                    @if($transaction->shipping_address_line1)
                        <div class="mt-3 text-sm text-gray-600">
                            <p class="font-bold text-gray-900">Adresse de livraison :</p>
                            <p>{{ $transaction->buyer_full_name }}</p>
                            <p>{{ $transaction->shipping_address_line1 }}</p>
                            @if($transaction->shipping_address_line2)<p>{{ $transaction->shipping_address_line2 }}</p>@endif
                            <p>{{ $transaction->shipping_postal_code }} {{ $transaction->shipping_city }}</p>
                            @if($transaction->buyer_phone)<p>Tél : {{ $transaction->buyer_phone }}</p>@endif
                        </div>
                    @endif
                @elseif($transaction->vendeur_pro && $transaction->code_retrait)
                    {{-- Retrait en boutique chez un pro, avec code --}}
                    <p class="text-sm text-gray-600">🏬 Retrait en boutique</p>
                    <p class="mt-2 text-sm font-bold text-gray-900">{{ $transaction->seller?->pro_raison_sociale }}</p>
                    <p class="text-sm text-gray-600">{{ $transaction->hand_delivery_location ?: $transaction->seller?->pro_adresse }}</p>
                    @if(auth()->id() === $transaction->buyer_id && $transaction->status === 'paid')
                        <div class="mt-4 rounded-2xl border border-teal-200 bg-white p-4 text-center">
                            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Votre code de retrait</p>
                            <p class="mt-1 text-3xl font-extrabold tracking-[0.3em] text-teal-700">{{ $transaction->code_retrait }}</p>
                            <p class="mt-2 text-xs text-gray-500">Présentez ce code en boutique pour récupérer votre article.</p>
                        </div>
                    @elseif($transaction->retrait_valide_at)
                        <p class="mt-3 text-sm font-semibold text-emerald-700">✅ Retiré le {{ $transaction->retrait_valide_at->format('d/m/Y à H:i') }}</p>
                    @endif
                    @if(auth()->id() === $transaction->seller_id && $transaction->status === 'paid')
                        <form method="POST" action="{{ route('transactions.retrait-boutique', $transaction) }}" class="mt-4 space-y-2">
                            @csrf
                            <label for="code-retrait" class="block text-sm font-semibold text-gray-700">Code présenté par le client</label>
                            <div class="flex gap-2">
                                <input id="code-retrait" name="code" required maxlength="12" autocomplete="off" autocapitalize="characters" placeholder="Ex. K7P2QX"
                                       class="min-w-0 flex-1 rounded-xl border border-gray-300 px-4 py-2.5 text-center text-lg font-extrabold uppercase tracking-[0.25em] focus:border-teal-500 focus:ring-teal-500">
                                <button class="shrink-0 rounded-xl bg-teal-700 px-4 py-2.5 font-extrabold text-white hover:bg-teal-800">Valider</button>
                            </div>
                            @error('code')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                            <p class="text-xs text-gray-500">Le paiement vous est versé dès la validation du code.</p>
                        </form>
                    @endif
                @else
                    <p class="text-sm text-gray-600">
                        🤝 Remise en main propre
                    </p>
                    <p class="mt-2 text-sm font-bold text-gray-900">
                        RDV proposé : {{ $transaction->hand_delivery_location ?: $transaction->listing?->hand_delivery_location ?: $transaction->listing?->location_address ?: 'À convenir avec le vendeur' }}
                    </p>
                @endif
            </div>

            {{-- Point relais : suivi dépôt / retrait + code --}}
            @if($transaction->delivery_method === 'relay')
                @php
                    $relayStatus = $transaction->relay_status;
                    $isBuyer = auth()->id() === $transaction->buyer_id;
                    $isSeller = auth()->id() === $transaction->seller_id;
                @endphp
                <div class="mt-6 rounded-3xl border border-teal-100 bg-teal-50/40 p-5">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="font-extrabold text-gray-900">🏪 Suivi point relais</h2>
                        <span class="shrink-0 rounded-full px-3 py-1 text-xs font-bold
                            {{ $relayStatus === 'collected' ? 'bg-emerald-100 text-emerald-800' : ($relayStatus === 'deposited' ? 'bg-blue-100 text-blue-800' : 'bg-amber-100 text-amber-800') }}">
                            {{ $relayStatus === 'collected' ? 'Retiré ✅' : ($relayStatus === 'deposited' ? 'En attente de retrait' : 'En attente de dépôt') }}
                        </span>
                    </div>

                    {{-- Code de retrait : visible par l'acheteur (à présenter au commerçant) --}}
                    @if($isBuyer && $relayStatus !== 'collected' && $transaction->relay_pickup_code)
                        <div class="mt-4 rounded-2xl bg-white border border-teal-200 p-4 text-center">
                            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Ton code de retrait</p>
                            <p class="mt-1 text-3xl font-extrabold tracking-[0.3em] text-teal-700">{{ $transaction->relay_pickup_code }}</p>
                            <p class="mt-2 text-xs text-gray-500">
                                {{ $relayStatus === 'deposited'
                                    ? 'Ton colis est arrivé ! Présente ce code au commerçant pour le retirer, puis confirme la réception ci-dessous.'
                                    : 'Le vendeur doit d’abord déposer le colis. Tu seras prévenu dès qu’il sera disponible.' }}
                            </p>
                        </div>
                    @endif

                    {{-- Côté vendeur : rappel + confirmation de dépôt --}}
                    @if($isSeller && $relayStatus === 'awaiting_deposit')
                        <p class="mt-3 text-sm text-gray-600">Dépose le colis au point relais indiqué, puis confirme ci-dessous pour prévenir l’acheteur.</p>
                    @elseif($isSeller && $relayStatus === 'deposited')
                        <p class="mt-3 text-sm text-gray-600">Colis déposé. En attente du retrait par l’acheteur. Le paiement te sera versé une fois le retrait confirmé.</p>
                    @endif
                </div>
            @endif

            <div class="mt-6 flex flex-wrap gap-3">
                @if(auth()->id() === $transaction->seller_id && $transaction->status === 'paid' && $transaction->delivery_method === 'colissimo')
                    @if(!$transaction->colissimo_label_path)
                        <form method="POST" action="{{ route('account.colissimo.generate', $transaction) }}">
                            @csrf
                            <button class="bg-blue-700 hover:bg-blue-800 text-white font-extrabold rounded-2xl px-5 py-3">
                                Générer le bordereau Colissimo
                            </button>
                        </form>
                    @else
                        <a href="{{ route('account.colissimo.download', $transaction) }}"
                           class="bg-gray-900 hover:bg-black text-white font-extrabold rounded-2xl px-5 py-3">
                            Voir / imprimer le bordereau
                        </a>

                        @if($transaction->shipping_status === 'pending')
                            <form method="POST" action="{{ route('transactions.shipped', $transaction) }}">
                                @csrf
                                @method('PATCH')
                                <button class="bg-teal-700 hover:bg-teal-800 text-white font-extrabold rounded-2xl px-5 py-3">
                                    Marquer comme expédié
                                </button>
                            </form>
                        @endif
                    @endif
                @endif

                @if(auth()->id() === $transaction->seller_id && $transaction->status === 'paid' && $transaction->delivery_method === 'livraison_pro' && $transaction->shipping_status === 'pending')
                    <form method="POST" action="{{ route('transactions.shipped', $transaction) }}">
                        @csrf
                        @method('PATCH')
                        <button class="bg-teal-700 hover:bg-teal-800 text-white font-extrabold rounded-2xl px-5 py-3">
                            🚚 Marquer comme expédié
                        </button>
                    </form>
                @endif

                @if(auth()->id() === $transaction->seller_id && $transaction->status === 'paid' && $transaction->delivery_method === 'hand_delivery' && ! $transaction->code_retrait && $transaction->shipping_status === 'pending')
                    <form method="POST" action="{{ route('transactions.shipped', $transaction) }}">
                        @csrf
                        @method('PATCH')
                        <button class="bg-teal-700 hover:bg-teal-800 text-white font-extrabold rounded-2xl px-5 py-3">
                            Remise effectuée
                        </button>
                    </form>
                @endif

                @if(auth()->id() === $transaction->seller_id && $transaction->status === 'paid' && $transaction->delivery_method === 'relay' && $transaction->relay_status === 'awaiting_deposit')
                    <form method="POST" action="{{ route('transactions.relay-deposited', $transaction) }}">
                        @csrf
                        @method('PATCH')
                        <button class="bg-teal-700 hover:bg-teal-800 text-white font-extrabold rounded-2xl px-5 py-3">
                            🏪 J'ai déposé le colis au relais
                        </button>
                    </form>
                @endif

                @php
                    // Point relais : l'acheteur ne peut confirmer le retrait
                    // qu'une fois le colis DÉPOSÉ par le vendeur.
                    $buyerCanConfirm = auth()->id() === $transaction->buyer_id
                        && $transaction->status === 'paid'
                        && in_array($transaction->shipping_status, ['pending','shipped'])
                        && ($transaction->delivery_method !== 'relay' || $transaction->relay_status === 'deposited');
                @endphp
                @if($buyerCanConfirm)
                    <form method="POST" action="{{ route('transactions.received', $transaction) }}">
                        @csrf
                        @method('PATCH')
                        <button class="bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold rounded-2xl px-5 py-3">
                            {{ $transaction->delivery_method === 'relay' ? 'Confirmer le retrait' : 'Confirmer réception' }}
                        </button>
                    </form>
                @endif
            </div>

            {{-- Avis mutuels acheteur ↔ vendeur (transaction terminée) --}}
            @if(($canReview ?? false) || ($myReview ?? null) || ($avisEnAttente ?? false))
                @php $otherName = $otherParty->name ?? 'l\'autre membre'; @endphp
                <div class="mt-6 rounded-2xl border border-gray-100 bg-white p-5 shadow-sm">
                    <h2 class="text-lg font-extrabold text-gray-900">⭐ Avis</h2>

                    @if($myReview ?? null)
                        <div class="mt-2 rounded-xl bg-teal-50 p-4 text-sm text-teal-900">
                            <p class="font-semibold">Tu as noté {{ $otherName }} : {{ str_repeat('⭐', (int) $myReview->rating) }} ({{ $myReview->rating }}/5)</p>
                            @if($myReview->comment)
                                <p class="mt-1 italic">« {{ $myReview->comment }} »</p>
                            @endif
                        </div>
                    @elseif($avisEnAttente ?? false)
                        <p class="mt-2 rounded-xl bg-amber-50 p-4 text-sm text-amber-900">⏳ On a demandé à {{ $otherName }} de confirmer l’achat. Dès qu’il confirme, tu pourras lui laisser un avis (on te prévient).</p>
                    @elseif($canReview ?? false)
                        <p class="mt-1 text-sm text-gray-500">Note {{ $otherName }} sur cette transaction (visible sur son profil).</p>
                        <form method="POST" action="{{ route('account.reviews.store', $transaction) }}" class="mt-3 space-y-3">
                            @csrf
                            <div>
                                <label for="rating" class="block text-sm font-medium text-gray-700">Note</label>
                                <select id="rating" name="rating" required class="mt-1 w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:border-teal-500 focus:ring-teal-500">
                                    <option value="5">⭐⭐⭐⭐⭐ — Parfait</option>
                                    <option value="4">⭐⭐⭐⭐ — Très bien</option>
                                    <option value="3">⭐⭐⭐ — Correct</option>
                                    <option value="2">⭐⭐ — Décevant</option>
                                    <option value="1">⭐ — Mauvais</option>
                                </select>
                            </div>
                            <div>
                                <label for="comment" class="block text-sm font-medium text-gray-700">Commentaire <span class="font-normal text-gray-400">(facultatif)</span></label>
                                <textarea id="comment" name="comment" rows="3" maxlength="1000" placeholder="Comment s'est passée la transaction ?"
                                          class="mt-1 w-full resize-none rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:border-teal-500 focus:ring-teal-500">{{ old('comment') }}</textarea>
                            </div>
                            @error('rating')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                            <button class="rounded-2xl bg-teal-600 px-5 py-3 font-extrabold text-white hover:bg-teal-700">Envoyer mon avis</button>
                        </form>
                    @endif

                    @if($reviewAboutMe ?? null)
                        <div class="mt-3 rounded-xl bg-gray-50 p-4 text-sm text-gray-700">
                            <p class="font-semibold">{{ $otherName }} t'a noté : {{ str_repeat('⭐', (int) $reviewAboutMe->rating) }} ({{ $reviewAboutMe->rating }}/5)</p>
                            @if($reviewAboutMe->comment)
                                <p class="mt-1 italic">« {{ $reviewAboutMe->comment }} »</p>
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</section>
@endsection
