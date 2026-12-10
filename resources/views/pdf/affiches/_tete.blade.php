{{-- En-tête commun des affiches : page sans marge, couleurs Swap'Îles. --}}
<meta charset="utf-8">
<title>{{ $a['titre'] }} — Swap’Îles</title>
<style>
    @page { size: {{ $a['l'] }}mm {{ $a['h'] }}mm; margin: 0; }
    html, body { margin: 0; padding: 0; }
    body { font-family: 'DejaVu Sans', sans-serif; color: #134e4a; }
    @unless($pourPdf)
        body { width: {{ $a['l'] }}mm; min-height: {{ $a['h'] }}mm; background: #fff; overflow: hidden; }
    @endunless
    table { border-collapse: collapse; }
    td { vertical-align: top; padding: 0; }
    .c { text-align: center; }
    .b { font-weight: bold; }
    .teal { background: #0f766e; color: #fff; }
    .clair { color: #ccfbf1; }
    .gris { color: #4b5563; }
</style>
