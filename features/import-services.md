# Import Services

Import a quote's Services lines (Description, Quantity, Unit Price, optional Room) from a CSV/XLS/XLSX file, and add audit-trail events for every service change, whether made by hand or by import.

**Status:** planned

## Where it fits

- **Import Items already exists:** "Import items" in the quote's Actions dropdown ([forms/quote/templates/actions_button.inc.php](../forms/quote/templates/actions_button.inc.php), `#import-items-modal-button`, opened from `js/quote.js`) shows [plantillas/quote/modals/import_items_modal.inc.php](../plantillas/quote/modals/import_items_modal.inc.php) (`iem-*` / `ii-*` styles, dropzone, template link, Add/Replace radios, driven by `js/import_items_modal.js`). It posts to [scripts/quote/import_items.php](../scripts/quote/import_items.php), which parses the whole file with PhpSpreadsheet (`processCsv()`/`processExcel()`, header row skipped, fully blank rows skipped) before any DB write, creates rooms by normalized name (`RoomRepository::save`), and redirects. The template is streamed by `scripts/quote/import_items_template.php`. Routes: `IMPORT_ITEMS` / `IMPORT_ITEMS_TEMPLATE` in `app/Bootstrap/routes.inc.php` plus the `quote/import_items*` cases in `index.php`.
- **Services:** the `services` table (`id_rfq, description, quantity, unit_price, total_price, fulfillment_profit, id_room`), `Service` / `ServiceRepository` in `app/Service/`. Manual CRUD goes through AJAX handlers in `scripts/service/` (`add_service`, `edit_service`, `delete_service`, `duplicate_service`), routed under `quote/service/*` in `index.php`. After each one, `refreshServicesSection()` in `js/services.js` reloads the card via `quote/service/get_services_table/{id}` (`ServiceRepository::display_services`). **Descriptions are stored HTML-escaped** (`add_service` uses `FILTER_SANITIZE_FULL_SPECIAL_CHARS`, `edit_service` uses `htmlspecialchars`; `load_service` decodes for the textarea).
- **FK constraint:** `fulfillment_services.id_service → services(id) ON DELETE RESTRICT`. A service with fulfillment records cannot be deleted.
- **Audit:** `AuditTrailRepository` (app/Quote) already has the item pattern: `create_audit_trail_item_created`, `create_audit_trail_item_modified` (one event per changed field, `Empty` for blanks), `create_audit_trail_item_deleted`, all reading `$_SESSION['user']`. Services and Import Items log nothing today. Audit messages render as raw HTML, so escape every dynamic value (file name, room name). Service descriptions are already escaped in the DB: don't escape them twice.

**Reuse:** the Import Items modal markup and CSS (a new modal id and new testids, same `iem-`/`ii-` classes), the parse-then-write structure and room-by-name logic from `import_items.php`, `ServiceRepository::store_service()`, `refreshServicesSection()` + toastr from `services.js`, and the item audit helpers as the model for new service helpers.

## User flow

1. On the quote edit page the user opens **Actions → Import services** (the entry sits directly under "Import items").
2. The Import Services modal opens. The user can **Download Template** (an xlsx with headers `Description, Quantity, Unit Price, Room`).
3. The user drops or browses a CSV/XLS/XLSX file and picks **Add to existing services** (default) or **Replace existing services**.
4. The user clicks **Upload File**. It is submitted over AJAX; the button shows a busy state and is disabled.
5. **Validation fails:** the modal stays open with the file still selected and shows an error panel listing every problem by spreadsheet row number (e.g. "Row 4: Unit Price is not a number"). Nothing was written. The user fixes the file, re-selects it and retries.
6. **Replace is blocked** (some existing service has fulfillment records): the modal stays open with a message naming the reason. Nothing was deleted or imported.
7. **Success:** the modal closes and resets, the Services card refreshes in place (`refreshServicesSection()`), and a toast reads "Imported N services" (with "· M removed" for Replace). One summary audit event is recorded.

Separately, adding, editing, deleting or duplicating a service by hand now writes audit events (see Data & logic).

