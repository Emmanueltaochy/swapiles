{{-- Grand compte à rebours jusqu'au lancement officiel des lives. --}}
@if(\App\Support\LancementLive::avant())
    @php $cible = \App\Support\LancementLive::date(); @endphp
    <div data-compte-a-rebours data-cible="{{ $cible->toIso8601String() }}" class="{{ $classe ?? '' }} text-center">
        <p class="text-xs font-extrabold uppercase tracking-[.2em] {{ ($clair ?? false) ? 'text-teal-700' : 'text-teal-200' }}">🚀 Lancement des lives</p>
        <p class="mt-1 text-sm font-bold {{ ($clair ?? false) ? 'text-gray-700' : 'text-white/90' }}">{{ ucfirst(\App\Support\LancementLive::texte()) }} (heure de La Réunion)</p>
        <div class="mx-auto mt-3 grid max-w-md grid-cols-4 gap-2">
            @foreach(['jours' => 'jours', 'heures' => 'heures', 'minutes' => 'min', 'secondes' => 's'] as $cle => $libelle)
                <div class="rounded-2xl {{ ($clair ?? false) ? 'bg-teal-900 text-white' : 'bg-white/10 text-white ring-1 ring-white/20 backdrop-blur' }} py-3">
                    <p data-{{ $cle }} class="text-3xl font-black tabular-nums sm:text-5xl">--</p>
                    <p class="text-[11px] font-bold uppercase tracking-wide opacity-80">{{ $libelle }}</p>
                </div>
            @endforeach
        </div>
    </div>
    @once
        <script>
            (function () {
                function tic() {
                    document.querySelectorAll('[data-compte-a-rebours]').forEach(function (bloc) {
                        var reste = Math.max(0, new Date(bloc.dataset.cible).getTime() - Date.now());
                        var s = Math.floor(reste / 1000);
                        var v = { jours: Math.floor(s / 86400), heures: Math.floor(s % 86400 / 3600), minutes: Math.floor(s % 3600 / 60), secondes: s % 60 };
                        Object.keys(v).forEach(function (k) { var el = bloc.querySelector('[data-' + k + ']'); if (el) el.textContent = String(v[k]).padStart(2, '0'); });
                        if (reste === 0 && !bloc.dataset.fini) { bloc.dataset.fini = '1'; setTimeout(function () { location.reload(); }, 1500); }
                    });
                }
                tic();
                if (!window.swpCompteARebours) window.swpCompteARebours = setInterval(tic, 1000);
            })();
        </script>
    @endonce
@endif
