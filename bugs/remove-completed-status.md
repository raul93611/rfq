# Remove Completed status (+ audit events for every "Remove …" action)

A Completed quote has no way back to its previous status; Award / Fulfillment / Invoice each have a "Remove …" link. Add one for Completed, and log an audit event for all four removals.

**Status:** planned

## Steps to reproduce

1. Open a quote in Edit, tick Completed, save.
2. Reopen the quote — the green "Completed" badge has no "Remove Completed" link.

## Expected vs actual

- **Expected:** a red "Remove Completed" link under the badge (same as "Remove Award") that sets the quote back to its previous status — Created, or "Bid" if its comment is Bid (whatever `Rfq::getSheetStatus()` gives with `completado = 0`). Every Remove action (Completed, Award, Fulfillment, Invoice) leaves an entry in the quote's audit trail.
- **Actual:** no way to undo Completed from the UI; the existing Remove Award / Fulfillment / Invoice actions log nothing.

**Severity:** minor — missing affordance, no data loss.

## Investigation

- [plantillas/quote/templates/status_title.inc.php:12-16](../plantillas/quote/templates/status_title.inc.php) — `$statusUrls` has only `invoice`, `fulfillment`, `award`; the Completed branch (line ~53) calls `renderStatus('Completed')` with no URL, so no link renders. `renderStatus()` already draws "Remove {text}" whenever a URL is passed.
- Remove Award plumbing (template for the new action):
  - route `REMOVE_AWARD` — [app/Bootstrap/routes.inc.php:20](../app/Bootstrap/routes.inc.php) (siblings `REMOVE_FULFILLMENT`, `REMOVE_INVOICE` on 21–22)
  - `case 'remove_award'` — [index.php:374](../index.php) (CRLF file)
  - [scripts/quote/remove_award.php](../scripts/quote/remove_award.php) (siblings `remove_fulfillment.php`, `remove_invoice.php`)
  - `RepositorioRfq::remove_award()` — [app/Quote/RepositorioRfq.inc.php:2540](../app/Quote/RepositorioRfq.inc.php) → `UPDATE rfq SET award = 0` (siblings `remove_fulfillment`, `remove_invoice` right below)
- Completing sets `completado = 1` via `RepositorioRfq::check_completed()` (line ~2367) and logs `AuditTrailRepository::quote_status_audit_trail($c, 'Completed', $id)` — [scripts/quote/guardar_editar_cotizacion.php:113-114](../scripts/quote/guardar_editar_cotizacion.php).
- None of the three existing remove scripts writes an audit event. `AuditTrailRepository::quote_status_audit_trail()` (line ~399) writes type `status_change` with message `The quote was <b>{status}</b>` using `$_SESSION['user']`.
- `fecha_completado` is a user-entered date (Information drawer, `scripts/quote/save_information.php:38`), not auto-set — leave it untouched (Remove Award also keeps `fecha_award`; reports only count it with `completado = 1`).
- The partner payload's status slug comes from `getSheetStatus()` (`PartnerSyncService.inc.php:137`), so un-completing changes it. The every-minute cron would pick it up, but the delete/restore scripts call `reconcile()` directly — do the same.

## Fix Plan

1. `app/Bootstrap/routes.inc.php`: `define('REMOVE_COMPLETED', QUOTE_SC . 'remove_completed/');` next to `REMOVE_AWARD`.
2. `index.php`: `case 'remove_completed'` → `scripts/quote/remove_completed.php`, next to `remove_award` (keep CRLF).
3. `RepositorioRfq::remove_completed($conexion, $id_rfq)` → `UPDATE rfq SET completado = 0 WHERE id = :id_rfq` (same shape as `remove_award`).
4. `AuditTrailRepository`: add `quote_status_removed_audit_trail($connection, $status, $id_rfq)`, type `status_change`, message e.g. `The <b>{status}</b> status was removed` (status is a fixed literal, still escape if you interpolate anything dynamic — messages render as raw HTML).
5. `scripts/quote/remove_completed.php`, copied from `remove_award.php`: remove, log the audit event, then `PartnerSyncService::reconcile($conexion, (int)$id_rfq)` in its own try/catch with `error_log` (must never fail the user action — copy `restore_quote.php`), redirect to `EDITAR_COTIZACION/{id}`.
6. `remove_award.php`, `remove_fulfillment.php`, `remove_invoice.php`: after the repository call, log `quote_status_removed_audit_trail` with `'Award'` / `'Fulfillment'` / `'Invoice'`. (Partner reconcile there too is cheap and consistent — optional.)
7. `status_title.inc.php`: add `'completed' => REMOVE_COMPLETED` to `$statusUrls` and pass `$statusUrls['completed'] . $id` in the Completed branch.
8. Test (PHP, `tests/php/`, transaction-rolled-back): set a quote `completado = 1`, call `remove_completed()`, assert `completado = 0` and `getSheetStatus()` is no longer Completed; call `quote_status_removed_audit_trail()` with a fake session user and assert the `status_change` row/message.

## Open Questions

- The remove scripts have no session/role check of their own (behaviour unchanged here; `$_SESSION['user']` is needed by the audit helper, so confirm the route is only reachable logged-in, or guard the audit call).
- Remove Invoice keeps the frozen sales commission — out of scope, left as is.
