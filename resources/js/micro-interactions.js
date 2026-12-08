/**
 * MICRO-INTERACTIONS (petites réactions rapides, 120 à 250 ms).
 *
 *  1. Confirmation : un bouton [data-swp-confirme="clé"] montre une roue
 *     pendant l'envoi ; l'action réussie est saluée par une petite pulsation
 *     et une coche ✓. Un formulaire classique change de page : la
 *     confirmation se joue donc sur la page suivante, sans retarder la
 *     navigation — sur le message de réussite (flash) s'il y en a un, sinon
 *     sur le même bouton (ex. : envoyer un message).
 *     Pour un envoi en arrière-plan : window.swpConfirme(bouton) et
 *     window.swpEnvoi(bouton, true|false).
 *  2. Photos qui apparaissent en douceur : fond neutre pendant le
 *     chargement, puis fondu net. Une photo déjà en mémoire s'affiche tout
 *     de suite (aucun clignotement au retour arrière).
 *  3. Bout élastique des bandes qui défilent sur le côté (Android : l'iPhone
 *     le fait déjà nativement).
 *  4. Carte d'annonce → fiche : la photo de la carte « devient » la photo de
 *     la fiche (View Transitions, quand le navigateur sait le faire).
 *  5. Téléphones modestes : pas de flou derrière les fenêtres.
 *
 * « Réduire les animations » (réglage du téléphone) : tout est coupé ou
 * réduit à un simple fondu.
 */

const reduit = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/* ---------------------------------------------------------------------------
 * 5. Flou des arrière-plans : coupé sur les téléphones modestes.
 * ------------------------------------------------------------------------- */
(() => {
    const memoire = navigator.deviceMemory;
    const coeurs = navigator.hardwareConcurrency;
    const modeste = (memoire && memoire <= 2) || (/Android/i.test(navigator.userAgent) && coeurs && coeurs <= 4);
    if (modeste) document.documentElement.classList.add('swp-sans-flou');
})();

/* ---------------------------------------------------------------------------
 * 1. CONFIRMATION
 * ------------------------------------------------------------------------- */
const COCHE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5 10 17.5 19 7"/></svg>';
const CLE_MEMOIRE = 'swp-confirme';

function swpEnvoi(bouton, actif) {
    if (!bouton) return;
    clearTimeout(bouton._swpSecours);
    if (actif) {
        bouton.style.setProperty('--swp-couleur', getComputedStyle(bouton).color);
        bouton.classList.add('swp-mi-envoi');
        bouton.setAttribute('aria-busy', 'true');
        // Aucune nouvelle page (téléchargement, erreur réseau…) : on rend la main.
        bouton._swpSecours = setTimeout(() => swpEnvoi(bouton, false), 12000);
    } else {
        bouton.classList.remove('swp-mi-envoi');
        bouton.removeAttribute('aria-busy');
    }
}

/**
 * Petite vibration dans l'appli (version avec le module « Haptics ») : un
 * tapotement léger, comme les applis natives. Rien sur le site web ni dans
 * une ancienne version de l'appli.
 */
function swpVibrer(force = 'LIGHT') {
    const cap = window.Capacitor;
    const haptique = cap && typeof cap.isNativePlatform === 'function' && cap.isNativePlatform() && cap.Plugins && cap.Plugins.Haptics;
    if (!haptique || typeof haptique.impact !== 'function') return;
    try { Promise.resolve(haptique.impact({ style: force })).catch(() => {}); } catch (e) { /* rien */ }
}

window.swpVibrer = swpVibrer;

function swpConfirme(bouton) {
    if (!bouton || !bouton.isConnected) return;
    swpVibrer('MEDIUM');
    swpEnvoi(bouton, false);
    bouton.querySelectorAll(':scope > .swp-mi-coche').forEach((c) => c.remove());
    bouton.classList.remove('swp-mi-confirme');
    void bouton.offsetWidth;
    bouton.style.setProperty('--swp-couleur', getComputedStyle(bouton).color);
    const coche = document.createElement('span');
    coche.className = 'swp-mi-coche';
    coche.innerHTML = COCHE;
    bouton.appendChild(coche);
    bouton.classList.add('swp-mi-confirme');
    clearTimeout(bouton._swpFin);
    bouton._swpFin = setTimeout(() => {
        bouton.classList.remove('swp-mi-confirme');
        coche.remove();
    }, reduit() ? 700 : 1100);
}

