<?php
$canal = $cotizacion_recuperada->obtener_canal();
$comments = $cotizacion_recuperada->obtener_comments();
// In-progress comments keep a quote on its stage list; QuickBooks is a legacy in-progress value.
$noCommentsStatus = array_merge(RepositorioRfq::IN_PROGRESS_COMMENTS, ['QuickBooks']);
$noBidComments = ['No Bid', 'Manufacturer in the Bid', 'Expired due date', 'Supplier did not provide a quote', 'Others'];

// Define the URL based on the condition
$url = '';

if ($cotizacion_recuperada->getDeleted()) {
  $url = DELETED;
} elseif ($cotizacion_recuperada->obtener_invoice()) {
  $url = INVOICE_QUOTES;
} elseif ($cotizacion_recuperada->obtener_fullfillment()) {
  $url = FULFILLMENT_QUOTES;
} elseif ($cotizacion_recuperada->getSourcesSought() && in_array($comments, $noCommentsStatus, true)) {
  // Sources Sought quotes live on their own page at every in-progress stage.
  $url = SOURCES_SOUGHT;
} elseif ($cotizacion_recuperada->obtener_award() && in_array($comments, $noCommentsStatus)) {
  $url = AWARD . $canal;
} elseif ($comments === 'No Award - Pricing' || $comments === 'No Award - Technical') {
  $url = NO_AWARD;
} elseif ($cotizacion_recuperada->obtener_status() && in_array($comments, $noCommentsStatus)) {
  $url = SUBMITTED . $canal;
} elseif ($cotizacion_recuperada->obtener_completado() && in_array($comments, $noCommentsStatus)) {
  $url = COMPLETED . $canal;
} elseif (in_array($comments, $noBidComments)) {
  $url = NO_BID;
} elseif ($comments === 'Not submitted') {
  $url = NO_SUBMITTED;
} elseif (!empty($canal)) {
  $url = CHANNEL . $canal;
}

// Output the button if a URL is set
if ($url) {
  echo '<a class="btn btn-secondary btn-sm" id="go_back" href="' . $url . '"><i class="fa fa-reply mr-1"></i> Back</a>';
}