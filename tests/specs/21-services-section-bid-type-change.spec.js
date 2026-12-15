// bugs/services-section-not-shown-after-bid-type-change.md
const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const { query } = require('../helpers/db');

const fixtures = () => JSON.parse(fs.readFileSync(path.join(__dirname, '../.fixtures.json'), 'utf-8'));

test.describe('Services section follows a Type of Bid change', () => {
  let rfqId;
  let original;

  test.beforeEach(async () => {
    ({ rfqId } = fixtures());
    [original] = await query('SELECT type_of_bid FROM rfq WHERE id = ?', [rfqId]);
  });
  test.afterEach(async () => {
    await query('UPDATE rfq SET type_of_bid = ? WHERE id = ?', [original.type_of_bid, rfqId]);
  });

  async function changeTypeOfBid(page, type) {
    await page.click('#qed-open-information');
    await page.selectOption('#type_of_bid', type);
    await page.fill('#internal_due_date', '02/15/2026');
    await Promise.all([
      page.waitForEvent('load'), // the save reloads when the Services section must appear/disappear
      page.click('#qed-information-save-btn'),
    ]);
  }

  test('product type → Services shows the Services section without a manual refresh', async ({ page }) => {
    await query("UPDATE rfq SET type_of_bid = 'Cameras' WHERE id = ?", [rfqId]);
    await page.goto(`http://localhost/rfq/perfil/quote/editar_cotizacion/${rfqId}`);
    await expect(page.locator('#add_service')).toHaveCount(0);

    await changeTypeOfBid(page, 'Services');
    await expect(page.locator('#add_service')).toBeVisible();
  });

  test('Services → product type hides the Services section without a manual refresh', async ({ page }) => {
    await query("UPDATE rfq SET type_of_bid = 'Services' WHERE id = ?", [rfqId]);
    await page.goto(`http://localhost/rfq/perfil/quote/editar_cotizacion/${rfqId}`);
    await expect(page.locator('#add_service')).toBeVisible();

    await changeTypeOfBid(page, 'Cameras');
    await expect(page.locator('#add_service')).toHaveCount(0);
  });
});
