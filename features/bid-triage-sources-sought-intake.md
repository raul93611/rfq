# Bid Triage + Sources Sought at Intake

Mark a quote as **Sources Sought** when it is created (so it leaves everyone's to-do lists), add a **"Bid"** comment for "we will work this one", and rename the pipeline's priced bucket from "Bid" to **"Completed"**.

**Status:** planned

## Why

User feedback: Sources Sought bids usually only ask for questionnaires / company info (occasionally prices) and are handled directly by two specific people. They mix into the Created list with the formal solicitations (RFQ/RFP) the user has to price. In the old Excel sheet they filtered to solicitations only. Today the Sources Sought flag can only be set at **Submit** time, too late to filter the to-do list.

Clarified with the user: "Bid" should mean *we decided to work this bid*, and "price done" is what **Completed** already means. The pipeline currently labels Completed quotes "Bid", which is backwards.

## Where it fits

- **Flag:** `rfq.sources_sought` (TINYINT, exists, from `sql/bid_pipeline_metrics_migration.sql`). `Rfq` already reads it (`getSourcesSought()`). Today it is set only via the Submit modal: [status_checkbox.inc.php:50-57](../forms/quote/templates/status_checkbox.inc.php) (hidden `#sources_sought_input`) + [js/sources_sought.js](../js/sources_sought.js) + `plantillas/quote/modals/sources_sought_modal.inc.php` (included/loaded in [editar_cotizacion.inc.php:93,113](../plantillas/quote/editar_cotizacion.inc.php)), saved by `RepositorioRfq::set_sources_sought()` in [guardar_editar_cotizacion.php:24,122](../scripts/quote/guardar_editar_cotizacion.php).
- **Intake forms:** New Quote (`forms/quote/registro_cotizacion_vacio.inc.php` / `registro_cotizacion_validado.inc.php` → `RepositorioRfq::insertar_cotizacion()`) and the Information drawer (`forms/quote/information.inc.php` → `scripts/quote/save_information.php` → `RepositorioRfq::save_information()`). Comments dropdown lives in `information.inc.php` (~line 141).
- **Channel lists:** `RepositorioRfq::get{Created,Completed,Submitted,Award}QuotesByChannel` + their two count twins each (12 queries, [RepositorioRfq.inc.php:180-600](../app/Quote/RepositorioRfq.inc.php)). Created accepts comments `"" / No comments / Working on it`; the other three accept only `No comments / Working on it`. **A quote whose comment is "Bid" would vanish from Completed/Submitted/Award without a fix.**
- **Sources Sought page:** `COND_SOURCES_SOUGHT = 'rfq.status = 1 AND rfq.sources_sought = 1'` ([RepositorioRfq.inc.php:1188](../app/Quote/RepositorioRfq.inc.php)) via `getQuotesByCondition()`; page `plantillas/sources_sought/sources_sought.inc.php`, DataTable in `js/main.js` (~line 561-575, shared renderer with No Award), endpoint `scripts/quote/sources_sought_table.php`.
- **Status logic:** `Rfq::getSheetStatus()` ([Rfq.inc.php:772](../app/Quote/Rfq.inc.php)) ↔ `PipelineMetricsRepository::STATUS_CASE` / `STATUSES` / `SUBMITTED_KEYS` / `PENDING_KEYS` ([PipelineMetricsRepository.inc.php:19-53](../app/Report/PipelineMetricsRepository.inc.php)). Win/loss excludes SS today by using `$counts['submitted']` only (~line 147), and the win/loss drill-down uses `SUBMITTED_KEYS` (~line 244, 374).
- **Pipeline UI:** charts `js/pipeline_metrics.js` + `plantillas/utilities/pipeline_metrics.inc.php` (period bar `#pm-periodbar-right`); table `js/pipeline_table.js` (`buildMultiSelect`, `restoreState`) + `PipelineTableRepository::buildWhere()` + `scripts/quote/pipeline_table.php`; drill-down `scripts/quote/pipeline_metrics_drilldown.php`; export `scripts/quote/pipeline_metrics_export.php` (hint text "excl. sources sought" at line 93, and `js/pipeline_metrics.js:303`).
- **Other consumers:** Advanced Search status list `plantillas/utilities/search_quotes.inc.php` (built from `STATUSES`, has a `submitted_ss` label override); quote header [status_title.inc.php:49-54](../plantillas/quote/templates/status_title.inc.php); back button [go_back_button.inc.php:20](../forms/quote/templates/go_back_button.inc.php); partner status map [PartnerSyncService.inc.php:41-42](../app/Partner/PartnerSyncService.inc.php).
- **Tests:** `tests/php/pipeline_metrics_test.php`, `pipeline_table_test.php`, `advanced_search_test.php` (all seed `sources_sought` / `submitted_ss` / `bid`).

Patterns to reuse: `getQuotesByCondition()` / `countQuotesByCondition()` for the SS page; `PipelineMetricsRepository::inClause()` for IN-lists; the per-user `localStorage` pattern of `pipeline_table.js` (`storageKey`, try/catch, prune on restore).

## User flow

1. A user creates a quote in **New Quote**. Next to Type of Bid there is a two-option switch **Solicitation | Sources Sought** (default Solicitation).
2. Choosing **Sources Sought** keeps the quote out of the Created / Completed / Submitted / Award channel lists. It appears on the **Sources Sought** page instead, at every stage, with a Status column.
3. The switch can be changed later in the quote's **Information** drawer. Flipping it moves the quote between the channel lists and the Sources Sought page.
4. For triage, a user sets the Comments dropdown to **Bid** ("we'll work this one") or one of the existing No Bid reasons. Bid quotes stay in the Created list. Progress continues: Working on it → tick **Completed** (price done) → tick **Submitted** (now a plain checkbox, no popup) → Award…
5. In the **Bid Pipeline**, a scope switch in the period bar (**All / Solicitations only / Sources Sought only**) filters the charts, the table, drill-downs and the export. The status buckets show the new Bid and the renamed Completed. Sources Sought submissions count under Submitted.

Single role: any signed-in user who can edit quotes.

## UI changes

- **New Quote:** add the Solicitation | Sources Sought switch (segmented control or radio pair, posts `sources_sought=0|1`), default Solicitation. Must survive the validation re-render (`registro_cotizacion_validado.inc.php`).
- **Information drawer:** same switch, pre-set from `getSourcesSought()`; ids prefixed per drawer convention.
- **Comments dropdown** (`information.inc.php`): new `Bid` option placed directly after `No comments`.
- **Edit quote status checkboxes:** the Submit modal and hidden `sources_sought` input are removed; ticking Submitted is a plain checkbox. Delete `js/sources_sought.js`, `plantillas/quote/modals/sources_sought_modal.inc.php`, their include/script tags, and the related CSS (`ss-choice-*`) if unused elsewhere.
- **Quote header** (`status_title.inc.php`): show the Sources Sought badge whenever the flag is set, at any stage, alongside the normal status rather than only replacing Submitted.
- **Sources Sought page:** subtitle no longer says "Submitted as…"; add a **Status** column (bucket label); the table now lists every in-progress stage.
- **Pipeline (charts + table):** scope switch in the period bar; status legend, table Status multi-select and Status-column sort pick up the new vocabulary automatically from `STATUSES`. With **Sources Sought only**, the win/loss card shows the empty state "Win/loss doesn't apply to Sources Sought".
- **Advanced Search:** status options lose "Submitted (Sources Sought)" and gain Bid and Completed (drop the `submitted_ss` override).

## Data & logic

No migration. `rfq.sources_sought` exists; `comments` is free text.

- **Shared in-progress comments:** one constant (e.g. `RepositorioRfq::IN_PROGRESS_COMMENTS = ['', 'No comments', 'Bid', 'Working on it']`) used by all 12 channel-list queries **and** `go_back_button.inc.php`'s `$noCommentsStatus` (keep its existing `QuickBooks` entry). Created keeps accepting `''`; extending `''` to the other three lists is fine and intentional.
- **Channel lists:** add `rfq.sources_sought = 0` to all 12 queries.
- **`COND_SOURCES_SOUGHT`:** `rfq.sources_sought = 1 AND rfq.comments IN (<in-progress set>)`. Covers created to award, including fulfillment and invoice. SS quotes marked No Bid / Cancelled / Not submitted / No Award stay on those pages only.
- **Saving the flag:** `insertar_cotizacion()` writes `sources_sought` from the New Quote post; `save_information()` writes it from the drawer (strict 0/1, anything else → 0). `guardar_editar_cotizacion.php` stops reading/writing `sources_sought` so the Submit save can't reset it.
- **`Rfq::getSheetStatus()`** new order:
  AWARD → NO AWARD-PRICING → NO AWARD-TECHNICAL → SUBMITTED (no SS split) → NOT SUBMITTED → CANCELLED → NO BID → **COMPLETED** (`completado = 1`, was `BID`) → WORKING ON IT → **BID** (`comments = 'Bid'`) → TBD.
- **`STATUS_CASE` / `STATUSES`** mirror it (11 buckets): `tbd`, `bid_decision` (label "Bid", new), `working_on_it`, `completed` (label "Completed", ex-`bid`, keep its color), `no_bid`, `submitted`, `award`, `no_award_pricing`, `no_award_technical`, `cancelled`, `not_submitted`. `submitted_ss` is removed. Pick a new color for `bid_decision` from the existing palette family.
- **`SUBMITTED_KEYS`** = `submitted, award, no_award_pricing, no_award_technical`; **`PENDING_KEYS`** = `tbd, bid_decision, working_on_it, completed, submitted`.
- **Win/loss:** the pending/denominator count must exclude SS via `rfq.sources_sought = 0` (not via bucket). This also applies to the win/loss drill-down and export. Award and No Award counts keep including SS rows, exactly as today, so existing numbers don't move.
- **Scope filter:** `scope = all | solicitation | sources_sought` → `rfq.sources_sought = 0/1` added to every metrics query (`periodClause` callers), `PipelineTableRepository::buildWhere()`, drill-down and export; whitelist the value (anything else = all).
- **Persistence:** scope persists per user in `localStorage` (`rfq.pipelineScope.v1.{userId}`, try/catch, unknown value → `all`). The table's Clear button does not reset it. Saved table filters containing the old `bid` / `submitted_ss` keys are pruned by the existing `restoreState()` pruning (verify it does).
- **Partner sync** (`PartnerSyncService` status map): `COMPLETED → completed`, `BID → bid`, drop `SUBMITTED-SOURCES SOUGHT`. Field list is provisional anyway (see CLAUDE.md).

## External dependencies

None.

## Acceptance criteria

1. New Quote with Sources Sought saves `sources_sought = 1`, and the quote is absent from the Created list for its channel and present on the Sources Sought page. With the default, it behaves as today.
2. Flipping the switch in the Information drawer moves the quote between the channel lists and the Sources Sought page; it also survives a later Submit save.
3. Ticking Submitted shows no popup and does not change `sources_sought`.
4. A quote with comment `Bid` shows in Created; after Completed / Submitted / Award it still shows in the respective channel list (each of the 12 queries tested).
5. An SS quote at Created, Completed, Submitted and Award shows on the Sources Sought page with the right Status, and in none of the channel lists. An SS quote with No Bid / Not submitted / Cancelled / No Award does not show on the SS page.
6. Pipeline buckets: `completado=1` → Completed; comment `Bid` → Bid; `Working on it` beats `Bid`; Completed beats both; a submitted SS quote → Submitted. `getSheetStatus()` and `STATUS_CASE` agree for every case.
7. Win/loss denominator excludes SS (same numbers as today for existing data). With scope = Sources Sought only, the card shows the empty state.
8. The scope switch changes chart counts, table rows, drill-down rows and export rows consistently; it persists across reloads per user; Clear doesn't reset it.
9. Advanced Search lists Bid and Completed and no Sources Sought status; searching Completed returns the old "Bid" quotes.
10. Quote header shows the Sources Sought badge at any stage; the back button returns SS quotes to the Sources Sought page at any in-progress stage.
11. Updated PHP tests pass (`pipeline_metrics_test`, `pipeline_table_test`, `advanced_search_test`) plus new tests for the channel-list exclusion and Bid inclusion.

## Out of scope

- Sources Sought filter in Advanced Search or in other reports.
- Sending the Sources Sought flag to the partner.
- Any automatic Bid / No Bid triage or reminders.
- Back-flagging older unsubmitted Sources Sought quotes (users flag them by hand).
- A "Price Done" comment (replaced by Completed).

## Decisions

- **Sources Sought stays a flag, not a comment:** `comments` holds one value, so an SS bid couldn't also be Bid/Working on it, and a later No Award would erase it and break the win/loss exclusion.
- **Set at intake (New Quote + Information drawer):** the user's need is filtering the to-do list, which happens before submission.
- **Excluded from all four channel lists:** the SS page covers every stage, so one place for the people who handle them and no duplicates.
- **Submit popup removed:** one place to set the flag; a second chance at submit could contradict intake.
- **Two-option switch defaulting to Solicitation:** one click for the rare case; existing quotes need no backfill and the drawer never blocks a save.
- **No "Price Done"; old pipeline "Bid" renamed "Completed":** Completed already means priced; existing data stays correct.
- **"Bid" is a comment:** it's a progression (Bid → Working on it) and mutually exclusive with No Bid, which is already a comment.
- **New internal keys `completed` / `bid_decision` (my call):** a saved `bid` filter is pruned rather than silently changing meaning.
- **Shared in-progress comment set (my call):** fixes the latent drop-out of `Bid` from Completed/Submitted/Award lists in one place.
- **SS page gets a Status column (my call):** it now spans stages.
- **Pipeline scope switch in the period bar, persisted per user, untouched by Clear (my call):** it applies to both views, like the period.
- **Win/loss empty state under "Sources Sought only" (my call):** win/loss excludes SS by definition.
- **Partner map `completed` / `bid` (my call):** follows the rename; provisional until the partner confirms.

## Open questions

- `go_back_button.inc.php` checks `$comments === 'No submitted'`, but the stored value is `Not submitted`, so that branch never fires. Pre-existing; fix it while there if trivial.
- Confirm the partner accepts the new `completed` status value (provisional field list).
