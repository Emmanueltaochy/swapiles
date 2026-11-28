/**
 * MINI-LECTEUR DU LIVE.
 *
 * Un spectateur quitte la page d'un live en direct pour regarder une annonce
 * (lien « Voir » de la liste des articles, menu, etc.) : le live continue dans
 * une petite fenêtre flottante, image ET son, sans se reconnecter.
 *  - toucher la fenêtre : retour au live en plein écran (même connexion) ;
 *  - la faire glisser : elle se range dans le coin le plus proche ;
 *  - ✕ : on quitte vraiment le live (déconnexion).
 *
 * Fonctionnement : la page du live (resources/views/live/show.blade.php) crée
 * une « session » (window.swpLiveEnCours : connexion vidéo, élément <video>,
 * sons). Ce module, chargé une seule fois, survit aux pages ouvertes par
 * Turbo. Quand Turbo remplace la page, le conteneur #swp-mini-live (dans la
 * mise en page) est mis à l'abri hors du <body> le temps de l'échange, puis
 * remis à sa place : la vidéo et le son ne sont JAMAIS détachés de la page,
 * donc jamais mis en pause par le navigateur (iPhone compris).
 *
 * Un rechargement complet (paiement, connexion…) termine le live, comme
 * avant ; le bouton « Revenir au live » reprend alors le relais.
 */
import * as Turbo from '@hotwired/turbo';

const ID = 'swp-mini-live';
const ENTETE_RETOUR = 'X-Swp-Mini-Live';
const SONDAGE_MS = 10000; // présence comptée sur 30 s côté serveur
const CLE_COIN = 'swp_mini_live_coin';

let conteneur = null;
let parque = false;
let session = null; // session affichée dans le mini-lecteur
let fenetre = null;
let sondage = null;
let termine = false;
let retourVers = null;

function el(tag, attrs = {}, html = '') {
    const e = document.createElement(tag);
    Object.entries(attrs).forEach(([k, v]) => e.setAttribute(k, v));
    if (html) e.innerHTML = html;
    return e;
}

function trouverConteneur() {
    if (conteneur && conteneur.isConnected) return conteneur;
    conteneur = document.getElementById(ID);
    if (!conteneur) {
        conteneur = el('div', { id: ID, 'data-mini-live': '', 'data-turbo-permanent': '' });
        document.body.appendChild(conteneur);
    }
    return conteneur;
}

// Les <audio> du live vivent ici : à l'abri des changements de page.
function sons() {
    const c = trouverConteneur();
    let s = c.querySelector('[data-mini-live-sons]');
    if (!s) {
        s = el('div', { 'data-mini-live-sons': '', hidden: '' });
        c.appendChild(s);
    }
    return s;
}

