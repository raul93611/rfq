/* Unit tests for the Pipeline Table view helpers (features/retire-tracking-sheet.md).
   Run with: node --test tests/js/
   Exercises the pure PipelineTableView helpers exported from js/pipeline_table.js:
   the 18-column tracking row, the empty state, filter counting and the query string. */

const test = require('node:test');
const assert = require('node:assert/strict');
const V = require('../../js/pipeline_table.js');

const FULL = {
  id: 1234, created: '03/15/2026', description: 'Janitorial <services> & "more"', channel: 'SAM',
  emailCode: 'W912-26', status: 'submitted', internalDueDate: '03/20/2026', endDate: '03/25/2026 14:00',
  submitted: '03/22/2026', bidType: 'IT', typeOfContract: 'Uncategorized', qa: 'YES', qaDeadline: '03/18/2026 10:30',
  resumes: 'NO', letterOfIntent: 'TBD', siteVisit: 'YES', submissionMethod: 'PLATFORM', user: 'RSantos',
};
const UNSET = Object.assign({}, FULL, { description: null, qa: null, qaDeadline: null, resumes: null, letterOfIntent: null, siteVisit: null, submissionMethod: null });

/** The text content of each <td>, in order (tags stripped, entities decoded). */
function cells(html) {
  return [...html.matchAll(/<td[^>]*>([\s\S]*?)<\/td>/g)].map(m =>
    m[1].replace(/<[^>]+>/g, '').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&amp;/g, '&'));
}

test('table view shows all 18 columns in the specified order', () => {
  assert.deepEqual(cells(V.rowHtml(FULL, '<span>Submitted</span>')), [
    '1234', '03/15/2026', 'Janitorial <services> & "more"', 'SAM', 'W912-26', 'Submitted',
    '03/20/2026', '03/25/2026 14:00', '03/22/2026', 'IT', 'Uncategorized',
    'YES', '03/18/2026 10:30', 'NO', 'TBD', 'YES', 'PLATFORM', 'RSantos',
  ]);
});

test('Quote ID cell is pinned (sticky class)', () => {
  assert.match(V.rowHtml(FULL, ''), /^<tr[^>]*><td class="pt-td-id pt-sticky">/);
});

test('Description is escaped, clamped and carries the full text in title', () => {
  const html = V.rowHtml(FULL, '');
  assert.ok(html.includes('<div class="pt-desc" title="Janitorial &lt;services&gt; &amp; &quot;more&quot;">'));
  assert.ok(!html.includes('<services>'), 'raw markup never reaches the DOM');
});

test('unset values render as —', () => {
  const c = cells(V.rowHtml(UNSET, ''));
  assert.equal(c[2], '—');                                  // Description
  assert.deepEqual(c.slice(11, 17), ['—', '—', '—', '—', '—', '—']); // Q&A … Submission Method
  assert.equal((V.rowHtml(UNSET, '').match(/pt-null/g) || []).length, 7);
});

test('yes/no and option values render as neutral tags', () => {
  const html = V.rowHtml(FULL, '');
  for (const v of ['YES', 'NO', 'TBD', 'PLATFORM']) assert.ok(html.includes('<span class="pt-tag">' + v + '</span>'), v);
});

test('empty state spans the given column count', () => {
  assert.ok(V.emptyRowHtml(18, false, 0).includes('colspan="18"'));
  assert.ok(V.emptyRowHtml(18, true, 640).includes('style="width:640px"'));
  assert.match(V.emptyRowHtml(18, true, 0), /Try removing a filter/);
  assert.match(V.emptyRowHtml(18, false, 0), /Try a different year/);
});

test('Description, Letter of Intent and Submission Method count as filters and clear to empty', () => {
  const f = V.EMPTY_FILTERS();
  assert.equal(V.countFilters(f), 0);
  f.description = '  janitorial ';
  f.letterOfIntent = 'YES';
  f.submissionMethod = 'MAIL';
  f.channel = 'FBO';
  assert.equal(V.countFilters(f), 4);
  assert.equal(V.countFilters(V.EMPTY_FILTERS()), 0, 'Clear resets them');
  f.description = '   ';
  assert.equal(V.countFilters(f), 3, 'blank description is not a filter');
});

test('new filters are sent in the query and combine with the existing ones', () => {
  const f = Object.assign(V.EMPTY_FILTERS(), { description: ' Acme & Sons ', letterOfIntent: 'TBD', submissionMethod: 'EMAIL', channel: 'FBO' });
  const q = V.buildQuery({ mode: 'year', year: 2026 }, f, 2);
  assert.ok(q.startsWith('mode=year&year=2026&page=2'));
  assert.ok(q.includes('description=Acme%20%26%20Sons'));
  assert.ok(q.includes('letterOfIntent=TBD'));
  assert.ok(q.includes('submissionMethod=EMAIL'));
  assert.ok(q.includes('channel=FBO'));
  assert.ok(!V.buildQuery({ mode: 'year', year: 2026 }, V.EMPTY_FILTERS(), 0).includes('description='));
});