window.swpConfirme = swpConfirme;
window.swpEnvoi = swpEnvoi;

document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement)) return;
    const bouton = (e.submitter && e.submitter.closest('[data-swp-confirme]')) || form.querySelector('[data-swp-confirme]');
    const poste = (form.getAttribute('method') || 'get').toLowerCase() === 'post';
    // Laisser les autres scripts décider (validation, confirmation, envoi
    // en arrière-plan) : on regarde une fois l'événement terminé.
    setTimeout(() => {
        if (e.defaultPrevented || form.target === '_blank') return;
        if (poste) {
            try {
                sessionStorage.setItem(CLE_MEMOIRE, JSON.stringify({ cle: bouton ? bouton.dataset.swpConfirme : '', t: Date.now() }));
            } catch (x) { /* navigation privée */ }
        }
        if (bouton && !form.hasAttribute('data-envoi-unique')) swpEnvoi(bouton, true);
    }, 0);
});

// Messages qui ne sont pas des réussites, même s'ils passent par « status ».
const NEGATIF = /(impossible|erreur|échec|n[’']est plus|n[’']avez pas|pas pu|vacances|bloqué|refus)/i;

function trouverFlash(texte) {
    const main = document.querySelector('main');
    if (!main || !texte) return null;
    const debut = texte.trim().slice(0, 40);
    const marcheur = document.createTreeWalker(main, NodeFilter.SHOW_TEXT);
    for (let n = marcheur.nextNode(); n; n = marcheur.nextNode()) {
        if (n.nodeValue.includes(debut)) {
            const el = n.parentElement;
            if (el && !el.closest('form, script, template, [hidden]')) return el;
        }
    }
    return null;
}

function confirmerPage() {
    let memoire = null;
    try {
        memoire = JSON.parse(sessionStorage.getItem(CLE_MEMOIRE) || 'null');
        sessionStorage.removeItem(CLE_MEMOIRE);
    } catch (x) { memoire = null; }
    const recent = memoire && Date.now() - memoire.t < 30000;
    const echec = !!document.querySelector('[data-swp-echec]');

    const repere = document.querySelector('[data-swp-flash]');
    const texte = repere ? repere.getAttribute('data-swp-flash') : '';
    if (repere) repere.remove();
    const flash = texte ? trouverFlash(texte) : null;

    if (flash && !flash.hasAttribute('data-swp-joue')) {
        flash.setAttribute('data-swp-joue', '');
        flash.classList.add('swp-mi-flash');
        if (recent && !echec && !NEGATIF.test(texte) && !/^\s*[✅✓✔]/.test(texte)) {
            const coche = document.createElement('span');
            coche.className = 'swp-mi-flash-coche';
            coche.innerHTML = COCHE;
            flash.insertBefore(coche, flash.firstChild);
            flash.classList.add('swp-mi-flash-ok');
        }
        return;
    }

    if (recent && !echec && memoire.cle) {
        const bouton = document.querySelector('[data-swp-confirme="' + CSS.escape(memoire.cle) + '"]');
        if (bouton) swpConfirme(bouton);
    }
}

function remettreBoutons() {
    document.querySelectorAll('.swp-mi-envoi').forEach((b) => swpEnvoi(b, false));
}

// Turbo émet « turbo:load » aussi au tout premier chargement.
document.addEventListener('turbo:load', confirmerPage);

