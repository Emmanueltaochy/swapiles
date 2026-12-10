/**
 * RÉACTION IMMÉDIATE (seuil de Doherty : moins de 100 ms).
 *
 * Les gestes fréquents (cœur, « Suivre », envoi d'un message, d'une offre)
 * changent l'écran TOUT DE SUITE, sans attendre le serveur. L'appel part en
 * arrière-plan ; la réponse du serveur reste la vérité : on s'aligne dessus.
 * Si le serveur refuse ou si le réseau tombe, on remet l'état d'avant et
 * une petite bulle l'explique (« Pas de connexion, réessaie »).
 *
 * Touchers rapides (cœur tapé 3 fois de suite) : on ne garde que l'état
 * final voulu. Une seule requête à la fois par cœur ; si l'avis a changé
 * pendant le trajet, une seule requête de plus remet le serveur d'accord.
 *
 * Changement d'icône (🤍 → ❤️, « Suivre » → « ✓ Abonné », « Lien copié ») :
 * fondu enchaîné avec un léger flou et un petit zoom (≈ 180 ms), au lieu
 * d'un remplacement sec. Sans animation si le téléphone demande moins de
 * mouvement (prefers-reduced-motion).
 *
 * Les anciens scripts public/js/favorite.js et follow.js restent en secours :
 * ils s'effacent dès que ce fichier est chargé (window.swpOptimiste).
 */

const mouvementReduit = () => window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function jeton() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
}

/* ---------------------------------------------------------------------------
 * Bulle d'information (une seule à la fois)
 * ------------------------------------------------------------------------- */

let bulleCourante = null;
let bulleMinuteur = null;

export function toast(texte) {
    if (bulleCourante) bulleCourante.remove();
    clearTimeout(bulleMinuteur);

    const bulle = document.createElement('div');
    bulle.setAttribute('role', 'status');
    bulle.setAttribute('data-swp-toast', '');
    bulle.textContent = texte;
    bulle.style.cssText = 'position:fixed;left:50%;bottom:calc(96px + env(safe-area-inset-bottom));transform:translateX(-50%);z-index:10001;'
        + 'max-width:min(92vw,420px);background:#111827;color:#fff;padding:12px 16px;border-radius:14px;'
        + 'font-size:14px;font-weight:600;line-height:1.35;box-shadow:0 10px 30px rgba(0,0,0,.25);text-align:center;pointer-events:none';
    document.body.appendChild(bulle);
    bulleCourante = bulle;

    if (bulle.animate && !mouvementReduit()) {
        bulle.animate([
            { opacity: 0, transform: 'translate(-50%, 10px) scale(.96)' },
            { opacity: 1, transform: 'translate(-50%, 0) scale(1)' },
        ], { duration: 160, easing: 'ease-out' });
    }

    bulleMinuteur = setTimeout(() => {
        if (bulleCourante === bulle) bulleCourante = null;
        bulle.remove();
    }, 3200);
}

/* ---------------------------------------------------------------------------
 * Fondu enchaîné d'icône / de libellé, avec léger flou
 * ------------------------------------------------------------------------- */

const DUREE_SORTIE = 150;
const DUREE_ENTREE = 190;

/**
 * Remplace le contenu de `el` par `html` avec un fondu flou.
 * L'ancien et le nouveau contenu sont superposés (même case de grille)
 * le temps de l'animation, puis il ne reste que le nouveau.
 */
