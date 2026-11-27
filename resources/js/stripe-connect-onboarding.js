import { loadConnectAndInitialize } from '@stripe/connect-js';

const root = document.getElementById('stripe-onboarding');

if (root) {
    const publishableKey = root.dataset.pk;
    const sessionUrl = root.dataset.sessionUrl;
    const returnUrl = root.dataset.returnUrl;
    const csrf = root.dataset.csrf;

    const mount = document.getElementById('onboarding-mount');
    const loading = document.getElementById('onboarding-loading');

    const fallbackUrl = root.dataset.fallbackUrl;
    let affiche = false;

    // Jamais de chargement sans fin : en cas d'échec (ou si rien ne s'affiche
    // au bout de 20 s), on le dit et on propose la page sécurisée de Stripe.
    const showError = (message, raison) => {
        if (affiche) return;
        affiche = true;
        if (loading) loading.style.display = 'none';
        if (mount) {
            const boite = document.createElement('div');
            boite.setAttribute('role', 'alert');
            boite.style.cssText = 'border:1px solid #fde68a;background:#fffbeb;color:#92400e;border-radius:1rem;padding:1rem;font-weight:600;';
            const texte = document.createElement('p');
            texte.textContent = 'Le formulaire ne s’affiche pas' + (message ? ' (' + message + ')' : '') + '. Continuez sur la page sécurisée de Stripe :';
            boite.appendChild(texte);
            if (fallbackUrl) {
                const lien = document.createElement('a');
                lien.href = fallbackUrl;
                lien.textContent = 'Activer mon portefeuille sur Stripe →';
                lien.style.cssText = 'display:inline-block;margin-top:.75rem;background:#0d9488;color:#fff;border-radius:.9rem;padding:.7rem 1rem;font-weight:800;text-decoration:none;';
                boite.appendChild(lien);
            }
            mount.innerHTML = '';
            mount.appendChild(boite);
        }
        signaler(raison || message || 'delai');
    };

    // Raison de l'échec gardée côté serveur (diagnostic, sans donnée personnelle).
    function signaler(raison) {
        try {
            fetch(root.dataset.diagUrl, {
                method: 'POST',
                keepalive: true,
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                body: JSON.stringify({ raison: String(raison).slice(0, 200) }),
            }).catch(() => {});
        } catch (e) { /* rien */ }
    }

    // Le formulaire Stripe tourne mais n'aboutit pas : lien de secours visible
    // sous le formulaire, sans l'effacer.
    const proposerSecours = () => {
        if (affiche || !fallbackUrl || !mount) return;
        const aide = document.createElement('p');
        aide.style.cssText = 'margin-top:1rem;border-radius:1rem;background:#f0fdfa;padding:.85rem 1rem;font-size:.9rem;color:#134e4a;';
        aide.textContent = 'Ça charge sans fin ? ';
        const lien = document.createElement('a');
        lien.href = fallbackUrl;
        lien.textContent = 'Continuer sur la page sécurisée de Stripe →';
        lien.style.cssText = 'font-weight:800;color:#0f766e;text-decoration:underline;';
        aide.appendChild(lien);
        mount.parentNode.insertBefore(aide, mount.nextSibling);
    };

    const fetchClientSecret = async () => {
        const res = await fetch(sessionUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'Accept': 'application/json',
            },
        });

        if (!res.ok) {
            const data = await res.json().catch(() => ({}));
            showError(data.error || 'erreur serveur');
            throw new Error(data.error || 'Erreur serveur');
        }

        const { client_secret: clientSecret } = await res.json();
        return clientSecret;
    };

    // Ancienne version de l'appli (non reconnue par le serveur) : le formulaire
    // intégré ne peut pas ouvrir sa fenêtre Stripe. On propose la page Stripe.
    const cap = window.Capacitor;
    const dansAppli = cap && typeof cap.isNativePlatform === 'function' && cap.isNativePlatform();

    if (dansAppli) {
        showError('', 'appli (ancienne version)');
    } else try {
        const instance = loadConnectAndInitialize({
            publishableKey,
            fetchClientSecret,
            appearance: {
                overlays: 'dialog',
                variables: {
                    colorPrimary: '#0d9488',
                    borderRadius: '14px',
                    fontFamily: 'Instrument Sans, system-ui, sans-serif',
                },
            },
        });

        const onboarding = instance.create('account-onboarding');

        let pret = false;
        if (typeof onboarding.setOnLoaderStart === 'function') {
            onboarding.setOnLoaderStart(() => { pret = true; });
        }
        if (typeof onboarding.setOnLoadError === 'function') {
            onboarding.setOnLoadError((e) => {
                showError(e && e.error && e.error.message ? e.error.message : 'chargement impossible');
            });
        }
        setTimeout(() => { if (!pret) showError(''); else proposerSecours(); }, 15000);

        onboarding.setOnExit(() => {
            window.location.href = returnUrl;
        });

        if (loading) loading.style.display = 'none';
        mount.appendChild(onboarding);
    } catch (err) {
        showError(err && err.message ? err.message : '');
    }
}
