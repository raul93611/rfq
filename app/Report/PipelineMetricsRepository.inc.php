<?php

/**
 * PipelineMetricsRepository
 *
 * Aggregations behind the Bid Pipeline Metrics dashboard. Every number is computed
 * in SQL over the live rfq table — never by loading Rfq objects into PHP.
 *
 * The derived "status bucket" is a CASE expression that mirrors, exactly and in order,
 * Rfq::getSheetStatus(). Keep the two in sync.
 *
 * issue_date is a VARCHAR in MM/DD/YYYY form, so the period filter parses it with
 * STR_TO_DATE(...,'%m/%d/%Y'); unparseable rows return NULL and fall out of any
 * period-scoped view (intended — see feature spec).
 */
class PipelineMetricsRepository {

  /** SQL CASE that derives the pipeline bucket. Mirrors Rfq::getSheetStatus(). */
  const STATUS_CASE = "
    CASE
      WHEN (rfq.award = 1 OR rfq.fullfillment = 1 OR rfq.invoice = 1 OR rfq.submitted_invoice = 1) THEN 'award'
      WHEN rfq.comments = 'No Award - Pricing' THEN 'no_award_pricing'
      WHEN rfq.comments = 'No Award - Technical' THEN 'no_award_technical'
      WHEN rfq.status = 1 THEN 'submitted'
      WHEN rfq.comments = 'Not submitted' THEN 'not_submitted'
      WHEN rfq.comments = 'Cancelled' THEN 'cancelled'
      WHEN rfq.comments IN ('No Bid','Manufacturer in the Bid','Expired due date','Supplier did not provide a quote','Others') THEN 'no_bid'
      WHEN rfq.completado = 1 THEN 'completed'
      WHEN rfq.comments = 'Working on it' THEN 'working_on_it'
      WHEN rfq.comments = 'Bid' THEN 'bid_decision'
      ELSE 'tbd'
    END";

  /** Ordered status vocabulary — the 11 buckets, with display label + chart color. */
  const STATUSES = [
    ['key' => 'tbd',                'label' => 'TBD',                        'color' => '#9aa6b6'],
    ['key' => 'bid_decision',       'label' => 'Bid',                        'color' => '#c026d3'],
    ['key' => 'working_on_it',      'label' => 'Working on it',              'color' => '#8b5cf6'],
    ['key' => 'completed',          'label' => 'Completed',                  'color' => '#2db4e8'],
    ['key' => 'no_bid',             'label' => 'No Bid',                     'color' => '#7d8ba0'],
    ['key' => 'submitted',          'label' => 'Submitted',                  'color' => '#4f6ef0'],
    ['key' => 'award',              'label' => 'Award',                      'color' => '#16a34a'],
    ['key' => 'no_award_pricing',   'label' => 'No Award — Pricing',         'color' => '#dc2626'],
    ['key' => 'no_award_technical', 'label' => 'No Award — Technical',       'color' => '#f0734f'],
    ['key' => 'cancelled',          'label' => 'Cancelled',                  'color' => '#54627a'],
    ['key' => 'not_submitted',      'label' => 'Not Submitted',              'color' => '#d97706'],
  ];

  /** Derived statuses that mean the bid was actually submitted. */
  const SUBMITTED_KEYS = ['submitted', 'award', 'no_award_pricing', 'no_award_technical'];
  const WON_KEYS       = ['award'];
  const LOST_KEYS      = ['no_award_pricing', 'no_award_technical'];
  const PENDING_KEYS   = ['tbd', 'bid_decision', 'working_on_it', 'completed', 'submitted'];

  /** Pipeline scope (Solicitation | Sources Sought quote type). Anything else = all. */
  const SCOPES = ['all', 'solicitation', 'sources_sought'];

  /** FIELD() over the STATUSES order — sorts a bucket expression in pipeline order. Keys are constants. */
  public static function statusOrderSql($expr) {
    return "FIELD($expr, " . implode(',', array_map(fn($s) => "'" . $s['key'] . "'", self::STATUSES)) . ")";
  }

  public static function normalizeScope($scope) {
    return in_array($scope, self::SCOPES, true) ? $scope : 'all';
  }

  /** WHERE fragment (with leading " AND ") for a scope, or '' for all. Constant SQL, no binds. */
  public static function scopeSql($scope) {
    switch (self::normalizeScope($scope)) {
      case 'solicitation':   return " AND rfq.sources_sought = 0";
      case 'sources_sought': return " AND rfq.sources_sought = 1";
      default:               return '';
    }
  }

