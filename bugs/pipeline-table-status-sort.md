# Pipeline Table: Status column sort

The Status column in the Bid Pipeline Metrics table view cannot be sorted; it needs ASC/DESC sorting like the date headers.

**Status:** planned

## Steps to Reproduce

1. Go to Reports → Bid Pipeline Metrics (`/rfq/perfil/reports/pipeline_metrics`).
2. Switch to **Table**.
3. Click the **Status** column header.

## Expected Behavior

Clicking Status cycles the server-side sort asc → desc → default (newest first), exactly like Internal Due Date / End Date, and resets to page 1. Keyboard-operable (Enter/Space), shows the sort icon and `aria-sort`, and Clear filters keeps the sort.

**Ascending = pipeline order** (the order of `PipelineMetricsRepository::STATUSES`, as in the Status filter and charts):
TBD → Working on it → Bid → No Bid → Submitted → Submitted — Sources Sought → Award → No Award — Pricing → No Award — Technical → Cancelled → Not Submitted.
Descending is the reverse. Ties within a status break by `id DESC`.

## Actual Behavior

The Status header is plain text; it is not clickable and the endpoint would ignore `sort=status` anyway.

## Severity

Minor — usability gap, no data impact. Never existed (date sorting was added by the earlier `pipeline-table-due-date-sort` fix).

## Screenshot

User screenshot of the table view: Internal Due Date and End Date headers show sort icons; Status does not.

## Investigation

- Sort is server-side via a whitelist: `PipelineTableRepository::SORT_COLUMNS` ([app/Report/PipelineTableRepository.inc.php:33](../app/Report/PipelineTableRepository.inc.php)) holds only `internalDueDate` → `t.internal_due_date` and `endDate` → `t.end_dt`.
- `orderBy()` (same file, ~line 114) emits `"$expr IS NULL, $expr $dir, id DESC"`; unknown key → `id DESC`.
- The endpoint [scripts/quote/pipeline_table.php:64](../scripts/quote/pipeline_table.php) drops any `sort` not in `SORT_COLUMNS`.
- The derived table `t` already exposes `bucket` (`STATUS_CASE`), so `t.bucket` is sortable with no query change.
- The Status `<th>` in [plantillas/utilities/pipeline_metrics.inc.php:309](../plantillas/utilities/pipeline_metrics.inc.php) has no `data-sort`. Client handling in `js/pipeline_table.js` (`nextSort`, `syncSortHeaders`, click/keydown on `th[data-sort]`) and CSS (`.pt-th-sort`, `.pt-sort-ico`, `css/estilos.css` ~3434) are generic — no changes needed there.

## Fix Plan

1. **`app/Report/PipelineTableRepository.inc.php`** — add a `'status'` sort key ordering by `FIELD(t.bucket, 'tbd','working_on_it',…,'not_submitted')`, derived from `PipelineMetricsRepository::STATUSES` so the order cannot drift (a class const can't call functions: either keep a sentinel in `SORT_COLUMNS` and build the `FIELD()` in `orderBy()` from `STATUSES` keys, or hardcode the list with a "mirrors STATUSES" comment plus a test asserting they match). Bucket keys are constants, not user input — safe to inline. `FIELD()` never returns NULL, so the existing `IS NULL` prefix is harmless.
2. **`plantillas/utilities/pipeline_metrics.inc.php`** — change the Status `<th>` to the date-header markup: `class="pt-th-sort" data-sort="status" data-testid="pt-sort-status" tabindex="0" aria-sort="none" title="Sort by Status"` + `<span class="pt-sort-ico" aria-hidden="true"></span>`. Keep the 18-col thead in step with `PipelineTableView` cells (no column count change).
3. **Tests**
   - `tests/php/pipeline_table_test.php`: `getPage(..., ['col'=>'status','dir'=>'asc'])` returns rows whose bucket index in `STATUSES` is non-decreasing; `desc` non-increasing.
   - `tests/specs/09-pipeline-metrics.spec.js`: add `status` to the header-cycle test (asc → desc → default, `aria-sort`, page 0), and an order test mapping row status labels to `PM_STATUSES` indices.

## Open Questions

None — sort order confirmed by the user as pipeline order.
