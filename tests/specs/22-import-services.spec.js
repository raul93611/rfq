// features/import-services.md
const { test, expect, request } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const { query } = require('../helpers/db');
const { openKebabFor } = require('../helpers/kebab');

const fixtures = () => JSON.parse(fs.readFileSync(path.join(__dirname, '../.fixtures.json'), 'utf-8'));
const csv = (name, lines) => ({ name, mimeType: 'text/csv', buffer: Buffer.from(lines.join('\r\n') + '\r\n') });

test.describe('Import Services', () => {
  let rfqId;
  let keepServiceIds;
  let keepRoomIds;
  let maxAuditId;

  test.beforeEach(async ({ page }) => {
    ({ rfqId } = fixtures());
    keepServiceIds = (await query('SELECT id FROM services WHERE id_rfq = ?', [rfqId])).map((r) => r.id);
    keepRoomIds = (await query('SELECT id FROM rooms WHERE id_rfq = ?', [rfqId])).map((r) => r.id);
    maxAuditId = (await query('SELECT COALESCE(MAX(id), 0) AS m FROM audit_trails'))[0].m;
    await page.goto(`http://localhost/rfq/perfil/quote/editar_cotizacion/${rfqId}`);
    await page.waitForSelector('#services_section');
  });

  test.afterEach(async () => {
    const svc = keepServiceIds.length ? keepServiceIds.join(',') : '0';
    const rooms = keepRoomIds.length ? keepRoomIds.join(',') : '0';
    await query(`DELETE FROM services WHERE id_rfq = ? AND id NOT IN (${svc})`, [rfqId]);
    await query(`DELETE FROM rooms WHERE id_rfq = ? AND id NOT IN (${rooms})`, [rfqId]);
  });

  async function openModal(page) {
    await page.click('.btn-group.dropup > button:has-text("Actions")');
    await page.click('#import-services-modal-button');
    await page.waitForSelector('#import-services-modal.show');
  }

  test('Actions dropdown shows "Import services" directly under "Import items", and it opens the modal', async ({ page }) => {
    await page.click('.btn-group.dropup > button:has-text("Actions")');
    const items = await page.locator('.btn-group.dropup .dropdown-menu > a').allTextContents();
    const i = items.map((t) => t.trim()).indexOf('Import items');
    expect(items[i + 1].trim()).toBe('Import services');
    await page.click('#import-services-modal-button');
    await expect(page.locator('#import-services-modal')).toBeVisible();
    await expect(page.locator('#import-services-modal .iem-title')).toHaveText('Import Services');
    await expect(page.locator('#import-services-modal .iem-subtitle')).toContainText(`Proposal #${rfqId}`);
  });

  test('Download Template streams Service_Import_Template.xlsx', async ({ page }) => {
    await openModal(page);
    const href = await page.getAttribute('[data-testid="isv-download-template"]', 'href');
    const res = await page.request.get(new URL(href, page.url()).toString());
    expect(res.status()).toBe(200);
    expect(res.headers()['content-disposition']).toContain('Service_Import_Template.xlsx');
    expect((await res.body()).subarray(0, 2).toString()).toBe('PK'); // xlsx = zip
  });

  test('a valid file in Add mode: modal closes, Services card refreshes in place, toast shows the count, rows saved', async ({ page }) => {
    await page.evaluate(() => { window.__noReload = true; });
    await openModal(page);
    await expect(page.locator('[data-testid="isv-upload-btn"]')).toBeDisabled();
    await page.setInputFiles('#isv_uploaded_file', csv('services.csv', [
      'Description,Quantity,Unit Price,Room',
      '"PW <b>&""\' import",2,"$1,200.50",PW Room',
      ',,,',
      'PW second, 3 ,"1,000",',
    ]));
    await expect(page.locator('[data-testid="isv-file-chip"]')).toBeVisible();
    await Promise.all([
      page.waitForResponse((r) => r.url().includes('/service/get_services_table/')),
      page.click('[data-testid="isv-upload-btn"]'),
    ]);
    await expect(page.locator('#import-services-modal')).toBeHidden();
    await expect(page.locator('.toast-success')).toContainText('Imported 2 services');
    expect(await page.evaluate(() => window.__noReload)).toBe(true); // no page reload
    // The description shows exactly as typed, same as a hand-added one.
    await expect(page.locator('#services_section')).toContainText('PW <b>&"\' import');
    await expect(page.locator('#services_section .service_item')).toHaveCount(keepServiceIds.length + 2);
    const editBtn = await openKebabFor(page, '.edit_service', keepServiceIds.length);
    await editBtn.click();
    await expect(page.locator('#edit_service_form [name="description"]')).toHaveValue('PW <b>&"\' import');

    const rows = await query(`SELECT s.quantity, s.unit_price, s.total_price, s.id_room, r.name AS room FROM services s LEFT JOIN rooms r ON r.id = s.id_room
      WHERE s.id_rfq = ? ORDER BY s.id DESC LIMIT 2`, [rfqId]);
    expect(rows[1].total_price).toBe('2401.00');
    expect(rows[1].room).toBe('PW Room');
    expect(rows[0].total_price).toBe('3000.00');
    expect(rows[0].id_room).toBeNull();
    const audit = await query('SELECT audit_trail FROM audit_trails WHERE id_rfq = ? AND id > ?', [rfqId, maxAuditId]);
    expect(audit).toHaveLength(1);
    expect(audit[0].audit_trail).toContain('Imported <b>2 services</b>');
  });

  test('a file with bad rows is rejected in full: the error panel lists every row, the file stays, nothing written', async ({ page }) => {
    await openModal(page);
    await page.setInputFiles('#isv_uploaded_file', csv('bad.csv', [
      'Description,Quantity,Unit Price,Room',
      'Ok line,1,10,',
      ',1,10,',
      'Bad price,1,TBD,',
      'Zero qty,0,10,',
      'Negative,1,-150,',
    ]));
    await Promise.all([
      page.waitForResponse((r) => r.url().includes('/service/import_services')),
      page.click('[data-testid="isv-upload-btn"]'),
    ]);
    await expect(page.locator('[data-testid="isv-errors"]')).toBeVisible();
    await expect(page.locator('[data-testid="isv-errors-summary"]')).toHaveText('4 rows need fixing — nothing was imported');
    const rows = page.locator('[data-testid="isv-errors-list"] li');
    await expect(rows).toHaveCount(4);
    await expect(rows.nth(0)).toContainText('Row 3');
    await expect(rows.nth(1)).toContainText('Row 4');
    await expect(rows.nth(1)).toContainText('Unit Price is not a number ("TBD")');
    await expect(page.locator('#import-services-modal')).toBeVisible();
    await expect(page.locator('[data-testid="isv-file-chip"]')).toBeVisible();
    expect((await query('SELECT id FROM services WHERE id_rfq = ?', [rfqId])).length).toBe(keepServiceIds.length);
    expect(await query('SELECT id FROM audit_trails WHERE id_rfq = ? AND id > ?', [rfqId, maxAuditId])).toHaveLength(0);

    // Choosing a new file clears the panel.
    await page.click('[data-testid="isv-file-remove"]');
    await page.setInputFiles('#isv_uploaded_file', csv('next.csv', ['Description,Quantity,Unit Price,Room']));
    await expect(page.locator('[data-testid="isv-errors"]')).toBeHidden();
  });

  test('wrong extension or an empty file shows an error in the modal', async ({ page }) => {
    await openModal(page);
    await page.setInputFiles('#isv_uploaded_file', { name: 'notes.txt', mimeType: 'text/plain', buffer: Buffer.from('hello') });
    await page.click('[data-testid="isv-upload-btn"]');
    await expect(page.locator('[data-testid="isv-errors-summary"]')).toHaveText('Unsupported file type');

    await page.click('[data-testid="isv-file-remove"]');
    await page.setInputFiles('#isv_uploaded_file', csv('empty.csv', ['Description,Quantity,Unit Price,Room']));
    await page.click('[data-testid="isv-upload-btn"]');
    await expect(page.locator('[data-testid="isv-errors-summary"]')).toHaveText('The file has no service rows');
    expect((await query('SELECT id FROM services WHERE id_rfq = ?', [rfqId])).length).toBe(keepServiceIds.length);
  });

  test('an unauthenticated request to the import endpoint does not import', async () => {
    const anon = await request.newContext({ storageState: { cookies: [], origins: [] } });
    const res = await anon.post('http://localhost/rfq/quote/service/import_services', {
      multipart: {
        id_rfq: String(rfqId),
        import_mode: 'append',
        uploaded_file: csv('anon.csv', ['Description,Quantity,Unit Price,Room', 'Anon,1,1,']),
      },
    });
    expect(res.status()).toBe(401);
    await anon.dispose();
    expect((await query('SELECT id FROM services WHERE id_rfq = ?', [rfqId])).length).toBe(keepServiceIds.length);
  });

  test('duplicating, editing and deleting a service by hand write audit events; an unchanged edit writes none', async ({ page }) => {
    const dup = await openKebabFor(page, '.svc-duplicate-btn', 0);
    await Promise.all([
      page.waitForResponse((r) => r.url().includes('/service/get_services_table/')),
      dup.click(),
    ]);
    const [{ id: newId }] = await query('SELECT MAX(id) AS id FROM services WHERE id_rfq = ?', [rfqId]);
    const audit = async () => (await query('SELECT action_type, audit_trail FROM audit_trails WHERE id_rfq = ? AND id > ? ORDER BY id', [rfqId, maxAuditId]));
    let a = await audit();
    expect(a).toHaveLength(1);
    expect(a[0].action_type).toBe('item_created');
    expect(a[0].audit_trail).toContain(`href="#service${newId}"`);

    const save = async () => {
      await Promise.all([
        page.waitForResponse((r) => r.url().includes('/service/edit_service')),
        page.click('#edit_service_modal .svc-edit-save-btn'),
      ]);
      await expect(page.locator('#edit_service_modal')).toBeHidden();
    };
    const last = keepServiceIds.length; // the duplicate is the last row
    await (await openKebabFor(page, '.edit_service', last)).click();
    await page.waitForSelector('#edit_service_form [name="quantity"]');
    await save(); // no change
    expect(await audit()).toHaveLength(1);

    await (await openKebabFor(page, '.edit_service', last)).click();
    await page.waitForSelector('#edit_service_form [name="quantity"]');
    await page.fill('#edit_service_form [name="quantity"]', '7');
    await save();
    a = await audit();
    expect(a).toHaveLength(2);
    expect(a[1].action_type).toBe('item_modified');
    expect(a[1].audit_trail).toContain('<b>Quantity</b>');

    const del = await page.request.post(`http://localhost/rfq/quote/service/delete_service/${newId}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    expect((await del.json()).success).toBe(true);
    a = await audit();
    expect(a).toHaveLength(3);
    expect(a[2].action_type).toBe('item_deleted');
    expect(a[2].audit_trail).toContain('<b>Service</b> deleted');
  });
});
