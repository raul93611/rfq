<?php
$statusColors = [
  'Invoice'              => '#27ae60',
  'Fulfillment'          => '#2980b9',
  'Award'                => '#e67e22',
  'Submitted'            => '#13A8F0',
  'No Award - Pricing'   => '#dc2626',
  'No Award - Technical' => '#f0734f',
  'Completed'            => '#16a085',
];

$statusUrls = [
  'invoice'           => REMOVE_INVOICE,
  'fulfillment'       => REMOVE_FULFILLMENT,
  'award'             => REMOVE_AWARD,
  'completed'         => REMOVE_COMPLETED,
];

if (!function_exists('renderStatus')) {
function renderStatus($text, $url = null, $date = null, $icon = 'fa-check') {
  global $statusColors;
  $color = $statusColors[$text] ?? '#6c757d';
  echo '<div style="text-align:right;">';
  echo '<span style="display:inline-flex;align-items:center;gap:6px;background:' . $color . ';color:#fff;'
     . 'padding:5px 14px;border-radius:20px;font-size:13px;font-weight:600;font-family:Manrope,sans-serif;">'
     . '<i class="fa ' . htmlspecialchars($icon) . '"></i> ' . htmlspecialchars($text) . '</span>';
  if ($date) {
    echo '<div style="font-size:12px;color:#8896a5;margin-top:4px;">' . $date . '</div>';
  }
  if ($url) {
    echo '<div style="margin-top:4px;"><a href="' . $url . '" style="font-size:12px;color:#dc3545;">'
       . '<i class="fas fa-times mr-1"></i>Remove ' . htmlspecialchars($text) . '</a></div>';
  }
  echo '</div>';
}
}

$comments = $cotizacion_recuperada->obtener_comments();

if ($cotizacion_recuperada->obtener_invoice()) {
  $invoiceDate = date("m/d/Y", strtotime($cotizacion_recuperada->obtener_invoice_date()));
  renderStatus('Invoice', $statusUrls['invoice'] . $cotizacion_recuperada->obtener_id(), $invoiceDate);
} elseif ($cotizacion_recuperada->obtener_fullfillment()) {
  renderStatus('Fulfillment', $statusUrls['fulfillment'] . $cotizacion_recuperada->obtener_id());
} elseif ($cotizacion_recuperada->obtener_award()) {
  renderStatus('Award', $statusUrls['award'] . $cotizacion_recuperada->obtener_id());
} elseif ($comments === 'No Award - Pricing') {
  renderStatus('No Award - Pricing', null, null, 'fa-times');
} elseif ($comments === 'No Award - Technical') {
  renderStatus('No Award - Technical', null, null, 'fa-times');
} elseif ($cotizacion_recuperada->obtener_status()) {
  renderStatus('Submitted');
} elseif ($cotizacion_recuperada->obtener_completado()) {
  renderStatus('Completed', $statusUrls['completed'] . $cotizacion_recuperada->obtener_id());
}

// Sources Sought is a quote type (set at intake), shown beside whatever stage the quote is at.
if ($cotizacion_recuperada->getSourcesSought()) {
  echo '<div style="text-align:right;margin-top:6px;"><span class="bt-ss-badge" data-testid="ss-badge">'
     . '<i class="fa fa-search" aria-hidden="true"></i> Sources Sought</span></div>';
}
