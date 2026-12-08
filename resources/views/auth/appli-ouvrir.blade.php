<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Retour dans l'appli — Swap'Îles</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f9fafb; font-family: system-ui, -apple-system, sans-serif; color: #111827; }
        .carte { max-width: 22rem; margin: 1rem; padding: 2rem 1.5rem; background: #fff; border-radius: 1.25rem; box-shadow: 0 10px 30px -12px rgba(15,23,42,.25); text-align: center; }
        a { display: block; margin-top: 1.25rem; padding: .9rem 1rem; border-radius: .9rem; background: #0f766e; color: #fff; font-weight: 700; text-decoration: none; }
        p { color: #6b7280; line-height: 1.5; }
    </style>
</head>
<body>
    <div class="carte">
        <div style="font-size:2.5rem">🌴</div>
        <h1 style="font-size:1.25rem;margin:.5rem 0">Connexion réussie</h1>
        <p>On te ramène dans l’appli Swap’Îles…</p>
        <a href="{{ $lien }}">Revenir dans l’appli</a>
    </div>
    <script>window.location.href = @json($lien);</script>
</body>
</html>