Single role: any logged-in user who can edit the quote.

## UI changes

- **Actions dropdown** (`actions_button.inc.php`): a new `Import services` item (`#import-services-modal-button`) directly below `Import items`.
- **New modal** `plantillas/quote/modals/import_services_modal.inc.php`, included from `editar_cotizacion.inc.php`, with the same visual structure as Import Items:
  - Header: "Import Services" and the subtitle "Proposal #{id}" (+ "· Fulfillment stage" when applicable).
  - "Spreadsheet File" label with a **Download Template** link, the dropzone (cue text: "CSV, XLS, or XLSX — Description, Quantity, Unit Price, optional Room"), and a file chip with remove.
  - Import Mode radios: "Add to existing services" / "Replace existing services" (help text: "Removes all current services, then adds the file's contents in their place."). When the quote has services with fulfillment records, the Replace option shows an inline note that Replace isn't available.
  - **New: error panel** above the footer, hidden by default. It shows the summary line ("3 rows need fixing — nothing was imported") and a scrollable list of row errors, and is cleared when a new file is chosen or the modal is reopened.
  - Footer: Cancel and Upload File (disabled until a file is chosen; busy state while uploading).
- **New JS** `js/import_services_modal.js` (or an extension of `import_items_modal.js` if that's cleaner): dropzone/radio behaviour, the AJAX submit, the error panel, and calling the Services card refresh and toast on success. Load it with `asset_url()`.
- The Services card itself does not change.

## Data & logic

**No schema changes.** Rows go into `services` as they are.

### Template & parsing

- New route `IMPORT_SERVICES_TEMPLATE` → `scripts/service/import_services_template.php`: streams `Service_Import_Template.xlsx` with headers `Description | Quantity | Unit Price | Room` (columns A–D, by position).
- New route `IMPORT_SERVICES` → `scripts/service/import_services.php` (POST, AJAX, session required, always JSON: `{success, imported, removed}` or `{success:false, message, errors:[{row, message}]}`).
- Allowed extensions: csv, xls, xlsx (anything else is a JSON error). The header row is skipped. A row whose cells are all blank is skipped silently.
- Per-row validation (row numbers are 1-based spreadsheet rows, header = row 1):
  - Description is required (after trim).
  - Quantity and Unit Price: strip surrounding spaces, a leading `$` and thousands commas, then the value must be numeric. Quantity > 0 and Unit Price ≥ 0.
  - Room is optional; a blank value means no room.
- **All or nothing:** if any row has an error, return every error and write nothing. A file with zero data rows is an error ("The file has no service rows").

### Write phase (only after the whole file validates)

- Run it all in **one DB transaction** (the import is atomic, including Replace deletes).
- **Replace:** first check whether any existing service on the quote has `fulfillment_services` rows. If so, reject with "Replace isn't available: N service(s) on this quote have fulfillment records. Use Add, or remove those records first." and write nothing. Otherwise delete all the quote's services.
- **Rooms:** match the Room name against the quote's **existing** rooms (case-insensitive, trimmed); create a room only when there's no match. Repeated names in the file map to one room. (This improves on `import_items.php`, which always creates new rooms.)
- Each row: `description` HTML-escaped exactly as `add_service.php` does it, `total_price = quantity × unit_price` computed on the server, `fulfillment_profit = NULL`, then `ServiceRepository::store_service()`.

### Audit trail

Add service helpers to `AuditTrailRepository`, modelled on the item ones (same `item_created` / `item_modified` / `item_deleted` types so the existing rendering works; the link anchor is `#service{id}`):

- **Created** (add_service, duplicate_service): "**Service** created · Description = …".
- **Modified** (edit_service): one event per changed field among Description, Quantity, Unit Price and Room (Room shown by name; blank → `Empty`). Compare against the row loaded before the update.
- **Deleted** (delete_service): "**Service** deleted · Description = …", with the description read before the delete. Log it only when the delete actually succeeded.
- **Import** (one event per successful import): "Imported **N services** from *file.xlsx* (Add)" or "(Replace: M removed)". Escape the file name. Imported rows do **not** also get per-row created events, and Replace deletions do not get per-row deleted events.
- Audit writes happen after the main write succeeds. Imports write inside the transaction.

### External dependencies

None. PhpSpreadsheet is already vendored.

## Acceptance criteria

- [ ] Actions dropdown shows "Import services" directly under "Import items", and it opens the Import Services modal.
- [ ] Download Template gives an xlsx whose first row is exactly `Description, Quantity, Unit Price, Room`.
- [ ] A valid file in Add mode appends its rows: totals = qty × unit price, rooms matched or created by name, blank Room → no room. Existing services are untouched.
- [ ] Valid file in Replace mode (no fulfillment records): the old services are gone and only the file's rows remain.
- [ ] Replace on a quote where any service has fulfillment records returns the blocking message, and the services table is unchanged.
- [ ] `$1,200.50`, ` 3 ` and `1,000` parse correctly. A fully blank row in the middle is skipped.
- [ ] A file with a blank description, a non-numeric price, quantity 0 or a negative price is rejected in full: the modal lists every bad row by spreadsheet row number, and the DB is unchanged.
- [ ] Wrong extension or an empty file → an error in the modal, nothing written.
- [ ] On success the modal closes, the Services card refreshes without a page reload, and a toast shows the count.
- [ ] A description containing `<b>&"'` displays exactly as typed in the Services card and the Edit Service textarea, the same as a hand-added one.
- [ ] Rooms named in the file that already exist on the quote are reused, not duplicated.
- [ ] Adding, duplicating, editing (each changed field) and deleting a service by hand each write the expected audit events; editing without changes writes none.
- [ ] A successful import writes exactly one audit event with count, file name and mode; a failed import writes none.
- [ ] An unauthenticated request to the import endpoint does not import (redirect or 401-style JSON).
- [ ] Tests: a PHP test for parsing/validation/write (Add, Replace, Replace-blocked, room matching, all-or-nothing) and the service audit helpers; a Playwright spec for the modal flow (success + error panel).

## Out of scope

- Re-quote services (`re_quote_services`): separate table and pricing rules.
- Any change to Import Items: its location, page-reload behaviour, template, room logic, and adding audit events to it (that's its own small fix).
- Fulfillment data (fulfillment profit, fulfillment services) in the import.
- Exporting services to a spreadsheet.
- A preview/confirm step before committing.
- Moving Import Items or Import Services onto the Items/Services cards.

## Decisions

- **Entry point: Actions dropdown under "Import items".** Chosen over a button on the Services card, so both imports live in one place.
- **Optional Room column (4th).** Matched by name or created, so room-based quotes don't need a hand edit per service.
- **Add + Replace, with Replace blocked when any service has fulfillment records.** `fulfillment_services` FK is RESTRICT. Blocking up front means the user gets either a full replace or no change.
- **All-or-nothing validation with per-row errors.** A silently missing service line is a pricing error. Lenient on `$`, commas and spaces; fully blank rows skipped.
- **AJAX submit; errors shown inside the modal, toast + in-place Services refresh on success.** This beats Import Items' bare error page for a list of row errors, and Services already refreshes via AJAX.
- **Audit manual service add/edit/delete/duplicate, one event per changed field on edit.** Brings services in line with items; the user asked for it.
- **One summary audit event per import.** This keeps the trail readable; per-row events would flood it.
- **(My call) Descriptions stored HTML-escaped like add_service.** Imported lines then render the same as hand-entered ones.
- **(My call) Total computed server-side; Quantity > 0, Unit Price ≥ 0.** Matches the manual add calculation; a zero or negative quantity is never a valid line.
- **(My call) One DB transaction for the whole import, and rooms match existing ones before creating.** Keeps Replace atomic and avoids duplicate rooms on re-import.
- **(My call) Reuse the item audit types (`item_created`/`item_modified`/`item_deleted`).** Existing rendering and filters pick them up without new types.
