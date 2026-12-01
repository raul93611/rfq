<?php
/**
 * Integration test for Pipeline Popup Comments (features/pipeline-popup-comments.md):
 *  - RepositorioComment::thread_for_rfq() — the JSON payload of get_quote_comments (oldest first,
 *    username via JOIN, deleted user -> "Unknown user", rendered + escaped html).
 *  - PipelineTableRepository::getPage() — per-row commentCount.
 *
 * Transaction-isolated (ROLLBACK). Quotes live in year 2095 so only this test's rows are in the period.
 * Run:  docker exec lamp-php83 php /var/www/html/rfq/tests/php/pipeline_popup_comments_test.php
 */

$root = __DIR__ . '/../../';
require_once $root . 'app/Bootstrap/config.inc.php';
require_once $root . 'app/Bootstrap/routes.inc.php';
require_once $root . 'app/Bootstrap/Conexion.inc.php';
require_once $root . 'app/Quote/Rfq.inc.php';
require_once $root . 'app/Comment/Comment.inc.php';
require_once $root . 'app/Comment/RepositorioComment.inc.php';
require_once $root . 'app/Report/PipelineMetricsRepository.inc.php';
require_once $root . 'app/Report/PipelineTableRepository.inc.php';

$pass = 0; $fail = 0;
function check($label, $expected, $actual) {
  global $pass, $fail;
  $ok = $expected === $actual;
  if ($ok) { $pass++; echo "  PASS  $label\n"; }
  else     { $fail++; echo "  FAIL  $label — expected " . var_export($expected, true) . ", got " . var_export($actual, true) . "\n"; }
}

Conexion::abrir_conexion();
$c = Conexion::obtener_conexion();
$c->beginTransaction();

try {
  $uname = 'pc_' . substr(uniqid(), -8);
  $c->prepare("INSERT INTO usuarios (nombre_usuario, password, nombres, apellidos, cargo, email, status, notif_inapp, notif_email)
               VALUES (:u, 'x', 'Pc', 'Test', '3', :e, 1, 1, 0)")->execute([':u' => $uname, ':e' => $uname . '@test.local']);
  $userId = (int)$c->lastInsertId();
  $ghostId = (int)$c->query("SELECT COALESCE(MAX(id), 0) + 1000 FROM usuarios")->fetchColumn(); // no such user

  $mkRfq = function () use ($c) {
    $c->prepare("INSERT INTO rfq (id_usuario, usuario_designado, canal, email_code, type_of_bid, status, completado, comments, award,
                                  total_price, deleted, name, file_document, created_at)
                 VALUES (1, 1, 'FedBid', 'PC-TEST', 'IT', 0, 0, '', 0, 0, 0, 'Popup comments test', '', '2095-04-01 10:00:00')")->execute();
    return (int)$c->lastInsertId();
  };
  $mkComment = function ($rfq, $user, $text, $at) use ($c) {
    $c->prepare("INSERT INTO comments (id_rfq, id_usuario, comment, fecha_comment) VALUES (:r, :u, :t, :d)")
      ->execute([':r' => $rfq, ':u' => $user, ':t' => $text, ':d' => $at]);
    return (int)$c->lastInsertId();
  };

  $qWith = $mkRfq();
  $qNone = $mkRfq();
  // Inserted out of chronological order on purpose.
  $cMid   = $mkComment($qWith, $userId, "Line one\nLine two", '2095-04-03 09:15:00');
  $cOld   = $mkComment($qWith, $userId, '<script>alert(1)</script> & "x"', '2095-04-02 08:00:00');
  $cNew   = $mkComment($qWith, $ghostId, "@$uname please review", '2095-04-04 17:45:00');

  // --- thread payload ---
  $thread = RepositorioComment::thread_for_rfq($c, $qWith);
  check('thread is oldest -> newest', [$cOld, $cMid, $cNew], array_column($thread, 'id'));
  check('each comment carries exactly id, user, date, html', ['id', 'user', 'date', 'html'], array_keys($thread[0]));
  check('author username resolved via JOIN', $uname, $thread[0]['user']);
  check('deleted user shows as "Unknown user"', 'Unknown user', $thread[2]['user']);
  check('date uses the quote page format (MM/DD/YYYY HH:MM:SS)', '04/02/2095 08:00:00', $thread[0]['date']);
  check('comment text is escaped (<script> shows as text)', true,
    strpos($thread[0]['html'], '&lt;script&gt;') !== false && strpos($thread[0]['html'], '<script>') === false);
  check('line breaks are kept', "Line one<br />\nLine two", $thread[1]['html']);
  check('@mentions are highlighted', '<span class="cm-mention">@' . $uname . '</span> please review', $thread[2]['html']);
  check('quote with no comments -> empty thread', [], RepositorioComment::thread_for_rfq($c, $qNone));

  // --- table row comment count ---
  $noF = ['quoteId' => '', 'channel' => '', 'emailCode' => '', 'statuses' => [], 'bidTypes' => [], 'users' => []];
  $page = PipelineTableRepository::getPage($c, ['mode' => 'year', 'year' => 2095], $noF, 0);
  $counts = array_column($page['rows'], 'commentCount', 'id');
  check('table row exposes commentCount as an int', 3, $counts[$qWith] ?? null);
  check('table row with no comments -> commentCount 0', 0, $counts[$qNone] ?? null);
  check('count matches the thread length', count($thread), $counts[$qWith] ?? null);

} finally {
  $c->rollBack();
  Conexion::cerrar_conexion();
}

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
