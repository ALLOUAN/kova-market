/*
 * KOVA MARKET back-office: new-order alerts.
 *  - Open back-office: every 15 s, the orders that came in → a sound, a window "Nouvelle commande" (Filament) and
 *    "(1) 🛒" in the tab title. Each order is announced once, whatever the number of open tabs.
 *  - This device: notifications on the phone or computer even when the back-office is closed (Web Push), turned
 *    on or off from the user menu, with a test.
 * Settings come from window.kovaAlerts (resources/views/filament/push/config.blade.php).
 */
(() => {
    const config = window.kovaAlerts;
    if (!config || window.kovaAlertsStarted) return;
    window.kovaAlertsStarted = true;

    const STORE = 'kova.alerts.lastOrder';
    const headers = { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': config.csrf };
    const read = () => { try { return Number(localStorage.getItem(STORE) || 0); } catch (e) { return 0; } };
    const write = (id) => { try { localStorage.setItem(STORE, String(id)); } catch (e) {} };

    /* ---------- Sound: browsers allow it once the page has been clicked or typed in. ---------- */
    let audio = null;
    const unlock = () => {
        try {
            audio = audio || new (window.AudioContext || window.webkitAudioContext)();
            if (audio.state === 'suspended') audio.resume();
        } catch (e) {}
    };
    ['pointerdown', 'keydown'].forEach((type) => document.addEventListener(type, unlock, { passive: true }));

    const chime = () => {
        if (!audio || audio.state !== 'running') return;
        const now = audio.currentTime;
        [[880, 0], [1175, 0.16], [1568, 0.32]].forEach(([frequency, start]) => {
            const oscillator = audio.createOscillator();
            const gain = audio.createGain();
            oscillator.type = 'sine';
            oscillator.frequency.value = frequency;
            gain.gain.setValueAtTime(0.0001, now + start);
            gain.gain.exponentialRampToValueAtTime(0.35, now + start + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, now + start + 0.5);
            oscillator.connect(gain).connect(audio.destination);
            oscillator.start(now + start);
            oscillator.stop(now + start + 0.55);
        });
    };

    /* ---------- Tab title: "(2) 🛒 …" until the page is looked at again. ---------- */
    const baseTitle = () => document.title.replace(/^\(\d+\) 🛒 /, '');
    let unseen = 0;
    const flagTitle = () => { document.title = unseen ? `(${unseen}) 🛒 ${baseTitle()}` : baseTitle(); };
    const seen = () => { if (!document.hidden) { unseen = 0; flagTitle(); } };
    document.addEventListener('visibilitychange', seen);
    window.addEventListener('focus', seen);

    const announce = (order) => {
        if (window.FilamentNotification) {
            const open = new window.FilamentNotificationAction('open').label('Ouvrir la commande').url(order.url).button();
            new window.FilamentNotification()
                .title(order.title)
                .body(order.body)
                .icon('heroicon-o-shopping-cart')
                .iconColor('success')
                .actions([open])
                .seconds(20)
                .send();
        }
        unseen += 1;
        if (document.hidden || !document.hasFocus()) flagTitle();
    };

    /* ---------- Polling ---------- */
    if (config.ordersUrl) {
        write(Math.max(read(), config.latestOrder));

        const check = async () => {
            if (!navigator.onLine) return;
            const after = read();
            try {
                const response = await fetch(`${config.ordersUrl}?apres=${after}`, { headers, credentials: 'same-origin', cache: 'no-store' });
                if (!response.ok) return;
                const data = await response.json();
                // Another tab may have announced them meanwhile.
                if (read() !== after || data.latest <= after) return;
                write(data.latest);
                const fresh = data.orders.filter((order) => order.id > after).reverse();
                if (!fresh.length) return;
                fresh.forEach(announce);
                chime();
            } catch (e) {}
        };

        setInterval(check, 15000);
        document.addEventListener('visibilitychange', () => { if (!document.hidden) check(); });
    }

    /* ---------- This device's notifications (Web Push) ---------- */
    const pushSupported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
    const isIos = /iphone|ipad|ipod/i.test(navigator.userAgent);
    const standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;

    const keyBytes = (base64) => {
        const padded = (base64 + '='.repeat((4 - (base64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
        return Uint8Array.from(atob(padded), (c) => c.charCodeAt(0));
    };

    // The worker's scope is the folder of its address (/admin/), which the dashboard itself (/admin, no slash) is
    // outside of: navigator.serviceWorker.ready would then never resolve there. Its registration is used instead.
    const scope = config.serviceWorker.replace(/[^/]*$/, '');
    const registration = async () => navigator.serviceWorker.register(config.serviceWorker, { scope });
    const currentSubscription = async () => {
        const existing = await navigator.serviceWorker.getRegistration(scope);
        return existing ? existing.pushManager.getSubscription() : null;
    };

    /** A step that fails explains itself to the user (PushError), and never waits forever. */
    class PushError extends Error {}
    const within = (promise, seconds, message) => Promise.race([
        promise,
        new Promise((resolve, reject) => setTimeout(() => reject(new PushError(message)), seconds * 1000)),
    ]);

    /** The registration's worker, once active (installing → activated). */
    const activeWorker = (reg) => new Promise((resolve, reject) => {
        if (reg.active) return resolve(reg);
        const worker = reg.installing || reg.waiting;
        if (!worker) return reject(new PushError('Le service de notifications n’a pas pu démarrer. Rechargez la page et réessayez.'));
        worker.addEventListener('statechange', () => {
            if (worker.state === 'activated') resolve(reg);
            if (worker.state === 'redundant') reject(new PushError('Le service de notifications n’a pas pu démarrer. Rechargez la page et réessayez.'));
        });
    });

    /** A toast of the back-office (Filament), on top of the message in the menu. */
    const toast = (ok, title, body) => {
        try {
            const notification = new window.FilamentNotification().title(title).seconds(ok ? 6 : 12);
            if (body) notification.body(body);
            (ok ? notification.success() : notification.danger()).send();
        } catch (e) {
            // No toast: the message in the menu stays.
        }
    };

    const render = async (message) => {
        const boxes = document.querySelectorAll('[data-kova-push]');
        if (!boxes.length) return;

        let state = 'off';
        let text = 'Recevez chaque nouvelle commande sur cet appareil, même back-office fermé.';
        if (!config.vapidKey) { state = 'unavailable'; text = 'À activer sur le serveur : php artisan push:vapid'; }
        // Browsers only offer notifications on https:// (or localhost): an http:// address hides them altogether.
        else if (!window.isSecureContext) { state = 'unavailable'; text = 'Disponible uniquement sur une adresse sécurisée (https://) : sur le site en ligne, ou en local sur http://127.0.0.1:8000.'; }
        else if (!pushSupported) { state = 'unavailable'; text = isIos && !standalone ? 'Sur iPhone : Partager › « Sur l’écran d’accueil », puis ouvrez KOVA Admin depuis l’icône.' : 'Ce navigateur ne reçoit pas les notifications.'; }
        else if (Notification.permission === 'denied') { state = 'blocked'; text = 'Bloquées dans le navigateur : autorisez les notifications pour ce site dans ses réglages.'; }
        else {
            try { if (await currentSubscription()) { state = 'on'; text = 'Activées sur cet appareil.'; } } catch (e) {}
        }

        boxes.forEach((box) => {
            box.dataset.state = state;
            box.querySelector('[data-kova-push-text]').textContent = message || text;
            const toggle = box.querySelector('[data-kova-push-toggle]');
            toggle.hidden = state === 'unavailable' || state === 'blocked';
            toggle.disabled = false;
            toggle.removeAttribute('aria-busy');
            toggle.textContent = state === 'on' ? 'Désactiver' : 'Activer';
            box.querySelector('[data-kova-push-test]').hidden = state !== 'on';
            // "Activé" next to the title once on.
            box.querySelector('.kum-push__title').dataset.on = state === 'on' ? 'Activé' : '';
        });
    };

    /** The server's answer, explained when it refuses. */
    const send = async (url, options) => {
        const response = await within(
            fetch(url, { headers, credentials: 'same-origin', ...options }),
            20,
            'Le serveur ne répond pas. Vérifiez votre connexion internet et réessayez.',
        );
        if (response.status === 419 || response.status === 401) throw new PushError('Votre session a expiré : rechargez la page, puis réessayez.');
        if (response.status === 403) throw new PushError('Votre compte n’a pas le droit de recevoir les alertes de commandes.');
        if (!response.ok) throw new PushError(`Le serveur a refusé l’enregistrement de cet appareil (erreur ${response.status}). Réessayez dans un instant.`);
        return response;
    };

    const turnOn = async () => {
        const permission = await within(
            Notification.requestPermission(),
            60,
            'Pas de réponse à la demande d’autorisation. Réessayez et choisissez « Autoriser ».',
        );
        if (permission === 'denied') {
            throw new PushError('Notifications refusées : autorisez-les pour ce site dans les réglages du navigateur (icône à gauche de l’adresse › Autorisations).');
        }
        if (permission !== 'granted') throw new PushError('Autorisation non donnée : touchez « Activer » puis « Autoriser ».');

        let reg;
        try {
            reg = await within(registration(), 20, 'Le service de notifications ne se charge pas. Rechargez la page et réessayez.');
            await within(activeWorker(reg), 20, 'Le service de notifications ne démarre pas. Rechargez la page et réessayez.');
        } catch (e) {
            throw e instanceof PushError ? e : new PushError('Le service de notifications n’a pas pu être installé sur cet appareil. Rechargez la page et réessayez.');
        }

        let subscription;
        try {
            subscription = await reg.pushManager.getSubscription() || await within(
                reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(config.vapidKey) }),
                30,
                'Le service d’envoi du navigateur ne répond pas. Vérifiez votre connexion et réessayez.',
            );
        } catch (e) {
            if (e instanceof PushError) throw e;
            // Typically a browser without the push service (some Android browsers, private mode).
            throw new PushError('Ce navigateur refuse l’abonnement aux notifications. Essayez avec Google Chrome, hors navigation privée.');
        }

        await send(config.subscribeUrl, { method: 'POST', body: JSON.stringify(subscription.toJSON()) });
        await render('Activées : vous recevrez chaque nouvelle commande sur cet appareil.');
        toast(true, 'Notifications activées', 'Chaque nouvelle commande arrivera sur cet appareil, même back-office fermé.');
    };

    const turnOff = async () => {
        const subscription = await currentSubscription();
        if (subscription) {
            await send(config.subscribeUrl, { method: 'DELETE', body: JSON.stringify({ endpoint: subscription.endpoint }) });
            await subscription.unsubscribe();
        }
        await render('Désactivées sur cet appareil.');
        toast(true, 'Notifications désactivées sur cet appareil');
    };

    document.addEventListener('click', async (event) => {
        const toggle = event.target.closest('[data-kova-push-toggle]');
        const test = event.target.closest('[data-kova-push-test]');
        if (!toggle && !test) return;
        event.preventDefault();
        event.stopPropagation();
        const button = toggle || test;
        if (button.disabled) return;
        const label = button.textContent;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        try {
            if (toggle) {
                const on = toggle.closest('[data-kova-push]').dataset.state === 'on';
                toggle.textContent = on ? 'Désactivation…' : 'Activation…';
                on ? await turnOff() : await turnOn();
            } else {
                test.textContent = 'Envoi…';
                const data = await (await send(config.testUrl, { method: 'POST' })).json();
                const message = data.devices ? `Test envoyé à ${data.devices} appareil${data.devices > 1 ? 's' : ''}.` : 'Aucun appareil enregistré : désactivez puis réactivez.';
                await render(message);
                toast(Boolean(data.devices), data.devices ? 'Notification de test envoyée' : 'Le test n’a pu être envoyé', message);
            }
        } catch (e) {
            const message = e instanceof PushError ? e.message : 'Une erreur inattendue est survenue. Rechargez la page et réessayez.';
            await render(message);
            toast(false, toggle ? 'Activation impossible' : 'Test impossible', message);
            console.error('[KOVA notifications]', e);
        } finally {
            button.disabled = false;
            button.removeAttribute('aria-busy');
            if (button.textContent.endsWith('…')) button.textContent = label;
        }
    }, true);

    if (config.canPush) {
        render();
        document.addEventListener('click', (event) => { if (event.target.closest('.fi-user-menu-trigger')) render(); });
    }
})();