window.addEventListener('pageshow', (e) => { if (e.persisted) remettreBoutons(); });
document.addEventListener('turbo:before-cache', () => {
    remettreBoutons();
    document.querySelectorAll('[data-swp-flash]').forEach((r) => r.remove());
    document.querySelectorAll('.swp-mi-flash, .swp-mi-flash-ok').forEach((f) => f.classList.remove('swp-mi-flash', 'swp-mi-flash-ok'));
    document.querySelectorAll('.swp-mi-confirme').forEach((b) => b.classList.remove('swp-mi-confirme'));
    document.querySelectorAll('.swp-mi-coche').forEach((c) => c.remove());
});

/* ---------------------------------------------------------------------------
 * 2. PHOTOS QUI APPARAISSENT EN DOUCEUR
 * Seules les photos pas encore chargées reçoivent le fond d'attente : une
 * photo déjà en mémoire (retour arrière, page gardée) reste instantanée.
 * ------------------------------------------------------------------------- */
const HORS_REVELE = '[data-visionneuse], [data-story-vue], [data-sans-revele]';

function surveillerPhoto(img) {
    if (img._swpVue) return;
    img._swpVue = true;
    // Copie d'une page gardée par Turbo : elle peut porter l'état d'avant.
    img.classList.remove('swp-mi-attente', 'swp-mi-revele');
    if (img.complete || !img.getAttribute('src') || img.closest(HORS_REVELE)) return;
    img.classList.add('swp-mi-attente');
    const fin = (e) => {
        img.removeEventListener('load', fin);
        img.removeEventListener('error', fin);
        img.classList.remove('swp-mi-attente');
        if (e.type === 'load' && !reduit()) {
            img.classList.add('swp-mi-revele');
            setTimeout(() => img.classList.remove('swp-mi-revele'), 300);
        }
    };
    img.addEventListener('load', fin);
    img.addEventListener('error', fin);
}

function parcourir(racine) {
    if (racine.tagName === 'IMG') {
        if (racine.closest('main')) surveillerPhoto(racine);
        return;
    }
    if (racine.querySelectorAll) racine.querySelectorAll('main img, img').forEach((img) => {
        if (img.closest('main')) surveillerPhoto(img);
    });
}

(() => {
    const demarrer = () => {
        parcourir(document.body);
        // Pages suivantes (Turbo), défilement infini, contenus ajoutés.
        new MutationObserver((mutations) => {
            for (const m of mutations) {
                m.addedNodes.forEach((n) => { if (n.nodeType === 1) parcourir(n); });
            }
        }).observe(document.documentElement, { childList: true, subtree: true });
    };
    if (document.body) demarrer(); else document.addEventListener('DOMContentLoaded', demarrer, { once: true });
})();

/* ---------------------------------------------------------------------------
 * 3. BOUT ÉLASTIQUE des bandes horizontales (pastilles, stories, carrousels).
 * L'iPhone rebondit déjà tout seul : on ne double pas son effet. Ailleurs
 * (Android), tirer au-delà du bout fait glisser la bande de quelques pixels,
 * qui revient en place au lâcher. Jamais depuis le bord gauche (geste
 * « retour ») ni pour un geste vertical (défilement, tirer pour rafraîchir).
 * ------------------------------------------------------------------------- */
