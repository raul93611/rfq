<?php
// "Remove {status}" link on the quote's status badge (index.php sets $removed_status):
// clears the flag, logs it, re-syncs the partner.
if (!ControlSesion::sesion_iniciada()) {
  Redireccion::redirigir(SERVIDOR);
}
$removers = [
  'Completed'   => 'remove_completed',
  'Award'       => 'remove_award',
  'Fulfillment' => 'remove_fulfillment',
  'Invoice'     => 'remove_invoice',
];
if (!isset($id_rfq, $removed_status, $removers[$removed_status])) {
  die('Error: RFQ ID is not set.');
}

try {
  $conexion = Conexion::obtener_conexion();

  RepositorioRfq::{$removers[$removed_status]}($conexion, $id_rfq);
  AuditTrailRepository::quote_status_removed_audit_trail($conexion, $removed_status, $id_rfq);

  // The partner's status slug follows getSheetStatus(), so it may have changed. Never fatal.
  try {
    PartnerSyncService::reconcile($conexion, (int)$id_rfq);
  } catch (Throwable $partnerEx) {
    error_log('Partner reconcile after removing ' . $removed_status . ' failed: ' . $partnerEx->getMessage());
  }

  Redireccion::redirigir(EDITAR_COTIZACION . '/' . $id_rfq);
} catch (Exception $e) {
  die('An error occurred: ' . htmlspecialchars($e->getMessage()));
}
