/**
 * NAVIGATION SANS RECHARGEMENT (Turbo).
 *
 * Avant : chaque toucher d'onglet rechargeait une page entière — écran figé,
 * puis blanc, puis tout redessiné, styles et scripts compris. C'est ce qui
 * trahissait « un site dans une appli ».
 *
 * Maintenant : Turbo va chercher la page suivante en arrière-plan et ne
 * remplace que le contenu. Styles, scripts et connexion restent en mémoire,
 * l'entête et la barre du bas ne clignotent plus. Le site reste servi en
 * direct : toute modification du site arrive dans l'appli sans mise à jour.
 *
 * Volontairement prudent :
 *  - les FORMULAIRES gardent leur fonctionnement d'avant (rechargement
 *    complet), sauf les recherches qui le demandent explicitement
 *    (data-turbo="true"). Connexion, dépôt d'annonce, paiement : rien ne
 *    change pour eux ;
 *  - les pages sensibles (paiement, Stripe, dépôt et modification d'annonce,
 *    messagerie, administration…) s'ouvrent toujours par un rechargement
 *    complet, comme avant.
 */
import * as Turbo from '@hotwired/turbo';

Turbo.config.forms.mode = 'optin';

// Notre propre barre de chargement (voir plus bas) remplace celle de Turbo.
Turbo.config.drive.progressBarDelay = 999999;

/**
 * Adresses qui s'ouvrent toujours par un rechargement complet.
 *
 * Soit elles redirigent vers un autre site (Stripe), soit leur page porte
 * des scripts lourds écrits pour un chargement classique (paiement, dépôt
 * d'annonce avec photos, messagerie), soit elles AGISSENT quand on les
 * charge (liste des messages marqués lus, changement d'île).
 */
const RECHARGEMENT_COMPLET = [
    '/admin',
    '/checkout/',
    '/stripe/',
    '/portefeuille/',
    '/deposer-une-annonce',
    '/mes-annonces/',
    '/messages',
    '/territoire/',
    '/transactions/',
    '/mon-compte/ventes/',
    '/magic-link/',
    '/email/',
    '/n/',
    '/connexion',
    '/inscription',
    '/deconnexion',
];

/**
 * Adresses à ne jamais précharger : les charger AGIT (messages marqués lus,
 * île changée, lien de paiement créé…). Un simple défilement ne doit pas
 * déclencher l'action.
 */
const JAMAIS_PRECHARGER = RECHARGEMENT_COMPLET;

function commencePar(chemin, liste) {
    return liste.some((prefixe) => chemin === prefixe || chemin.startsWith(prefixe));
}

function cheminDe(url) {
    try {
        return new URL(url, window.location.href).pathname;
    } catch (e) {
        return '';
    }
}

// Lien vers une page sensible : on laisse le navigateur faire un chargement
// classique (annuler « turbo:click » rend la main au navigateur).
document.addEventListener('turbo:click', (event) => {
    if (commencePar(cheminDe(event.detail.url), RECHARGEMENT_COMPLET)) {
        event.preventDefault();
    }
});

// Visite lancée autrement qu'au clic (redirection, Turbo.visit) : même règle.
document.addEventListener('turbo:before-visit', (event) => {
    if (commencePar(cheminDe(event.detail.url), RECHARGEMENT_COMPLET)) {
        event.preventDefault();
        window.location.href = event.detail.url;
    }
});

document.addEventListener('turbo:before-prefetch', (event) => {
    const lien = event.target;
    if (lien && commencePar(cheminDe(lien.href), JAMAIS_PRECHARGER)) {
        event.preventDefault();
    }
});

/**
 * PRÉCHARGEMENT AU TOUCHER.
 *
 * Turbo précharge un lien au survol de la souris — mais sur un téléphone,
 * ce « survol » n'arrive qu'au moment du clic : aucun gain. On le déclenche
 * dès que le doigt se pose (~150 ms d'avance), et on l'annule si le doigt
 * glisse, c'est-à-dire si l'on faisait simplement défiler.
 */
let lienTouche = null;

document.addEventListener('touchstart', (event) => {
    const lien = event.target.closest && event.target.closest('a[href]');
    if (!lien) return;

    lienTouche = lien;
    lien.dispatchEvent(new MouseEvent('mouseenter', { bubbles: false, cancelable: false }));
}, { capture: true, passive: true });

document.addEventListener('touchmove', () => {
    if (!lienTouche) return;

    lienTouche.dispatchEvent(new MouseEvent('mouseleave', { bubbles: false, cancelable: false }));
    lienTouche = null;
}, { capture: true, passive: true });

