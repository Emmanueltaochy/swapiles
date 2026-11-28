@extends('layouts.app')

@section('title', 'Conditions générales de vente — Swap\'Îles')

@section('content')
@php
    $e = fn ($v) => \App\Support\TableauDeBord::euros((float) $v);
    $taux = fn ($v) => str_replace('.', ',', (string) round((float) $v * 100, 1)) . ' %';
    $protection = $taux(config('pricing.protection_rate', 0.10));
    $protectionMin = $e(config('pricing.protection_floor', 0.50));
    $protectionMax = $e(config('pricing.protection_cap', 15));
    $commissionPro = $taux(config('pricing.pro_commission_rate', 0.05));
    $fraisRelais = $e(config('pricing.relay_fee', 3));
    $fraisLive = $taux(config('pricing.live_commission_rate', 0.10)) . ' du prix + ' . $e(config('pricing.live_commission_fixe', 0.30));
@endphp
<section class="bg-gray-50 min-h-screen py-10">
    <div class="max-w-3xl mx-auto px-4 sm:px-6">
        <div class="rounded-2xl border border-gray-100 bg-white p-6 sm:p-10 shadow-sm text-gray-700 leading-relaxed space-y-4">
            <h1 class="text-3xl font-extrabold text-gray-900">Conditions générales de vente (CGV)</h1>
            <p class="text-sm text-gray-400">Dernière mise à jour : 28 novembre 2026</p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">1. Ventes entre membres</h2>
            <p>
                Les ventes réalisées sur Swap'Îles sont conclues directement entre le vendeur et l'acheteur, qu'ils soient
                particuliers ou professionnels. Swap'Îles agit comme intermédiaire technique : elle met les membres en
                relation et fournit un service de paiement sécurisé, mais n'est ni le vendeur ni le propriétaire des articles.
            </p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">2. Paiement sécurisé</h2>
            <p>
                Pour les achats par carte bancaire, le paiement est encaissé de manière sécurisée via notre prestataire
                Stripe et <strong>conservé jusqu'à la confirmation de réception</strong> par l'acheteur. Le montant revenant
                au vendeur lui est ensuite reversé sur son portefeuille Swap'Îles.
            </p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">3. Frais</h2>
            <ul class="list-disc pl-6 space-y-1">
                <li><strong>Entre particuliers : aucune commission</strong> n'est prélevée sur le vendeur, qui reçoit le prix de vente affiché.</li>
                <li><strong>Protection acheteur</strong>, payée par l'acheteur sur chaque article payé en ligne : <strong>{{ $protection }} du prix</strong> de l'article, avec un minimum de {{ $protectionMin }} et un maximum de {{ $protectionMax }}.</li>
                <li><strong>Vendeurs professionnels</strong> : une commission de <strong>{{ $commissionPro }}</strong> est retenue sur le prix de vente ; l'acheteur paie la protection acheteur comme pour tout achat (voir les <a href="{{ route('legal.vendeurs-pro') }}" class="font-semibold text-teal-700">conditions vendeurs professionnels</a>). Une commission réduite ou offerte peut être accordée temporairement, par exemple aux « Vendeurs fondateurs » des lives ; elle est alors indiquée au vendeur.</li>
                <li><strong>Ventes en live</strong> (achats et enchères) : l'acheteur paie le <strong>prix annoncé, sans frais ajoutés</strong> ; la protection acheteur est comprise. Le vendeur, particulier ou professionnel, paie des frais de service de <strong>{{ $fraisLive }} par article vendu</strong>, retenus sur le montant qui lui est versé. Ces frais remplacent, pour les ventes en live, la protection acheteur et la commission professionnelle.</li>
                <li><strong>Point relais</strong> : {{ $fraisRelais }} payés par l'acheteur quand il choisit un point relais.</li>
                <li><strong>Livraison</strong> : Colissimo au tarif réel, ou livraison par le vendeur au prix qu'il fixe (voir l'article 4).</li>
            </ul>
            <p>
                Tous les frais sont affichés clairement <strong>avant la validation du paiement</strong>. Swap'Îles peut faire
                évoluer ces frais ; les frais applicables sont ceux affichés au moment de la transaction.
            </p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">4. Livraison et remise</h2>
            <p>Selon les options proposées par le vendeur, l'article est remis :</p>
            <ul class="list-disc pl-6 space-y-1">
                <li><strong>en main propre</strong>, au lieu indiqué dans l'annonce ou à un <strong>rendez-vous</strong> fixé par le vendeur (lieu et horaire) ;</li>
                <li>dans un <strong>point relais</strong> partenaire choisi par l'acheteur, où il le retire avec son code ;</li>
                <li>par <strong>Colissimo</strong> (La Poste) ;</li>
                <li>par une <strong>livraison faite par le vendeur lui-même</strong>, gratuite ou au prix qu'il fixe. Pendant un live, ce prix n'est payé qu'une fois par acheteur et par live, même pour plusieurs articles.</li>
            </ul>
            <p>Le vendeur s'engage à remettre ou expédier l'article dans les meilleurs délais après le paiement.</p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">5. Protection acheteur & réception</h2>
            <p>
                L'acheteur dispose d'un délai pour confirmer la bonne réception de l'article. En l'absence de
                confirmation, un mécanisme automatique peut clôturer la transaction. En cas de problème (article non
                conforme, non reçu), l'acheteur doit contacter Swap'Îles avant la libération des fonds.
            </p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">6. Litiges, retours et remboursements</h2>
            <ul class="list-disc pl-6 space-y-1">
                <li>Grâce au paiement sécurisé, les fonds sont conservés jusqu'à ce que l'acheteur confirme la bonne réception de l'article.</li>
                <li>Si l'article n'est <strong>pas reçu</strong>, ou s'il est <strong>significativement non conforme</strong> à l'annonce (défaut majeur non signalé, contrefaçon, article différent), l'acheteur doit le signaler à Swap'Îles dans un délai de <strong>2 jours</strong> suivant la réception (ou la date de livraison estimée en cas de non-réception), <strong>avant de confirmer la réception</strong>.</li>
                <li>Après examen du litige, Swap'Îles peut procéder au <strong>remboursement de l'acheteur tant que les fonds n'ont pas été versés au vendeur</strong>. Le retour de l'article au vendeur peut être demandé, aux frais de la partie responsable.</li>
                <li>Une fois la réception confirmée par l'acheteur (ou après expiration du délai automatique), la transaction est finalisée et les fonds sont versés au vendeur.</li>
                <li>Les transactions réalisées <strong>hors paiement en ligne</strong> (espèces, échange, remise en main propre sans paiement par Swap'Îles) ne bénéficient pas de la protection paiement Swap'Îles.</li>
            </ul>

            <h2 class="text-xl font-bold text-gray-900 pt-4">7. Droit de rétractation</h2>
            <p>
                Les ventes entre particuliers ne relèvent pas du droit de rétractation de 14 jours prévu par le Code de la
                consommation, réservé aux achats conclus auprès de vendeurs <strong>professionnels</strong>. La protection
                acheteur Swap'Îles décrite ci-dessus s'y substitue. Un vendeur agissant à titre professionnel demeure tenu
                de respecter l'ensemble de ses obligations légales, dont le droit de rétractation, y compris pour les ventes
                conclues pendant un live ou par enchère.
            </p>

            <h2 id="lives" class="text-xl font-bold text-gray-900 pt-4">8. Ventes en direct (lives)</h2>
            <p>
                Pendant un live, le vendeur présente ses articles en vidéo. Un article proposé <strong>à prix fixe</strong> peut
                être acheté au prix affiché : il est alors réservé quelques minutes à l'acheteur le temps du paiement, puis
                remis selon le mode de remise choisi par l'acheteur parmi ceux que le vendeur propose pour ce live.
            </p>
            <p>
                Pendant le live, l'acheteur paie <strong>le prix annoncé par le vendeur</strong>, protection acheteur comprise, sans
                frais ajoutés (article 3) ; seuls les frais de point relais ou de livraison éventuels s'ajoutent, et ils sont
                indiqués avant la confirmation.
            </p>
            <p>
                <strong>Achat en un geste et panier du live.</strong> Si l'acheteur a enregistré sa carte (article 10), il peut
                acheter directement depuis le live : le détail du prix (article, frais de point relais ou de livraison) et le total lui sont présentés, et l'article n'est ajouté à son <strong>panier du live</strong> que
                lorsqu'il le confirme. L'achat est alors ferme. Tous les articles du panier (achats et enchères remportées) sont
                payés <strong>en une seule fois à la fin du live</strong>, ou au plus tard deux heures après le premier achat.
                Les frais de livraison par le vendeur et de point relais ne sont comptés qu'une fois par live.
            </p>

            <h2 id="encheres" class="text-xl font-bold text-gray-900 pt-4">9. Enchères en live</h2>
            <p>
                Swap'Îles fournit un service de <strong>courtage en ligne</strong> au sens de l'article L321-3 du Code de commerce :
                la plateforme met en relation vendeur et enchérisseurs, <strong>n'adjuge aucun bien</strong> et ne réalise pas de
                vente aux enchères publiques. La vente est conclue entre le vendeur et l'acheteur, lorsque le vendeur
                <strong>accepte</strong> la meilleure offre.
            </p>
            <ul class="list-disc pl-6 space-y-1">
                <li>Le vendeur fixe un prix de départ, un montant minimum entre deux offres et une durée. Une offre faite dans les dernières secondes peut prolonger le compte à rebours, sauf si le vendeur a choisi le mode « mort subite ».</li>
                <li><strong>Toute offre est ferme</strong> : en enchérissant, le membre s'engage à acheter l'article au montant de son offre si elle est la meilleure et que le vendeur l'accepte. Une offre ne peut pas être retirée pendant l'enchère.</li>
                <li>Les <strong>pré-enchères</strong>, placées avant le début de l'enchère, sont des offres fermes qui comptent dès son lancement ; tant que l'enchère n'a pas commencé, l'enchérisseur peut modifier la sienne.</li>
                <li>À la fin du compte à rebours, le vendeur est libre d'<strong>accepter</strong> la meilleure offre ou de <strong>garder</strong> l'article.</li>
                <li>Quand le vendeur accepte, l'article est ajouté au <strong>panier du live</strong> du gagnant, au prix de son offre (protection acheteur comprise), plus, le cas échéant, les frais de point relais ou de livraison. Le panier est <strong>débité automatiquement</strong> sur sa carte enregistrée à la fin du live (article 8 et article 10).</li>
                <li>Si la banque refuse ou demande une vérification, rien n'est débité : le gagnant dispose de <strong>15 minutes</strong> pour payer lui-même chaque article. À défaut, la vente est annulée et l'article peut être proposé à la deuxième meilleure offre, à son propre montant.</li>
                <li>Un membre qui remporte deux enchères sans les payer peut perdre la possibilité d'enchérir.</li>
                <li>Les prix sont réels : les comptes à rebours et le nombre d'offres affichés correspondent aux offres effectivement reçues.</li>
            </ul>

            <h2 id="carte" class="text-xl font-bold text-gray-900 pt-4">10. Carte enregistrée et autorisation de débit</h2>
            <p>
                Pour enchérir et acheter en un geste pendant les lives, le membre enregistre une carte bancaire. La carte est
                conservée par notre prestataire de paiement <strong>Stripe</strong> ; Swap'Îles ne connaît que son type et ses
                quatre derniers chiffres. <strong>Aucun montant n'est débité lors de l'enregistrement.</strong>
            </p>
            <p>
                En enregistrant sa carte, le membre <strong>autorise Swap'Îles, via Stripe, à la débiter</strong>, sans nouvelle
                saisie de sa part, du montant de son panier du live : (a) les enchères qu'il a remportées et que le vendeur a
                acceptées, et (b) les achats en un geste qu'il a confirmés, frais compris tels qu'affichés. Le panier est débité
                en une seule fois à la fin du live, ou au plus tard deux heures après le premier achat. Chaque débit fait l'objet
                d'une notification et apparaît dans « Mes achats ».
            </p>
            <p>
                Le membre peut <strong>retirer sa carte à tout moment</strong> depuis la page « Ma carte pour les lives » ;
                il ne peut alors plus enchérir ni acheter en un geste jusqu'à l'enregistrement d'une nouvelle carte. Le retrait
                n'annule pas les achats déjà confirmés ni les enchères déjà remportées : s'ils ne peuvent pas être débités, le
                membre dispose de 15 minutes pour les payer lui-même.
            </p>

            <h2 class="text-xl font-bold text-gray-900 pt-4">11. Contact</h2>
            <p><a href="mailto:contact@swapiles.com" class="font-semibold text-teal-700">contact@swapiles.com</a></p>

        </div>
    </div>
</section>
@endsection