function styles() {
    if (document.getElementById('swp-mini-live-css')) return;
    const css = el('style', { id: 'swp-mini-live-css' });
    css.textContent = `
.swp-mini{position:fixed;z-index:58;width:clamp(112px,30vw,180px);aspect-ratio:9/16;border-radius:16px;overflow:hidden;background:#111827;
  box-shadow:0 14px 34px rgba(0,0,0,.38),0 0 0 1px rgba(255,255,255,.10);touch-action:none;user-select:none;-webkit-user-select:none;
  -webkit-touch-callout:none;-webkit-tap-highlight-color:transparent;cursor:pointer;transition:transform .28s cubic-bezier(.2,.8,.2,1);color:#fff;
  font-family:inherit}
.swp-mini[hidden]{display:none!important}
.swp-mini[data-coin$="d"]{right:calc(12px + env(safe-area-inset-right))}
.swp-mini[data-coin$="g"]{left:calc(12px + env(safe-area-inset-left))}
.swp-mini[data-coin^="b"]{bottom:calc(88px + env(safe-area-inset-bottom))}
.swp-mini[data-coin^="h"]{top:max(calc(12px + env(safe-area-inset-top)),var(--swp-mini-haut,76px))}
@media (min-width:1024px){.swp-mini[data-coin^="b"]{bottom:24px}.swp-mini[data-coin$="d"]{right:24px}.swp-mini[data-coin$="g"]{left:24px}}
.swp-mini video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;pointer-events:none;background:#111827}
.swp-mini-haut{position:absolute;inset:0 0 auto 0;display:flex;align-items:center;justify-content:space-between;padding:6px;
  background:linear-gradient(to bottom,rgba(0,0,0,.55),transparent);pointer-events:none}
.swp-mini-pastille{border-radius:6px;background:#dc2626;padding:2px 6px;font-size:10px;font-weight:800;letter-spacing:.04em}
.swp-mini-fermer{pointer-events:auto;display:grid;place-items:center;width:28px;height:28px;border-radius:999px;border:0;background:rgba(0,0,0,.55);
  color:#fff;font-size:13px;font-weight:800;cursor:pointer}
.swp-mini-bas{position:absolute;inset:auto 0 0 0;padding:16px 8px 7px;background:linear-gradient(to top,rgba(0,0,0,.7),transparent);
  font-size:11px;font-weight:800;line-height:1.2;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;pointer-events:none}
.swp-mini-voile{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;padding:10px;
  text-align:center;font-size:12px;font-weight:800;background:rgba(17,24,39,.78);pointer-events:none}
.swp-mini-voile[hidden],.swp-mini-lecture[hidden],.swp-mini-roue[hidden]{display:none}
.swp-mini-roue{width:24px;height:24px;border-radius:999px;border:3px solid rgba(255,255,255,.25);border-top-color:#fff;animation:swp-mini-tourne 1s linear infinite}
@keyframes swp-mini-tourne{to{transform:rotate(360deg)}}
.swp-mini-lecture{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);display:grid;place-items:center;width:52px;height:52px;
  border-radius:999px;border:0;background:rgba(0,0,0,.55);color:#fff;font-size:22px;padding-left:4px;cursor:pointer}
@media (prefers-reduced-motion:reduce){.swp-mini{transition:none}.swp-mini-roue{animation:none}}
`;
    document.head.appendChild(css);
}

function construire() {
    if (fenetre) return fenetre;
    styles();
    fenetre = el('div', {
        class: 'swp-mini', hidden: '', role: 'button', tabindex: '0',
        'data-mini-live-fenetre': '', 'aria-label': 'Revenir au live en plein écran',
    }, `
        <div class="swp-mini-haut"><span class="swp-mini-pastille">LIVE</span>
            <button type="button" class="swp-mini-fermer" data-mini-live-fermer aria-label="Fermer le live">✕</button></div>
        <div class="swp-mini-bas" data-mini-live-nom></div>
        <div class="swp-mini-voile" data-mini-live-voile hidden><span class="swp-mini-roue" data-mini-live-roue></span><span data-mini-live-texte></span></div>
        <button type="button" class="swp-mini-lecture" data-mini-live-lecture aria-label="Lancer la lecture" hidden>▶</button>`);
    fenetre.dataset.coin = coinMemorise();

    fenetre.querySelector('[data-mini-live-fermer]').addEventListener('click', (e) => {
        e.stopPropagation();
        const S = session;
        if (!S) return;
        try { sessionStorage.setItem('swp_live_retour_masque', String(S.id)); } catch (err) { /* navigation privée */ }
        cacherBoutonRetour();
        S.fermer();
    });
    fenetre.querySelector('[data-mini-live-lecture]').addEventListener('click', (e) => {
        e.stopPropagation();
        lancerLecture(true);
    });
    fenetre.addEventListener('keydown', (e) => {
        if (e.target === fenetre && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); retour(); }
    });
    activerGlisser(fenetre);
    return fenetre;
}

function coinMemorise() {
    try {
        const c = sessionStorage.getItem(CLE_COIN);
        if (['bd', 'bg', 'hd', 'hg'].includes(c)) return c;
    } catch (e) { /* navigation privée */ }
    return 'bd';
}

// En haut : sous l'entête du site (et la bannière d'appli), jamais dessus.
function placerSousEntete() {
    if (!fenetre) return;
    const entete = document.querySelector('[data-entete], body > header');
    const bas = entete ? entete.getBoundingClientRect().bottom : 64;
    fenetre.style.setProperty('--swp-mini-haut', Math.max(0, Math.round(bas)) + 8 + 'px');
}

