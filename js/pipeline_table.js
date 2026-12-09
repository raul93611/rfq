/* =========================================================================
   Bid Pipeline Metrics — Table view controller (vanilla JS)
   Companion to pipeline_metrics.js. The Charts|Table toggle (owned by
   pipeline_metrics.js) calls window.PipelineTable.activate()/setPeriod();
   this file owns the filters, the paginated table, and the Quote Summary
   modal. Server-side filtered + paginated (25/page).
   ========================================================================= */

/* ---------- pure view helpers (no DOM; unit-tested in tests/js/pipeline_table.test.js) ---------- */
var PipelineTableView = (function () {
  'use strict';

  function EMPTY_FILTERS() {
    return { quoteId: '', description: '', channel: '', emailCode: '', statuses: [], bidTypes: [], contractType: '', users: [], dueDate: '', endDateFrom: '', endDateTo: '', submittedFrom: '', submittedTo: '', letterOfIntent: '', submissionMethod: '' };
  }

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c];
    });
  }

  var DASH = '<span class="pt-null">—</span>';
  function tag(v) { return v ? '<span class="pt-tag">' + esc(v) + '</span>' : DASH; }
  function text(v) { return v ? esc(v) : DASH; }

  function countFilters(f) {
    var n = 0;
    if (f.quoteId.trim()) n++;
    if (f.description.trim()) n++;
    if (f.channel) n++;
    if (f.emailCode.trim()) n++;
    if (f.statuses.length) n++;
    if (f.bidTypes.length) n++;
    if (f.contractType) n++;
    if (f.users.length) n++;
    if (f.dueDate) n++;
    if (f.endDateFrom || f.endDateTo) n++;
    if (f.submittedFrom || f.submittedTo) n++;
    if (f.letterOfIntent) n++;
    if (f.submissionMethod) n++;
    return n;
  }

  /** Header click cycle for one sortable column: none -> asc -> desc -> none. Another column starts at asc. */
  function nextSort(sort, col) {
    if (sort.col !== col) return { col: col, dir: 'asc' };
    if (sort.dir === 'asc') return { col: col, dir: 'desc' };
    return { col: '', dir: 'asc' };
  }

  function buildQuery(p, f, page, sort) {
    var q = ['mode=' + p.mode, 'year=' + p.year, 'page=' + page];
    if (sort && sort.col) { q.push('sort=' + encodeURIComponent(sort.col)); q.push('dir=' + sort.dir); }
    if (p.mode === 'quarter') q.push('quarter=' + p.quarter);
    if (p.mode === 'month') q.push('month=' + p.month);
    if (p.mode === 'custom') { q.push('from=' + encodeURIComponent(p.from || '')); q.push('to=' + encodeURIComponent(p.to || '')); }
    if (p.scope && p.scope !== 'all') q.push('scope=' + encodeURIComponent(p.scope));
    if (f.quoteId.trim()) q.push('quoteId=' + encodeURIComponent(f.quoteId.trim()));
    if (f.description.trim()) q.push('description=' + encodeURIComponent(f.description.trim()));
    if (f.channel) q.push('channel=' + encodeURIComponent(f.channel));
    if (f.emailCode.trim()) q.push('emailCode=' + encodeURIComponent(f.emailCode.trim()));
    if (f.contractType) q.push('contractType=' + encodeURIComponent(f.contractType));
    if (f.dueDate) q.push('dueDate=' + encodeURIComponent(f.dueDate));
    if (f.endDateFrom) q.push('endDateFrom=' + encodeURIComponent(f.endDateFrom));
    if (f.endDateTo) q.push('endDateTo=' + encodeURIComponent(f.endDateTo));
    if (f.submittedFrom) q.push('submittedFrom=' + encodeURIComponent(f.submittedFrom));
    if (f.submittedTo) q.push('submittedTo=' + encodeURIComponent(f.submittedTo));
    if (f.letterOfIntent) q.push('letterOfIntent=' + encodeURIComponent(f.letterOfIntent));
    if (f.submissionMethod) q.push('submissionMethod=' + encodeURIComponent(f.submissionMethod));
    f.statuses.forEach(function (k) { q.push('statuses[]=' + encodeURIComponent(k)); });
    f.bidTypes.forEach(function (k) { q.push('bidTypes[]=' + encodeURIComponent(k)); });
    f.users.forEach(function (k) { q.push('users[]=' + encodeURIComponent(k)); });
    return q.join('&');
  }

  /** Multi-select menu header: "All … match" when nothing is picked, else "N selected". */
  function msHead(sel, allText) {
    return sel.length === 0 ? allText : (sel.length + ' selected');
  }

  /** Plain-text trigger summary (Type of Bid, Users): "A, B" up to two, "A +N more" beyond. */
  function msTextSummary(labels, placeholder) {
    if (labels.length === 0) return '<span class="pt-ms-placeholder">' + esc(placeholder) + '</span>';
    var all = esc(labels.join(', '));
    if (labels.length <= 2) return '<span class="pt-ms-text" title="' + all + '">' + all + '</span>';
    return '<span class="pt-ms-text" title="' + all + '">' + esc(labels[0]) + '</span><span class="pt-ms-more">+' + (labels.length - 1) + ' more</span>';
  }

  /** One <tr>. `pill` is the status pill markup (built from the page's status palette). */
  function rowHtml(b, pill) {
    return '<tr data-row="' + esc(b.id) + '">'
      + '<td class="pt-td-id pt-sticky"><span class="pt-id-cell"><button type="button" class="pt-idlink" data-open="' + esc(b.id) + '">' + esc(b.id) + '</button>'
      + commentBadgeHtml(b.id, b.commentCount) + '</span></td>'
      + '<td class="pt-td-mono">' + esc(b.created) + '</td>'
      + '<td class="pt-td-desc">' + (b.description ? '<div class="pt-desc" title="' + esc(b.description) + '">' + esc(b.description) + '</div>' : DASH) + '</td>'
      + '<td class="pt-td-ellip" title="' + esc(b.channel) + '">' + text(b.channel) + '</td>'
      + '<td class="pt-td-mono" title="' + esc(b.emailCode) + '">' + esc(b.emailCode) + '</td>'
      + '<td>' + pill + '</td>'
      + '<td class="pt-td-mono">' + esc(b.internalDueDate) + '</td>'
      + '<td class="pt-td-mono">' + esc(b.endDate) + '</td>'
      + '<td class="pt-td-mono">' + esc(b.submitted) + '</td>'
      + '<td class="pt-td-ellip" title="' + esc(b.bidType) + '">' + esc(b.bidType) + '</td>'
      + '<td class="pt-td-ellip" title="' + esc(b.typeOfContract) + '">' + esc(b.typeOfContract) + '</td>'
      + '<td>' + tag(b.qa) + '</td>'
      + '<td class="pt-td-mono">' + text(b.qaDeadline) + '</td>'
      + '<td>' + tag(b.resumes) + '</td>'
      + '<td>' + tag(b.letterOfIntent) + '</td>'
      + '<td>' + tag(b.siteVisit) + '</td>'
      + '<td>' + tag(b.submissionMethod) + '</td>'
      + '<td class="pt-td-ellip" title="' + esc(b.user) + '">' + esc(b.user) + '</td>'
      + '</tr>';
  }

  /** 💬 + count after the Quote ID; nothing at 0. Opens the popup via the same data-open as the ID. */
  function commentBadgeHtml(id, count) {
    count = parseInt(count, 10) || 0;
    if (count <= 0) return '';
    var noun = count === 1 ? 'comment' : 'comments';
    return '<button type="button" class="pt-cmt-badge" data-open="' + esc(id) + '" data-testid="pt-cmt-badge-' + esc(id) + '"'
      + ' aria-label="' + count + ' ' + noun + ' — open quote" title="' + count + ' ' + noun + '">'
      + '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20.5l1.4-4.6A8 8 0 1 1 21 12z"/></svg>'
      + count + '</button>';
  }

  /**
   * Inner HTML of the popup's Comments section. state: 'loading' | 'error' | 'ready'.
   * `comments` is oldest-first from get_quote_comments; `html` is already escaped + rendered
   * server-side (render_comment_text), author/date are escaped here.
   */
  function commentsSectionHtml(state, comments) {
    var list = comments || [];
    var title = '<div class="qs-section-title">Comments' + (state === 'ready' ? ' <span class="qs-count" data-testid="qs-cm-count">' + list.length + '</span>' : '') + '</div>';
    if (state === 'loading') return title + '<div class="qs-cm-state">Loading comments…</div>';
    if (state === 'error') {
      return title + '<div class="qs-cm-state is-error">Couldn\'t load comments. <button type="button" class="qs-cm-retry" data-testid="qs-cm-retry">Retry</button></div>';
    }
    if (list.length === 0) return title + '<div class="qs-cm-state">No comments yet — start the conversation below.</div>';
    return title + '<div class="qs-thread-wrap"><ol class="qs-thread" aria-label="Comments, oldest first">'
      + list.map(function (c) {
          return '<li class="qs-cm" data-testid="qs-cm-' + esc(c.id) + '"><div class="qs-cm-meta">'
            + '<span class="qs-cm-author">' + esc(c.user) + '</span><time class="qs-cm-time">' + esc(c.date) + '</time></div>'
            + '<div class="qs-cm-text">' + c.html + '</div></li>';
        }).join('')
      + '</ol></div>';
  }

  /** Empty state spanning `colspan` columns; `width` pins it to the visible part of the scroller. */
  function emptyRowHtml(colspan, anyFilters, width) {
    return '<tr><td colspan="' + colspan + '" class="pt-td-empty"><div class="pt-empty"' + (width ? ' style="width:' + width + 'px"' : '') + '>'
      + '<div class="pt-empty-ico"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="M7 14l3-3 3 2 4-5" opacity="0.45"/></svg></div>'
      + '<div class="pt-empty-title">No data for this period</div>'
      + '<div class="pt-empty-sub">' + (anyFilters ? 'Try removing a filter, or a different period.' : 'Try a different year, quarter, or month.') + '</div>'
      + '</div></td></tr>';
  }

  /* ---- remembered filters + sort (localStorage, per user) ---- */
  var MULTI_KEYS = ['statuses', 'bidTypes', 'users'];
  var SELECT_KEYS = ['channel', 'contractType', 'dueDate', 'letterOfIntent', 'submissionMethod'];
  var DATE_KEYS = ['endDateFrom', 'endDateTo', 'submittedFrom', 'submittedTo'];
  var TEXT_KEYS = ['quoteId', 'description', 'emailCode'];

  function storageKey(userId) { return 'rfq.pipelineTable.v1.' + userId; }

  /* ---- pipeline scope (Solicitation | Sources Sought), shared with pipeline_metrics.js ---- */
  var SCOPES = ['all', 'solicitation', 'sources_sought'];
  function scopeKey(userId) { return 'rfq.pipelineScope.v1.' + userId; }
  /** A saved scope value the page still offers, else 'all'. */
  function restoreScope(value) { return SCOPES.indexOf(value) >= 0 ? value : 'all'; }

  function serializeState(filters, sort) { return JSON.stringify({ filters: filters, sort: sort }); }

  /**
   * Parses a saved state, keeping only what the page can still show: multi-select values must be
   * in allowed.{statuses,bidTypes,users}, select values among allowed.selects[key], dates
   * YYYY-MM-DD, sort.col in allowed.sortCols. Anything else falls back to its default.
   */
  function restoreState(json, allowed) {
    var out = { filters: EMPTY_FILTERS(), sort: { col: '', dir: 'asc' } };
    var saved;
    try { saved = JSON.parse(json); } catch (e) { return out; }
    if (!saved || typeof saved !== 'object' || Array.isArray(saved)) return out;
    var f = saved.filters && typeof saved.filters === 'object' ? saved.filters : {};
    var has = function (k) { return Object.prototype.hasOwnProperty.call(f, k); };
    var str = function (v) { return typeof v === 'string'; };

    TEXT_KEYS.forEach(function (k) { if (has(k) && str(f[k])) out.filters[k] = f[k]; });
    DATE_KEYS.forEach(function (k) { if (has(k) && str(f[k]) && /^\d{4}-\d{2}-\d{2}$/.test(f[k])) out.filters[k] = f[k]; });
    SELECT_KEYS.forEach(function (k) {
      var opts = (allowed.selects && allowed.selects[k]) || [];
      if (has(k) && str(f[k]) && opts.indexOf(f[k]) >= 0) out.filters[k] = f[k];
    });
    MULTI_KEYS.forEach(function (k) {
      if (!has(k) || !Array.isArray(f[k])) return;
      var ok = allowed[k] || [];
      out.filters[k] = f[k].filter(function (v, i, a) { return str(v) && ok.indexOf(v) >= 0 && a.indexOf(v) === i; });
    });

    var s = saved.sort;
    if (s && str(s.col) && (allowed.sortCols || []).indexOf(s.col) >= 0 && (s.dir === 'asc' || s.dir === 'desc')) {
      out.sort = { col: s.col, dir: s.dir };
    }
    return out;
  }

  return { SCOPES: SCOPES, scopeKey: scopeKey, restoreScope: restoreScope, EMPTY_FILTERS: EMPTY_FILTERS, esc: esc, storageKey: storageKey, serializeState: serializeState, restoreState: restoreState, SELECT_KEYS: SELECT_KEYS, countFilters: countFilters, nextSort: nextSort, buildQuery: buildQuery, rowHtml: rowHtml, emptyRowHtml: emptyRowHtml, commentBadgeHtml: commentBadgeHtml, commentsSectionHtml: commentsSectionHtml, msHead: msHead, msTextSummary: msTextSummary };
})();

