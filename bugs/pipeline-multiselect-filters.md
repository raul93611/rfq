# Pipeline table: multi-select Type of Bid & Designated User filters

Type of Bid and Designated User filters in the Pipeline Table view only allow one value; they should be checkbox multi-selects like Status.

**Status:** planned

## Steps to reproduce
1. Go to Reports → Bid Pipeline Metrics → **Table**.
2. Open the **Type of Bid** or **Designated User** filter.
3. Try to select more than one option.

## Expected
Both filters behave like **Status**: a checkbox dropdown (header "All … match" / "N selected" + Clear), several values selectable, a quote matches if it has **any** selected value (OR within the filter, AND with the other filters).

## Actual
Native single `<select>`; only one value can be chosen.

## Severity
Minor — enhancement / usability request; nothing is broken.

## Screenshots
User supplied three: the Type of Bid native dropdown (~20 types), the Designated User native dropdown (~20 users), and the Status multi-select to copy.

## Investigation
Never built — only Status was a multi-select, and the single value runs through every layer:
- **Markup:** `#pt-f-bidType` / `#pt-f-user` are plain `<select>`s — [plantillas/utilities/pipeline_metrics.inc.php:196-228](../plantillas/utilities/pipeline_metrics.inc.php). Status is an empty `#pt-status-ms` that JS fills. Options come from `$pm_bid_types` (`get_type_of_bid()`) and `$pm_users` (`id`, `nombre_usuario`).
- **JS state/query:** `EMPTY_FILTERS()` has `bidType: ''`, `user: ''` ([js/pipeline_table.js:14](../js/pipeline_table.js)); `countFilters` (34, 36) and `buildQuery` (62, 64) treat them as scalars; `wireFilters()` binds them in the `change` list (322) and Clear resets `pt-f-*` values (330).
- **Status widget is hard-wired:** `buildStatusMs()` / `syncStatusMs()` ([js/pipeline_table.js:251-305](../js/pipeline_table.js)) use fixed ids (`pt-ms-trigger`, `pt-ms-menu`, `pt-ms-head`, `pt-ms-summary`, `pt-ms-clear`), the `STATUSES` list and `st.filters.statuses`.
- **Endpoint:** [scripts/quote/pipeline_table.php:50-52](../scripts/quote/pipeline_table.php) reads `bidType` / `user` as trimmed strings; `statuses` shows the array pattern (lines ~29-30).
- **SQL:** [app/Report/PipelineTableRepository.inc.php:176-191](../app/Report/PipelineTableRepository.inc.php) — `rfq.type_of_bid = :bt`, `rfq.usuario_designado = :uid`. Status uses indexed placeholders `:st$i` with `IN (...)` (221-231).
- **CSS:** `.pt-ms-*` rules at `css/estilos.css` ~3360 (CRLF file — check `git diff --stat`).

## Fix Plan
1. **JS — generic multi-select.** Refactor `buildStatusMs`/`syncStatusMs` into one factory, e.g. `buildMultiSelect({ host, key, options:[{key,label,color?}], placeholder, headAll, summarize })`, scoping ids/queries to the host (no global ids). Status keeps the dot + pill summary; Type of Bid and Users use text summaries (`A, B` for ≤2, `A +N more` beyond). Instantiate for `#pt-status-ms`, `#pt-bidtype-ms`, `#pt-user-ms`.
2. **JS — filter state.** `bidType`→`bidTypes: []`, `user`→`users: []` in `EMPTY_FILTERS`; `countFilters` counts each non-empty array once; `buildQuery` emits `bidTypes[]=` / `users[]=`; drop them from the `change` list; Clear re-syncs all three widgets.
3. **Markup.** Replace the two `<select>`s with `<div class="pt-ms-wrap" id="pt-bidtype-ms">` / `id="pt-user-ms"`; emit `window.PM_BID_TYPES` (strings) and `window.PM_USERS` (`{id,name}`) via `json_encode` (with `JSON_HEX_TAG`) next to `PM_STATUSES`.
4. **Endpoint.** Accept `bidTypes[]` (trimmed non-empty strings) and `users[]` (positive ints), normalising scalars to arrays like `statuses`.
5. **SQL.** `buildWhere()`: `rfq.type_of_bid IN (:bt0,…)` and `rfq.usuario_designado IN (:uid0,…)`; skip when empty.
6. **CSS.** Reuse `.pt-ms-*`; ensure `.pt-ms-list` has a max-height + scroll for ~20 options and label ellipsis in the summary.
7. **Tests.**
   - `tests/js/pipeline_table.test.js`: `buildQuery` emits `bidTypes[]`/`users[]` (encoded), `countFilters` counts each array once.
   - `tests/php/pipeline_table_test.php`: two bid types → union; two users → union; AND with `contractType`; invalid/blank user ids ignored. Update `$noF` fixtures here and in `tests/php/pipeline_popup_comments_test.php` to the new keys.
   - `tests/specs/09-pipeline-metrics.spec.js`: pick two types and two users, assert "N selected" head, summary text and filter count; Clear resets them.

## Open Questions (decided — user confirmed defaults)
- No "Uncategorized" / "Unassigned" options — same option lists as the current dropdowns.
- No search box inside the menu — parity with Status.