/**
 * BARRE DE CHARGEMENT ET ONGLET ALLUMÉ À L'INSTANT.
 *
 * Le clic sur un lien suivi par Turbo est « intercepté » : le gestionnaire
 * générique de la mise en page ne le voit plus. On acquitte donc le geste
 * ici, sur l'événement de Turbo.
 */
/**
 * Menu du bas : la bulle glisse tout de suite sous l'onglet touché, sans
 * attendre la page suivante (comme les applis Instagram ou Facebook).
 */
function allerSurOnglet(lien) {
    document.querySelectorAll('[data-onglet]').forEach((onglet) => {
        onglet.classList.remove('text-teal-700');
        onglet.classList.add('text-gray-500');
        onglet.removeAttribute('aria-current');
    });
    lien.classList.remove('text-gray-500');
    lien.classList.add('text-teal-700');
    lien.setAttribute('aria-current', 'page');

    const bulle = document.querySelector('[data-bulle]');
    if (bulle) {
        bulle.style.transform = 'translateX(' + (Number(lien.dataset.onglet) * 100) + '%)';
        bulle.classList.remove('opacity-0');
    }
}

// Liens d'onglet ouverts sans Turbo (rechargement complet) : même geste.
document.addEventListener('click', (event) => {
    const lien = event.target.closest && event.target.closest('[data-onglet]');
    if (lien) allerSurOnglet(lien);
});

function barre(active) {
    const element = document.getElementById('swp-chargement');
    if (element) element.classList.toggle('actif', active);
}

document.addEventListener('turbo:click', (event) => {
    if (event.defaultPrevented) return;

    const lien = event.target;
    if (lien && lien.hasAttribute && lien.hasAttribute('data-onglet')) {
        allerSurOnglet(lien);
    }

    barre(true);
});

/**
 * SILHOUETTE DE LA PAGE SUIVANTE.
 *
 * Si le serveur met plus de 150 ms à répondre, on montre tout de suite la
 * forme de la page attendue (grille d'annonces, ou fiche d'annonce) en cases
 * grises, comme une appli. Rien ne s'affiche si la page arrive vite, ou si sa
 * version gardée en mémoire s'affiche d'abord (onglet déjà visité).
 */
let minuteurSilhouette = null;

function formeAttendue(chemin) {
    if (chemin.startsWith('/annonce/')) return 'fiche';
    if (['/', '/recherche', '/favoris', '/pour-vous', '/meilleurs-dressings'].includes(chemin)
        || chemin.startsWith('/iles/') || chemin.startsWith('/profil/')) return 'grille';
    return null;
}

function cacherSilhouette() {
    clearTimeout(minuteurSilhouette);
    const element = document.getElementById('swp-squelette');
    if (element) element.hidden = true;
}

document.addEventListener('turbo:visit', (event) => {
    cacherSilhouette();
    if (event.detail.action === 'restore') return;

    const forme = formeAttendue(cheminDe(event.detail.url));
    if (!forme) return;

    minuteurSilhouette = setTimeout(() => {
        const element = document.getElementById('swp-squelette');
        if (!element) return;
        element.dataset.forme = forme;
        element.hidden = false;
    }, 150);
});

document.addEventListener('turbo:before-render', cacherSilhouette);
document.addEventListener('turbo:load', cacherSilhouette);
document.addEventListener('turbo:fetch-request-error', cacherSilhouette);

document.addEventListener('turbo:submit-start', () => barre(true));
document.addEventListener('turbo:load', () => barre(false));
document.addEventListener('turbo:fetch-request-error', () => barre(false));
document.addEventListener('turbo:frame-missing', () => barre(false));

/**
 * AVANT DE GARDER LA PAGE EN MÉMOIRE (pour le retour arrière instantané).
 *
 * Turbo photographie la page qu'on quitte et la réaffiche telle quelle au
 * retour. Il ne faut pas photographier un menu ouvert, une fenêtre de
 * signalement ou un défilement bloqué : on remet tout au repos.
 */
document.addEventListener('turbo:before-cache', () => {
    document.body.style.overflow = '';
    barre(false);
    cacherSilhouette();

    const menu = document.getElementById('menu-mobile');
    if (menu) menu.hidden = true;
    document.querySelectorAll('[data-menu-ouvrir]').forEach((b) => b.setAttribute('aria-expanded', 'false'));

    const filtres = document.querySelector('[data-filtres-panneau]');
    if (filtres && !window.matchMedia('(min-width: 1024px)').matches) {
        filtres.classList.add('hidden');
        document.querySelector('[data-filtres-fond]')?.classList.add('hidden');
    }

    document.querySelectorAll('[data-report-modal]').forEach((m) => m.classList.add('hidden'));
    document.querySelectorAll('details[open]').forEach((d) => d.removeAttribute('open'));

    const resultats = document.getElementById('header-search-results');
    if (resultats) resultats.classList.add('hidden');
});

