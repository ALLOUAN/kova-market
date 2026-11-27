import { execFileSync } from 'node:child_process';
import crypto from 'node:crypto';
import { expect } from '@playwright/test';
import environment from './environment.js';

/**
 * A value read from the application under test (its own database): the PHP expression is echoed between markers,
 * so that tinker's own output is left out.
 */
export function serverValue(expression) {
    const output = execFileSync(process.env.PHP_BIN || 'php', ['artisan', 'tinker', '--execute', `echo '[[' . (${expression}) . ']]';`], { env: environment, encoding: 'utf8' });

    return output.match(/\[\[([\s\S]*?)\]\]/)?.[1] ?? '';
}

/** Authenticator secret of the seeded super-admin (tests/e2e/global-setup.js). */
export const ADMIN_TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

/**
 * The current 6-digit code of an authenticator app (RFC 6238: SHA-1, 30 s steps), as the phone would show it.
 */
export function totp(secret, now = Date.now()) {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    const bits = [...secret.replace(/=+$/, '')].map((c) => alphabet.indexOf(c).toString(2).padStart(5, '0')).join('');
    const key = Buffer.from(bits.match(/.{8}/g).map((byte) => parseInt(byte, 2)));

    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(now / 30000)));

    const hmac = crypto.createHmac('sha1', key).update(counter).digest();
    const offset = hmac[hmac.length - 1] & 0xf;

    return String((hmac.readUInt32BE(offset) & 0x7fffffff) % 1_000_000).padStart(6, '0');
}

/** The last 30-second step whose code signed in (one run, one worker: shared by every journey). */
let lastTotpStep = 0;

/**
 * Signs the seeded super-admin in (password, then the authenticator code) and waits for the back-office home.
 */
export async function adminLogin(page) {
    await page.goto('/admin/login');
    await page.getByRole('textbox', { name: /Adresse e-mail/ }).fill('admin-kovamarket@kova-market.com');
    await page.getByRole('textbox', { name: /Mot de passe/ }).fill('password');
    await page.getByRole('button', { name: 'Connexion' }).click();
    const code = page.getByRole('textbox').first();
    await code.waitFor();
    // A code is accepted once (replay protection): wait for a 30-second step no journey used yet.
    while (Math.floor(Date.now() / 30000) <= lastTotpStep) {
        await page.waitForTimeout(1000);
    }
    lastTotpStep = Math.floor(Date.now() / 30000);
    await code.fill(totp(ADMIN_TOTP_SECRET));
    await page.getByRole('button', { name: 'Confirmer la connexion' }).click();
    await page.waitForURL((url) => !url.pathname.endsWith('/login') && !url.pathname.includes('two-factor'), { timeout: 30_000 });
    // A browser that was a customer’s just before goes back to the page it last asked for: the back-office is opened.
    if (!new URL(page.url()).pathname.startsWith('/admin')) {
        await page.goto('/admin');
    }
    await page.getByRole('heading', { name: 'À faire maintenant' }).waitFor({ timeout: 30_000 });
}

/**
 * Scrolls down, as a user would, until a block loaded on view (Filament lazy widget) shows.
 */
export async function revealLazyWidget(page, locator, attempts = 20) {
    for (let i = 0; i < attempts && !(await locator.isVisible()); i++) {
        await page.mouse.wheel(0, 600);
        await page.waitForTimeout(800);
    }
    await locator.scrollIntoViewIfNeeded();
    await locator.waitFor({ state: 'visible', timeout: 10_000 });
}

/**
 * Ticks a box or radio of the theme (its own drawing lies over the real input): brought to the middle of the screen
 * first, as a user scrolls to it, so that the sticky header does not lie over it.
 */
export async function tick(page, selector) {
    const input = page.locator(selector);
    await input.evaluate((element) => element.scrollIntoView({ block: 'center', behavior: 'instant' }));
    if (await input.isChecked()) return;
    // Where a customer clicks: the drawn box, at the left of its label (again if the page was still settling).
    const label = page.locator(`label[for="${selector.slice(1)}"]`).first();
    for (let attempt = 0; attempt < 3 && !(await input.isChecked()); attempt++) {
        const box = await label.boundingBox();
        await page.mouse.click(box.x + 8, box.y + Math.min(box.height / 2, 12));
        await page.waitForTimeout(150);
    }
    await expect(input).toBeChecked();
}

/**
 * Clicks like a person: the element brought to the middle of the screen (clear of the sticky header and of the
 * phone toolbar), then a click at its centre.
 */
export async function press(page, locator, { touch = false } = {}) {
    // The page loaded and settled (pictures shift the layout while they arrive), as before a person’s click.
    await page.waitForLoadState('load');
    await locator.evaluate((element) => element.scrollIntoView({ block: 'center', behavior: 'instant' }));
    await page.waitForTimeout(400);
    // Nothing over it at that point (a short page cannot centre it: the sticky header may cover it), else scrolled.
    for (let attempt = 0; attempt < 4; attempt++) {
        const clear = await locator.evaluate((element) => {
            const box = element.getBoundingClientRect();
            const hit = document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2);
            return hit !== null && (element === hit || element.contains(hit));
        });
        if (clear) break;
        await page.evaluate(() => window.scrollBy({ top: -160, behavior: 'instant' }));
        await page.waitForTimeout(200);
    }
    const box = await locator.boundingBox();
    // On a phone, a finger taps.
    await (touch ? page.touchscreen.tap(box.x + box.width / 2, box.y + box.height / 2) : page.mouse.click(box.x + box.width / 2, box.y + box.height / 2));
}

/**
 * « Acheter maintenant » as a customer goes through it: a product at a single price leads straight to the order form;
 * a product with offers leads to the cart, where « Commander » leads on to the order form.
 */
export async function buyNow(page, { touch = false } = {}) {
    await press(page, page.getByRole('button', { name: 'Acheter maintenant' }), { touch });
    await page.waitForURL(/\/(panier|commande)$/);
    if (/\/panier$/.test(page.url())) {
        await press(page, page.locator('.kova-summary a.kova-summary__submit'), { touch });
        await page.waitForURL(/\/commande$/);
    }
}

/**
 * The first of these elements a customer can actually click: on screen once scrolled to, not in a carousel slide
 * out of view nor under another element.
 */
export async function firstReachable(page, locator) {
    const count = await locator.count();
    for (let i = 0; i < count; i++) {
        const candidate = locator.nth(i);
        await candidate.evaluate((element) => element.scrollIntoView({ block: 'center', behavior: 'instant' }));
        await page.waitForTimeout(200);
        const reachable = await candidate.evaluate((element) => {
            const box = element.getBoundingClientRect();
            const hit = document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2);
            return box.width > 0 && hit !== null && (hit === element || element.contains(hit));
        });
        if (reachable) return candidate;
    }
    throw new Error('Aucun élément cliquable trouvé.');
}