/* ---- Glisser vers un coin / toucher pour revenir ------------------------ */
function activerGlisser(f) {
    let depart = null;
    let glisse = false;

    f.addEventListener('pointerdown', (e) => {
        if (e.button > 0 || e.target.closest('button')) return;
        depart = { x: e.clientX, y: e.clientY };
        glisse = false;
        try { f.setPointerCapture(e.pointerId); } catch (err) { /* ancien navigateur */ }
    });
    f.addEventListener('pointermove', (e) => {
        if (!depart) return;
        const dx = e.clientX - depart.x;
        const dy = e.clientY - depart.y;
        if (!glisse && Math.hypot(dx, dy) > 8) {
            glisse = true;
            f.style.transition = 'none';
        }
        if (glisse) f.style.transform = `translate(${dx}px, ${dy}px)`;
    });
    const fin = (e, annule) => {
        if (!depart) return;
        depart = null;
        if (!glisse) {
            if (!annule) retour();
            return;
        }
        // Coin le plus proche du centre de la fenêtre, puis glissement doux.
        const avant = f.getBoundingClientRect();
        const cx = avant.left + avant.width / 2;
        const cy = avant.top + avant.height / 2;
        const coin = (cy < window.innerHeight / 2 ? 'h' : 'b') + (cx < window.innerWidth / 2 ? 'g' : 'd');
        f.dataset.coin = coin;
        placerSousEntete();
        try { sessionStorage.setItem(CLE_COIN, coin); } catch (err) { /* navigation privée */ }
        f.style.transform = '';
        const apres = f.getBoundingClientRect();
        f.style.transform = `translate(${avant.left - apres.left}px, ${avant.top - apres.top}px)`;
        f.getBoundingClientRect();
        f.style.transition = '';
        requestAnimationFrame(() => { f.style.transform = ''; });
    };
    f.addEventListener('pointerup', (e) => fin(e, false));
    f.addEventListener('pointercancel', (e) => fin(e, true));
}

/* ---- Affichage --------------------------------------------------------- */
const vueMini = {
    message(texte, attente) {
        if (!fenetre) return;
        fenetre.querySelector('[data-mini-live-texte]').textContent = texte || '';
        fenetre.querySelector('[data-mini-live-roue]').hidden = !attente;
        fenetre.querySelector('[data-mini-live-voile]').hidden = false;
    },
    video() {
        if (!fenetre || termine) return;
        fenetre.querySelector('[data-mini-live-voile]').hidden = true;
        lancerLecture(false);
    },
    son(bloque) {
        if (fenetre && !termine) fenetre.querySelector('[data-mini-live-lecture]').hidden = !bloque;
    },
    // Connexion vidéo coupée : le live est peut-être fini, on vérifie tout de suite.
    coupure() {
        vueMini.message('Vidéo interrompue', false);
        if (session) sonder(session);
    },
};

function lancerLecture(geste) {
    const S = session;
    if (!S || !fenetre) return;
    const bouton = fenetre.querySelector('[data-mini-live-lecture]');
    const salle = S.salle;
    if (geste) {
        if (salle && salle.startAudio) salle.startAudio().catch(() => {});
        sons().querySelectorAll('audio').forEach((a) => { a.play().catch(() => {}); });
    }
    const p = S.video.srcObject ? S.video.play() : Promise.resolve();
    Promise.resolve(p).then(() => {
        bouton.hidden = !(salle && salle.canPlaybackAudio === false);
    }).catch(() => {
        // Lecture automatique refusée : un ▶ à toucher.
        bouton.hidden = false;
    });
}

function cacherBoutonRetour() {
    document.querySelectorAll('[data-live-retour]').forEach((b) => { b.style.display = 'none'; });
}

function montrer(S) {
    const f = construire();
    trouverConteneur().appendChild(f);
    session = S;
    termine = false;
    S.etat = 'mini';
    S.vue = vueMini;
    S.video.className = '';
    S.video.style.transform = '';
    f.insertBefore(S.video, f.firstChild);
    f.querySelector('[data-mini-live-nom]').textContent = S.nom || '';
    f.querySelector('[data-mini-live-lecture]').hidden = true;
    f.style.transform = '';
    f.hidden = false;
    placerSousEntete();
    if (S.video.srcObject) vueMini.video();
    else vueMini.message('Connexion au direct…', true);
    cacherBoutonRetour();
    clearInterval(sondage);
    sondage = setInterval(() => sonder(S), SONDAGE_MS);
}

