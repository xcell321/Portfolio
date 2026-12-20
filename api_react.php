<?php
// Reaction bar API. Both actions are POSTed as JSON.
//   {action:'react', emoji, session} -> record one reaction, return its event id
//   {action:'poll',  since, session} -> refresh presence, return new events + totals
require __DIR__ . '/lib/helpers.php';
require __DIR__ . '/lib/database.php';
require __DIR__ . '/lib/content.php';
header('Content-Type: application/json');

$pdo = db_connect();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
  http_response_code(405);
  echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
  exit;
}
if (!same_origin_post()) {
  security_log_sampled('csrf_fail', ['api' => 'react']);
  http_response_code(403);
  echo json_encode(['ok' => false]);
  exit;
}

$raw = request_body_raw(4096);
if ($raw === null) {
  http_response_code(413);
  echo json_encode(['ok' => false, 'error' => 'Request body too large.']);
  exit;
}
$decoded = $raw !== '' ? json_decode($raw, true) : [];
$in = is_array($decoded) ? $decoded : [];
if (!$in && !empty($_POST)) { $in = $_POST; }

$action  = is_string($in['action'] ?? null) ? $in['action'] : 'poll';
$session = clean_session_id(is_string($in['session'] ?? null) ? $in['session'] : '');

if ($action === 'react') {
  if (!rate_limit('react', 30, 60)) {
    security_log('rate_limit', ['bucket' => 'react']);
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => 'Too many reactions. Please wait a moment.']);
    exit;
  }
  $emoji = is_string($in['emoji'] ?? null) ? $in['emoji'] : '';
  $r = react_send($pdo, $emoji, $session);
  if (empty($r['ok'])) {
    security_log('invalid_reaction', ['session' => $session]);
    http_response_code(400); echo json_encode(['ok' => false]); exit;
  }
  echo json_encode($r);
  exit;
}

if (!rate_limit('react_poll', 120, 60)) {
  security_log('rate_limit', ['bucket' => 'react_poll']);
  http_response_code(429);
  echo json_encode(['ok' => false, 'error' => 'Too many requests. Please wait a moment.']);
  exit;
}
$since = (isset($in['since']) && is_scalar($in['since'])) ? max(0, (int)$in['since']) : 0;
echo json_encode(react_poll($pdo, $since, $session));
