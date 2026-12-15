/* Unit tests for the Import Services modal's response handling (features/import-services.md).
   Run with: node --test "tests/js/*.test.js"
   describeResult() turns the endpoint's JSON into what the modal shows: a success toast, or
   the error panel (summary + hint + row list). */

const test = require('node:test');
const assert = require('node:assert/strict');
const { describeResult, fileBadge, fmtSize } = require('../../js/import_services_modal.js');

test('success toast shows the imported count', () => {
  assert.deepEqual(describeResult({ success: true, imported: 12, removed: 0 }),
    { kind: 'success', toast: 'Imported 12 services' });
});

test('success toast for Replace adds "· M removed"', () => {
  assert.deepEqual(describeResult({ success: true, imported: 3, removed: 5 }),
    { kind: 'success', toast: 'Imported 3 services · 5 removed' });
});

test('success toast is singular for one service', () => {
  assert.equal(describeResult({ success: true, imported: 1, removed: 0 }).toast, 'Imported 1 service');
});

test('row errors: summary from the server, every row listed with its spreadsheet number', () => {
  const r = describeResult({
    success: false,
    message: '2 rows need fixing — nothing was imported',
    errors: [
      { row: 4, field: 'Unit Price', message: 'Unit Price is not a number ("TBD")' },
      { row: 7, field: 'Description', message: 'Description is required' },
    ],
  });
  assert.equal(r.kind, 'error');
  assert.equal(r.summary, '2 rows need fixing — nothing was imported');
  assert.deepEqual(r.rows, [
    { label: 'Row 4', field: 'Unit Price', rest: ' is not a number ("TBD")' },
    { label: 'Row 7', field: 'Description', rest: ' is required' },
  ]);
  assert.match(r.hint, /Row numbers match the spreadsheet/);
});

test('file-level error (wrong type, empty, Replace blocked): message + hint, no rows', () => {
  const r = describeResult({ success: false, message: 'The file has no service rows', hint: 'Only the header row was found.', errors: [] });
  assert.equal(r.kind, 'error');
  assert.equal(r.summary, 'The file has no service rows');
  assert.equal(r.hint, 'Only the header row was found.');
  assert.deepEqual(r.rows, []);
});

test('file-level error without a hint says nothing was imported', () => {
  assert.equal(describeResult({ success: false, message: "Replace isn't available: …" }).hint, 'Nothing was imported.');
});

test('a missing/garbled response falls back to a generic error', () => {
  const r = describeResult(null);
  assert.equal(r.kind, 'error');
  assert.match(r.summary, /could not be imported/i);
});

test('file badge + size helpers', () => {
  assert.equal(fileBadge('a.XLSX'), 'XLSX');
  assert.equal(fileBadge('a.pdf'), 'FILE');
  assert.equal(fmtSize(512), '512 B');
  assert.equal(fmtSize(2048), '2 KB');
});
