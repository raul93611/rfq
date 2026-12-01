/* Unit tests for the @mention popup placement (js/mentions.js).
   Run with: node --test tests/js/ */
const test = require('node:test');
const assert = require('node:assert/strict');
const { mentionPopupPlacement: place } = require('../../js/mentions.js');

const rect = (top, bottom, left = 100) => ({ top, bottom, left });

test('opens below the textarea when it fits', () => {
  assert.deepEqual(place(rect(200, 240), 300, 1000, 1400, 260), { top: 244, left: 100 });
});

test('opens above the textarea when there is no room below (comment box at the bottom of a modal)', () => {
  const p = place(rect(930, 970), 350, 1050, 1400, 260);
  assert.equal(p.top, 930 - 4 - 350);
  assert.ok(p.top + 350 <= 930, 'popup ends above the textarea');
});

test('when neither side fits, uses the side with more room and never goes off the top', () => {
  assert.equal(place(rect(100, 140), 900, 600, 1400, 260).top, 144);     // more room below
  assert.equal(place(rect(450, 490), 900, 600, 1400, 260).top, 8);       // more room above, clamped
});

test('is kept inside the viewport horizontally', () => {
  assert.equal(place(rect(200, 240, 1300), 100, 1000, 1400, 260).left, 1400 - 260 - 8);
  assert.equal(place(rect(200, 240, -20), 100, 1000, 1400, 260).left, 8);
});