export function echanger(el, html) {
    if (!el) return;
    // Pendant une animation, le contenu « actuel » est celui qui arrive.
    const actuel = el._swpAnims ? el._swpCible : el.innerHTML.trim();
    if (actuel === html) return;

    if (el._swpAnims) el._swpAnims.forEach((a) => a.cancel());
    el._swpAnims = null;
    el._swpCible = html;

    if (mouvementReduit() || !el.animate) {
        el.innerHTML = html;
        return;
    }

    const pile = document.createElement('span');
    pile.setAttribute('data-swp-ech', '');
    pile.style.cssText = 'display:inline-grid;place-items:center;vertical-align:middle;line-height:inherit';

    const vieux = document.createElement('span');
    vieux.innerHTML = actuel;
    vieux.setAttribute('aria-hidden', 'true');
    vieux.style.cssText = 'grid-area:1/1;white-space:nowrap;display:inline-flex;align-items:center;justify-content:center;gap:inherit';

    const neuf = document.createElement('span');
    neuf.innerHTML = html;
    neuf.style.cssText = 'grid-area:1/1;white-space:nowrap;display:inline-flex;align-items:center;justify-content:center;gap:inherit';

    pile.append(vieux, neuf);
    el.replaceChildren(pile);

    const sortie = vieux.animate([
        { opacity: 1, filter: 'blur(0)', transform: 'scale(1)' },
        { opacity: 0, filter: 'blur(4px)', transform: 'scale(.6)' },
    ], { duration: DUREE_SORTIE, easing: 'ease-in', fill: 'forwards' });

    const entree = neuf.animate([
        { opacity: 0, filter: 'blur(4px)', transform: 'scale(.6)' },
        { opacity: 1, filter: 'blur(0)', transform: 'scale(1)' },
    ], { duration: DUREE_ENTREE, easing: 'cubic-bezier(.2,.9,.3,1.25)' });

    el._swpAnims = [sortie, entree];
    entree.onfinish = () => {
        if (el._swpAnims && el._swpAnims[1] === entree) {
            el._swpAnims = null;
            el.innerHTML = html;
        }
    };
}

function rebond(el) {
    el.classList.remove('swp-coeur-pop');
    void el.offsetWidth;
    el.classList.add('swp-coeur-pop');
}

/* ---------------------------------------------------------------------------
 * Appel au serveur (jeton CSRF périmé : un nouvel essai avec le jeton neuf)
 * ------------------------------------------------------------------------- */

class ErreurServeur extends Error {
    constructor(message, statut) {
        super(message);
        this.statut = statut;
    }
}

const PAS_DE_CONNEXION = 'Pas de connexion, réessaie';

async function poster(url, { keepalive = false } = {}) {
    const envoyer = () => fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        keepalive,
        headers: {
            'X-CSRF-TOKEN': jeton(),
            'X-Requested-With': 'XMLHttpRequest',
            Accept: 'application/json',
        },
    });

    let r;
    try {
        r = await envoyer();
        if (r.status === 419) {
            const data = await r.clone().json().catch(() => null);
            if (data && data.jeton) {
                const meta = document.querySelector('meta[name="csrf-token"]');
                if (meta) meta.setAttribute('content', data.jeton);
                r = await envoyer();
            }
        }
    } catch (e) {
        throw new ErreurServeur(PAS_DE_CONNEXION, 0);
    }

    const data = await r.json().catch(() => null);
    if (!r.ok || !data) {
        let message = data && data.message ? data.message : '';
        if (r.status === 401) message = 'Connecte-toi pour continuer';
        else if (r.status === 419) message = 'Page expirée, recharge-la';
        else if (r.status === 429) message = 'Doucement… réessaie dans un instant';
        else if (!message || r.status >= 500) message = 'Le serveur n’a pas répondu, réessaie';
        throw new ErreurServeur(message, r.status);
    }

    return data;
}

/* ---------------------------------------------------------------------------
 * Moteur commun : bascule optimiste qui converge vers l'état voulu
 * ------------------------------------------------------------------------- */

const ATTENTE_REGROUPEMENT = 160; // ms : touchers rapprochés = un seul envoi
const ENVOIS_MAX = 3;

/**
 * @param {object} o
 *   lire(cle)            -> état affiché actuellement (bool)
 *   peindre(cle, etat, { anime, depuisServeur })
 *   compter(cle, nombre|null, etatVoulu, etatServeur) : met les compteurs à jour
 *   lireReponse(data)    -> état renvoyé par le serveur (bool)
 *   apresSucces(cle, etatFinal, etatInitial)
 */
