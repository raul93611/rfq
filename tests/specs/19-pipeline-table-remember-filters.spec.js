// bug: remember-pipeline-table-filters.md
const { test, expect } = require('@playwright/test');

const DASH = 'http://localhost/rfq/perfil/reports/pipeline_metrics';
const isTable = (r) => r.url().includes('/quote/pipeline_table');

async function openTable(page) {
  await page.goto(DASH);
  await Promise.all([page.waitForResponse(isTable), page.click('#pm-view .pm-seg-btn[data-view="table"]')]);
}

test.describe('Pipeline Table remembers filters + sort', () => {
  test('filters and sort survive a reload and are sent with the first request', async ({ page }) => {
    await openTable(page);
    const statusKey = await page.locator('#pt-status-ms .pt-ms-opt').first().getAttribute('data-key');

    await Promise.all([page.waitForResponse((r) => isTable(r) && r.url().includes('quoteId=99')), page.fill('#pt-f-quoteId', '99')]);
    await page.click('#pt-status-ms .pt-ms-trigger');
    await Promise.all([page.waitForResponse(isTable), page.click(`#pt-status-ms .pt-ms-opt[data-key="${statusKey}"]`)]);
    await page.keyboard.press('Escape');
    await page.click('#pt-status-ms .pt-ms-trigger'); // close the menu
    await Promise.all([page.waitForResponse(isTable), page.fill('#pt-f-endDateFrom', '2020-01-01')]);
    await Promise.all([page.waitForResponse(isTable), page.click('[data-testid="pt-sort-endDate"]')]);
    await Promise.all([page.waitForResponse(isTable), page.click('[data-testid="pt-sort-endDate"]')]); // -> desc

    const [res] = await Promise.all([page.waitForResponse(isTable), page.reload()]); // view is remembered
    const q = new URL(res.url()).searchParams;
    expect(q.get('quoteId')).toBe('99');
    expect(q.getAll('statuses[]')).toEqual([statusKey]);
    expect(q.get('endDateFrom')).toBe('2020-01-01');
    expect(q.get('sort')).toBe('endDate');
    expect(q.get('dir')).toBe('desc');

    await expect(page.locator('#pt-f-quoteId')).toHaveValue('99');
    await expect(page.locator('#pt-f-endDateFrom')).toHaveValue('2020-01-01');
    await expect(page.locator(`#pt-status-ms .pt-ms-opt[data-key="${statusKey}"]`)).toHaveClass(/is-on/);
    await expect(page.locator('[data-testid="pt-sort-endDate"]')).toHaveAttribute('aria-sort', 'descending');
    await expect(page.locator('#pt-filters-count')).toHaveText('3 filters applied');
    await expect(page.locator('#pt-clear')).toBeEnabled();
  });

  test('Clear filters is remembered, sort is kept', async ({ page }) => {
    await openTable(page);
    await Promise.all([page.waitForResponse(isTable), page.fill('#pt-f-endDateFrom', '2020-01-01')]);
    await Promise.all([page.waitForResponse(isTable), page.click('[data-testid="pt-sort-status"]')]);
    await Promise.all([page.waitForResponse(isTable), page.click('#pt-clear')]);

    const [res] = await Promise.all([page.waitForResponse(isTable), page.reload()]); // view is remembered
    const q = new URL(res.url()).searchParams;
    expect(q.get('endDateFrom')).toBeNull();
    expect(q.get('sort')).toBe('status');
    await expect(page.locator('#pt-f-endDateFrom')).toHaveValue('');
    await expect(page.locator('[data-testid="pt-sort-status"]')).toHaveAttribute('aria-sort', 'ascending');
    await expect(page.locator('#pt-filters-count')).toHaveText('No filters applied');
  });

  test('a corrupt saved state falls back to defaults without breaking the page', async ({ page }) => {
    await page.goto(DASH);
    const userId = await page.evaluate(() => window.PM_CONFIG.userId);
    await page.evaluate((k) => localStorage.setItem(k, '{broken'), 'rfq.pipelineTable.v1.' + userId);
    await page.reload();
    const [res] = await Promise.all([page.waitForResponse(isTable), page.click('#pm-view .pm-seg-btn[data-view="table"]')]);
    expect(new URL(res.url()).searchParams.get('sort')).toBeNull();
    await expect(page.locator('#pt-filters-count')).toHaveText('No filters applied');
  });

  test('the Charts | Table choice is remembered across reloads', async ({ page }) => {
    await openTable(page);
    // reload straight into the table: its request fires with no click
    await Promise.all([page.waitForResponse(isTable), page.reload()]);
    await expect(page.locator('#pm-view .pm-seg-btn[data-view="table"]')).toHaveClass(/is-active/);
    await expect(page.locator('#pm-table-view')).toBeVisible();
    await expect(page.locator('#pm-charts-body')).toBeHidden();
    // the subtitle never sticks on "loading…" (the chart data that normally fills it isn't fetched)
    const year = await page.locator('#pm-year-value').textContent();
    await expect(page.locator('#pm-subtitle')).toHaveText(`Reports · ${year}`);
    await Promise.all([page.waitForResponse(isTable), page.click('#pm-mode .pm-seg-btn[data-mode="quarter"]')]);
    await expect(page.locator('#pm-subtitle')).toHaveText(/^Reports · Q\d \d{4}$/);

    await page.click('#pm-view .pm-seg-btn[data-view="charts"]');
    await page.reload();
    await expect(page.locator('#pm-view .pm-seg-btn[data-view="charts"]')).toHaveClass(/is-active/);
    await expect(page.locator('#pm-table-view')).toBeHidden();
  });
});
