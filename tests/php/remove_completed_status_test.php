<?php
/**
 * Bug fix: "Remove Completed" + audit events for every Remove … status action.
 *
 *   - RepositorioRfq::remove_completed() sets completado = 0, so getSheetStatus()
 *     falls back to the previous bucket (Created, or Bid when the comment is Bid).
 *   - AuditTrailRepository::quote_status_removed_audit_trail() writes a status_change
 *     row for Completed / Award / Fulfillment / Invoice.
 *   - The Completed badge links to REMOVE_COMPLETED.
 *
 * Transaction-isolated (ROLLBACK).
 * Run:  docker exec lamp-php83 php /var/www/html/rfq/tests/php/remove_completed_status_test.php
 */

$root = __DIR__ . '/../../';
require_once $root . 'app/Bootstrap/config.inc.php';
require_once $root . 'app/Bootstrap/routes.inc.php';
require_once $root . 'app/Bootstrap/Conexion.inc.php';
require_once $root . 'app/Quote/Rfq.inc.php';
require_once $root . 'app/Quote/RepositorioRfq.inc.php';
require_once $root . 'app/Quote/AuditTrail.inc.php';
require_once $root . 'app/Comment/RepositorioComment.inc.php';
require_once $root . 'app/Quote/AuditTrailRepository.inc.php';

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

function insertQuote($conexion, array $o = []) {
  $f = array_merge([
    'id_usuario' => 1, 'usuario_designado' => 1, 'canal' => 'RCTEST',
    'email_code' => 'RC-' . uniqid(), 'type_of_bid' => 'IT',
    'issue_date' => '01/01/1999', 'end_date' => '01/01/1999', 'status' => 0, 'completado' => 1,
    'comments' => 'No comments', 'award' => 0, 'payment_terms' => 'Net 30',
    'address' => '', 'ship_to' => '', 'ship_via' => '', 'taxes' => 0, 'profit' => 0,
    'additional' => '', 'shipping_cost' => 0, 'shipping' => '', 'fullfillment' => 0,
    'contract_number' => '', 'total_price' => 0,
    'invoice' => 0, 'submitted_invoice' => 0, 'deleted' => 0, 'name' => 'Remove Completed Test',
  ], $o);
  $cols = array_keys($f);
  $ph = array_map(fn($c) => ':' . $c, $cols);
  $stmt = $conexion->prepare('INSERT INTO rfq (' . implode(',', $cols) . ') VALUES (' . implode(',', $ph) . ')');
  foreach ($f as $c => $v) { $stmt->bindValue(':' . $c, $v); }
  $stmt->execute();
  return (int)$conexion->lastInsertId();
}

function readAudit($conexion, $id_rfq) {
  $stmt = $conexion->prepare('SELECT username, action_type, id_user, audit_trail FROM audit_trails WHERE id_rfq = :id ORDER BY id DESC');
  $stmt->bindValue(':id', $id_rfq, PDO::PARAM_INT);
  $stmt->execute();
  return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$conexion = Conexion::obtener_conexion();
$conexion->beginTransaction();
try {
  echo "[Remove Completed sets the quote back to its previous status]\n";
  $id = insertQuote($conexion);
  check('starts Completed', 'COMPLETED', RepositorioRfq::obtener_cotizacion_por_id($conexion, $id)->getSheetStatus());
  check('remove_completed exists', true, method_exists('RepositorioRfq', 'remove_completed'));
  if (method_exists('RepositorioRfq', 'remove_completed')) {
    RepositorioRfq::remove_completed($conexion, $id);
    $q = RepositorioRfq::obtener_cotizacion_por_id($conexion, $id);
    check('completado = 0', 0, (int)$q->obtener_completado());
    check('back to Created (TBD bucket)', 'TBD', $q->getSheetStatus());

    $idBid = insertQuote($conexion, ['comments' => 'Bid']);
    RepositorioRfq::remove_completed($conexion, $idBid);
    $qb = RepositorioRfq::obtener_cotizacion_por_id($conexion, $idBid);
    check('Bid quote back to its Bid bucket', 'BID', $qb->getSheetStatus());
  }

  echo "[every Remove action logs a status_change audit event]\n";
  check('quote_status_removed_audit_trail exists', true, method_exists('AuditTrailRepository', 'quote_status_removed_audit_trail'));
  if (method_exists('AuditTrailRepository', 'quote_status_removed_audit_trail')) {
    foreach (['Completed', 'Award', 'Fulfillment', 'Invoice'] as $status) {
      AuditTrailRepository::quote_status_removed_audit_trail($conexion, $status, $id);
      $rows = readAudit($conexion, $id);
      check("$status: action_type status_change", 'status_change', $rows[0]['action_type']);
      check("$status: message", 'The <b>' . $status . '</b> status was removed', $rows[0]['audit_trail']);
      check("$status: user from session", 'RSantos', $rows[0]['username']);
    }
  }

  echo "[Completed badge renders a Remove Completed link]\n";
  check('REMOVE_COMPLETED route defined', true, defined('REMOVE_COMPLETED'));
  if (defined('REMOVE_COMPLETED')) {
    $cotizacion_recuperada = RepositorioRfq::obtener_cotizacion_por_id($conexion, insertQuote($conexion));
    ob_start();
    include $root . 'plantillas/quote/templates/status_title.inc.php';
    $html = ob_get_clean();
    check('link points at REMOVE_COMPLETED/{id}', true, strpos($html, 'href="' . REMOVE_COMPLETED . $cotizacion_recuperada->obtener_id() . '"') !== false);
    check('link text', true, strpos($html, 'Remove Completed') !== false);
  }
} finally {
  $conexion->rollBack();
}

echo "\n==== $pass passed, $fail failed ====\n";
exit($fail === 0 ? 0 : 1);