function creerBascule(o) {
    const etats = new Map();

    function etat(cle) {
        let e = etats.get(cle);
        if (!e) {
            const affiche = o.lire(cle);
            e = { serveur: affiche, voulu: affiche, initial: affiche, vol: false, minuteur: null, envois: 0, compte: null };
            etats.set(cle, e);
        }
        return e;
    }

    function synchroniser(cle, keepalive = false) {
        const e = etat(cle);
        clearTimeout(e.minuteur);
        e.minuteur = null;
        if (e.vol) return;

        if (e.voulu === e.serveur || e.envois >= ENVOIS_MAX) {
            // Terminé : l'écran montre la vérité du serveur.
            if (e.voulu !== e.serveur) {
                e.voulu = e.serveur;
                o.peindre(cle, e.serveur, { anime: true });
            }
            o.compter(cle, e.compte, e.serveur, e.serveur);
            if (o.apresSucces && e.serveur !== e.initial) o.apresSucces(cle, e.serveur, e.initial);
            etats.delete(cle);
            return;
        }

        e.vol = true;
        e.envois++;
        poster(o.url(cle), { keepalive })
            .then((data) => {
                e.serveur = o.lireReponse(data);
                if (typeof data.count !== 'undefined') e.compte = Number(data.count);
                e.vol = false;
                synchroniser(cle);
            })
            .catch((err) => {
                // Échec : on remet l'état connu du serveur, jamais un affichage faux.
                e.vol = false;
                clearTimeout(e.minuteur);
                o.peindre(cle, e.serveur, { anime: true });
                o.compter(cle, e.compte, e.serveur, e.serveur);
                etats.delete(cle);
                toast(err && err.message ? err.message : PAS_DE_CONNEXION);
            });
    }

    function basculer(cle, force) {
        const e = etat(cle);
        const voulu = typeof force === 'boolean' ? force : !e.voulu;
        if (voulu === e.voulu) {
            if (!e.vol && !e.minuteur) etats.delete(cle);
            return voulu;
        }

        e.voulu = voulu;
        // 1) l'écran change tout de suite…
        o.peindre(cle, voulu, { anime: true });
        o.compter(cle, e.compte, voulu, e.serveur);
        // 2) …le serveur est prévenu juste après (touchers rapprochés regroupés).
        if (!e.vol) {
            clearTimeout(e.minuteur);
            e.minuteur = setTimeout(() => synchroniser(cle), ATTENTE_REGROUPEMENT);
        }
        return voulu;
    }

    // La page se ferme pendant le regroupement : on envoie quand même.
    function toutEnvoyer() {
        etats.forEach((e, cle) => {
            if (e.minuteur) synchroniser(cle, true);
        });
    }

    return { basculer, toutEnvoyer, etat };
}

/* ---------------------------------------------------------------------------
 * 1. FAVORIS : cartes (grilles, listes, page Favoris) et fiche annonce
 * ------------------------------------------------------------------------- */

const COEUR_PLEIN = '❤️';
const COEUR_VIDE = '🤍';

function boutonsFavori(url) {
    return Array.from(document.querySelectorAll('button[data-favori-url], #favorite-toggle[data-url]'))
        .filter((b) => (b.id === 'favorite-toggle' ? b.dataset.url : b.dataset.favoriUrl) === url);
}

function estFavori(b) {
    return b.id === 'favorite-toggle' ? b.dataset.favorited === '1' : b.dataset.favori === '1';
}

function lireNombre(el) {
    const n = parseInt(String(el.textContent).replace(/[^\d]/g, ''), 10);
    return Number.isNaN(n) ? 0 : n;
}

