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
import './mini-live';
import './optimiste';
import './micro-interactions';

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
    '/messages/', // conversations ; la liste « /messages » s'ouvre comme un onglet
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
 * île changée, favori ajouté, lien de paiement créé…), ouvre un direct, un
 * téléchargement ou un autre site. Un simple défilement ne doit rien
 * déclencher.
 */
const JAMAIS_PRECHARGER = [
    ...RECHARGEMENT_COMPLET,
    '/checkout',
    '/live/',
    '/recherche/live',
    '/favoris/',
    '/stories/',
    '/activity/',
    '/jeton',
    '/storage/',
];

// Pages qui renvoient vers les magasins d'applis ou agissent à l'ouverture.
const JAMAIS_PRECHARGER_EXACT = ['/app', '/install', '/installer', '/telecharger', '/noter'];

// Téléchargements (PDF, étiquettes, relevés…) : jamais en avance.
const TELECHARGEMENT = /\/(telecharger|etiquette|bon-de-commande|releve)(\/|$)|\.(pdf|zip|csv|xlsx?|docx?|png|jpe?g|webp|gif|mp4|mov)$/i;

function jamaisPrecharger(url) {
    const chemin = cheminDe(url);
    return commencePar(chemin, JAMAIS_PRECHARGER)
        || JAMAIS_PRECHARGER_EXACT.includes(chemin)
        || TELECHARGEMENT.test(chemin);
}

// Mode « économie de données » du téléphone : on ne charge que ce qui est
// vraiment ouvert.
function economieDeDonnees() {
    const reseau = navigator.connection;
    return !!(reseau && (reseau.saveData || reseau.effectiveType === 'slow-2g'));
}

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

/**
 * PRÉCHARGEMENT AU TOUCHER.
 *
 * Turbo précharge un lien au survol de la souris — mais sur un téléphone, le
 * « survol » n'existe pas : il n'arrive qu'au moment du clic, et Turbo attend
 * encore 100 ms avant de lancer sa requête. Aucun gain.
 *
 * On télécharge donc la page dès que le doigt se pose sur le lien : le temps
 * que le doigt se relève (~100 à 150 ms), la réponse est déjà en route et
 * Turbo la reprend telle quelle au clic, au lieu de refaire la demande. Si le
 * doigt glisse (on faisait défiler la grille), la requête est abandonnée.
 *
 * Le serveur reconnaît ces requêtes (« X-Sec-Purpose: prefetch ») : une
 * fiche préchargée ne compte pas de vue tant qu'elle n'est pas affichée.
 */
const PRECHARGES = new Map();
const DUREE_PRECHARGE = 10 * 1000;
const GLISSEMENT_MAX = 10;

function cleDe(url) {
    const u = new URL(url, window.location.href);
    u.hash = '';
    return u.href;
}

function prechargeFraiche(cle) {
    const entree = PRECHARGES.get(cle);
    if (!entree) return null;
    if (Date.now() - entree.quand > DUREE_PRECHARGE) {
        PRECHARGES.delete(cle);
        return null;
    }
    return entree;
}

function lienPrechargeable(lien) {
    if (!lien || !lien.matches('a[href]:not([target]):not([download])')) return false;
    if ((lien.getAttribute('href') || '').startsWith('#')) return false;
    if (!Turbo.session.drive) return false;
    if (lien.origin !== window.location.origin || !['http:', 'https:'].includes(lien.protocol)) return false;
    if (lien.pathname + lien.search === window.location.pathname + window.location.search) return false;
    if (lien.closest('[data-turbo="false"], [data-turbo-prefetch="false"]')) return false;
    if (lien.hasAttribute('data-turbo-method') || lien.hasAttribute('data-turbo-confirm')
        || lien.hasAttribute('data-turbo-stream') || lien.hasAttribute('data-method')) return false;
    if (jamaisPrecharger(lien.href)) return false;
    if (economieDeDonnees() || navigator.onLine === false) return false;
    return true;
}

function precharger(lien) {
    const cle = cleDe(lien.href);
    if (prechargeFraiche(cle)) return null; // déjà en route : jamais deux fois

    const controleur = new AbortController();
    const reponse = Turbo.fetch(cle, {
        method: 'GET',
        credentials: 'same-origin',
        redirect: 'follow',
        headers: { Accept: 'text/html, application/xhtml+xml', 'X-Sec-Purpose': 'prefetch' },
        signal: controleur.signal,
        priority: 'high',
    });
    // Une erreur sera traitée par la visite elle-même, si elle a lieu.
    reponse.catch(() => PRECHARGES.delete(cle));

    // Une seule poignée en mémoire : la plus ancienne laisse sa place.
    if (PRECHARGES.size >= 4) PRECHARGES.delete(PRECHARGES.keys().next().value);
    PRECHARGES.set(cle, { reponse, controleur, quand: Date.now() });
    return cle;
}

