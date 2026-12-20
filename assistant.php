<?php
// AI chat endpoint — Groq (OpenAI-compatible) or Google Gemini streaming (SSE). Key is read from .env.

require __DIR__ . '/lib/env.php';
require __DIR__ . '/lib/helpers.php';
require __DIR__ . '/lib/database.php';
require __DIR__ . '/lib/ai.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'POST') {
  http_response_code(405);
  header('Content-Type: application/json');
  echo json_encode(['error' => 'Method not allowed']);
  exit;
}
if (!same_origin_post()) {
  security_log_sampled('csrf_fail', ['api' => 'chat']);
  http_response_code(403);
  header('Content-Type: application/json');
  echo json_encode(['error' => 'Forbidden']);
  exit;
}
$rawBody = request_body_raw(262144);
if ($rawBody === null) {
  http_response_code(413);
  header('Content-Type: application/json');
  echo json_encode(['error' => 'Request body too large.']);
  exit;
}

$in    = json_decode($rawBody, true);
$msgs  = (is_array($in) && is_array($in['messages'] ?? null)) ? $in['messages'] : [];
$history = ai_sanitize_client_messages($msgs);
$lastUser = $history ? $history[count($history) - 1]['content'] : '';
if ($lastUser === '') {
  http_response_code(400);
  header('Content-Type: application/json');
  echo json_encode(['error' => 'Please type a message first.']);
  exit;
}

// Reject bad input before consuming quota; hit the narrowest bucket first.
if (!rate_limit('ai_chat_burst', 3, 10) || !rate_limit('ai_chat', 30, 600)
    || !rate_limit('ai_chat_day', 100, 86400) || !global_rate_limit('ai_global_day', 1000, 86400)) {
  security_log('rate_limit', ['bucket' => 'ai_chat']);
  http_response_code(429);
  header('Content-Type: application/json');
  echo json_encode(['error' => 'Too many requests. Please wait a moment and try again.']);
  exit;
}

header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-transform');
header('X-Accel-Buffering: no');
while (ob_get_level() > 0) { ob_end_flush(); }
@ini_set('zlib.output_compression', '0');
ob_implicit_flush(true);

function sse_data($payload): void {
  if (is_string($payload)) $out = $payload;
  else {
    $out = json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
    if (!is_string($out)) $out = '{"error":"The AI assistant is unavailable right now."}';
  }
  echo 'data: ' . $out . "\n\n";
  @flush();
}
function sse_text(string $t): void { sse_data(['t' => $t]); }
function sse_error(string $m): void { sse_data(['error' => $m]); }
function sse_done(): void { echo "data: [DONE]\n\n"; @flush(); }

if (function_exists('set_time_limit')) @set_time_limit(60);

$attempts = ai_build_attempts();
if (!$attempts) {
  ai_log_failure(['reason' => 'no_api_key']);
  sse_error('The AI assistant is not configured yet.');
  sse_done();
  exit;
}

$embedKey = ai_provider_key('gemini');
if ($embedKey === '') $embedKey = (string)$attempts[0]['key'];
$context = ai_retrieve_context($lastUser, $embedKey);
$system  = ai_system_prompt($context);

$result = ai_stream_chat(
  $attempts,
  $system,
  $history,
  'sse_text',
  static function (): void {
    echo ": \n\n";
    @flush();
  }
);

if (!$result['ok'] && $result['error'] !== '' && !connection_aborted()) {
  sse_error($result['error']);
}
sse_done();
