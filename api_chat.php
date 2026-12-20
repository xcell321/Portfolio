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
$history = [];
foreach ($msgs as $m) {
  if (!is_array($m)) continue;
  $roleRaw = strtolower(trim((string)($m['role'] ?? 'user')));
  if ($roleRaw === 'system') continue;
  $role = in_array($roleRaw, ['assistant', 'model', 'ai'], true) ? 'assistant' : 'user';
  $content = $m['content'] ?? null;
  if (!is_string($content)) continue;
  $text = trim($content);
  if ($text === '') continue;
  if (mb_strlen($text, 'UTF-8') > 4000) $text = mb_substr($text, 0, 4000, 'UTF-8');
  $history[] = ['role' => $role, 'content' => $text];
}
if (count($history) > 20) $history = array_slice($history, -20);
$lastUser = '';
for ($i = count($history) - 1; $i >= 0; $i--) {
  if ($history[$i]['role'] === 'user') { $lastUser = $history[$i]['content']; break; }
}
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

$provider = ai_provider();
$key = ai_api_key();
if ($key === '') {
  sse_error('The AI assistant is not configured yet.');
  sse_done();
  exit;
}

$context = ai_retrieve_context($lastUser, $key);
$system  = ai_system_prompt($context);

if ($provider === 'groq') {
  $model = ai_groq_model($key);
  $url   = ai_groq_base() . '/chat/completions';
  $chatMessages = [['role' => 'system', 'content' => $system]];
  foreach ($history as $h) {
    $chatMessages[] = ['role' => $h['role'], 'content' => $h['content']];
  }
  $body  = json_encode([
    'model'       => $model,
    'messages'    => $chatMessages,
    'temperature' => 0.4,
    'max_tokens'  => 2048,
    'stream'      => true,
  ], JSON_INVALID_UTF8_SUBSTITUTE);
  if (!is_string($body)) {
    sse_error('The AI assistant is unavailable right now.');
    sse_done();
    exit;
  }
  $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $key];
} else {
  $contents = array_map(
    fn(array $h) => ['role' => $h['role'] === 'assistant' ? 'model' : 'user', 'parts' => [['text' => $h['content']]]],
    $history
  );
  $base  = rtrim((string)env_get('GEMINI_API_BASE', 'https://generativelanguage.googleapis.com/v1beta'), '/');
  $model = ai_model($key);
  $url   = $base . '/models/' . $model . ':streamGenerateContent?alt=sse';
  $body  = json_encode([
    'systemInstruction' => ['parts' => [['text' => $system]]],
    'contents'          => $contents,
    'generationConfig'  => ['temperature' => 0.4, 'maxOutputTokens' => 2048],
  ], JSON_INVALID_UTF8_SUBSTITUTE);
  if (!is_string($body)) {
    sse_error('The AI assistant is unavailable right now.');
    sse_done();
    exit;
  }
  $headers = ['Content-Type: application/json', 'x-goog-api-key: ' . $key];
}

$buf = ''; $sawText = false; $errored = false;
$ch = function_exists('curl_init') ? curl_init($url) : false;
if ($ch === false) {
  sse_error('The AI assistant is unavailable right now.');
  sse_done();
  exit;
}
curl_setopt_array($ch, [
  CURLOPT_POST           => true,
  CURLOPT_HTTPHEADER     => $headers,
  CURLOPT_POSTFIELDS     => $body,
  CURLOPT_TIMEOUT        => 90,
  CURLOPT_CONNECTTIMEOUT => 15,
  CURLOPT_LOW_SPEED_LIMIT => 1,
  CURLOPT_LOW_SPEED_TIME  => 30,
  CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$buf, &$sawText, &$errored, $provider) {
    if (connection_aborted()) return -1;
    $buf .= $chunk;
    while (($pos = strpos($buf, "\n")) !== false) {
      if (connection_aborted()) return -1;
      $line = trim(substr($buf, 0, $pos));
      $buf  = substr($buf, $pos + 1);
      if ($line === '' || strncmp($line, 'data:', 5) !== 0) continue;
      $data = trim(substr($line, 5));
      if ($data === '' || $data === '[DONE]') continue;
      $j = json_decode($data, true);
      if (!is_array($j)) continue;
      if (isset($j['error'])) {
        $em = is_array($j['error']) ? (string)($j['error']['message'] ?? '') : (string)$j['error'];
        sse_error(ai_map_error(0, $em));
        $errored = true;
        return -1;
      }
      $t = '';
      if ($provider === 'groq') {
        $t = (string)($j['choices'][0]['delta']['content'] ?? '');
      } else {
        $parts = $j['candidates'][0]['content']['parts'] ?? [];
        if (is_array($parts)) {
          foreach ($parts as $part) {
            if (is_array($part) && isset($part['text']) && is_string($part['text'])) $t .= $part['text'];
          }
        }
      }
      if ($t !== '') { $sawText = true; sse_text($t); }
    }
    return strlen($chunk);
  },
]);
$ok   = curl_exec($ch);
$code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
$cerr = curl_error($ch);
curl_close($ch);

if (!$errored && !$sawText) {
  if ($ok === false) {
    sse_error('The AI assistant is unavailable right now.');
  } elseif ($code >= 400) {
    sse_error(ai_map_error($code));
  } elseif ($code >= 300) {
    sse_error(ai_map_error($code));
  } else {
    sse_error('The AI assistant returned an empty response.');
  }
}
sse_done();
