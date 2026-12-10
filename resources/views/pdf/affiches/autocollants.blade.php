<!doctype html>
<html lang="fr">
<head>@include('pdf.affiches._tete')
<style>
    .planche { width: 100%; margin-top: 48mm; }
    .planche td { width: 105mm; height: 100mm; text-align: center; vertical-align: middle; }
    .sticker { display: inline-block; width: 95mm; height: 95mm; border-radius: 6mm; background: #0f766e; color: #fff; text-align: center; }
    .pastille { display: inline-block; background: #fff; border-radius: 4mm; padding: 3mm 5mm; margin-top: 11mm; }
</style>
</head>
<body>
    <div class="c gris" style="position: absolute; top: 14mm; left: 0; width: 100%; font-size: 9pt;">À imprimer sur papier autocollant (ou à scotcher), puis découper. · {{ $nom }}</div>
    <table class="planche">
        @foreach([0, 1] as $ligne)
            <tr>
                @foreach([0, 1] as $col)
                    <td>
                        <div class="sticker">
                            <div class="pastille"><img src="{{ $logo }}" alt="Swap’Îles" style="width: 52mm;"></div>
                            <div class="b" style="font-size: 25pt; letter-spacing: 0.5mm; margin-top: 8mm;">POINT</div>
                            <div class="b" style="font-size: 25pt; letter-spacing: 0.5mm;">RELAIS</div>
                            <div class="clair" style="font-size: 10pt; margin-top: 4mm;">Colis déposés et retirés ici</div>
                        </div>
                    </td>
                @endforeach
            </tr>
        @endforeach
    </table>
</body>
</html>
