<?php
/**
 * Integration test for PipelineMetricsRepository.
 *
 * Inserts a controlled set of quotes in a far-future sentinel year (so it never
 * collides with real data), runs the aggregations, asserts every bucket / KPI /
 * win-loss invariant, then ROLLS BACK so nothing persists.
 *
 * Run:  docker exec lamp-php83 php /var/www/html/rfq/tests/php/pipeline_metrics_test.php
 */

$root = __DIR__ . '/../../';
require_once $root . 'app/Bootstrap/config.inc.php';
require_once $root . 'app/Bootstrap/Conexion.inc.php';
require_once $root . 'app/Quote/Rfq.inc.php';
require_once $root . 'app/Report/PipelineMetricsRepository.inc.php';

$YEAR = 2099;                 // sentinel period — isolated from production rows
$period = ['mode' => 'year', 'year' => $YEAR];

$pass = 0; $fail = 0;
function check($label, $expected, $actual) {
  global $pass, $fail;
  $ok = $expected === $actual;
  if ($ok) { $pass++; echo "  PASS  $label\n"; }
  else     { $fail++; echo "  FAIL  $label — expected " . var_export($expected, true) . ", got " . var_export($actual, true) . "\n"; }
}

$conexion = Conexion::obtener_conexion();

/** Insert one rfq row with sane required-column defaults. Returns the new id. */
function insertQuote($conexion, $year, array $o) {
  $issue = sprintf('03/15/%d', $year); // Q1, March
  $f = array_merge([
    'id_usuario' => 1, 'usuario_designado' => 1, 'canal' => 'PMTEST',
    'email_code' => 'PMTEST-' . uniqid(), 'type_of_bid' => 'IT',
    'created_at' => sprintf('%04d-03-15 00:00:00', $year), // cohort date (Q1, March)
    'issue_date' => $issue, 'end_date' => $issue, 'status' => 0, 'completado' => 0,
    'comments' => 'No comments', 'award' => 0, 'payment_terms' => 'Net 30',
    'address' => '', 'ship_to' => '', 'ship_via' => '', 'taxes' => 0, 'profit' => 0,
    'additional' => '', 'shipping_cost' => 0, 'shipping' => '', 'fullfillment' => 0,
    'contract_number' => '', 'sources_sought' => 0, 'total_price' => 0,
    'invoice' => 0, 'submitted_invoice' => 0, 'deleted' => 0, 'name' => 'Test Opportunity',
  ], $o);
  $cols = array_keys($f);
  $ph = array_map(fn($c) => ':' . $c, $cols);
  $sql = 'INSERT INTO rfq (' . implode(',', $cols) . ') VALUES (' . implode(',', $ph) . ')';
  $stmt = $conexion->prepare($sql);
  foreach ($f as $c => $v) { $stmt->bindValue(':' . $c, $v); }
  $stmt->execute();
  return (int)$conexion->lastInsertId();
}

/** Insert one services line item for a quote (drives the services subtotal). */
function insertService($conexion, $id_rfq, $total_price) {
  $sql = 'INSERT INTO services (id_rfq, description, quantity, unit_price, total_price)
          VALUES (:id_rfq, :description, :quantity, :unit_price, :total_price)';
  $stmt = $conexion->prepare($sql);
  $stmt->bindValue(':id_rfq', $id_rfq, PDO::PARAM_INT);
  $stmt->bindValue(':description', 'PMTEST service');
  $stmt->bindValue(':quantity', 1);
  $stmt->bindValue(':unit_price', $total_price);
  $stmt->bindValue(':total_price', $total_price);
  $stmt->execute();
  return (int)$conexion->lastInsertId();
}

