<?php

/**
 * PipelineTableRepository
 *
 * Server-side data for the Bid Pipeline Metrics "Table" view — a dense, filterable,
 * paginated list of quotes over the same cohort (rfq.created_at) the charts use.
 *
 * Reuses PipelineMetricsRepository's public building blocks so the derived status,
 * dollar value, and status vocabulary always agree with the charts:
 *   STATUS_CASE, STATUSES, SERVICES_JOIN, VALUE_EXPR.
 *
 * Aggregation/paging is entirely in SQL — never by loading Rfq objects. Filters are
 * AND-combined; an empty filter set returns every non-deleted quote in the period.
 * Inverted custom date ranges simply return no rows (no error).
 */
class PipelineTableRepository {

  const PAGE_SIZE = 25;

  /**
   * rfq.end_date parsed to a DATETIME. The column is a VARCHAR ("MM/DD/YYYY HH:mm"), NOT NULL
   * with no default, so an unset value is '' -- NULLIF blanks that out first, since
   * STR_TO_DATE('', ...) would otherwise parse to the zero date. A legacy date-only value
   * parses as midnight. Shared by the End Date range filter and the End Date sort.
   */
  const END_DATE_EXPR = "STR_TO_DATE(NULLIF(rfq.end_date, ''), '%m/%d/%Y %H:%i')";

  /**
   * Sortable columns -> SQL over the derived table `t`. Whitelist only: the request value is
   * a key into this map and is never interpolated.
   */
  const SORT_COLUMNS = [
    'internalDueDate' => 't.internal_due_date',
    'endDate'         => 't.end_dt',
    'status'          => 't.bucket',   // ordered by pipeline order (STATUSES), see orderBy()
  ];

  /**
   * One page of rows for a period + filters, plus the total count.
   * @param array $sort ['col' => key of SORT_COLUMNS, 'dir' => 'asc'|'desc']; empty = newest quote first.
   * @return array ['rows' => [...], 'total' => int, 'page' => int, 'pageSize' => int]
   */
  public static function getPage($conexion, array $period, array $filters, $page = 0, array $sort = []) {
    $page = max(0, (int)$page);
    [$innerWhere, $statusWhere, $params] = self::buildWhere($period, $filters);

    $countSql = "SELECT COUNT(*) FROM (
        SELECT " . PipelineMetricsRepository::STATUS_CASE . " AS bucket
        FROM rfq
        WHERE $innerWhere
      ) t" . ($statusWhere ? " WHERE $statusWhere" : "");
    $total = (int)self::scalar($conexion, $countSql, $params);

    $offset = $page * self::PAGE_SIZE;
    $rowsSql = "SELECT id, email_code, canal, type_of_bid, type_of_contract, name, designated_username, value, bucket, created_at, internal_due_date, end_date, fecha_submitted,
             qa, qa_deadline, resumes, site_visit, letter_of_intent, submission_method,
             (SELECT COUNT(*) FROM comments c WHERE c.id_rfq = t.id) AS comment_count
      FROM (
        SELECT rfq.id, rfq.email_code, rfq.canal, rfq.type_of_bid, rfq.type_of_contract, rfq.name, rfq.created_at,
               rfq.internal_due_date, rfq.end_date, " . self::END_DATE_EXPR . " AS end_dt, rfq.fecha_submitted,
               rfq.qa, rfq.qa_deadline, rfq.resumes, rfq.site_visit, rfq.letter_of_intent, rfq.submission_method,
               u.nombre_usuario AS designated_username,
               " . PipelineMetricsRepository::VALUE_EXPR . " AS value,
               " . PipelineMetricsRepository::STATUS_CASE . " AS bucket
        FROM rfq" . PipelineMetricsRepository::SERVICES_JOIN . "
        LEFT JOIN usuarios u ON u.id = rfq.usuario_designado
        WHERE $innerWhere
      ) t
      " . ($statusWhere ? "WHERE $statusWhere" : "") . "
      ORDER BY " . self::orderBy($sort) . "
      LIMIT $offset, " . self::PAGE_SIZE;