// Le live suivant est le même live : on garde la vidéo à l'abri, la page
// la reprend aussitôt (rentrer()).
function enTransit(S) {
    const f = construire();
    trouverConteneur().appendChild(f);
    f.hidden = true;
    f.insertBefore(S.video, f.firstChild);
    S.etat = 'transit';
}

// Le live est fini (ou l'accès refusé) : message, puis fermeture.
function finir(S, texte) {
    if (termine || session !== S) return;
    termine = true;
    clearInterval(sondage);
    vueMini.message(texte, false);
    fenetre.querySelector('[data-mini-live-lecture]').hidden = true;
    setTimeout(() => { if (session === S) S.fermer(); }, 4000);
}

function sonder(S) {
    if (session !== S || termine) return;
    fetch(S.etatUrl + '?apres=2147483647', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then((r) => r.json())
        .then((j) => {
            if (j.exclu) finir(S, 'Vous ne pouvez plus regarder ce live');
            else if (j.statut && j.statut !== 'en_direct') finir(S, 'Live terminé 🌴');
        })
        .catch(() => {});
}

function retour() {
    const S = session;
    if (!S) return;
    if (termine) { S.fermer(); return; }
    retourVers = S.url;
    if (Turbo.session.drive) Turbo.visit(S.url);
    else window.location.href = S.url;
}

/* ---- API utilisée par la page du live ---------------------------------- */
window.swpMiniLive = {
    sons,
    // La page du live reprend la session (retour en plein écran).
    rentrer(S) {
        if (session === S) session = null;
        clearInterval(sondage);
        termine = false;
        if (fenetre) fenetre.hidden = true;
    },
    // La session se termine (✕, live fini, autre live, rechargement…).
    fermer(S) {
        if (fenetre && fenetre.contains(S.video)) S.video.remove();
        if (session === S) {
            session = null;
            clearInterval(sondage);
            if (fenetre) fenetre.hidden = true;
        }
        const s = conteneur && conteneur.querySelector('[data-mini-live-sons]');
        if (s && !s.children.length) s.remove();
    },
};

/* ---- Changements de page par Turbo ------------------------------------- */
document.addEventListener('turbo:before-render', (event) => {
    const S = window.swpLiveEnCours;
    if (!S || S.ferme) return;
    const nouvelle = event.detail.newBody;
    const page = nouvelle && nouvelle.querySelector('[data-live]');
    const memeLive = !!page && page.dataset.live === String(S.id) && page.dataset.mini === '1';

    if (page && !memeLive) { S.fermer(); return; }
    if (S.etat === 'plein' && !memeLive) {
        const connecte = S.salle && S.salle.state !== 'disconnected';
        if (!S.mini || S.quitte || !connecte) { S.fermer(); return; }
    }
    if (memeLive) enTransit(S);
    else if (S.etat !== 'mini') montrer(S);

    // À l'abri hors du <body> pendant l'échange (jamais détaché de la page).
    document.documentElement.appendChild(trouverConteneur());
    parque = true;
});

document.addEventListener('turbo:render', () => {
    if (!parque) return;
    parque = false;
    const place = document.body.querySelector('#' + ID);
    if (place && place !== conteneur) place.replaceWith(conteneur);
    else if (!place) document.body.appendChild(conteneur);
    if (session) {
        placerSousEntete();
        cacherBoutonRetour();
        if (session.video.paused) lancerLecture(false);
    }
});

// Retour au live depuis le mini-lecteur : la page du live le sait (pas de
// rechargement complet, la connexion est reprise telle quelle).
document.addEventListener('turbo:before-fetch-request', (event) => {
    if (!retourVers) return;
    let chemin = '';
    try { chemin = new URL(event.detail.url, window.location.href).pathname; } catch (e) { /* adresse invalide */ }
    if (chemin === retourVers) event.detail.fetchOptions.headers[ENTETE_RETOUR] = '1';
});
document.addEventListener('turbo:load', () => { retourVers = null; });

// Rechargement complet ou fermeture : on quitte proprement le live.
window.addEventListener('pagehide', () => {
    const S = window.swpLiveEnCours;
    if (S && !S.ferme) S.fermer();
});
