<?php
/**
 * Integration test for Import Services + the service audit trail
 * (features/import-services.md).
 *
 * Covers:
 *   - ServiceImporter::parseNumber(): `$1,200.50`, ` 3 `, `1,000` parse; junk does not.
 *   - ServiceImporter::readRows(): header skipped, fully blank rows skipped, spreadsheet row
 *     numbers kept (CSV + XLSX), unknown extension rejected.
 *   - ServiceImporter::validate(): all-or-nothing per-row errors by spreadsheet row number,
 *     zero data rows = error.
 *   - ServiceImporter::import(): Add (appends, totals = qty × price, rooms matched or created,
 *     blank Room → no room), Replace (old rows gone), Replace blocked by fulfillment records
 *     (nothing changes), descriptions stored HTML-escaped like add_service, one summary audit
 *     event and no per-row events.
 *   - AuditTrailRepository service helpers: created / per-field modified / no change → none /
 *     deleted.
 *   - import_services_template.php streams an xlsx whose first row is the 4 headers.
 *
 * DB rows are transaction-isolated (ROLLBACK).
 * Run:  docker exec lamp-php83 php /var/www/html/rfq/tests/php/import_services_test.php
 */

$root = __DIR__ . '/../../';
chdir($root); // the template script requires 'vendor/autoload.php' relatively

require_once $root . 'vendor/autoload.php';
require_once $root . 'app/Bootstrap/config.inc.php';
require_once $root . 'app/Bootstrap/Conexion.inc.php';
require_once $root . 'app/Quote/AuditTrail.inc.php';
require_once $root . 'app/Quote/AuditTrailRepository.inc.php';
require_once $root . 'app/Room/Room.inc.php';
require_once $root . 'app/Room/RoomRepository.inc.php';
require_once $root . 'app/Service/Service.inc.php';
require_once $root . 'app/Service/ServiceRepository.inc.php';
require_once $root . 'app/Service/ServiceImporter.inc.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$pass = 0; $fail = 0;
function check($label, $expected, $actual) {
  global $pass, $fail;
  $ok = $expected === $actual;
  if ($ok) { $pass++; echo "  PASS  $label\n"; }
  else     { $fail++; echo "  FAIL  $label — expected " . var_export($expected, true) . ", got " . var_export($actual, true) . "\n"; }
}

class FakeSessionUser {
  private $id; private $name;
  public function __construct($id, $name) { $this->id = $id; $this->name = $name; }
  public function obtener_id() { return $this->id; }
  public function obtener_nombre_usuario() { return $this->name; }
}
$_SESSION['user'] = new FakeSessionUser(7, 'RSantos');

function insertQuote($conexion) {
  $f = [
    'id_usuario' => 1, 'usuario_designado' => 1, 'canal' => 'ISTEST',
    'email_code' => 'IS-' . uniqid(), 'type_of_bid' => 'Services',
    'issue_date' => '01/01/1999', 'end_date' => '01/01/1999', 'status' => 0, 'completado' => 0,
    'comments' => 'No comments', 'award' => 0, 'payment_terms' => 'Net 30',
    'address' => '', 'ship_to' => '', 'ship_via' => '', 'taxes' => 0, 'profit' => 0,
    'additional' => '', 'shipping_cost' => 0, 'shipping' => '', 'fullfillment' => 0,
    'contract_number' => '', 'total_price' => 0,
    'invoice' => 0, 'submitted_invoice' => 0, 'deleted' => 0, 'name' => 'Import Services Test',
  ];
  $cols = array_keys($f);
  $sql = 'INSERT INTO rfq (' . implode(',', $cols) . ') VALUES (' . implode(',', array_map(fn($c) => ':' . $c, $cols)) . ')';
  $stmt = $conexion->prepare($sql);
  foreach ($f as $c => $v) { $stmt->bindValue(':' . $c, $v); }
  $stmt->execute();
  return (int)$conexion->lastInsertId();
}

function insertService($conexion, $idRfq, $desc, $idRoom = null) {
  $s = new Service('', $idRfq, $desc, 2, 10, 20, null, $idRoom);
  return (int)ServiceRepository::store_service($conexion, $s);
}

