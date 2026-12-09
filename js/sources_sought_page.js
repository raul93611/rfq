/* =========================================================================
   Sources Sought page — server-side DataTable + status chips
   (features/bid-triage-sources-sought-intake.md). The chip choice rides along as
   `status` (a pipeline bucket key); the Status column is the shared bt-pill.
   ========================================================================= */
var SourcesSoughtPage = (function () {
  'use strict';

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }

  function pillHtml(label, color) {
    return '<span class="bt-pill" style="--c:' + esc(color) + '"><span class="bt-pill-dot"></span>' + esc(label) + '</span>';
  }

  /** "MM/DD/YYYY[ HH:mm]" → days from `today` (negative = past), or null when unparseable. */
  function daysUntil(endDate, today) {
    var m = /^(\d{2})\/(\d{2})\/(\d{4})/.exec(endDate || '');
    if (!m) return null;
    var due = new Date(+m[3], +m[1] - 1, +m[2]);
    var t = new Date(today.getFullYear(), today.getMonth(), today.getDate());
    return Math.round((due - t) / 86400000);
  }

  /** Due within a week and still not sent → highlighted "soon". */
  function isDueSoon(endDate, statusKey, today) {
    var d = daysUntil(endDate, today);
    return d !== null && d >= 0 && d <= 7 && statusKey !== 'submitted' && statusKey !== 'award';
  }

  function emptyHtml(filtered) {
    return '<div class="ssl-empty" data-testid="ss-empty">'
      + '<div class="ssl-empty-ico"><i class="fa fa-search" aria-hidden="true"></i></div>'
      + '<div class="ssl-empty-title">' + (filtered ? 'No Sources Sought quotes match' : 'No Sources Sought quotes yet') + '</div>'
      + '<div class="ssl-empty-sub">' + (filtered ? 'Try another status or clear the search.' : 'Quotes created as Sources Sought will show up here.') + '</div>'
      + (filtered ? '<button type="button" class="btn btn-sm btn-light ssl-empty-btn" data-ss-clear>Clear filters</button>' : '')
      + '</div>';
  }

  return { esc: esc, pillHtml: pillHtml, daysUntil: daysUntil, isDueSoon: isDueSoon, emptyHtml: emptyHtml };
})();

if (typeof module !== 'undefined' && module.exports) {
  module.exports = SourcesSoughtPage;
}

if (typeof window !== 'undefined' && window.jQuery) {
  jQuery(function ($) {
    var $table = $('#sources_sought_table');
    if (!$table.length) return;
    var P = SourcesSoughtPage;
    var status = '';
    var today = new Date();
    var editUrl = function (id) { return '/rfq/perfil/quote/editar_cotizacion/' + encodeURIComponent(id); };

    var dt = $table.DataTable({
      processing: true,
      serverSide: true,
      pageLength: 50,
      order: [[0, 'desc']],
      ajax: {
        url: '/rfq/quote/sources_sought_table',
        type: 'POST',
        data: function (d) { d.status = status; }
      },
      language: { emptyTable: P.emptyHtml(false), zeroRecords: P.emptyHtml(true) },
      columns: [
        { data: 'id', render: function (v, type) { return type === 'display' ? '<a class="ssl-id" href="' + editUrl(v) + '">' + P.esc(v) + '</a>' : v; } },
        { data: 'created', className: 'ssl-mono' },
        { data: 'name', render: function (v, type) { return type === 'display' ? '<div class="ssl-desc" title="' + P.esc(v) + '">' + P.esc(v) + '</div>' : v; } },
        { data: 'client', render: function (v, type) { return type === 'display' ? P.esc(v) : v; } },
        { data: 'email_code', className: 'ssl-code', render: function (v, type) { return type === 'display' ? P.esc(v) : v; } },
        { data: 'status_label', render: function (v, type, row) { return type === 'display' ? P.pillHtml(v, row.status_color) : v; } },
        { data: 'end_date', render: function (v, type, row) {
            if (type !== 'display') return v;
            var soon = P.isDueSoon(v, row.status_key, today);
            return '<span class="ssl-mono' + (soon ? ' ssl-due-soon' : '') + '">' + P.esc(v) + (soon ? ' · soon' : '') + '</span>';
          } },
        { data: 'nombre_usuario', render: function (v, type) { return type === 'display' ? P.esc(v) : v; } },
      ],
    });

    function setStatus(next) {
      status = next;
      $('.ssl-chip').each(function () {
        var on = $(this).data('status') === status;
        $(this).toggleClass('is-on', on).attr('aria-pressed', on ? 'true' : 'false');
      });
      dt.ajax.reload();
    }

    $('.ssl-chip').on('click', function () {
      var key = $(this).data('status') || '';
      setStatus(key === status && key !== '' ? '' : key);
    });
    $table.on('click', '[data-ss-clear]', function () {
      dt.search('');
      setStatus('');
    });
  });
}
