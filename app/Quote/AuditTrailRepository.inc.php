<?php
class AuditTrailRepository {
  public static function insert_audit_trail($connection, $audit_trail) {
    if (isset($connection)) {
      try {
        $sql = 'INSERT INTO audit_trails(id_rfq, username, action_type, id_user, audit_trail, created_date) VALUES(:id_rfq, :username, :action_type, :id_user, :audit_trail, NOW())';
        $sentence = $connection->prepare($sql);
        $sentence->bindValue(':id_rfq', $audit_trail->get_id_rfq(), PDO::PARAM_STR);
        $sentence->bindValue(':username', $audit_trail->get_username(), PDO::PARAM_STR);
        $sentence->bindValue(':action_type', $audit_trail->get_action_type(), PDO::PARAM_STR);
        $sentence->bindValue(':id_user', $audit_trail->get_id_user(), PDO::PARAM_INT);
        $sentence->bindValue(':audit_trail', $audit_trail->get_audit_trail(), PDO::PARAM_STR);
        $sentence->execute();
      } catch (PDOException $ex) {
        print 'ERROR:' . $ex->getMessage() . '<br>';
      }
    }
  }

  public static function get_audit_trails($connection, $id_rfq) {
    $audit_trails = [];
    if (isset($connection)) {
      try {
        $sql = 'SELECT * FROM audit_trails WHERE id_rfq = :id_rfq ORDER BY created_date DESC';
        $sentence = $connection->prepare($sql);
        $sentence->bindValue(':id_rfq', $id_rfq, PDO::PARAM_STR);
        $sentence->execute();
        $result = $sentence->fetchAll(PDO::FETCH_ASSOC);
        if (count($result)) {
          foreach ($result as $fila) {
            $audit_trails[] = new AuditTrail($fila['id'], $fila['id_rfq'], $fila['username'], $fila['action_type'], $fila['id_user'], $fila['audit_trail'], $fila['created_date']);
          }
        }
      } catch (PDOException $ex) {
        print 'ERROR:' . $ex->getMessage() . '<br>';
      }
    }
    return $audit_trails;
  }

  public static function delete_audit_trails($connection, $id_rfq) {
    if (isset($connection)) {
      try {
        $sql = 'DELETE FROM audit_trails WHERE id_rfq = :id_rfq';
        $sentence = $connection->prepare($sql);
        $sentence->bindValue(':id_rfq', $id_rfq, PDO::PARAM_STR);
        $sentence->execute();
      } catch (PDOException $ex) {
        print 'ERROR:' . $ex->getMessage() . '<br>';
      }
    }
  }

  public static function display_audit_trails($connection, $id_rfq) {
    $audit_trails = self::get_audit_trails($connection, $id_rfq);
?>
    <div class="timeline">
      <div>
        <i class="fa fa-bookmark"></i>
        <div class="timeline-item">
          <h3 class="timeline-header">Proposal: <?php echo $id_rfq; ?></h3>
        </div>
      </div>
      <?php
      if (count($audit_trails)) {
        foreach ($audit_trails as $audit_trail) {
          $created_date = RepositorioComment::mysql_datetime_to_english_format($audit_trail->get_created_date());
      ?>
          <div>
            <i class="fa fa-user"></i>
            <div class="timeline-item">
              <span class="time"><i class="far fa-clock"></i> <?php echo $created_date; ?></span>
              <h3 class="timeline-header">
                <span class="text-primary"><?php echo $audit_trail->get_username(); ?></span>
              </h3>
              <div class="timeline-body">
                <?php echo nl2br($audit_trail->get_audit_trail()); ?>
              </div>
            </div>
          </div>
      <?php
        }
      }
      ?>
      <div>
        <i class="fa fa-infinity"></i>
      </div>
    </div>
    <br>
<?php
  }

