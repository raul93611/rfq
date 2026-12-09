/* Unit tests for the Sources Sought page helpers (features/bid-triage-sources-sought-intake.md).
   Run with: node --test "tests/js/*.test.js" */

const test = require('node:test');
const assert = require('node:assert/strict');
const P = require('../../js/sources_sought_page.js');

const TODAY = new Date(2026, 11, 9); // 12/09/2026

test('Status pill escapes the label and carries the bucket colour', () => {
  const html = P.pillHtml('Bid <x>', '#c026d3');
  assert.match(html, /class="bt-pill" style="--c:#c026d3"/);
  assert.ok(html.includes('Bid &lt;x&gt;'));
});

test('Response Due is "soon" within 7 days while still unsent', () => {
  assert.equal(P.isDueSoon('12/12/2026 14:00', 'working_on_it', TODAY), true);
  assert.equal(P.isDueSoon('12/09/2026', 'tbd', TODAY), true);
});

test('not soon once submitted / awarded, overdue, far out, or blank', () => {
  assert.equal(P.isDueSoon('12/12/2026', 'submitted', TODAY), false);
  assert.equal(P.isDueSoon('12/12/2026', 'award', TODAY), false);
  assert.equal(P.isDueSoon('12/01/2026', 'tbd', TODAY), false);
  assert.equal(P.isDueSoon('01/30/2027', 'tbd', TODAY), false);
  assert.equal(P.isDueSoon('', 'tbd', TODAY), false);
});

test('empty state: no quotes vs. no matches (with a Clear filters action)', () => {
  assert.ok(P.emptyHtml(false).includes('No Sources Sought quotes yet'));
  assert.ok(!P.emptyHtml(false).includes('data-ss-clear'));
  assert.ok(P.emptyHtml(true).includes('No Sources Sought quotes match'));
  assert.ok(P.emptyHtml(true).includes('data-ss-clear'));
});
