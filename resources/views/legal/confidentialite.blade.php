@extends('layouts.app')

@section('title', 'Politique de confidentialité — Swap\'Îles')

@section('content')
<section class="bg-gray-50 min-h-screen py-10">
    <div class="max-w-3xl mx-auto px-4 sm:px-6">
        <div class="rounded-2xl border border-gray-100 bg-white p-6 sm:p-10 shadow-sm text-gray-700 leading-relaxed space-y-4">
            <h1 class="text-3xl font-extrabold text-gray-900">Politique de confidentialité</h1>
            <p class="text-sm text-gray-400">Dernière mise à jour : 22 juillet 2026</p>

            <p>
                Cette politique explique quelles données personnelles Swap'Îles collecte, pourquoi, et vos droits
                conformément au Règlement Général sur la Protection des Données (RGPD).
            </p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">1. Responsable du traitement</h2>
            <p>Emmanuel Taochy (EI) — 124 route des canots, 97427 Étang-Salé, La Réunion. Contact : contact@swapiles.com</p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">2. Données collectées</h2>
            <ul class="list-disc pl-6 space-y-1">
                <li>Données d'inscription : nom, e-mail, mot de passe (chiffré), territoire.</li>
                <li>Connexion avec Google, Apple ou Facebook (si vous la choisissez) : ils nous transmettent uniquement votre nom, votre adresse e-mail (avec Apple, éventuellement une adresse relais qui masque la vôtre) et un identifiant de compte. Nous n'avons accès ni à votre mot de passe ni à vos contacts.</li>
                <li>Données de profil et d'annonces : photos, descriptions, adresse d'expédition.</li>
                <li>Données de transaction : historique d'achats/ventes, coordonnées de livraison.</li>
                <li>Données de paiement : gérées directement par Stripe — Swap'Îles ne stocke jamais votre numéro de carte ni votre IBAN.</li>
                <li>Données techniques : adresse IP, appareil, pages consultées (mesure d'audience).</li>
            </ul>

            <h2 class="text-xl font-bold text-gray-900 pt-4">3. Finalités</h2>
            <p>
                Fournir le service (mise en relation, paiement, livraison), assurer la sécurité, améliorer la plateforme,
                et communiquer avec vous (e-mails de transaction, informations importantes).
            </p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">4. Partage des données</h2>
            <p>
                Vos données ne sont partagées qu'avec les prestataires nécessaires au service : <strong>Stripe</strong>
                (paiements), <strong>Colissimo / La Poste</strong> (livraison), et l'hébergeur. Aucune revente de données à des tiers.
            </p>
            <p>
                <strong>Remplissage par l'IA</strong> : si vous touchez « Remplir la fiche avec l'IA » au dépôt d'une annonce,
                les photos choisies (réduites) sont envoyées à <strong>Anthropic</strong>, notre fournisseur d'intelligence artificielle,
                uniquement pour proposer le titre, la description, la catégorie et le prix. De même, la <strong>recherche par photo</strong> (📷 dans la barre
                de recherche) envoie la photo à Anthropic pour la transformer en mots-clés. Les photos ne sont jamais conservées : nous gardons
                seulement la proposition obtenue (titre ou mots-clés), la date et le compte utilisé, pour le suivi et la lutte contre les abus.
                Rien n'est envoyé si vous n'utilisez pas ces boutons.
            </p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">5. Durée de conservation</h2>
            <p>Vos données sont conservées le temps nécessaire à la fourniture du service et aux obligations légales (comptables, fiscales).</p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">6. Vos droits</h2>
            <p>
                Vous disposez d'un droit d'accès, de rectification, d'effacement, d'opposition et de portabilité de vos
                données. Pour l'exercer : <a href="mailto:contact@swapiles.com" class="font-semibold text-teal-700">contact@swapiles.com</a>.
                Vous pouvez aussi saisir la CNIL.
            </p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">7. Cookies & mesure d'audience</h2>
            <p>
                Le site utilise des cookies strictement <strong>nécessaires à son fonctionnement</strong> (session, sécurité)
                qui ne requièrent pas de consentement. Avec votre accord, il utilise également des outils de <strong>mesure
                d'audience et de publicité</strong> — <strong>Meta Pixel</strong> (Meta Platforms) et <strong>Google Tag /
                Analytics</strong> (Google) — afin de mesurer la performance du site et de nos campagnes.
            </p>
            <p>
                Ces outils ne sont <strong>activés qu'après votre consentement</strong> via le bandeau cookies. Vous pouvez
                refuser, ou modifier votre choix en supprimant les cookies du site dans votre navigateur.
            </p>

            @if(config('referral.enabled') || \App\Support\ParrainageService::actifPour(auth()->user()))
                <h2 class="text-xl font-bold text-gray-900 pt-4">8. Programme de parrainage</h2>
                <p>
                    Si vous invitez un proche ou êtes invité, nous traitons : votre <strong>code de parrainage</strong>, le lien
                    entre parrain et filleul, l'avancement du filleul (inscription, 1er achat terminé) et les crédits de votre
                    portefeuille. Base légale : l'exécution du programme auquel vous participez (<a href="{{ route('parrainage.conditions') }}" class="font-semibold text-teal-700">conditions du parrainage</a>).
                </p>
                <p>
                    <strong>Lien d'invitation.</strong> Quand un lien d'invitation est ouvert, nous enregistrons l'adresse IP sous
                    une forme <strong>chiffrée et irréversible</strong>, le type d'appareil et la date, uniquement pour retrouver le
                    code si l'application est installée juste après. Ces données sont <strong>effacées automatiquement après 7 jours</strong>.
                    Un cookie garde le code de parrainage pendant 30 jours au plus, jusqu'à l'inscription.
                </p>
                <p>
                    <strong>Prévention de la fraude.</strong> Avant de verser une récompense, nous vérifions que parrain et filleul
                    sont deux personnes différentes : identifiant d'appareil, empreinte de la carte bancaire fournie par notre
                    prestataire de paiement Stripe (jamais le numéro de carte), adresse e-mail et numéro de téléphone. Ces
                    contrôles sont automatiques ; une récompense refusée peut être réexaminée sur simple demande à
                    <a href="mailto:contact@swapiles.com" class="font-semibold text-teal-700">contact@swapiles.com</a>.
                    Le parrain ne voit de son filleul que son prénom, l'initiale de son nom et l'étape atteinte.
                </p>
            @endif

        </div>
    </div>
</section>
@endsection