let toucherEnCours = null;

function doigtPose(event) {
    if (event.type === 'pointerdown' && event.pointerType !== 'touch') return;
    const point = event.touches ? event.touches[0] : event;
    if (!point || (event.touches && event.touches.length !== 1)) return;

    const lien = event.target.closest && event.target.closest('a[href]');
    if (!lienPrechargeable(lien)) return;

    const cle = precharger(lien);
    // « pointerdown » et « touchstart » arrivent tous deux : on ne retient
    // que le premier, mais la position de départ reste celle du doigt.
    if (cle || !toucherEnCours) {
        toucherEnCours = { cle: cle || cleDe(lien.href), nouveau: !!cle, x: point.clientX, y: point.clientY };
    }
}

function doigtGlisse(event) {
    if (!toucherEnCours) return;
    const point = event.touches ? event.touches[0] : event;
    if (!point) return;
    if (Math.abs(point.clientX - toucherEnCours.x) < GLISSEMENT_MAX
        && Math.abs(point.clientY - toucherEnCours.y) < GLISSEMENT_MAX) return;

    // On faisait défiler : la page touchée au passage n'est pas voulue.
    if (toucherEnCours.nouveau) {
        const entree = PRECHARGES.get(toucherEnCours.cle);
        if (entree) {
            entree.controleur.abort();
            PRECHARGES.delete(toucherEnCours.cle);
        }
    }
    toucherEnCours = null;
}

document.addEventListener('touchstart', doigtPose, { capture: true, passive: true });
document.addEventListener('pointerdown', doigtPose, { capture: true, passive: true });
document.addEventListener('touchmove', doigtGlisse, { capture: true, passive: true });
document.addEventListener('pointermove', (event) => { if (event.pointerType === 'touch') doigtGlisse(event); }, { capture: true, passive: true });
// Le navigateur prend la main pour faire défiler : c'était un défilement.
document.addEventListener('pointercancel', (event) => {
    if (event.pointerType === 'touch' && toucherEnCours) doigtGlisse({ clientX: toucherEnCours.x + 999, clientY: toucherEnCours.y });
}, { capture: true, passive: true });
document.addEventListener('touchend', () => { setTimeout(() => { toucherEnCours = null; }, 0); }, { capture: true, passive: true });

// Au clic, Turbo reprend la réponse déjà en route au lieu de refaire la
// demande (il lit « fetchRequest.response »).
document.addEventListener('turbo:before-fetch-request', (event) => {
    const detail = event.detail;
    if (detail.fetchRequest || event.target.tagName === 'FORM') return;
    if ((detail.fetchOptions.method || 'GET').toUpperCase() !== 'GET') return;
    if (detail.fetchOptions.headers && detail.fetchOptions.headers['X-Sec-Purpose']) return;

    const cle = cleDe(detail.url.href);
    const entree = prechargeFraiche(cle);
    if (!entree) return;
    PRECHARGES.delete(cle);
    detail.fetchRequest = { response: entree.reponse };
}, true);

// Préchargement de Turbo au survol de la souris (ordinateur) : mêmes
// exclusions, et pas de doublon d'une page déjà demandée au toucher.
document.addEventListener('turbo:before-prefetch', (event) => {
    const lien = event.target;
    if (!lien || jamaisPrecharger(lien.href) || economieDeDonnees() || prechargeFraiche(cleDe(lien.href))) {
        event.preventDefault();
    }
});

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
 * TIRER VERS LE BAS POUR RAFRAÎCHIR (accueil, recherche, catalogue, messages,
 * notifications, favoris, profils, lives…).
 *
 * Mécanisme commun : il s'active sur toute page qui porte le repère
 * [data-tirer-rafraichir] (posé par la mise en page selon la route, voir
 * layouts/app.blade.php). Une zone peut s'en exclure avec [data-pas-de-tirer].
 *
 * Tout en haut de la page, tirer vers le bas fait descendre un rond dont
 * l'anneau turquoise se remplit ; relâché une fois plein, la page est
 * rechargée par Turbo, sans écran blanc. Jamais :
 *  - si la page n'est pas tout en haut ;
 *  - depuis le bord de l'écran (geste « retour » de l'iPhone) ;
 *  - dans un défilement horizontal (carrousels, pastilles, stories) ;
 *  - quand une fenêtre, un menu, une feuille ou les stories sont ouverts.
 */
