/* =========================================================================
   Import Services modal — dropzone, Add/Replace radios, AJAX upload to
   quote/service/import_services, error panel (#isv-errors) and, on success,
   an in-place Services card refresh (window.refreshServicesSection from
   js/services.js) + toast. The file stays selected after an error so the
   user can fix it and retry.
   ========================================================================= */
(function (root) {
  'use strict';

  function fmtSize(bytes) {
    if (bytes < 1024) return bytes + ' B';
    if (bytes < 1024 * 1024) return Math.round(bytes / 1024) + ' KB';
    return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
  }

  function fileBadge(name) {
    var ext = (String(name).split('.').pop() || '').toLowerCase();
    return (ext === 'csv' || ext === 'xls' || ext === 'xlsx') ? ext.toUpperCase() : 'FILE';
  }

  /** Endpoint JSON → what the modal shows. */
  function describeResult(res) {
    if (res && res.success) {
      var n = Number(res.imported) || 0;
      var removed = Number(res.removed) || 0;
      return { kind: 'success', toast: 'Imported ' + n + ' service' + (n === 1 ? '' : 's') + (removed ? ' · ' + removed + ' removed' : '') };
    }
    var errors = (res && Array.isArray(res.errors)) ? res.errors : [];
    var rows = errors.map(function (e) {
      var field = e.field || '';
      var msg = String(e.message || '');
      var rest = field && msg.indexOf(field) === 0 ? msg.slice(field.length) : (field ? ' ' + msg : msg);
      return { label: 'Row ' + e.row, field: field, rest: rest };
    });
    if (rows.length) {
      return {
        kind: 'error',
        summary: res.message,
        hint: 'Fix ' + (rows.length === 1 ? 'it' : 'them') + ' in the spreadsheet, then upload again. Row numbers match the spreadsheet.',
        rows: rows,
      };
    }
    return {
      kind: 'error',
      summary: res && res.message ? String(res.message) : 'The file could not be imported. Please try again.',
      hint: res && res.hint ? String(res.hint) : 'Nothing was imported.',
      rows: [],
    };
  }

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = { describeResult: describeResult, fileBadge: fileBadge, fmtSize: fmtSize };
    return;
  }

  document.addEventListener('DOMContentLoaded', function () {
    var modal = document.getElementById('import-services-modal');
    if (!modal) return;

    var form = modal.querySelector('#import-services-form');
    var input = modal.querySelector('#isv_uploaded_file');
    var dropzone = modal.querySelector('#isv-dropzone');
    var chip = modal.querySelector('#isv-file-chip');
    var badge = modal.querySelector('#isv-file-badge');
    var nameEl = modal.querySelector('#isv-file-name');
    var sizeEl = modal.querySelector('#isv-file-size');
    var removeBtn = modal.querySelector('#isv-file-remove');
    var footerMeta = modal.querySelector('#isv-footer-meta');
    var uploadBtn = modal.querySelector('#isv-upload-btn');
    var uploadHtml = uploadBtn.innerHTML;
    var errorsEl = modal.querySelector('#isv-errors');
    var summaryEl = modal.querySelector('#isv-errors-summary');
    var hintEl = modal.querySelector('#isv-errors-hint');
    var listEl = modal.querySelector('#isv-errors-list');
    var radios = modal.querySelectorAll('.ii-radio-input');
    var busy = false;
    var file = null;

    function clearErrors() {
      errorsEl.hidden = true;
      summaryEl.textContent = '';
      hintEl.textContent = '';
      listEl.innerHTML = '';
    }

    function showErrors(view) {
      summaryEl.textContent = view.summary;
      hintEl.textContent = view.hint;
      listEl.innerHTML = '';
      view.rows.forEach(function (r) {
        var li = document.createElement('li');
        li.className = 'isv-err';
        var label = document.createElement('span');
        label.className = 'isv-err-row';
        label.textContent = r.label;
        var msg = document.createElement('span');
        msg.className = 'isv-err-msg';
        if (r.field) {
          var strong = document.createElement('strong');
          strong.textContent = r.field;
          msg.appendChild(strong);
        }
        msg.appendChild(document.createTextNode(r.rest));
        li.appendChild(label);
        li.appendChild(msg);
        listEl.appendChild(li);
      });
      listEl.hidden = view.rows.length === 0;
      errorsEl.hidden = false;
    }

    function setFile(f) {
      file = f || null;
      clearErrors(); // a new (or removed) file clears the panel
      if (!file) {
        chip.style.display = 'none';
        dropzone.style.display = '';
        footerMeta.textContent = '';
        uploadBtn.disabled = true;
        return;
      }
      badge.textContent = fileBadge(file.name);
      nameEl.textContent = file.name;
      sizeEl.textContent = fmtSize(file.size);
      chip.style.display = '';
      dropzone.style.display = 'none';
      footerMeta.textContent = file.name + ' · ' + fmtSize(file.size);
      uploadBtn.disabled = false;
    }

    function setBusy(on) {
      busy = on;
      uploadBtn.disabled = on || !file;
      uploadBtn.classList.toggle('is-busy', on);
      uploadBtn.setAttribute('aria-busy', on ? 'true' : 'false');
      uploadBtn.innerHTML = on ? '<span class="isv-spin" aria-hidden="true"></span> Importing…' : uploadHtml;
      modal.querySelectorAll('[data-dismiss="modal"], .ii-file-remove').forEach(function (b) { b.disabled = on; });
      dropzone.classList.toggle('is-disabled', on);
      chip.classList.toggle('is-disabled', on);
      if (on) footerMeta.textContent = 'Checking rows and importing…';
      else if (file) footerMeta.textContent = file.name + ' · ' + fmtSize(file.size);
    }

    function syncRadios() {
      radios.forEach(function (r) { r.closest('.ii-radio').classList.toggle('is-selected', r.checked); });
    }

    function reset() {
      input.value = '';
      setFile(null);
      radios[0].checked = true;
      syncRadios();
    }

    dropzone.addEventListener('click', function () { if (!busy) input.click(); });
    dropzone.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); }
    });
    dropzone.addEventListener('dragover', function (e) { e.preventDefault(); dropzone.classList.add('is-drag'); });
    dropzone.addEventListener('dragleave', function () { dropzone.classList.remove('is-drag'); });
    dropzone.addEventListener('drop', function (e) {
      e.preventDefault();
      dropzone.classList.remove('is-drag');
      if (e.dataTransfer.files.length) setFile(e.dataTransfer.files[0]);
    });
    input.addEventListener('change', function () { setFile(input.files[0] || null); });
    removeBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      input.value = '';
      setFile(null);
    });
    radios.forEach(function (r) { r.addEventListener('change', syncRadios); });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!file || busy) return;
      var data = new FormData(form);
      data.set('uploaded_file', file, file.name); // a dropped file never reaches the input
      clearErrors();
      setBusy(true);
      $.ajax({
        url: form.getAttribute('action'),
        type: 'POST',
        data: data,
        processData: false,
        contentType: false,
        dataType: 'json',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
      })
        .done(function (res) {
          setBusy(false);
          var view = describeResult(res);
          if (view.kind !== 'success') { showErrors(view); return; }
          $(modal).modal('hide');
          if (typeof window.refreshServicesSection === 'function') window.refreshServicesSection();
          if (window.toastr) toastr.success(view.toast);
        })
        .fail(function (xhr) {
          setBusy(false);
          showErrors(describeResult(xhr && xhr.responseJSON));
        });
    });

    // Block closing while an upload is in flight; reset everything when it does close.
    $(modal).on('hide.bs.modal', function (e) { if (busy) e.preventDefault(); });
    $(modal).on('hidden.bs.modal', reset);

    var opener = document.getElementById('import-services-modal-button');
    if (opener) {
      opener.addEventListener('click', function (e) {
        e.preventDefault();
        reset();
        $(modal).modal('show');
      });
    }
  });
})(this);
