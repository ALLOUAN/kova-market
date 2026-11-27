{{-- Back-office service worker (App\Http\Controllers\Admin\OrderAlertController::serviceWorker), scope /admin/.
     A push carries nothing: it asks the site what is new (the latest order) and shows it; a tap opens the order. --}}
/* KOVA MARKET · notifications du back-office */
const LATEST = @json(route('admin.alerts.latest', absolute: false));
const ICON = @json(asset('assets/images/courier/icon-192.png'));
const BADGE = @json(asset('assets/images/logo/kova-favicon.png'));

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
    event.waitUntil((async () => {
        let order = null;
        try {
            const response = await fetch(LATEST, { credentials: 'include', headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (response.ok) order = await response.json();
        } catch (error) {}

        const title = order ? order.title : '🛒 Nouvelle commande sur KOVA MARKET';
        await self.registration.showNotification(title, {
            body: order ? order.body : 'Ouvrez le back-office pour la traiter.',
            icon: ICON,
            badge: BADGE,
            tag: order ? 'commande-' + order.number : 'commande',
            renotify: true,
            requireInteraction: true,
            vibrate: [200, 100, 200, 100, 300],
            data: { url: order ? order.url : '/admin/orders?tab=to_handle' },
        });
    })());
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL(event.notification.data?.url || '/admin', self.location.origin).href;
    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const open = windows.find((client) => client.url.includes('/admin'));
        if (open) {
            await open.focus();
            return open.navigate ? open.navigate(url) : null;
        }
        return self.clients.openWindow(url);
    })());
});
