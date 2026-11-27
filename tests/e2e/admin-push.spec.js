import { devices, expect, test } from '@playwright/test';
import { adminLogin, serverValue } from './support.js';

/**
 * "Notifications sur cet appareil" in the back-office's user menu, on a phone, from the dashboard (/admin: outside
 * the /admin/ scope of the service worker, where the button used to hang). The browser's own push service (Google's)
 * does not exist here: only the subscription it would give is stood in for (PushManager.subscribe), and a VAPID key
 * is given to the page; the service worker, the permission, the server's record and the display are real.
 */
test.use({ ...devices['Pixel 5'] });

const VAPID = 'BEl62iUYgUivxIkv69yViEuiBIa-Ib9-SkvMeAtA3LFgDzkrxZJjSgSnfckjBJuBkr3qBUYIHBQFLXYp5Nksh8U';

async function standIn(page, permission) {
    await page.addInitScript(([key, answer]) => {
        Object.defineProperty(window, 'kovaAlerts', {
            configurable: true,
            get: () => undefined,
            set(value) {
                Object.defineProperty(window, 'kovaAlerts', { configurable: true, writable: true, value: { ...value, vapidKey: key } });
            },
        });
        // The browser's question "Autoriser les notifications ?", not asked yet, then answered.
        let permission = 'default';
        Object.defineProperty(Notification, 'permission', { configurable: true, get: () => permission });
        Notification.requestPermission = async () => { permission = answer; return answer; };
        let current = null;
        PushManager.prototype.getSubscription = async () => current;
        PushManager.prototype.subscribe = async () => {
            const endpoint = 'https://push.example.test/e2e-device';
            current = {
                endpoint,
                toJSON: () => ({ endpoint, keys: { p256dh: 'e2e-p256dh', auth: 'e2e-auth' } }),
                unsubscribe: async () => { current = null; return true; },
            };
            return current;
        };
    }, [VAPID, permission]);
}

const openMenu = async (page) => {
    await page.locator('.fi-user-menu-trigger').click();
    await expect(page.locator('[data-kova-push]').first()).toBeVisible();
};

test('mobile : « Activer » abonne cet appareil, affiche « Activé » et le confirme, puis se désactive', async ({ page }) => {
    await standIn(page, 'granted');
    await adminLogin(page);
    expect(new URL(page.url()).pathname).toBe('/admin');
    await openMenu(page);

    const box = page.locator('[data-kova-push]').first();
    const toggle = box.locator('[data-kova-push-toggle]');
    await expect(toggle).toHaveText('Activer');
    await toggle.click();

    await expect(page.getByText('Notifications activées')).toBeVisible({ timeout: 30_000 });
    await expect(box).toHaveAttribute('data-state', 'on');
    await expect(box.locator('.kum-push__title')).toHaveAttribute('data-on', 'Activé');
    await expect(box.locator('[data-kova-push-text]')).toContainText('Activées');
    await expect(toggle).toHaveText('Désactiver');
    await expect(toggle).toBeEnabled();
    await expect(box.locator('[data-kova-push-test]')).toBeVisible();
    expect(serverValue("App\\Models\\PushSubscription::where('endpoint', 'https://push.example.test/e2e-device')->count()")).toBe('1');

    await toggle.click();
    await expect(box.locator('[data-kova-push-text]')).toContainText('Désactivées');
    await expect(toggle).toHaveText('Activer');
    expect(serverValue("App\\Models\\PushSubscription::where('endpoint', 'https://push.example.test/e2e-device')->count()")).toBe('0');
});

test('mobile : notifications refusées, un message explique quoi faire et le bouton reste utilisable', async ({ page }) => {
    await standIn(page, 'denied');
    await adminLogin(page);
    await openMenu(page);

    const box = page.locator('[data-kova-push]').first();
    const toggle = box.locator('[data-kova-push-toggle]');
    await toggle.click();

    await expect(page.getByText('Activation impossible')).toBeVisible({ timeout: 15_000 });
    await expect(box.locator('[data-kova-push-text]')).toContainText('Notifications refusées');
    await expect(toggle).toHaveText('Activer');
    await expect(toggle).toBeEnabled();
});
