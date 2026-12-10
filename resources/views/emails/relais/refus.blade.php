@extends('emails.relais.cadre', ['titre' => 'Votre candidature'])
@section('corps')
<h1 style="font-size:22px;margin:0 0 14px;color:#111827;">Votre candidature point relais</h1>
<p>Bonjour {{ $c->contact }},</p>
<p>Merci pour l'intérêt que vous portez à Swap'Îles. Nous ne pouvons pas retenir <strong>{{ $c->commerce }}</strong> comme point relais pour le moment :</p>
<p style="background:#f9fafb;border-radius:14px;padding:14px 16px;">{!! nl2br(e($motif)) !!}</p>
<p>Si votre situation change, vous pouvez déposer une nouvelle candidature à tout moment sur swapiles.com/devenir-point-relais.</p>
@endsection