function servicesOf($conexion, $idRfq) {
  $st = $conexion->prepare('SELECT s.*, r.name AS room_name FROM services s LEFT JOIN rooms r ON r.id = s.id_room WHERE s.id_rfq = ? ORDER BY s.id');
  $st->execute([$idRfq]);
  return $st->fetchAll(PDO::FETCH_ASSOC);
}

function auditOf($conexion, $idRfq) {
  $st = $conexion->prepare('SELECT * FROM audit_trails WHERE id_rfq = ? ORDER BY id');
  $st->execute([$idRfq]);
  return $st->fetchAll(PDO::FETCH_ASSOC);
}

function writeCsv(array $lines) {
  $path = tempnam(sys_get_temp_dir(), 'is_csv');
  $fh = fopen($path, 'w');
  foreach ($lines as $l) { fputcsv($fh, $l); }
  fclose($fh);
  return $path;
}

/* ================= parseNumber ================= */
echo "[parseNumber: lenient on \$, commas and spaces]\n";
check('$1,200.50 → 1200.5', 1200.5, ServiceImporter::parseNumber('$1,200.50'));
check("' 3 ' → 3", 3.0, ServiceImporter::parseNumber(' 3 '));
check('1,000 → 1000', 1000.0, ServiceImporter::parseNumber('1,000'));
check('numeric cell 12.5 → 12.5', 12.5, ServiceImporter::parseNumber(12.5));
check('TBD → null', null, ServiceImporter::parseNumber('TBD'));
check('blank → null', null, ServiceImporter::parseNumber('  '));
check('-150 → -150', -150.0, ServiceImporter::parseNumber('-150'));

/* ================= readRows ================= */
echo "\n[readRows: header skipped, blank rows skipped, spreadsheet row numbers kept]\n";
$csv = writeCsv([
  ['Description', 'Quantity', 'Unit Price', 'Room'],
  ['Install', ' 3 ', '$1,200.50', 'Gym'],
  ['', '', '', ''],
  ['Survey', '1,000', '5', ''],
]);
$rows = ServiceImporter::readRows($csv, 'csv');
unlink($csv);
check('two data rows', 2, count($rows));
check('first data row is spreadsheet row 2', 2, array_keys($rows)[0]);
check('blank row 3 skipped, next is row 4', 4, array_keys($rows)[1]);
check('row 2 description', 'Install', $rows[2][0]);

$ss = new Spreadsheet();
$ss->getActiveSheet()->fromArray([
  ['Description', 'Quantity', 'Unit Price', 'Room'],
  ['Cabling', 4, 95, 'Lab'],
  [null, null, null, null],
  ['Tuning', 2, 165.5, null],
], null, 'A1');
$xlsx = tempnam(sys_get_temp_dir(), 'is_xlsx') . '.xlsx';
(new Xlsx($ss))->save($xlsx);
$rows = ServiceImporter::readRows($xlsx, 'xlsx');
unlink($xlsx);
check('xlsx: two data rows', 2, count($rows));
check('xlsx: rows 2 and 4', [2, 4], array_keys($rows));

$threw = false;
try { ServiceImporter::readRows(__FILE__, 'pdf'); } catch (InvalidArgumentException $e) { $threw = true; }
check('wrong extension is rejected', true, $threw);

/* ================= validate ================= */
echo "\n[validate: all-or-nothing with per-row errors]\n";
$v = ServiceImporter::validate([
  2 => ['Install', ' 3 ', '$1,200.50', 'Gym'],
  4 => ['Survey', '1,000', '5', ''],
]);
check('valid rows: no errors', [], $v['errors']);
check('valid rows: 2 normalized rows', 2, count($v['rows']));
check('row 2 quantity parsed', 3.0, $v['rows'][0]['quantity']);
check('row 2 unit price parsed', 1200.5, $v['rows'][0]['unit_price']);
check('row 2 room', 'Gym', $v['rows'][0]['room']);
check('row 4 blank room → null', null, $v['rows'][1]['room']);

$v = ServiceImporter::validate([
  2 => ['Good', '1', '10', ''],
  3 => ['   ', '1', '10', ''],
  4 => ['Bad price', '1', 'TBD', ''],
  5 => ['Zero qty', '0', '10', ''],
  6 => ['Negative', '1', '-150', ''],
]);
check('four rows rejected', 4, count($v['errors']));
check('errors are by spreadsheet row number', [3, 4, 5, 6], array_column($v['errors'], 'row'));
check('blank description message', 'Description is required', $v['errors'][0]['message']);
check('non-numeric price message', 'Unit Price is not a number ("TBD")', $v['errors'][1]['message']);
check('quantity 0 message', 'Quantity must be greater than 0', $v['errors'][2]['message']);
check('negative price message', 'Unit Price is negative (-150)', $v['errors'][3]['message']);
check('errors carry the field name', 'Unit Price', $v['errors'][1]['field']);