(() => {
    const SEUIL = 70;
    const BORD = 24;
    const TOUR = 2 * Math.PI * 17;
    let depart = null;
    let sens = null; // 'vertical' une fois le geste reconnu, 'autre' sinon
    let tire = 0;
    let enCours = false;
    let rond = null;

    function leRond() {
        if (rond && document.body.contains(rond)) return rond;
        rond = document.createElement('div');
        rond.id = 'swp-tirer';
        rond.setAttribute('aria-hidden', 'true');
        rond.innerHTML = '<svg class="swp-tirer-anneau" width="40" height="40" viewBox="0 0 40 40"><circle cx="20" cy="20" r="17" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-dasharray="' + TOUR + '" stroke-dashoffset="' + TOUR + '" transform="rotate(-90 20 20)"/></svg>'
            + '<svg class="swp-tirer-fleche" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 4v5h-5"/></svg>';
        document.body.appendChild(rond);
        return rond;
    }

    function poser(y, progression) {
        const r = leRond();
        r.style.transform = 'translateY(' + y + 'px)';
        r.style.opacity = String(Math.min(1, progression * 1.4));
        r.querySelector('.swp-tirer-anneau circle').style.strokeDashoffset = String(TOUR * (1 - Math.min(1, progression)));
        r.querySelector('.swp-tirer-fleche').style.transform = 'rotate(' + Math.round(progression * 270) + 'deg)';
        r.classList.toggle('pret', progression >= 1);
    }

    function ranger() {
        if (!rond) return;
        rond.classList.remove('tourne', 'pret');
        rond.classList.add('retour');
        poser(0, 0);
        rond.style.opacity = '0';
    }

    function visible(element) {
        return !!element && !element.hidden && element.getClientRects().length > 0
            && getComputedStyle(element).visibility !== 'hidden';
    }

    // Fenêtre, menu, feuille ou stories ouverts : le geste leur appartient.
    function fenetreOuverte() {
        const html = document.documentElement;
        if (html.style.overflow === 'hidden' || document.body.style.overflow === 'hidden'
            || document.body.classList.contains('overflow-hidden')) return true;
        if (document.querySelector('dialog[open]')) return true;
        return Array.from(document.querySelectorAll('[role="dialog"], [aria-modal="true"], [data-story-vue], #menu-mobile, [data-filtres-panneau].fixed, [data-report-modal]'))
            .some(visible);
    }

    // Le doigt est-il posé dans une zone qui garde le geste : défilement
    // horizontal, zone qui défile elle-même, ou calque fixe (fenêtre de
    // choix, feuille, barre du bas…) ?
    function zoneExclue(cible) {
        for (let el = cible; el && el !== document.body; el = el.parentElement) {
            if (el.matches('[data-carrousel], [data-pas-de-tirer]')) return true;
            const style = getComputedStyle(el);
            if (style.position === 'fixed') return true;
            // Bande qui défile sur le côté… seulement si elle déborde vraiment.
            if (/(auto|scroll)/.test(style.overflowX) && el.scrollWidth > el.clientWidth + 1) return true;
            // Une zone qui défile verticalement et n'est pas en haut garde le geste.
            if (/(auto|scroll)/.test(style.overflowY) && el.scrollHeight > el.clientHeight + 1 && el.scrollTop > 0) return true;
        }
        return false;
    }

    function pageEnHaut() {
        return (window.scrollY || document.documentElement.scrollTop || 0) <= 0;
    }

    document.addEventListener('touchstart', (e) => {
        depart = null;
        sens = null;
        if (enCours || e.touches.length !== 1 || !pageEnHaut()) return;
        if (!document.querySelector('[data-tirer-rafraichir]')) return;
        const t = e.touches[0];
        if (t.clientX < BORD || t.clientX > window.innerWidth - BORD) return; // geste retour
        if (e.target.closest && e.target.closest('input, textarea, select, [contenteditable="true"]')) return;
        if (fenetreOuverte() || zoneExclue(e.target)) return;
        depart = { x: t.clientX, y: t.clientY };
        tire = 0;
    }, { passive: true });

    document.addEventListener('touchmove', (e) => {
        if (!depart || e.touches.length !== 1) return;
        const dy = e.touches[0].clientY - depart.y;
        const dx = e.touches[0].clientX - depart.x;

        // Le sens du geste se décide sur les 10 premiers pixels, une fois pour toutes.
        if (!sens) {
            if (Math.abs(dx) < 10 && Math.abs(dy) < 10) return;
            sens = dy > 0 && dy > Math.abs(dx) * 1.2 ? 'vertical' : 'autre';
        }
        if (sens !== 'vertical' || !pageEnHaut()) {
            if (tire > 0) ranger();
            tire = 0;
            depart = null;
            return;
        }

        // Résistance croissante, comme un élastique.
        tire = Math.max(0, Math.min(120, (dy - 10) * 0.5));
        leRond().classList.remove('retour', 'tourne');
        poser(tire, tire / SEUIL);
    }, { passive: true });

    function relache() {
        if (!depart) return;
        depart = null;
        if (sens !== 'vertical' || tire <= 0) { tire = 0; return; }
        const r = leRond();
        r.classList.add('retour');
        if (tire >= SEUIL) {
            enCours = true;
            poser(SEUIL * 0.8, 1);
            r.classList.add('tourne');
            Turbo.visit(window.location.href, { action: 'replace' });
        } else {
            ranger();
        }
        tire = 0;
    }

    document.addEventListener('touchend', relache, { passive: true });
    document.addEventListener('touchcancel', () => { if (depart) { depart = null; tire = 0; ranger(); } }, { passive: true });

    // Nouvelle page affichée, ou rechargement impossible : le rond s'en va.
    function fini() {
        enCours = false;
        ranger();
    }
    document.addEventListener('turbo:load', fini);
    document.addEventListener('turbo:fetch-request-error', fini);
    document.addEventListener('swp:hors-ligne', fini);
})();