/**
 * MESURE D'AUDIENCE (site web seulement — l'appli n'en charge aucune).
 *
 * Google et Meta ne comptent une page vue qu'au chargement complet. Sans ce
 * relais, toutes les pages ouvertes via Turbo disparaîtraient des
 * statistiques.
 */
let premierChargement = true;

document.addEventListener('turbo:load', () => {
    if (premierChargement) {
        premierChargement = false;
        return;
    }

    if (typeof window.gtag === 'function') {
        window.gtag('event', 'page_view', {
            page_location: window.location.href,
            page_title: document.title,
        });
    }

    if (typeof window.fbq === 'function') {
        window.fbq('track', 'PageView');
    }
});

/**
 * JETON DE SÉCURITÉ TOUJOURS FRAIS.
 *
 * Dans l'appli, une page peut rester ouverte des jours : on la quitte, on
 * revient. Son jeton de sécurité, lui, a pu expirer entre-temps, et le premier
 * envoi (message, favori, formulaire) échouait — ce que les membres prenaient
 * pour une déconnexion. Au retour au premier plan après quelques minutes, on
 * demande un jeton neuf et on le pose partout dans la page. L'appel prolonge
 * aussi la session côté serveur.
 */
const ABSENCE_AVANT_RAFRAICHISSEMENT = 5 * 60 * 1000;
let cacheeDepuis = null;

function poserJeton(jeton) {
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta) meta.setAttribute('content', jeton);
    document.querySelectorAll('input[name="_token"]').forEach((champ) => { champ.value = jeton; });
}

async function rafraichirJeton() {
    try {
        const reponse = await fetch('/jeton', {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
            cache: 'no-store',
        });
        if (!reponse.ok) return;

        const { jeton } = await reponse.json();
        if (jeton) poserJeton(jeton);
    } catch (e) {
        // Hors connexion : on réessaiera au prochain retour.
    }
}

document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden') {
        cacheeDepuis = Date.now();
        return;
    }

    if (cacheeDepuis && Date.now() - cacheeDepuis > ABSENCE_AVANT_RAFRAICHISSEMENT) {
        rafraichirJeton();
    }
    cacheeDepuis = null;
});

// Page restaurée depuis la mémoire du navigateur (retour arrière).
window.addEventListener('pageshow', (event) => {
    if (event.persisted) rafraichirJeton();
});

window.Turbo = Turbo;


/**
 * TIRER VERS LE BAS POUR RAFRAÎCHIR (listes : accueil, recherche, messages…).
 *
 * En haut de la page, tirer vers le bas fait descendre un rond ; relâché
 * assez bas, la page est rechargée sans écran blanc. Seulement au doigt, et
 * seulement sur les pages qui le permettent (repère [data-tirer-rafraichir]).
 */
(() => {
    const SEUIL = 70;
    let depart = null;
    let tire = 0;
    let rond = null;

    function leRond() {
        if (rond && document.body.contains(rond)) return rond;
        rond = document.createElement('div');
        rond.id = 'swp-tirer';
        rond.setAttribute('aria-hidden', 'true');
        rond.innerHTML = '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 4v5h-5"/></svg>';
        document.body.appendChild(rond);
        return rond;
    }

    function poser(y, opacite, angle) {
        const r = leRond();
        r.style.transform = 'translateY(' + y + 'px)';
        r.style.opacity = String(opacite);
        r.querySelector('svg').style.transform = 'rotate(' + angle + 'deg)';
    }

    document.addEventListener('touchstart', (e) => {
        depart = null;
        if (e.touches.length !== 1 || window.scrollY > 0) return;
        if (!document.querySelector('[data-tirer-rafraichir]')) return;
        // Pas pendant un défilement horizontal (carrousels) ni dans une fenêtre ouverte.
        if (e.target.closest('[data-carrousel], .overflow-x-auto, [role="dialog"], input, textarea, select')) return;
        if (document.body.classList.contains('overflow-hidden')) return;
        depart = { x: e.touches[0].clientX, y: e.touches[0].clientY };
        tire = 0;
    }, { passive: true });

    document.addEventListener('touchmove', (e) => {
        if (!depart) return;
        const dy = e.touches[0].clientY - depart.y;
        const dx = Math.abs(e.touches[0].clientX - depart.x);
        if (dy <= 0 || dx > dy || window.scrollY > 0) {
            if (tire > 0) poser(0, 0, 0);
            tire = 0;
            return;
        }
        tire = Math.min(110, dy * 0.5);
        leRond().classList.remove('retour', 'tourne');
        poser(tire, Math.min(1, tire / SEUIL), tire * 3);
    }, { passive: true });

    document.addEventListener('touchend', () => {
        if (!depart) return;
        depart = null;
        const r = leRond();
        r.classList.add('retour');
        if (tire >= SEUIL) {
            poser(SEUIL, 1, 0);
            r.classList.add('tourne');
            Turbo.visit(window.location.href, { action: 'replace' });
        } else {
            poser(0, 0, 0);
        }
        tire = 0;
    }, { passive: true });

    // Nouvelle page affichée : le rond disparaît.
    document.addEventListener('turbo:load', () => {
        if (rond) {
            rond.classList.remove('tourne');
            rond.classList.add('retour');
            rond.style.opacity = '0';
            rond.style.transform = 'translateY(0)';
        }
    });
})();


