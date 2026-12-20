<?php
// Like API — 1 per person (cookie + IP+UA voter hash). Toggle supported.
require __DIR__ . '/lib/helpers.php';
require __DIR__ . '/lib/database.php';
require __DIR__ . '/lib/icons.php';
require __DIR__ . '/lib/content.php';
header('Content-Type: application/json');

$pdo = db_connect();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method !== 'GET' && !same_origin_post()) {
  security_log_sampled('csrf_fail', ['api' => 'like']);
  http_response_code(403);
  echo json_encode(['ok' => false, 'error' => 'Could not save your like. Please refresh and try again.']);
  exit;
}

$identity = like_identity();
if ($identity === '') {
  security_log('config_error', ['missing' => 'APP_SECRET', 'api' => 'like']);
  http_response_code(503);
  echo json_encode(['ok' => false, 'error' => 'Likes are temporarily unavailable.']);
  exit;
}

if (!rate_limit('like_ip', 120, 60)
    || !rate_limit_subject('like_identity', $identity, 60, 60)) {
  security_log('rate_limit', ['bucket' => 'like']);
  http_response_code(429);
  echo json_encode(['ok' => false, 'error' => 'Too many requests. Please wait a moment.']);
  exit;
}

if ($method === 'GET') {
  $r = toggle_like($pdo, 'status');
  if (empty($r['ok'])) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'total' => (int)($r['total'] ?? 0), 'liked' => false, 'error' => 'Likes are temporarily unavailable.']);
    exit;
  }
  echo json_encode($r);
  exit;
}

// POST: read the action (like|unlike|toggle); malformed/invalid input is rejected.
$action = null;
$raw = request_body_raw(4096);
if ($raw === null) {
  http_response_code(413);
  echo json_encode(['ok' => false, 'error' => 'Request body too large.']);
  exit;
}
if ($raw !== '') {
  $ct = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
  $first = substr(ltrim($raw), 0, 1);
  if (str_contains($ct, 'json') || $first === '{' || $first === '[') {
    $j = json_decode($raw, true);
    if (!is_array($j) || !is_string($j['action'] ?? null) || !in_array($j['action'], ['like', 'unlike', 'toggle'], true)) {
      http_response_code(400);
      echo json_encode(['ok' => false, 'error' => 'Invalid action.']);
      exit;
    }
    $action = $j['action'];
  }
}
$postAction = post_string('action');
if ($postAction !== null && $postAction !== '') {
  if (!in_array($postAction, ['like', 'unlike', 'toggle'], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid action.']);
    exit;
  }
  $action = $postAction;
}
if ($action === null) {
  http_response_code(400);
  echo json_encode(['ok' => false, 'error' => 'Missing action.']);
  exit;
}

$r = toggle_like($pdo, $action);
if (empty($r['ok'])) {
  http_response_code(503);
  echo json_encode(['ok' => false, 'total' => (int)($r['total'] ?? 0), 'liked' => false, 'error' => 'Could not save your like. Please try again.']);
  exit;
}
echo json_encode($r);
