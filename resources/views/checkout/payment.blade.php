@extends('layouts.app')

@section('title', 'Finaliser ma commande — Swap\'Îles')

{{-- Page à scripts lourds (paiement, photos, messagerie) : toujours ouverte
     par un rechargement complet, même si l'on y arrive sans recharger
     (redirection). Voir resources/js/app.js. --}}
@push('head')
    <meta name="turbo-visit-control" content="reload">
    {{-- Tunnel d'achat : la barre « Payer » remplace la barre de navigation du bas. --}}
    <style>@media (max-width: 1023px) { [data-barre-bas] { display: none; } }</style>
@endpush

@section('content')
<section class="bg-gray-50 min-h-screen py-8 sm:py-10">
    <div class="max-w-5xl mx-auto px-4 sm:px-6">

        <div class="mb-6 flex items-center justify-between gap-3">
            <h1 class="text-2xl sm:text-3xl font-bold text-gray-900">Finaliser ma commande</h1>
            <span class="hidden sm:inline-flex items-center gap-1.5 rounded-full bg-teal-50 px-3 py-1.5 text-sm font-semibold text-teal-700">🔒 Paiement sécurisé</span>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

            {{-- Récapitulatif : sur téléphone, replié en une ligne au-dessus de la
                 carte (déplié sur ordinateur, à droite). --}}
            <aside class="order-1 lg:order-2">
                <div class="lg:sticky lg:top-24 space-y-4">
                    <details data-recap class="group rounded-2xl border border-gray-100 bg-white shadow-sm">
                        <summary class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 lg:hidden [&::-webkit-details-marker]:hidden">
                            <span class="flex min-w-0 items-center gap-3">
                                <span class="h-10 w-10 shrink-0 overflow-hidden rounded-lg bg-gray-100">
                                    @php $vignetteRecap = isset($lotArticles) ? $lotArticles->first()?->images->sortBy('order')->first() : $listing->images->first(); @endphp
                                    @if($vignetteRecap)
                                        <img src="{{ \App\Support\Vignette::url($vignetteRecap->url) }}" alt="" class="h-full w-full object-cover">
                                    @endif
                                </span>
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-semibold text-gray-900">{{ isset($lotArticles) ? 'Lot de ' . $lotArticles->count() . ' articles' : $listing->title }}</span>
                                    <span class="block text-xs text-gray-500">Voir le détail</span>
                                </span>
                            </span>
                            <span class="flex shrink-0 items-center gap-1.5 text-base font-bold text-teal-700">
                                {{ number_format($totalAmount ?? $listing->price, 2, ',', ' ') }} €
                                <svg class="h-5 w-5 text-gray-400 transition-transform group-open:rotate-180" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.17l3.71-3.94a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd"/></svg>
                            </span>
                        </summary>
                    <div class="border-t border-gray-100 p-5 sm:p-6 lg:border-t-0">
                        @if(isset($lotArticles))
                            {{-- Lot : tous les articles, payés en une fois. --}}
                            <p class="font-semibold text-gray-900">🛍️ Lot de {{ $lotArticles->count() }} articles</p>
                            <p class="text-sm text-gray-500">Vendu par {{ $lotVendeur->name ?? 'Utilisateur' }}</p>
                            <div class="mt-3 space-y-2">
                                @foreach($lotArticles as $article)
                                    <div class="flex items-center gap-3">
                                        <div class="h-11 w-11 shrink-0 overflow-hidden rounded-lg bg-gray-100">
                                            @if($article->images->first())
                                                <img src="{{ \App\Support\Vignette::url($article->images->sortBy('order')->first()->url) }}" alt="{{ $article->title }}" class="h-full w-full object-cover">
                                            @endif
                                        </div>
                                        <p class="min-w-0 flex-1 truncate text-sm text-gray-800">{{ $article->title }}</p>
                                        <p class="text-sm font-semibold text-gray-900">{{ number_format($article->price, 2, ',', ' ') }} €</p>
                                    </div>
                                @endforeach
                            </div>
                        @else
                        <div class="flex gap-4">
                            <div class="h-20 w-20 shrink-0 overflow-hidden rounded-xl bg-gray-100">
                                @if($listing->images->first())
                                    <img src="{{ \App\Support\Vignette::url($listing->images->first()->url) }}" alt="{{ $listing->title }}" class="h-full w-full object-cover">
                                @else
                                    <div class="grid h-full w-full place-items-center text-2xl text-gray-300" aria-hidden="true">📦</div>
                                @endif
                            </div>
                            <div class="min-w-0">
                                <p class="font-semibold text-gray-900">{{ $listing->title }}</p>
                                <p class="text-sm text-gray-500">Vendu par {{ $listing->user->name ?? 'Utilisateur' }}</p>
                            </div>
                        </div>
                        @endif

                        <div class="mt-5 space-y-3 border-t border-gray-100 pt-5 text-sm">
                            <div class="flex justify-between">
                                <span class="text-gray-500">{{ isset($lotArticles) ? 'Articles' : 'Prix article' }}</span>
                                <span class="font-semibold text-gray-900">{{ number_format($itemAmount ?? $listing->price, 2, ',', ' ') }} €</span>
                            </div>
                            @if(($lotRemise ?? 0) > 0)
                                <div class="flex justify-between">
                                    <span class="text-emerald-700">🎁 Remise lot −{{ $lotRemisePct }} %</span>
                                    <span class="font-semibold text-emerald-700">− {{ number_format($lotRemise, 2, ',', ' ') }} €</span>
                                </div>
                            @endif
                            <div class="flex justify-between">
                                <span class="text-gray-500">Protection acheteur 🛡️</span>
                                @if(($protectionOfferte ?? 0) > 0)
                                    <span class="text-right font-semibold text-emerald-700"><span class="mr-1 text-xs text-gray-400 line-through">{{ number_format($protectionOfferte, 2, ',', ' ') }} €</span> offerte (parrainage) 🎁</span>
                                @else
                                    <span class="font-semibold text-teal-700">{{ number_format($buyerProtectionFee ?? 0, 2, ',', ' ') }} €</span>
                                @endif
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-500">
                                    @php
                                        $deliveryLabel = match ($deliveryMethod ?? null) {
                                            'hand_delivery' => empty($vendeurPro) ? 'Remise en main propre' : 'Retrait en boutique 🏬',
                                            'livraison_pro' => 'Livraison par la boutique 🚚',
                                            'relay' => 'Point relais 🏪',
                                            default => 'Livraison',
                                        };
                                        $backParams = ['listing' => $listing];
                                        if ($transaction->listing_offer_id ?? null) { $backParams['offer'] = $transaction->listing_offer_id; }
                                    @endphp
                                    {{ $deliveryLabel }}
                                    <a href="{{ isset($lotArticles) ? route('lots.show', $lotVendeur) : route('checkout.show', $backParams) }}" class="ml-1 font-semibold text-teal-600 hover:text-teal-700">Modifier</a>
                                </span>
                                @if(($deliveryMethod ?? null) === 'hand_delivery')
                                    <span class="font-bold text-emerald-700">Gratuit</span>
                                @elseif(($deliveryMethod ?? null) === 'relay')
                                    <span class="font-semibold text-gray-900">{{ number_format($relayFee ?? 0, 2, ',', ' ') }} €</span>
                                @else
                                    <span class="font-semibold text-gray-900">{{ number_format($shippingFee ?? 0, 2, ',', ' ') }} €</span>
                                @endif
                            </div>
                            @if(($creditUtilise ?? 0) > 0)
                                <div class="flex justify-between">
                                    <span class="text-gray-500">Crédit Swap’Îles 💚</span>
                                    <span class="font-semibold text-emerald-700">− {{ number_format($creditUtilise, 2, ',', ' ') }} €</span>
                                </div>
                            @endif
                            <div class="flex items-center justify-between border-t border-gray-100 pt-3">
                                <span class="text-base font-bold text-gray-900">Total à payer</span>
                                <span class="text-2xl font-bold text-teal-700">{{ number_format($totalAmount ?? $listing->price, 2, ',', ' ') }} €</span>
                            </div>
                        </div>
                        <p class="mt-4 rounded-xl bg-teal-50 p-3 text-xs text-teal-800 lg:hidden">🛡️ Ton paiement est <strong>protégé</strong>. Le vendeur n'est payé qu'<strong>après confirmation</strong> de la remise ou de la réception.</p>
                    </div>
                    </details>
                    <script>
                        // Ordinateur : récapitulatif toujours déplié (le titre repliable est masqué).
                        (function () {
                            var d = document.querySelector('[data-recap]');
                            if (d && window.matchMedia('(min-width: 1024px)').matches) d.open = true;
                        })();
                    </script>

                    <div class="hidden gap-3 rounded-2xl border border-teal-100 bg-teal-50 p-4 text-sm text-teal-800 lg:flex">
                        <span class="text-lg" aria-hidden="true">🛡️</span>
                        <p>Ton paiement est <strong>protégé</strong>. Le vendeur n'est payé qu'<strong>après confirmation</strong> de la remise ou de la réception.</p>
                    </div>
                </div>
            </aside>

            {{-- Paiement (2e sur mobile, à gauche sur desktop) --}}
            <div class="order-2 lg:order-1">
                <div class="rounded-2xl border border-gray-100 bg-white p-5 sm:p-6 shadow-sm">
                    <h2 class="font-semibold text-gray-900">Paiement par carte</h2>

                    <form id="payment-form" class="mt-5">
                        <div id="payment-element"></div>

                        @if(($deliveryMethod ?? null) === 'hand_delivery')
                            <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                                <div class="font-semibold">📍 Lieu de remise en main propre</div>
                                <div class="mt-1">{{ $listing->hand_delivery_location ?: ($listing->location_address ?: 'Lieu à confirmer avec le vendeur.') }}</div>
                            </div>
                        @endif

                        {{-- Sur téléphone, c'est le bouton de la barre du bas (même formulaire). --}}
                        <button id="submit" type="submit" data-payer
                                class="mt-6 hidden w-full rounded-xl bg-teal-600 px-5 py-4 font-semibold text-white shadow-sm transition hover:bg-teal-700 focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-70 lg:block">
                            Payer {{ number_format($totalAmount ?? $listing->price, 2, ',', ' ') }} €
                        </button>

                        <div id="payment-message" class="mt-4 hidden text-sm font-medium text-red-600"></div>
                    </form>

                    <div class="mt-5 flex items-center justify-center gap-2 text-xs text-gray-400">
                        <span aria-hidden="true">🔒</span>
                        <span>Paiement chiffré et sécurisé via Stripe</span>
                    </div>
                </div>
            </div>

        </div>
    </div>
</section>

{{-- Barre du bas (mobile) : total + « Payer », sous le pouce. Le bouton
     soumet #payment-form (attribut form=) : même gestionnaire Stripe
     (confirmPayment) et même protection contre le double appui. --}}
<div data-barre-paiement class="lg:hidden fixed inset-x-0 bottom-0 z-40 border-t border-gray-100 bg-white/95 px-3 pt-3 shadow-[0_-8px_24px_-12px_rgba(15,23,42,.25)] backdrop-blur-xl"
     style="padding-bottom:calc(12px + env(safe-area-inset-bottom))">
    <div class="mx-auto flex max-w-xl items-center gap-3">
        <div class="min-w-0 shrink-0">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Total</p>
            <p class="text-lg font-extrabold leading-tight text-gray-900">{{ number_format($totalAmount ?? $listing->price, 2, ',', ' ') }} €</p>
        </div>
        <button type="submit" form="payment-form" data-payer data-cta-paiement
                class="flex h-[52px] min-w-0 flex-1 items-center justify-center gap-2 rounded-2xl bg-teal-600 px-3 text-base font-bold text-white shadow-lg shadow-teal-700/25 transition hover:bg-teal-700 active:scale-[.98] disabled:cursor-not-allowed disabled:opacity-70">
            🔒 Payer {{ number_format($totalAmount ?? $listing->price, 2, ',', ' ') }} €
        </button>
    </div>
</div>

<script src="https://js.stripe.com/v3/"></script>

<script>
const stripeKey = "{{ env('STRIPE_KEY') }}";
const clientSecret = "{{ $clientSecret ?? '' }}";

const messageEl = document.getElementById('payment-message');
const submitBtn = document.getElementById('submit');
// Les deux boutons « Payer » (dans le formulaire et dans la barre du bas sur
// téléphone) soumettent le même formulaire : ils sont désactivés ensemble.
const payButtons = Array.from(document.querySelectorAll('[data-payer]'));
payButtons.forEach((b) => { b.dataset.libelle = b.textContent.trim(); });

function setPaying(enCours) {
    payButtons.forEach((b) => {
        b.disabled = enCours;
        b.textContent = enCours ? 'Paiement en cours…' : b.dataset.libelle;
    });
}

if (!stripeKey || !clientSecret) {
    messageEl.textContent = "Stripe n’est pas correctement configuré. Vérifie STRIPE_KEY et STRIPE_SECRET dans le fichier .env.";
    messageEl.classList.remove('hidden');
    payButtons.forEach((b) => { b.disabled = true; });
} else {
    const stripe = Stripe(stripeKey);
    const elements = stripe.elements({ clientSecret });
    const paymentElement = elements.create('payment');
    paymentElement.mount('#payment-element');

    const form = document.getElementById('payment-form');
    let paiementEnCours = false;

    form.addEventListener('submit', async (e) => {
        e.preventDefault();

        // Feedback + protection contre le double-clic (les deux boutons)
        if (paiementEnCours) return;
        paiementEnCours = true;
        messageEl.classList.add('hidden');
        setPaying(true);

        const { error } = await stripe.confirmPayment({
            elements,
            confirmParams: {
                return_url: "{{ route('checkout.success', $transaction) }}"
            }
        });

        // En cas de succès, Stripe redirige vers return_url ; on ne réactive
        // les boutons qu'en cas d'erreur (l'acheteur reste sur la page).
        if (error) {
            messageEl.textContent = error.message;
            messageEl.classList.remove('hidden');
            // Message d'erreur sous la carte : ramené à l'écran sur téléphone.
            messageEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
            paiementEnCours = false;
            setPaying(false);
        }
    });
}
</script>
@endsection
