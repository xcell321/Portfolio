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
  security_log('csrf_fail', ['api' => 'chat']);
  http_response_code(403);
  header('Content-Type: application/json');
  echo json_encode(['error' => 'Forbidden']);
  exit;
}
if (!rate_limit('ai_chat', 30, 600) || !rate_limit('ai_chat_burst', 3, 10)
    || !rate_limit('ai_chat_day', 100, 86400) || !global_rate_limit('ai_global_day', 1000, 86400)) {
  security_log('rate_limit', ['bucket' => 'ai_chat']);
  http_response_code(429);
  header('Content-Type: application/json');
  echo json_encode(['error' => 'Too many requests. Please wait a moment and try again.']);
  exit;
}

$rawBody = request_body_raw(262144);
if ($rawBody === null) {
  http_response_code(413);
  header('Content-Type: application/json');
  echo json_encode(['error' => 'Request body too large.']);
  exit;
}

header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-transform');
header('X-Accel-Buffering: no');
while (ob_get_level() > 0) { ob_end_flush(); }
@ini_set('zlib.output_compression', '0');
ob_implicit_flush(true);

function sse_data($payload): void {
  echo 'data: ' . (is_string($payload) ? $payload : json_encode($payload)) . "\n\n";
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

$in    = json_decode($rawBody, true);
$msgs  = (is_array($in) && is_array($in['messages'] ?? null)) ? $in['messages'] : [];

$turns = [];
foreach ($msgs as $m) {
  if (!is_array($m)) continue;
  $content = $m['content'] ?? null;
  if (!is_string($content)) continue;
  $text = trim($content);
  if ($text === '') continue;
  if (strlen($text) > 4000) $text = substr($text, 0, 4000);
  // Never trust a client-supplied role: every turn is visitor input.
  $turns[] = $text;
}
if (count($turns) > 20) $turns = array_slice($turns, -20);
if (!$turns) {
  sse_error('Please type a message first.');
  sse_done();
  exit;
}

$context = ai_retrieve_context($turns[count($turns) - 1], $key);
$system  = ai_system_prompt($context);

if ($provider === 'groq') {
  $model = ai_groq_model($key);
  $url   = ai_groq_base() . '/chat/completions';
  $body  = json_encode([
    'model'       => $model,
    'messages'    => array_merge(
      [['role' => 'system', 'content' => $system]],
      array_map(fn(string $t) => ['role' => 'user', 'content' => $t], $turns)
    ),
    'temperature' => 0.4,
    'max_tokens'  => 2048,
    'stream'      => true,
  ]);
  $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $key];
} else {
  $contents = array_map(fn(string $t) => ['role' => 'user', 'parts' => [['text' => $t]]], $turns);
  $base  = rtrim((string)env_get('GEMINI_API_BASE', 'https://generativelanguage.googleapis.com/v1beta'), '/');
  $model = ai_model($key);
  $url   = $base . '/models/' . $model . ':streamGenerateContent?alt=sse';
  $body  = json_encode([
    'systemInstruction' => ['parts' => [['text' => $system]]],
    'contents'          => $contents,
    'generationConfig'  => ['temperature' => 0.4, 'maxOutputTokens' => 2048],
  ]);
  $headers = ['Content-Type: application/json', 'x-goog-api-key: ' . $key];
}

$buf = ''; $sawText = false; $errored = false;
$ch = curl_init($url);
curl_setopt_array($ch, [
  CURLOPT_POST           => true,
  CURLOPT_HTTPHEADER     => $headers,
  CURLOPT_POSTFIELDS     => $body,
  CURLOPT_TIMEOUT        => 90,
  CURLOPT_CONNECTTIMEOUT => 15,
  CURLOPT_LOW_SPEED_LIMIT => 1,
  CURLOPT_LOW_SPEED_TIME  => 30,
  CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$buf, &$sawText, &$errored, $provider) {
    $buf .= $chunk;
    while (($pos = strpos($buf, "\n")) !== false) {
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
      $t = $provider === 'groq'
        ? ($j['choices'][0]['delta']['content'] ?? '')
        : ($j['candidates'][0]['content']['parts'][0]['text'] ?? '');
      if ($t !== '') { $sawText = true; sse_text((string)$t); }
    }
    return strlen($chunk);
  },
]);
$ok   = curl_exec($ch);
$code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
$cerr = curl_error($ch);
curl_close($ch);

if (!$errored) {
  if ($ok === false && $cerr !== '') {
    sse_error('The AI assistant is unavailable right now.');
  } elseif (!$sawText && $code >= 400) {
    sse_error(ai_map_error($code));
  } elseif (!$sawText && $code >= 200 && $code < 300) {
    sse_error('The AI assistant returned an empty response.');
  }
}
sse_done();
