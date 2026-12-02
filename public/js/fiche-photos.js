/**
 * Photos de la fiche annonce.
 *
 *  - Carrousel de la page : défilement natif aimanté (le doigt fait glisser
 *    les photos, la page défile toujours verticalement), points et compteur.
 *  - Toucher une photo : visionneuse plein écran. Le toucher simple attend
 *    250 ms pour laisser la place au double toucher.
 *  - Double toucher : ajoute l'annonce aux favoris (même appel que le bouton
 *    cœur, qui passe à ❤️) avec un grand cœur blanc sur la photo. Déjà en
 *    favori : le cœur s'affiche, rien n'est retiré. Pas connecté : le cœur
 *    s'affiche puis on part vers la connexion, comme le bouton.
 *  - Visionneuse : glisser à gauche / à droite, zoom à deux doigts ou double
 *    toucher, déplacement une fois zoomé, glisser vers le bas pour fermer.
 *
 * Les touchers qui partent à moins de 20 px du bord gauche sont laissés au
 * geste « retour » d'iOS.
 *
 * Avec la navigation sans rechargement, ce fichier est réexécuté à chaque
 * visite : les fonctions sont définies une fois, init() est relancé à chaque
 * fois et ne s'attache qu'aux éléments qu'il n'a pas encore vus.
 */