function peindreBoutonFavori(b, favori, anime) {
    const avant = estFavori(b);
    if (b.id === 'favorite-toggle') b.dataset.favorited = favori ? '1' : '0';
    else b.dataset.favori = favori ? '1' : '0';
    b.setAttribute('aria-pressed', favori ? 'true' : 'false');
    b.setAttribute('aria-label', favori ? 'Retirer des favoris' : 'Ajouter aux favoris');
    if (anime) {
        echanger(b, favori ? COEUR_PLEIN : COEUR_VIDE);
    } else {
        // Remise à jour silencieuse (page qui revient) : pas de fondu.
        if (b._swpAnims) b._swpAnims.forEach((x) => x.cancel());
        b._swpAnims = null;
        b._swpCible = favori ? COEUR_PLEIN : COEUR_VIDE;
        b.innerHTML = b._swpCible;
    }
    if (anime && favori && !avant && !mouvementReduit()) rebond(b);
    if (anime && favori && !avant && typeof window.swpVibrer === 'function') window.swpVibrer('LIGHT');
}

/*
 * MÉMOIRE DES CŒURS ENTRE LES PAGES.
 *
 * Le retour arrière réaffiche une copie de la page précédente, prise AVANT
 * qu'on aille sur la fiche : un cœur mis sur la fiche n'y apparaissait pas
 * (et inversement). On retient donc chaque changement (le temps de la
 * session, 30 min) et on repeint les cœurs de toute page qui s'affiche.
 */
const CLE_MEMOIRE_FAVORIS = 'swp-favoris-memoire';
const DUREE_MEMOIRE_FAVORIS = 30 * 60 * 1000;

function lireMemoireFavoris() {
    try { return JSON.parse(sessionStorage.getItem(CLE_MEMOIRE_FAVORIS) || '{}') || {}; } catch (e) { return {}; }
}

function memoriserFavori(url, favori) {
    try {
        const m = lireMemoireFavoris();
        m[url] = { f: favori ? 1 : 0, t: Date.now() };
        const cles = Object.keys(m);
        if (cles.length > 200) {
            cles.sort((x, y) => m[x].t - m[y].t).slice(0, cles.length - 200).forEach((c) => delete m[c]);
        }
        sessionStorage.setItem(CLE_MEMOIRE_FAVORIS, JSON.stringify(m));
    } catch (e) { /* navigation privée : tant pis, rien ne casse */ }
}

function appliquerMemoireFavoris() {
    const m = lireMemoireFavoris();
    const maintenant = Date.now();
    const recent = (souvenir) => souvenir && maintenant - souvenir.t <= DUREE_MEMOIRE_FAVORIS;
    document.querySelectorAll('button[data-favori-url], #favorite-toggle[data-url]').forEach((b) => {
        const url = b.id === 'favorite-toggle' ? b.dataset.url : b.dataset.favoriUrl;
        const souvenir = m[url];
        if (!recent(souvenir)) return;
        if (estFavori(b) !== !!souvenir.f) peindreBoutonFavori(b, !!souvenir.f, false);
    });
    // Même mémoire pour « Suivre » un dressing (clé « suivre:<vendeur> »).
    document.querySelectorAll('[data-suivre-url]').forEach((b) => {
        const souvenir = m['suivre:' + b.dataset.suivreVendeur];
        if (!recent(souvenir)) return;
        if ((b.dataset.suivi === '1') !== !!souvenir.f) peindreBoutonSuivre(b, !!souvenir.f, false);
    });
}

// Avant de garder une page en mémoire pour le retour arrière : on termine
// d'un coup les fondus en cours (cœur, « Suivre »…). Sinon la copie gardait
// l'ancien et le nouveau texte superposés (« Suivre✓ Abonné »).
document.addEventListener('turbo:before-cache', () => {
    document.querySelectorAll('[data-swp-ech]').forEach((pile) => {
        const el = pile.parentElement;
        if (!el) return;
        if (el._swpAnims) el._swpAnims.forEach((x) => x.cancel());
        el._swpAnims = null;
        el.innerHTML = el._swpCible !== undefined ? el._swpCible : (pile.lastElementChild ? pile.lastElementChild.innerHTML : '');
    });
});

document.addEventListener('turbo:load', appliquerMemoireFavoris);
document.addEventListener('turbo:render', appliquerMemoireFavoris);
window.addEventListener('pageshow', appliquerMemoireFavoris);

