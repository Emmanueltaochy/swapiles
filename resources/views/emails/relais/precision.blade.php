@extends('emails.relais.cadre', ['titre' => 'Une précision'])
@section('corps')
<h1 style="font-size:22px;margin:0 0 14px;color:#111827;">Il nous manque une petite précision</h1>
<p>Bonjour {{ $c->contact }},</p>
<p>Votre candidature pour <strong>{{ $c->commerce }}</strong> est presque prête. Il nous manque juste ceci :</p>
<p style="background:#fffbeb;border-radius:14px;padding:14px 16px;">{!! nl2br(e($message)) !!}</p>
<p><strong>Répondez simplement à cet e-mail</strong> (avec la photo ou l'information demandée) et nous finalisons votre dossier.</p>
@endsection