    $rows = self::run($conexion, $rowsSql, $params);

    $labels = []; $colors = [];
    foreach (PipelineMetricsRepository::STATUSES as $s) { $labels[$s['key']] = $s['label']; $colors[$s['key']] = $s['color']; }

    $out = array_map(function ($r) use ($labels, $colors) {
      $name = trim(preg_replace('/\s+/', ' ', (string)$r['name']));
      return [
        'id'          => (int)$r['id'],
        'code'        => $r['email_code'] !== '' && $r['email_code'] !== null ? $r['email_code'] : ('RFQ-' . $r['id']),
        'emailCode'   => $r['email_code'] !== '' && $r['email_code'] !== null ? $r['email_code'] : '—',
        'channel'     => self::displayChannel($r['canal']),
        'bidType'     => $r['type_of_bid'] !== '' && $r['type_of_bid'] !== null ? $r['type_of_bid'] : 'Uncategorized',
        'typeOfContract' => $r['type_of_contract'] !== '' && $r['type_of_contract'] !== null ? $r['type_of_contract'] : 'Uncategorized',
        'user'        => $r['designated_username'] !== null ? $r['designated_username'] : 'Unassigned',
        'status'      => $r['bucket'],
        'statusLabel' => $labels[$r['bucket']] ?? $r['bucket'],
        'statusColor' => $colors[$r['bucket']] ?? '#9aa6b6',
        'name'        => $name !== '' ? $name : ('Proposal #' . $r['id']),
        'value'       => (float)$r['value'],
        'created'     => !empty($r['created_at']) ? date('m/d/Y', strtotime($r['created_at'])) : '—',
        'internalDueDate' => !empty($r['internal_due_date']) ? date('m/d/Y', strtotime($r['internal_due_date'])) : '—',
        'endDate'         => !empty($r['end_date']) ? $r['end_date'] : '—',
        'submitted'       => !empty($r['fecha_submitted']) ? date('m/d/Y', strtotime($r['fecha_submitted'])) : '—',
        // Tracking columns (retired sheet). Raw values — the client escapes; null renders as —.
        'description'      => $name !== '' ? $name : null,
        'qa'               => Rfq::yesNoLabel($r['qa']),
        'qaDeadline'       => Rfq::formatQaDeadline($r['qa_deadline']),
        'resumes'          => Rfq::yesNoLabel($r['resumes']),
        'siteVisit'        => Rfq::yesNoLabel($r['site_visit']),
        'letterOfIntent'   => $r['letter_of_intent'],   // whitelisted on write
        'submissionMethod' => $r['submission_method'],
        'commentCount'     => (int)$r['comment_count'],
      ];
    }, $rows);