  /** Pricing-effort sub-buckets (of completed/priced bids). */
  const PRICING_BUCKETS = [
    ['key' => 'submitted',     'label' => 'Submitted',     'color' => '#4f6ef0'],
    ['key' => 'not_submitted', 'label' => 'Not Submitted', 'color' => '#d97706'],
    ['key' => 'no_bid',        'label' => 'No Bid',        'color' => '#7d8ba0'],
  ];

  /**
   * A quote's value = product total + services subtotal. The pipeline dollar figures
   * must match the Charts tab (RepositorioRfq::getAnnualAwardsDataByMonthForYears),
   * so every value query joins services and uses VALUE_EXPR — never rfq.total_price alone.
   */
  const SERVICES_JOIN = "
    LEFT JOIN (
      SELECT id_rfq, SUM(COALESCE(total_price, 0)) AS services_total
      FROM services
      GROUP BY id_rfq
    ) svc ON svc.id_rfq = rfq.id";
  const VALUE_EXPR = "(COALESCE(rfq.total_price, 0) + COALESCE(svc.services_total, 0))";

  /**
   * Builds the period WHERE fragment (without the leading AND) and its bind params.
   * Returns [sqlFragment, params]. For 'year' mode only the year is constrained.
   */
  private static function periodClause(array $period) {
    // Cohort date = created_at (the auto, always-present quote creation timestamp).
    // Replaces the hand-typed issue_date, whose unparseable values silently dropped rows.
    $col = "rfq.created_at";
    $sql = "$col IS NOT NULL AND YEAR($col) = :year";
    $params = [':year' => (int)$period['year']];

    if (($period['mode'] ?? 'year') === 'quarter') {
      $sql .= " AND QUARTER($col) = :quarter";
      $params[':quarter'] = (int)$period['quarter'];
    } elseif (($period['mode'] ?? 'year') === 'month') {
      $sql .= " AND MONTH($col) = :month";
      $params[':month'] = (int)$period['month'];
    }
    $sql .= self::scopeSql($period['scope'] ?? 'all');
    return [$sql, $params];
  }

  /** Human-readable period label (e.g. "Q2 2026", "March 2026 · Sources Sought only"). */
  public static function periodLabel(array $period) {
    $months = ['', 'January', 'February', 'March', 'April', 'May', 'June',
               'July', 'August', 'September', 'October', 'November', 'December'];
    $mode = $period['mode'] ?? 'year';
    if ($mode === 'quarter')    $label = 'Q' . (int)$period['quarter'] . ' ' . (int)$period['year'];
    elseif ($mode === 'month')  $label = ($months[(int)$period['month']] ?? '') . ' ' . (int)$period['year'];
    else                        $label = (string)(int)$period['year'];
    $scopeLabels = ['solicitation' => 'Solicitations only', 'sources_sought' => 'Sources Sought only'];
    $scope = self::normalizeScope($period['scope'] ?? 'all');
    return isset($scopeLabels[$scope]) ? $label . ' · ' . $scopeLabels[$scope] : $label;
  }