  public static function checklist_events(
    $connection,
    $contract_number,
    $contract_number_original,
    $code,
    $code_original,
    $canal,
    $canal_original,
    $designated_user,
    $designated_user_original,
    $ship_to,
    $ship_to_original,
    $id_rfq,
    $pop_start_date = null,
    $pop_start_date_original = null,
    $pop_end_date = null,
    $pop_end_date_original = null
  ) {
    if ($contract_number != $contract_number_original) {
      self::create_audit_trail_modified($connection, 'Contract Number', $contract_number, $contract_number_original, $id_rfq);
    }
    if ($code != $code_original) {
      self::create_audit_trail_modified($connection, 'Code', $code, $code_original, $id_rfq);
    }
    if ($canal != $canal_original) {
      self::create_audit_trail_modified($connection, 'Channel', $canal, $canal_original, $id_rfq);
    }
    if ($designated_user != $designated_user_original) {
      self::create_audit_trail_modified($connection, 'Designated User', $designated_user, $designated_user_original, $id_rfq);
    }
    if ($ship_to != $ship_to_original) {
      self::create_audit_trail_modified($connection, 'Ship To', $ship_to, $ship_to_original, $id_rfq);
    }
    if ($pop_start_date != $pop_start_date_original || $pop_end_date != $pop_end_date_original) {
      $formatPop = function ($start, $end) {
        if (empty($start) && empty($end)) return '';
        if (!empty($start) && !empty($end)) return $start . ' – ' . $end;
        return $start ?: $end;
      };
      self::create_audit_trail_modified(
        $connection, 'Period of Performance',
        $formatPop($pop_start_date, $pop_end_date), $formatPop($pop_start_date_original, $pop_end_date_original),
        $id_rfq
      );
    }
  }

  public static function information_events(
    $connection,
    $type_of_bid,
    $type_of_bid_original,
    $issue_date,
    $issue_date_original,
    $end_date,
    $end_date_original,
    $completed_date,
    $completed_date_original,
    $expiration_date,
    $expiration_date_original,
    $ship_via,
    $ship_via_original,
    $code,
    $code_original,
    $designated_user,
    $designated_user_original,
    $canal,
    $canal_original,
    $ship_to,
    $ship_to_original,
    $comments,
    $comments_original,
    $id_rfq
  ) {
    if ($type_of_bid != $type_of_bid_original) {
      self::create_audit_trail_modified($connection, 'Type of Bid', $type_of_bid, $type_of_bid_original, $id_rfq);
    }
    if ($issue_date != $issue_date_original) {
      self::create_audit_trail_modified($connection, 'Issue Date', $issue_date, $issue_date_original, $id_rfq);
    }
    if ($end_date != $end_date_original) {
      self::create_audit_trail_modified($connection, 'End Date', $end_date, $end_date_original, $id_rfq);
    }
    if ($completed_date != $completed_date_original) {
      self::create_audit_trail_modified($connection, 'Completed Date', $completed_date, $completed_date_original, $id_rfq);
    }
    if ($expiration_date != $expiration_date_original) {
      self::create_audit_trail_modified($connection, 'Expiration Date', $expiration_date, $expiration_date_original, $id_rfq);
    }
    if ($ship_via != $ship_via_original) {
      self::create_audit_trail_modified($connection, 'Ship Via', $ship_via, $ship_via_original, $id_rfq);
    }
    if ($code != $code_original) {
      self::create_audit_trail_modified($connection, 'Code', $code, $code_original, $id_rfq);
    }
    if ($designated_user != $designated_user_original) {
      self::create_audit_trail_modified($connection, 'Designated User', $designated_user, $designated_user_original, $id_rfq);
    }
    if ($canal != $canal_original) {
      self::create_audit_trail_modified($connection, 'Channel', $canal, $canal_original, $id_rfq);
    }
    if ($ship_to != $ship_to_original) {
      self::create_audit_trail_modified($connection, 'Ship To', $ship_to, $ship_to_original, $id_rfq);
    }
    if ($comments != $comments_original) {
      self::create_audit_trail_modified($connection, 'Comments', $comments, $comments_original, $id_rfq);
    }
  }

  /** Bid requirement fields audited on an Information save, in display order: label => Rfq getter. */
  const BID_FIELDS = [
    'Letter of Intent'  => 'getLetterOfIntent',
    'Submission Method' => 'getSubmissionMethod',
    'Q&A'               => 'getQa',
    'Q&A Deadline'      => 'getQaDeadline',
    'Resumes'           => 'getResumes',
    'Site Visit'        => 'getSiteVisit',
  ];