    return ['rows' => $out, 'total' => $total, 'page' => $page, 'pageSize' => self::PAGE_SIZE];
  }

  /**
   * ORDER BY for a sort request. Undated rows go last in both directions; id DESC breaks ties
   * so paging is stable. Unknown/empty column = the default newest-quote-first order.
   */
  private static function orderBy(array $sort) {
    $col = $sort['col'] ?? '';
    $expr = self::SORT_COLUMNS[$col] ?? null;
    if ($expr === null) return 'id DESC';
    if ($col === 'status') {
      // Pipeline order, built from STATUSES so it can't drift. Keys are constants, not input.
      $keys = array_map(fn($s) => "'" . $s['key'] . "'", PipelineMetricsRepository::STATUSES);
      $expr = "FIELD($expr, " . implode(',', $keys) . ")";
    }
    $dir = strtolower((string)($sort['dir'] ?? '')) === 'desc' ? 'DESC' : 'ASC';
    return "$expr IS NULL, $expr $dir, id DESC";
  }

  /** Distinct raw channels present in the data, for the Channel filter dropdown. */
  public static function getDistinctChannels($conexion) {
    $sql = "SELECT DISTINCT canal FROM rfq WHERE deleted = 0 AND canal IS NOT NULL AND canal <> '' ORDER BY canal ASC";
    $rows = self::run($conexion, $sql, []);
    return array_map(fn($r) => ['value' => $r['canal'], 'label' => self::displayChannel($r['canal'])], $rows);
  }

  /** Mirrors Rfq::print_channel() for the two renamed channels. */
  private static function displayChannel($canal) {
    if ($canal === 'FedBid') return 'Unison';
    if ($canal === 'FBO') return 'SAM';
    return (string)$canal;
  }

  /**
   * Builds the inner (rfq-level) WHERE and the outer (derived-status) WHERE + params.
   * @return array [innerWhere, statusWhere, params]
   */
  private static function buildWhere(array $period, array $filters) {
    [$periodSql, $params] = self::periodClause($period);
    $inner = ["rfq.deleted = 0", $periodSql];

    if (!empty($filters['quoteId'])) {
      $params[':qid'] = '%' . $filters['quoteId'] . '%';
      $inner[] = "CAST(rfq.id AS CHAR) LIKE :qid";
    }
    if (!empty($filters['channel'])) {
      $params[':channel'] = $filters['channel'];
      $inner[] = "rfq.canal = :channel";
    }
    if (!empty($filters['emailCode'])) {
      $params[':ec'] = '%' . $filters['emailCode'] . '%';
      $inner[] = "rfq.email_code LIKE :ec";
    }
    if (!empty($filters['description'])) {
      $params[':desc'] = '%' . $filters['description'] . '%';
      $inner[] = "rfq.name LIKE :desc";
    }
    if (!empty($filters['letterOfIntent'])) {
      $params[':loi'] = (string)$filters['letterOfIntent'];
      $inner[] = "rfq.letter_of_intent = :loi";
    }
    if (!empty($filters['submissionMethod'])) {
      $params[':smeth'] = (string)$filters['submissionMethod'];
      $inner[] = "rfq.submission_method = :smeth";
    }
    $bidTypes = self::cleanStrings($filters['bidTypes'] ?? []);
    if ($bidTypes) $inner[] = "rfq.type_of_bid IN (" . self::bindList($bidTypes, 'bt', $params) . ")";
    if (!empty($filters['contractType'])) {
      if ($filters['contractType'] === 'Uncategorized') {
        $inner[] = "(rfq.type_of_contract IS NULL OR rfq.type_of_contract = '')";
      } else {
        $params[':ct'] = $filters['contractType'];
        $inner[] = "rfq.type_of_contract = :ct";
      }
    }
    $users = self::cleanIds($filters['users'] ?? []);
    if ($users) $inner[] = "rfq.usuario_designado IN (" . self::bindList($users, 'uid', $params) . ")";
    if (!empty($filters['dueDate'])) {
      $clause = self::dueDateClause($filters['dueDate']);
      if ($clause !== null) $inner[] = $clause;
    }
    if (!empty($filters['endDateFrom']) || !empty($filters['endDateTo'])) {
      $endCol = self::END_DATE_EXPR;
      $inner[] = "$endCol IS NOT NULL";
      if (!empty($filters['endDateFrom'])) {
        $params[':efrom'] = (string)$filters['endDateFrom'];
        $inner[] = "DATE($endCol) >= :efrom";
      }
      if (!empty($filters['endDateTo'])) {
        $params[':eto'] = (string)$filters['endDateTo'];
        $inner[] = "DATE($endCol) <= :eto";
      }
    }
    if (!empty($filters['submittedFrom']) || !empty($filters['submittedTo'])) {
      $inner[] = "rfq.fecha_submitted IS NOT NULL";
      if (!empty($filters['submittedFrom'])) {
        $params[':sfrom'] = (string)$filters['submittedFrom'];
        $inner[] = "rfq.fecha_submitted >= :sfrom";
      }
      if (!empty($filters['submittedTo'])) {
        $params[':sto'] = (string)$filters['submittedTo'];
        $inner[] = "rfq.fecha_submitted <= :sto";
      }
    }

    $statusWhere = '';
    if (!empty($filters['statuses']) && is_array($filters['statuses'])) {
      $validKeys = array_column(PipelineMetricsRepository::STATUSES, 'key');
      $keys = array_values(array_intersect($filters['statuses'], $validKeys));
      if (!empty($keys)) {
        $ph = [];
        foreach ($keys as $i => $k) { $ph[] = ":st$i"; $params[":st$i"] = $k; }
        $statusWhere = "bucket IN (" . implode(',', $ph) . ")";
      }
    }

    return [implode(' AND ', $inner), $statusWhere, $params];
  }

  /** Multi-select values: trimmed, non-empty, unique strings. A scalar counts as one value. */
  private static function cleanStrings($values) {
    $out = [];
    foreach ((array)$values as $v) {
      if (!is_scalar($v)) continue;
      $v = trim((string)$v);
      if ($v !== '') $out[$v] = true;
    }
    return array_keys($out);
  }

  /** Multi-select user ids: positive integers only, unique; anything else is dropped. */
  private static function cleanIds($values) {
    $out = [];
    foreach ((array)$values as $v) {
      if (is_scalar($v) && preg_match('/^\s*\d+\s*$/', (string)$v) && (int)$v > 0) $out[(int)$v] = true;
    }
    return array_keys($out);
  }

  /** Binds $values as :{prefix}0, :{prefix}1 … into $params; returns the placeholder list. */
  private static function bindList(array $values, $prefix, array &$params) {
    $ph = [];
    foreach (array_values($values) as $i => $v) { $ph[] = ":$prefix$i"; $params[":$prefix$i"] = $v; }
    return implode(',', $ph);
  }

  /** Internal Due Date preset WHERE fragment, purely date-based (server CURDATE()). */
  private static function dueDateClause($preset) {
    switch ($preset) {
      case 'today':    return "DATE(rfq.internal_due_date) = CURDATE()";
      case 'tomorrow': return "DATE(rfq.internal_due_date) = CURDATE() + INTERVAL 1 DAY";
      case 'week':     return "DATE(rfq.internal_due_date) BETWEEN CURDATE() AND CURDATE() + INTERVAL 7 DAY";
      case 'overdue':  return "DATE(rfq.internal_due_date) < CURDATE()";
      default:         return null;
    }
  }

  /** Period WHERE fragment on rfq.created_at. Adds a custom from/to range for the table. */
  private static function periodClause(array $period) {
    $col = "rfq.created_at";
    $mode = $period['mode'] ?? 'year';

    if ($mode === 'custom') {
      $sql = "$col IS NOT NULL AND DATE($col) BETWEEN :cfrom AND :cto";
      return [$sql, [':cfrom' => (string)$period['from'], ':cto' => (string)$period['to']]];
    }

    $sql = "$col IS NOT NULL AND YEAR($col) = :year";
    $params = [':year' => (int)$period['year']];
    if ($mode === 'quarter') {
      $sql .= " AND QUARTER($col) = :quarter";
      $params[':quarter'] = (int)$period['quarter'];
    } elseif ($mode === 'month') {
      $sql .= " AND MONTH($col) = :month";
      $params[':month'] = (int)$period['month'];
    }
    return [$sql, $params];
  }

  private static function scalar($conexion, $sql, array $params) {
    $stmt = $conexion->prepare($sql);
    foreach ($params as $n => $v) { $stmt->bindValue($n, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR); }
    $stmt->execute();
    return $stmt->fetchColumn();
  }

  private static function run($conexion, $sql, array $params) {
    $stmt = $conexion->prepare($sql);
    foreach ($params as $n => $v) { $stmt->bindValue($n, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR); }
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }
}
