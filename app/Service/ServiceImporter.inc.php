<?php

use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Import Services: parse a CSV/XLS/XLSX (Description | Quantity | Unit Price | Room, by
 * position, header row skipped), validate every row up front (all or nothing), then write
 * in one transaction. Callers must have loaded vendor/autoload.php.
 */
class ServiceImporter {
  const EXTENSIONS = ['csv' => 'Csv', 'xls' => 'Xls', 'xlsx' => 'Xlsx'];
  const TEMPLATE_HEADERS = ['Description', 'Quantity', 'Unit Price', 'Room'];
  // services.quantity / unit_price / total_price are DECIMAL(10,2); with strict mode off an
  // out-of-range value would be clamped silently, so reject it instead.
  const MAX_AMOUNT = 99999999.99;

  /** Numeric value of a cell, lenient on surrounding spaces, a leading `$` and thousands commas; null when not numeric. */
  public static function parseNumber($value) {
    if (is_int($value) || is_float($value)) {
      return (float)$value;
    }
    $s = trim((string)$value);
    $s = preg_replace('/^(-?)\$\s*/', '$1', $s);
    $s = str_replace(',', '', $s);
    return ($s !== '' && is_numeric($s)) ? (float)$s : null;
  }

  /**
   * Data rows keyed by 1-based spreadsheet row number (header = row 1, skipped), each the
   * first 4 cells. Fully blank rows are skipped. Throws InvalidArgumentException on a
   * disallowed extension; PhpSpreadsheet throws on an unreadable file.
   */
  public static function readRows($path, $ext) {
    $ext = strtolower((string)$ext);
    if (!isset(self::EXTENSIONS[$ext])) {
      throw new InvalidArgumentException('Unsupported file type');
    }
    $reader = IOFactory::createReader(self::EXTENSIONS[$ext]);
    $reader->setReadDataOnly(true);
    $sheet = $reader->load($path)->getActiveSheet();
    $cells = $sheet->rangeToArray('A2:D' . max(2, $sheet->getHighestDataRow()), null, true, false, false);

    $rows = [];
    foreach ($cells as $i => $row) {
      if (array_filter($row, fn($c) => trim((string)$c) !== '')) {
        $rows[$i + 2] = $row; // spreadsheet row number (A2 = row 2)
      }
    }
    return $rows;
  }

  /**
   * @param array $rawRows rowNumber => [description, quantity, unit price, room]
   * @return array ['rows' => [[row, description, quantity, unit_price, room]], 'errors' => [[row, field, message]]]
   *   Errors list every bad row; rows are only meaningful when errors is empty.
   */
  public static function validate(array $rawRows) {
    if (!$rawRows) {
      return ['rows' => [], 'errors' => [['row' => null, 'field' => null, 'message' => 'The file has no service rows']]];
    }
    $rows = [];
    $errors = [];
    $err = function ($row, $field, $msg) use (&$errors) {
      $errors[] = ['row' => $row, 'field' => $field, 'message' => $field . ' ' . $msg];
    };
    foreach ($rawRows as $rowNo => $cells) {
      [$desc, $qtyRaw, $priceRaw, $room] = $cells;
      $desc = trim((string)$desc);
      $room = trim((string)$room);
      $before = count($errors);

      if ($desc === '') {
        $err($rowNo, 'Description', 'is required');
      }
      $qty = self::checkAmount($err, $rowNo, 'Quantity', $qtyRaw, fn($v) => $v <= 0 ? 'must be greater than 0' : null);
      $price = self::checkAmount($err, $rowNo, 'Unit Price', $priceRaw, fn($v, $raw) => $v < 0 ? "is negative ($raw)" : null);
      if (count($errors) === $before && $qty * $price > self::MAX_AMOUNT) {
        $err($rowNo, 'Total', 'is too large');
      }
      if (count($errors) === $before) {
        $rows[] = ['row' => $rowNo, 'description' => $desc, 'quantity' => $qty, 'unit_price' => $price, 'room' => $room !== '' ? $room : null];
      }
    }
    return ['rows' => $rows, 'errors' => $errors];
  }