const favoris = creerBascule({
    url: (url) => url,
    lire: (url) => {
        const b = boutonsFavori(url)[0];
        return b ? estFavori(b) : false;
    },
    lireReponse: (data) => !!data.favorited,
    peindre(url, favori, { anime }) {
        memoriserFavori(url, favori);
        boutonsFavori(url).forEach((b) => peindreBoutonFavori(b, favori, anime));
    },
    compter(url, compteServeur, voulu, serveur) {
        // Compteur de la fiche annonce (« ❤️ 12 favoris »).
        const principal = document.getElementById('favorite-toggle');
        const compte = document.getElementById('favorite-count');
        if (!principal || !compte || principal.dataset.url !== url) return;

        if (compte.dataset.swpBase === undefined) compte.dataset.swpBase = String(lireNombre(compte));
        const base = compteServeur !== null ? compteServeur : Number(compte.dataset.swpBase);
        if (compteServeur !== null) compte.dataset.swpBase = String(compteServeur);
        // Écart entre ce que veut le membre et ce que le serveur sait déjà.
        let n = base + (voulu === serveur ? 0 : (voulu ? 1 : -1));
        n = Math.max(0, n);
        const texte = new Intl.NumberFormat('fr-FR').format(n);
        if (compte.textContent !== texte) {
            compte.textContent = texte;
            if (compte.animate && !mouvementReduit()) {
                compte.animate([{ transform: 'scale(1.25)' }, { transform: 'scale(1)' }], { duration: 200, easing: 'ease-out' });
            }
        }
        const pluriel = document.getElementById('favorite-plural');
        if (pluriel) pluriel.textContent = n > 1 ? 's' : '';
    },
});

// Cœurs des cartes (le cœur de la fiche annonce passe par fiche-photos.js).
document.addEventListener('click', (e) => {
    const bouton = e.target.closest && e.target.closest('button[data-favori-url]');
    if (!bouton) return;
    e.preventDefault();
    e.stopPropagation();
    favoris.basculer(bouton.dataset.favoriUrl);
});

/* ---------------------------------------------------------------------------
 * 2. SUIVRE UN DRESSING
 * ------------------------------------------------------------------------- */

function peindreBoutonSuivre(b, suivi, anime) {
    b.dataset.suivi = suivi ? '1' : '0';
    b.setAttribute('aria-pressed', suivi ? 'true' : 'false');
    const libelle = b.querySelector('[data-suivre-libelle]');
    if (!libelle) return;
    const texte = suivi ? '✓ Abonné' : 'Suivre';
    if (anime) { echanger(libelle, texte); return; }
    if (libelle._swpAnims) libelle._swpAnims.forEach((x) => x.cancel());
    libelle._swpAnims = null;
    libelle._swpCible = texte;
    libelle.innerHTML = texte;
}

function boutonsSuivre(vendeur) {
    return Array.from(document.querySelectorAll('[data-suivre-url]'))
        .filter((b) => b.dataset.suivreVendeur === vendeur);
}

const suivis = creerBascule({
    url: (vendeur) => (boutonsSuivre(vendeur)[0] || {}).dataset?.suivreUrl,
    lire: (vendeur) => {
        const b = boutonsSuivre(vendeur)[0];
        return b ? b.dataset.suivi === '1' : false;
    },
    lireReponse: (data) => !!data.following,
    peindre(vendeur, suivi) {
        memoriserFavori('suivre:' + vendeur, suivi);
        boutonsSuivre(vendeur).forEach((b) => peindreBoutonSuivre(b, suivi, true));
    },
    compter(vendeur, compteServeur, voulu, serveur) {
        document.querySelectorAll('[data-abonnes-de="' + vendeur + '"]').forEach((el) => {
            if (el.dataset.swpBase === undefined) el.dataset.swpBase = String(lireNombre(el));
            const base = compteServeur !== null ? compteServeur : Number(el.dataset.swpBase);
            if (compteServeur !== null) el.dataset.swpBase = String(compteServeur);
            const n = Math.max(0, base + (voulu === serveur ? 0 : (voulu ? 1 : -1)));
            el.textContent = new Intl.NumberFormat('fr-FR').format(n) + ' abonné' + (n > 1 ? 's' : '');
        });
    },
    apresSucces(vendeur, suivi) {
        if (!suivi) return;
        const b = boutonsSuivre(vendeur)[0];
        toast('Tu suis ' + ((b && b.dataset.suivreNom) || 'ce dressing') + ' : tu seras prévenu de chaque nouvel article.');
    },
});