/**
 * PAS DE CONNEXION.
 *
 * Sans réseau, une page ouverte échouait sur un écran blanc (Turbo recharge
 * alors toute la page, et le téléphone affiche son erreur). À la place : la
 * page actuelle reste affichée, un petit bandeau prévient, et la page
 * demandée s'ouvre toute seule dès que le réseau revient.
 */
(() => {
    const TEXTE = 'Pas de connexion internet. On réessaie dès que le réseau revient.';
    let bandeau = null;
    let enAttente = null; // adresse de la page qui n'a pas pu s'ouvrir
    let minuteur = null;

    function leBandeau() {
        if (bandeau && document.body.contains(bandeau)) return bandeau;
        bandeau = document.createElement('div');
        bandeau.id = 'swp-hors-ligne';
        bandeau.setAttribute('role', 'status');
        bandeau.setAttribute('aria-live', 'polite');
        bandeau.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 2l20 20"/><path d="M8.5 16.5a5 5 0 0 1 7 0"/><path d="M5 12.86a10 10 0 0 1 5.17-2.69"/><path d="M19 12.86a10 10 0 0 0-2.01-1.48"/><path d="M2 8.82a15 15 0 0 1 4.18-2.65"/><path d="M22 8.82A15 15 0 0 0 11.29 5"/><path d="M12 20h.01"/></svg><span></span>';
        bandeau.querySelector('span').textContent = TEXTE;
        bandeau.hidden = true;
        document.body.appendChild(bandeau);
        return bandeau;
    }

    function montrer() {
        const b = leBandeau();
        b.hidden = false;
        document.documentElement.classList.add('swp-hors-ligne');
        document.dispatchEvent(new CustomEvent('swp:hors-ligne'));
        surveiller();
    }

    function cacher() {
        if (bandeau) bandeau.hidden = true;
        document.documentElement.classList.remove('swp-hors-ligne');
        clearInterval(minuteur);
        minuteur = null;
    }

    function affiche() {
        return !!bandeau && !bandeau.hidden && document.body.contains(bandeau);
    }

    async function reseauRevenu() {
        if (navigator.onLine === false) return false;
        try {
            const r = await fetch('/up', { method: 'HEAD', cache: 'no-store', credentials: 'same-origin' });
            return r.ok || r.status < 500;
        } catch (e) {
            return false;
        }
    }

    async function reessayer() {
        if (!(await reseauRevenu())) return;
        cacher();
        const adresse = enAttente;
        enAttente = null;
        if (adresse) {
            Turbo.visit(adresse, { action: cleDe(adresse) === cleDe(window.location.href) ? 'replace' : 'advance' });
        }
    }

    // L'événement « online » n'arrive pas toujours (Wi-Fi sans internet,
    // serveur injoignable) : tant que le bandeau est là, on vérifie aussi
    // toutes les 5 secondes.
    function surveiller() {
        if (minuteur) return;
        minuteur = setInterval(() => { if (navigator.onLine !== false) reessayer(); }, 5000);
    }

    window.addEventListener('offline', montrer);
    window.addEventListener('online', reessayer);
    if (navigator.onLine === false) {
        if (document.body) montrer(); else document.addEventListener('DOMContentLoaded', montrer, { once: true });
    }

    // La page change : le bandeau suit si l'on est toujours hors ligne.
    document.addEventListener('turbo:load', () => {
        if (navigator.onLine === false) montrer();
        else if (affiche() && !enAttente) cacher();
    });

    // Visite impossible faute de réseau : Turbo rechargerait toute la page
    // (écran blanc, erreur du téléphone). On garde la page actuelle et on
    // retiendra l'adresse pour l'ouvrir au retour du réseau.
    const adaptateur = Turbo.session.adapter;
    const echecOriginal = adaptateur.visitRequestFailedWithStatusCode.bind(adaptateur);
    adaptateur.visitRequestFailedWithStatusCode = (visite, code) => {
        if (code !== 0) return echecOriginal(visite, code); // 0 : erreur réseau
        enAttente = visite.location.href;
        document.documentElement.removeAttribute('aria-busy');
        barre(false);
        cacherSilhouette();
        montrer();
    };

    // Recherche envoyée ou formulaire suivi par Turbo sans réseau : bandeau.
    document.addEventListener('turbo:fetch-request-error', (event) => {
        const requete = event.detail && event.detail.request;
        if (requete && requete.headers && requete.headers['X-Sec-Purpose']) return; // simple préchargement
        montrer();
    });

    // Hors ligne, un lien vers une page ouverte par rechargement complet
    // (messages, paiement…) mènerait à l'écran d'erreur du téléphone.
    document.addEventListener('click', (event) => {
        if (navigator.onLine !== false || event.defaultPrevented) return;
        const lien = event.target.closest && event.target.closest('a[href]');
        if (!lien || lien.target || lien.hasAttribute('download') || lien.origin !== window.location.origin) return;
        if ((lien.getAttribute('href') || '').startsWith('#')) return;
        // Les liens suivis par Turbo sont traités plus haut (échec de visite).
        if (!commencePar(cheminDe(lien.href), RECHARGEMENT_COMPLET) && !lien.closest('[data-turbo="false"]')) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        enAttente = lien.href;
        montrer();
    }, true);
})();