  /** Parsed amount, or null after reporting why it's invalid ($rangeError returns a message or null). */
  private static function checkAmount(callable $err, $rowNo, $field, $raw, callable $rangeError) {
    $raw = trim((string)$raw);
    $value = self::parseNumber($raw);
    $msg = $raw === '' ? 'is required'
      : ($value === null ? "is not a number (\"$raw\")"
      : ($rangeError($value, $raw) ?? ($value > self::MAX_AMOUNT ? 'is too large' : null)));
    if ($msg !== null) {
      $err($rowNo, $field, $msg);
      return null;
    }
    return $value;
  }

  /** Number of the quote's services that have fulfillment records (they block Replace: FK RESTRICT). */
  public static function servicesWithFulfillment($conexion, $id_rfq) {
    $st = $conexion->prepare('SELECT COUNT(DISTINCT s.id) FROM services s JOIN fulfillment_services fs ON fs.id_service = s.id WHERE s.id_rfq = :id_rfq');
    $st->execute([':id_rfq' => $id_rfq]);
    return (int)$st->fetchColumn();
  }

  /**
   * Write validated rows in one transaction (joins the caller's, if one is open).
   * @param string $mode 'append' | 'replace'
   * @return array ['success' => true, 'imported' => n, 'removed' => m] | ['success' => false, 'message' => …]
   */
  public static function import($conexion, $id_rfq, array $rows, $mode, $fileName) {
    $replace = $mode === 'replace';
    $own = !$conexion->inTransaction();
    if ($own) {
      $conexion->beginTransaction();
    }
    try {
      $removed = 0;
      if ($replace) {
        $locked = self::servicesWithFulfillment($conexion, $id_rfq);
        if ($locked > 0) {
          if ($own) $conexion->rollBack();
          return ['success' => false, 'message' => "Replace isn't available: $locked service(s) on this quote have fulfillment records. Use Add, or remove those records first."];
        }
        $del = $conexion->prepare('DELETE FROM services WHERE id_rfq = :id_rfq');
        $del->execute([':id_rfq' => $id_rfq]);
        $removed = $del->rowCount();
      }

      $roomIds = []; // normalized name => id; existing rooms first so they're reused
      foreach (RoomRepository::getAll($conexion, $id_rfq) as $room) {
        $key = self::roomKey($room->getName());
        if (!isset($roomIds[$key])) $roomIds[$key] = (int)$room->getId();
      }

      foreach ($rows as $row) {
        $idRoom = null;
        if ($row['room'] !== null) {
          $key = self::roomKey($row['room']);
          if (!isset($roomIds[$key])) {
            $roomIds[$key] = (int)RoomRepository::save($conexion, new Room('', $id_rfq, $row['room'], null));
            if (!$roomIds[$key]) throw new RuntimeException('Could not create room.');
          }
          $idRoom = $roomIds[$key];
        }
        $service = new Service('', $id_rfq,
          htmlspecialchars($row['description'], ENT_QUOTES, 'UTF-8'), // stored escaped, as add_service does
          $row['quantity'], $row['unit_price'], $row['quantity'] * $row['unit_price'], null, $idRoom);
        if (!ServiceRepository::store_service($conexion, $service)) {
          throw new RuntimeException('Could not save a service row.');
        }
      }

      AuditTrailRepository::create_audit_trail_services_imported($conexion, count($rows), $fileName, $replace, $removed, $id_rfq);
      if ($own) $conexion->commit();
      return ['success' => true, 'imported' => count($rows), 'removed' => $removed];
    } catch (Throwable $e) {
      if ($own && $conexion->inTransaction()) $conexion->rollBack();
      throw $e;
    }
  }

  private static function roomKey($name) {
    return mb_strtolower(trim((string)$name), 'UTF-8');
  }
}