  /**
   * One field_modified row per bid field that differs between the quote as stored before and
   * after a save. Both sides come from the DB, so values compare as-is; blank shows as —.
   */
  public static function bid_field_events($connection, Rfq $before, Rfq $after, $id_rfq) {
    foreach (self::BID_FIELDS as $label => $getter) {
      $from = self::bid_field_display($getter, $before->$getter());
      $to   = self::bid_field_display($getter, $after->$getter());
      if ($to !== $from) {
        self::create_audit_trail_modified($connection, htmlspecialchars($label), htmlspecialchars($to), htmlspecialchars($from), $id_rfq);
      }
    }
  }

  /** YES / NO / TBD / PLATFORM… / MM/DD/YYYY HH:mm, or — when unset. */
  private static function bid_field_display($getter, $value) {
    switch ($getter) {
      case 'getQa': case 'getResumes': case 'getSiteVisit': $value = Rfq::yesNoLabel($value); break;
      case 'getQaDeadline': $value = Rfq::formatQaDeadline($value); break;
    }
    return $value ?? '—';
  }

  public static function items_table_events($connection, $taxes, $taxes_original, $profit, $profit_original, $additional_general, $additional_general_original, $payment_terms, $payment_terms_original, $shipping, $shipping_original, $shipping_cost, $shipping_cost_original, $id_rfq) {
    if ($taxes != $taxes_original) {
      self::create_audit_trail_modified($connection, 'Taxes', $taxes, $taxes_original, $id_rfq);
    }
    if ($profit != $profit_original) {
      self::create_audit_trail_modified($connection, 'Profit', $profit, $profit_original, $id_rfq);
    }
    if ($additional_general != $additional_general_original) {
      self::create_audit_trail_modified($connection, 'Additional General', $additional_general, $additional_general_original, $id_rfq);
    }
    if ($payment_terms != $payment_terms_original) {
      self::create_audit_trail_modified($connection, 'Payment Terms', $payment_terms, $payment_terms_original, $id_rfq);
    }
    if ($shipping != $shipping_original) {
      self::create_audit_trail_modified($connection, 'Shipping', $shipping, $shipping_original, $id_rfq);
    }
    if ($shipping_cost != $shipping_cost_original) {
      self::create_audit_trail_modified($connection, 'Shipping Cost', $shipping_cost, $shipping_cost_original, $id_rfq);
    }
  }

  public static function edit_item_events($connection, $brand, $brand_original, $brand_project, $brand_project_original, $part_number, $part_number_original, $part_number_project, $part_number_project_original, $description, $description_original, $description_project, $description_project_original, $quantity, $quantity_original, $comments, $comments_original, $website, $website_original, $id_item, $id_rfq) {
    if ($brand != $brand_original) {
      self::create_audit_trail_item_modified($connection, 'Brand', $brand, $brand_original, $id_item, $id_rfq);
    }
    if ($brand_project != $brand_project_original) {
      self::create_audit_trail_item_modified($connection, 'Brand Project', $brand_project, $brand_project_original, $id_item, $id_rfq);
    }
    if ($part_number != $part_number_original) {
      self::create_audit_trail_item_modified($connection, 'Part Number', $part_number, $part_number_original, $id_item, $id_rfq);
    }
    if ($part_number_project != $part_number_project_original) {
      self::create_audit_trail_item_modified($connection, 'Part Number Project', $part_number_project, $part_number_project_original, $id_item, $id_rfq);
    }
    if ($description != $description_original) {
      self::create_audit_trail_item_modified($connection, 'Description', $description, $description_original, $id_item, $id_rfq);
    }
    if ($description_project != $description_project_original) {
      self::create_audit_trail_item_modified($connection, 'Description Project', $description_project, $description_project_original, $id_item, $id_rfq);
    }
    if ($quantity != $quantity_original) {
      self::create_audit_trail_item_modified($connection, 'Quantity', $quantity, $quantity_original, $id_item, $id_rfq);
    }
    if ($comments != $comments_original) {
      self::create_audit_trail_item_modified($connection, 'Comments', $comments, $comments_original, $id_item, $id_rfq);
    }
    if ($website != $website_original) {
      self::create_audit_trail_item_modified($connection, 'Website', $website, $website_original, $id_item, $id_rfq);
    }
  }