  /**
   * Full dashboard payload for a period: KPIs, status distribution, the two category
   * breakdowns, and pricing effort. Pure aggregation — safe to json_encode directly.
   */
  public static function getMetrics($conexion, array $period) {
    [$periodSql, $params] = self::periodClause($period);

    // --- status counts + summed value per bucket (drives KPIs + status donut) ---
    $sql = "SELECT bucket AS skey, COUNT(*) AS cnt, COALESCE(SUM(total_price), 0) AS val,
                   SUM(sources_sought = 0) AS sol_cnt
            FROM (
              SELECT " . self::STATUS_CASE . " AS bucket, " . self::VALUE_EXPR . " AS total_price,
                     rfq.sources_sought
              FROM rfq" . self::SERVICES_JOIN . "
              WHERE rfq.deleted = 0 AND $periodSql
            ) t
            GROUP BY bucket";
    $rows = self::run($conexion, $sql, $params);

    $counts = [];
    $values = [];
    $solicitationCounts = [];
    foreach (self::STATUSES as $s) { $counts[$s['key']] = 0; $values[$s['key']] = 0.0; $solicitationCounts[$s['key']] = 0; }
    foreach ($rows as $r) {
      $counts[$r['skey']] = (int)$r['cnt'];
      $values[$r['skey']] = (float)$r['val'];
      $solicitationCounts[$r['skey']] = (int)$r['sol_cnt'];
    }

    $sumKeys = function(array $map, array $keys) {
      $t = 0; foreach ($keys as $k) { $t += $map[$k] ?? 0; } return $t;
    };

    $total          = array_sum($counts);
    $totalValue     = array_sum($values);
    $submittedCount = $sumKeys($counts, self::SUBMITTED_KEYS);
    $submittedValue = $sumKeys($values, self::SUBMITTED_KEYS);
    $awardedCount   = $sumKeys($counts, self::WON_KEYS);
    $awardedValue   = $sumKeys($values, self::WON_KEYS);
    $lostCount      = $sumKeys($counts, self::LOST_KEYS);
    $pendingCount   = $sumKeys($counts, self::PENDING_KEYS);

    // Win/Loss math (feature report #5): denominator = solicitation SUBMITTED + AWARD + lost.
    // Sources Sought submissions are excluded from pending by flag (they're never won or
    // lost on price); SS awards/losses stay counted, as before. The three shares sum to 100%.
    $winPending     = $solicitationCounts['submitted'];
    $winDecided     = $awardedCount + $lostCount;
    $winDenominator = $winPending + $awardedCount + $lostCount;
    $winRate        = $winDenominator === 0 ? null : round($awardedCount / $winDenominator, 4);
    $winLoss = [
      'denominator' => $winDenominator,
      'decided'     => $winDecided,
      'awarded'     => $awardedCount,
      'noAward'     => $lostCount,
      'pending'     => $winPending,
      'winRate'     => $winRate,
      'series'      => [
        ['key' => 'won',     'label' => 'Awarded',  'color' => '#16a34a', 'count' => $awardedCount],
        ['key' => 'lost',    'label' => 'No Award', 'color' => '#dc2626', 'count' => $lostCount],
        ['key' => 'pending', 'label' => 'Pending',  'color' => '#d97706', 'count' => $winPending],
      ],
    ];

    // --- status distribution series (all 10 buckets, ordered) ---
    $statusSeries = [];
    foreach (self::STATUSES as $s) {
      $statusSeries[] = [
        'key'   => $s['key'],
        'label' => $s['label'],
        'color' => $s['color'],
        'count' => $counts[$s['key']],
        'value' => $values[$s['key']],
      ];
    }

    return [
      'period'    => ['mode' => $period['mode'] ?? 'year', 'year' => (int)$period['year'],
                      'scope' => self::normalizeScope($period['scope'] ?? 'all'),
                      'quarter' => isset($period['quarter']) ? (int)$period['quarter'] : null,
                      'month' => isset($period['month']) ? (int)$period['month'] : null,
                      'label' => self::periodLabel($period)],
      'count'     => $total,
      'empty'     => $total === 0,
      'totalValue'     => $totalValue,
      'submittedCount' => $submittedCount,
      'submittedValue' => $submittedValue,
      'awardedCount'   => $awardedCount,
      'awardedValue'   => $awardedValue,
      'lostCount'      => $lostCount,
      'pendingCount'   => $pendingCount,
      'decided'        => $winDecided,
      'winRate'        => $winRate,
      'winLoss'        => $winLoss,
      'status'         => $statusSeries,
      'awardsByCategory'    => self::categoryBreakdown($conexion, $period, 'awards'),
      'submittedByCategory' => self::categoryBreakdown($conexion, $period, 'submitted'),
      'pricing'             => self::pricingEffort($conexion, $period),
      'byUser'              => self::getStatusByUser($conexion, $period),
      'contractType'        => self::contractTypeBreakdown($conexion, $period),
    ];
  }

  /**
   * Status-bucket breakdown per designated user, for the "Status by user" chart.
   * Excludes quotes with no designated user; only users with >=1 matching quote are
   * returned (no zero-count rows), ordered alphabetically by name. Every row's `counts`
   * has all 10 status keys present (zero-filled).
   */
  public static function getStatusByUser($conexion, array $period) {
    [$periodSql, $params] = self::periodClause($period);

    $sql = "SELECT u.id AS user_id, u.nombre_usuario AS user_name, t.bucket AS bucket, COUNT(*) AS cnt
            FROM (
              SELECT rfq.usuario_designado, " . self::STATUS_CASE . " AS bucket
              FROM rfq
              WHERE rfq.deleted = 0 AND rfq.usuario_designado IS NOT NULL AND $periodSql
            ) t
            JOIN usuarios u ON u.id = t.usuario_designado
            GROUP BY u.id, u.nombre_usuario, t.bucket";
    $rows = self::run($conexion, $sql, $params);

    $byUser = [];
    foreach ($rows as $r) {
      $uid = (int)$r['user_id'];
      if (!isset($byUser[$uid])) {
        $counts = [];
        foreach (self::STATUSES as $s) { $counts[$s['key']] = 0; }
        $byUser[$uid] = ['userId' => $uid, 'userName' => $r['user_name'], 'total' => 0, 'counts' => $counts];
      }
      $byUser[$uid]['counts'][$r['bucket']] = (int)$r['cnt'];
      $byUser[$uid]['total'] += (int)$r['cnt'];
    }

    $result = array_values($byUser);
    usort($result, fn($a, $b) => strcasecmp($a['userName'], $b['userName']));
    return $result;
  }

