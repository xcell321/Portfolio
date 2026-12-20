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
  security_log('csrf_fail', ['api' => 'like']);
  http_response_code(403);
  echo json_encode(['ok' => false, 'error' => 'Could not save your like. Please refresh and try again.']);
  exit;
}

if (!rate_limit('like_ip', 120, 60)
    || !rate_limit_subject('like_identity', like_identity(), 60, 60)) {
  security_log('rate_limit', ['bucket' => 'like']);
  http_response_code(429);
  echo json_encode(['ok' => false, 'error' => 'Too many requests. Please wait a moment.']);
  exit;
}

if ($method === 'GET') {
  $r = toggle_like($pdo, 'status');
  echo json_encode($r);
  exit;
}

// POST: read the action (like|unlike|toggle), default toggle
$action = 'toggle';
$raw = request_body_raw(4096);
if ($raw === null) {
  http_response_code(413);
  echo json_encode(['ok' => false, 'error' => 'Request body too large.']);
  exit;
}
if ($raw !== '') {
  $j = json_decode($raw, true);
  if (is_array($j) && is_string($j['action'] ?? null) && in_array($j['action'], ['like', 'unlike', 'toggle'], true)) {
    $action = $j['action'];
  }
}
$postAction = post_string('action');
if ($postAction !== null && in_array($postAction, ['like', 'unlike', 'toggle'], true)) {
  $action = $postAction;
}

echo json_encode(toggle_like($pdo, $action));