  public static function edit_subitem_events($connection, $brand, $brand_original, $brand_project, $brand_project_original, $part_number, $part_number_original, $part_number_project, $part_number_project_original, $description, $description_original, $description_project, $description_project_original, $quantity, $quantity_original, $comments, $comments_original, $website, $website_original, $id_subitem, $id_rfq) {
    if ($brand != $brand_original) {
      self::create_audit_trail_subitem_modified($connection, 'Brand', $brand, $brand_original, $id_subitem, $id_rfq);
    }
    if ($brand_project != $brand_project_original) {
      self::create_audit_trail_subitem_modified($connection, 'Brand Project', $brand_project, $brand_project_original, $id_subitem, $id_rfq);
    }
    if ($part_number != $part_number_original) {
      self::create_audit_trail_subitem_modified($connection, 'Part Number', $part_number, $part_number_original, $id_subitem, $id_rfq);
    }
    if ($part_number_project != $part_number_project_original) {
      self::create_audit_trail_subitem_modified($connection, 'Part Number Project', $part_number_project, $part_number_project_original, $id_subitem, $id_rfq);
    }
    if ($description != $description_original) {
      self::create_audit_trail_subitem_modified($connection, 'Description', $description, $description_original, $id_subitem, $id_rfq);
    }
    if ($description_project != $description_project_original) {
      self::create_audit_trail_subitem_modified($connection, 'Description Project', $description_project, $description_project_original, $id_subitem, $id_rfq);
    }
    if ($quantity != $quantity_original) {
      self::create_audit_trail_subitem_modified($connection, 'Quantity', $quantity, $quantity_original, $id_subitem, $id_rfq);
    }
    if ($comments != $comments_original) {
      self::create_audit_trail_subitem_modified($connection, 'Comments', $comments, $comments_original, $id_subitem, $id_rfq);
    }
    if ($website != $website_original) {
      self::create_audit_trail_subitem_modified($connection, 'Website', $website, $website_original, $id_subitem, $id_rfq);
    }
  }

  public static function edit_provider_item_events($connection, $provider, $provider_original, $price, $price_original, $id_item, $id_rfq) {
    if ($provider != $provider_original) {
      self::create_audit_trail_item_modified($connection, 'Provider', $provider, $provider_original, $id_item, $id_rfq);
    }
    if ($price != $price_original) {
      self::create_audit_trail_item_modified($connection, 'Provider Price', $price, $price_original, $id_item, $id_rfq);
    }
  }

  public static function edit_provider_subitem_events($connection, $provider, $provider_original, $price, $price_original, $id_subitem, $id_rfq) {
    if ($provider != $provider_original) {
      self::create_audit_trail_subitem_modified($connection, 'Provider', $provider, $provider_original, $id_subitem, $id_rfq);
    }
    if ($price != $price_original) {
      self::create_audit_trail_subitem_modified($connection, 'Provider Price', $price, $price_original, $id_subitem, $id_rfq);
    }
  }

  public static function create_audit_trail_modified($connection, $field_name, $field, $original_field, $id_rfq) {
    if (empty($field)) {
      $field = 'Empty';
    }
    if (empty($original_field)) {
      $original_field = 'Empty';
    }
    $message = '<b>' . $field_name . '</b> modified:<br><b>' . $original_field . ' > ' . $field . '</b>';
    $audit_trail = new AuditTrail('', $id_rfq, $_SESSION['user']->obtener_nombre_usuario(), 'field_modified', $_SESSION['user']->obtener_id(), $message, '');
    self::insert_audit_trail($connection, $audit_trail);
  }

  public static function create_audit_trail_item_modified($connection, $field_name, $field, $original_field, $id_item, $id_rfq) {
    if (empty($field)) {
      $field = 'Empty';
    }
    if (empty($original_field)) {
      $original_field = 'Empty';
    }
    $message = '<a class="audit_trail" href="#item' . $id_item . '"><b>Item</b></a> modified:<br><b>' . $field_name . '</b> modified:<br><b>' . $original_field . ' > ' . $field . '</b>';
    $audit_trail = new AuditTrail('', $id_rfq, $_SESSION['user']->obtener_nombre_usuario(), 'item_modified', $_SESSION['user']->obtener_id(), $message, '');
    self::insert_audit_trail($connection, $audit_trail);
  }

