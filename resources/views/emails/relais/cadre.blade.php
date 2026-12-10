<!DOCTYPE html>
<html lang="fr">
<head><meta charset="UTF-8"><title>{{ $titre ?? "Swap'Îles" }}</title></head>
<body style="margin:0;padding:0;background:#f3f4f6;font-family:Arial,sans-serif;color:#111827;">
<div style="max-width:620px;margin:0 auto;padding:28px 16px;">
  <div style="background:#ffffff;border-radius:24px;overflow:hidden;border:1px solid #e5e7eb;">
    <div style="padding:24px;text-align:center;background:#0f766e;color:#ffffff;">
      <div style="font-size:26px;font-weight:900;">Swap'Îles</div>
      <div style="font-size:13px;margin-top:4px;">Programme points relais partenaires</div>
    </div>
    <div style="padding:28px;font-size:16px;line-height:1.7;color:#374151;">
      @yield('corps')
      @hasSection('bouton')
        <div style="text-align:center;margin-top:26px;">@yield('bouton')</div>
      @endif
      <p style="margin-top:26px;">À très vite,<br><strong>Emmanuel</strong><br>Swap'Îles</p>
    </div>
  </div>
  <p style="text-align:center;font-size:12px;color:#9ca3af;margin-top:14px;">Une question ? Réponds simplement à cet e-mail.</p>
</div>
</body>
</html>
