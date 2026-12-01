<?php
// Pipeline popup comments thread (features/pipeline-popup-comments.md). Session-checked here,
// not just by the page: answers 401 with no comment data when signed out.
header('Content-Type: application/json');

if (!ControlSesion::sesion_iniciada()) {
  http_response_code(401);
  echo json_encode(['error' => 'Unauthorized']);
  exit;
}

try {
  Conexion::abrir_conexion();
  $comments = RepositorioComment::thread_for_rfq(Conexion::obtener_conexion(), (int)$id_rfq);
  Conexion::cerrar_conexion();
  echo json_encode(['comments' => $comments]);
} catch (Throwable $e) {
  error_log('get_quote_comments: ' . $e->getMessage());
  http_response_code(500);
  echo json_encode(['error' => 'Failed to load comments']);
}
