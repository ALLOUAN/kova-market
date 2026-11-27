import { expect, test } from '@playwright/test';
import { adminLogin, buyNow, firstReachable, press, revealLazyWidget, serverValue, tick } from './support.js';

/**
 * Real-browser journeys of the features of November 2026, from the shop to the back-office: bundles, "Acheter
 * maintenant", the cart and its empty-cart window, the order summary, the receipt and its check page, the order alert
 * of the open back-office, the recycle bin, the user menu and the home; then the phone layout of the main pages.
 */

const inStock = () => serverValue("App\\Models\\Product::where('is_bundle', false)->where('is_active', true)->whereHas('variants', fn ($q) => $q->where('stock', '>', 5))->has('variants', '=', 1)->whereNotIn('id', App\\Models\\BundleOfferItem::query()->select('product_id'))->orderBy('id')->limit(2)->pluck('slug')->implode(',')").split(',');

async function placeCashOrder(page) {
    const commune = page.locator('#commune_id');
    await commune.selectOption(await commune.locator('option:not([value=""])').first().getAttribute('value'));
    await page.locator('#customer_name').fill('Awa Koné');
    await page.locator('#phone').fill('07 01 02 03 04');
    await page.locator('#district').fill('Riviera 2');
    // Payment on delivery (online payment is ticked by default).
    await tick(page, '#payment-paiement_livraison');
    await tick(page, '#terms');
    await page.getByRole('button', { name: 'Valider ma commande' }).click();
    await expect(page).toHaveURL(/\/commande\/KM-\d{6}-\d{4}\/merci$/);

    return page.url().match(/KM-\d{6}-\d{4}/)[0];
}

test('un bundle choisi sur la fiche produit arrive groupé au panier, puis dans le récapitulatif de commande', async ({ page }) => {
    const slug = serverValue("App\\Models\\BundleOffer::where('is_active', true)->with('items.product')->first()->items->first()->product->slug");
    await page.goto(`/produit/${slug}`);

    // The choice "produit seul" / bundle, and the "Payez en ligne" band under the buy buttons.
    const choice = page.locator('[data-bundle-choice]');
    await expect(choice).toBeVisible();
    await expect(page.locator('.kova-pay-perks--info')).toBeVisible();
    await expect(page.getByText('Paiement en ligne : après « Valider ma commande »')).toBeVisible();

    await choice.locator('.kbd__option--bundle').first().click();
    await expect(page.locator('[data-quantity]')).toBeHidden();
    await press(page, page.getByRole('button', { name: 'Acheter maintenant' }));

    // A product with offers: the cart first, with no window over it, then « Commander ».
    await expect(page).toHaveURL(/\/panier$/);
    await expect(page.locator('.modal.show')).toHaveCount(0);
    await expect(page.locator('.kova-cart__tag').first()).toContainText('Bundle');
    await press(page, page.locator('.kova-summary a.kova-summary__submit'));
    await expect(page).toHaveURL(/\/commande$/);
    const summary = page.locator('.kova-summary');
    await expect(summary.getByRole('heading', { name: 'Votre commande' })).toBeVisible();
    await expect(summary.locator('.kova-summary__tag').first()).toContainText('Bundle');
    await expect(page.getByText('Entrez votre numéro WhatsApp')).toBeVisible();
});

