# Remember Pipeline Table View filters and sort

The Bid Pipeline → Table view forgets every filter and the sort on each page load; users want the browser to remember them.

**Status:** planned

## Steps to reproduce

1. Open Bid Pipeline → Table view.
2. Set filters (Status, Type of Bid, Designated User, dates, Quote ID, …) and sort by a header (Internal Due Date / End Date / Status).
3. Reload the page, or navigate away and come back.

## Expected vs actual

- **Expected:** the same filters and sort are applied and reflected in the controls (inputs, multi-select summaries, sort arrows, filter-count badge).
- **Actual:** everything resets to defaults.

## Severity

Minor — usability enhancement requested by users; not a regression (state has never been persisted).

## Investigation

- All table state lives in the in-memory `st` object in `js/pipeline_table.js` (~L182-192): `filters: EMPTY_FILTERS()`, `sort: { col: '', dir: 'asc' }`. Nothing is persisted; no file in `js/` uses `localStorage`.
- Every state change goes through one of three choke points — natural save hooks:
  - `onFilterChange()` (~L359) — text inputs, selects/dates, multi-select toggles and their per-widget Clear.
  - The `#pt-clear` handler in `wireFilters()` (~L376) — resets filters only (sort deliberately kept).
  - `onSortHeader()` (~L545).
- Controls are already re-rendered from `st`: multi-selects via `syncMultiSelects()`, sort headers via `syncSortHeaders()`, plain inputs by `document.getElementById('pt-f-' + key)` (same pattern the Clear handler uses), footer via `renderFilterFoot()`.
- `ensureReady()` (~L578) runs once, before the first `fetchRows()` in `PipelineTable.activate()` — the restore point.
- Persisted values can go stale (user deactivated → missing from `PM_USERS`, bid type renamed → missing from `PM_BID_TYPES`, status key removed from `STATUSES`, sort column removed from `PipelineTableRepository::SORT_COLUMNS`). Restoring them blindly would filter on a value the UI cannot display or untick.
- `PM_CONFIG` (in `plantillas/utilities/pipeline_metrics.inc.php`, ~L340) has no current-user id; the session user is `$_SESSION['user']`.

## Fix Plan

1. **Pure helpers in `PipelineTableView`** (exported, Node-testable):
   - `serializeState(filters, sort)` → JSON string.
   - `restoreState(json, allowed)` → `{ filters, sort }`. Merge onto `EMPTY_FILTERS()`; keep only known keys with the right type (string vs array of strings); drop multi-select values not in `allowed.statuses / bidTypes / users`; drop select values not among the select's options (`allowed.selects[key]`, read from the DOM `<option>`s); `sort.col` must be in `allowed.sortCols` (`internalDueDate`, `endDate`, `status`) and `dir` ∈ `asc|desc`, else default sort. Invalid/missing JSON → defaults.
2. **Storage key** `rfq.pipelineTable.v1.{userId}` — add `userId` to `PM_CONFIG` from the session user so people sharing a browser don't inherit each other's filters. All `localStorage` access in try/catch (private mode / quota must never break the page).
3. **Save** after state changes in `onFilterChange()`, the Clear handler, and `onSortHeader()` (save immediately, independent of the fetch debounce).
4. **Restore** in `ensureReady()` before `buildMultiSelects()`/`syncMultiSelects()`: set `st.filters`/`st.sort`, fill `#pt-f-{key}` text/select/date inputs, then `syncMultiSelects()`, `syncSortHeaders()`, `renderFilterFoot()` so the count badge and Clear button state are correct on first paint.
5. "Clear filters" keeps clearing filters only (sort untouched) — the cleared state is persisted too.
6. **Tests**
   - `tests/js/pipeline_table.test.js`: serialize/restore round-trip; stale multi-select keys pruned; unknown select value and bad sort col/dir fall back; garbage JSON → defaults; unknown extra keys ignored.
   - Playwright spec in `tests/specs/`: set a text filter, a multi-select, a date and a sort → reload → controls show them and the `pipeline table` request query contains them (start the `waitForResponse` inside `Promise.all` with the reload); Clear filters → reload → filters empty, sort kept.

Files: `js/pipeline_table.js`, `plantillas/utilities/pipeline_metrics.inc.php`, `tests/js/pipeline_table.test.js`, new Playwright spec; one line in CLAUDE.md's Pipeline section.

## Open Questions (decided — revisit only if users object)

- **Period selector** (year/quarter/month/custom) is owned by the parent Pipeline page → *not* persisted.
- **Page number** → not persisted; always page 1.
- **Free-text filters** (Quote ID, Email Code, Description) → persisted like the rest.
- **Relative Due Date options** (Today / Tomorrow / Next 7 days / Overdue) are stored as the option, so they stay relative to the visit day.
- Persistence is per browser (`localStorage`), not per account across devices — confirmed acceptable by the user.
