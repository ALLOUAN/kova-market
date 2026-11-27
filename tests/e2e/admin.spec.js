import { expect, test } from '@playwright/test';
import { adminLogin, revealLazyWidget } from './support.js';

test('le super-admin se connecte avec sa double authentification et voit le catalogue', async ({ page }) => {
    // Password, then the code of the authenticator app.
    await adminLogin(page);

    // The blocks below the fold load as they come into view (lazy widgets): scrolled to, as a user would.
    await revealLazyWidget(page, page.getByText('Produits à réapprovisionner'));

    await page.goto('/admin/products');
    await expect(page.getByRole('heading', { name: /Produits/ })).toBeVisible();
    await expect(page.locator('table tbody tr').first()).toBeVisible();
});
