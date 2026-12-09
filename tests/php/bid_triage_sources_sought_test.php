<?php
/**
 * Bid Triage + Sources Sought at Intake (features/bid-triage-sources-sought-intake.md).
 *
 * Channel lists (12 queries) exclude Sources Sought and keep the "Bid" comment; the Sources
 * Sought page lists every in-progress stage with a Status; the flag is written by New Quote
 * (insertar_cotizacion) and the Information drawer (save_information); the back button and
 * header badge follow the flag. DB-backed, rolled back.
 *
 * Run:  docker exec lamp-php83 php /var/www/html/rfq/tests/php/bid_triage_sources_sought_test.php
 */

$root = __DIR__ . '/../../';
require_once $root . 'app/Bootstrap/config.inc.php';
require_once $root . 'app/Bootstrap/routes.inc.php';
require_once $root . 'app/Bootstrap/Conexion.inc.php';
require_once $root . 'app/Quote/Rfq.inc.php';
require_once $root . 'app/Quote/RepositorioRfq.inc.php';
require_once $root . 'app/Report/PipelineMetricsRepository.inc.php';

$pass = 0; $fail = 0;
function check($label, $expected, $actual) {
  global $pass, $fail;
  if ($expected === $actual) { $pass++; echo "  PASS  $label\n"; }
  else { $fail++; echo "  FAIL  $label — expected " . var_export($expected, true) . ", got " . var_export($actual, true) . "\n"; }
}

$CANAL = 'BTSS-' . substr(uniqid(), -6);

function insertQuote($conexion, array $o) {
  global $CANAL;
  $f = array_merge([
    'id_usuario' => 1, 'usuario_designado' => 1, 'canal' => $CANAL,
    'email_code' => 'BTSS-' . uniqid(), 'type_of_bid' => 'IT', 'created_at' => '2099-03-15 00:00:00',
    'issue_date' => '03/15/2099', 'end_date' => '03/15/2099 10:00', 'status' => 0, 'completado' => 0,
    'comments' => 'No comments', 'award' => 0, 'payment_terms' => 'Net 30',
    'address' => '', 'ship_to' => '', 'ship_via' => '', 'taxes' => 0, 'profit' => 0,
    'additional' => '', 'shipping_cost' => 0, 'shipping' => '', 'fullfillment' => 0,
    'contract_number' => '', 'sources_sought' => 0, 'total_price' => 0,
    'invoice' => 0, 'submitted_invoice' => 0, 'deleted' => 0, 'name' => 'Bid triage test',
  ], $o);
  $cols = array_keys($f);
  $stmt = $conexion->prepare('INSERT INTO rfq (' . implode(',', $cols) . ') VALUES (:' . implode(',:', $cols) . ')');
  foreach ($f as $c => $v) { $stmt->bindValue(':' . $c, $v); }
  $stmt->execute();
  return (int)$conexion->lastInsertId();
}

/** Ids returned by one channel list + its two counts, all three must agree. */
function channel($conexion, $stage, $canal) {
  $rows = call_user_func(["RepositorioRfq", "get{$stage}QuotesByChannel"], $conexion, 0, 500, '', 0, 'asc', $canal);
  $total = (int)call_user_func(["RepositorioRfq", "getTotal{$stage}QuotesByChannelCount"], $conexion, $canal);
  $filtered = (int)call_user_func(["RepositorioRfq", "getTotalFiltered{$stage}QuotesByChannelCount"], $conexion, $canal, '');
  $ids = array_map('intval', array_column($rows, 'id'));
  sort($ids);
  return [$ids, $total, $filtered];
}

