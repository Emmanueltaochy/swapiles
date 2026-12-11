<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Support\Bio;
use App\Support\ComptePro;
use App\Support\Geocodage;
use App\Support\Horaires;
use App\Support\PhotoProfil;
use Illuminate\Http\Request;

/**
 * Vitrine du vendeur pro (sur son profil) : logo, présentation, adresse avec
 * carte, horaires (« ouvert maintenant »), téléphone et WhatsApp. Réglée par
 * le pro lui-même, gratuitement.
 */
class ProVitrineController extends Controller
{
    public function edit(Request $request)
    {
        $pro = $request->user();
        abort_unless(ComptePro::estPro($pro), 404);

        return view('account.pro.vitrine', [
            'pro' => $pro,
            'saisie' => Horaires::versSaisie($pro->pro_horaires),
        ]);
    }

    public function update(Request $request)
    {
        $pro = $request->user();
        abort_unless(ComptePro::estPro($pro), 404);

        $data = $request->validate([
            'logo' => ['nullable', 'image', 'max:5120'],
            'bio' => ['nullable', 'string', 'max:' . Bio::MAX],
            'pro_adresse' => ['nullable', 'string', 'max:255'],
            'pro_telephone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 +().-]{6,40}$/'],
            'pro_telephone_public' => ['nullable', 'boolean'],
            'pro_whatsapp' => ['nullable', 'boolean'],
        ] + Horaires::regles(), [
            'logo.image' => 'Le logo doit être une image.',
            'logo.max' => 'Logo trop lourd (5 Mo maximum).',
            'pro_telephone.regex' => 'Ce numéro de téléphone ne semble pas valide.',
            '*.date_format' => 'Heure au format 09:00.',
        ]);

        $bio = Bio::nettoyer($data['bio'] ?? null);
        if ($erreur = Bio::erreur($bio)) {
            return back()->withErrors(['bio' => $erreur])->withInput();
        }

        if ($request->hasFile('logo')) {
            PhotoProfil::remplacer($pro, $request->file('logo'));
        }

        $adresse = filled($data['pro_adresse'] ?? null) ? trim($data['pro_adresse']) : null;
        $champs = [
            'bio' => $bio,
            'pro_adresse' => $adresse,
            'pro_telephone' => filled($data['pro_telephone'] ?? null) ? trim($data['pro_telephone']) : null,
            'pro_telephone_public' => $request->boolean('pro_telephone_public'),
            'pro_whatsapp' => $request->boolean('pro_whatsapp'),
            'pro_horaires' => Horaires::depuisSaisie($data['horaires'] ?? []) ?: null,
        ];

        // Nouvelle adresse : on retrouve sa position pour la carte.
        if ($adresse !== $pro->pro_adresse || ($adresse && $pro->pro_latitude === null)) {
            [$champs['pro_latitude'], $champs['pro_longitude']] = Geocodage::adresse($adresse) ?? [null, null];
        }

        $pro->forceFill($champs)->save();

        $message = 'Vitrine enregistrée ✅';
        if ($adresse && $pro->pro_latitude === null) {
            $message .= ' Adresse introuvable sur la carte : vérifiez-la (numéro, rue, code postal, ville).';
        }

        return redirect()->route('account.pro.vitrine')->with('status', $message);
    }
}