test('le panier : quantité au bouton +, suppression, puis fenêtre « Votre panier est vide ! » sur l’accueil', async ({ page }) => {
    const [first, second] = inStock();
    for (const slug of [first, second]) {
        await page.goto(`/produit/${slug}`);
        await Promise.all([
            page.waitForResponse((response) => response.url().includes('/panier/articles') && response.request().method() === 'POST'),
            page.getByRole('button', { name: 'Ajouter au panier' }).click(),
        ]);
    }

    await page.goto('/panier');
    const lines = page.locator('.kova-cart__line');
    await expect(lines).toHaveCount(2);

    // − / + update the line at once.
    await Promise.all([page.waitForNavigation(), press(page, lines.first().locator('[data-qty-step="1"]'))]);
    await expect(page.locator('.kova-cart__line').first().locator('input[name="quantity"]')).toHaveValue('2');

    // One removed: still on the cart.
    await Promise.all([page.waitForNavigation(), press(page, page.locator('.kova-cart__line').first().locator('.kova-cart__remove button'))]);
    await expect(page).toHaveURL(/\/panier$/);
    await expect(page.locator('.kova-cart__line')).toHaveCount(1);

    // The last one: the home page and its window, closed with Échap, gone after a reload.
    await Promise.all([page.waitForNavigation(), press(page, page.locator('.kova-cart__remove button'))]);
    await expect(page).toHaveURL(/\/$/);
    const window = page.locator('#kovaCartEmptiedModal');
    await expect(window).toBeVisible();
    await expect(window.getByRole('heading', { name: 'Votre panier est vide !' })).toBeVisible();
    await expect(window.getByRole('link', { name: 'Continuer mes achats' })).toHaveAttribute('href', /\/boutique$/);
    await page.keyboard.press('Escape');
    await expect(window).toBeHidden();
    await page.reload();
    await expect(page.locator('#kovaCartEmptiedModal')).toHaveCount(0);

    await page.goto('/panier');
    await expect(page.locator('.kova-cart-empty')).toContainText('Votre panier est vide.');
});

test('commande passée : reçu vérifiable par son code QR, et l’équipe prévenue dans le back-office ouvert', async ({ page, browser }) => {
    // The team member has the back-office open.
    // (Closed at the end: an open back-office keeps calling the test server.)
    const adminContext = await browser.newContext({ storageState: 'tests/e2e/consent-denied.json' });
    const admin = await adminContext.newPage();
    try {
    await adminLogin(admin);

    // Meanwhile a customer orders.
    await page.goto(`/produit/${inStock()[0]}`);
    await buyNow(page);
    const number = await placeCashOrder(page);

    // The receipt's check page: genuine with its code, refused with another.
    const url = serverValue(`app(App\\Services\\Orders\\OrderReceipt::class)->verificationUrl(App\\Models\\Order::where('number', '${number}')->firstOrFail())`);
    await page.goto(url);
    await expect(page.getByText('Reçu authentique')).toBeVisible();
    await expect(page.getByText(number)).toBeVisible();
    await expect(page.getByText('Awa K.')).toBeVisible();
    await expect(page.getByText('07 01 02 03 04')).toHaveCount(0);
    await page.goto(`/verifier-recu?numero=${number}&code=AAAAA-BBBBB`);
    await expect(page.getByText('Reçu non reconnu')).toBeVisible();

    // Within 15 seconds the open back-office announces it.
    await expect(admin.getByText(`Nouvelle commande ${number}`).first()).toBeVisible({ timeout: 40_000 });
    } finally {
        await adminContext.close();
    }
});

test('back-office : accueil, menu du compte, corbeille (suppression puis restauration)', async ({ page }) => {
    await adminLogin(page);

    // Home: the day at a glance, the figures, then the charts and tables as they come into view.
    await expect(page.locator('.kh-today')).toBeVisible();
    await expect(page.getByText('Chiffre d’affaires du jour')).toBeVisible();
    await revealLazyWidget(page, page.getByText('Commandes par statut'));
    await expect(page.locator('.fi-wi-chart canvas').first()).toBeVisible();
    await revealLazyWidget(page, page.getByText('Produits à réapprovisionner'));

    // User menu: who is signed in, the device notifications (no keys on this server).
    await page.locator('.fi-user-menu-trigger').click();
    await expect(page.locator('.kum-head')).toContainText('Super-admin');
    await expect(page.locator('[data-kova-push-text]').first()).toContainText('php artisan push:vapid');
    await expect(page.locator('.kum-group-shortcuts').first()).toBeVisible();
    await page.keyboard.press('Escape');

    // Recycle bin: a brand deleted from its list goes to the bin, and comes back from it.
    const brand = serverValue("App\\Models\\Brand::orderBy('name')->value('name')");
    await page.goto('/admin/brands');
    const row = page.locator('tr', { hasText: brand }).first();
    await row.locator('input[type="checkbox"]').check();
    await page.getByRole('button', { name: 'Actions sur la sélection' }).click();
    await page.getByRole('button', { name: 'Supprimer la sélection' }).click();
    await page.locator('.fi-modal-window').filter({ visible: true }).getByRole('button', { name: 'Supprimer', exact: true }).click();
    await expect(page.getByText(/marques supprimée/)).toBeVisible();

    await page.goto('/admin/corbeille?type=brands');
    const trashed = page.locator('tr', { hasText: brand }).first();
    await expect(trashed).toBeVisible();
    await expect(trashed).toContainText('Test');
    await trashed.getByRole('button', { name: 'Restaurer' }).click();
    await expect(page.getByText('Élément restauré')).toBeVisible();

    await page.goto('/admin/brands');
    await expect(page.locator('tr', { hasText: brand }).first()).toBeVisible();
});

