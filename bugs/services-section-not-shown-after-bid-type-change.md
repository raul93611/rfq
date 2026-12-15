# Services section not shown after Type of Bid change

The Services section / "Add Service" button doesn't follow a Type of Bid change made in the Information drawer until the page is refreshed.

**Status:** planned

## Steps to Reproduce

1. Open a quote whose Type of Bid is not service-eligible (e.g. a product type).
2. Open the Information drawer and change Type of Bid to a service-eligible one (Services, IT, Commercial Moving, …).
3. Save.

## Expected vs Actual

- **Expected:** the Services section with its "Add Service" button appears immediately.
- **Actual:** it only appears after a manual page refresh. The reverse also holds: switching away from a services type leaves the section visible until refresh.

## Severity

Minor — a refresh works around it.

## Investigation

- The Services section is server-rendered once at page load, conditionally on `Rfq::isServices()`: [forms/quote/edicion_cotizacion_recuperada.inc.php:125-127](../forms/quote/edicion_cotizacion_recuperada.inc.php) includes `plantillas/services/services.inc.php` (the `#add_service` button + `#services_section`).
- The Information drawer saves via AJAX ([js/checklist_info_drawer.js](../js/checklist_info_drawer.js), `saveTab()`), and only reloads when the response has `quoteTypeChanged` (~line 280).
- [scripts/quote/save_information.php:101](../scripts/quote/save_information.php) sets `quoteTypeChanged` only for a Sources Sought flip, so a type-of-bid change that toggles `isServices()` never triggers a reload.
- Likely present since the Checklist & Info Drawer feature made the Information save AJAX (previously a full form POST + reload).

## Fix Plan

1. `scripts/quote/save_information.php`: after the re-fetch, compute `$servicesChanged = $priorPartner && (new Rfq($priorPartner))->isServices() !== $finalQuote->isServices();` and return `'servicesChanged' => $servicesChanged` in the JSON.
2. `js/checklist_info_drawer.js`: reload (same 800 ms timeout) when `result.data.quoteTypeChanged || result.data.servicesChanged`. Update the comment.
   - Reload rather than inject the section: it also needs `#add_service_modal`, `js/services.js` handlers, and `calcServices()` totals in `js/quote.js`.
3. Playwright test in `tests/specs/`: quote with a product Type of Bid → open Information drawer → set Type of Bid to `Services` → save (pair `page.waitForEvent('load')`/navigation with the click in `Promise.all`) → expect `#add_service` visible. Second case: Services → product type → expect `#add_service` hidden. Copy the quote-edit URL from an existing spec that opens the drawer.

## Open Questions

- Switching away from a services type leaves existing service rows in the DB (just hidden). Keep that behaviour — out of scope.