$conexion->beginTransaction();
try {
  // ---- controlled dataset (12 quotes covering every bucket) ----
  $ids = [];
  // 2 awards (won) — category IT
  $ids['award1'] = insertQuote($conexion, $YEAR, ['award' => 1, 'status' => 1, 'completado' => 1, 'total_price' => 100, 'type_of_bid' => 'IT']);
  $ids['award2'] = insertQuote($conexion, $YEAR, ['fullfillment' => 1, 'status' => 1, 'completado' => 1, 'total_price' => 200, 'type_of_bid' => 'IT']);
  // 2 lost
  $ids['lostP'] = insertQuote($conexion, $YEAR, ['status' => 1, 'completado' => 1, 'comments' => 'No Award - Pricing', 'total_price' => 50, 'type_of_bid' => 'Services']);
  $ids['lostT'] = insertQuote($conexion, $YEAR, ['status' => 1, 'completado' => 1, 'comments' => 'No Award - Technical', 'total_price' => 60, 'type_of_bid' => 'Services']);
  // 2 regular submitted (pending) — category Services
  $ids['sub1'] = insertQuote($conexion, $YEAR, ['status' => 1, 'completado' => 1, 'total_price' => 70, 'type_of_bid' => 'Services']);
  $ids['sub2'] = insertQuote($conexion, $YEAR, ['status' => 1, 'completado' => 1, 'total_price' => 80, 'type_of_bid' => 'Services']);
  // 1 submitted sources-sought (excluded from win/loss)
  $ids['ss'] = insertQuote($conexion, $YEAR, ['status' => 1, 'completado' => 1, 'sources_sought' => 1, 'total_price' => 90, 'type_of_bid' => 'Audio Visual']);
  // 1 not submitted (priced), 1 no bid (priced), 1 completed, 1 tbd, 1 cancelled
  $ids['ns']  = insertQuote($conexion, $YEAR, ['completado' => 1, 'comments' => 'Not submitted', 'total_price' => 10]);
  $ids['nb']  = insertQuote($conexion, $YEAR, ['completado' => 1, 'comments' => 'No Bid', 'total_price' => 5]);
  $ids['bid'] = insertQuote($conexion, $YEAR, ['completado' => 1, 'comments' => 'No comments']);
  $ids['tbd'] = insertQuote($conexion, $YEAR, ['completado' => 0, 'comments' => 'No comments']);
  $ids['can'] = insertQuote($conexion, $YEAR, ['completado' => 1, 'comments' => 'Cancelled']);
  // "Working on it" bucket (feature: pipeline-working-on-it-status.md)
  $ids['woi'] = insertQuote($conexion, $YEAR, ['completado' => 0, 'comments' => 'Working on it', 'total_price' => 15]);
  // pricing wins once completado=1, even if comments still says "Working on it" -> buckets as 'completed'
  $ids['woiPriced'] = insertQuote($conexion, $YEAR, ['completado' => 1, 'comments' => 'Working on it', 'total_price' => 25]);

  $m = PipelineMetricsRepository::getMetrics($conexion, $period);

  // ---- KPIs ----
  echo "[KPIs]\n";
  check('total pipeline count', 14, $m['count']);
  check('totalValue sum', 705.0, (float)$m['totalValue']);
  check('submittedCount (all submitted-keys)', 7, $m['submittedCount']);
  check('awardedCount', 2, $m['awardedCount']);
  check('lostCount', 2, $m['lostCount']);
  check('pendingCount (tbd+bid_decision+working_on_it+completed+submitted)', 7, $m['pendingCount']);

  // ---- status distribution ----
  echo "[Status distribution]\n";
  $byKey = [];
  foreach ($m['status'] as $s) { $byKey[$s['key']] = $s['count']; }
  check('status: award=2', 2, $byKey['award']);
  check('status: no_award_pricing=1', 1, $byKey['no_award_pricing']);
  check('status: no_award_technical=1', 1, $byKey['no_award_technical']);
  check('status: submitted=3 (a submitted SS quote is plain Submitted)', 3, $byKey['submitted']);
  check('status: submitted_ss bucket is gone', false, isset($byKey['submitted_ss']));
  check('status: not_submitted=1', 1, $byKey['not_submitted']);
  check('status: no_bid=1', 1, $byKey['no_bid']);
  check('status: completed=2 (original priced + Working on it once priced)', 2, $byKey['completed']);
  check('status: bid_decision=0 (no Bid comments in this set)', 0, $byKey['bid_decision']);
  check('status: old bid key is gone', false, isset($byKey['bid']));
  check('status: tbd=1', 1, $byKey['tbd']);
  check('status: cancelled=1', 1, $byKey['cancelled']);
  check('status: working_on_it=1 (priced one buckets as bid instead)', 1, $byKey['working_on_it']);
  check('status series has all 11 buckets', 11, count($m['status']));

  // ---- win/loss math (denom = submitted(2)+award(2)+lost(2) = 6; rate = 2/6) ----
  echo "[Win/Loss]\n";
  check('winLoss denominator', 6, $m['winLoss']['denominator']);
  check('winLoss awarded', 2, $m['winLoss']['awarded']);
  check('winLoss noAward', 2, $m['winLoss']['noAward']);
  check('winLoss pending (regular submitted only, SS excluded)', 2, $m['winLoss']['pending']);
  check('winRate = 2/6 rounded', 0.3333, $m['winRate']);
  $shares = $m['winLoss']['awarded'] + $m['winLoss']['noAward'] + $m['winLoss']['pending'];
  check('three win/loss slices sum to denominator', $m['winLoss']['denominator'], $shares);

  // ---- category breakdowns ----
  echo "[Category breakdowns]\n";
  $awardsByCat = [];
  foreach ($m['awardsByCategory'] as $c) { $awardsByCat[$c['category']] = $c['count']; }
  check('awards by category: IT=2', 2, $awardsByCat['IT'] ?? 0);
  check('awards by category: no Services awards', 0, $awardsByCat['Services'] ?? 0);
  $subByCat = [];
  foreach ($m['submittedByCategory'] as $c) { $subByCat[$c['category']] = $c['count']; }
  // Services submitted-keys: 2 regular submitted + 2 lost (lost are submitted-keys) = 4
  check('submitted by category: Services=4', 4, $subByCat['Services'] ?? 0);
  check('submitted by category: IT=2 (the 2 awards)', 2, $subByCat['IT'] ?? 0);

  // ---- pricing effort (priced = completado=1; here all but tbd = 11 priced) ----
  echo "[Pricing effort]\n";
  $pb = [];
  foreach ($m['pricing']['buckets'] as $b) { $pb[$b['key']] = $b['count']; }
  check('pricing total (completado=1)', 12, $m['pricing']['total']);
  check('pricing submitted (submitted-keys, priced)', 7, $pb['submitted']);
  check('pricing not_submitted', 1, $pb['not_submitted']);
  check('pricing no_bid', 1, $pb['no_bid']);

  // ---- drill-down ----
  echo "[Drill-down]\n";
  $d = PipelineMetricsRepository::getDrillDown($conexion, $period, ['type' => 'status', 'key' => 'award']);
  check('drill status=award returns 2', 2, count($d));
  $d2 = PipelineMetricsRepository::getDrillDown($conexion, $period, ['type' => 'winloss', 'key' => 'pending']);
  check('drill winloss=pending returns 2 (regular submitted)', 2, count($d2));
  $d3 = PipelineMetricsRepository::getDrillDown($conexion, $period, ['type' => 'category', 'bucket' => 'submitted', 'category' => 'Services']);
  check('drill category Services submitted returns 4', 4, count($d3));
  $d4 = PipelineMetricsRepository::getDrillDown($conexion, $period, ['type' => 'priced', 'key' => 'no_bid']);
  check('drill priced no_bid returns 1', 1, count($d4));
  $d5 = PipelineMetricsRepository::getDrillDown($conexion, $period, ['type' => 'status', 'key' => 'working_on_it']);
  check('drill status=working_on_it returns 1 (the unpriced one only)', 1, count($d5));
  check('drill working_on_it row is the unpriced quote', $ids['woi'], $d5[0]['id'] ?? null);
  $hasShape = !empty($d) && isset($d[0]['id'], $d[0]['code'], $d[0]['name'], $d[0]['category'], $d[0]['value'], $d[0]['status']);
  check('drill row shape has required fields', true, $hasShape);

  // ---- empty period ----
  echo "[Empty period]\n";
  $empty = PipelineMetricsRepository::getMetrics($conexion, ['mode' => 'year', 'year' => 2098]);
  check('empty period flagged', true, $empty['empty']);
  check('empty period winRate null', null, $empty['winRate']);
  check('empty period count 0', 0, $empty['count']);

  // ---- quarter/month scoping (rows are in Q1 / March) ----
  echo "[Period scoping]\n";
  $q1 = PipelineMetricsRepository::getMetrics($conexion, ['mode' => 'quarter', 'year' => $YEAR, 'quarter' => 1]);
  check('Q1 count = 14', 14, $q1['count']);
  $q2 = PipelineMetricsRepository::getMetrics($conexion, ['mode' => 'quarter', 'year' => $YEAR, 'quarter' => 2]);
  check('Q2 count = 0', 0, $q2['count']);
  $mar = PipelineMetricsRepository::getMetrics($conexion, ['mode' => 'month', 'year' => $YEAR, 'month' => 3]);
  check('March count = 14', 14, $mar['count']);
  $apr = PipelineMetricsRepository::getMetrics($conexion, ['mode' => 'month', 'year' => $YEAR, 'month' => 4]);
  check('April count = 0', 0, $apr['count']);

  // ---- services-inclusive value (bug: pipeline $ must include services subtotal) ----
  // Isolated sentinel year: one awarded quote, total_price=100, plus two services (30+20).
  // Every money figure must equal 150 = total_price + sum(services.total_price), not 100.
  echo "[Services-inclusive value]\n";
  $SVC_YEAR = 2097;
  $svcPeriod = ['mode' => 'year', 'year' => $SVC_YEAR];
  $svcAward = insertQuote($conexion, $SVC_YEAR, [
    'award' => 1, 'status' => 1, 'completado' => 1, 'total_price' => 100, 'type_of_bid' => 'Services',
  ]);
  insertService($conexion, $svcAward, 30);
  insertService($conexion, $svcAward, 20);
  $sm = PipelineMetricsRepository::getMetrics($conexion, $svcPeriod);
  check('awardedValue includes services subtotal (100+30+20)', 150.0, (float)$sm['awardedValue']);
  check('totalValue includes services subtotal',               150.0, (float)$sm['totalValue']);
  check('submittedValue includes services subtotal',           150.0, (float)$sm['submittedValue']);
  $sd = PipelineMetricsRepository::getDrillDown($conexion, $svcPeriod, ['type' => 'status', 'key' => 'award']);
  check('drill-down row value includes services subtotal', 150.0, (float)($sd[0]['value'] ?? 0));

  // ---- Status by user (feature: pipeline-status-by-user.md) ----
  echo "[Status by user]\n";
  $mkUser = function ($name) use ($conexion) {
    $stmt = $conexion->prepare("INSERT INTO usuarios (nombre_usuario, password, nombres, apellidos, cargo, email, status, notif_inapp, notif_email)
                                 VALUES (:u, 'x', :n, 'Test', '3', :e, 1, 1, 0)");
    $stmt->execute([':u' => $name, ':n' => $name, ':e' => $name . '@test.local']);
    return (int)$conexion->lastInsertId();
  };
  $BU_YEAR = 2096;
  $buPeriod = ['mode' => 'year', 'year' => $BU_YEAR];
  $userZ = $mkUser('pm_zzz_' . uniqid()); // sorts after userA alphabetically
  $userA = $mkUser('pm_aaa_' . uniqid());
  $buZ1 = insertQuote($conexion, $BU_YEAR, ['usuario_designado' => $userZ, 'award' => 1, 'status' => 1, 'completado' => 1, 'type_of_bid' => 'IT']);
  $buZ2 = insertQuote($conexion, $BU_YEAR, ['usuario_designado' => $userZ, 'completado' => 1, 'comments' => 'No comments']);
  $buA1 = insertQuote($conexion, $BU_YEAR, ['usuario_designado' => $userA, 'status' => 1, 'completado' => 1]);
  // usuario_designado is NOT NULL with no FK constraint; a dangling id (no matching usuarios row)
  // is how an "unassigned" quote is represented — the INNER JOIN to usuarios excludes it.
  insertQuote($conexion, $BU_YEAR, ['usuario_designado' => 999999, 'completado' => 1]);

  $byUser = PipelineMetricsRepository::getStatusByUser($conexion, $buPeriod);
  check('byUser: 2 users with quotes (no-designated-user excluded)', 2, count($byUser));
  check('byUser: sorted alphabetically (aaa before zzz)', $userA, $byUser[0]['userId']);
  check('byUser: userZ total = 2', 2, $byUser[1]['total']);
  check('byUser: userZ award count = 1', 1, $byUser[1]['counts']['award']);
  check('byUser: userZ completed count = 1', 1, $byUser[1]['counts']['completed']);
  check('byUser: all 11 status keys present, zero-filled', 11, count($byUser[0]['counts']));

  $mFull = PipelineMetricsRepository::getMetrics($conexion, $buPeriod);
  check('getMetrics() wires byUser through', count($byUser), count($mFull['byUser']));

  $dUserAward = PipelineMetricsRepository::getDrillDown($conexion, $buPeriod, ['type' => 'byUser', 'user' => $userZ, 'key' => 'award']);
  check('drill byUser scoped to userZ+award returns 1', 1, count($dUserAward));
  check('drill byUser row is the right quote', $buZ1, $dUserAward[0]['id'] ?? null);
  $dUserWrong = PipelineMetricsRepository::getDrillDown($conexion, $buPeriod, ['type' => 'byUser', 'user' => $userA, 'key' => 'award']);
  check('drill byUser scoped to userA+award returns 0 (userA has no award)', 0, count($dUserWrong));

  // ---- Type of Contract breakdown (feature: pipeline-type-of-contract.md) ----
  echo "[Type of Contract breakdown]\n";
  $CT_YEAR = 2095;
  $ctPeriod = ['mode' => 'year', 'year' => $CT_YEAR];
  insertQuote($conexion, $CT_YEAR, ['type_of_contract' => 'RFQ - VAR']);
  insertQuote($conexion, $CT_YEAR, ['type_of_contract' => 'RFQ - VAR']);
  insertQuote($conexion, $CT_YEAR, ['type_of_contract' => 'Professional Services']);
  $ctBlank1 = insertQuote($conexion, $CT_YEAR, ['type_of_contract' => null]);
  $ctBlank2 = insertQuote($conexion, $CT_YEAR, ['type_of_contract' => '']);

  $ctSeries = PipelineMetricsRepository::contractTypeBreakdown($conexion, $ctPeriod);
  $ctByCat = [];
  foreach ($ctSeries as $c) { $ctByCat[$c['category']] = $c['count']; }
  check('contract type: RFQ - VAR = 2', 2, $ctByCat['RFQ - VAR'] ?? 0);
  check('contract type: Professional Services = 1', 1, $ctByCat['Professional Services'] ?? 0);
  check('contract type: null + blank merge into one Uncategorized = 2', 2, $ctByCat['Uncategorized'] ?? 0);
  check('contract type: exactly 3 non-zero buckets', 3, count($ctSeries));

  $mCt = PipelineMetricsRepository::getMetrics($conexion, $ctPeriod);
  check('getMetrics() wires contractType through', count($ctSeries), count($mCt['contractType']));

  $dCt = PipelineMetricsRepository::getDrillDown($conexion, $ctPeriod, ['type' => 'contractType', 'category' => 'RFQ - VAR']);
  check('drill contractType=RFQ - VAR returns 2', 2, count($dCt));
  $dCtUncat = PipelineMetricsRepository::getDrillDown($conexion, $ctPeriod, ['type' => 'contractType', 'category' => 'Uncategorized']);
  $dCtUncatIds = array_map(fn($r) => $r['id'], $dCtUncat);
  check('drill contractType=Uncategorized returns both null and blank rows', true,
    in_array($ctBlank1, $dCtUncatIds, true) && in_array($ctBlank2, $dCtUncatIds, true));
  check('drill contractType=Uncategorized returns exactly 2', 2, count($dCtUncat));

  // ---- Bid triage + Sources Sought (features/bid-triage-sources-sought-intake.md) ----
  echo "[Bid triage buckets]\n";
  $BT_YEAR = 2094;
  $btPeriod = ['mode' => 'year', 'year' => $BT_YEAR];
  $bt = [];
  $bt['bid']        = insertQuote($conexion, $BT_YEAR, ['comments' => 'Bid']);
  $bt['woi']        = insertQuote($conexion, $BT_YEAR, ['comments' => 'Working on it']);
  $bt['completed']  = insertQuote($conexion, $BT_YEAR, ['completado' => 1, 'comments' => 'Bid']);
  $bt['ssSub']      = insertQuote($conexion, $BT_YEAR, ['status' => 1, 'completado' => 1, 'sources_sought' => 1, 'total_price' => 40]);
  $bt['ssAward']    = insertQuote($conexion, $BT_YEAR, ['status' => 1, 'completado' => 1, 'award' => 1, 'sources_sought' => 1]);
  $bt['ssLost']     = insertQuote($conexion, $BT_YEAR, ['status' => 1, 'completado' => 1, 'sources_sought' => 1, 'comments' => 'No Award - Pricing']);
  $bt['ssBid']      = insertQuote($conexion, $BT_YEAR, ['comments' => 'Bid', 'sources_sought' => 1]);
  $bt['solSub']     = insertQuote($conexion, $BT_YEAR, ['status' => 1, 'completado' => 1]);
  $bt['solAward']   = insertQuote($conexion, $BT_YEAR, ['status' => 1, 'completado' => 1, 'award' => 1]);
  $bt['tbd']        = insertQuote($conexion, $BT_YEAR, ['comments' => '']);

  $btRows = PipelineMetricsRepository::getDrillDown($conexion, $btPeriod, ['type' => 'status', 'key' => 'bid_decision']);
  check("comment Bid -> Bid bucket (and only those two)", [$bt['bid'], $bt['ssBid']], (function ($r) { $i = array_column($r, 'id'); sort($i); return $i; })($btRows));
  check('Bid bucket label is "Bid"', 'Bid', $btRows[0]['status'] ?? null);
  $btComp = PipelineMetricsRepository::getDrillDown($conexion, $btPeriod, ['type' => 'status', 'key' => 'completed']);
  check('completado=1 beats a Bid comment -> Completed', [$bt['completed']], array_column($btComp, 'id'));
  $btWoi = PipelineMetricsRepository::getDrillDown($conexion, $btPeriod, ['type' => 'status', 'key' => 'working_on_it']);
  check('Working on it -> Working on it', [$bt['woi']], array_column($btWoi, 'id'));

  // getSheetStatus() and STATUS_CASE agree for every quote in the set
  $sheetToKey = ['AWARD' => 'award', 'NO AWARD-PRICING' => 'no_award_pricing', 'NO AWARD-TECHNICAL' => 'no_award_technical',
    'SUBMITTED' => 'submitted', 'NOT SUBMITTED' => 'not_submitted', 'CANCELLED' => 'cancelled', 'NO BID' => 'no_bid',
    'COMPLETED' => 'completed', 'WORKING ON IT' => 'working_on_it', 'BID' => 'bid_decision', 'TBD' => 'tbd'];
  $agreeCases = [
    ['comments' => 'Bid'], ['comments' => 'Working on it'], ['comments' => 'Bid', 'completado' => 1],
    ['comments' => 'Working on it', 'completado' => 1], ['status' => 1, 'sources_sought' => 1],
    ['status' => 1], ['award' => 1, 'sources_sought' => 1], ['comments' => 'No Bid'], ['comments' => 'Cancelled'],
    ['comments' => 'Not submitted'], ['comments' => 'No Award - Technical', 'status' => 1], ['comments' => ''],
  ];
  $agree = true;
  foreach ($agreeCases as $case) {
    $row = array_merge(['award' => 0, 'fullfillment' => 0, 'invoice' => 0, 'submitted_invoice' => 0,
      'comments' => 'No comments', 'status' => 0, 'completado' => 0, 'sources_sought' => 0], $case);
    $phpKey = $sheetToKey[(new Rfq($row))->getSheetStatus()] ?? '?';
    $stmt = $conexion->prepare("SELECT " . PipelineMetricsRepository::STATUS_CASE . " FROM (SELECT :award AS award, :ff AS fullfillment,
      :inv AS invoice, :si AS submitted_invoice, :cm AS comments, :st AS status, :cp AS completado, :ss AS sources_sought) rfq");
    $stmt->execute([':award' => $row['award'], ':ff' => $row['fullfillment'], ':inv' => $row['invoice'], ':si' => $row['submitted_invoice'],
      ':cm' => $row['comments'], ':st' => $row['status'], ':cp' => $row['completado'], ':ss' => $row['sources_sought']]);
    $sqlKey = $stmt->fetchColumn();
    if ($phpKey !== $sqlKey) { $agree = false; echo "    mismatch for " . json_encode($case) . ": php=$phpKey sql=$sqlKey\n"; }
  }
  check('getSheetStatus() and STATUS_CASE agree for every case', true, $agree);
  check('STATUSES has 11 buckets incl. bid_decision + completed', 11, count(PipelineMetricsRepository::STATUSES));
  check('SUBMITTED_KEYS', ['submitted', 'award', 'no_award_pricing', 'no_award_technical'], PipelineMetricsRepository::SUBMITTED_KEYS);
  check('PENDING_KEYS', ['tbd', 'bid_decision', 'working_on_it', 'completed', 'submitted'], PipelineMetricsRepository::PENDING_KEYS);

  echo "[Win/Loss excludes Sources Sought]\n";
  $btM = PipelineMetricsRepository::getMetrics($conexion, $btPeriod);
  // awards: ssAward + solAward = 2; lost: ssLost = 1; pending: solSub only (ssSub excluded) = 1
  check('win/loss pending excludes SS submitted', 1, $btM['winLoss']['pending']);
  check('win/loss awarded keeps SS awards (unchanged behaviour)', 2, $btM['winLoss']['awarded']);
  check('win/loss noAward keeps SS losses (unchanged behaviour)', 1, $btM['winLoss']['noAward']);
  check('win/loss denominator = 2 + 1 + 1', 4, $btM['winLoss']['denominator']);
  $btPend = PipelineMetricsRepository::getDrillDown($conexion, $btPeriod, ['type' => 'winloss', 'key' => 'pending']);
  check('win/loss pending drill excludes SS', [$bt['solSub']], array_column($btPend, 'id'));

  echo "[Scope filter]\n";
  $solM = PipelineMetricsRepository::getMetrics($conexion, $btPeriod + ['scope' => 'solicitation']);
  $ssM  = PipelineMetricsRepository::getMetrics($conexion, $btPeriod + ['scope' => 'sources_sought']);
  $allM = PipelineMetricsRepository::getMetrics($conexion, $btPeriod + ['scope' => 'bogus']);
  check('scope all count', 10, $btM['count']);
  check('scope solicitation count', 6, $solM['count']);
  check('scope sources_sought count', 4, $ssM['count']);
  check('unknown scope = all', 10, $allM['count']);
  check('metrics payload echoes scope', 'sources_sought', $ssM['period']['scope']);
  $ssByUser = array_sum(array_map(fn($u) => $u['total'], $ssM['byUser']));
  check('scope reaches byUser', 4, $ssByUser);
  check('scope reaches pricing effort', 3, $ssM['pricing']['total']);
  $ssDrill = PipelineMetricsRepository::getDrillDown($conexion, $btPeriod + ['scope' => 'sources_sought'], ['type' => 'status', 'key' => 'submitted']);
  check('scope reaches drill-down', [$bt['ssSub']], array_column($ssDrill, 'id'));
  $solDrill = PipelineMetricsRepository::getDrillDown($conexion, $btPeriod + ['scope' => 'solicitation'], ['type' => 'status', 'key' => 'submitted']);
  check('scope solicitation drill-down', [$bt['solSub']], array_column($solDrill, 'id'));
  check('normalizeScope whitelist', ['all', 'solicitation', 'sources_sought', 'all', 'all'],
    array_map([PipelineMetricsRepository::class, 'normalizeScope'], ['all', 'solicitation', 'sources_sought', 'ss', null]));

} finally {
  $conexion->rollBack(); // leave the DB exactly as we found it
}

echo "\n==== $pass passed, $fail failed ====\n";
exit($fail === 0 ? 0 : 1);
