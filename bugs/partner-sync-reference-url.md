# Partner sync drops Reference URL

The partner now sends `reference_url` on every opportunity record, but inbound sync discards it, so `rfq.reference_url` is never filled from the partner.

**Status:** planned

## Steps to reproduce

1. A quote is shared and linked with the partner (or the partner creates a new opportunity).
2. The partner updates the opportunity with `reference_url` set (e.g. `https://sam.gov/opp/abc/view`).
3. Our webhook (or the 15-min `partner_pull.php`) fetches and applies the record.
4. Open the quote → Information drawer → Reference URL.

## Expected vs actual

- **Expected:** if our Reference URL is blank, it now holds the partner's URL; a URL already entered in E-logic is kept (**fill only if empty** — decided with the user). A quote created from a partner record gets the partner's URL.
- **Actual:** Reference URL stays as it was; quotes created from partner records get `''`.

## Severity

Minor — sync otherwise works; the value is just lost. Started when the partner shipped their side (2026-12-17); our code never read the key.

## Partner contract (agreed)

- Key `reference_url` in the full opportunity record (`GET /opportunities/{id}` and the `changed_since` list), not in the webhook notice.
- String, absolute `http://`/`https://` URL, ≤ 255 chars; `null` or absent when there is none.
- **Inbound only** — we never send it back.

## Investigation

- [app/Partner/PartnerSyncService.inc.php:226](../app/Partner/PartnerSyncService.inc.php#L226) — `normalizeIncoming()` builds a fixed array of known keys; `reference_url` isn't one, so it is dropped (unknown keys are ignored by design, which is why nothing broke).
- [app/Partner/PartnerSyncService.inc.php:380](../app/Partner/PartnerSyncService.inc.php#L380) — `applyToQuote()` has no `$assign` for it.
- [app/Partner/PartnerSyncService.inc.php:462](../app/Partner/PartnerSyncService.inc.php#L462) — `createFromIncoming()` hardcodes `'reference_url' => ''`.
- Column already exists: `rfq.reference_url VARCHAR(255)` ([sql/elogic.sql:86](../sql/elogic.sql#L86)) — no migration.
- **XSS exposure:** [forms/quote/information.inc.php:169](../forms/quote/information.inc.php#L169) echoes `getReferenceUrl()` into `value="…"` unescaped. Storage is raw (`save_information.php` passes `$_POST["reference_url"]` through; `Input::test_input` only trims/stripslashes). Today only users type it; once partner values land there a `"` in their URL breaks out of the attribute. The read-only view ([forms/quote/edicion_cotizacion_recuperada.inc.php:45](../forms/quote/edicion_cotizacion_recuperada.inc.php#L45)) already escapes.

## Fix plan

1. **`normalizeIncoming()`** — add `reference_url`: keep it only if it is a string that, trimmed, is non-empty, ≤ 255 chars, passes `filter_var(FILTER_VALIDATE_URL)` and has scheme `http`/`https` (case-insensitive); otherwise `null`.
2. **`applyToQuote()`** — after the stale check (normal latest-save-wins), when ours is blank (`trim((string)$row['reference_url']) === ''`) and theirs is non-null, set `reference_url` and add `Reference URL` to `$changed` (so it appears in the `partner_sync_in` audit line). Never overwrite a non-blank local value. Do **not** use the generic `$assign` closure as-is — it overwrites whenever values differ.
3. **`createFromIncoming()`** — use the normalized value instead of `''` (keep `''` when null, matching current storage).
4. **Do not touch `buildPayload()`** — inbound only; the outbound hash and echo suppression stay unchanged (no mass re-send).
5. **[forms/quote/information.inc.php:169](../forms/quote/information.inc.php#L169)** — escape with `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`. Storage stays raw (no decode needed: this field is never stored escaped).
6. **Docs** — add `reference_url` to [docs/partner-integration/partner-endpoints-expected.openapi.yaml](../docs/partner-integration/partner-endpoints-expected.openapi.yaml) and the README's field list; note in CLAUDE.md's Partner section that Reference URL is inbound-only, fill-if-empty.

## Tests

In [tests/php/partner_opportunity_sync_test.php](../tests/php/partner_opportunity_sync_test.php) (transaction-rolled-back; expected values as literals):

- Linked quote with blank Reference URL + newer record carrying `https://example.com/x` → stored `https://example.com/x`; audit line mentions `Reference URL`.
- Linked quote with Reference URL `https://ours.example/` + newer record with a different URL → unchanged.
- Record with `javascript:alert(1)`, `ftp://x`, `not a url`, and a 256-char URL → nothing written.
- Record without the key / with `null` → unchanged.
- New quote created from a record with a URL → `reference_url` set.
- Applying the record enqueues nothing in the outbox.

## Out of scope (decided)

- **No backfill.** Quotes synced before this fix fill in when the partner next changes them.
- No read-only UI for the field; users can still edit it locally.
- The read-only view's `<a href>` accepts any scheme for locally typed values — pre-existing, not partner-reachable after step 1.

## Open questions

None.