document.addEventListener('click', (e) => {
    const bouton = e.target.closest && e.target.closest('[data-suivre-url]');
    if (!bouton) return;
    e.preventDefault();
    e.stopPropagation();
    suivis.basculer(bouton.dataset.suivreVendeur);
});

window.addEventListener('pagehide', () => {
    favoris.toutEnvoyer();
    suivis.toutEnvoyer();
});

/* ---------------------------------------------------------------------------
 * 4. MESSAGERIE : la bulle apparaît tout de suite, avec « envoi… »
 *
 * La page de conversation envoie le message en arrière-plan (fetch, voir
 * account/messages/show.blade.php) : elle crée la bulle avec bulleMessage(),
 * puis la remplace par la bulle rendue par le serveur, ou la passe en rouge
 * avec « Réessayer » (etatBulleMessage). Si cet envoi en arrière-plan n'est
 * pas possible, le formulaire part de façon classique et bulleEnvoi() montre
 * le message pendant que la page suivante arrive.
 * ------------------------------------------------------------------------- */

const CLASSES_BULLE = 'rounded-3xl rounded-br-md px-4 py-2.5 text-[15px] leading-snug';
const BULLE_ENVOI = 'bg-teal-600 text-white opacity-80';
const BULLE_ERREUR = 'bg-red-50 text-red-900 ring-1 ring-red-300';

/** Bulle « envoi… » d'un message (texte et/ou photo choisie), pas encore dans le fil. */
export function bulleMessage({ texte = '', fichier = null } = {}) {
    const ligne = document.createElement('div');
    ligne.setAttribute('data-envoi-en-cours', '');
    ligne.className = 'group relative mb-1.5 flex flex-col items-end';

    const bulle = document.createElement('div');
    bulle.className = 'max-w-[78%]';
    const corps = document.createElement('div');
    corps.setAttribute('data-envoi-corps', '');
    corps.className = CLASSES_BULLE + ' ' + BULLE_ENVOI;

    if (fichier) {
        const type = String(fichier.type || '');
        let url = '';
        if ((type.startsWith('image/') || type.startsWith('video/')) && window.URL && URL.createObjectURL) {
            try { url = URL.createObjectURL(fichier); } catch (x) { url = ''; }
        }
        const nomSeul = () => {
            const pj = document.createElement('p');
            pj.className = 'mb-1 truncate text-sm opacity-90';
            pj.textContent = '📎 ' + (fichier.name || 'Pièce jointe');
            return pj;
        };
        if (url) {
            ligne._swpUrl = url;
            const cadre = document.createElement('div');
            cadre.className = '-mx-2 mb-2 overflow-hidden rounded-2xl';
            const media = document.createElement(type.startsWith('video/') ? 'video' : 'img');
            media.src = url;
            media.className = 'max-h-80 w-full rounded-2xl object-cover' + (media.tagName === 'VIDEO' ? ' bg-black' : '');
            if (media.tagName === 'VIDEO') { media.muted = true; media.playsInline = true; media.preload = 'metadata'; } else { media.alt = 'Pièce jointe'; }
            // Format que le navigateur ne sait pas afficher (HEIC sur Android…) : le nom suffit.
            media.addEventListener('error', () => cadre.replaceWith(nomSeul()), { once: true });
            cadre.appendChild(media);
            corps.appendChild(cadre);
        } else {
            corps.appendChild(nomSeul());
        }
    }
    if (texte.trim()) {
        const p = document.createElement('p');
        p.className = 'whitespace-pre-line break-words';
        p.textContent = texte;
        corps.appendChild(p);
    }
    const etat = document.createElement('p');
    etat.setAttribute('data-envoi-etat', '');
    etat.setAttribute('aria-live', 'polite');
    etat.className = 'mt-1 text-right text-[10px] text-white/70';
    etat.textContent = 'envoi…';
    corps.appendChild(etat);

    bulle.appendChild(corps);
    ligne.appendChild(bulle);
    return ligne;
}

