<div class="card-body user-form">
  <div class="form-group">
    <label for="name" style="font-weight:600;">Description</label>
    <textarea class="form-control form-control-lg" id="name" name="name" rows="3"
              placeholder="e.g. Westpine Middle School AV Refresh (upgrade and installation of audio-visual equipment across 3 classrooms)" autofocus required></textarea>
    <small class="form-text text-muted">
      Include a short title and scope summary.
    </small>
  </div>
  <div class="form-row">
    <div class="col-md-6">
      <div class="form-group">
        <label for="email_code">Code</label>
        <input type="text" class="form-control" id="email_code" name="email_code" placeholder="e.g. BID-2026-001" autofocus required>
        <small class="form-text text-muted">Unique code for this bid or project.</small>
      </div>
    </div>
    <div class="col-md-6">
      <div class="form-group">
        <label for="type_of_bid">Type of Bid</label>
        <select class="form-control" name="type_of_bid" id="type_of_bid">
          <?php
          Conexion::abrir_conexion();
          $type_of_bids = TypeOfBidRepository::get_all(Conexion::obtener_conexion());
          Conexion::cerrar_conexion();
          foreach ($type_of_bids as $type_of_bid) : ?>
            <option><?= $type_of_bid->get_type_of_bid(); ?></option>
          <?php endforeach; ?>
        </select>
        <small class="form-text text-muted">Open, Closed, Sealed, etc.</small>
      </div>
    </div>
  </div>

  <div class="form-group">
    <?php
    $qt_value = 0;
    $qt_id = 'quote_type';
    include 'forms/quote/templates/quote_type_switch.inc.php';
    ?>
  </div>

  <?php
  $ps_solicitation = '';
  $ps_share = false;
  $ps_error = null;
  include 'forms/quote/partner_share_fields.inc.php';
  ?>

  <div class="form-row">
    <div class="col-md-6">
      <div class="form-group">
        <label for="issue_date">Issue Date</label>
        <input type="text" class="date form-control" id="issue_date" name="issue_date" placeholder="MM/DD/YYYY" required>
        <small class="form-text text-muted">Date the bid was issued.</small>
      </div>
    </div>
    <div class="col-md-6">
      <div class="form-group">
        <label for="end_date">End Date</label>
        <input type="text" class="form-control" id="end_date" name="end_date" placeholder="MM/DD/YYYY" required>
        <small class="form-text text-muted">Deadline for this bid.</small>
      </div>
    </div>
  </div>

  <div class="form-row">
    <div class="col-md-6">
      <div class="form-group">
        <label for="internal_due_date">Internal Due Date</label>
        <input type="text" class="date form-control" id="internal_due_date" name="internal_due_date" placeholder="MM/DD/YYYY" required>
        <small class="form-text text-muted">The team's own deadline, ahead of the client due date.</small>
      </div>
    </div>
  </div>

  <div class="form-row">
    <div class="col-md-6">
      <div class="form-group">
        <?php
        Conexion::abrir_conexion();
        $usuarios = RepositorioUsuario::obtener_usuarios_rfq(Conexion::obtener_conexion());
        Conexion::cerrar_conexion();
        if (count($usuarios)) : ?>
          <label for="usuario_designado">Designated User</label>
          <select id="usuario_designado" class="form-control" name="usuario_designado">
            <?php foreach ($usuarios as $usuario) : ?>
              <option><?= $usuario->obtener_nombre_usuario(); ?></option>
            <?php endforeach; ?>
          </select>
          <small class="form-text text-muted">User responsible for this bid.</small>
        <?php endif; ?>
      </div>
    </div>
    <div class="col-md-6">
      <div class="form-group">
        <label for="canal">Channel</label>
        <select class="form-control" name="canal" id="canal">
          <option>GSA-Buy</option>
          <option value="FedBid">Unison</option>
          <option>E-mails</option>
          <option>Embassies</option>
          <option value="FBO">SAM</option>
          <option>Ebay &amp; Amazon</option>
          <option>Seaport</option>
          <option>Stars III</option>
        </select>
        <small class="form-text text-muted">Platform through which this bid was received.</small>
      </div>
    </div>
  </div>

  <div class="form-row">
    <div class="col-md-6">
      <div class="form-group">
        <label for="reference_url">Reference URL</label>
        <input type="text" class="form-control" id="reference_url" name="reference_url" placeholder="https://...">
        <small class="form-text text-muted">Link to the bid or opportunity source.</small>
      </div>
    </div>
    <div class="col-md-6">
      <div class="form-group">
        <label for="priority_level">Priority Level</label>
        <select class="form-control" name="priority_level" id="priority_level">
          <?php
          Conexion::abrir_conexion();
          $priority_levels = PriorityLevelRepository::getAll(Conexion::obtener_conexion());
          Conexion::cerrar_conexion();
          foreach ($priority_levels as $priority_level) : ?>
            <option value="<?= $priority_level->getWeight(); ?>"><?= $priority_level->getName(); ?></option>
          <?php endforeach; ?>
        </select>
        <small class="form-text text-muted">High, Medium, Low, etc.</small>
      </div>
    </div>
  </div>

  <div class="form-group">
    <label for="create_master_proposal">Master Proposal <span class="text-muted" style="font-weight:400;">(optional)</span></label>
    <select id="create_master_proposal" name="multi_year_project" class="form-control form-control-sm" style="width:100%;">
      <option value="">None — this is a standalone proposal</option>
    </select>
    <small class="form-text text-muted">Link this as a child of a multi-year project.</small>
  </div>

  <div class="form-group">
    <label>Documents</label>
    <div class="doc-widget" id="doc-widget-create">
      <div class="doc-dropzone">
        <div class="doc-dropzone-icon"><i class="fas fa-upload"></i></div>
        <div class="doc-dropzone-title">Drag &amp; drop files here, or <em>browse</em></div>
        <div class="doc-dropzone-sub">PDF, Word, Excel, images</div>
        <input type="file" id="archivos_crear" multiple name="documentos[]">
      </div>
      <div class="doc-empty">No files attached yet.</div>
      <div class="doc-filelist"></div>
    </div>
    <small class="form-text text-muted">Upload relevant documents for this bid.</small>
  </div>

  <div class="br-group">
    <div class="br-group-header">
      <span class="br-group-title">Additional Requirements</span>
      <span class="br-group-optional">Optional</span>
    </div>
    <div class="form-row">
      <div class="col-md-6">
        <div class="form-group">
          <label for="qa">Q &amp; A</label>
          <select class="form-control" name="qa" id="qa">
            <option value="">Not specified</option>
            <option value="1">Yes</option>
            <option value="0">No</option>
          </select>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-group">
          <label for="qa_deadline">Q &amp; A Deadline</label>
          <input type="text" class="form-control" id="qa_deadline" name="qa_deadline" placeholder="MM/DD/YYYY HH:mm">
        </div>
      </div>
    </div>
    <div class="form-row">
      <div class="col-md-6">
        <div class="form-group">
          <label for="site_visit">Site Visit</label>
          <select class="form-control" name="site_visit" id="site_visit">
            <option value="">Not specified</option>
            <option value="1">Yes</option>
            <option value="0">No</option>
          </select>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-group">
          <label for="resumes">Resumes</label>
          <select class="form-control" name="resumes" id="resumes">
            <option value="">Not specified</option>
            <option value="1">Yes</option>
            <option value="0">No</option>
          </select>
        </div>
      </div>
    </div>
    <div class="form-row">
      <div class="col-md-6">
        <div class="form-group mb-0">
          <label for="letter_of_intent">Letter of Intent</label>
          <select class="form-control" name="letter_of_intent" id="letter_of_intent">
            <option value="">—</option>
            <?php foreach (Rfq::LETTER_OF_INTENT_OPTIONS as $opt) : ?>
              <option value="<?= $opt; ?>"><?= $opt; ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="col-md-6">
        <div class="form-group mb-0">
          <label for="submission_method">Submission Method</label>
          <select class="form-control" name="submission_method" id="submission_method">
            <option value="">—</option>
            <?php foreach (Rfq::SUBMISSION_METHOD_OPTIONS as $opt) : ?>
              <option value="<?= $opt; ?>"><?= $opt; ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="card-footer d-flex justify-content-end" style="gap:8px;background:transparent;border-top:1px solid #f0f2f5;">
  <a href="<?= PERFIL; ?>" class="btn btn-secondary btn-sm"><i class="fa fa-times mr-1"></i>Cancel</a>
  <button type="submit" class="btn btn-primary btn-sm" name="registrar_cotizacion"><i class="fa fa-check mr-1"></i>Save Quote</button>
</div>
