@extends('emails.relais.cadre', ['titre' => 'Bienvenue'])
@section('corps')
<h1 style="font-size:22px;margin:0 0 14px;color:#111827;">Bienvenue chez les points relais Swap'Îles 🎉</h1>
<p>Bonne nouvelle {{ $c->contact }} : <strong>{{ $c->commerce }}</strong> est validé comme point relais.</p>
<p><strong>Dernière étape (2 minutes) :</strong> ouvrez votre espace relais avec le bouton ci-dessous et acceptez la charte. Votre commerce apparaît alors <strong>automatiquement</strong> sur la carte, et les membres de votre île pourront choisir votre commerce pour leurs colis.</p>
<ul style="padding-left:18px;margin:14px 0;">
  <li>Un vendeur dépose un colis → vous confirmez en un clic.</li>
  <li>L'acheteur vient le chercher → il vous donne un code, vous le saisissez.</li>
  <li>{{ number_format((float) config('pricing.relay_merchant_fee', 1), 0, ',', ' ') }} € par colis remis, versés chaque mois.</li>
</ul>
<p>Dans votre espace relais, rubrique <strong>« Mes affiches à imprimer »</strong> : affiches vitrine, affichette comptoir, autocollants et flyers à votre nom, prêts à imprimer.</p>
@if($c->compte_cree)
<p style="font-size:14px;color:#6b7280;">Nous avons créé votre compte Swap'Îles avec l'adresse {{ $c->email }}. Une fois connecté, choisissez votre mot de passe depuis votre espace relais.</p>
@endif
@endsection
@section('bouton')
<a href="{{ $lien }}" style="display:inline-block;background:#0f766e;color:#ffffff !important;text-decoration:none;font-weight:800;padding:14px 24px;border-radius:16px;">🏪 Ouvrir mon espace relais</a>
<p style="font-size:12px;color:#9ca3af;margin-top:10px;">Lien personnel, valable {{ (int) config('relais.acces_jours', 14) }} jours.</p>
@endsection
