<?php

namespace App\Http\Controllers;

use App\Models\RelayPoint;
use App\Models\Transaction;
use App\Support\AdminEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/**
 * Page vitrine « Devenir point relais partenaire » (accessible via le footer).
 * Présente les avantages commerçant. Les statistiques ne sont affichées que
 * lorsqu'elles sont significatives (sinon on ne montre que la proposition de
 * valeur, pour éviter des chiffres vides au lancement du pilote).
 */
class RelayPartnerController extends Controller
{
    /** Seuil en-dessous duquel on masque les statistiques chiffrées. */
    private const STATS_MIN_PARCELS = 20;

    public function show()
    {
        $merchantFee = (float) config('pricing.relay_merchant_fee', 1.00);

        $activeRelays = RelayPoint::query()->active()->count();
        $parcelsDelivered = Transaction::query()->where('relay_status', 'collected')->count();
        $merchantEarned = (float) Transaction::query()->where('relay_status', 'collected')->sum('relay_merchant_fee');

        // Nombre de membres arrondi à la centaine (chiffre global, aucune donnée personnelle).
        $membres = (int) (floor(\App\Models\User::query()->where('is_banned', false)->count() / 100) * 100);

        return view('relay.partner', [
            'membres' => $membres,
            'territoireParDefaut' => \App\Support\TerritoireContext::resolve(request()),
            'conditions' => config('relais.conditions'),
            'merchantFee' => $merchantFee,
            'activeRelays' => $activeRelays,
            'parcelsDelivered' => $parcelsDelivered,
            'merchantEarned' => $merchantEarned,
            'showStats' => $parcelsDelivered >= self::STATS_MIN_PARCELS,
        ]);
    }