  public static function create_audit_trail_subitem_modified($connection, $field_name, $field, $original_field, $id_subitem, $id_rfq) {
    if (empty($field)) {
      $field = 'Empty';
    }
    if (empty($original_field)) {
      $original_field = 'Empty';
    }
    $message = '<a class="audit_trail" href="#subitem' . $id_subitem . '"><b>Subitem</b></a> modified:<br><b>' . $field_name . '</b> modified:<br><b>' . $original_field . ' > ' . $field . '</b>';
    $audit_trail = new AuditTrail('', $id_rfq, $_SESSION['user']->obtener_nombre_usuario(), 'item_modified', $_SESSION['user']->obtener_id(), $message, '');
    self::insert_audit_trail($connection, $audit_trail);
  }

  public static function create_audit_trail_item_created($connection, $id_item, $object, $field, $field_name, $id_rfq) {
    $message = '<a class="audit_trail" href="#item' . $id_item . '"><b>' . $object . '</b></a> created<br><b>' . $field_name . ' = ' . $field . '</b>';
    $audit_trail = new AuditTrail('', $id_rfq, $_SESSION['user']->obtener_nombre_usuario(), 'item_created', $_SESSION['user']->obtener_id(), $message, '');
    self::insert_audit_trail($connection, $audit_trail);
  }

  public static function create_audit_trail_subitem_created($connection, $id_subitem, $object, $field, $field_name, $id_rfq) {
    $message = '<a class="audit_trail" href="#subitem' . $id_subitem . '"><b>' . $object . '</b></a> created<br><b>' . $field_name . ' = ' . $field . '</b>';
    $audit_trail = new AuditTrail('', $id_rfq, $_SESSION['user']->obtener_nombre_usuario(), 'item_created', $_SESSION['user']->obtener_id(), $message, '');
    self::insert_audit_trail($connection, $audit_trail);
  }

  public static function create_audit_trail_item_deleted($connection, $object, $field, $field_name, $id_rfq) {
    $message = '<b>' . $object . '</b> deleted<br><b>' . $field_name . ' = ' . $field . '</b>';
    $audit_trail = new AuditTrail('', $id_rfq, $_SESSION['user']->obtener_nombre_usuario(), 'item_deleted', $_SESSION['user']->obtener_id(), $message, '');
    self::insert_audit_trail($connection, $audit_trail);
  }

  public static function create_audit_trail_item_provider_deleted($connection, $field, $field_name, $id_item, $id_rfq) {
    $message = '<a class="audit_trail" href="#item' . $id_item . '"><b>Provider</b></a> deleted<br><b>' . $field_name . ' = ' . $field . '</b>';
    $audit_trail = new AuditTrail('', $id_rfq, $_SESSION['user']->obtener_nombre_usuario(), 'item_deleted', $_SESSION['user']->obtener_id(), $message, '');
    self::insert_audit_trail($connection, $audit_trail);
  }

  /* ---- Services (item_* types so the existing rendering/filters pick them up). Service
     descriptions are stored HTML-escaped already: never escape them again here. ---- */

  public static function create_audit_trail_service_created($connection, $id_service, $description, $id_rfq) {
    $message = '<a class="audit_trail" href="#service' . (int)$id_service . '"><b>Service</b></a> created<br><b>Description = ' . $description . '</b>';
    $audit_trail = new AuditTrail('', $id_rfq, $_SESSION['user']->obtener_nombre_usuario(), 'item_created', $_SESSION['user']->obtener_id(), $message, '');
    self::insert_audit_trail($connection, $audit_trail);
  }

