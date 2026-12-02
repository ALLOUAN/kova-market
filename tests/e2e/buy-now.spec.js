import { expect, test } from '@playwright/test';
import { press, serverValue, tick } from './support.js';

/**
 * « Acheter maintenant » on the demo products of DemoBuyNowScenariosSeeder, as a customer goes through them: straight
 * to the order form whatever was chosen on the product page (an offer, a promotion, sizes, a pack or a bundle), with
 * this product alone, the cart left aside; the amounts then checked from the product page to the order recorded.
 *
 * The demo catalogue has an offer on every product (« Offre famille »): put aside during these journeys, so that the
 * plain products are plain, then put back.
 */
let pausedOffers = '';

test.beforeAll(() => {
    serverValue("Illuminate\\Support\\Facades\\Artisan::call('db:seed', ['--class' => 'Database\\\\Seeders\\\\DemoBuyNowScenariosSeeder', '--force' => true])");
    pausedOffers = serverValue("tap(App\\Models\\QuantityOffer::where('applies_to_all', true)->where('is_active', true)->pluck('id')->implode(','), fn () => App\\Models\\QuantityOffer::where('applies_to_all', true)->update(['is_active' => false]))");
});

test.afterAll(() => {
    if (pausedOffers) {
        serverValue(`App\\Models\\QuantityOffer::whereIn('id', [${pausedOffers}])->update(['is_active' => true])`);
    }
});

const amount = async (locator) => Number((await locator.first().textContent()).replace(/\D/g, ''));

async function buy(page) {
    await press(page, page.getByRole('button', { name: 'Acheter maintenant' }));
    await page.waitForURL(/\/(panier|commande)$/);
    await expect(page.locator('.modal.show')).toHaveCount(0);

    return new URL(page.url()).pathname.slice(1);
}


async function placeOrder(page) {
    const commune = page.locator('#commune_id');
    await commune.selectOption(await commune.locator('option[data-fee]:not([data-fee="0"])').first().getAttribute('value'));
    const total = await amount(page.locator('[data-total]'));
    await page.locator('#customer_name').fill('Awa Koné');
    await page.locator('#phone').fill('07 01 02 03 04');
    await page.locator('#district').fill('Riviera 2');
    // Payment on delivery (ticked by default; ticked again to be sure).
    await tick(page, '#payment-paiement_livraison');
    await tick(page, '#terms');
    await press(page, page.getByRole('button', { name: 'Valider ma commande' }));
    await page.waitForURL(/\/commande\/KM-\d{6}-\d{4}\/merci$/);
    const number = page.url().match(/KM-\d{6}-\d{4}/)[0];
    const recorded = Number(serverValue(`App\\Models\\Order::where('number', '${number}')->value('total')`));

    return { total, recorded };
}

test('produit simple : « Acheter maintenant » mène directement à la commande, montant identique à l’enregistrement', async ({ page }) => {
    await page.goto('/produit/demo-achat-produit-simple');
    expect(await buy(page)).toBe('commande');

    // 10 000 + the commune's fee: shown on the order form, recorded the same.
    const fee = Number(serverValue("App\\Models\\DeliveryZone::whereHas('communes')->where('fee', '>', 0)->orderBy('position')->value('fee')"));
    const { total, recorded } = await placeOrder(page);
    expect(total).toBe(recorded);
    expect(recorded).toBeGreaterThan(10000);
    expect(fee).toBeGreaterThan(0);
});

test('livraison gratuite : directement à la commande, « Livraison gratuite » et rien d’ajouté', async ({ page }) => {
    await page.goto('/produit/demo-achat-livraison-gratuite');
    expect(await buy(page)).toBe('commande');
    await expect(page.locator('[data-shipping]')).toContainText('Livraison gratuite');

    const { total, recorded } = await placeOrder(page);
    expect([total, recorded]).toEqual([12000, 12000]);
});

test('produit en promotion : directement à la commande, au prix réduit', async ({ page }) => {
    await page.goto('/produit/demo-achat-en-promotion');
    await expect(page.locator('[data-compare]')).toBeVisible();
    expect(await buy(page)).toBe('commande');
    await expect(page.locator('[data-checkout-summary]')).toHaveAttribute('data-subtotal', '8000');

    const { total, recorded } = await placeOrder(page);
    expect(total).toBe(recorded);
});

test('produit à tailles : directement à la commande, avec la taille choisie', async ({ page }) => {
    await page.goto('/produit/demo-achat-t-shirt-tailles');
    await page.locator('label', { hasText: /^\s*M\s*$/ }).first().click();
    expect(await buy(page)).toBe('commande');
    // The size chosen on the product page, on the order form's line.
    await expect(page.locator('.kova-summary__line')).toHaveCount(1);
    await expect(page.locator('.kova-summary__meta').first()).toContainText('M');
});

test('pack : directement à la commande, une seule ligne', async ({ page }) => {
    await page.goto('/produit/demo-achat-pack-duo');
    expect(await buy(page)).toBe('commande');
    await expect(page.locator('.kova-summary__line')).toHaveCount(1);
});