$v = ServiceImporter::validate([]);
check('empty file → one file-level error', 1, count($v['errors']));
check('empty file message', 'The file has no service rows', $v['errors'][0]['message']);

/* ================= import (DB) ================= */
$conexion = Conexion::obtener_conexion();
$conexion->beginTransaction();
try {
  echo "\n[import: Add appends, totals server-side, rooms matched or created]\n";
  $idRfq = insertQuote($conexion);
  $gym = RoomRepository::save($conexion, new Room('', $idRfq, 'Gym', null));
  $keepId = insertService($conexion, $idRfq, 'Existing line');
  $before = count(auditOf($conexion, $idRfq));

  $res = ServiceImporter::import($conexion, $idRfq, ServiceImporter::validate([
    2 => ['Install <b>&"\'', '3', '$1,200.50', ' gym '],
    3 => ['Survey', '2', '5', 'Media Lab'],
    4 => ['Freight', '1', '450', 'media lab'],
    5 => ['No room', '1', '0', ''],
  ])['rows'], 'append', 'svc<file>.xlsx');
  $svc = servicesOf($conexion, $idRfq);
  check('import succeeded', true, $res['success']);
  check('imported count', 4, $res['imported']);
  check('removed count (Add)', 0, $res['removed']);
  check('existing service untouched', $keepId, (int)$svc[0]['id']);
  check('5 services now', 5, count($svc));
  check('total = qty × unit price', '3601.50', $svc[1]['total_price']);
  check('description stored HTML-escaped like add_service', htmlspecialchars('Install <b>&"\'', ENT_QUOTES, 'UTF-8'), $svc[1]['description']);
  check('existing room reused (case-insensitive, trimmed)', (int)$gym, (int)$svc[1]['id_room']);
  check('new room created once for repeated names', $svc[2]['id_room'], $svc[3]['id_room']);
  check('new room name kept as typed', 'Media Lab', $svc[2]['room_name']);
  check('blank Room → no room', null, $svc[4]['id_room']);
  check('fulfillment_profit NULL', null, $svc[1]['fulfillment_profit']);
  $roomCount = $conexion->query('SELECT COUNT(*) FROM rooms WHERE id_rfq = ' . (int)$idRfq)->fetchColumn();
  check('rooms on quote: Gym + Media Lab only', 2, (int)$roomCount);

  $audit = auditOf($conexion, $idRfq);
  check('exactly one audit event for the import', $before + 1, count($audit));
  $msg = end($audit)['audit_trail'];
  check('audit mentions count', true, strpos($msg, '4 services') !== false);
  check('audit file name escaped', true, strpos($msg, 'svc&lt;file&gt;.xlsx') !== false);
  check('audit mode (Add)', true, strpos($msg, '(Add)') !== false);

  echo "\n[import: Replace removes old services]\n";
  $before = count(auditOf($conexion, $idRfq));
  $res = ServiceImporter::import($conexion, $idRfq, ServiceImporter::validate([
    2 => ['Only line', '1', '100', ''],
  ])['rows'], 'replace', 'r.csv');
  $svc = servicesOf($conexion, $idRfq);
  check('replace succeeded', true, $res['success']);
  check('removed = 5', 5, $res['removed']);
  check('only the file row remains', ['Only line'], array_column($svc, 'description'));
  $audit = auditOf($conexion, $idRfq);
  check('one audit event for replace (no per-row deletes)', $before + 1, count($audit));
  check('audit says Replace: 5 removed', true, strpos(end($audit)['audit_trail'], '(Replace: 5 removed)') !== false);
  check('singular "1 service"', true, strpos(end($audit)['audit_trail'], '1 service<') !== false);

  echo "\n[import: Replace blocked by fulfillment records]\n";
  $lockedId = (int)$svc[0]['id'];
  $conexion->prepare("INSERT INTO fulfillment_services (id_service, provider, quantity, unit_cost, other_cost, real_cost, payment_term, comments) VALUES (?, 'P', 1, 1, 0, 1, 'Net 30', '')")->execute([$lockedId]);
  check('servicesWithFulfillment counts it', 1, ServiceImporter::servicesWithFulfillment($conexion, $idRfq));
  $before = count(auditOf($conexion, $idRfq));
  $res = ServiceImporter::import($conexion, $idRfq, ServiceImporter::validate([
    2 => ['New', '1', '1', ''],
  ])['rows'], 'replace', 'x.csv');
  check('replace blocked', false, $res['success']);
  check('blocking message', "Replace isn't available: 1 service(s) on this quote have fulfillment records. Use Add, or remove those records first.", $res['message']);
  check('services unchanged', [$lockedId], array_map('intval', array_column(servicesOf($conexion, $idRfq), 'id')));
  check('no audit event on a blocked import', $before, count(auditOf($conexion, $idRfq)));
  check('outer transaction still open', true, $conexion->inTransaction());

  echo "\n[audit helpers: created / modified per field / no change / deleted]\n";
  $idRfq2 = insertQuote($conexion);
  $lab = RoomRepository::save($conexion, new Room('', $idRfq2, 'Lab <1>', null));
  $sid = insertService($conexion, $idRfq2, 'Desc &amp; one');
  AuditTrailRepository::create_audit_trail_service_created($conexion, $sid, 'Desc &amp; one', $idRfq2);
  $a = auditOf($conexion, $idRfq2);
  check('created: one event', 1, count($a));
  check('created: type item_created', 'item_created', $a[0]['action_type']);
  check('created: anchors #service{id}', true, strpos($a[0]['audit_trail'], 'href="#service' . $sid . '"') !== false);
  check('created: description not double-escaped', true, strpos($a[0]['audit_trail'], 'Description = Desc &amp; one') !== false);

  $svcBefore = ServiceRepository::get_service($conexion, $sid);
  AuditTrailRepository::service_events($conexion, $svcBefore, 'Desc &amp; one', '2', '10', null);
  check('no change → no events', 1, count(auditOf($conexion, $idRfq2)));

  AuditTrailRepository::service_events($conexion, $svcBefore, 'New desc', '3', '12.5', $lab);
  $a = array_slice(auditOf($conexion, $idRfq2), 1);
  check('4 changed fields → 4 events', 4, count($a));
  check('all item_modified', ['item_modified'], array_values(array_unique(array_column($a, 'action_type'))));
  $joined = implode("\n", array_column($a, 'audit_trail'));
  check('description event', true, strpos($joined, '<b>Description</b>') !== false && strpos($joined, 'Desc &amp; one &gt; New desc') === false && strpos($joined, 'Desc &amp; one > New desc') !== false);
  check('quantity event', true, strpos($joined, '<b>Quantity</b>') !== false);
  check('unit price event', true, strpos($joined, '<b>Unit Price</b>') !== false);
  check('room event by escaped name, blank → Empty', true, strpos($joined, 'Empty > Lab &lt;1&gt;') !== false);

  $n = count(auditOf($conexion, $idRfq2));
  AuditTrailRepository::create_audit_trail_service_deleted($conexion, 'Desc &amp; one', $idRfq2);
  $a = auditOf($conexion, $idRfq2);
  check('deleted: one more event', $n + 1, count($a));
  check('deleted: type item_deleted', 'item_deleted', end($a)['action_type']);
  check('deleted: message', true, strpos(end($a)['audit_trail'], '<b>Service</b> deleted') !== false);
} finally {
  $conexion->rollBack();
}

/* ================= template ================= */
echo "\n[import_services_template.php streams the 4-column header xlsx]\n";
$bytes = shell_exec('php ' . escapeshellarg($root . 'scripts/service/import_services_template.php'));
$tmp = tempnam(sys_get_temp_dir(), 'is_tpl') . '.xlsx';
file_put_contents($tmp, (string)$bytes);
$header = [];
try { $header = IOFactory::load($tmp)->getActiveSheet()->toArray()[0]; } catch (Throwable $e) {}
unlink($tmp);
check('header row exactly Description, Quantity, Unit Price, Room', ['Description', 'Quantity', 'Unit Price', 'Room'], $header);

echo "\n==== $pass passed, $fail failed ====\n";
exit($fail === 0 ? 0 : 1);