  /**
   * Counts per type_of_bid (category) for either won bids ('awards') or all submitted
   * bids ('submitted'). Returns only categories with count > 0, ordered desc.
   */
  public static function categoryBreakdown($conexion, array $period, $bucket) {
    [$periodSql, $params] = self::periodClause($period);
    $keys = $bucket === 'awards' ? self::WON_KEYS : self::SUBMITTED_KEYS;
    $inList = self::inClause($keys, 'b', $params);

    $sql = "SELECT category, COUNT(*) AS cnt
            FROM (
              SELECT rfq.type_of_bid AS category, " . self::STATUS_CASE . " AS bucket
              FROM rfq
              WHERE rfq.deleted = 0 AND $periodSql
            ) t
            WHERE bucket IN ($inList)
            GROUP BY category
            HAVING cnt > 0
            ORDER BY cnt DESC, category ASC";
    $rows = self::run($conexion, $sql, $params);

    return array_map(function ($r) {
      return ['category' => $r['category'] !== '' ? $r['category'] : 'Uncategorized', 'count' => (int)$r['cnt']];
    }, $rows);
  }

  /**
   * Type of Contract breakdown over ALL quotes in the period (not status-filtered) —
   * same "what does my whole pipeline look like by X" shape as the Status distribution
   * donut. Blank/null values merge into a single 'Uncategorized' bucket. Only non-zero
   * categories are returned (feature: pipeline-type-of-contract.md).
   */
  public static function contractTypeBreakdown($conexion, array $period) {
    [$periodSql, $params] = self::periodClause($period);

    $sql = "SELECT COALESCE(NULLIF(rfq.type_of_contract, ''), 'Uncategorized') AS category, COUNT(*) AS cnt
            FROM rfq
            WHERE rfq.deleted = 0 AND $periodSql
            GROUP BY category
            HAVING cnt > 0
            ORDER BY cnt DESC, category ASC";
    $rows = self::run($conexion, $sql, $params);

    return array_map(fn($r) => ['category' => $r['category'], 'count' => (int)$r['cnt']], $rows);
  }

  /**
   * Pricing effort: of completed (priced) bids, how many landed in Submitted /
   * Not Submitted / No Bid. Total is the count of priced bids reached.
   */
  public static function pricingEffort($conexion, array $period) {
    [$periodSql, $params] = self::periodClause($period);
    $submittedIn = self::inClause(self::SUBMITTED_KEYS, 's', $params);

    $sql = "SELECT
              SUM(bucket IN ($submittedIn)) AS submitted_n,
              SUM(bucket = 'not_submitted') AS not_submitted_n,
              SUM(bucket = 'no_bid') AS no_bid_n,
              COUNT(*) AS total
            FROM (
              SELECT " . self::STATUS_CASE . " AS bucket
              FROM rfq
              WHERE rfq.deleted = 0 AND rfq.completado = 1 AND $periodSql
            ) t";
    $rows = self::run($conexion, $sql, $params);
    $r = $rows[0] ?? ['submitted_n' => 0, 'not_submitted_n' => 0, 'no_bid_n' => 0, 'total' => 0];

    $byKey = [
      'submitted'     => (int)$r['submitted_n'],
      'not_submitted' => (int)$r['not_submitted_n'],
      'no_bid'        => (int)$r['no_bid_n'],
    ];
    $buckets = [];
    foreach (self::PRICING_BUCKETS as $b) {
      $buckets[] = ['key' => $b['key'], 'label' => $b['label'], 'color' => $b['color'], 'count' => $byKey[$b['key']]];
    }
    return ['total' => (int)$r['total'], 'buckets' => $buckets];
  }

