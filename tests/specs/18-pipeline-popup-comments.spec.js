// feature: pipeline-popup-comments.md
const { test, expect } = require('@playwright/test');
const { query } = require('../helpers/db');

const DASH = 'http://localhost/rfq/perfil/reports/pipeline_metrics';
const COMMENTS = 'http://localhost/rfq/quote/get_quote_comments/';
const isTable = (r) => r.url().includes('/quote/pipeline_table');
const isComments = (r) => r.url().includes('/quote/get_quote_comments/');

let userId, qMany, qFew, qNone;

async function mkQuote(name) {
  const r = await query(
    `INSERT INTO rfq (id_usuario, usuario_designado, canal, email_code, type_of_bid, status, completado, award, comments,
       deleted, name, created_at)
     VALUES (?, ?, 'GSA-Buy', 'PW-CMT', 'Services', 0, 0, 0, '', 0, ?, NOW())`, [userId, userId, name]);
  return r.insertId;
}
async function mkComment(rfq, text, minutesAgo) {
  await query(`INSERT INTO comments (id_rfq, id_usuario, comment, fecha_comment) VALUES (?, ?, ?, NOW() - INTERVAL ? MINUTE)`,
    [rfq, userId, text, minutesAgo]);
}

test.describe('Pipeline popup comments', () => {
  test.beforeAll(async () => {
    userId = (await query('SELECT id FROM usuarios WHERE nombre_usuario = ?', ['pw_test_user']))[0].id;
    qMany = await mkQuote('PW popup comments — many');
    qFew  = await mkQuote('PW popup comments — few');
    qNone = await mkQuote('PW popup comments — none');
    for (let i = 1; i <= 9; i++) await mkComment(qMany, `Comment number ${i}`, 100 - i); // 1 = oldest
    await mkComment(qFew, '<script>window.__xss = 1</script> first', 30);
    await mkComment(qFew, 'Line one\nLine two @pw_test_user', 20);
  });

  test.afterAll(async () => {
    for (const id of [qMany, qFew, qNone]) {
      if (!id) continue;
      await query('DELETE FROM comments WHERE id_rfq = ?', [id]);
      await query('DELETE FROM audit_trails WHERE id_rfq = ?', [id]);
      await query('DELETE FROM rfq WHERE id = ?', [id]);
    }
  });

  // Table view filtered down to one quote by its ID.
  async function showQuote(page, id) {
    await page.goto(DASH);
    await page.click('#pm-view .pm-seg-btn[data-view="table"]');
    await page.waitForResponse(isTable);
    await Promise.all([page.waitForResponse((r) => isTable(r) && r.url().includes('quoteId=' + id)), page.fill('#pt-f-quoteId', String(id))]);
    return page.locator(`#pt-tbody tr[data-row="${id}"]`);
  }

  test('popup shows comments oldest -> newest, scrolled to the newest, count matching the table badge', async ({ page }) => {
    const row = await showQuote(page, qMany);
    const badge = row.locator(`[data-testid="pt-cmt-badge-${qMany}"]`);
    await expect(badge).toHaveText('9');
    await badge.click();
    const items = page.locator('#qs-comments .qs-cm .qs-cm-text');
    await expect(items).toHaveCount(9);
    expect(await items.allTextContents()).toEqual(Array.from({ length: 9 }, (_, i) => `Comment number ${i + 1}`));
    await expect(page.locator('[data-testid="qs-cm-count"]')).toHaveText('9');
    const atBottom = await page.locator('.qs-thread').evaluate((el) => Math.abs(el.scrollHeight - el.clientHeight - el.scrollTop) < 2);
    expect(atBottom).toBe(true);
  });

  test('long thread scrolls internally and the popup stays within its max height', async ({ page }) => {
    const row = await showQuote(page, qMany);
    await row.locator('.pt-idlink').click();
    await expect(page.locator('#qs-comments .qs-cm')).toHaveCount(9);
    const t = await page.locator('.qs-thread').evaluate((el) => ({ sh: el.scrollHeight, ch: el.clientHeight }));
    expect(t.sh).toBeGreaterThan(t.ch);
    expect(t.ch).toBeLessThanOrEqual(300);
    const modal = await page.locator('#qs-modal').evaluate((el) => ({ h: el.getBoundingClientRect().height, vh: window.innerHeight }));
    expect(modal.h).toBeLessThanOrEqual(modal.vh);
  });

  test('comment text is escaped, mentions highlighted, line breaks kept', async ({ page }) => {
    const row = await showQuote(page, qFew);
    await row.locator('.pt-idlink').click();
    const texts = page.locator('#qs-comments .qs-cm-text');
    await expect(texts).toHaveCount(2);
    await expect(texts.nth(0)).toContainText('<script>window.__xss = 1</script> first');
    expect(await page.evaluate(() => window.__xss)).toBeUndefined();
    await expect(texts.nth(1).locator('.cm-mention')).toHaveText('@pw_test_user');
    await expect(texts.nth(1).locator('br')).toHaveCount(1);
  });

  test('quote with no comments: empty message and no badge', async ({ page }) => {
    const row = await showQuote(page, qNone);
    await expect(row.locator('.pt-cmt-badge')).toHaveCount(0);
    await row.locator('.pt-idlink').click();
    await expect(page.locator('#qs-comments')).toContainText('No comments yet — start the conversation below.');
    await expect(page.locator('[data-testid="qs-cm-count"]')).toHaveText('0');
  });

  test('endpoint failure shows Couldn\'t load comments + Retry, Retry refetches, posting still works', async ({ page }) => {
    const row = await showQuote(page, qNone);
    await page.route('**/quote/get_quote_comments/**', (r) => r.fulfill({ status: 500, contentType: 'application/json', body: '{"error":"x"}' }));
    await row.locator('.pt-idlink').click();
    await expect(page.locator('#qs-comments')).toContainText("Couldn't load comments");
    await page.unroute('**/quote/get_quote_comments/**');
    await Promise.all([page.waitForResponse(isComments), page.click('[data-testid="qs-cm-retry"]')]);
    await expect(page.locator('#qs-comments')).toContainText('No comments yet');

    // posting with the thread in error state still posts
    await page.route('**/quote/get_quote_comments/**', (r) => r.fulfill({ status: 500, contentType: 'application/json', body: '{"error":"x"}' }));
    const [post] = await Promise.all([
      page.waitForRequest((r) => r.method() === 'POST' && r.postData() && r.postData().includes('guardar_comment')),
      page.fill('#comment_rfq', 'posted while thread failed').then(() => page.keyboard.press('Enter')),
    ]);
    expect(post).toBeTruthy();
    await expect.poll(async () => (await query('SELECT COUNT(*) n FROM comments WHERE id_rfq = ?', [qNone]))[0].n).toBe(1);
    await query('DELETE FROM comments WHERE id_rfq = ?', [qNone]);
  });

  test("opening quote A then quickly quote B never shows A's comments in B", async ({ page }) => {
    await page.goto(DASH);
    await page.click('#pm-view .pm-seg-btn[data-view="table"]');
    await page.waitForResponse(isTable);
    await Promise.all([page.waitForResponse(isTable), page.fill('#pt-f-description', 'PW popup comments')]);
    // Hold A's response until B has loaded.
    let releaseA;
    const aHeld = new Promise((res) => { releaseA = res; });
    await page.route(`**/quote/get_quote_comments/${qMany}`, async (r) => { await aHeld; await r.continue(); });
    await page.locator(`#pt-tbody tr[data-row="${qMany}"] .pt-idlink`).click();
    await page.keyboard.press('Escape');
    await page.locator(`#pt-tbody tr[data-row="${qFew}"] .pt-idlink`).click();
    await expect(page.locator('#qs-comments .qs-cm')).toHaveCount(2);
    releaseA();
    await page.waitForTimeout(600);
    await expect(page.locator('#qs-comments .qs-cm')).toHaveCount(2);
    await expect(page.locator('#qs-comments')).not.toContainText('Comment number');
  });

  test('posting adds the comment at the bottom, scrolls to it and the badge appears; no "Comment posted"', async ({ page }) => {
    const row = await showQuote(page, qNone);
    await expect(row.locator('.pt-cmt-badge')).toHaveCount(0);
    await row.locator('.pt-idlink').click();
    await expect(page.locator('#qs-comments')).toContainText('No comments yet');
    await page.fill('#comment_rfq', 'Hello from the popup');
    await page.click('#qs-send');
    await expect(page.locator('#qs-comments .qs-cm').last()).toContainText('Hello from the popup');
    await expect(page.locator('#qs-comments .qs-cm').last()).toContainText('pw_test_user');
    await expect(page.locator('[data-testid="qs-cm-count"]')).toHaveText('1');
    await expect(row.locator(`[data-testid="pt-cmt-badge-${qNone}"]`)).toHaveText('1');
    await expect(page.locator('#qs-confirm')).toHaveCount(0);
    await expect(page.getByText('Comment posted')).toHaveCount(0);
    await query('DELETE FROM comments WHERE id_rfq = ?', [qNone]);
  });

  // fix: @mention menu cut off at the bottom of the popup, and scrolling moved it / the page behind.
  test('@mention menu opens above the comment box, fully on screen', async ({ page }) => {
    const row = await showQuote(page, qMany);
    await row.locator('.pt-idlink').click();
    await expect(page.locator('#qs-comments .qs-cm')).toHaveCount(9);
    await page.locator('#comment_rfq').pressSequentially('@');
    const pop = page.locator('.cm-mention-pop');
    await expect(pop).toBeVisible();
    const ta = await page.locator('#comment_rfq').boundingBox();
    const box = await pop.boundingBox();
    const vh = page.viewportSize().height;
    expect(box.y + box.height).toBeLessThanOrEqual(ta.y);
    expect(box.y).toBeGreaterThanOrEqual(0);
    expect(box.y + box.height).toBeLessThanOrEqual(vh);
  });

  test('scrolling with the popup open moves neither the page behind nor the @mention menu', async ({ page }) => {
    const row = await showQuote(page, qMany);
    await row.locator('.pt-idlink').click();
    await expect(page.locator('#qs-comments .qs-cm')).toHaveCount(9);
    await page.locator('#comment_rfq').pressSequentially('@');
    const pop = page.locator('.cm-mention-pop');
    await expect(pop).toBeVisible();
    const before = { y: await page.evaluate(() => window.scrollY), box: await pop.boundingBox() };
    await page.mouse.move(40, 400);              // over the scrim, outside the modal
    await page.mouse.wheel(0, 600);
    const head = await page.locator('.qs-head').boundingBox();   // over the modal itself
    await page.mouse.move(head.x + 20, head.y + head.height / 2);
    await page.mouse.wheel(0, 600);
    await page.waitForTimeout(300);
    expect(await page.evaluate(() => window.scrollY)).toBe(before.y);
    const after = await pop.boundingBox();
    expect(Math.round(after.y)).toBe(Math.round(before.box.y));
    // closing restores page scrolling
    await page.keyboard.press('Escape'); // closes the mention menu
    await page.keyboard.press('Escape'); // closes the popup
    await expect(page.locator('html')).not.toHaveClass(/qs-open/);
  });

  test('get_quote_comments without a session returns 401 and no comment data', async ({ browser }) => {
    const ctx = await browser.newContext({ storageState: { cookies: [], origins: [] } });
    const res = await ctx.request.get(COMMENTS + qMany);
    expect(res.status()).toBe(401);
    const body = await res.json();
    expect(body.comments).toBeUndefined();
    expect(body.error).toBeTruthy();
    await ctx.close();
  });

  test('table rows still have 18 cells with a badge present', async ({ page }) => {
    const row = await showQuote(page, qMany);
    await expect(row.locator('td')).toHaveCount(18);
    await expect(page.locator('.pt-table thead th')).toHaveCount(18);
  });
});
