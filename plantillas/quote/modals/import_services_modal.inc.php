<?php
// Import Services — sibling of import_items_modal.inc.php (same iem-/ii- shell). Submitted over
// AJAX by js/import_services_modal.js; errors stay in the modal (#isv-errors).
$isvLocked = ServiceImporter::servicesWithFulfillment(Conexion::obtener_conexion(), $cotizacion_recuperada->obtener_id());
?>
<div class="modal fade" id="import-services-modal" tabindex="-1" role="dialog" aria-hidden="true" aria-labelledby="isv-title"
     data-testid="import-services-modal" data-locked="<?= (int)$isvLocked; ?>">
  <div class="modal-dialog modal-dialog-centered iem-dialog iem-dialog-sm" role="document">
    <div class="modal-content iem-content">

      <div class="modal-header iem-header">
        <div class="iem-header-left">
          <div class="iem-header-icon">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
          </div>
          <div>
            <div class="iem-title" id="isv-title">Import Services</div>
            <div class="iem-subtitle">
              Proposal #<?= htmlspecialchars($cotizacion_recuperada->obtener_id(), ENT_QUOTES, 'UTF-8'); ?><?= $cotizacion_recuperada->obtener_fullfillment() ? ' · Fulfillment stage' : ''; ?>
            </div>
          </div>
        </div>
        <button type="button" class="iem-close" data-dismiss="modal" aria-label="Close">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>

      <form id="import-services-form" action="<?= IMPORT_SERVICES; ?>" method="post" enctype="multipart/form-data" novalidate>
        <div class="modal-body iem-body">

          <div class="iem-field">
            <div class="ii-field-head">
              <label class="iem-label" for="isv_uploaded_file">Spreadsheet File</label>
              <a class="ii-template-link" href="<?= IMPORT_SERVICES_TEMPLATE; ?>" data-testid="isv-download-template">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                Download Template
              </a>
            </div>

            <div class="ii-dropzone" id="isv-dropzone" data-testid="isv-dropzone" tabindex="0" role="button" aria-label="Choose a spreadsheet file">
              <input type="file" id="isv_uploaded_file" name="uploaded_file" accept=".csv,.xls,.xlsx" style="display:none;">
              <div class="ii-dropzone-cue">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="3" y1="15" x2="21" y2="15"/><line x1="9" y1="3" x2="9" y2="21"/><line x1="15" y1="3" x2="15" y2="21"/></svg>
                <div>
                  <div class="ii-dropzone-title">Drag a file here or <span class="ii-dropzone-link">browse</span></div>
                  <div class="ii-dropzone-sub">CSV, XLS, or XLSX — Description, Quantity, Unit Price, optional Room</div>
                </div>
              </div>
            </div>

            <div class="ii-file-chip" id="isv-file-chip" data-testid="isv-file-chip" style="display:none;">
              <span class="ii-file-badge" id="isv-file-badge">FILE</span>
              <span class="ii-file-name" id="isv-file-name"></span>
              <span class="ii-file-size" id="isv-file-size"></span>
              <button type="button" class="ii-file-remove" id="isv-file-remove" aria-label="Remove file" data-testid="isv-file-remove">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
              </button>
            </div>
          </div>

          <div class="iem-field">
            <span class="iem-label" id="isv-mode-label">Import Mode</span>
            <div class="ii-radio-group" role="radiogroup" aria-labelledby="isv-mode-label">
              <label class="ii-radio is-selected">
                <input type="radio" class="ii-radio-input" name="import_mode" value="append" checked data-testid="isv-mode-append">
                <span class="ii-radio-dot" aria-hidden="true"></span>
                <span class="ii-radio-text">
                  <span class="ii-radio-label">Add to existing services</span>
                  <span class="ii-radio-help">Services from the file are added below the ones already on this quote.</span>
                </span>
              </label>
              <label class="ii-radio<?= $isvLocked ? ' is-disabled' : ''; ?>">
                <input type="radio" class="ii-radio-input" name="import_mode" value="replace" data-testid="isv-mode-replace"
                  <?= $isvLocked ? 'disabled aria-describedby="isv-lock-note"' : ''; ?>>
                <span class="ii-radio-dot" aria-hidden="true"></span>
                <span class="ii-radio-text">
                  <span class="ii-radio-label">Replace existing services</span>
                  <span class="ii-radio-help">Removes all current services, then adds the file's contents in their place.</span>
                </span>
              </label>
            </div>
            <?php if ($isvLocked): ?>
              <div class="isv-lock-note" id="isv-lock-note" data-testid="isv-lock-note">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                <span><strong><?= (int)$isvLocked; ?> service<?= $isvLocked === 1 ? ' has' : 's have'; ?> fulfillment records</strong> — Replace isn't available. Add to existing services, or remove those lines by hand first.</span>
              </div>
            <?php endif; ?>
          </div>

          <input type="hidden" name="id_rfq" value="<?= htmlspecialchars($cotizacion_recuperada->obtener_id(), ENT_QUOTES, 'UTF-8'); ?>">
        </div>

        <div class="isv-errors" id="isv-errors" role="alert" data-testid="isv-errors" hidden>
          <div class="isv-errors-head">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            <div>
              <span id="isv-errors-summary" data-testid="isv-errors-summary"></span>
              <div class="isv-errors-hint" id="isv-errors-hint"></div>
            </div>
          </div>
          <ul class="isv-errors-list" id="isv-errors-list" aria-label="Row errors" data-testid="isv-errors-list"></ul>
        </div>

        <div class="modal-footer iem-footer">
          <div class="iem-footer-row" style="width:100%;">
            <div class="iem-footer-meta" id="isv-footer-meta"></div>
            <button type="button" class="iem-btn iem-cancel-btn" data-dismiss="modal">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
              Cancel
            </button>
            <button type="submit" class="iem-btn iem-btn-primary" id="isv-upload-btn" data-testid="isv-upload-btn" disabled>
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
              Upload File
            </button>
          </div>
        </div>
      </form>

    </div>
  </div>
</div>