test('sur téléphone, aucune page principale ne déborde sur le côté', async ({ browser }) => {
    const phoneContext = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, storageState: 'tests/e2e/consent-denied.json' });
    const phone = await phoneContext.newPage();
    try {
    const [slug] = inStock();

    await phone.goto(`/produit/${slug}`);
    await buyNow(phone, { touch: true });
    await expect(phone).toHaveURL(/\/commande$/);

    for (const path of ['/', '/boutique', `/produit/${slug}`, '/panier', '/commande', '/verifier-recu']) {
        await phone.goto(path);
        await phone.waitForLoadState('load');
        const overflow = await phone.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        expect(overflow, `${path} déborde de ${overflow}px`).toBeLessThanOrEqual(1);
    }
    } finally {
        await phoneContext.close();
    }
});

test('page de commande : le client change la quantité sans perdre ce qu’il a déjà saisi', async ({ page }) => {
    await page.goto(`/produit/${inStock()[0]}`);
    await buyNow(page);
    await page.locator('#customer_name').fill('Awa Koné');

    const summary = page.locator('[data-checkout-summary]');
    const value = summary.locator('.kova-stepper__value').first();
    const subtotal = Number(await summary.getAttribute('data-subtotal'));
    await expect(value).toHaveText('1');

    // +: the line and the totals follow, the page stays (the name typed is still there).
    await press(page, summary.locator('[data-checkout-qty]').nth(1));
    await expect(page.locator('[data-checkout-summary] .kova-stepper__value').first()).toHaveText('2');
    await expect(page.locator('[data-checkout-summary]')).toHaveAttribute('data-subtotal', String(subtotal * 2));
    await expect(page).toHaveURL(/\/commande$/);
    await expect(page.locator('#customer_name')).toHaveValue('Awa Koné');

    // −: back to one.
    await press(page, page.locator('[data-checkout-summary] [data-checkout-qty]').first());
    await expect(page.locator('[data-checkout-summary] .kova-stepper__value').first()).toHaveText('1');

    // The bin on the only article: the cart is empty, the home page says so.
    await press(page, page.locator('[data-checkout-summary] [data-checkout-remove]').first());
    await expect(page).toHaveURL(/\/$/);
    await expect(page.locator('#kovaCartEmptiedModal')).toBeVisible();
});

test('frais de livraison : payants ajoutés au total, gratuits affichés sans rien ajouter', async ({ page, browser }) => {
    const pick = (free) => serverValue(`App\\Models\\Product::where('is_bundle', false)->where('is_active', true)->where('free_shipping', ${free ? 'true' : 'false'})->whereHas('variants', fn ($q) => $q->where('stock', '>', 5))->has('variants', '=', 1)->whereNotIn('id', App\\Models\\BundleOfferItem::query()->select('product_id'))->orderBy('price')->value('slug')`);
    const amount = async (locator) => Number((await locator.textContent()).replace(/\D/g, ''));
    const chooseCommune = async (target) => {
        const commune = target.locator('#commune_id');
        await commune.selectOption(await commune.locator('option[data-fee]:not([data-fee="0"])').first().getAttribute('value'));
    };

    // Paid: the commune's fee shows and is added to the total.
    await page.goto(`/produit/${pick(false)}`);
    await buyNow(page);
    await expect(page.locator('[data-shipping]')).toHaveText('Choisissez votre commune');
    await chooseCommune(page);
    const summary = page.locator('[data-checkout-summary]');
    const fee = await amount(page.locator('[data-shipping]'));
    expect(fee).toBeGreaterThan(0);
    expect(await amount(page.locator('[data-total]'))).toBe(Number(await summary.getAttribute('data-subtotal')) + fee);

    // Free (product « Livraison gratuite »): said before and after the commune, nothing added.
    const context = await browser.newContext({ storageState: 'tests/e2e/consent-denied.json' });
    try {
        const other = await context.newPage();
        await other.goto(`/produit/${pick(true)}`);
        await buyNow(other);
        await expect(other.locator('[data-shipping]')).toContainText('Livraison gratuite');
        await expect(other.locator('[data-shipping-note]')).toContainText('Livraison gratuite sur ce produit');
        await chooseCommune(other);
        await expect(other.locator('[data-shipping]')).toContainText('Livraison gratuite');
        expect(await amount(other.locator('[data-total]'))).toBe(Number(await other.locator('[data-checkout-summary]').getAttribute('data-subtotal')));
    } finally {
        await context.close();
    }
});