test('offre de quantité : 3 articles choisis = 27 000 (réduction sur le total), directement à la commande enregistrée', async ({ page }) => {
    await page.goto('/produit/demo-achat-offre-quantite');
    // The tiers as worked out, the discount taken once off the total: 2 → 20 000 − 2 000 = 18 000,
    // 3 → 30 000 − 3 000 = 27 000.
    await expect(page.locator('[data-offer-total]').nth(0)).toHaveText(/10\s000\sFCFA/);
    await expect(page.locator('[data-offer-total]').nth(1)).toHaveText(/18\s000\sFCFA/);
    await expect(page.locator('[data-offer-total]').nth(2)).toHaveText(/27\s000\sFCFA/);
    await expect(page.locator('[data-offer-saving]').nth(0)).toHaveText(/Réduction totale : −2\s000\sFCFA/);
    await page.locator('label.kova-offer__choice').nth(2).click();

    expect(await buy(page)).toBe('commande');
    await expect(page.locator('[data-checkout-summary]')).toHaveAttribute('data-subtotal', '27000');
    const { total, recorded } = await placeOrder(page);
    expect(total).toBe(recorded);
    expect(recorded).toBeGreaterThanOrEqual(27000);
});

test('bundle choisi : directement à la commande, au prix du bundle', async ({ page }) => {
    await page.goto('/produit/demo-achat-bundle-casque');
    await page.locator('.kbd__option--bundle').first().click();
    expect(await buy(page)).toBe('commande');

    // Headset 15 000 + case 5 000 = 20 000, −20 % = 16 000.
    await expect(page.locator('.kova-summary__tag').first()).toContainText('Bundle');
    await expect(page.locator('[data-checkout-summary]')).toHaveAttribute('data-subtotal', '16000');
});

test('panier mis de côté : « Acheter maintenant » ne commande que ce produit, le panier reste intact', async ({ page }) => {
    // A product put in the cart first (« Ajouter au panier »)…
    await page.goto('/produit/demo-achat-livraison-gratuite');
    await Promise.all([page.waitForResponse((response) => response.url().endsWith('/panier/articles')), press(page, page.getByRole('button', { name: 'Ajouter au panier' }))]);
    await page.waitForLoadState('networkidle');

    // …then another bought at once: the order form holds it alone.
    await page.goto('/produit/demo-achat-produit-simple');
    expect(await buy(page)).toBe('commande');
    await expect(page.locator('.kova-summary__line')).toHaveCount(1);
    await expect(page.locator('.kova-summary__name')).toHaveText(/produit simple/i);

    // Back to the store without ordering: both in the cart, nothing lost.
    await page.goto('/panier');
    await expect(page.locator('.kova-cart__line')).toHaveCount(2);
});

test('cartes : « Acheter » mène à la commande pour un produit simple, à la fiche sinon', async ({ page }) => {
    // Six pages opened in a row: more time than a single journey on a busy machine.
    test.setTimeout(150_000);
    const card = (name) => page.locator('.rbt-product-card', { hasText: name }).first().locator('.kova-card-buy, .kova-card-cart-btn--buy');

    // Plain: straight to the order form.
    await page.goto('/categorie/demo-parcours-achat');
    await press(page, card('Démo · Produit simple'));
    await page.waitForURL(/\/commande$/);

    // Offer, promotion, sizes, pack, bundle: the product page, to see it and choose.
    for (const [name, slug] of [
        ['Démo · En promotion', 'demo-achat-en-promotion'],
        ['Démo · Offre de quantité', 'demo-achat-offre-quantite'],
        ['Démo · T-shirt (tailles)', 'demo-achat-t-shirt-tailles'],
        ['Démo · Pack duo (A + B)', 'demo-achat-pack-duo'],
        ['Démo · Casque (en bundle)', 'demo-achat-bundle-casque'],
    ]) {
        await page.goto('/categorie/demo-parcours-achat');
        await press(page, card(name));
        await page.waitForURL(new RegExp(`/produit/${slug}$`));
    }
});

test('produit à tailles : la fiche depuis sa carte, la taille choisie ; ajoutée au panier, modifiable', async ({ page }) => {
    await page.goto('/categorie/demo-parcours-achat');
    await press(page, page.locator('.rbt-product-card', { hasText: 'Démo · T-shirt (tailles)' }).first().locator('.kova-card-buy, .kova-card-cart-btn--buy'));
    await page.waitForURL(/\/produit\/demo-achat-t-shirt-tailles$/);

    // The size chosen on the product page, then « Acheter maintenant » → the order form, with it.
    await page.locator('label', { hasText: /^\s*S\s*$/ }).first().click();
    expect(await buy(page)).toBe('commande');
    await expect(page.locator('.kova-summary__meta').first()).toContainText('S');

    // « Ajouter au panier » instead: the cart, where the size can still be changed on the line.
    await page.goBack();
    await page.locator('label', { hasText: /^\s*S\s*$/ }).first().click();
    await Promise.all([page.waitForResponse((response) => response.url().endsWith('/panier/articles')), press(page, page.getByRole('button', { name: 'Ajouter au panier' }))]);
    await page.waitForLoadState('networkidle');
    // The express purchase left unfinished joined the cart too: the same size, one line.
    await page.goto('/panier');
    await expect(page.locator('.kova-cart__line')).toHaveCount(1);

    // The size can still be changed on the cart line: the page comes back with it.
    const select = page.locator('[data-cart-option]').first();
    await expect(select).toBeVisible();
    const large = await select.locator('option').evaluateAll((options) => options.find((option) => option.textContent.trim().startsWith('L ·')).value);
    await Promise.all([page.waitForNavigation(), select.selectOption(large)]);
    await expect(page.locator('[data-cart-option]').first().locator('option:checked')).toHaveText(/^\s*L ·/);
    await expect(page.locator('.kova-cart__line')).toHaveCount(1);
});
