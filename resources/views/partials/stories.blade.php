{{--
    Stories automatiques de l'accueil : un rond par dressing qui a publié ces
    7 derniers jours, illustré par son DERNIER ARTICLE (la photo de profil
    est en pastille). Vert = nouveautés pas encore vues, gris = déjà vues.
    On touche : les nouveaux articles défilent en plein écran (5 s chacun),
    puis le dressing suivant (glisser à gauche / à droite pour changer de
    dressing, comme Instagram). Le vendeur n'a rien à faire : ses annonces
    sont sa story.
--}}
<section class="bg-white border-b border-gray-100" data-stories
         data-connecte="{{ auth()->check() ? '1' : '0' }}">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-3 pb-2">
        <p class="text-xs font-bold uppercase tracking-wide text-gray-500">📸 Nouveautés des dressings</p>
        <div class="-mx-4 mt-2 flex gap-3 overflow-x-auto px-4 pb-1 sm:mx-0 sm:px-0 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
            @foreach($stories as $story)
                @php $vendeur = $story['vendeur']; @endphp
                <button type="button" class="group w-[72px] shrink-0 text-center"
                        data-story-rond="{{ $vendeur->id }}"
                        data-story-url="{{ route('stories.show', $vendeur) }}"
                        data-story-vu-url="{{ route('stories.vu', $vendeur) }}"
                        data-story-dernier="{{ $story['dernier']->timestamp }}"
                        data-story-vu="{{ $story['vu'] ? '1' : '0' }}"
                        aria-label="Nouveautés de {{ $vendeur->name }} ({{ $story['nombre'] }} article{{ $story['nombre'] > 1 ? 's' : '' }})">
                    {{-- Grand rond : la photo du dernier article publié ; petite pastille : le vendeur. --}}
                    <span class="relative mx-auto block h-[68px] w-[68px]">
                        <span class="block h-full w-full rounded-full p-[3px] transition
                                     bg-gradient-to-tr from-emerald-400 via-teal-500 to-teal-700
                                     group-data-[story-vu=1]:bg-none group-data-[story-vu=1]:bg-gray-300 group-data-[story-vu=1]:p-[2px]">
                            <span class="block h-full w-full rounded-full bg-white p-[2px]">
                                <span class="grid h-full w-full place-items-center overflow-hidden rounded-full bg-gray-100 text-2xl">
                                    @if($story['image'])
                                        <img src="{{ \App\Support\Vignette::url($story['image']) }}" alt="" class="h-full w-full object-cover" loading="lazy">
                                    @else
                                        📦
                                    @endif
                                </span>
                            </span>
                        </span>
                        <span class="absolute -bottom-0.5 -right-0.5 grid h-6 w-6 place-items-center overflow-hidden rounded-full bg-teal-600 text-[10px] font-extrabold text-white ring-2 ring-white">
                            @if($vendeur->avatar)
                                <img src="{{ \App\Support\Vignette::avatar($vendeur->avatar) }}" alt="" class="h-full w-full object-cover" loading="lazy">
                            @else
                                {{ mb_strtoupper(mb_substr($vendeur->name ?? '?', 0, 1)) }}
                            @endif
                        </span>
                    </span>
                    <span class="mt-1 block truncate text-xs font-semibold text-gray-800 group-data-[story-vu=1]:font-normal group-data-[story-vu=1]:text-gray-500">{{ $vendeur->name }}</span>
                </button>
            @endforeach
        </div>
    </div>
</section>

