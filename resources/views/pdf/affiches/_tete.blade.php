{{-- En-tête commun des affiches : page sans marge, couleurs Swap'Îles. --}}
<meta charset="utf-8">
<title>{{ $a['titre'] }} — Swap’Îles</title>
<style>
    @font-face { font-family: 'Poppins'; font-weight: bold; src: url('{{ $f('fonts/Poppins-Bold.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Poppins'; font-weight: normal; src: url('{{ $f('fonts/Poppins-SemiBold.ttf') }}') format('truetype'); }
    @page { size: {{ $a['l'] }}mm {{ $a['h'] }}mm; margin: 0; }
    html, body { margin: 0; padding: 0; }
    body { font-family: 'Poppins', 'DejaVu Sans', sans-serif; color: #fff; background: #0c5a53; }
    @unless($pourPdf)
        body { width: {{ $a['l'] }}mm; height: {{ $a['h'] }}mm; position: relative; overflow: hidden; }
    @endunless
    table { border-collapse: collapse; }
    td { vertical-align: top; padding: 0; }
    .c { text-align: center; }
    .b { font-weight: bold; }
    .clair { color: #ccfbf1; }
    .lime { color: #c4f135; }
    .pill { background: #c4f135; color: #0b3f3a; }
    .abs { position: absolute; }
</style>
