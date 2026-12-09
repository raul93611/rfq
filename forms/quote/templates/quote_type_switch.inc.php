<?php
/**
 * Quote type switch — Solicitation | Sources Sought (features/bid-triage-sources-sought-intake.md).
 * Posts sources_sought=0|1 through the hidden input; js/quote_type_switch.js flips it.
 * Expects: $qt_value (0|1), $qt_id (unique id prefix, e.g. 'quote_type' or 'cl_quote_type').
 */
$qt_ss = (int)($qt_value ?? 0) === 1;
$qt_search_icon = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><line x1="20" y1="20" x2="16.5" y2="16.5"/></svg>';
?>
<div class="bt-field" data-quote-type-switch data-testid="quote-type-switch">
  <label id="<?= $qt_id; ?>_lbl" class="mb-0">Quote Type</label>
  <input type="hidden" name="sources_sought" id="<?= $qt_id; ?>" value="<?= $qt_ss ? '1' : '0'; ?>">
  <div class="bt-seg" role="group" aria-labelledby="<?= $qt_id; ?>_lbl">
    <button type="button" class="bt-seg-btn <?= $qt_ss ? '' : 'is-active'; ?>" data-value="0"
            aria-pressed="<?= $qt_ss ? 'false' : 'true'; ?>" data-testid="quote-type-solicitation">Solicitation</button>
    <button type="button" class="bt-seg-btn is-ss <?= $qt_ss ? 'is-active' : ''; ?>" data-value="1"
            aria-pressed="<?= $qt_ss ? 'true' : 'false'; ?>" data-testid="quote-type-sources-sought"><?= $qt_search_icon; ?>Sources Sought</button>
  </div>
  <div class="bt-help <?= $qt_ss ? 'is-ss' : ''; ?>">Sources Sought quotes skip the channel lists and go to the Sources Sought page.</div>
</div>