{{--
    Visionneuse plein écran (remplie par le script).
    Toucher à droite = article suivant, à gauche = précédent (instantané :
    les photos suivantes sont préchargées). Glisser vers la gauche = dressing
    suivant, vers la droite = dressing précédent, vers le bas = fermer.
    Appui long = pause.
--}}
<div data-story-vue hidden role="dialog" aria-modal="true" aria-label="Nouveautés du dressing"
     class="fixed inset-0 z-[10000] touch-none select-none overflow-hidden overscroll-none bg-black text-white [-webkit-touch-callout:none] [-webkit-tap-highlight-color:transparent]">
    <div data-story-scene class="absolute inset-0 will-change-transform">
        <div class="absolute inset-0 overflow-hidden">
            <img data-story-fond alt="" decoding="async" class="h-full w-full scale-110 object-cover opacity-40 blur-2xl">
        </div>
        <img data-story-image alt="" draggable="false" class="absolute inset-0 m-auto max-h-full max-w-full object-contain">
        <span data-story-sans-photo hidden class="absolute inset-0 m-auto grid h-24 w-24 place-items-center rounded-full bg-white/10 text-5xl">📦</span>
        <span data-story-chargement hidden class="absolute inset-0 m-auto h-10 w-10 animate-spin rounded-full border-4 border-white/25 border-t-teal-400" aria-label="Chargement"></span>

        {{-- Zones de toucher (souris / lecteur d'écran) : gauche = précédent, droite = suivant. --}}
        <button type="button" data-story-precedent class="absolute inset-y-0 left-0 w-1/3" aria-label="Article précédent"></button>
        <button type="button" data-story-suivant class="absolute inset-y-0 right-0 w-2/3" aria-label="Article suivant"></button>

        <div class="pointer-events-none absolute inset-x-0 top-0 bg-gradient-to-b from-black/70 to-transparent px-3 pb-8 pt-[max(0.75rem,env(safe-area-inset-top))]">
            <div data-story-barres class="flex gap-1"></div>
            <div class="pointer-events-auto mt-3 flex items-center gap-2.5">
                <a data-story-profil class="flex min-w-0 flex-1 items-center gap-2.5">
                    <span data-story-avatar class="grid h-9 w-9 shrink-0 place-items-center overflow-hidden rounded-full bg-teal-600 text-sm font-extrabold"></span>
                    <span class="min-w-0">
                        <span data-story-nom class="block truncate text-sm font-bold"></span>
                        <span data-story-quand class="block text-xs text-white/75"></span>
                    </span>
                </a>
                <button type="button" data-story-fermer class="grid h-10 w-10 shrink-0 place-items-center rounded-full text-3xl leading-none" aria-label="Fermer">×</button>
            </div>
        </div>

        <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/80 to-transparent px-4 pt-16 pb-[max(1.25rem,env(safe-area-inset-bottom))]">
            <p data-story-titre class="line-clamp-2 text-lg font-bold"></p>
            <p data-story-prix class="mt-0.5 text-2xl font-extrabold"></p>
            <a data-story-lien class="mt-3 flex w-full items-center justify-center rounded-2xl bg-white px-4 py-3.5 text-base font-bold text-gray-900">Voir l’article</a>
        </div>
    </div>
</div>

<script>
    (function () {
        // Une seule écoute pour tout le site (navigation Turbo sans rechargement).
        if (window.swpStories) return;
        window.swpStories = true;

        var DUREE = 5000;
        var BORD = 20;          // px : bord gauche laissé au geste « retour » d'iOS
        var SEUIL_GLISSE = 10;  // px avant de décider tap / glisser
        var etat = null;
        // Cache (le temps de la page) : nouveautés par dressing et photos déjà chargées.
        var dressings = {};     // id -> { promesse, data }
        var photos = {};        // url -> { img, pret, promesse }

        function $(sel) { return document.querySelector(sel); }
        function vue() { return $('[data-story-vue]'); }
        function scene() { return $('[data-story-scene]'); }

        function cleVu(id) { return 'swp-story-vu-' + id; }
        function lireVu(id) { try { return parseInt(localStorage.getItem(cleVu(id)) || '0', 10); } catch (e) { return 0; } }
        function ecrireVu(id, t) { try { localStorage.setItem(cleVu(id), String(t)); } catch (e) {} }

        // Visiteur non connecté : on se souvient des ronds vus sur ce téléphone.
        function peindreRonds() {
            document.querySelectorAll('[data-story-rond]').forEach(function (r) {
                if (lireVu(r.dataset.storyRond) >= parseInt(r.dataset.storyDernier, 10)) r.dataset.storyVu = '1';
            });
        }
        // Arrivée depuis la notification « Nouveautés de vos dressings » : on
        // ouvre directement la première story pas encore vue.
        function ouvrirDepuisNotification() {
            if (!/[?&]stories=1\b/.test(location.search)) return;
            var rond = document.querySelector('[data-story-rond][data-story-vu="0"]') || document.querySelector('[data-story-rond]');
            if (rond) ouvrir(rond);
            history.replaceState(null, '', location.pathname);
        }

        document.addEventListener('turbo:load', function () { dressings = {}; peindreRonds(); ouvrirDepuisNotification(); });
        peindreRonds();
        setTimeout(ouvrirDepuisNotification, 0);

        function marquerVu(rond) {
            rond.dataset.storyVu = '1';
            ecrireVu(rond.dataset.storyRond, parseInt(rond.dataset.storyDernier, 10));
            var bloc = rond.closest('[data-stories]');
            if (bloc && bloc.dataset.connecte === '1') {
                var jeton = document.querySelector('meta[name="csrf-token"]');
                fetch(rond.dataset.storyVuUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': jeton ? jeton.content : '', 'Accept': 'application/json' },
                    credentials: 'same-origin'
                }).catch(function () {});
            }
        }

        // ---- Préchargement -------------------------------------------------

        /** Télécharge ET décode la photo à l'avance : l'afficher devient instantané. */
        function precharger(url) {
            if (!url) return null;
            if (photos[url]) return photos[url];
            var p = { img: new Image(), pret: false };
            p.img.decoding = 'async';
            p.img.src = url;
            p.promesse = (p.img.decode ? p.img.decode() : new Promise(function (ok, ko) { p.img.onload = ok; p.img.onerror = ko; }))
                .then(function () { p.pret = true; }, function () { p.pret = true; });
            photos[url] = p;
            return p;
        }

        /** Les nouveautés d'un dressing (une seule requête par dressing, gardée en mémoire). */
        function chargerDressing(rond) {
            if (!rond) return null;
            var id = rond.dataset.storyRond;
            if (dressings[id]) return dressings[id];
            var d = { data: null };
            d.promesse = fetch(rond.dataset.storyUrl, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.json() : null; })
                .catch(function () { return null; })
                .then(function (data) {
                    d.data = data && data.articles && data.articles.length ? data : { vide: true };
                    if (d.data.vide) delete dressings[id]; // on retentera plus tard
                    return d.data;
                });
            dressings[id] = d;
            return d;
        }

        /** Prépare la suite : 2 photos suivantes, dressings voisins et 1re photo du suivant. */
        function preparerSuite() {
            if (!etat || !etat.data) return;
            var arts = etat.data.articles;
            for (var i = 1; i <= 2; i++) if (arts[etat.index + i]) precharger(arts[etat.index + i].image);
            if (etat.index > 0) precharger(arts[etat.index - 1].image);
            [1, -1].forEach(function (pas) {
                var d = chargerDressing(etat.ronds[etat.indexRond + pas]);
                if (d) d.promesse.then(function (data) { if (data && !data.vide) precharger(data.articles[0].image); });
            });
        }

        // ---- Ouverture / fermeture -------------------------------------------

        function ouvrir(rond) {
            var ronds = Array.prototype.slice.call(document.querySelectorAll('[data-story-rond]'));
            etat = { ronds: ronds, indexRond: ronds.indexOf(rond), data: null, index: 0, ecoule: 0, pause: false, attente: true, boucle: 0 };
            vue().hidden = false;
            scene().style.transition = '';
            scene().style.transform = '';
            scene().style.opacity = '';
            document.documentElement.style.overflow = 'hidden';
            montrerDressing(0);
            var dernier = performance.now();
            (function tic(maintenant) {
                if (!etat) return;
                if (!etat.pause && !etat.attente && etat.data) etat.ecoule += Math.max(0, maintenant - dernier);
                dernier = maintenant;
                var barre = etat.data && $('[data-story-barres]').children[etat.index];
                if (barre) barre.firstChild.style.width = Math.min(100, etat.ecoule / DUREE * 100) + '%';
                if (etat.data && etat.ecoule >= DUREE) suivant();
                etat && (etat.boucle = requestAnimationFrame(tic));
            })(dernier);
        }

        function fermer() {
            if (!etat) return;
            cancelAnimationFrame(etat.boucle);
            etat = null;
            var v = vue();
            if (v) v.hidden = true;
            document.documentElement.style.overflow = '';
        }

        function chargement(oui) { $('[data-story-chargement]').hidden = !oui; }

        /**
         * Affiche le dressing etat.indexRond, à l'article « debut » (0 = premier,
         * -1 = dernier). Instantané s'il a été préchargé ; sinon petit chargement.
         */
        function montrerDressing(debut) {
            var rond = etat.ronds[etat.indexRond];
            if (!rond) return fermer();
            var d = chargerDressing(rond);
            if (d.data) return dessinerDressing(rond, d.data, debut);
            etat.data = null;
            etat.attente = true;
            $('[data-story-titre]').textContent = '';
            $('[data-story-prix]').textContent = '';
            $('[data-story-image]').style.opacity = '0';
            chargement(true);
            var demande = etat, indexRond = etat.indexRond;
            d.promesse.then(function (data) {
                if (etat !== demande || etat.indexRond !== indexRond) return;
                dessinerDressing(rond, data, debut);
            });
        }

        function dessinerDressing(rond, data, debut) {
            if (data.vide) {
                // Plus rien chez ce dressing : on passe au suivant (ou on ferme).
                etat.ronds.splice(etat.indexRond, 1);
                if (debut === -1) etat.indexRond--;
                if (etat.indexRond < 0 || etat.indexRond >= etat.ronds.length) return fermer();
                return montrerDressing(debut);
            }
            etat.data = data;
            etat.index = debut === -1 ? data.articles.length - 1 : 0;
            marquerVu(rond);
            dessinerBarres();
            afficher();
        }

        function dessinerBarres() {
            var barres = $('[data-story-barres]');
            barres.innerHTML = '';
            etat.data.articles.forEach(function () {
                var b = document.createElement('div');
                b.className = 'h-[3px] flex-1 overflow-hidden rounded-full bg-white/35';
                b.innerHTML = '<div class="h-full w-0 bg-white"></div>';
                barres.appendChild(b);
            });
            var v = etat.data.vendeur;
            var avatar = $('[data-story-avatar]');
            avatar.innerHTML = '';
            if (v.avatar) {
                var img = document.createElement('img');
                img.src = v.avatar; img.alt = ''; img.className = 'h-full w-full object-cover';
                avatar.appendChild(img);
            } else {
                avatar.textContent = (v.nom || '?').charAt(0).toUpperCase();
            }
            $('[data-story-nom]').textContent = v.nom;
            $('[data-story-profil]').href = v.profil;
        }

        function afficher() {
            var a = etat.data.articles[etat.index];
            var image = $('[data-story-image]'), fond = $('[data-story-fond]');
            $('[data-story-titre]').textContent = a.titre;
            $('[data-story-prix]').textContent = a.prix;
            $('[data-story-quand]').textContent = 'Publié ' + a.quand;
            $('[data-story-lien]').href = a.url;
            Array.prototype.forEach.call($('[data-story-barres]').children, function (b, i) {
                b.firstChild.style.width = i < etat.index ? '100%' : '0%';
            });
            etat.ecoule = 0;
            $('[data-story-sans-photo]').hidden = !!a.image;

            var p = precharger(a.image);
            var tour = etat.tour = {};
            if (!p) {
                image.removeAttribute('src'); fond.removeAttribute('src');
                etat.attente = false; chargement(false);
            } else {
                image.src = a.image; fond.src = a.image;
                if (p.pret) {
                    image.style.opacity = ''; fond.style.opacity = '';
                    etat.attente = false; chargement(false);
                } else {
                    // Jamais l'ancienne photo sous le nouveau titre : on la masque
                    // le temps du téléchargement, et le minuteur attend.
                    image.style.opacity = '0'; fond.style.opacity = '0';
                    etat.attente = true; chargement(true);
                    p.promesse.then(function () {
                        if (!etat || etat.tour !== tour) return;
                        image.style.opacity = ''; fond.style.opacity = '';
                        etat.attente = false; chargement(false);
                    });
                }
            }
            preparerSuite();
        }

        // ---- Navigation --------------------------------------------------

        function suivant() {
            if (!etat || !etat.data) return;
            if (etat.index < etat.data.articles.length - 1) { etat.index++; afficher(); }
            else if (changerDressing(1, 0)) glisserDepuis(1);
        }
        function precedent() {
            if (!etat || !etat.data) return;
            if (etat.index > 0) { etat.index--; afficher(); }
            else if (etat.indexRond > 0 && changerDressing(-1, -1)) glisserDepuis(-1);
            else afficher(); // tout premier article : on le relance
        }
        /** pas = +1 (dressing suivant) / -1 (précédent). */
        function changerDressing(pas, debut) {
            if (!etat) return false;
            var cible = etat.indexRond + pas;
            if (cible >= etat.ronds.length) { fermer(); return false; }
            if (cible < 0) return false;
            etat.indexRond = cible;
            montrerDressing(debut);
            return true;
        }

        // Le doigt se pose sur un rond : on lance déjà le chargement (gagne
        // le temps entre l'appui et le « click »).
        document.addEventListener('pointerdown', function (e) {
            var rond = !etat && e.target.closest && e.target.closest('[data-story-rond]');
            var d = rond && chargerDressing(rond);
            if (d) d.promesse.then(function (data) { if (data && !data.vide) precharger(data.articles[0].image); });
        }, { passive: true });

        // ---- Gestes tactiles (iPhone / Android / appli) -------------------

        var geste = null, dernierToucher = 0;

        /** Changement de personne au tap (ou en fin de story) : l'écran bascule comme au glissé. */
        function glisserDepuis(pas) {
            var largeur = vue().clientWidth || window.innerWidth;
            poser('translate3d(' + (pas * largeur) + 'px,0,0)', '', false);
            scene().getBoundingClientRect();
            poser('translate3d(0,0,0)', '', true);
        }

        function poser(transform, opacite, animer) {
            var s = scene();
            s.style.transition = animer ? 'transform 180ms ease-out, opacity 180ms ease-out' : 'none';
            s.style.transform = transform;
            s.style.opacity = opacite;
        }

        function surDebut(e) {
            if (!etat || e.touches.length !== 1 || !e.target.closest('[data-story-vue]')) { geste = null; return; }
            dernierToucher = Date.now();
            var t = e.touches[0];
            // Bord gauche : réservé au geste « retour » d'iOS, on ne s'en mêle pas.
            if (t.clientX < BORD) { geste = null; return; }
            geste = {
                x: t.clientX, y: t.clientY, dx: 0, dy: 0, t: Date.now(), axe: null, long: false,
                lien: !!e.target.closest('a, [data-story-fermer]')
            };
            geste.minuteur = setTimeout(function () {
                if (etat && geste && !geste.axe) { geste.long = true; etat.pause = true; }
            }, 250);
        }

        function surMouvement(e) {
            if (!etat) return;
            if (e.cancelable) e.preventDefault(); // pas de défilement de la page derrière
            if (!geste || e.touches.length !== 1) return;
            var t = e.touches[0];
            geste.dx = t.clientX - geste.x;
            geste.dy = t.clientY - geste.y;
            if (!geste.axe && (Math.abs(geste.dx) > SEUIL_GLISSE || Math.abs(geste.dy) > SEUIL_GLISSE)) {
                geste.axe = Math.abs(geste.dx) > Math.abs(geste.dy) ? 'x' : 'y';
                clearTimeout(geste.minuteur);
                etat.pause = true;
            }
            if (geste.axe === 'x') {
                var bout = (geste.dx > 0 && etat.indexRond === 0) || (geste.dx < 0 && etat.indexRond === etat.ronds.length - 1);
                poser('translate3d(' + (bout ? geste.dx / 3 : geste.dx) + 'px,0,0)', '', false);
            } else if (geste.axe === 'y' && geste.dy > 0) {
                poser('translate3d(0,' + geste.dy + 'px,0) scale(' + Math.max(0.85, 1 - geste.dy / 1500) + ')', String(Math.max(0.4, 1 - geste.dy / 600)), false);
            }
        }

        function surFin(e) {
            if (!etat || !geste) return;
            var g = geste; geste = null;
            clearTimeout(g.minuteur);
            dernierToucher = Date.now();
            etat.pause = document.hidden;
            var largeur = vue().clientWidth || window.innerWidth;
            var duree = Math.max(1, Date.now() - g.t);

            if (g.axe === 'x') {
                if (e.cancelable) e.preventDefault(); // un glissé n'est jamais un tap
                var vite = Math.abs(g.dx) / duree > 0.4;
                var pas = g.dx < 0 ? 1 : -1;
                if ((Math.abs(g.dx) > largeur * 0.2 || (vite && Math.abs(g.dx) > 30)) && etat.indexRond + pas >= 0) {
                    if (etat.indexRond + pas >= etat.ronds.length) { poser('translate3d(' + (-largeur) + 'px,0,0)', '0', true); setTimeout(fermer, 180); return; }
                    changerDressing(pas, 0); // contenu changé tout de suite…
                    // …puis il glisse depuis le bord, d'où le doigt l'a tiré.
                    poser('translate3d(' + (pas * largeur + g.dx) + 'px,0,0)', '', false);
                    scene().getBoundingClientRect();
                }
                poser('translate3d(0,0,0)', '', true);
                return;
            }
            if (g.axe === 'y') {
                if (e.cancelable) e.preventDefault();
                if (g.dy > 90) { fermer(); return; }
                poser('translate3d(0,0,0)', '', true);
                return;
            }
            if (g.long) { if (e.cancelable) e.preventDefault(); return; } // appui long relâché : pas de saut
            if (g.lien) return; // « Voir l'article », profil, fermer : le clic normal s'en charge
            // Tap : on agit tout de suite (pas d'attente du « click » de iOS) et
            // on annule le clic qui suivrait.
            if (e.cancelable) e.preventDefault();
            if (g.x < largeur / 3) precedent(); else suivant();
        }

        function surAnnulation() {
            if (!geste) return;
            clearTimeout(geste.minuteur);
            geste = null;
            if (etat) { etat.pause = document.hidden; poser('translate3d(0,0,0)', '', true); }
        }

        document.addEventListener('touchstart', surDebut, { passive: true });
        document.addEventListener('touchmove', surMouvement, { passive: false });
        document.addEventListener('touchend', surFin, { passive: false });
        document.addEventListener('touchcancel', surAnnulation, { passive: true });

        // ---- Souris / clavier (ordinateur) --------------------------------

        document.addEventListener('click', function (e) {
            var rond = e.target.closest('[data-story-rond]');
            if (rond) { ouvrir(rond); return; }
            if (!etat) return;
            if (e.target.closest('[data-story-fermer]')) { fermer(); return; }
            if (Date.now() - dernierToucher < 800) return; // déjà traité par les gestes tactiles
            if (etat.appuiLong) { etat.appuiLong = false; return; } // relâché après une pause : pas de saut
            if (e.target.closest('[data-story-suivant]')) suivant();
            else if (e.target.closest('[data-story-precedent]')) precedent();
        });

        // Souris : appui long = pause.
        var minuteurAppui = null;
        document.addEventListener('pointerdown', function (e) {
            if (e.pointerType !== 'mouse' || !etat || !e.target.closest('[data-story-vue]')) return;
            minuteurAppui = setTimeout(function () { if (etat) { etat.pause = true; etat.appuiLong = true; } }, 250);
        });
        document.addEventListener('pointerup', function (e) {
            if (e.pointerType !== 'mouse') return;
            clearTimeout(minuteurAppui);
            if (etat) etat.pause = false;
        });
        document.addEventListener('keydown', function (e) {
            if (!etat) return;
            if (e.key === 'Escape') fermer();
            if (e.key === 'ArrowRight') suivant();
            if (e.key === 'ArrowLeft') precedent();
            if (e.key === 'ArrowDown') changerDressing(1, 0);
            if (e.key === 'ArrowUp') changerDressing(-1, 0);
        });
        document.addEventListener('visibilitychange', function () { if (etat) etat.pause = document.hidden; });
        document.addEventListener('turbo:before-render', fermer);
    })();
</script>