$conexion = Conexion::obtener_conexion();
$conexion->beginTransaction();
try {
  // A quote per (stage x comment x flag). Stage fields:
  $stages = [
    'Created'   => [],
    'Completed' => ['completado' => 1],
    'Submitted' => ['completado' => 1, 'status' => 1],
    'Award'     => ['completado' => 1, 'status' => 1, 'award' => 1],
  ];
  $ids = [];
  foreach ($stages as $stage => $fields) {
    foreach (['No comments', 'Bid', 'Working on it', ''] as $cm) {
      $ids[$stage]['sol'][$cm] = insertQuote($conexion, $fields + ['comments' => $cm]);
      $ids[$stage]['ss'][$cm]  = insertQuote($conexion, $fields + ['comments' => $cm, 'sources_sought' => 1]);
    }
    $ids[$stage]['nobid'] = insertQuote($conexion, $fields + ['comments' => 'No Bid']);
  }

  echo "[Channel lists: Bid stays, Sources Sought excluded — all 12 queries]\n";
  foreach ($stages as $stage => $_) {
    $expected = array_values($ids[$stage]['sol']);
    sort($expected);
    [$got, $total, $filtered] = channel($conexion, $stage, $CANAL);
    check("$stage list: solicitation quotes with '', No comments, Bid, Working on it", $expected, $got);
    check("$stage total count matches", count($expected), $total);
    check("$stage filtered count matches", count($expected), $filtered);
    check("$stage list has no SS quote", [], array_values(array_intersect($got, array_values($ids[$stage]['ss']))));
  }

  $sqlList = "rfq.comments IN (" . implode(', ', array_map(fn($c) => "'$c'", RepositorioRfq::IN_PROGRESS_COMMENTS)) . ")";
  check('IN_PROGRESS_COMMENTS_SQL mirrors IN_PROGRESS_COMMENTS', $sqlList, RepositorioRfq::IN_PROGRESS_COMMENTS_SQL);

  echo "[Sources Sought page]\n";
  $ssRows = RepositorioRfq::getSourcesSoughtQuotes($conexion, 0, 1000, '', 0, 'asc');
  $ssIds = array_map('intval', array_column($ssRows, 'id'));
  $byId = array_column($ssRows, null, 'id');
  $expectLabel = ['Created' => 'TBD', 'Completed' => 'Completed', 'Submitted' => 'Submitted', 'Award' => 'Award'];
  foreach ($stages as $stage => $_) {
    $present = !array_diff(array_values($ids[$stage]['ss']), $ssIds);
    check("SS page lists SS quotes at $stage", true, $present);
    check("SS page status at $stage", $expectLabel[$stage], $byId[$ids[$stage]['ss']['No comments']]['status_label'] ?? null);
    check("SS page has no solicitation quote at $stage", [], array_values(array_intersect($ssIds, array_values($ids[$stage]['sol']))));
  }
  check('SS page: Bid comment shows as Bid', 'Bid', $byId[$ids['Created']['ss']['Bid']]['status_label'] ?? null);
  check('SS page: row carries a status key for the pill', 'bid_decision', $byId[$ids['Created']['ss']['Bid']]['status_key'] ?? null);
  $ssLost = [
    insertQuote($conexion, ['sources_sought' => 1, 'comments' => 'No Bid']),
    insertQuote($conexion, ['sources_sought' => 1, 'comments' => 'Not submitted', 'completado' => 1]),
    insertQuote($conexion, ['sources_sought' => 1, 'comments' => 'Cancelled']),
    insertQuote($conexion, ['sources_sought' => 1, 'comments' => 'No Award - Pricing', 'status' => 1, 'completado' => 1]),
  ];
  $ssIds2 = array_map('intval', array_column(RepositorioRfq::getSourcesSoughtQuotes($conexion, 0, 1000, '', 0, 'asc'), 'id'));
  check('SS page excludes No Bid / Not submitted / Cancelled / No Award', [], array_values(array_intersect($ssIds2, $ssLost)));
  $total = (int)RepositorioRfq::getTotalSourcesSoughtQuotesCount($conexion);
  check('SS total count agrees with the list', count($ssIds2), $total);

  echo "[SS page status filter + counts]\n";
  $counts = RepositorioRfq::getSourcesSoughtStatusCounts($conexion);
  check('status counts cover the SS stages (Created TBD has 2: No comments + "")', true, ($counts['tbd'] ?? 0) >= 2);
  $onlyBid = RepositorioRfq::getSourcesSoughtQuotes($conexion, 0, 1000, '', 0, 'asc', 'bid_decision');
  check('status filter returns only that bucket', ['bid_decision'], array_values(array_unique(array_column($onlyBid, 'status_key'))));
  check('filtered count matches', count($onlyBid), (int)RepositorioRfq::getTotalFilteredSourcesSoughtQuotesCount($conexion, '', 'bid_decision'));
  $bogus = RepositorioRfq::getSourcesSoughtQuotes($conexion, 0, 1000, '', 0, 'asc', 'nope');
  check('unknown status filter = no filter', count($ssIds2), count($bogus));

  echo "[Saving the flag]\n";
  $intake = ['address' => '', 'ship_to' => '', 'ship_via' => '', 'taxes' => 0, 'profit' => 0, 'additional' => 0,
    'shipping' => '', 'shipping_cost' => 0, 'fullfillment' => 0, 'contract_number' => '', 'invoice' => 0,
    'submitted_invoice' => 0, 'fulfillment_pending' => 0, 'fulfillment_shipping_cost' => 0, 'total_cost' => 0, 'total_price' => 0,
    'internal_due_date' => '03/20/2099'];
  $newSs = new Rfq(['id_usuario' => 1, 'usuario_designado' => 1, 'canal' => $CANAL, 'email_code' => 'BTSS-NEW-' . uniqid(),
    'type_of_bid' => 'IT', 'issue_date' => '03/15/2099', 'end_date' => '03/15/2099 10:00', 'status' => 0, 'completado' => 0,
    'comments' => 'No comments', 'award' => 0, 'payment_terms' => 'Net 30', 'sources_sought' => 1, 'name' => 'SS intake'] + $intake);
  [$okIns, $idNew] = RepositorioRfq::insertar_cotizacion($conexion, $newSs);
  check('New Quote with Sources Sought saves sources_sought = 1', 1, RepositorioRfq::obtener_cotizacion_por_id($conexion, $idNew)->getSourcesSought());
  [$createdIds] = channel($conexion, 'Created', $CANAL);
  check('...and is absent from the Created list', false, in_array((int)$idNew, $createdIds, true));
  check('...and present on the SS page', true, in_array((int)$idNew, array_map('intval', array_column(RepositorioRfq::getSourcesSoughtQuotes($conexion, 0, 1000, '', 0, 'asc'), 'id')), true));
  $newSol = new Rfq(['id_usuario' => 1, 'usuario_designado' => 1, 'canal' => $CANAL, 'email_code' => 'BTSS-NEW-' . uniqid(),
    'type_of_bid' => 'IT', 'issue_date' => '03/15/2099', 'end_date' => '03/15/2099 10:00', 'status' => 0, 'completado' => 0,
    'comments' => 'No comments', 'award' => 0, 'payment_terms' => 'Net 30', 'name' => 'Default intake'] + $intake);
  [, $idDef] = RepositorioRfq::insertar_cotizacion($conexion, $newSol);
  check('Default New Quote saves sources_sought = 0', 0, RepositorioRfq::obtener_cotizacion_por_id($conexion, $idDef)->getSourcesSought());

  check('normalizeSourcesSought strict 0/1', [1, 1, 0, 0, 0, 0], array_map([Rfq::class, 'normalizeSourcesSought'], ['1', 1, '0', 'yes', null, '2']));

  $saveInfo = function ($id, $ss) use ($conexion, $CANAL) {
    return RepositorioRfq::save_information($conexion, null, null, '', '', 'IT', '03/15/2099', '03/15/2099 10:00',
      1, 'BTSS-SAVE-' . $id, $CANAL, '', 'No comments', '', '', $id, null, null, null, '03/20/2099', null, null, null, $ss);
  };
  $saveInfo($idDef, 1);
  check('Information drawer flips to Sources Sought', 1, RepositorioRfq::obtener_cotizacion_por_id($conexion, $idDef)->getSourcesSought());
  [$createdIds] = channel($conexion, 'Created', $CANAL);
  check('...which moves it off the Created list', false, in_array((int)$idDef, $createdIds, true));
  $saveInfo($idDef, 0);
  check('...and back to Solicitation', 0, RepositorioRfq::obtener_cotizacion_por_id($conexion, $idDef)->getSourcesSought());
  [$createdIds] = channel($conexion, 'Created', $CANAL);
  check('...which puts it back on the Created list', true, in_array((int)$idDef, $createdIds, true));
  $saveInfo($idDef, 1);
  $saveInfo($idDef, null);
  check('save_information without the field keeps the flag', 1, RepositorioRfq::obtener_cotizacion_por_id($conexion, $idDef)->getSourcesSought());

  echo "[Submit save does not touch the flag]\n";
  $script = file_get_contents($root . 'scripts/quote/guardar_editar_cotizacion.php');
  check('guardar_editar_cotizacion.php no longer reads/writes sources_sought', false, strpos($script, 'sources_sought') !== false);
  check('status checkbox has no hidden sources_sought input', false,
    stripos(file_get_contents($root . 'forms/quote/templates/status_checkbox.inc.php'), 'sources_sought') !== false);

  echo "[Back button + header badge]\n";
  $back = function ($o) {
    $cotizacion_recuperada = new Rfq(array_merge(['canal' => 'FedBid', 'comments' => 'No comments', 'status' => 0,
      'completado' => 0, 'award' => 0, 'fullfillment' => 0, 'invoice' => 0, 'deleted' => 0, 'sources_sought' => 0], $o));
    ob_start();
    include __DIR__ . '/../../forms/quote/templates/go_back_button.inc.php';
    preg_match('/href="([^"]+)"/', ob_get_clean(), $m);
    return $m[1] ?? null;
  };
  foreach (['Created' => [], 'Completed' => ['completado' => 1], 'Submitted' => ['completado' => 1, 'status' => 1],
            'Award' => ['completado' => 1, 'status' => 1, 'award' => 1]] as $stage => $f) {
    foreach (['No comments', 'Bid', 'Working on it'] as $cm) {
      check("back: SS at $stage ($cm) -> Sources Sought page", SOURCES_SOUGHT, $back($f + ['sources_sought' => 1, 'comments' => $cm]));
    }
  }
  check('back: solicitation Created+Bid -> channel', CHANNEL . 'FedBid', $back(['comments' => 'Bid']));
  check('back: solicitation Completed+Bid -> completed list', COMPLETED . 'FedBid', $back(['comments' => 'Bid', 'completado' => 1]));
  check('back: SS + No Bid -> No Bid page', NO_BID, $back(['sources_sought' => 1, 'comments' => 'No Bid']));
  check('back: Not submitted -> Not submitted page', NO_SUBMITTED, $back(['comments' => 'Not submitted', 'completado' => 1]));
  check('back: QuickBooks still counts as in-progress', AWARD . 'FedBid', $back(['comments' => 'QuickBooks', 'completado' => 1, 'status' => 1, 'award' => 1]));

  $header = function ($o) {
    $cotizacion_recuperada = new Rfq(array_merge(['comments' => 'No comments', 'status' => 0, 'completado' => 0, 'award' => 0,
      'fullfillment' => 0, 'invoice' => 0, 'sources_sought' => 0], $o));
    ob_start();
    include __DIR__ . '/../../plantillas/quote/templates/status_title.inc.php';
    return ob_get_clean();
  };
  check('header: SS badge at Created', true, strpos($header(['sources_sought' => 1]), 'bt-ss-badge') !== false);
  check('header: SS badge beside Award', true, (fn($h) => strpos($h, 'bt-ss-badge') !== false && strpos($h, 'Award') !== false)($header(['sources_sought' => 1, 'award' => 1, 'status' => 1, 'completado' => 1])));
  check('header: SS submitted shows Submitted too', true, strpos($header(['sources_sought' => 1, 'status' => 1, 'completado' => 1]), 'Submitted') !== false);
  check('header: no badge for a solicitation', false, strpos($header(['status' => 1, 'completado' => 1]), 'bt-ss-badge') !== false);
} finally {
  $conexion->rollBack();
}

echo "\n==== $pass passed, $fail failed ====\n";
exit($fail === 0 ? 0 : 1);