/* ---------- Sort by Internal Due Date / End Date (bugs/pipeline-table-due-date-sort.md) ---------- */

test('buildQuery omits sort/dir when no sort column is set', () => {
  const q = V.buildQuery({ mode: 'year', year: 2026 }, V.EMPTY_FILTERS(), 0, { col: '', dir: 'asc' });
  assert.ok(!q.includes('sort='));
  assert.ok(!q.includes('dir='));
  assert.ok(!V.buildQuery({ mode: 'year', year: 2026 }, V.EMPTY_FILTERS(), 0).includes('sort='), 'sort arg is optional');
});

test('buildQuery emits sort and dir when a sort column is set', () => {
  const q = V.buildQuery({ mode: 'year', year: 2026 }, V.EMPTY_FILTERS(), 0, { col: 'endDate', dir: 'desc' });
  assert.ok(q.includes('sort=endDate'));
  assert.ok(q.includes('dir=desc'));
});

test('clicking a date header cycles none -> asc -> desc -> none', () => {
  let s = { col: '', dir: 'asc' };
  s = V.nextSort(s, 'internalDueDate'); assert.deepEqual(s, { col: 'internalDueDate', dir: 'asc' });
  s = V.nextSort(s, 'internalDueDate'); assert.deepEqual(s, { col: 'internalDueDate', dir: 'desc' });
  s = V.nextSort(s, 'internalDueDate'); assert.deepEqual(s, { col: '', dir: 'asc' });
});

test('clicking the other date header starts it at asc', () => {
  assert.deepEqual(V.nextSort({ col: 'internalDueDate', dir: 'desc' }, 'endDate'), { col: 'endDate', dir: 'asc' });
});

test('sort is not counted as a filter', () => {
  assert.equal(V.countFilters(V.EMPTY_FILTERS()), 0);
});

/* ---------- Pipeline Popup Comments (features/pipeline-popup-comments.md) ---------- */

test('row with comments shows a 💬 badge with the count inside the Quote ID cell', () => {
  const html = V.rowHtml(Object.assign({}, FULL, { commentCount: 7 }), '');
  const idCell = html.match(/<td class="pt-td-id pt-sticky">([\s\S]*?)<\/td>/)[1];
  assert.match(idCell, /class="pt-cmt-badge"/);
  assert.match(idCell, /<svg[^>]*>[\s\S]*<\/svg>7<\/button>/);
  assert.match(idCell, /data-testid="pt-cmt-badge-1234"/);
});

test('clicking the badge opens the popup (same data-open as the ID)', () => {
  const badge = V.commentBadgeHtml(1234, 3);
  assert.match(badge, /^<button type="button" class="pt-cmt-badge" data-open="1234"/);
  assert.match(badge, /aria-label="3 comments — open quote"/);
  assert.match(V.commentBadgeHtml(1234, 1), /aria-label="1 comment — open quote"/);
});

test('a quote with no comments renders no badge', () => {
  assert.equal(V.commentBadgeHtml(1234, 0), '');
  assert.equal(V.commentBadgeHtml(1234, undefined), '');
  assert.ok(!V.rowHtml(Object.assign({}, FULL, { commentCount: 0 }), '').includes('pt-cmt-badge'));
});

test('the table still has 18 cells per row with a badge present', () => {
  const c = cells(V.rowHtml(Object.assign({}, FULL, { commentCount: 4 }), ''));
  assert.equal(c.length, 18);
  assert.equal(c[0], '12344', 'ID followed by the count');
});

test('comments section: loading state', () => {
  const html = V.commentsSectionHtml('loading', []);
  assert.match(html, /<div class="qs-section-title">Comments<\/div>/, 'no count while loading');
  assert.match(html, /Loading comments…/);
});

test('comments section: empty state stays visible with the prompt', () => {
  const html = V.commentsSectionHtml('ready', []);
  assert.match(html, /No comments yet — start the conversation below\./);
  assert.match(html, /<span class="qs-count"[^>]*>0<\/span>/);
  assert.ok(!html.includes('qs-thread'));
});

