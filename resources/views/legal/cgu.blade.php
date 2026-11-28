@extends('layouts.app')

@section('title', 'Conditions générales d\'utilisation — Swap\'Îles')

@section('content')
<section class="bg-gray-50 min-h-screen py-10">
    <div class="max-w-3xl mx-auto px-4 sm:px-6">
        <div class="rounded-2xl border border-gray-100 bg-white p-6 sm:p-10 shadow-sm text-gray-700 leading-relaxed space-y-4">
            <h1 class="text-3xl font-extrabold text-gray-900">Conditions générales d'utilisation (CGU)</h1>
            <p class="text-sm text-gray-400">Dernière mise à jour : 28 novembre 2026</p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">1. Objet</h2>
            <p>
                Swap'Îles est une place de marché en ligne qui met en relation des particuliers et des professionnels pour
                l'achat, la vente, l'échange et le don d'articles, notamment d'occasion, principalement dans les territoires
                ultramarins, y compris lors de ventes en direct (« lives »).
                Les présentes CGU encadrent l'utilisation du site.
            </p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">2. Inscription</h2>
            <p>
                L'inscription est gratuite et réservée aux personnes majeures (ou mineures avec l'accord de leur
                représentant légal). Vous vous engagez à fournir des informations exactes et à préserver la
                confidentialité de vos identifiants.
            </p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">3. Rôle de la plateforme</h2>
            <p>
                Swap'Îles est un <strong>intermédiaire technique</strong>. Les transactions sont conclues directement
                entre membres. Swap'Îles n'est pas partie au contrat de vente et n'est pas propriétaire des articles.
                Le paiement en ligne sécurisé est fourni via notre partenaire Stripe.
            </p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">4. Obligations des membres</h2>
            <p>Chaque membre s'engage à ne pas publier d'annonces :</p>
            <ul class="list-disc pl-6 space-y-1">
                <li>portant sur des produits illicites, contrefaits, dangereux ou interdits à la vente ;</li>
                <li>trompeuses, frauduleuses ou portant atteinte aux droits de tiers ;</li>
                <li>à caractère injurieux, discriminatoire ou contraire à l'ordre public.</li>
            </ul>
            <p>Les vendeurs s'engagent à décrire fidèlement leurs articles et à expédier dans les délais convenus.</p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">5. Contenus</h2>
            <p>
                Vous restez responsable des contenus (photos, descriptions) que vous publiez. Swap'Îles peut retirer
                tout contenu non conforme et suspendre un compte en cas de manquement.
            </p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">6. Responsabilité</h2>
            <p>
                Swap'Îles met tout en œuvre pour assurer le bon fonctionnement du service mais ne peut garantir une
                disponibilité permanente. La responsabilité de la qualité, de la conformité et de la livraison des
                articles incombe aux membres vendeurs.
            </p>

            @if(config('referral.enabled') || \App\Support\ParrainageService::actifPour(auth()->user()))
                <h2 class="text-xl font-bold text-gray-900 pt-4">6 bis. Parrainage</h2>
                <p>Le programme de parrainage est régi par ses <a href="{{ route('parrainage.conditions') }}" class="font-semibold text-teal-700">conditions particulières</a>, qui font partie des présentes CGU.</p>
            @endif

            <h2 id="lives" class="text-xl font-bold text-gray-900 pt-4">6 ter. Lives, enchères et cadeaux</h2>
            <p>
                Les membres autorisés peuvent présenter leurs articles en vidéo en direct. Les conditions d'achat, d'enchère et
                de paiement pendant les lives figurent dans les <a href="{{ route('legal.cgv') }}#lives" class="font-semibold text-teal-700">CGV (articles 8 à 10)</a>.
            </p>
            <ul class="list-disc pl-6 space-y-1">
                <li><strong>Vendeur</strong> : il est seul responsable des articles présentés, de leur description à l'oral comme à l'écrit, des prix, des modes de remise qu'il propose et du respect de ses engagements (rendez-vous, dépôt en point relais, livraison).</li>
                <li><strong>Chat</strong> : les messages doivent rester respectueux. Le vendeur peut masquer un message ou exclure un spectateur de son live ; Swap'Îles peut suspendre un compte en cas d'abus.</li>
                <li><strong>Replays</strong> : un live peut être enregistré et publié en replay par le vendeur. Les prénoms et messages des spectateurs affichés dans le chat apparaissent alors dans le replay. Un membre peut demander le retrait d'un de ses messages en écrivant à Swap'Îles.</li>
                <li><strong>Interdits en live</strong> : les mêmes que pour les annonces (article 4), ainsi que toute vente fictive, offre de complaisance (enchérir sur ses propres articles ou faire enchérir un proche pour faire monter le prix) ou incitation à payer en dehors de Swap'Îles.</li>
            </ul>

            <h3 id="cadeaux" class="text-lg font-bold text-gray-900 pt-2">Règlement des cadeaux gratuits en live</h3>
            <ul class="list-disc pl-6 space-y-1">
                <li><strong>Organisateur</strong> : le vendeur qui offre le cadeau pendant son live. Swap'Îles fournit l'outil de tirage au sort et n'est pas l'organisateur ni le fournisseur du cadeau.</li>
                <li><strong>Gratuit et sans obligation d'achat</strong> : aucun achat, aucune offre et aucun paiement ne sont demandés pour participer.</li>
                <li><strong>Participation</strong> : réservée aux membres connectés présents dans le live, une seule participation par compte et par cadeau, pendant la durée affichée. Le vendeur ne peut pas participer à son propre cadeau.</li>
                <li><strong>Tirage</strong> : à la fin du compte à rebours, un gagnant est tiré au sort de façon automatique et aléatoire parmi les participants ; chaque participant a la même chance. Le prénom du gagnant est annoncé dans le live.</li>
                <li><strong>Remise du cadeau</strong> : le gagnant est prévenu et convient de la remise avec le vendeur par message. Le cadeau ne peut pas être échangé contre de l'argent.</li>
                <li><strong>Fraude</strong> : l'utilisation de plusieurs comptes ou de tout procédé pour fausser le tirage entraîne l'annulation de la participation et peut entraîner la suspension du compte.</li>
            </ul>

            <h2 class="text-xl font-bold text-gray-900 pt-4">7. Résiliation</h2>
            <p>Vous pouvez fermer votre compte à tout moment. Swap'Îles peut suspendre un compte en cas de non-respect des CGU.</p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">8. Droit applicable</h2>
            <p>Les présentes CGU sont soumises au droit français. En cas de litige, une solution amiable sera recherchée en priorité.</p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">9. Contact</h2>
            <p><a href="mailto:contact@swapiles.com" class="font-semibold text-teal-700">contact@swapiles.com</a></p>

            <p class="pt-4">
                Éditeur : Emmanuel Taochy (EI) — 124 route des canots, 97427 Étang-Salé, La Réunion — SIRET 884 270 604 00025.
            </p>
        </div>
    </div>
</section>
@endsection
