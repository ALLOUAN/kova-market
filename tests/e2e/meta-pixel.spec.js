import { expect, test } from '@playwright/test';
import { serverValue, tick } from './support.js';

/**
 * The Meta pixel's conversions in a real browser, for a visitor who accepted the cookies: InitiateCheckout when the
 * order form opens (once, not again on a reload), Purchase once the order is recorded (cash on delivery, and online
 * payment before leaving for CinetPay), with the order's id and amount, never twice. Meta's script is stopped, so the
 * calls stay in the pixel's queue (window.fbq.queue), read at each step.
 */
test.use({
    storageState: {
        cookies: [{ name: 'kova_consent', value: 'granted', domain: '127.0.0.1', path: '/', expires: -1, httpOnly: false, secure: false, sameSite: 'Lax' }],
        origins: [],
    },
});

test.beforeEach(async ({ page }) => {
    await page.route(/googletagmanager\.com|google-analytics\.com|facebook\.(com|net)|tiktok\.com/, (route) => route.abort());
});

/** The pixel's "track" calls of the current page: [event name, parameters, event id]. */
const tracked = (page) => page.evaluate(() => (window.fbq?.queue || [])
    .filter((call) => call[0] === 'track')
    .map((call) => [call[1], call[2] || {}, (call[3] || {}).eventID || null]));

const names = async (page) => (await tracked(page)).map((call) => call[0]);

async function toOrderForm(page) {
    await page.goto('/boutique');
    await page.goto(await page.getByRole('main').locator('.rbt-product-card .rbt-card-title a').first().getAttribute('href'));
    await Promise.all([
        page.waitForResponse((response) => response.url().endsWith('/panier/articles')),
        page.getByRole('button', { name: 'Ajouter au panier' }).click(),
    ]);
    await page.goto('/panier');
    expect(await names(page)).not.toContain('Purchase');

    await page.goto('/commande');
    await expect.poll(() => names(page)).toContain('InitiateCheckout');

    // A reload of the form: the same checkout, not reported again.
    await page.reload();
    await expect.poll(() => names(page)).toContain('PageView');
    expect(await names(page)).toEqual(['PageView']);

    await page.locator('#customer_name').fill('Awa Koné');
    await page.locator('#phone').fill('07 07 07 07 00');
    const commune = page.locator('#commune_id');
    await commune.selectOption(await commune.locator('option:not([value=""])').first().getAttribute('value'));
    await page.locator('#district').fill('Riviera 2');
}

test('paiement à la livraison : InitiateCheckout au formulaire, Purchase une fois la commande enregistrée, jamais deux fois', async ({ page }) => {
    await toOrderForm(page);
    await tick(page, '#payment-paiement_livraison');
    await tick(page, '#terms');
    await page.getByRole('button', { name: 'Valider ma commande' }).click();

    await expect(page).toHaveURL(/\/commande\/KM-\d{6}-\d{4}\/merci$/);
    const number = page.url().match(/KM-\d{6}-\d{4}/)[0];
    await expect.poll(() => names(page)).toContain('Purchase');

    const [, params, eventId] = (await tracked(page)).find((call) => call[0] === 'Purchase');
    const recorded = Number(serverValue(`App\\Models\\Order::where('number', '${number}')->value('total')`));
    expect(eventId).toBe(`purchase-${number}`);
    expect([params.value, params.currency, params.order_id]).toEqual([recorded, 'XOF', number]);
    expect(params.content_ids.length).toBeGreaterThan(0);

    // Back on the confirmation: no second purchase.
    await page.reload();
    await expect.poll(() => names(page)).toContain('PageView');
    expect(await names(page)).not.toContain('Purchase');
});

test('paiement en ligne : Purchase dès la commande enregistrée, avant de partir chez CinetPay', async ({ page }) => {
    await toOrderForm(page);
    await tick(page, '#payment-cinetpay');
    await tick(page, '#terms');
    await page.getByRole('button', { name: 'Valider ma commande' }).click();

    // The short page between the order and CinetPay: the pixel reports the purchase there.
    await page.waitForFunction(() => location.port !== '8124' && (window.fbq?.queue || []).some((call) => call[1] === 'Purchase'));
    const [, params, eventId] = (await tracked(page)).find((call) => call[0] === 'Purchase');
    const number = eventId.replace('purchase-', '');
    expect(number).toMatch(/^KM-\d{6}-\d{4}$/);
    expect(params.value).toBe(Number(serverValue(`App\\Models\\Order::where('number', '${number}')->value('total')`)));

    // Then on to CinetPay's page (the fake one); paid, back on the confirmation: no second purchase.
    await expect(page).toHaveURL(/127\.0\.0\.1:8124\/pay\//);
    await page.getByRole('button', { name: 'Payer' }).click();
    await expect(page).toHaveURL(/\/commande\/KM-\d{6}-\d{4}\/merci$/);
    await expect.poll(() => names(page)).toContain('PageView');
    expect(await names(page)).not.toContain('Purchase');
});