    /**
     * Candidature complète « Devenir point relais ».
     *
     * Tout est automatique : enregistrement, photos, accusé de réception au
     * commerçant, vérifications (SIRET, adresse, horaires…) en arrière-plan,
     * puis alerte à Emmanuel avec le résumé. Il ne reste qu'à valider.
     */
    public function submit(Request $request)
    {
        // Honeypot anti-spam : un bot remplit ce champ caché, un humain non.
        if (filled($request->input('website'))) {
            return back()->with('relay_contact_status', 'Merci ! Votre candidature est bien envoyée.');
        }

        $jours = array_keys(\App\Models\CandidatureRelais::JOURS);
        $heure = ['nullable', 'date_format:H:i'];
        $regles = [
            'commerce' => ['required', 'string', 'max:160'],
            'type_commerce' => ['required', 'in:' . implode(',', array_keys(\App\Models\CandidatureRelais::TYPES_COMMERCE))],
            'siret' => ['required', 'string', 'regex:/^[0-9 ]{14,20}$/'],
            'adresse' => ['required', 'string', 'max:191'],
            'code_postal' => ['required', 'regex:/^97[1-6][0-9]{2}$/'],
            'ville' => ['required', 'string', 'max:120'],
            'territoire' => ['required', 'in:' . implode(',', \App\Support\TerritoireContext::LABELS)],
            'capacite_colis' => ['required', 'integer', 'min:1', 'max:500'],
            'photo_devanture' => ['required', 'image', 'max:15360'],
            'photo_stockage' => ['required', 'image', 'max:15360'],
            'contact' => ['required', 'string', 'max:120'],
            'telephone' => ['required', 'string', 'max:40'],
            'email' => ['required', 'email', 'max:191'],
            'message' => ['nullable', 'string', 'max:2000'],
            'charte' => ['accepted'],
            'horaires' => ['required', 'array'],
        ];
        foreach ($jours as $jour) {
            foreach (['m1', 'm2', 'a1', 'a2'] as $champ) {
                $regles["horaires.$jour.$champ"] = $heure;
            }
        }

        $data = $request->validate($regles, [
            'commerce.required' => 'Indiquez le nom de votre commerce.',
            'type_commerce.required' => 'Choisissez le type de commerce.',
            'siret.required' => 'Indiquez le SIRET de votre commerce (14 chiffres, sur votre Kbis ou vos factures).',
            'siret.regex' => 'Le SIRET compte 14 chiffres.',
            'adresse.required' => 'Indiquez l’adresse du commerce.',
            'code_postal.required' => 'Indiquez le code postal.',
            'code_postal.regex' => 'Code postal des Outre-mer attendu (971, 972, 973, 974 ou 976).',
            'ville.required' => 'Indiquez la ville.',
            'capacite_colis.required' => 'Indiquez combien de colis vous pouvez ranger.',
            'photo_devanture.required' => 'Ajoutez une photo de votre devanture.',
            'photo_stockage.required' => 'Ajoutez une photo du coin où seront rangés les colis.',
            'photo_devanture.image' => 'La photo de la devanture doit être une image.',
            'photo_stockage.image' => 'La photo du coin stockage doit être une image.',
            'photo_devanture.max' => 'Photo trop lourde (15 Mo maximum).',
            'photo_stockage.max' => 'Photo trop lourde (15 Mo maximum).',
            'contact.required' => 'Indiquez votre nom.',
            'telephone.required' => 'Indiquez un numéro de téléphone.',
            'email.required' => 'Indiquez un e-mail.',
            'email.email' => 'Cet e-mail ne semble pas valide.',
            'charte.accepted' => 'Cochez la case pour accepter la charte des points relais.',
            '*.date_format' => 'Heure au format 09:00.',
        ]);

        // Horaires : 2 plages par jour au plus (matin, après-midi). Un jour
        // sans heure = fermé.
        $semaine = [];
        foreach ($jours as $jour) {
            $h = $data['horaires'][$jour] ?? [];
            $plages = [];
            foreach ([['m1', 'm2'], ['a1', 'a2']] as [$debut, $fin]) {
                if (! empty($h[$debut]) && ! empty($h[$fin]) && $h[$fin] > $h[$debut]) {
                    $plages[] = [$h[$debut], $h[$fin]];
                }
            }
            if ($plages) {
                $semaine[$jour] = $plages;
            }
        }
        if ($semaine === []) {
            return back()->withInput()->withErrors(['horaires' => 'Indiquez vos horaires d’ouverture (au moins un jour).']);
        }

        // Envoyée deux fois (double appui, page rechargée) : une seule candidature.
        $siret = preg_replace('/\D/', '', $data['siret']);
        $doublon = \App\Models\CandidatureRelais::query()
            ->where('siret', $siret)
            ->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($data['email']))])
            ->where('created_at', '>=', now()->subMinutes(30))
            ->exists();
        if ($doublon) {
            return redirect()->to(route('relay.partner') . '#candidature')->with('relay_contact_status', 'Merci ! Votre candidature est bien envoyée. Nous vérifions votre dossier et vous répondons sous 48 h par e-mail. 🌴');
        }

        $disque = \Illuminate\Support\Facades\Storage::disk('public');
        $compte = $request->user() ?? \App\Models\User::whereRaw('LOWER(email) = ?', [mb_strtolower($data['email'])])->first();

        $candidature = \App\Models\CandidatureRelais::create([
            'user_id' => $compte?->id,
            'commerce' => $data['commerce'],
            'type_commerce' => $data['type_commerce'],
            'siret' => $siret,
            'adresse' => $data['adresse'],
            'code_postal' => $data['code_postal'],
            'ville' => $data['ville'],
            'territoire' => $data['territoire'],
            'capacite_colis' => (int) $data['capacite_colis'],
            'horaires_semaine' => $semaine,
            'photo_devanture' => $disque->putFile('candidatures-relais', $request->file('photo_devanture')),
            'photo_stockage' => $disque->putFile('candidatures-relais', $request->file('photo_stockage')),
            'contact' => $data['contact'],
            'telephone' => $data['telephone'],
            'email' => mb_strtolower(trim($data['email'])),
            'message' => $data['message'] ?? null,
            'charte_lue_at' => now(),
            'statut' => 'a_valider',
            'source' => 'formulaire',
        ]);
        $candidature->forceFill(['horaires' => mb_substr($candidature->horairesTexte(), 0, 191)])->save();

        // Accusé de réception immédiat au commerçant.
        try {
            Mail::to($candidature->email)->send(new \App\Mail\RelaisMail('candidature-recue', 'Votre candidature point relais est bien reçue ✅', ['c' => $candidature]));
        } catch (\Throwable $e) {
            report($e);
        }

        // Vérifications automatiques (SIRET, adresse…) puis alerte à Emmanuel.
        \App\Jobs\VerifierCandidatureRelais::dispatch($candidature->id);

        $data['business'] = $data['commerce'];
        $data['name'] = $data['contact'];
        $data['phone'] = $data['telephone'];
        $data['city'] = $data['ville'];

        // Commerce démarché par mail : sa fiche de prospection passe à « Intéressé ».
        try {
            $prospect = \App\Models\RelaisProspect::query()
                ->where(fn ($q) => $q->where('id', (int) session('relais_prospect'))->orWhereRaw('LOWER(email) = ?', [mb_strtolower($data['email'])]))
                ->first();
            if ($prospect) {
                $prospect->noterEtape('✅ A envoyé le formulaire « Devenir partenaire »');
                $prospect->forceFill([
                    'formulaire_at' => now(),
                    'statut' => in_array($prospect->statut, ['nouveau', 'contacte'], true) ? 'interesse' : $prospect->statut,
                    'notes' => trim(($prospect->notes ? $prospect->notes . "\n" : '') . now()->format('d/m') . ' : formulaire rempli par ' . $data['name'] . ' (' . $data['phone'] . ')'),
                ])->save();
            }
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            AdminEvent::notify(
                'Nouvelle demande point relais',
                $data['business'] . ' à ' . $data['city'] . ' — ' . $data['name'] . ' (' . $data['phone'] . ')',
                null,
                'relay_request'
            );
        } catch (\Throwable $e) {
            report($e);
        }

        return redirect()->to(route('relay.partner') . '#candidature')->with('relay_contact_status', 'Merci ! Votre candidature est bien envoyée. Nous vérifions votre dossier et vous répondons sous 48 h par e-mail. 🌴');
    }
}
