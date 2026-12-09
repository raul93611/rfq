<?php
header('Content-Type: application/json');
if (!ControlSesion::sesion_iniciada()) {
  http_response_code(401);
  echo json_encode(['error' => 'Unauthorized']);
  exit;
}

function sanitize($data) {
  return strip_tags(trim($data));
}

$start = isset($_POST['start']) ? intval($_POST['start']) : 0;
$length = isset($_POST['length']) ? intval($_POST['length']) : 10;
$search = isset($_POST['search']['value']) ? sanitize($_POST['search']['value']) : '';
$sort_column_index = isset($_POST['order'][0]['column']) ? intval($_POST['order'][0]['column']) : 0;
$sort_direction = isset($_POST['order'][0]['dir']) ? sanitize($_POST['order'][0]['dir']) : 'desc';
$draw = isset($_POST['draw']) ? intval($_POST['draw']) : 0;
// Status chip: a pipeline bucket key (validated against STATUSES in the repository; else no filter).
$status = isset($_POST['status']) && is_string($_POST['status']) ? $_POST['status'] : '';

try {
  Conexion::abrir_conexion();
  $conexion = Conexion::obtener_conexion();

  $quotes = RepositorioRfq::getSourcesSoughtQuotes($conexion, $start, $length, $search, $sort_column_index, $sort_direction, $status);
  $total_records = RepositorioRfq::getTotalSourcesSoughtQuotesCount($conexion);
  // Unfiltered view (the default): the filtered count is the total, skip the second scan.
  $total_filtered_records = ($search === '' && $status === '')
    ? $total_records
    : RepositorioRfq::getTotalFilteredSourcesSoughtQuotesCount($conexion, $search, $status);

  Conexion::cerrar_conexion();

  echo json_encode([
    "draw" => $draw,
    "recordsTotal" => $total_records,
    "recordsFiltered" => $total_filtered_records,
    "data" => $quotes,
  ]);
} catch (Exception $e) {
  echo json_encode(['error' => $e->getMessage()]);
  if (isset($conexion)) {
    Conexion::cerrar_conexion();
  }
  exit;
}
