import { expect, test } from '@playwright/test';
import { buyNow, tick } from './support.js';

test('un visiteur achète un produit en paiement à la livraison, puis suit sa commande', async ({ page }) => {
    await page.goto('/boutique');
    // "Pertinence" lists the products in stock first.
    await page.goto(await page.getByRole('main').locator('.rbt-product-card .rbt-card-title a').first().getAttribute('href'));
    await expect(page).toHaveURL(/\/produit\//);

    // To the order form (through the cart when the product has offers), where the commune sets the delivery fee.
    await buyNow(page);
    await expect(page).toHaveURL(/\/commande$/);
    const commune = page.locator('#commune_id');
    await commune.selectOption(await commune.locator('option:not([value=""])').first().getAttribute("value"));

    await page.locator('#customer_name').fill('Awa Koné');
    await page.locator('#phone').fill('07 01 02 03 04');
    await page.locator('#district').fill('Riviera 2');
    // Payment on delivery is ticked by default: chosen here again to be sure.
    await tick(page, '#payment-paiement_livraison');
    // The theme draws its own box over the real checkbox, and its label holds links: tick the box itself.
    await tick(page, '#terms');
    await page.getByRole('button', { name: 'Valider ma commande' }).click();

    await expect(page).toHaveURL(/\/commande\/KM-\d{6}-\d{4}\/merci$/);
    const number = page.url().match(/KM-\d{6}-\d{4}/)[0];
    await expect(page.getByText(number).first()).toBeVisible();

    await page.goto('/suivi');
    await page.locator('#number').fill(number.toLowerCase());
    await page.locator('#phone').fill('+225 0701020304');
    await page.getByRole('button', { name: 'Suivre' }).click();
    await expect(page.getByRole('heading', { name: `Commande ${number}` })).toBeVisible();
    await expect(page.getByText('Reçue').first()).toBeVisible();
});

test('une commande sans acceptation des conditions de vente est refusée, le formulaire gardé', async ({ page }) => {
    await page.goto('/boutique');
    await page.goto(await page.getByRole('main').locator('.rbt-product-card .rbt-card-title a').first().getAttribute('href'));
    await Promise.all([
        page.waitForResponse((response) => response.url().endsWith('/panier/articles')),
        page.getByRole('button', { name: 'Ajouter au panier' }).click(),
    ]);

    await page.goto('/commande');
    await page.locator('#customer_name').fill('Awa Koné');
    await page.locator('#phone').fill('07 01 02 03 04');
    const commune = page.locator('#commune_id');
    await commune.selectOption(await commune.locator('option:not([value=""])').first().getAttribute('value'));
    await page.locator('#district').fill('Riviera 2');
    // Ticked by default; the customer unticks it.
    await expect(page.locator('#terms')).toBeChecked();
    await page.locator('#terms').uncheck({ force: true });
    await page.getByRole('button', { name: 'Valider ma commande' }).click();

    await expect(page.getByText('Merci d’accepter les conditions générales de vente')).toBeVisible();
    // Back with the error: left unticked, as the customer chose.
    await expect(page.locator('#terms')).not.toBeChecked();
    await expect(page.locator('#customer_name')).toHaveValue('Awa Koné');
});