test('comments section: error state with a Retry link', () => {
  const html = V.commentsSectionHtml('error', []);
  assert.match(html, /Couldn't load comments/);
  assert.match(html, /<button type="button" class="qs-cm-retry" data-testid="qs-cm-retry">Retry<\/button>/);
});

test('comments section: thread in the given (oldest-first) order with count, author, date and rendered html', () => {
  const list = [
    { id: 1, user: 'rsantos', date: '04/02/2095 08:00:00', html: 'first' },
    { id: 2, user: 'jdoe <b>', date: '04/03/2095 09:15:00', html: 'Line one<br />\nLine two <span class="cm-mention">@rsantos</span>' },
  ];
  const html = V.commentsSectionHtml('ready', list);
  assert.match(html, /<span class="qs-count"[^>]*>2<\/span>/);
  assert.ok(html.indexOf('first') < html.indexOf('Line one'), 'oldest at the top');
  assert.ok(html.includes('jdoe &lt;b&gt;'), 'author is escaped');
  assert.ok(html.includes('<time class="qs-cm-time">04/03/2095 09:15:00</time>'));
  assert.ok(html.includes('<span class="cm-mention">@rsantos</span>'), 'server-rendered html is kept');
  assert.equal((html.match(/<li class="qs-cm"/g) || []).length, 2);
});

/* ---------- Multi-select Type of Bid / Designated User (bugs/pipeline-multiselect-filters.md) ---------- */

test('Type of Bid and Designated User filters start as empty arrays', () => {
  const f = V.EMPTY_FILTERS();
  assert.deepEqual(f.bidTypes, []);
  assert.deepEqual(f.users, []);
  assert.ok(!('bidType' in f) && !('user' in f), 'scalar keys are gone');
});

test('buildQuery emits bidTypes[] and users[] (encoded), one per selected value', () => {
  const f = Object.assign(V.EMPTY_FILTERS(), { bidTypes: ['IT', 'R&D Services'], users: ['7', '12'] });
  const q = V.buildQuery({ mode: 'year', year: 2026 }, f, 0);
  assert.ok(q.includes('bidTypes[]=IT&bidTypes[]=R%26D%20Services'));
  assert.ok(q.includes('users[]=7&users[]=12'));
  assert.ok(!/(^|&)bidType=/.test(q) && !/(^|&)user=/.test(q));
  const empty = V.buildQuery({ mode: 'year', year: 2026 }, V.EMPTY_FILTERS(), 0);
  assert.ok(!empty.includes('bidTypes') && !empty.includes('users'));
});

test('countFilters counts each multi-select array once, however many values', () => {
  const f = V.EMPTY_FILTERS();
  f.bidTypes = ['IT', 'Services', 'Construction'];
  assert.equal(V.countFilters(f), 1);
  f.users = ['1', '2'];
  assert.equal(V.countFilters(f), 2);
  f.statuses = ['bid'];
  assert.equal(V.countFilters(f), 3);
});

test('text summary: placeholder when empty, "A, B" up to two, "A +N more" beyond', () => {
  assert.equal(V.msTextSummary([], 'Any type'), '<span class="pt-ms-placeholder">Any type</span>');
  assert.equal(V.msTextSummary(['IT'], 'Any type'), '<span class="pt-ms-text" title="IT">IT</span>');
  assert.equal(V.msTextSummary(['IT', 'Services'], 'x'), '<span class="pt-ms-text" title="IT, Services">IT, Services</span>');
  assert.equal(V.msTextSummary(['IT', 'Services', 'A&B'], 'x'),
    '<span class="pt-ms-text" title="IT, Services, A&amp;B">IT</span><span class="pt-ms-more">+2 more</span>');
});

test('multi-select head reads "All … match" when empty and "N selected" otherwise', () => {
  assert.equal(V.msHead([], 'All types match'), 'All types match');
  assert.equal(V.msHead(['a', 'b'], 'All types match'), '2 selected');
});

/* ---- Remember filters + sort (bugs/remember-pipeline-table-filters.md) ---- */
const ALLOWED = {
  statuses: ['created', 'submitted', 'award'],
  bidTypes: ['IT', 'Services'],
  users: ['7', '12'],
  selects: { channel: ['SAM', 'GSA'], contractType: ['Uncategorized'], dueDate: ['today', 'week'], letterOfIntent: ['YES'], submissionMethod: ['PLATFORM'] },
  sortCols: ['internalDueDate', 'endDate', 'status'],
};

test('remembered filters + sort round-trip through serialize/restore', () => {
  const filters = Object.assign(V.EMPTY_FILTERS(), {
    quoteId: '1214', description: 'janitorial', emailCode: 'EM-1', channel: 'SAM', contractType: 'Uncategorized',
    statuses: ['submitted', 'award'], bidTypes: ['IT'], users: ['12'], dueDate: 'week',
    endDateFrom: '2026-01-01', endDateTo: '2026-02-01', submittedFrom: '2026-03-01', submittedTo: '2026-03-31',
    letterOfIntent: 'YES', submissionMethod: 'PLATFORM',
  });
  const sort = { col: 'endDate', dir: 'desc' };
  assert.deepEqual(V.restoreState(V.serializeState(filters, sort), ALLOWED), { filters, sort });
});

test('stale multi-select values (deactivated user, renamed bid type, removed status) are pruned', () => {
  const json = JSON.stringify({ filters: { statuses: ['submitted', 'gone'], bidTypes: ['Old Type', 'IT'], users: ['99', '7', 7] }, sort: { col: '', dir: 'asc' } });
  const { filters } = V.restoreState(json, ALLOWED);
  assert.deepEqual(filters.statuses, ['submitted']);
  assert.deepEqual(filters.bidTypes, ['IT']);
  assert.deepEqual(filters.users, ['7']);
});

test('unknown select value and bad sort col/dir fall back to defaults', () => {
  const r1 = V.restoreState(JSON.stringify({ filters: { channel: 'Retired', dueDate: 'yesterday' }, sort: { col: 'created', dir: 'desc' } }), ALLOWED);
  assert.equal(r1.filters.channel, '');
  assert.equal(r1.filters.dueDate, '');
  assert.deepEqual(r1.sort, { col: '', dir: 'asc' });
  const r2 = V.restoreState(JSON.stringify({ sort: { col: 'status', dir: 'sideways' } }), ALLOWED);
  assert.deepEqual(r2.sort, { col: '', dir: 'asc' });
});

test('wrongly-typed values and malformed dates are dropped', () => {
  const { filters } = V.restoreState(JSON.stringify({ filters: { quoteId: 42, statuses: 'submitted', endDateFrom: '01/02/2026', submittedTo: '2026-03-31' } }), ALLOWED);
  assert.equal(filters.quoteId, '');
  assert.deepEqual(filters.statuses, []);
  assert.equal(filters.endDateFrom, '');
  assert.equal(filters.submittedTo, '2026-03-31');
});

test('garbage / missing JSON restores the defaults', () => {
  const defaults = { filters: V.EMPTY_FILTERS(), sort: { col: '', dir: 'asc' } };
  [null, undefined, '', '{not json', '"a string"', '[1,2]', 'null'].forEach(j => assert.deepEqual(V.restoreState(j, ALLOWED), defaults));
});

test('unknown extra keys are ignored', () => {
  const { filters } = V.restoreState(JSON.stringify({ filters: { evil: 'x', __proto__: { y: 1 } }, page: 4 }), ALLOWED);
  assert.deepEqual(Object.keys(filters).sort(), Object.keys(V.EMPTY_FILTERS()).sort());
});

test('storage key is per user', () => {
  assert.equal(V.storageKey(12), 'rfq.pipelineTable.v1.12');
  assert.notEqual(V.storageKey(12), V.storageKey(7));
});

/* ---- Bid triage + Sources Sought: pipeline scope (features/bid-triage-sources-sought-intake.md) ---- */

test('scope key is per user', () => {
  assert.equal(V.scopeKey(7), 'rfq.pipelineScope.v1.7');
});

test('restoreScope keeps a known scope and falls back to all for anything else', () => {
  assert.equal(V.restoreScope('solicitation'), 'solicitation');
  assert.equal(V.restoreScope('sources_sought'), 'sources_sought');
  assert.equal(V.restoreScope('all'), 'all');
  ['ss', '', null, undefined, 42, '{"x":1}'].forEach(v => assert.equal(V.restoreScope(v), 'all'));
});

test('table query carries the scope only when it narrows', () => {
  const p = { mode: 'year', year: 2026 };
  assert.ok(!V.buildQuery(p, V.EMPTY_FILTERS(), 0).includes('scope='));
  assert.ok(!V.buildQuery(Object.assign({ scope: 'all' }, p), V.EMPTY_FILTERS(), 0).includes('scope='));
  assert.ok(V.buildQuery(Object.assign({ scope: 'sources_sought' }, p), V.EMPTY_FILTERS(), 0).includes('scope=sources_sought'));
});

test('Clear resets filters but the scope lives on the period, not in filters', () => {
  assert.equal('scope' in V.EMPTY_FILTERS(), false);
});

test('saved filters with the retired bid / submitted_ss status keys are pruned', () => {
  const allowed = { statuses: ['tbd', 'bid_decision', 'working_on_it', 'completed', 'submitted'], bidTypes: [], users: [], selects: {}, sortCols: [] };
  const json = JSON.stringify({ filters: { statuses: ['bid', 'submitted_ss', 'completed'] } });
  assert.deepEqual(V.restoreState(json, allowed).filters.statuses, ['completed']);
});