if (typeof module !== 'undefined' && module.exports) {
  module.exports = PipelineTableView;
}

/* ---------- DOM controller ---------- */
(function () {
  'use strict';
  if (typeof window === 'undefined') return;
  var CFG = window.PM_CONFIG;
  if (!CFG) return;
  var V = PipelineTableView;

  var $  = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };

  var STATUSES = window.PM_STATUSES || [];
  var STATUS_BY_KEY = {};
  STATUSES.forEach(function (s) { STATUS_BY_KEY[s.key] = s; });

  var EMPTY_FILTERS = V.EMPTY_FILTERS;
  var esc = V.esc;

  var st = {
    period: null,
    filters: EMPTY_FILTERS(),
    page: 0,
    sort: { col: '', dir: 'asc' },   // server-side; not a filter, so Clear filters leaves it alone
    total: 0,
    rows: [],
    token: 0,
    ready: false,
    openId: null   // id of the quote whose modal is open, or null
  };

  /* ---------- formatting ---------- */
  function fmtMoneyFull(n) { return '$' + Math.round(n || 0).toLocaleString('en-US'); }
  function statusPill(key) {
    var s = STATUS_BY_KEY[key];
    if (!s) return '';
    return '<span class="pt-pill" style="--c:' + s.color + '"><span class="pt-pill-dot"></span>' + esc(s.label) + '</span>';
  }
  /* ---------- filter helpers ---------- */
  function countFilters() { return V.countFilters(st.filters); }
  function buildQuery() { return V.buildQuery(st.period, st.filters, st.page, st.sort); }

  /* ---------- fetch + render ---------- */
  function fetchRows() {
    var token = ++st.token;
    $('#pt-card-sub').textContent = 'Loading…';
    fetch(CFG.tableUrl + '?' + buildQuery(), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (token !== st.token) return;
        st.rows = res.rows || [];
        st.total = res.total || 0;
        st.page = res.page || 0;
        renderTable();
      })
      .catch(function () { if (token === st.token) $('#pt-card-sub').textContent = 'Failed to load quotes.'; });
  }

  function renderTable() {
    var tbody = $('#pt-tbody');
    var anyFilters = countFilters() > 0;
    $('#pt-card-sub').textContent = st.total + (st.total === 1 ? ' quote' : ' quotes') + ' in this period';

    if (st.rows.length === 0) {
      var wrap = $('.pt-table-wrap');
      tbody.innerHTML = V.emptyRowHtml($('.pt-table thead tr').cells.length, anyFilters, wrap ? wrap.clientWidth : 0);
    } else {
      tbody.innerHTML = st.rows.map(function (b) { return V.rowHtml(b, statusPill(b.status)); }).join('');
    }
    renderPager();
    renderFilterFoot();
  }

  function renderPager() {
    var host = $('#pt-pager');
    if (st.total === 0) { host.innerHTML = ''; return; }
    var pages = Math.max(1, Math.ceil(st.total / 25));
    var from = st.page * 25 + 1, to = Math.min(st.total, (st.page + 1) * 25);
    var nums = [], win = 2;
    for (var i = 0; i < pages; i++) {
      if (i === 0 || i === pages - 1 || (i >= st.page - win && i <= st.page + win)) nums.push(i);
      else if (nums[nums.length - 1] !== '…') nums.push('…');
    }
    var btns = nums.map(function (n) {
      return n === '…' ? '<span class="pt-page-gap">…</span>'
        : '<button class="pt-page-btn ' + (n === st.page ? 'is-active' : '') + '" data-page="' + n + '">' + (n + 1) + '</button>';
    }).join('');
    host.className = 'pt-pager-bar';
    host.innerHTML = '<div class="pt-pager-meta">Showing <strong>' + from + '–' + to + '</strong> of <strong>' + st.total + '</strong> · 25 per page</div>'
      + '<div class="pt-pager">'
      + '<button class="pt-page-btn" data-page="' + (st.page - 1) + '" ' + (st.page === 0 ? 'disabled' : '') + ' aria-label="Previous page">‹</button>'
      + btns
      + '<button class="pt-page-btn" data-page="' + (st.page + 1) + '" ' + (st.page >= pages - 1 ? 'disabled' : '') + ' aria-label="Next page">›</button>'
      + '</div>';
  }

  function renderFilterFoot() {
    var n = countFilters();
    $('#pt-filters-count').textContent = n === 0 ? 'No filters applied' : (n + ' filter' + (n === 1 ? '' : 's') + ' applied');
    $('#pt-clear').disabled = n === 0;
  }

  /* ---------- checkbox multi-selects (Status, Type of Bid, Designated User) ---------- */
  var CHECK_SVG = '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
  var multiSelects = [];

  /**
   * Builds one checkbox multi-select into `cfg.host`, bound to the array st.filters[cfg.key].
   * Everything is scoped to the host (no global ids). cfg: { host, key, options:[{key,label,color?}],
   * headAll, summarize(selectedKeys) -> trigger HTML }. Returns { sync }.
   */
  function buildMultiSelect(cfg) {
    var host = cfg.host;
    if (!host) return null;
    host.innerHTML =
      '<button type="button" class="pt-input pt-ms-trigger" aria-haspopup="true" aria-expanded="false">'
      + '<span class="pt-ms-summary"></span>'
      + '<svg class="pt-ms-caret" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>'
      + '</button>'
      + '<div class="pt-ms-menu" hidden>'
      + '<div class="pt-ms-menu-head"><span class="pt-ms-head"></span><button type="button" class="pt-ms-clear">Clear</button></div>'
      + '<div class="pt-ms-list">'
      + cfg.options.map(function (o) {
          return '<button type="button" class="pt-ms-opt" data-key="' + esc(o.key) + '">'
            + '<span class="pt-ms-check"></span>'
            + (o.color ? '<span class="pt-ms-dot" style="background:' + o.color + '"></span>' : '')
            + '<span class="pt-ms-label">' + esc(o.label) + '</span></button>';
        }).join('')
      + '</div></div>';

    var trigger = $('.pt-ms-trigger', host), menu = $('.pt-ms-menu', host);
    function setOpen(open) {
      menu.hidden = !open;
      trigger.classList.toggle('is-open', open);
      trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    trigger.addEventListener('click', function () { setOpen(menu.hidden); });
    $('.pt-ms-clear', host).addEventListener('click', function () { st.filters[cfg.key] = []; sync(); onFilterChange(); });
    $$('.pt-ms-opt', menu).forEach(function (opt) {
      opt.addEventListener('click', function () {
        var k = opt.dataset.key, arr = st.filters[cfg.key], i = arr.indexOf(k);
        if (i >= 0) arr.splice(i, 1); else arr.push(k);
        sync(); onFilterChange();
      });
    });

    function sync() {
      var sel = st.filters[cfg.key];
      $$('.pt-ms-opt', menu).forEach(function (opt) {
        var on = sel.indexOf(opt.dataset.key) >= 0, check = opt.querySelector('.pt-ms-check');
        opt.classList.toggle('is-on', on);
        check.classList.toggle('is-on', on);
        check.innerHTML = on ? CHECK_SVG : '';
      });
      $('.pt-ms-head', host).textContent = V.msHead(sel, cfg.headAll);
      $('.pt-ms-summary', host).innerHTML = cfg.summarize(sel);
    }
    return { host: host, menu: menu, setOpen: setOpen, sync: sync };
  }

  function buildMultiSelects() {
    var userName = {};
    (window.PM_USERS || []).forEach(function (u) { userName[String(u.id)] = u.name; });
    multiSelects = [
      buildMultiSelect({
        host: $('#pt-status-ms'), key: 'statuses', headAll: 'All statuses match',
        options: STATUSES,
        summarize: function (sel) {
          if (sel.length === 0) return '<span class="pt-ms-placeholder">Any status</span>';
          if (sel.length <= 2) return '<span class="pt-ms-pills">' + sel.map(statusPill).join('') + '</span>';
          return '<span class="pt-ms-pills">' + statusPill(sel[0]) + '<span class="pt-ms-more">+' + (sel.length - 1) + ' more</span></span>';
        }
      }),
      buildMultiSelect({
        host: $('#pt-bidtype-ms'), key: 'bidTypes', headAll: 'All types match',
        options: (window.PM_BID_TYPES || []).map(function (t) { return { key: t, label: t }; }),
        summarize: function (sel) { return V.msTextSummary(sel, 'Any type'); }
      }),
      buildMultiSelect({
        host: $('#pt-user-ms'), key: 'users', headAll: 'All users match',
        options: (window.PM_USERS || []).map(function (u) { return { key: String(u.id), label: u.name }; }),
        summarize: function (sel) { return V.msTextSummary(sel.map(function (k) { return userName[k] || k; }), 'Any user'); }
      })
    ].filter(Boolean);
  }

  // One outside-click listener closes whichever multi-select menu is open.
  function closeMultiSelectsOutside(e) {
    multiSelects.forEach(function (m) {
      if (!m.menu.hidden && !m.host.contains(e.target)) m.setOpen(false);
    });
  }

  function syncMultiSelects() { multiSelects.forEach(function (m) { m.sync(); }); }

  /* ---------- remembered filters + sort (per user, this browser) ---------- */
  // Storage access is wrapped: private mode / quota errors must never break the page.
  var STORE_KEY = V.storageKey(CFG.userId || 0);
  function saveState() {
    try { window.localStorage.setItem(STORE_KEY, V.serializeState(st.filters, st.sort)); } catch (e) { /* ignore */ }
  }
  function restoreSavedState() {
    var json = null;
    try { json = window.localStorage.getItem(STORE_KEY); } catch (e) { return; }
    if (!json) return;
    var selects = {};
    V.SELECT_KEYS.forEach(function (k) {
      var el = document.getElementById('pt-f-' + k);
      selects[k] = el ? $$('option', el).map(function (o) { return o.value; }).filter(Boolean) : [];
    });
    var saved = V.restoreState(json, {
      statuses: STATUSES.map(function (s) { return s.key; }),
      bidTypes: window.PM_BID_TYPES || [],
      users: (window.PM_USERS || []).map(function (u) { return String(u.id); }),
      selects: selects,
      sortCols: $$('.pt-table th[data-sort]').map(function (th) { return th.dataset.sort; })
    });
    st.filters = saved.filters;
    st.sort = saved.sort;
    syncInputs();
  }

  // Plain text/select/date inputs mirror st.filters (multi-selects sync themselves).
  function syncInputs() {
    Object.keys(st.filters).forEach(function (key) {
      var el = document.getElementById('pt-f-' + key);
      if (el && !Array.isArray(st.filters[key])) el.value = st.filters[key];
    });
  }

  /* ---------- filter wiring ---------- */
  var debounceTimer = null;
  function onFilterChange(immediate) {
    saveState();
    st.page = 0;
    if (immediate) { fetchRows(); return; }
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(fetchRows, 250);
  }

  function wireFilters() {
    var map = { 'pt-f-quoteId': 'quoteId', 'pt-f-emailCode': 'emailCode', 'pt-f-description': 'description' };
    Object.keys(map).forEach(function (id) {
      var el = document.getElementById(id);
      if (el) el.addEventListener('input', function () { st.filters[map[id]] = el.value; onFilterChange(); });
    });
    ['pt-f-channel', 'pt-f-contractType', 'pt-f-dueDate', 'pt-f-endDateFrom', 'pt-f-endDateTo', 'pt-f-submittedFrom', 'pt-f-submittedTo', 'pt-f-letterOfIntent', 'pt-f-submissionMethod'].forEach(function (id) {
      var el = document.getElementById(id), key = id.replace('pt-f-', '');
      if (el) el.addEventListener('change', function () { st.filters[key] = el.value; onFilterChange(true); });
    });
    var clear = $('#pt-clear');
    if (clear) clear.addEventListener('click', function () {
      st.filters = EMPTY_FILTERS();
      syncInputs();
      syncMultiSelects();
      onFilterChange(true);
    });
  }

  /* ---------- Quote Summary modal ---------- */
  var DOC_COLOR = { pdf: '#dc2626', xlsx: '#16a34a', xls: '#16a34a', docx: '#2563eb', doc: '#2563eb' };
  function docColor(name) { var ext = String(name).split('.').pop().toLowerCase(); return DOC_COLOR[ext] || '#5a6a7e'; }

  function openModal(id) {
    var b = st.rows.filter(function (r) { return r.id === id; })[0];
    if (!b) return;
    st.openId = id;

    $('#qs-modal').innerHTML =
      '<div class="qs-head"><div class="qs-head-main">'
      + '<div class="qs-eyebrow"><span class="qs-code">' + esc(b.code) + '</span><span class="qs-eyebrow-sep">·</span>Quote #' + esc(b.id) + '</div>'
      + '<a class="qs-title qs-title-link" id="qs-title" href="' + CFG.editBase + b.id + '" target="_blank" rel="noopener noreferrer" title="Open quote #' + esc(b.id) + ' in a new tab">'
      + '<span class="qs-title-num">' + esc(b.id) + '</span>'
      + '<svg class="qs-title-ext" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>'
      + '</a>'
      + '<div class="qs-desc">' + esc(b.name) + '</div></div>'
      + '<button class="qs-close" id="qs-close" aria-label="Close"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button></div>'
      + '<div class="qs-body">'
      + '<div class="qs-amount-row"><div class="qs-amount-block"><div class="qs-amount-label">Total amount</div><div class="qs-amount">' + fmtMoneyFull(b.value) + '</div></div></div>'
      + '<div id="qs-docs-host"></div>'
      + '<div class="qs-section"><div class="qs-section-title">Details</div><div class="qs-fields">'
      + '<div class="qs-field"><span class="qs-field-label">Status</span><span class="qs-field-val">' + statusPill(b.status) + '</span></div>'
      + '<div class="qs-field"><span class="qs-field-label">Designated User</span><span class="qs-field-val">' + esc(b.user) + '</span></div>'
      + '<div class="qs-field"><span class="qs-field-label">Channel</span><span class="qs-field-val">' + esc(b.channel) + '</span></div>'
      + '<div class="qs-field"><span class="qs-field-label">Type of Bid</span><span class="qs-field-val">' + esc(b.bidType) + '</span></div>'
      + '<div class="qs-field"><span class="qs-field-label">Type of Contract</span><span class="qs-field-val">' + esc(b.typeOfContract) + '</span></div>'
      + '<div class="qs-field"><span class="qs-field-label">Created</span><span class="qs-field-val">' + esc(b.created) + '</span></div>'
      + '</div></div>'
      + '<div class="qs-section" id="qs-comments" data-testid="qs-comments"></div>'
      + '</div>'
      + '<div class="qs-foot">'
      + '<div class="qs-comment">'
      + '<textarea class="qs-comment-input" id="comment_rfq" rows="1" placeholder="Post a comment… use @ to mention"></textarea>'
      + '<button class="qs-send" id="qs-send" disabled aria-label="Post comment"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg></button>'
      + '</div></div>';

    $('#qs-scrim').hidden = false;
    document.documentElement.classList.add('qs-open'); // no page scroll behind the popup
    $('#qs-close').addEventListener('click', closeModal);
    loadModalDocs(b.id);
    loadModalComments(b.id);
    $('#qs-comments').addEventListener('click', function (e) {
      if (e.target.closest('.qs-cm-retry')) loadModalComments(b.id);
    });

    var ta = $('#comment_rfq'), send = $('#qs-send');
    ta.addEventListener('input', function () { send.disabled = !ta.value.trim(); });
    send.addEventListener('click', function () { postComment(b.id, ta, send); });
    ta.addEventListener('keydown', function (e) {
      // Enter posts, unless the @mention popup is handling it
      var pop = document.querySelector('.cm-mention-pop');
      var popOpen = pop && pop.style.display !== 'none';
      if (e.key === 'Enter' && !e.shiftKey && !popOpen) { e.preventDefault(); if (ta.value.trim()) postComment(b.id, ta, send); }
    });
    if (window.MentionAutocomplete) window.MentionAutocomplete.attach(ta);
    ta.focus();
  }

  function closeModal() {
    $('#qs-scrim').hidden = true; $('#qs-modal').innerHTML = ''; st.openId = null;
    document.documentElement.classList.remove('qs-open');
  }

  // Real attached documents = the files on disk under documentos/<id>/ (same source as the
  // quote page), fetched on open. Each row is a download link. NOT rfq.file_document (that's
  // a checklist field, not the uploaded files).
  function loadModalDocs(id) {
    var host = document.getElementById('qs-docs-host');
    if (!host) return;
    fetch(CFG.filesUrl + id, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (st.openId !== id) return; // modal changed/closed while loading
        var files = (res && res.files) || [];
        files.sort(function (a, b) { return a.toLowerCase().localeCompare(b.toLowerCase()); });
        if (files.length === 0) { host.innerHTML = ''; return; }
        host.className = 'qs-section';
        host.innerHTML = '<div class="qs-section-title">Attached documents <span class="qs-count">' + files.length + '</span></div>'
          + '<div class="qs-docs">' + files.map(function (f) {
              var url = CFG.docsBase + id + '/' + encodeURIComponent(f);
              return '<a class="qs-doc" href="' + url + '" download title="Download ' + esc(f) + '">'
                + '<span class="qs-doc-ico" style="--dc:' + docColor(f) + '"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></span>'
                + '<span class="qs-doc-name">' + esc(f) + '</span>'
                + '<span class="qs-doc-dl"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg></span>'
                + '</a>';
            }).join('') + '</div>';
      })
      .catch(function () { if (st.openId === id) host.innerHTML = ''; });
  }

  // The popup's comment thread, oldest first, opened scrolled to the newest. `smooth` glides to
  // the bottom after a post. Guarded by st.openId like loadModalDocs.
  function loadModalComments(id, smooth) {
    var host = document.getElementById('qs-comments');
    if (!host) return;
    var hadThread = !!host.querySelector('.qs-thread');
    if (!hadThread) host.innerHTML = V.commentsSectionHtml('loading');
    fetch(CFG.commentsUrl + id, { credentials: 'same-origin' })
      .then(function (r) { return r.json().then(function (res) { if (!r.ok || !res || !Array.isArray(res.comments)) throw new Error('bad response'); return res.comments; }); })
      .then(function (comments) {
        if (st.openId !== id) return; // modal changed/closed while loading
        host.innerHTML = V.commentsSectionHtml('ready', comments);
        setRowCommentCount(id, comments.length);
        var list = host.querySelector('.qs-thread');
        if (!list) return;
        var wrap = list.parentNode;
        var syncShade = function () { wrap.classList.toggle('has-above', list.scrollTop > 2); };
        list.addEventListener('scroll', syncShade, { passive: true });
        if (smooth && list.scrollTo) {
          list.scrollTop = Math.max(0, list.scrollHeight - list.clientHeight - 200);
          list.scrollTo({ top: list.scrollHeight, behavior: 'smooth' });
        } else {
          list.scrollTop = list.scrollHeight;
        }
        syncShade();
      })
      .catch(function () { if (st.openId === id) host.innerHTML = V.commentsSectionHtml('error'); });
  }

  // Keep the row's 💬 badge (and the cached row) in step with the thread, without a table reload.
  function setRowCommentCount(id, count) {
    var row = st.rows.filter(function (r) { return r.id === id; })[0];
    var tr = document.querySelector('#pt-tbody tr[data-row="' + id + '"]');
    if (!row || row.commentCount === count) return;
    row.commentCount = count;
    if (tr) tr.outerHTML = V.rowHtml(row, statusPill(row.status));
  }

  function postComment(id, ta, send) {
    var text = ta.value.trim();
    if (!text) return;
    send.disabled = true;
    var body = new FormData();
    body.append('guardar_comment', '1');
    body.append('id_rfq', String(id));
    body.append('comment_rfq', text);
    body.append('place', 'quote');
    // Reuses the exact quote-page comment endpoint: same validation, @mention parsing,
    // recipient logic and notifications. It redirects on success; we ignore the response.
    // The new comment appearing in the reloaded thread is the confirmation.
    fetch(CFG.commentUrl, { method: 'POST', credentials: 'same-origin', body: body })
      .then(function () {
        ta.value = '';
        if (st.openId === id) loadModalComments(id, true);
      })
      .catch(function () {})
      .finally(function () { send.disabled = true; });
  }

  /* ---------- sortable date headers ---------- */
  function syncSortHeaders() {
    $$('.pt-table th[data-sort]').forEach(function (th) {
      var on = th.dataset.sort === st.sort.col;
      th.setAttribute('aria-sort', on ? (st.sort.dir === 'desc' ? 'descending' : 'ascending') : 'none');
    });
  }

  function onSortHeader(th) {
    st.sort = V.nextSort(st.sort, th.dataset.sort);
    saveState();
    st.page = 0;
    syncSortHeaders();
    fetchRows();
  }

  /* ---------- delegated table clicks ---------- */
  function wireTable() {
    var thead = $('.pt-table thead');
    thead.addEventListener('click', function (e) {
      var th = e.target.closest('th[data-sort]');
      if (th) onSortHeader(th);
    });
    thead.addEventListener('keydown', function (e) {
      var th = e.target.closest('th[data-sort]');
      if (th && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); onSortHeader(th); }
    });
    $('#pt-tbody').addEventListener('click', function (e) {
      var open = e.target.closest('[data-open]');
      if (open) { openModal(parseInt(open.dataset.open, 10)); return; }
    });
    $('#pt-pager').addEventListener('click', function (e) {
      var b = e.target.closest('[data-page]');
      if (b && !b.disabled) { st.page = parseInt(b.dataset.page, 10); fetchRows(); }
    });
    // Shadow on the pinned Quote ID column once the table is scrolled sideways.
    var wrap = $('.pt-table-wrap');
    if (wrap) wrap.addEventListener('scroll', function () { wrap.classList.toggle('is-scrolled', wrap.scrollLeft > 0); }, { passive: true });
    $('#qs-scrim').addEventListener('mousedown', function (e) { if (e.target === $('#qs-scrim')) closeModal(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !$('#qs-scrim').hidden) closeModal(); });
  }

  function ensureReady() {
    if (st.ready) return;
    st.ready = true;
    restoreSavedState();
    buildMultiSelects();
    syncMultiSelects();
    syncSortHeaders();
    renderFilterFoot();
    document.addEventListener('mousedown', closeMultiSelectsOutside);
    wireFilters();
    wireTable();
  }

  /* ---------- public API (called by pipeline_metrics.js) ---------- */
  window.PipelineTable = {
    activate: function (period) {
      ensureReady();
      st.period = period;
      st.page = 0;
      fetchRows();
    },
    setPeriod: function (period) {
      st.period = period;
      st.page = 0;
      fetchRows();
    }
  };
})();