(() => {
    const ios = /iP(hone|ad|od)/.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    if (ios) return;

    const BORD = 24;
    const MAX = 36;
    let g = null;

    function bande(cible) {
        for (let el = cible; el && el !== document.body; el = el.parentElement) {
            if (el.closest('[data-visionneuse], [data-story-vue]')) return null;
            const style = getComputedStyle(el);
            if (/(auto|scroll)/.test(style.overflowX) && el.scrollWidth > el.clientWidth + 1) {
                return style.overscrollBehaviorX === 'none' ? null : el;
            }
        }
        return null;
    }

    function poser(el, x, anime) {
        el.style.transition = anime ? 'transform .24s cubic-bezier(.2,.9,.3,1)' : 'none';
        el.style.transform = x ? 'translate3d(' + x.toFixed(1) + 'px,0,0)' : '';
    }

    document.addEventListener('touchstart', (e) => {
        g = null;
        if (e.touches.length !== 1 || reduit()) return;
        const t = e.touches[0];
        if (t.clientX < BORD || t.clientX > window.innerWidth - BORD) return;
        if (e.target.closest && e.target.closest('input, textarea, select')) return;
        const el = bande(e.target);
        if (!el) return;
        g = { el, x0: t.clientX, y0: t.clientY, px: t.clientX, sens: null, ancre: null, cote: 0 };
    }, { passive: true });

    document.addEventListener('touchmove', (e) => {
        if (!g || e.touches.length !== 1) return;
        const t = e.touches[0];
        if (!g.sens) {
            const dx = t.clientX - g.x0, dy = t.clientY - g.y0;
            if (Math.abs(dx) < 8 && Math.abs(dy) < 8) return;
            g.sens = Math.abs(dx) > Math.abs(dy) ? 'h' : 'v';
        }
        if (g.sens !== 'h') { g = null; return; }

        const el = g.el;
        const max = el.scrollWidth - el.clientWidth;
        const x = t.clientX;
        if (g.ancre === null) {
            if (el.scrollLeft <= 0.5 && x > g.px) { g.ancre = g.px; g.cote = 1; }
            else if (el.scrollLeft >= max - 0.5 && x < g.px) { g.ancre = g.px; g.cote = -1; }
        }
        if (g.ancre !== null) {
            const d = (x - g.ancre) * g.cote;
            if (d <= 0) { g.ancre = null; poser(el, 0, false); }
            else poser(el, g.cote * MAX * (1 - Math.exp(-d / 140)), false);
        }
        g.px = x;
    }, { passive: true });

    function lacher() {
        if (g && g.ancre !== null) {
            const el = g.el;
            poser(el, 0, true);
            setTimeout(() => { if (!el.style.transform) el.style.transition = ''; }, 260);
        }
        g = null;
    }
    document.addEventListener('touchend', lacher, { passive: true });
    document.addEventListener('touchcancel', lacher, { passive: true });
})();

/* ---------------------------------------------------------------------------
 * 4. CARTE → FICHE : la photo se transforme (View Transitions).
 * Seulement pour un toucher sur une carte d'annonce dont la photo est
 * visible, si le navigateur sait le faire et sans « réduire les
 * animations ». Turbo n'attend pas la fin de l'animation : la page est
 * prête aussitôt remplacée.
 * ------------------------------------------------------------------------- */
(() => {
    if (typeof document.startViewTransition !== 'function') return;
    const NOM = 'swp-photo-annonce';
    let photo = null;

    document.addEventListener('turbo:click', (e) => {
        photo = null;
        if (reduit()) return;
        const lien = e.target.closest && e.target.closest('a[href]');
        if (!lien) return;
        let chemin = '';
        try { chemin = new URL(e.detail.url, location.href).pathname; } catch (x) { return; }
        if (!/^\/annonce\/[^/]+\/?$/.test(chemin)) return;
        const img = lien.querySelector('img');
        if (!img || !img.complete || !img.naturalWidth) return;
        const r = img.getBoundingClientRect();
        if (r.bottom < 0 || r.top > innerHeight || r.width < 40) return;
        photo = img;
    });

    document.addEventListener('turbo:visit', (e) => {
        if (e.detail.action !== 'advance') photo = null;
    });

    document.addEventListener('turbo:before-render', (e) => {
        const depart = photo;
        photo = null;
        if (!depart || !depart.isConnected || !e.detail.newBody.querySelector('#main-listing-image')) return;
        const rendre = e.detail.render;
        depart.style.viewTransitionName = NOM;
        document.documentElement.classList.add('swp-morphose');
        e.detail.render = (ancien, nouveau) => {
            const transition = document.startViewTransition(async () => {
                await rendre(ancien, nouveau);
                const arrivee = document.getElementById('main-listing-image');
                if (arrivee) arrivee.style.viewTransitionName = NOM;
            });
            transition.finished.finally(() => {
                document.documentElement.classList.remove('swp-morphose');
                const arrivee = document.getElementById('main-listing-image');
                if (arrivee) arrivee.style.viewTransitionName = '';
            });
            transition.ready.catch(() => {});
            return transition.updateCallbackDone;
        };
    });
})();
