<x-filament-panels::page>
    @php $n = fn ($v) => number_format((int) $v, 0, ',', ' '); @endphp

    {{-- L'essentiel : combien de téléphones recevront la notification --}}
    <div style="display:grid;gap:1rem;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));">
        @foreach([
            ['🍎 iPhone / iPad', $ios, $iosPret],
            ['🤖 Android', $android, $androidPret],
            ['📱 Total prêts à recevoir', $total, $iosPret || $androidPret],
        ] as [$libelle, $nombre, $pret])
            <x-filament::section>
                <div style="font-size:.85rem;font-weight:700;opacity:.65;">{{ $libelle }}</div>
                <div style="font-size:2.3rem;font-weight:800;line-height:1.1;margin-top:.3rem;">{{ $n($nombre) }}</div>
                @unless($pret)
                    <div style="margin-top:.35rem;font-size:.75rem;font-weight:700;color:#b45309;">⚠️ envoi pas configuré</div>
                @endunless
            </x-filament::section>
        @endforeach
    </div>
    <p style="font-size:.75rem;opacity:.55;margin-top:-.5rem;">Téléphones qui ont accepté les notifications et ouvert l'appli ces {{ $joursActivite }} derniers jours.</p>

    @if($interrompu)
        <x-filament::section>
            <x-slot name="heading">⚠️ Un envoi a été coupé en route</x-slot>
            <p style="font-size:.9rem;">
                « {{ $interrompu['envoi']->titre }} » ({{ $interrompu['envoi']->created_at->format('d/m à H:i') }}) n’est pas arrivé partout :
                <strong>{{ $n($interrompu['manquants']) }} téléphone(s)</strong> ne l’ont pas reçu.
                Le bouton l’envoie seulement à eux : ceux qui l’ont déjà reçue ne seront pas dérangés une autre fois.
            </p>
            <div style="margin-top:.7rem;">
                <x-filament::button color="warning" icon="heroicon-o-paper-airplane" wire:click="finirEnvoi({{ $interrompu['envoi']->id }})"
                    wire:confirm="Envoyer « {{ $interrompu['envoi']->titre }} » aux {{ $n($interrompu['manquants']) }} téléphone(s) qui ne l’ont pas reçue ?">
                    Finir l’envoi ({{ $n($interrompu['manquants']) }})
                </x-filament::button>
            </div>
        </x-filament::section>
    @endif

    @if($relancePortefeuille > 0)
        <x-filament::section>
            <x-slot name="heading">💳 Portefeuilles commencés mais pas finis ({{ $n($relancePortefeuille) }})</x-slot>
            <p style="font-size:.9rem;">
                Ces membres ont commencé à activer leur portefeuille sans finir (la page Stripe tournait sans fin dans l’appli).
                La relance leur envoie une notification « {{ \App\Jobs\RelancePortefeuille::TITRE }} » et un e-mail,
                selon leurs réglages. Ceux qui ont fini entre-temps sur Stripe ne reçoivent rien, et personne n’est relancé deux fois en 30 jours.
            </p>
            <div style="margin-top:.7rem;display:flex;flex-wrap:wrap;gap:.6rem;">
                <x-filament::button color="gray" icon="heroicon-o-envelope" wire:click="apercuRelancePortefeuille">M’envoyer l’e-mail en aperçu</x-filament::button>
                <x-filament::button color="primary" icon="heroicon-o-paper-airplane" wire:click="lancerRelancePortefeuille"
                    wire:confirm="Relancer {{ $n($relancePortefeuille) }} membre(s) (notification + e-mail) ?">
                    Lancer la relance ({{ $n($relancePortefeuille) }})
                </x-filament::button>
            </div>
        </x-filament::section>
    @endif

    {{-- Le formulaire --}}
    <x-filament::section>
        <x-slot name="heading">Nouvelle notification</x-slot>

        <form wire:submit="send" style="display:flex;flex-direction:column;gap:1.25rem;">
            {{ $this->form }}

            <div style="display:flex;flex-wrap:wrap;gap:.6rem;">
                <x-filament::button type="submit" color="primary" icon="heroicon-o-bell-alert"
                    wire:confirm="Envoyer cette notification à {{ $n($total) }} téléphone(s) ?">
                    Envoyer à tous
                </x-filament::button>
                <x-filament::button type="button" wire:click="apercu" color="gray" icon="heroicon-o-device-phone-mobile">
                    M’envoyer un aperçu
                </x-filament::button>
            </div>
        </form>
    </x-filament::section>
</x-filament-panels::page>