  /** $field / $original_field must already be HTML-safe; '' or null renders as Empty. */
  public static function create_audit_trail_service_modified($connection, $field_name, $field, $original_field, $id_service, $id_rfq) {
    $field = ($field === null || $field === '') ? 'Empty' : $field;
    $original_field = ($original_field === null || $original_field === '') ? 'Empty' : $original_field;
    $message = '<a class="audit_trail" href="#service' . (int)$id_service . '"><b>Service</b></a> modified:<br><b>' . $field_name . '</b> modified:<br><b>' . $original_field . ' > ' . $field . '</b>';
    $audit_trail = new AuditTrail('', $id_rfq, $_SESSION['user']->obtener_nombre_usuario(), 'item_modified', $_SESSION['user']->obtener_id(), $message, '');
    self::insert_audit_trail($connection, $audit_trail);
  }

  /**
   * One event per changed field of a hand edit, comparing the row loaded before the update
   * ($before) with the saved values. $description is the escaped value as stored.
   */
  public static function service_events($connection, $before, $description, $quantity, $unit_price, $id_room) {
    $id = $before->get_id();
    $id_rfq = $before->get_id_rfq();
    $num = fn($v) => number_format((float)$v, 2, '.', '');
    if ((string)$before->get_description() !== (string)$description) {
      self::create_audit_trail_service_modified($connection, 'Description', $description, $before->get_description(), $id, $id_rfq);
    }
    if ($num($before->get_quantity()) !== $num($quantity)) {
      self::create_audit_trail_service_modified($connection, 'Quantity', $num($quantity), $num($before->get_quantity()), $id, $id_rfq);
    }
    if ($num($before->get_unit_price()) !== $num($unit_price)) {
      self::create_audit_trail_service_modified($connection, 'Unit Price', $num($unit_price), $num($before->get_unit_price()), $id, $id_rfq);
    }
    $oldRoom = $before->getIdRoom() ? (int)$before->getIdRoom() : null;
    $newRoom = $id_room ? (int)$id_room : null;
    if ($oldRoom !== $newRoom) {
      self::create_audit_trail_service_modified($connection, 'Room', self::room_name($connection, $newRoom), self::room_name($connection, $oldRoom), $id, $id_rfq);
    }
  }

  /** Escaped room name, '' when none/unknown. */
  private static function room_name($connection, $id_room) {
    if (!$id_room) return '';
    $st = $connection->prepare('SELECT name FROM rooms WHERE id = :id');
    $st->execute([':id' => $id_room]);
    $name = $st->fetchColumn();
    return $name === false ? '' : htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
  }

  public static function create_audit_trail_service_deleted($connection, $description, $id_rfq) {
    $message = '<b>Service</b> deleted<br><b>Description = ' . $description . '</b>';
    $audit_trail = new AuditTrail('', $id_rfq, $_SESSION['user']->obtener_nombre_usuario(), 'item_deleted', $_SESSION['user']->obtener_id(), $message, '');
    self::insert_audit_trail($connection, $audit_trail);
  }

  /** One summary event per successful Import Services run. */
  public static function create_audit_trail_services_imported($connection, $count, $file_name, $replace, $removed, $id_rfq) {
    $message = 'Imported <b>' . (int)$count . ' service' . ((int)$count === 1 ? '' : 's') . '</b> from <i>'
      . htmlspecialchars((string)$file_name, ENT_QUOTES, 'UTF-8') . '</i> '
      . ($replace ? '(Replace: ' . (int)$removed . ' removed)' : '(Add)');
    $audit_trail = new AuditTrail('', $id_rfq, $_SESSION['user']->obtener_nombre_usuario(), 'item_created', $_SESSION['user']->obtener_id(), $message, '');
    self::insert_audit_trail($connection, $audit_trail);
  }

  public static function create_audit_trail_subitem_provider_deleted($connection, $field, $field_name, $id_subitem, $id_rfq) {
    $message = '<a class="audit_trail" href="#subitem' . $id_subitem . '"><b>Provider</b></a> deleted<br><b>' . $field_name . ' = ' . $field . '</b>';
    $audit_trail = new AuditTrail('', $id_rfq, $_SESSION['user']->obtener_nombre_usuario(), 'item_deleted', $_SESSION['user']->obtener_id(), $message, '');
    self::insert_audit_trail($connection, $audit_trail);
  }

