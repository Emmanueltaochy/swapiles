@extends('emails.relais.cadre', ['titre' => 'Candidature reçue'])
@section('corps')
<h1 style="font-size:22px;margin:0 0 14px;color:#111827;">Merci {{ $c->contact }}, votre candidature est bien reçue ✅</h1>
<p>Nous vérifions le dossier de <strong>{{ $c->commerce }}</strong> ({{ $c->ville }}) et vous répondons sous <strong>48 h ouvrées</strong>.</p>
<p>Ce que nous regardons : l'entreprise (SIRET), l'adresse, les horaires et les photos du commerce. Si tout est en ordre, vous recevrez un lien pour accéder à votre <strong>espace relais</strong> et commencer.</p>
<p style="background:#f0fdfa;border-radius:14px;padding:14px 16px;font-size:15px;">
💶 Rappel : {{ number_format((float) config('pricing.relay_merchant_fee', 1), 0, ',', ' ') }} € par colis remis, versés chaque mois · aucun frais · arrêt quand vous voulez.
</p>
@endsection
