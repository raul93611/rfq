<?php
// Sources Sought page (features/bid-triage-sources-sought-intake.md): every quote whose type is
// Sources Sought, at every in-progress stage. Kept out of the channel lists and win/loss.
// Chips: the in-progress buckets plus Award, in pipeline order.
$ss_keys = array_merge(PipelineMetricsRepository::PENDING_KEYS, PipelineMetricsRepository::WON_KEYS);
$ss_statuses = array_values(array_filter(PipelineMetricsRepository::STATUSES, fn($s) => in_array($s['key'], $ss_keys, true)));
$ss_counts = RepositorioRfq::getSourcesSoughtStatusCounts(Conexion::obtener_conexion());
$ss_total = array_sum($ss_counts);
?>
<div class="content-wrapper">

  <div class="content-header page-header-bar">
    <div>
      <h1 class="page-title">
        <span class="bt-ss-badge"><i class="fa fa-search" aria-hidden="true"></i> Sources Sought</span>
        Quotes
      </h1>
      <p class="page-subtitle">Sources Sought / capability responses at every stage — kept out of the channel lists and win/loss</p>
    </div>
    <a class="btn btn-sm ssl-new-btn" href="<?= NUEVA_COTIZACION; ?>"><i class="fa fa-plus mr-1"></i> New Quote</a>
  </div>

  <section class="content" style="padding-top:20px;">
    <div class="container-fluid">
      <div class="ssl-chips" role="group" aria-label="Filter by status" data-testid="ss-status-chips">
        <button type="button" class="ssl-chip is-on" data-status="" aria-pressed="true" data-testid="ss-chip-all">
          All <span class="ssl-chip-n"><?= (int)$ss_total; ?></span>
        </button>
        <?php foreach ($ss_statuses as $s): ?>
          <button type="button" class="ssl-chip" data-status="<?= $s['key']; ?>" aria-pressed="false" data-testid="ss-chip-<?= $s['key']; ?>">
            <span class="ssl-chip-dot" style="background:<?= $s['color']; ?>"></span><?= htmlspecialchars($s['label']); ?>
            <span class="ssl-chip-n"><?= (int)($ss_counts[$s['key']] ?? 0); ?></span>
          </button>
        <?php endforeach; ?>
      </div>

      <div class="card chart-card ssl-card">
        <div class="card-body">
          <table id="sources_sought_table" class="table table-hover ssl-table" data-testid="ss-table">
            <thead>
              <tr>
                <th>Quote ID</th>
                <th>Created</th>
                <th>Description</th>
                <th>Agency</th>
                <th>Code</th>
                <th>Status</th>
                <th>Response Due</th>
                <th>Designated User</th>
              </tr>
            </thead>
            <tbody>
              <!-- Populated dynamically -->
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>

</div>
<script src="<?= asset_url('js/sources_sought_page.js'); ?>"></script>
