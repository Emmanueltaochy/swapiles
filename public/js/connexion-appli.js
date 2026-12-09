/*
 * Connexion Apple / Google / Facebook DANS L'APPLI (pages connexion et inscription).
 *
 * - iPhone, Apple : écran Apple intégré (Face ID), jeton vérifié par le serveur.
 * - Google, Facebook (et Apple sur Android) : leur page s'ouvre dans le
 *   navigateur du téléphone ; au retour, le lien swapiles://connexion ramène
 *   dans l'appli (écouteur dans le gabarit, voir « liens vers l'appli »).
 *
 * Ancienne version de l'appli (sans module « Browser ») : les boutons restent
 * cachés. Sur iPhone, Google et Facebook ne s'affichent qu'avec Apple
 * (règle de l'App Store).
 */
(function () {
    var script = document.currentScript;
    var cap = window.Capacitor;
    if (!script || !cap || typeof cap.isNativePlatform !== 'function' || !cap.isNativePlatform()) return;
    var dispo = function (nom) { return typeof cap.isPluginAvailable === 'function' && cap.isPluginAvailable(nom); };
    var P = cap.Plugins || {};
    if (!dispo('Browser') || !P.Browser) return;

    var ios = typeof cap.getPlatform === 'function' && cap.getPlatform() === 'ios';
    var appleNatif = ios && dispo('SignInWithApple') && P.SignInWithApple;
    if (ios && !appleNatif) return;

    var erreur = document.querySelector('[data-connexion-erreur]');
    var montrer = function (texte) {
        if (!erreur) return;
        erreur.textContent = texte;
        erreur.hidden = false;
    };

    var hasard = function (n) {
        var t = new Uint8Array(n);
        crypto.getRandomValues(t);
        return Array.prototype.map.call(t, function (o) { return ('0' + o.toString(16)).slice(-2); }).join('');
    };
    var empreinte = function (texte) {
        return crypto.subtle.digest('SHA-256', new TextEncoder().encode(texte)).then(function (h) {
            return Array.prototype.map.call(new Uint8Array(h), function (o) { return ('0' + o.toString(16)).slice(-2); }).join('');
        });
    };

    function parNavigateur(lien) {
        var secret = hasard(32);
        // Le secret reste dans l'appli : il sera demandé au retour (voir ConnexionAppli).
        try { localStorage.setItem('swp-connexion-v', JSON.stringify({ v: secret, t: Date.now() })); } catch (e) { /* rien */ }
        return empreinte(secret).then(function (h) {
            var url = new URL(lien, window.location.origin);
            url.searchParams.set('appli', h);
            // iPhone (appli ≥ 1.1.1) : fenêtre de connexion d'Apple, qui partage
            // les sessions de Safari → « Continuer en tant que … » sans ressaisir
            // son mot de passe Google / Facebook. Le retour swapiles:// est
            // rendu ici au lieu de passer par appUrlOpen.
            if (ios && dispo('ConnexionWeb') && P.ConnexionWeb) {
                return P.ConnexionWeb.ouvrir({ url: url.toString(), schema: 'swapiles' }).then(function (r) {
                    if (!r || !r.url) return; // fenêtre fermée par le membre
                    if (typeof window.swpOuvrirLienAppli === 'function') window.swpOuvrirLienAppli(r.url);
                });
            }
            return P.Browser.open({ url: url.toString(), presentationStyle: 'popover' });
        });
    }

    function appleIntegre() {
        var nonce = hasard(16);
        var jeton = document.querySelector('meta[name="csrf-token"]');
        return P.SignInWithApple.authorize({
            clientId: 'com.swapiles.app',
            redirectURI: 'https://swapiles.com/auth/apple/retour',
            scopes: 'email name',
            state: hasard(8),
            nonce: nonce,
        }).then(function (r) {
            var x = (r && r.response) || {};
            var nom = [x.givenName, x.familyName].filter(Boolean).join(' ');
            return fetch(script.getAttribute('data-natif'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': jeton ? jeton.content : '',
                },
                body: JSON.stringify({ identityToken: x.identityToken, nonce: nonce, nom: nom }),
            });
        }).then(function (res) {
            return res.json().then(function (d) {
                if (d && d.redirection) { window.location.href = d.redirection; return; }
                montrer((d && d.erreur) || 'La connexion avec Apple n’a pas abouti. Réessaie.');
            });
        }, function (e) {
            // Fenêtre Apple fermée par le membre : rien à dire.
            var msg = String((e && (e.code || e.message)) || '');
            if (msg.indexOf('1001') === -1 && msg.toLowerCase().indexOf('cancel') === -1) {
                montrer('La connexion avec Apple n’a pas abouti. Réessaie.');
            }
        });
    }

    document.querySelectorAll('[data-connexion-cachee]').forEach(function (el) {
        el.hidden = false;
        var fournisseur = el.getAttribute('data-connexion');
        if (!fournisseur) return;
        el.addEventListener('click', function (e) {
            e.preventDefault();
            if (erreur) erreur.hidden = true;
            if (typeof window.swpVibrer === 'function') window.swpVibrer('LIGHT');
            var envoi = fournisseur === 'apple' && appleNatif ? appleIntegre() : parNavigateur(el.href);
            Promise.resolve(envoi).catch(function () {
                montrer('Impossible d’ouvrir la connexion. Réessaie.');
            });
        });
    });
})();
