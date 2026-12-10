<?php
// "Remove Fulfillment" link on the quote's status badge: clears the flag, logs it, re-syncs the partner.
if (!ControlSesion::sesion_iniciada()) {
  Redireccion::redirigir(SERVIDOR);
}
if (!isset($id_rfq)) {
  die('Error: RFQ ID is not set.');
}

try {
  $conexion = Conexion::obtener_conexion();

  RepositorioRfq::remove_fulfillment($conexion, $id_rfq);
  AuditTrailRepository::quote_status_removed_audit_trail($conexion, 'Fulfillment', $id_rfq);

  // The partner's status slug follows getSheetStatus(), so it may have changed. Never fatal.
  try {
    PartnerSyncService::reconcile($conexion, (int)$id_rfq);
  } catch (Throwable $partnerEx) {
    error_log('Partner reconcile after remove fulfillment failed: ' . $partnerEx->getMessage());
  }

  Redireccion::redirigir(EDITAR_COTIZACION . '/' . $id_rfq);
} catch (Exception $e) {
  die('An error occurred: ' . htmlspecialchars($e->getMessage()));
}