/** Apparition douce d'une bulle qui vient d'entrer dans le fil. */
export function entreeBulle(ligne) {
    if (ligne && ligne.animate && !mouvementReduit()) {
        ligne.animate([
            { opacity: 0, transform: 'translateY(8px) scale(.97)' },
            { opacity: 1, transform: 'none' },
        ], { duration: 160, easing: 'ease-out' });
    }
}

/**
 * État d'une bulle d'envoi : « envoi » (teal, « envoi… ») ou « erreur »
 * (rouge, explication et boutons, ex. « Réessayer »).
 */
export function etatBulleMessage(ligne, etat, { message = '', lignes = [], actions = [] } = {}) {
    const corps = ligne.querySelector('[data-envoi-corps]');
    const libelle = ligne.querySelector('[data-envoi-etat]');
    ligne.querySelectorAll('[data-envoi-erreur]').forEach((n) => n.remove());
    clearTimeout(ligne._swpLent);
    if (!corps || !libelle) return;

    if (etat === 'erreur') {
        ligne.setAttribute('data-envoi-echec', '');
        corps.className = CLASSES_BULLE + ' ' + BULLE_ERREUR;
        libelle.className = 'mt-1 text-right text-[10px] font-semibold text-red-700';
        libelle.textContent = 'Non envoyé';

        const boite = document.createElement('div');
        boite.setAttribute('data-envoi-erreur', '');
        boite.setAttribute('role', 'alert');
        boite.className = 'mt-1 max-w-[85%] text-right text-xs text-red-700';
        const p = document.createElement('p');
        p.className = 'font-semibold';
        p.textContent = message;
        boite.appendChild(p);
        lignes.forEach((t) => {
            const l = document.createElement('p');
            l.className = 'mt-0.5 text-left text-red-800';
            l.textContent = t;
            boite.appendChild(l);
        });
        if (actions.length) {
            const barre = document.createElement('div');
            barre.className = 'mt-1 flex flex-wrap justify-end gap-2';
            actions.forEach((a) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.textContent = a.libelle;
                b.className = a.principal
                    ? 'min-h-11 rounded-full bg-red-600 px-4 text-sm font-bold text-white hover:bg-red-700'
                    : 'min-h-11 rounded-full border border-red-300 bg-white px-4 text-sm font-semibold text-red-700 hover:bg-red-50';
                // Garder le clavier ouvert si l'on était en train d'écrire.
                b.addEventListener('mousedown', (e) => e.preventDefault());
                b.addEventListener('click', a.action, { once: true });
                barre.appendChild(b);
            });
            boite.appendChild(barre);
        }
        ligne.appendChild(boite);
        if (ligne.animate && !mouvementReduit()) {
            corps.animate([{ transform: 'translateX(-4px)' }, { transform: 'translateX(4px)' }, { transform: 'none' }], { duration: 180 });
        }
        return;
    }

    ligne.removeAttribute('data-envoi-echec');
    corps.className = CLASSES_BULLE + ' ' + BULLE_ENVOI;
    libelle.className = 'mt-1 text-right text-[10px] text-white/70';
    libelle.textContent = 'envoi…';
    // Toujours rien après 12 s : on le dit.
    ligne._swpLent = setTimeout(() => {
        if (ligne.isConnected && !ligne.hasAttribute('data-envoi-echec')) libelle.textContent = 'envoi lent… vérifie ta connexion';
    }, 12000);
}