/**
 * ÉCRANS QUI GLISSENT, COMME DANS LES APPLIS.
 *
 * - Ouvrir une page (conversation, annonce, profil…) : elle arrive par la
 *   droite. Revenir en arrière : elle revient par la gauche. Changer
 *   d'onglet du menu du bas : pas de glissement (comme Instagram).
 * - Glisser le doigt depuis le bord gauche de l'écran : retour arrière.
 * - Toucher l'onglet sur lequel on est déjà : retour en haut de la page.
 *
 * L'animation est jouée APRÈS l'affichage de la nouvelle page : elle ne
 * retarde jamais son arrivée.
 */
(() => {
    let sens = null;

    document.addEventListener('turbo:click', (event) => {
        const lien = event.target;
        sens = lien && lien.hasAttribute && lien.hasAttribute('data-onglet') ? null : 'avant';
    });

    document.addEventListener('turbo:visit', (event) => {
        if (event.detail.action === 'restore') sens = 'arriere';
    });

    document.addEventListener('turbo:render', () => {
        const html = document.documentElement;
        delete html.dataset.sens;
        if (!sens || window.matchMedia('(min-width: 1024px)').matches) {
            sens = null;
            return;
        }
        void html.offsetWidth;
        html.dataset.sens = sens;
        sens = null;
        setTimeout(() => { delete html.dataset.sens; }, 360);
    });

    // Onglet déjà ouvert touché une 2e fois : on remonte en haut, sans recharger.
    document.addEventListener('click', (event) => {
        const lien = event.target.closest && event.target.closest('[data-onglet][aria-current="page"]');
        if (!lien || window.scrollY < 40) return;
        const cible = new URL(lien.href, window.location.href);
        if (cible.pathname !== window.location.pathname) return;
        event.preventDefault();
        event.stopPropagation();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }, true);

    // Glisser depuis le bord gauche : retour arrière (la page suit le doigt).
    const BORD = 22;
    let depart = null;
    let main = null;

    document.addEventListener('touchstart', (e) => {
        depart = null;
        if (e.touches.length !== 1 || window.history.length < 2) return;
        const t = e.touches[0];
        if (t.clientX > BORD || document.body.classList.contains('overflow-hidden')) return;
        if (document.body.style.overflow === 'hidden') return;
        main = document.querySelector('main');
        if (!main) return;
        depart = { x: t.clientX, y: t.clientY, dx: 0, suivi: false };
    }, { passive: true });

    document.addEventListener('touchmove', (e) => {
        if (!depart) return;
        const t = e.touches[0];
        const dx = t.clientX - depart.x;
        const dy = Math.abs(t.clientY - depart.y);
        if (!depart.suivi) {
            if (dy > 12 && dy > dx) { depart = null; return; }
            if (dx < 10) return;
            depart.suivi = true;
            document.documentElement.classList.add('swp-glisse-retour');
            main.style.transition = 'none';
        }
        depart.dx = Math.max(0, dx);
        main.style.transform = 'translateX(' + depart.dx + 'px)';
    }, { passive: true });

    document.addEventListener('touchend', () => {
        if (!depart || !depart.suivi) { depart = null; return; }
        const largeur = window.innerWidth;
        const valide = depart.dx > largeur * 0.3;
        main.style.transition = 'transform .2s ease';
        main.style.transform = valide ? 'translateX(' + largeur + 'px)' : '';
        const m = main;
        setTimeout(() => {
            document.documentElement.classList.remove('swp-glisse-retour');
            if (valide) {
                // La page précédente reviendra par la gauche.
                window.history.back();
            } else {
                m.style.transition = '';
            }
        }, valide ? 160 : 210);
        depart = null;
    }, { passive: true });

    // Après un retour par glissement, la page restaurée repart d'une position nette.
    document.addEventListener('turbo:load', () => {
        const m = document.querySelector('main');
        if (m) { m.style.transform = ''; m.style.transition = ''; }
    });
})();