test('accueil : chaque « Acheter » mène à la commande (produit simple) ou à la fiche (offre, promotion, variantes)', async ({ page }) => {
    await page.goto('/');

    // Every « Acheter » of the cards is one or the other.
    const kinds = await page.locator('.kova-card-buttons .kova-card-buy, .kova-card-cart .kova-card-cart-btn--buy').evaluateAll((buttons) => buttons.map((button) => (button.name === 'buy_now' ? 'commande' : (button.getAttribute('href') || '').includes('/produit/') ? 'fiche' : 'autre')));
    expect(kinds.length).toBeGreaterThan(0);
    expect(kinds.filter((kind) => kind === 'autre')).toEqual([]);

    // One a customer can see, clicked: where its kind says.
    const buy = await firstReachable(page, page.locator('.kova-card-buttons .kova-card-buy'));
    await expect(buy).toHaveText('Acheter');
    const direct = (await buy.getAttribute('name')) === 'buy_now';
    await press(page, buy);
    await page.waitForURL(direct ? /\/commande$/ : /\/produit\/[^/]+$/);
    await expect(page.locator('.modal.show')).toHaveCount(0);
});

test('livraison à l’intérieur : la ville s’ouvre, se propose, s’écrit proprement et arrive sur la commande', async ({ page }) => {
    const [slug] = inStock();
    await page.goto(`/produit/${slug}`);
    await buyNow(page);

    // An Abidjan commune: no town asked.
    const city = page.locator('#destination_city');
    await expect(city).toBeHidden();

    // "Intérieur": the shipment card opens, the cursor in the town, the address fields speak of a shipment.
    const commune = page.locator('#commune_id');
    await commune.selectOption(await commune.locator('option[data-interior]').first().getAttribute('value'));
    await expect(page.locator('[data-city-field]')).toBeVisible();
    await expect(city).toBeFocused();
    await expect(page.locator('[data-district-label]')).toContainText('Quartier ou localité');
    await expect(page.locator('[data-city-delay]')).toContainText('Délai indicatif');

    // Typed loosely, shown and written in its usual spelling.
    await city.fill('bouake');
    await expect(page.locator('[data-city-summary]')).toHaveText('Expédition vers Bouaké');
    // "Votre commande" shows where it goes, with the town.
    await expect(page.locator('[data-destination]')).toHaveText(/ · Bouaké$/);
    await page.locator('#customer_name').click();
    await expect(city).toHaveValue('Bouaké');
    await page.locator('[data-city-field]').screenshot({ path: 'test-results/livraison-interieur.png' });

    await page.locator('#customer_name').fill('Awa Koné');
    await page.locator('#phone').fill('07 01 02 03 04');
    await page.locator('#district').fill('Commerce');
    await tick(page, '#payment-paiement_livraison');
    await tick(page, '#terms');
    await page.getByRole('button', { name: 'Valider ma commande' }).click();
    await expect(page).toHaveURL(/\/commande\/KM-\d{6}-\d{4}\/merci$/);
    const number = page.url().match(/KM-\d{6}-\d{4}/)[0];
    expect(serverValue(`App\\Models\\Order::where('number', '${number}')->value('destination_city')`)).toBe('Bouaké');

    // Back to an Abidjan commune on a new order: the card closes.
    await page.goto(`/produit/${slug}`);
    await buyNow(page);
    await commune.selectOption(await commune.locator('option[data-interior]').first().getAttribute('value'));
    await commune.selectOption(await commune.locator('option[data-fee]:not([data-interior])').first().getAttribute('value'));
    await expect(page.locator('[data-city-field]')).toBeHidden();
    await expect(page.locator('[data-district-label]')).toHaveText(/^Quartier\*?$/);
});
