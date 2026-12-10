<?php

/*
|--------------------------------------------------------------------------
| Charte des points relais Swap'Îles
|--------------------------------------------------------------------------
| Règles acceptées par chaque commerçant (page /points-relais/charte).
| Changer une règle de fond => changer « charte_version » : les commerçants
| devront accepter la nouvelle version à leur prochaine visite.
| La commission par colis est dans config/pricing.php (relay_merchant_fee).
*/

return [
    'charte_version' => '2026-10-b',

    // L'acheteur a ce nombre de jours pour retirer son colis, ensuite retour au vendeur.
    'delai_garde_jours' => (int) env('RELAIS_DELAI_GARDE_JOURS', 10),

    // Taille des colis acceptés (un petit commerce n'est pas un entrepôt).
    'poids_max_kg' => (float) env('RELAIS_POIDS_MAX_KG', 15),
    'longueur_max_cm' => (int) env('RELAIS_LONGUEUR_MAX_CM', 100),

    // Versement mensuel par virement, à partir de ce solde.
    'versement_minimum' => (float) env('RELAIS_VERSEMENT_MINIMUM', 10),

    // Arrêt sans frais, avec ce préavis pour vider les colis en stock.
    'preavis_jours' => 15,

    // Colis perdu ou remis sans code par la faute du commerçant : sa valeur
    // peut lui être retenue sur ses commissions, dans cette limite par colis.
    'plafond_responsabilite' => (float) env('RELAIS_PLAFOND_RESPONSABILITE', 100),

    // Vol avec effraction, sinistre : le commerçant envoie la preuve (plainte,
    // déclaration à l'assurance) dans ce délai, sinon la perte est sa faute.
    'delai_justificatif_jours' => 7,

    // Prospection (mails aux commerces repérés) : envois par jour au plus.
    // La boîte contact@ est plafonnée à 1 000 e-mails/jour pour tout le site.
    'prospection_par_jour' => (int) env('RELAIS_PROSPECTION_PAR_JOUR', 40),

    // CANDIDATURES : conditions vérifiées automatiquement (formulaire
    // « Devenir point relais »). Emmanuel ne fait que valider le résumé.
    'conditions' => [
        // Ouvert au moins N jours par semaine…
        'jours_min' => (int) env('RELAIS_JOURS_MIN', 5),
        // …dont le samedi (les clients viennent après le travail ou le week-end).
        'samedi_obligatoire' => (bool) env('RELAIS_SAMEDI_OBLIGATOIRE', true),
        // …et au moins N heures d'ouverture par semaine.
        'heures_min' => (float) env('RELAIS_HEURES_MIN', 25),
        // Place pour au moins N colis.
        'capacite_min' => (int) env('RELAIS_CAPACITE_MIN', 5),
        // Un autre point relais à moins de N mètres : signalé (pas bloquant).
        'distance_min_m' => (int) env('RELAIS_DISTANCE_MIN_M', 300),
    ],

    // Lien d'accès envoyé au commerçant validé (espace relais), en jours.
    'acces_jours' => 14,

    // Relance si la charte n'est pas acceptée N jours après la validation.
    'relance_charte_jours' => 3,

    // TVA des DOM (taux normal). Guyane et Mayotte : TVA non applicable.
    'taux_tva' => ['La Réunion' => 8.5, 'Martinique' => 8.5, 'Guadeloupe' => 8.5],
];
