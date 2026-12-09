/* =========================================================================
   Quote type switch (Solicitation | Sources Sought) — forms/quote/templates/quote_type_switch.inc.php.
   Delegated, so it works for New Quote and the (always-mounted) Information drawer alike.
   The hidden input carries sources_sought=0|1 with the surrounding form.
   ========================================================================= */
(function () {
  'use strict';

  function select(root, value) {
    var hidden = root.querySelector('input[name="sources_sought"]');
    if (hidden) hidden.value = value;
    root.querySelectorAll('.bt-seg-btn').forEach(function (btn) {
      var on = btn.getAttribute('data-value') === value;
      btn.classList.toggle('is-active', on);
      btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    var help = root.querySelector('.bt-help');
    if (help) help.classList.toggle('is-ss', value === '1');
  }

  if (typeof document !== 'undefined') document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-quote-type-switch] .bt-seg-btn');
    if (!btn) return;
    select(btn.closest('[data-quote-type-switch]'), btn.getAttribute('data-value'));
  });

  /** Repaint every switch inside `scope` from its hidden input (e.g. after a form is restored). */
  function syncAll(scope) {
    (scope || document).querySelectorAll('[data-quote-type-switch]').forEach(function (root) {
      var hidden = root.querySelector('input[name="sources_sought"]');
      select(root, hidden && hidden.value === '1' ? '1' : '0');
    });
  }

  if (typeof window !== 'undefined') window.QuoteTypeSwitch = { select: select, syncAll: syncAll };
  if (typeof module !== 'undefined') module.exports = { select: select, syncAll: syncAll };
})();
