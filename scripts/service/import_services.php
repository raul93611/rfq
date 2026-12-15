<?php
// Import Services (AJAX, always JSON): parse + validate the whole file first (all or nothing),
// then ServiceImporter::import() writes everything in one transaction.
header('Content-Type: application/json');

if (!ControlSesion::sesion_iniciada()) {
  http_response_code(401);
  echo json_encode(['success' => false, 'message' => 'Your session has expired. Log in again.']);
  return;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
  http_response_code(405);
  echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
  return;
}

require_once 'vendor/autoload.php';

$fail = function ($message, array $errors = [], $hint = null) {
  echo json_encode(['success' => false, 'message' => $message, 'errors' => $errors, 'hint' => $hint]);
};

$id_rfq = filter_input(INPUT_POST, 'id_rfq', FILTER_VALIDATE_INT);
if (!$id_rfq) {
  $fail('Missing quote.');
  return;
}
$file = $_FILES['uploaded_file'] ?? null;
if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
  $fail('Choose a file to upload.');
  return;
}
$fileName = (string)$file['name'];
$ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
if (!isset(ServiceImporter::EXTENSIONS[$ext])) {
  $fail('Unsupported file type', [], 'Use a CSV, XLS or XLSX file — the template is a good starting point. Nothing was imported.');
  return;
}

try {
  $rawRows = ServiceImporter::readRows($file['tmp_name'], $ext);
} catch (Throwable $e) {
  $fail('The file could not be read. Check it is a valid CSV, XLS or XLSX file.');
  return;
}

$checked = ServiceImporter::validate($rawRows);
if ($checked['errors']) {
  $rowErrors = array_values(array_filter($checked['errors'], fn($e) => $e['row'] !== null));
  if (!$rowErrors) {
    $fail($checked['errors'][0]['message'], [], 'Only the header row was found. Add one row per service and try again.');
  } else {
    $n = count($rowErrors);
    $fail($n . ($n === 1 ? ' row needs' : ' rows need') . ' fixing — nothing was imported', $rowErrors);
  }
  return;
}

$conexion = Conexion::obtener_conexion();
if (!RepositorioRfq::obtener_cotizacion_por_id($conexion, $id_rfq)) {
  $fail('Quote not found.');
  return;
}

$mode = ($_POST['import_mode'] ?? 'append') === 'replace' ? 'replace' : 'append';
ob_start(); // the legacy repositories print PDO errors; keep the response pure JSON
try {
  $result = ServiceImporter::import($conexion, $id_rfq, $checked['rows'], $mode, $fileName);
  ob_end_clean();
} catch (Throwable $e) {
  ob_end_clean();
  error_log('Import services failed: ' . $e->getMessage());
  $fail('The import failed and nothing was saved. Please try again.');
  return;
}

if (!$result['success']) {
  $fail($result['message']);
  return;
}
echo json_encode(['success' => true, 'imported' => $result['imported'], 'removed' => $result['removed']]);
