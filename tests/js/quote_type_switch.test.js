/* Unit tests for the Solicitation | Sources Sought switch (features/bid-triage-sources-sought-intake.md).
   Run with: node --test "tests/js/*.test.js"
   A tiny fake DOM is enough: select() only touches the hidden input, the buttons and the help line. */

const test = require('node:test');
const assert = require('node:assert/strict');
const { select, syncAll } = require('../../js/quote_type_switch.js');

function fakeSwitch(initial) {
  const cls = (on) => { const s = new Set(on); return { toggle: (c, v) => (v ? s.add(c) : s.delete(c)), contains: (c) => s.has(c) }; };
  const attrs = (o) => ({ ...o, getAttribute(k) { return this[k]; }, setAttribute(k, v) { this[k] = v; } });
  const hidden = { value: initial };
  const sol = attrs({ 'data-value': '0', classList: cls(initial === '0' ? ['is-active'] : []) });
  const ss = attrs({ 'data-value': '1', classList: cls(initial === '1' ? ['is-active'] : []) });
  const help = { classList: cls([]) };
  const root = {
    querySelector: (q) => (q.startsWith('input') ? hidden : q === '.bt-help' ? help : null),
    querySelectorAll: () => [sol, ss],
  };
  return { root, hidden, sol, ss, help };
}

test('choosing Sources Sought posts sources_sought=1 and marks that button pressed', () => {
  const s = fakeSwitch('0');
  select(s.root, '1');
  assert.equal(s.hidden.value, '1');
  assert.equal(s.ss.classList.contains('is-active'), true);
  assert.equal(s.sol.classList.contains('is-active'), false);
  assert.equal(s.ss['aria-pressed'], 'true');
  assert.equal(s.help.classList.contains('is-ss'), true);
});

test('choosing Solicitation goes back to 0', () => {
  const s = fakeSwitch('1');
  select(s.root, '0');
  assert.equal(s.hidden.value, '0');
  assert.equal(s.sol.classList.contains('is-active'), true);
  assert.equal(s.help.classList.contains('is-ss'), false);
});

test('syncAll repaints buttons from a restored hidden value', () => {
  const s = fakeSwitch('0');
  s.hidden.value = '1'; // e.g. the drawer discarded edits and restored the saved value
  syncAll({ querySelectorAll: () => [s.root] });
  assert.equal(s.ss.classList.contains('is-active'), true);
  assert.equal(s.sol['aria-pressed'], 'false');
});