  /**
   * Drill-down list of quotes for a clicked chart segment.
   * $spec: ['type' => status|category|priced|winloss, ...]. Returns up to $limit rows.
   */
  public static function getDrillDown($conexion, array $period, array $spec, $limit = 300) {
    [$periodSql, $params] = self::periodClause($period);
    $where = self::drillCondition($spec, $params);
    if ($where === null) return [];

    $sql = "SELECT id, email_code, name, type_of_bid, total_price, issue_date, bucket
            FROM (
              SELECT rfq.id, rfq.email_code, rfq.name, rfq.type_of_bid, rfq.usuario_designado,
                     rfq.type_of_contract, rfq.sources_sought,
                     " . self::VALUE_EXPR . " AS total_price, rfq.issue_date, rfq.completado,
                     " . self::STATUS_CASE . " AS bucket
              FROM rfq" . self::SERVICES_JOIN . "
              WHERE rfq.deleted = 0 AND $periodSql
            ) t
            WHERE $where
            ORDER BY STR_TO_DATE(issue_date, '%m/%d/%Y') DESC, id DESC
            LIMIT " . (int)$limit;
    $rows = self::run($conexion, $sql, $params);

    $labels = [];
    foreach (self::STATUSES as $s) { $labels[$s['key']] = $s['label']; }

    return array_map(function ($r) use ($labels) {
      $name = trim(preg_replace('/\s+/', ' ', (string)$r['name']));
      return [
        'id'       => (int)$r['id'],
        'code'     => $r['email_code'] !== '' ? $r['email_code'] : ('RFQ-' . $r['id']),
        'name'     => $name !== '' ? $name : ('Proposal #' . $r['id']),
        'category' => $r['type_of_bid'] !== '' ? $r['type_of_bid'] : 'Uncategorized',
        'value'    => (float)$r['total_price'],
        'date'     => $r['issue_date'],
        'status'   => $labels[$r['bucket']] ?? $r['bucket'],
      ];
    }, $rows);
  }

  /** Builds the drill-down WHERE condition over the derived `bucket` alias. */
  private static function drillCondition(array $spec, array &$params) {
    $type = $spec['type'] ?? '';
    $validKeys = array_column(self::STATUSES, 'key');

    if ($type === 'status') {
      $key = $spec['key'] ?? '';
      if (!in_array($key, $validKeys, true)) return null;
      $params[':dkey'] = $key;
      return "bucket = :dkey";
    }
    if ($type === 'winloss') {
      $k = $spec['key'] ?? '';
      if ($k === 'pending') return "bucket = 'submitted' AND sources_sought = 0"; // mirrors getMetrics()' winPending
      $keys = $k === 'won' ? self::WON_KEYS : self::LOST_KEYS;
      return "bucket IN (" . self::inClause($keys, 'w', $params) . ")";
    }
    if ($type === 'category') {
      $keys = ($spec['bucket'] ?? '') === 'awards' ? self::WON_KEYS : self::SUBMITTED_KEYS;
      $params[':dcat'] = $spec['category'] ?? '';
      return "type_of_bid = :dcat AND bucket IN (" . self::inClause($keys, 'c', $params) . ")";
    }
    if ($type === 'priced') {
      $key = $spec['key'] ?? '';
      if ($key === 'submitted') {
        return "completado = 1 AND bucket IN (" . self::inClause(self::SUBMITTED_KEYS, 'p', $params) . ")";
      }
      if ($key === 'not_submitted') return "completado = 1 AND bucket = 'not_submitted'";
      if ($key === 'no_bid')        return "completado = 1 AND bucket = 'no_bid'";
      return null;
    }
    if ($type === 'contractType') {
      $val = $spec['category'] ?? '';
      if ($val === '' || $val === 'Uncategorized') {
        return "(type_of_contract IS NULL OR type_of_contract = '')";
      }
      $params[':dct'] = $val;
      return "type_of_contract = :dct";
    }
    if ($type === 'byUser') {
      $key = $spec['key'] ?? '';
      if (!in_array($key, $validKeys, true)) return null;
      $params[':dkey']  = $key;
      $params[':duser'] = (int)($spec['user'] ?? 0);
      return "bucket = :dkey AND usuario_designado = :duser";
    }
    return null;
  }

  /** Builds a parameterised IN (...) list, appending binds to $params; returns the placeholder CSV. */
  public static function inClause(array $values, $prefix, array &$params) {
    $ph = [];
    foreach (array_values($values) as $i => $v) {
      $name = ":{$prefix}{$i}";
      $ph[] = $name;
      $params[$name] = $v;
    }
    return implode(',', $ph);
  }

  /** Prepares + executes a query and returns all rows (assoc). */
  private static function run($conexion, $sql, array $params) {
    $stmt = $conexion->prepare($sql);
    foreach ($params as $name => $value) {
      $stmt->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
  }
}