  public static function quote_status_audit_trail($connection, $status, $id_rfq) {
    $message = 'The quote was <b>' . $status . '</b>';
    $audit_trail = new AuditTrail('', $id_rfq, $_SESSION['user']->obtener_nombre_usuario(), 'status_change', $_SESSION['user']->obtener_id(), $message, '');
    self::insert_audit_trail($connection, $audit_trail);
  }

  // A "Remove …" status action. $status is a fixed literal from the remove script; escaped anyway (raw-HTML render).
  public static function quote_status_removed_audit_trail($connection, $status, $id_rfq) {
    $message = 'The <b>' . htmlspecialchars($status, ENT_QUOTES, 'UTF-8') . '</b> status was removed';
    $audit_trail = new AuditTrail('', $id_rfq, $_SESSION['user']->obtener_nombre_usuario(), 'status_change', $_SESSION['user']->obtener_id(), $message, '');
    self::insert_audit_trail($connection, $audit_trail);
  }

  // The Invoice status event, with the frozen commission amount and basis. Rendered as raw HTML:
  // everything dynamic goes through esc().
  public static function invoiceMessage(array $commission): string {
    $esc = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $amount = '<b>' . $esc(SalesCommissionCalculator::money($commission['amount'])) . '</b>';
    if ($commission['basis']) {
      $basis = ($commission['basis'] === 'requote' ? 're-quote' : 'fulfillment') . ' profit ' . SalesCommissionCalculator::money($commission['basis_profit']);
      $detail = $commission['amount'] > 0 ? '3% of ' . $basis : SalesCommissionCalculator::reasonLabel($commission['reason']) . ', ' . $basis;
    } else {
      $detail = SalesCommissionCalculator::reasonLabel($commission['reason'], $commission['fulfillment_pct'], $commission['type_of_contract']);
    }
    return 'The quote was <b>Invoice</b> · Sales commission ' . $amount . ' (' . $esc($detail) . ')';
  }

  public static function quote_invoice_audit_trail($connection, $id_rfq, array $commission) {
    $audit_trail = new AuditTrail('', $id_rfq, $_SESSION['user']->obtener_nombre_usuario(), 'status_change', $_SESSION['user']->obtener_id(), self::invoiceMessage($commission), '');
    self::insert_audit_trail($connection, $audit_trail);
  }

  // ---- Quote lifecycle events ----
  // Each mirrors quote_status_audit_trail: session-derived username/id, one insert_audit_trail row.

  public static function quote_created_audit_trail($connection, $id_rfq) {
    $message = 'The quote was <b>Created</b>';
    $audit_trail = new AuditTrail('', $id_rfq, $_SESSION['user']->obtener_nombre_usuario(), 'quote_created', $_SESSION['user']->obtener_id(), $message, '');
    self::insert_audit_trail($connection, $audit_trail);
  }

  public static function re_quote_status_audit_trail($connection, $status, $id_rfq) {
    $message = 'The Re-quote was <b>' . $status . '</b>';
    $audit_trail = new AuditTrail('', $id_rfq, $_SESSION['user']->obtener_nombre_usuario(), 'status_change', $_SESSION['user']->obtener_id(), $message, '');
    self::insert_audit_trail($connection, $audit_trail);
  }

  public static function document_updated($connection, $status, $document_name, $id_rfq) {
    $message = 'Document ' . $status . ':<br><b>' . $document_name . '</b>';
    $audit_trail = new AuditTrail('', $id_rfq, $_SESSION['user']->obtener_nombre_usuario(), 'document_updated', $_SESSION['user']->obtener_id(), $message, '');
    self::insert_audit_trail($connection, $audit_trail);
  }

  // ---- Partner Opportunity Sync events (Sync filter tab) ----
  // Unlike the helpers above these take an explicit actor: most partner events fire from a webhook
  // or cron with no session, and are attributed to the "Partner Integration" service user.
  // $type: partner_link | partner_unlink | partner_sync_in | partner_removed
  public static function partner_event($connection, $type, $message, $id_rfq, $username, $id_user) {
    $audit_trail = new AuditTrail('', $id_rfq, $username, $type, $id_user, $message, '');
    self::insert_audit_trail($connection, $audit_trail);
  }
}
?>