/**
 * ÉCRANS QUI GLISSENT, COMME DANS LES APPLIS.
 *
 * - Ouvrir une page (conversation, annonce, profil…) : elle arrive par la
 *   droite. Revenir en arrière : elle revient par la gauche. Changer
 *   d'onglet du menu du bas : pas de glissement (comme Instagram).
 * - Retour en glissant depuis le bord : c'est le geste du téléphone.
 * - Toucher l'onglet sur lequel on est déjà : retour en haut de la page.
 *
 * L'animation est jouée APRÈS l'affichage de la nouvelle page : elle ne
 * retarde jamais son arrivée.
 */
(() => {
    let sens = null;

    document.addEventListener('turbo:click', (event) => {
        const lien = event.target;
        // Onglets (menu du bas, onglets d'une page) : changement instantané.
        sens = lien && lien.hasAttribute && (lien.hasAttribute('data-onglet') || lien.hasAttribute('data-sans-glisse')) ? null : 'avant';
    });

    // Retour par le geste du téléphone : il a déjà fait glisser la page, on
    // ne rejoue pas notre animation par-dessus.
    let gesteNatif = false;
    window.addEventListener('popstate', (event) => { gesteNatif = !!event.hasUAVisualTransition; });

    document.addEventListener('turbo:visit', (event) => {
        if (event.detail.action === 'restore') sens = gesteNatif ? null : 'arriere';
        gesteNatif = false;
    });

    document.addEventListener('turbo:render', () => {
        const html = document.documentElement;
        delete html.dataset.sens;
        // La photo de la carte se transforme déjà (micro-interactions.js) : pas de glissement en plus.
        if (!sens || html.classList.contains('swp-morphose') || window.matchMedia('(min-width: 1024px)').matches) {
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

    // Retour arrière en glissant depuis le bord gauche : on laisse faire le
    // téléphone (iPhone, appli, Safari, Android). Un 2e geste ajouté ici
    // faisait reculer de DEUX pages d'un coup : on perdait la liste filtrée.
})();
