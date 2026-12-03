{{-- Une bulle de la conversation (et, pour le destinataire, l'avertissement
     « demande d'acompte » juste dessous). Utilisée par la page ET par l'envoi
     instantané (réponse JSON de MessageController) : même rendu partout.
     Variables : $message, $user (l'autre membre), $hasListing, $listing,
     $pendingOffers. --}}
@php
    $mine = $message->sender_id === auth()->id();
    $extrait = fn ($m) => $m ? (filled($m->body) ? \Illuminate\Support\Str::limit($m->body, 90) : ($m->hasAttachment() ? ($m->isVideoAttachment() ? '🎥 Vidéo' : '📷 Photo') : '')) : '';
    $pendingOffers = $pendingOffers ?? collect();
@endphp
<div class="group relative mb-1.5 flex items-end {{ $mine ? 'justify-end' : 'justify-start' }}"
     data-message-id="{{ $message->id }}"
     data-message-auteur="{{ $mine ? 'ton message' : $user->name }}"
     data-message-extrait="{{ $extrait($message) }}">
    {{-- Flèche « répondre » qui apparaît en glissant --}}
    <span data-fleche-reponse class="pointer-events-none absolute left-0 top-1/2 -translate-y-1/2 text-lg text-gray-400 opacity-0" aria-hidden="true">↩</span>

    @if($mine)
        <button type="button" data-repondre class="mr-1 hidden h-8 w-8 shrink-0 place-items-center rounded-full text-gray-400 hover:bg-gray-100 md:group-hover:grid" aria-label="Répondre">↩</button>
    @endif

    <div data-bulle class="max-w-[78%] transition-transform will-change-transform">
        @if($message->replyTo)
            <button type="button" data-aller-a="{{ $message->replyTo->id }}"
                    class="mb-0.5 block w-full rounded-2xl {{ $mine ? 'border-r-4 border-teal-300 bg-teal-50 text-right' : 'border-l-4 border-gray-300 bg-gray-50 text-left' }} px-3 py-1.5 text-xs text-gray-600">
                <span class="block font-semibold text-gray-700">{{ $message->replyTo->sender_id === auth()->id() ? 'Toi' : ($message->replyTo->sender->name ?? $user->name) }}</span>
                <span class="line-clamp-2">{{ $extrait($message->replyTo) }}</span>
            </button>
        @endif

        <div class="rounded-3xl px-4 py-2.5 text-[15px] leading-snug {{ $mine ? 'rounded-br-md bg-teal-600 text-white' : 'rounded-bl-md bg-gray-100 text-gray-900' }}">
            @if($message->hasAttachment())
                <div class="-mx-2 mb-2 overflow-hidden rounded-2xl">
                    @if($message->isVideoAttachment())
                        <video controls preload="metadata" class="max-h-80 w-full rounded-2xl bg-black">
                            <source src="{{ $message->attachmentUrl() }}" type="{{ $message->attachment_mime }}">
                        </video>
                    @else
                        <img src="{{ $message->attachmentUrl() }}" alt="Pièce jointe" loading="lazy" class="js-zoomable max-h-80 w-full cursor-zoom-in rounded-2xl object-cover">
                    @endif
                </div>
            @endif
            @if(filled($message->body))
                <p class="whitespace-pre-line break-words">{{ $message->body }}</p>
            @endif

            @if($hasListing)
                @php
                    $inlineOffer = null;

                    if (!$mine && isset($pendingOffers) && str_contains((string) $message->body, 'Nouvelle offre')) {
                        foreach ($pendingOffers as $offer) {
                            if (str_contains($message->body, (string) $offer->amount)) {
                                $inlineOffer = $offer;
                                break;
                            }
                        }
                    }

                    $acceptedInlineOffer = null;

                    if (!$mine && str_contains((string) $message->body, 'offre de') && str_contains((string) $message->body, 'acceptée')) {
                        foreach (\App\Models\ListingOffer::where('listing_id', $listing->id)
                            ->where('buyer_id', auth()->id())
                            ->where('status', 'accepted')
                            ->latest()
                            ->get() as $acceptedOffer) {
                            if (str_contains($message->body, (string) $acceptedOffer->amount)) {
                                $acceptedInlineOffer = $acceptedOffer;
                                break;
                            }
                        }
                    }
                @endphp

                @if($acceptedInlineOffer)
                    <div class="mt-3 rounded-2xl border border-emerald-100 bg-emerald-50 p-3 text-emerald-900">
                        <p class="text-sm font-semibold">✅ Offre acceptée</p>
                        <a href="{{ route('checkout.show', ['listing' => $listing, 'offer' => $acceptedInlineOffer->id]) }}"
                           class="mt-3 flex min-h-12 w-full items-center justify-center rounded-xl bg-emerald-600 px-4 py-3.5 text-base font-bold text-white hover:bg-emerald-700">
                            Acheter à {{ number_format($acceptedInlineOffer->amount, 0, ',', ' ') }} €
                        </a>
                    </div>
                @endif

                @if($inlineOffer)
                    <div class="mt-3 rounded-2xl border border-teal-100 bg-white p-3 text-gray-900 shadow-sm">
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-teal-700">Répondre à cette offre</p>
                        {{-- Fitts : l'action principale est grande et seule sur sa ligne ;
                             « Refuser » est un lien texte placé à part, loin d'« Accepter ». --}}
                        <form method="POST" action="{{ route('offers.accept', $inlineOffer) }}" data-envoi-unique="Acceptation…">
                            @csrf
                            <button class="flex min-h-12 w-full items-center justify-center rounded-xl bg-teal-600 px-4 text-base font-bold text-white hover:bg-teal-700">Accepter {{ number_format($inlineOffer->amount, 0, ',', ' ') }} €</button>
                        </form>
                        <form method="POST" action="{{ route('offers.counter', ['listing' => $listing, 'user' => $user]) }}" class="mt-2 flex gap-2" data-envoi-unique="Envoi…">
                            @csrf
                            <input type="number" name="amount" min="1" required placeholder="Autre prix" inputmode="numeric" aria-label="Montant de la contre-offre"
                                   class="min-h-11 w-full min-w-0 flex-1 rounded-xl border border-gray-200 px-3 text-base text-gray-900 outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-100">
                            <button class="min-h-11 shrink-0 rounded-xl border-2 border-gray-900 bg-white px-4 text-sm font-bold text-gray-900 hover:bg-gray-50">Contre-offre</button>
                        </form>
                        <form method="POST" action="{{ route('offers.refuse', $inlineOffer) }}" class="mt-3 border-t border-gray-100 pt-1 text-center" data-envoi-unique="Refus…">
                            @csrf
                            <button class="min-h-11 px-4 text-sm font-semibold text-gray-500 underline-offset-2 hover:text-gray-800 hover:underline">Refuser l’offre</button>
                        </form>
                    </div>
                @endif
            @endif

            <p class="mt-1 text-right text-[10px] {{ $mine ? 'text-white/70' : 'text-gray-400' }}">{{ $message->created_at->format('H:i') }}</p>
        </div>
    </div>

    @unless($mine)
        <button type="button" data-repondre class="ml-1 hidden h-8 w-8 shrink-0 place-items-center rounded-full text-gray-400 hover:bg-gray-100 md:group-hover:grid" aria-label="Répondre">↩</button>
    @endunless
</div>

{{-- Demande d'acompte : avertissement juste sous le message, pour celui qui le reçoit. --}}
@if(! $mine && ($message->flag_kind ?? null) === 'acompte')
    <div class="mb-3 mr-8 rounded-2xl border border-amber-300 bg-amber-50 px-3 py-2.5 text-xs text-amber-900" role="alert">
        <p class="font-bold">⚠️ Attention : demande d’acompte</p>
        <p class="mt-0.5">{{ \App\Support\MessageModeration::ACOMPTE_AVERTISSEMENT }}</p>
        <p class="mt-1">Un doute ? <a href="{{ route('profiles.show', $user) }}" class="font-semibold underline">Signale ce membre</a> depuis son profil.</p>
    </div>
@endif
