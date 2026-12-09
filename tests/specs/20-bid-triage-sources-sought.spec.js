// features/bid-triage-sources-sought-intake.md
const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const { query } = require('../helpers/db');

const DASH = 'http://localhost/rfq/perfil/reports/pipeline_metrics';
const fixtures = () => JSON.parse(fs.readFileSync(path.join(__dirname, '../.fixtures.json'), 'utf-8'));

test.describe('Bid Triage + Sources Sought', () => {
  let rfqId;
  let original;

  test.beforeEach(async () => {
    ({ rfqId } = fixtures());
    [original] = await query('SELECT sources_sought, comments FROM rfq WHERE id = ?', [rfqId]);
  });
  test.afterEach(async () => {
    await query('UPDATE rfq SET sources_sought = ?, comments = ? WHERE id = ?', [original.sources_sought, original.comments, rfqId]);
  });

  test('Information drawer: flipping to Sources Sought saves the flag, reloads with the badge, and back again', async ({ page }) => {
    await query('UPDATE rfq SET sources_sought = 0 WHERE id = ?', [rfqId]);
    await page.goto(`http://localhost/rfq/perfil/quote/editar_cotizacion/${rfqId}`);
    await expect(page.locator('[data-testid="ss-badge"]')).toHaveCount(0);

    await page.click('#qed-open-information');
    const sw = page.locator('#qed-drawer [data-testid="quote-type-switch"]');
    await sw.locator('[data-testid="quote-type-sources-sought"]').click();
    await expect(sw.locator('input[name="sources_sought"]')).toHaveValue('1');
    await expect(sw.locator('[data-testid="quote-type-sources-sought"]')).toHaveAttribute('aria-pressed', 'true');
    await page.fill('#internal_due_date', '02/15/2026');
    await Promise.all([
      page.waitForEvent('load'), // the save reloads the page when the quote type changes
      page.click('#qed-information-save-btn'),
    ]);
    await expect(page.locator('[data-testid="ss-badge"]')).toBeVisible();
    expect((await query('SELECT sources_sought FROM rfq WHERE id = ?', [rfqId]))[0].sources_sought).toBe(1);
    await expect(page.locator('#go_back')).toHaveAttribute('href', /sources_sought$/);

    await page.click('#qed-open-information');
    await expect(page.locator('#qed-drawer [data-testid="quote-type-sources-sought"]')).toHaveAttribute('aria-pressed', 'true');
  });

  test('Comments dropdown offers Bid right after No comments', async ({ page }) => {
    await page.goto(`http://localhost/rfq/perfil/quote/editar_cotizacion/${rfqId}`);
    const opts = await page.locator('#comments option').allTextContents();
    expect(opts.map((o) => o.trim()).slice(0, 2)).toEqual(['No comments', 'Bid']);
  });

  test('Sources Sought page lists the quote with a Status pill; chips filter', async ({ page }) => {
    await query("UPDATE rfq SET sources_sought = 1, comments = 'Bid' WHERE id = ?", [rfqId]);
    await page.goto('http://localhost/rfq/perfil/quote/sources_sought');
    await page.fill('#sources_sought_table_filter input', String(rfqId));
    const row = page.locator('#sources_sought_table tbody tr', { has: page.locator(`a.ssl-id:text-is("${rfqId}")`) });
    await expect(row).toHaveCount(1);
    await expect(row.locator('.bt-pill')).toBeVisible();

    await Promise.all([
      page.waitForResponse((r) => r.url().includes('/quote/sources_sought_table') && r.request().postData().includes('status=award')),
      page.click('[data-testid="ss-chip-award"]'),
    ]);
    await expect(page.locator('[data-testid="ss-chip-award"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(row).toHaveCount(0);
  });

  test('New Quote shows the switch defaulting to Solicitation', async ({ page }) => {
    await page.goto('http://localhost/rfq/perfil/quote/nuevo');
    const sw = page.locator('[data-testid="quote-type-switch"]');
    await expect(sw.locator('input[name="sources_sought"]')).toHaveValue('0');
    await expect(sw.locator('[data-testid="quote-type-solicitation"]')).toHaveAttribute('aria-pressed', 'true');
  });

  test('Pipeline scope switch filters charts + table, persists per user, and SS-only empties win/loss', async ({ page }) => {
    await page.goto(DASH);
    await page.evaluate(() => { localStorage.removeItem('rfq.pipelineScope.v1.' + window.PM_CONFIG.userId); localStorage.setItem('rfq.pipelineView.v1.' + window.PM_CONFIG.userId, 'charts'); });
    await page.reload();
    const isMetrics = (r) => r.url().includes('/quote/pipeline_metrics?');
    const [res] = await Promise.all([page.waitForResponse((r) => isMetrics(r) && r.url().includes('scope=sources_sought')),
      page.click('#pm-scope .pm-seg-btn[data-scope="sources_sought"]')]);
    expect((await res.json()).period.scope).toBe('sources_sought');
    await expect(page.locator('[data-card="winloss"] .pm-empty-title')).toHaveText("Win/loss doesn't apply to Sources Sought");

    const [again] = await Promise.all([page.waitForResponse(isMetrics), page.reload()]);
    expect(again.url()).toContain('scope=sources_sought');
    await expect(page.locator('#pm-scope .pm-seg-btn[data-scope="sources_sought"]')).toHaveClass(/is-active/);

    const [tbl] = await Promise.all([page.waitForResponse((r) => r.url().includes('/quote/pipeline_table')),
      page.click('#pm-view .pm-seg-btn[data-view="table"]')]);
    expect(tbl.url()).toContain('scope=sources_sought');
    await expect(page.locator('#pm-scope')).toBeVisible();
    await expect(page.locator('#pm-show-group')).toBeHidden();
    const [cleared] = await Promise.all([page.waitForResponse((r) => r.url().includes('/quote/pipeline_table')), page.fill('#pt-f-quoteId', '1')]);
    expect(cleared.url()).toContain('scope=sources_sought');

    // restore for other specs
    await page.evaluate(() => { localStorage.removeItem('rfq.pipelineScope.v1.' + window.PM_CONFIG.userId); localStorage.removeItem('rfq.pipelineTable.v1.' + window.PM_CONFIG.userId); localStorage.removeItem('rfq.pipelineView.v1.' + window.PM_CONFIG.userId); });
  });
});