(function () {
    'use strict';

    if (!window.swpFichePhotos) {
        window.swpFichePhotos = creer();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { window.swpFichePhotos.init(); });
    } else {
        window.swpFichePhotos.init();
    }

    function creer() {
        var BORD_IOS = 20;      // px : zone du geste « retour » d'iOS
        var DOUBLE = 250;       // ms : fenêtre du double toucher
        var TAP_MAX = 10;       // px : au-delà, ce n'est plus un toucher
        var ZOOM_MAX = 4;
        var ZOOM_DOUBLE = 2.5;

        var vus = new WeakSet();
        var reduit = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        function signalPage() {
            return typeof window.swpPage === 'function' ? window.swpPage() : undefined;
        }

        function jeton() {
            var m = document.querySelector('meta[name="csrf-token"]');
            return m ? m.content : '';
        }

        function borne(v, min, max) {
            return Math.max(min, Math.min(max, v));
        }

        /* ------------------------------------------------------------------
         * Favori (bouton cœur et double toucher partagent le même appel)
         * ---------------------------------------------------------------- */

        var enCours = null;

        function rebond(btn) {
            btn.classList.remove('swp-coeur-pop');
            void btn.offsetWidth;
            btn.classList.add('swp-coeur-pop');
            if (btn.animate) {
                btn.animate([
                    { transform: 'scale(1)' },
                    { transform: 'scale(1.35)' },
                    { transform: 'scale(1)' }
                ], { duration: 320, easing: 'ease-out' });
            }
        }

        function bulle(texte) {
            var pop = document.createElement('div');
            pop.textContent = texte;
            pop.className = 'fixed left-1/2 bottom-8 -translate-x-1/2 z-[9999] rounded-full bg-gray-950 text-white px-5 py-3 text-sm font-semibold shadow-2xl';
            document.body.appendChild(pop);
            if (pop.animate) {
                pop.animate([
                    { opacity: 0, transform: 'translate(-50%, 16px) scale(.95)' },
                    { opacity: 1, transform: 'translate(-50%, 0) scale(1)' },
                    { opacity: 1, transform: 'translate(-50%, 0) scale(1)' },
                    { opacity: 0, transform: 'translate(-50%, -12px) scale(.98)' }
                ], { duration: 1500, easing: 'ease-out' });
            }
            setTimeout(function () { pop.remove(); }, 1500);
        }

        // Appelle la route favoris (bascule) et met à jour le bouton et le compteur.
        function basculer(btn, afficherBulle) {
            // Réaction immédiate (resources/js/optimiste.js) : le cœur et le
            // compteur changent tout de suite, le serveur suit en arrière-plan.
            if (window.swpOptimiste) {
                var favori = window.swpOptimiste.favori(btn);
                if (favori) rebond(btn);
                if (afficherBulle) bulle(favori ? '❤️ Ajouté aux favoris' : 'Favori retiré');
                return Promise.resolve({ favorited: favori });
            }
            if (enCours) return enCours;
            var url = btn.dataset.url;
            if (!url) return Promise.resolve(null);

            btn.disabled = true;
            btn.classList.add('scale-110');

            enCours = fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': jeton(),
                    'Accept': 'application/json',
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({})
            }).then(function (r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            }).then(function (data) {
                btn.textContent = data.favorited ? '❤️' : '🤍';
                btn.dataset.favorited = data.favorited ? '1' : '0';
                btn.setAttribute('aria-pressed', data.favorited ? 'true' : 'false');
                if (data.favorited) rebond(btn);

                var compte = document.getElementById('favorite-count');
                var pluriel = document.getElementById('favorite-plural');
                if (compte && typeof data.count !== 'undefined') compte.textContent = new Intl.NumberFormat('fr-FR').format(data.count);
                if (pluriel && typeof data.count !== 'undefined') pluriel.textContent = data.count > 1 ? 's' : '';

                if (afficherBulle) bulle(data.favorited ? '❤️ Ajouté aux favoris' : 'Favori retiré');
                return data;
            }).catch(function (e) {
                console.error(e);
                return null;
            }).finally(function () {
                btn.disabled = false;
                btn.classList.remove('scale-110');
                enCours = null;
            });

            return enCours;
        }

        // Double toucher : ajoute, ne retire jamais.
        function ajouter(btn) {
            if (window.swpOptimiste) {
                if (btn.dataset.favorited !== '1') return basculer(btn, true);
                rebond(btn);
                return Promise.resolve();
            }
            var attente = enCours || Promise.resolve();
            return attente.then(function () {
                if (btn.dataset.favorited === '1') {
                    rebond(btn);
                    return;
                }
                return basculer(btn, true).then(function (data) {
                    // Déjà en favori ailleurs (autre onglet) : la bascule l'a
                    // retiré, on le remet aussitôt.
                    if (data && !data.favorited) return basculer(btn, false);
                });
            });
        }

        /* ------------------------------------------------------------------
         * Grand cœur blanc sur la photo
         * ---------------------------------------------------------------- */

        var SVG_COEUR = '<svg viewBox="0 0 24 24" width="100%" height="100%" fill="currentColor" aria-hidden="true">'
            + '<path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>';

        function coeurGeant(conteneur) {
            var c = document.createElement('div');
            c.setAttribute('data-coeur-geant', '');
            c.setAttribute('aria-hidden', 'true');
            c.innerHTML = SVG_COEUR;
            c.style.cssText = 'position:absolute;left:50%;top:50%;width:110px;height:110px;margin:-55px 0 0 -55px;'
                + 'color:#fff;pointer-events:none;z-index:5;filter:drop-shadow(0 6px 18px rgba(0,0,0,.35));opacity:0';
            conteneur.appendChild(c);

            if (!c.animate) {
                c.style.opacity = '1';
                setTimeout(function () { c.remove(); }, 900);
                return;
            }
            var anim = reduit
                ? c.animate([{ opacity: 0 }, { opacity: 1, offset: 0.3 }, { opacity: 0 }], { duration: 700 })
                : c.animate([
                    { opacity: 0, transform: 'scale(0.2)' },
                    { opacity: 1, transform: 'scale(1.25)', offset: 0.22 },
                    { opacity: 1, transform: 'scale(0.92)', offset: 0.38 },
                    { opacity: 1, transform: 'scale(1.05)', offset: 0.5 },
                    { opacity: 1, transform: 'scale(1)', offset: 0.75 },
                    { opacity: 0, transform: 'scale(1.1) translateY(-14px)' }
                ], { duration: 1000, easing: 'ease-out' });
            anim.onfinish = function () { c.remove(); };
        }

        /* ------------------------------------------------------------------
         * Initialisation de la page
         * ---------------------------------------------------------------- */

        function init() {
            var btn = document.getElementById('favorite-toggle');
            if (btn && !vus.has(btn)) {
                vus.add(btn);
                btn.addEventListener('click', function () { basculer(btn, true); });
            }

            var racine = document.querySelector('[data-fiche-photos]');
            if (!racine || vus.has(racine)) return;
            vus.add(racine);

            var carrousel = racine.querySelector('[data-carrousel]');
            var slides = carrousel ? Array.prototype.slice.call(carrousel.querySelectorAll('[data-gallery-main]')) : [];
            var points = Array.prototype.slice.call(racine.querySelectorAll('[data-point]'));
            var compteur = racine.querySelector('[data-compteur]');
            var thumbs = Array.prototype.slice.call(document.querySelectorAll('.listing-thumb'));
            var n = slides.length;
            var courant = 0;
            if (!n) return;

            var visionneuse = creerVisionneuse(document.querySelector('[data-visionneuse]'), n, function (i) {
                activer(i, false);
            }, function (i) {
                if (carrousel) carrousel.scrollTo({ left: i * carrousel.clientWidth });
            }, function (i) {
                return slides[i];
            });

            function precharger(i) {
                [i - 1, i + 1].forEach(function (j) {
                    if (slides[j] && slides[j].loading === 'lazy') slides[j].loading = 'eager';
                });
            }

            function activer(i, defiler) {
                courant = borne(i, 0, n - 1);
                points.forEach(function (p, k) {
                    var actif = k === courant;
                    p.classList.toggle('w-4', actif);
                    p.classList.toggle('bg-teal-600', actif);
                    p.classList.toggle('w-1.5', !actif);
                    p.classList.toggle('bg-white/90', !actif);
                });
                if (compteur) compteur.textContent = (courant + 1) + ' / ' + n;
                thumbs.forEach(function (t) { t.classList.remove('border-teal-600', 'ring-2', 'ring-teal-100'); });
                if (thumbs[courant]) thumbs[courant].classList.add('border-teal-600', 'ring-2', 'ring-teal-100');
                precharger(courant);
                if (defiler && carrousel) carrousel.scrollTo({ left: courant * carrousel.clientWidth, behavior: 'smooth' });
            }

            var attente = null;
            carrousel.addEventListener('scroll', function () {
                if (attente) cancelAnimationFrame(attente);
                attente = requestAnimationFrame(function () {
                    var i = Math.round(carrousel.scrollLeft / Math.max(1, carrousel.clientWidth));
                    if (i !== courant) activer(i, false);
                });
            }, { passive: true });

            thumbs.forEach(function (thumb, i) {
                thumb.addEventListener('click', function () {
                    activer(i, true);
                    carrousel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                });
            });

            function ouvrir() {
                if (visionneuse) visionneuse.ouvrir(courant);
            }

            function doubleToucher() {
                coeurGeant(racine);
                var bouton = document.getElementById('favorite-toggle');
                if (racine.dataset.favoriUrl && bouton) {
                    ajouter(bouton);
                } else if (racine.dataset.connexionUrl) {
                    var url = racine.dataset.connexionUrl;
                    setTimeout(function () { window.location.href = url; }, 650);
                }
            }

            // --- Toucher / double toucher sur le carrousel (écran tactile) ---
            var tap = null, dernierTap = null, minuteur = null, dernierTouch = 0;

            carrousel.addEventListener('touchstart', function (e) {
                dernierTouch = Date.now();
                if (e.touches.length !== 1) { tap = null; dernierTap = null; clearTimeout(minuteur); return; }
                var t = e.touches[0];
                if (t.clientX < BORD_IOS) { tap = null; return; }
                tap = { x: t.clientX, y: t.clientY, t: Date.now() };
            }, { passive: true });

            carrousel.addEventListener('touchmove', function (e) {
                if (!tap) return;
                var t = e.touches[0];
                if (Math.hypot(t.clientX - tap.x, t.clientY - tap.y) > TAP_MAX) tap = null;
            }, { passive: true });

            carrousel.addEventListener('touchcancel', function () { tap = null; }, { passive: true });

            carrousel.addEventListener('touchend', function (e) {
                dernierTouch = Date.now();
                if (!tap || e.touches.length) { tap = null; return; }
                var t = e.changedTouches[0];
                var depart = tap;
                tap = null;
                if (Math.hypot(t.clientX - depart.x, t.clientY - depart.y) > TAP_MAX || Date.now() - depart.t > 500) return;

                // Pas de clic simulé ni de zoom de la page : on gère nous-mêmes.
                if (e.cancelable) e.preventDefault();

                var maintenant = Date.now();
                if (dernierTap && maintenant - dernierTap.t < DOUBLE && Math.hypot(t.clientX - dernierTap.x, t.clientY - dernierTap.y) < 40) {
                    clearTimeout(minuteur);
                    dernierTap = null;
                    doubleToucher();
                    return;
                }
                dernierTap = { x: t.clientX, y: t.clientY, t: maintenant };
                clearTimeout(minuteur);
                minuteur = setTimeout(function () { dernierTap = null; ouvrir(); }, DOUBLE);
            }, { passive: false });

            // --- Souris : clic = plein écran (après la fenêtre), double clic = favori ---
            carrousel.addEventListener('click', function (e) {
                if (Date.now() - dernierTouch < 800) return;
                if (!e.target.closest('[data-gallery-main]')) return;
                clearTimeout(minuteur);
                if (e.detail > 1) return;
                minuteur = setTimeout(ouvrir, DOUBLE);
            });
            carrousel.addEventListener('dblclick', function (e) {
                if (Date.now() - dernierTouch < 800) return;
                e.preventDefault();
                clearTimeout(minuteur);
                doubleToucher();
            });

            activer(0, false);
        }

        /* ------------------------------------------------------------------
         * Visionneuse plein écran
         * ---------------------------------------------------------------- */

        /* ------------------------------------------------------------------
         * Agrandir au lieu de remplacer (FLIP) : la photo touchée grandit
         * depuis sa place dans la page jusqu'au plein écran, et y retourne à
         * la fermeture. Rectangle réellement dessiné d'une image (object-fit).
         * ---------------------------------------------------------------- */
        function rectDessine(img, boite, nw, nh) {
            var cover = getComputedStyle(img).objectFit === 'cover';
            var r = (cover ? Math.max : Math.min)(boite.width / nw, boite.height / nh);
            var w = nw * r, h = nh * r;
            return { x: boite.left + (boite.width - w) / 2, y: boite.top + (boite.height - h) / 2, w: w, h: h };
        }

        // Transformation (origine en haut à gauche) et découpe qui placent la
        // photo plein écran (cible, dans une diapo W×H) sur la photo de la page.
        function versSource(source, cible, W, H, rayon) {
            var nw = source.naturalWidth, nh = source.naturalHeight;
            if (!nw || !nh) return null;
            var boite = source.getBoundingClientRect();
            if (boite.width < 2 || boite.bottom < 0 || boite.top > H || boite.right < 0 || boite.left > W) return null;
            var S = rectDessine(source, boite, nw, nh);
            var T = rectDessine(cible, { left: 0, top: 0, width: W, height: H }, nw, nh);
            var k = S.w / T.w;
            var tx = S.x - T.x * k, ty = S.y - T.y * k;
            // Partie visible : le dessin, limité à la case de la photo.
            var gx = Math.max(S.x, boite.left), gy = Math.max(S.y, boite.top);
            var dx = Math.min(S.x + S.w, boite.right), dy = Math.min(S.y + S.h, boite.bottom);
            return {
                transform: 'translate3d(' + tx + 'px,' + ty + 'px,0) scale(' + k + ')',
                clipPath: 'inset(' + ((gy - ty) / k) + 'px ' + (W - (dx - tx) / k) + 'px ' + (H - (dy - ty) / k) + 'px ' + ((gx - tx) / k) + 'px round ' + (rayon / k) + 'px)'
            };
        }

        function creerVisionneuse(modal, n, surChangement, surFermeture, sourceDe) {
            if (!modal) return null;

            var fond = modal.querySelector('[data-visionneuse-fond]');
            var piste = modal.querySelector('[data-visionneuse-piste]');
            var diapos = Array.prototype.slice.call(modal.querySelectorAll('[data-visionneuse-diapo]'));
            var imgs = diapos.map(function (d) { return d.querySelector('img'); });
            var commandes = modal.querySelector('[data-visionneuse-commandes]');
            var compteur = modal.querySelector('[data-visionneuse-compteur]');
            var points = Array.prototype.slice.call(modal.querySelectorAll('[data-visionneuse-point]'));

            var index = 0, W = 1, H = 1;
            var s = 1, tx = 0, ty = 0;   // zoom de la photo courante
            var geste = null;
            var dernierTap = null, minuteurTap = null, dernierTouch = 0;

            function ouverte() { return !modal.classList.contains('hidden'); }

            function mesurer() {
                W = modal.clientWidth || window.innerWidth;
                H = modal.clientHeight || window.innerHeight;
            }

            function charger(i) {
                [i, i + 1, i - 1].forEach(function (j) {
                    var img = imgs[j];
                    if (img && !img.getAttribute('src') && img.dataset.src) img.src = img.dataset.src;
                });
            }

            function placerPiste(decalage, anime) {
                piste.style.transition = anime ? 'transform .28s cubic-bezier(.2,.8,.2,1)' : 'none';
                piste.style.transform = 'translate3d(' + (-index * W + (decalage || 0)) + 'px,0,0)';
            }

            function img() { return imgs[index]; }

            function appliquer(anime) {
                var im = img();
                if (!im) return;
                im.style.transition = anime ? 'transform .22s ease-out' : 'none';
                im.style.transform = 'translate3d(' + tx + 'px,' + ty + 'px,0) scale(' + s + ')';
            }

            // Débordement possible de la photo zoomée (object-contain dans la diapo).
            function limites(echelle) {
                var im = img();
                var nw = (im && im.naturalWidth) || W, nh = (im && im.naturalHeight) || H;
                var r = Math.min(W / nw, H / nh);
                return {
                    x: Math.max(0, (nw * r * echelle - W) / 2),
                    y: Math.max(0, (nh * r * echelle - H) / 2)
                };
            }

            function elastique(v, max) {
                if (v > max) return max + (v - max) * 0.35;
                if (v < -max) return -max + (v + max) * 0.35;
                return v;
            }

            function recadrer(anime) {
                if (s <= 1.01) { s = 1; tx = 0; ty = 0; }
                else {
                    s = Math.min(s, ZOOM_MAX);
                    var l = limites(s);
                    tx = borne(tx, -l.x, l.x);
                    ty = borne(ty, -l.y, l.y);
                }
                appliquer(anime);
                modal.dataset.zoom = s > 1 ? '1' : '0';
            }

            function remettreZoom() {
                s = 1; tx = 0; ty = 0;
                appliquer(false);
                modal.dataset.zoom = '0';
            }

            function majIndicateurs() {
                if (compteur) compteur.textContent = (index + 1) + ' / ' + n;
                points.forEach(function (p, k) {
                    var actif = k === index;
                    p.classList.toggle('w-4', actif);
                    p.classList.toggle('bg-teal-500', actif);
                    p.classList.toggle('w-1.5', !actif);
                    p.classList.toggle('bg-white/40', !actif);
                });
                modal.dataset.index = String(index);
            }

            function aller(i, anime) {
                var cible = borne(i, 0, n - 1);
                if (cible !== index) {
                    remettreZoom();
                    index = cible;
                    surChangement(index);
                }
                charger(index);
                majIndicateurs();
                placerPiste(0, anime);
            }

            function commandesVisibles(v) {
                if (commandes) commandes.style.opacity = v ? '1' : '0';
            }

            var DOUX = 'cubic-bezier(.2,.8,.2,1)';
            var animFlip = null, cachee = null;

            function arreterFlip() {
                if (animFlip) { animFlip.forEach(function (a) { a.cancel(); }); animFlip = null; }
                if (cachee) { cachee.style.visibility = ''; cachee = null; }
                diapos.forEach(function (d) { d.style.transformOrigin = ''; });
            }

            // Joue la photo (diapo), le fond noir et les commandes ensemble.
            function jouerFlip(diapo, images, ouvre, duree, fin) {
                arreterFlip();
                diapo.style.transformOrigin = '0 0';
                var opts = { duration: duree, easing: DOUX, fill: 'both' };
                animFlip = [
                    diapo.animate(images, opts),
                    fond.animate([{ opacity: ouvre ? 0 : parseFloat(getComputedStyle(fond).opacity) }, { opacity: ouvre ? 1 : 0 }], opts)
                ];
                if (commandes) animFlip.push(commandes.animate([{ opacity: ouvre ? 0 : 1 }, { opacity: ouvre ? 1 : 0 }], opts));
                animFlip[0].onfinish = function () {
                    cachee = null;
                    arreterFlip();
                    fin();
                };
            }

            function ouvrir(i) {
                modal.classList.remove('hidden');
                document.body.classList.add('overflow-hidden');
                mesurer();
                index = borne(i, 0, n - 1);
                remettreZoom();
                diapos.forEach(function (d) { d.style.transform = ''; });
                fond.style.opacity = '1';
                commandesVisibles(true);
                charger(index);
                majIndicateurs();
                placerPiste(0, false);
                if (!modal.animate || reduit) return;

                var source = sourceDe && sourceDe(index);
                var depart = source && versSource(source, imgs[index], W, H, 0);
                if (!depart) {
                    modal.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 180, easing: 'ease-out' });
                    return;
                }
                jouerFlip(diapos[index], [depart, { transform: 'translate3d(0,0,0) scale(1)', clipPath: 'inset(0px 0px 0px 0px round 0px)' }], true, 240, function () {
                    source.style.visibility = '';
                });
                cachee = source;
                source.style.visibility = 'hidden';
            }

            function fermer(versLeBas) {
                if (!ouverte()) return;
                arreterFlip();
                var finir = function () {
                    modal.classList.add('hidden');
                    document.body.classList.remove('overflow-hidden');
                    diapos[index].style.transition = '';
                    diapos[index].style.transform = '';
                    fond.style.transition = '';
                    fond.style.opacity = '1';
                    remettreZoom();
                    surFermeture(index);
                };
                // La photo retourne à sa place dans la page (même depuis le
                // geste « glisser vers le bas », en partant de là où elle est).
                var source = !reduit && modal.animate && sourceDe && sourceDe(index);
                if (source) {
                    surFermeture(index); // la page montre la même photo
                    remettreZoom();
                    var arrivee = versSource(source, imgs[index], W, H, 0);
                    if (arrivee) {
                        var d = diapos[index];
                        var m = new DOMMatrix(getComputedStyle(d).transform === 'none' ? undefined : getComputedStyle(d).transform);
                        // Même transformation, exprimée depuis le coin haut gauche.
                        var depart = 'translate3d(' + (m.e + (1 - m.a) * W / 2) + 'px,' + (m.f + (1 - m.d) * H / 2) + 'px,0) scale(' + m.a + ')';
                        d.style.transition = 'none';
                        fond.style.transition = 'none';
                        jouerFlip(d, [{ transform: depart, clipPath: 'inset(0px 0px 0px 0px round 0px)' }, arrivee], false, versLeBas ? 200 : 220, function () {
                            source.style.visibility = '';
                            finir();
                        });
                        cachee = source;
                        source.style.visibility = 'hidden';
                        return;
                    }
                }
                if (versLeBas && !reduit) {
                    diapos[index].style.transition = 'transform .2s ease-in';
                    diapos[index].style.transform = 'translate3d(0,' + H + 'px,0) scale(.8)';
                    fond.style.transition = 'opacity .2s ease-in';
                    fond.style.opacity = '0';
                    setTimeout(finir, 200);
                } else {
                    finir();
                }
            }

            function zoomerA(px, py, echelle) {
                // Garde sous le doigt le point de la photo touché.
                var cx = W / 2, cy = H / 2;
                var x = (px - cx - tx) / s, y = (py - cy - ty) / s;
                s = echelle;
                tx = px - cx - s * x;
                ty = py - cy - s * y;
                recadrer(true);
            }

            // ---------- Gestes tactiles ----------
            var ecart = function (a, b) { return Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY); };
            var milieu = function (a, b) { return { x: (a.clientX + b.clientX) / 2, y: (a.clientY + b.clientY) / 2 }; };

            function departUnDoigt(t) {
                return { type: '?', x0: t.clientX, y0: t.clientY, t0: Date.now(), tx0: tx, ty0: ty, vx: 0, vy: 0, lx: t.clientX, ly: t.clientY, lt: Date.now(), dx: 0, dy: 0 };
            }

            modal.addEventListener('touchstart', function (e) {
                dernierTouch = Date.now();
                if (e.target.closest('button')) { geste = null; return; }

                if (e.touches.length >= 2) {
                    clearTimeout(minuteurTap);
                    dernierTap = null;
                    if (geste && geste.type === 'piste') placerPiste(0, true);
                    if (geste && geste.type === 'fermer') { diapos[index].style.transform = ''; fond.style.opacity = '1'; }
                    var a = e.touches[0], b = e.touches[1];
                    var m = milieu(a, b);
                    geste = { type: 'pinch', d0: ecart(a, b) || 1, s0: s, mx: m.x, my: m.y, tx0: tx, ty0: ty };
                    return;
                }

                var t = e.touches[0];
                if (t.clientX < BORD_IOS) { geste = { type: 'ignore' }; return; }
                geste = departUnDoigt(t);
            }, { passive: true });

            modal.addEventListener('touchmove', function (e) {
                if (!geste) return;
                if (e.cancelable) e.preventDefault();
                if (geste.type === 'ignore') return;

                if (geste.type === 'pinch') {
                    if (e.touches.length < 2) return;
                    var a = e.touches[0], b = e.touches[1];
                    var m = milieu(a, b);
                    var cx = W / 2, cy = H / 2;
                    var x = (geste.mx - cx - geste.tx0) / geste.s0;
                    var y = (geste.my - cy - geste.ty0) / geste.s0;
                    s = borne(geste.s0 * ecart(a, b) / geste.d0, 0.7, ZOOM_MAX * 1.3);
                    tx = m.x - cx - s * x;
                    ty = m.y - cy - s * y;
                    appliquer(false);
                    return;
                }

                var t = e.touches[0];
                var maintenant = Date.now();
                var dt = Math.max(1, maintenant - geste.lt);
                geste.vx = (t.clientX - geste.lx) / dt;
                geste.vy = (t.clientY - geste.ly) / dt;
                geste.lx = t.clientX; geste.ly = t.clientY; geste.lt = maintenant;
                var dx = t.clientX - geste.x0, dy = t.clientY - geste.y0;
                geste.dx = dx; geste.dy = dy;

                if (geste.type === '?') {
                    if (Math.hypot(dx, dy) < 8) return;
                    if (s > 1.01) geste.type = 'pan';
                    else if (Math.abs(dx) > Math.abs(dy)) geste.type = 'piste';
                    else if (dy > 0) geste.type = 'fermer';
                    else geste.type = 'rien';
                    clearTimeout(minuteurTap);
                    dernierTap = null;
                }

                if (geste.type === 'pan') {
                    var l = limites(s);
                    tx = elastique(geste.tx0 + dx, l.x);
                    ty = elastique(geste.ty0 + dy, l.y);
                    appliquer(false);
                } else if (geste.type === 'piste') {
                    var bout = (index === 0 && dx > 0) || (index === n - 1 && dx < 0);
                    placerPiste(bout ? dx * 0.35 : dx, false);
                } else if (geste.type === 'fermer') {
                    var p = Math.min(1, Math.max(0, dy) / H);
                    diapos[index].style.transition = 'none';
                    diapos[index].style.transform = 'translate3d(' + (dx * 0.5) + 'px,' + Math.max(0, dy) + 'px,0) scale(' + (1 - p * 0.3) + ')';
                    fond.style.transition = 'none';
                    fond.style.opacity = String(1 - Math.min(0.9, p * 1.6));
                    commandesVisibles(false);
                }
            }, { passive: false });

            function finGeste(e, annule) {
                dernierTouch = Date.now();
                if (!geste) return;

                // Un doigt levé pendant le pincement : on continue en déplacement.
                if (geste.type === 'pinch' && e.touches.length === 1) {
                    recadrer(true);
                    geste = departUnDoigt(e.touches[0]);
                    geste.type = s > 1.01 ? 'pan' : 'rien';
                    return;
                }
                if (e.touches.length) return;

                var g = geste;
                geste = null;

                if (g.type === 'pinch' || g.type === 'pan') { recadrer(true); return; }

                if (g.type === 'piste') {
                    var seuil = W * 0.2;
                    if ((g.dx < -seuil || g.vx < -0.45) && index < n - 1) aller(index + 1, true);
                    else if ((g.dx > seuil || g.vx > 0.45) && index > 0) aller(index - 1, true);
                    else placerPiste(0, true);
                    return;
                }

                if (g.type === 'fermer') {
                    if (!annule && (g.dy > 120 || g.vy > 0.5)) {
                        fermer(true);
                    } else {
                        diapos[index].style.transition = 'transform .22s ease-out';
                        diapos[index].style.transform = '';
                        fond.style.transition = 'opacity .22s ease-out';
                        fond.style.opacity = '1';
                        commandesVisibles(true);
                    }
                    return;
                }

                if (g.type !== '?' || annule) return;

                // Toucher : simple (commandes) ou double (zoom).
                var t = e.changedTouches[0];
                if (Date.now() - g.t0 > 500) return;
                if (e.cancelable) e.preventDefault();
                var maintenant = Date.now();
                if (dernierTap && maintenant - dernierTap.t < DOUBLE && Math.hypot(t.clientX - dernierTap.x, t.clientY - dernierTap.y) < 40) {
                    clearTimeout(minuteurTap);
                    dernierTap = null;
                    if (s > 1.01) { s = 1; tx = 0; ty = 0; recadrer(true); }
                    else zoomerA(t.clientX, t.clientY, ZOOM_DOUBLE);
                    return;
                }
                dernierTap = { x: t.clientX, y: t.clientY, t: maintenant };
                clearTimeout(minuteurTap);
                minuteurTap = setTimeout(function () {
                    dernierTap = null;
                    commandesVisibles(commandes && commandes.style.opacity === '0');
                }, DOUBLE);
            }

            modal.addEventListener('touchend', function (e) { finGeste(e, false); }, { passive: false });
            modal.addEventListener('touchcancel', function (e) { finGeste(e, true); }, { passive: true });

            // Safari : empêche le zoom de la page entière pendant un pincement.
            modal.addEventListener('gesturestart', function (e) { e.preventDefault(); });

            // ---------- Souris / clavier ----------
            modal.addEventListener('dblclick', function (e) {
                if (Date.now() - dernierTouch < 800 || e.target.closest('button')) return;
                if (s > 1.01) { s = 1; tx = 0; ty = 0; recadrer(true); }
                else zoomerA(e.clientX, e.clientY, ZOOM_DOUBLE);
            });

            var bFermer = modal.querySelector('[data-visionneuse-fermer]');
            var bPrec = modal.querySelector('[data-visionneuse-prec]');
            var bSuiv = modal.querySelector('[data-visionneuse-suiv]');
            if (bFermer) bFermer.addEventListener('click', function () { fermer(false); });
            if (bPrec) bPrec.addEventListener('click', function () { aller(index > 0 ? index - 1 : n - 1, true); });
            if (bSuiv) bSuiv.addEventListener('click', function () { aller(index < n - 1 ? index + 1 : 0, true); });

            document.addEventListener('keydown', function (e) {
                if (!ouverte()) return;
                if (e.key === 'Escape') fermer(false);
                if (e.key === 'ArrowLeft') aller(index - 1, true);
                if (e.key === 'ArrowRight') aller(index + 1, true);
            }, { signal: signalPage() });

            window.addEventListener('resize', function () {
                if (!ouverte()) return;
                mesurer();
                placerPiste(0, false);
                recadrer(false);
            }, { signal: signalPage() });

            // Quitter la page visionneuse ouverte : on rend le défilement.
            document.addEventListener('turbo:before-render', function () {
                document.body.classList.remove('overflow-hidden');
            }, { once: true, signal: signalPage() });

            return { ouvrir: ouvrir, fermer: fermer };
        }

        return { init: init, ajouter: ajouter, basculer: basculer, coeurGeant: coeurGeant };
    }
})();
