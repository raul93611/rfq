<?php
Conexion::abrir_conexion();
$re_quote_exists = ReQuoteRepository::re_quote_exists(Conexion::obtener_conexion(), $id_rfq);
Conexion::cerrar_conexion();
?>
<div class="btn-group dropup">
  <button type="button" class="btn btn-secondary btn-sm dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
    <i class="fas fa-ellipsis-h mr-1"></i> Actions
  </button>
  <div class="dropdown-menu dropdown-menu-right">
    <?php if ($cotizacion_recuperada->obtener_fullfillment() && $re_quote_exists): ?>
      <a class="dropdown-item" href="<?= TRACKING . $cotizacion_recuperada->obtener_id(); ?>">Tracking</a>
    <?php endif; ?>

    <?php if ($cotizacion_recuperada->obtener_canal() !== 'Chemonics' && $cotizacion_recuperada->obtener_award()): ?>
      <a class="dropdown-item" href="<?= RE_QUOTE . $cotizacion_recuperada->obtener_id(); ?>">Re-quote</a>
    <?php endif; ?>

    <?php if ($cotizacion_recuperada->obtener_fullfillment()): ?>
      <a class="dropdown-item" href="<?= FULFILLMENT . $cotizacion_recuperada->obtener_id(); ?>">Fulfillment</a>
      <a class="dropdown-item" href="<?= KPI . $cotizacion_recuperada->obtener_id(); ?>">KPI</a>
    <?php endif; ?>
    <a id="import-items-modal-button" class="dropdown-item" href="#">Import items</a>
    <?php if ($cotizacion_recuperada->isServices()): // the Services card only exists for these types ?>
      <a id="import-services-modal-button" class="dropdown-item" href="#" data-testid="import-services-menu-item">Import services</a>
    <?php endif; ?>
  </div>
</div>