/** Envoi classique (page rechargée) : la bulle tient compagnie en attendant. */
function bulleEnvoi(form) {
    const fil = document.querySelector('[data-conversation] [data-fil]');
    const champ = form.querySelector('#body');
    const fichier = form.querySelector('#attachment');
    if (!fil || !champ) return;

    const texte = champ.value.trim();
    const piece = fichier && fichier.files && fichier.files.length ? fichier.files[0] : null;
    if (!texte && !piece) return;

    fil.querySelectorAll('[data-envoi-en-cours]').forEach((n) => n.remove());
    const ligne = bulleMessage({ texte, fichier: piece });
    fil.appendChild(ligne);
    fil.scrollTop = fil.scrollHeight;
    entreeBulle(ligne);
    etatBulleMessage(ligne, 'envoi');
}

/* ---------------------------------------------------------------------------
 * 5. FORMULAIRES À ENVOI UNIQUE (offre, contre-offre…) : retour immédiat
 *    et pas de double envoi.  <form data-envoi-unique="Envoi de ton offre…">
 * ------------------------------------------------------------------------- */

const ROUE = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true" style="flex-shrink:0">'
    + '<circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="3"/>'
    + '<path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round">'
    + '<animateTransform attributeName="transform" type="rotate" from="0 12 12" to="360 12 12" dur=".7s" repeatCount="indefinite"/></path></svg>';

function echapper(t) {
    const d = document.createElement('div');
    d.textContent = t;
    return d.innerHTML;
}

document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement)) return;

    if (form.hasAttribute('data-envoi-unique')) {
        if (form.dataset.swpEnvoi === '1') {
            // Deuxième appui pendant l'envoi : ignoré.
            e.preventDefault();
            return;
        }
        if (e.defaultPrevented) return; // confirmation refusée, validation…
        form.dataset.swpEnvoi = '1';
        const bouton = e.submitter || form.querySelector('button:not([type=button]), [type=submit]');
        if (bouton) {
            bouton.setAttribute('aria-busy', 'true');
            bouton.style.pointerEvents = 'none';
            bouton.style.opacity = '.75';
            bouton.dataset.swpAvant = bouton.innerHTML;
            const libelle = form.getAttribute('data-envoi-unique') || 'Envoi…';
            echanger(bouton, '<span style="display:inline-flex;align-items:center;gap:8px">' + ROUE + echapper(libelle) + '</span>');
        }
        return;
    }

    if (form.id === 'compose-form' && !e.defaultPrevented) {
        bulleEnvoi(form);
    }
});

// Retour arrière (page gardée en cache) : boutons et fil remis à zéro.
window.addEventListener('pageshow', (e) => {
    if (!e.persisted) return;
    document.querySelectorAll('form[data-envoi-unique][data-swp-envoi]').forEach((form) => {
        delete form.dataset.swpEnvoi;
        form.querySelectorAll('[aria-busy="true"]').forEach((b) => {
            b.removeAttribute('aria-busy');
            b.style.pointerEvents = '';
            b.style.opacity = '';
            if (b.dataset.swpAvant !== undefined) {
                if (b._swpAnims) b._swpAnims.forEach((a) => a.cancel());
                b._swpAnims = null;
                b.innerHTML = b.dataset.swpAvant;
            }
        });
    });
    document.querySelectorAll('[data-envoi-en-cours]').forEach((n) => n.remove());
});

/* ---------------------------------------------------------------------------
 * Accès pour les autres scripts (fiche-photos.js, share.js, live)
 * ------------------------------------------------------------------------- */

window.swpOptimiste = {
    toast,
    echanger,
    bulleMessage,
    entreeBulle,
    etatBulleMessage,
    /** Bascule (ou force) le favori d'un bouton ; renvoie l'état affiché. */
    favori(bouton, force) {
        const url = bouton.id === 'favorite-toggle' ? bouton.dataset.url : bouton.dataset.favoriUrl;
        if (!url) return estFavori(bouton);
        return favoris.basculer(url, force);
    },
};
