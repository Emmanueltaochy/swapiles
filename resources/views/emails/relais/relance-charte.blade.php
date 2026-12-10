@extends('emails.relais.cadre', ['titre' => 'Plus qu’une étape'])
@section('corps')
<h1 style="font-size:22px;margin:0 0 14px;color:#111827;">Plus qu'une étape pour recevoir vos premiers colis 📦</h1>
<p>Bonjour {{ $c->contact }},</p>
<p><strong>{{ $c->commerce }}</strong> est validé, mais n'apparaît pas encore sur la carte : il reste à accepter la charte dans votre espace relais. Ça prend 2 minutes.</p>
@endsection
@section('bouton')
<a href="{{ $lien }}" style="display:inline-block;background:#0f766e;color:#ffffff !important;text-decoration:none;font-weight:800;padding:14px 24px;border-radius:16px;">✅ Accepter la charte</a>
@endsection
