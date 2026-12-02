{{-- Gros message aux acheteurs : enregistrer sa carte pour être prêt le jour J. --}}
@php $u = auth()->user(); $pret = $u?->encheres_carte_pm; @endphp
<div class="{{ $classe ?? '' }} overflow-hidden rounded-3xl {{ $pret ? 'bg-emerald-50 ring-1 ring-emerald-200' : 'bg-gradient-to-r from-amber-400 to-yellow-300' }} p-5 text-gray-900 shadow-sm">
    @if($pret)
        <p class="text-lg font-black">✅ Tu es prêt pour les lives !</p>
        <p class="mt-1 text-sm">Ta carte <b>{{ $u->encheres_carte_libelle }}</b> est enregistrée : le jour J, tu achètes et tu enchéris d’un geste.</p>
        <a href="{{ route('live.carte') }}" class="mt-2 inline-flex min-h-11 items-center text-sm font-extrabold text-emerald-800 underline">Gérer ma carte</a>
    @else
        <p class="text-xl font-black leading-tight">🎟️ Prépare-toi : enregistre ta carte maintenant</p>
        <p class="mt-1 text-sm font-semibold text-amber-950/90">Pour acheter en un geste et enchérir pendant les lives, ta carte doit être enregistrée. Fais-le dès aujourd’hui pour ne rien rater le jour J : rien n’est débité, tu ne paies que ce que tu achètes ou gagnes.</p>
        <a href="{{ $u ? route('live.carte') : route('register') }}" class="mt-4 inline-flex w-full items-center justify-center rounded-2xl bg-gray-950 px-6 py-3.5 font-extrabold text-white sm:w-auto">
            {{ $u ? '💳 Enregistrer ma carte' : 'Créer mon compte et enregistrer ma carte' }}
        </a>
    @endif
</div>
