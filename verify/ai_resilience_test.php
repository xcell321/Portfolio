<?php
// CLI tests for lib/ai.php: retry, model/provider fallback, timeout budgets, safe failure logging.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require __DIR__ . '/../lib/env.php';
require __DIR__ . '/../lib/tokens.php';
require __DIR__ . '/../lib/database.php';
require __DIR__ . '/../lib/security.php';
require __DIR__ . '/../lib/ai.php';

$pass = 0;
$fail = 0;
function t(string $name, bool $cond): void {
  global $pass, $fail;
  if ($cond) { $pass++; echo "PASS  $name\n"; }
  else { $fail++; echo "FAIL  $name\n"; }
}

function set_test_env(string $k, string $v): void {
  putenv($k . '=' . $v);
  $_ENV[$k] = $v;
  $_SERVER[$k] = $v;
}

// 1. Model list parsing & deduplication
t('split_model_list_dedupes', ai_split_model_list('models/gemini-2.5-flash, gemini-2.0-flash, gemini-2.5-flash, ') === ['gemini-2.5-flash', 'gemini-2.0-flash']);

// 2. Safe log sanitization
$dirty = "Error Bearer gsk_secret1234567890 AIzaSyDummyKey1234567890 sk-abc1234567890123 https://x.test?key=mysecret\n\t\x07";
$clean = ai_sanitize_log_text($dirty, ['custom-secret-xyz']);
t('sanitize_redacts_bearer', !str_contains($clean, 'gsk_secret1234567890') && str_contains($clean, 'Bearer [REDACTED]'));
t('sanitize_redacts_google_key', !str_contains($clean, 'AIzaSyDummyKey1234567890') && str_contains($clean, '[REDACTED_KEY]'));
t('sanitize_redacts_sk_key', !str_contains($clean, 'sk-abc1234567890123'));
t('sanitize_redacts_query_key', !str_contains($clean, 'mysecret') && str_contains($clean, '?key=[REDACTED]'));
t('sanitize_strips_control_chars', !preg_match('/[\x00-\x1F\x7F]/', $clean));
t('sanitize_redacts_explicit_secret', ai_sanitize_log_text('bad custom-secret-xyz here', ['custom-secret-xyz']) === 'bad [REDACTED] here');

// 3. Error message extraction
t('extract_groq_error', ai_extract_error_message('{"error":{"message":"Rate limit reached","type":"tokens"}}') === 'Rate limit reached');
t('extract_gemini_array_error', ai_extract_error_message('[{"error":{"code":429,"message":"Quota exceeded"}}]') === 'Quota exceeded');
t('extract_plain_error', ai_extract_error_message('Bad Gateway') === 'Bad Gateway');

// 4. Failure classification
$cMid = ai_classify_failure(['http_code' => 200, 'curl_errno' => 56, 'saw_text' => true]);
t('classify_midstream_no_retry', !$cMid['retryable'] && $cMid['reason'] === 'midstream_interrupted');

$cAuth = ai_classify_failure(['http_code' => 401, 'curl_errno' => 0, 'upstream_error' => 'Invalid API key', 'saw_text' => false]);
t('classify_auth_skips_provider', $cAuth['retryable'] && $cAuth['skip_provider'] && !$cAuth['retry_same'] && $cAuth['reason'] === 'auth_error');

$c429 = ai_classify_failure(['http_code' => 429, 'curl_errno' => 0, 'upstream_error' => 'Rate limit', 'saw_text' => false]);
t('classify_429_fallbacks_model', $c429['retryable'] && !$c429['retry_same'] && !$c429['skip_provider'] && $c429['reason'] === 'rate_limited');

$cModel = ai_classify_failure(['http_code' => 400, 'curl_errno' => 0, 'upstream_error' => 'Model decommissioned', 'saw_text' => false]);
t('classify_decommissioned_model', $cModel['retryable'] && !$cModel['retry_same'] && $cModel['reason'] === 'model_unavailable');

$cTimeout = ai_classify_failure(['http_code' => 0, 'curl_errno' => 28, 'curl_error' => 'Operation timed out', 'saw_text' => false]);
t('classify_timeout_retries_same', $cTimeout['retryable'] && $cTimeout['retry_same'] && $cTimeout['reason'] === 'timeout');

$cEmpty = ai_classify_failure(['http_code' => 200, 'curl_errno' => 0, 'saw_text' => false, 'stream_error' => false]);
t('classify_empty_fallbacks', $cEmpty['retryable'] && !$cEmpty['retry_same'] && $cEmpty['reason'] === 'empty_response');

// 5. Timeout budget calculation
$now = microtime(true);
$toOk = ai_attempt_timeouts($now + 10.5);
t('timeouts_bounded_by_deadline', is_array($toOk) && $toOk['connect'] === 6 && $toOk['low_speed'] === 10 && $toOk['total'] === 10);
t('timeouts_null_when_exhausted', ai_attempt_timeouts($now + 1.5) === null);

// 6. Request builder
$gReq = ai_build_request('groq', 'gsk_test', 'llama-3.1-8b-instant', 'sys', [['role' => 'user', 'content' => 'hi']]);
t('build_groq_request', is_array($gReq) && str_ends_with($gReq['url'], '/chat/completions') && in_array('Authorization: Bearer gsk_test', $gReq['headers'], true));
$gemReq = ai_build_request('gemini', 'AIzaTest', 'gemini-2.5-flash', 'sys', [['role' => 'user', 'content' => 'hi']]);
t('build_gemini_request', is_array($gemReq) && str_contains($gemReq['url'], '/models/gemini-2.5-flash:streamGenerateContent?alt=sse') && in_array('x-goog-api-key: AIzaTest', $gemReq['headers'], true));

// Helper for isolated temp log file
$tmpLog = sys_get_temp_dir() . '/portfolio_ai_test_' . getmypid() . '.log';
@unlink($tmpLog);

$baseAttempts = [
  ['provider' => 'groq', 'key' => 'gsk_secret_primary_12345', 'model' => 'llama-3.1-8b-instant'],
  ['provider' => 'groq', 'key' => 'gsk_secret_primary_12345', 'model' => 'llama-3.3-70b-versatile'],
  ['provider' => 'gemini', 'key' => 'AIzaSecretFallback12345', 'model' => 'gemini-2.5-flash'],
];

// 7a. Timeout on attempt 1 -> retries same model -> succeeds on attempt 2
$calls = [];
$keepAlives = 0;
$streamed = '';
$r1 = ai_stream_chat(
  $baseAttempts,
  'sys',
  [['role' => 'user', 'content' => 'hello']],
  function (string $t) use (&$streamed) { $streamed .= $t; },
  function () use (&$keepAlives) { $keepAlives++; },
  function (string $prov, string $model) use (&$calls) {
    $calls[] = $prov . '/' . $model;
    if (count($calls) === 1) {
      return ['ok' => false, 'http_code' => 0, 'curl_errno' => 28, 'curl_error' => 'Operation timed out', 'saw_text' => false, 'stream_error' => false, 'upstream_error' => ''];
    }
    return ['ok' => true, 'http_code' => 200, 'curl_errno' => 0, 'curl_error' => '', 'saw_text' => true, 'stream_error' => false, 'upstream_error' => ''];
  },
  ['backoff_ms' => 0, 'log_file' => $tmpLog]
);
t('retry_same_model_on_timeout', $r1['ok'] && $r1['attempts'] === 2 && $calls === ['groq/llama-3.1-8b-instant', 'groq/llama-3.1-8b-instant'] && $keepAlives === 1);

// 7b. 429 on primary model -> falls back to secondary model immediately
$calls = [];
$r2 = ai_stream_chat(
  $baseAttempts,
  'sys',
  [['role' => 'user', 'content' => 'hello']],
  function (string $t) {},
  null,
  function (string $prov, string $model) use (&$calls) {
    $calls[] = $prov . '/' . $model;
    if (count($calls) === 1) {
      return ['ok' => true, 'http_code' => 429, 'curl_errno' => 0, 'curl_error' => '', 'saw_text' => false, 'stream_error' => false, 'upstream_error' => 'Rate limit exceeded'];
    }
    return ['ok' => true, 'http_code' => 200, 'curl_errno' => 0, 'curl_error' => '', 'saw_text' => true, 'stream_error' => false, 'upstream_error' => ''];
  },
  ['backoff_ms' => 0, 'log_file' => $tmpLog]
);
t('fallback_model_on_429', $r2['ok'] && $r2['model'] === 'llama-3.3-70b-versatile' && $calls === ['groq/llama-3.1-8b-instant', 'groq/llama-3.3-70b-versatile']);

// 7c. 401 on primary provider -> skips remaining groq models -> falls back to gemini
$calls = [];
$r3 = ai_stream_chat(
  $baseAttempts,
  'sys',
  [['role' => 'user', 'content' => 'hello']],
  function (string $t) {},
  null,
  function (string $prov, string $model) use (&$calls) {
    $calls[] = $prov . '/' . $model;
    if ($prov === 'groq') {
      return ['ok' => true, 'http_code' => 401, 'curl_errno' => 0, 'curl_error' => '', 'saw_text' => false, 'stream_error' => false, 'upstream_error' => 'Invalid API key gsk_secret_primary_12345'];
    }
    return ['ok' => true, 'http_code' => 200, 'curl_errno' => 0, 'curl_error' => '', 'saw_text' => true, 'stream_error' => false, 'upstream_error' => ''];
  },
  ['backoff_ms' => 0, 'log_file' => $tmpLog]
);
t('fallback_provider_on_401_skips_same_provider', $r3['ok'] && $r3['provider'] === 'gemini' && $calls === ['groq/llama-3.1-8b-instant', 'gemini/gemini-2.5-flash']);

// 7d. 200 empty response -> falls back to next model
$calls = [];
$r4 = ai_stream_chat(
  $baseAttempts,
  'sys',
  [['role' => 'user', 'content' => 'hello']],
  function (string $t) {},
  null,
  function (string $prov, string $model) use (&$calls) {
    $calls[] = $prov . '/' . $model;
    if (count($calls) === 1) {
      return ['ok' => true, 'http_code' => 200, 'curl_errno' => 0, 'curl_error' => '', 'saw_text' => false, 'stream_error' => false, 'upstream_error' => ''];
    }
    return ['ok' => true, 'http_code' => 200, 'curl_errno' => 0, 'curl_error' => '', 'saw_text' => true, 'stream_error' => false, 'upstream_error' => ''];
  },
  ['backoff_ms' => 0, 'log_file' => $tmpLog]
);
t('fallback_on_empty_response', $r4['ok'] && $calls === ['groq/llama-3.1-8b-instant', 'groq/llama-3.3-70b-versatile']);

// 7e. Midstream interruption -> does NOT retry
$calls = [];
$r5 = ai_stream_chat(
  $baseAttempts,
  'sys',
  [['role' => 'user', 'content' => 'hello']],
  function (string $t) {},
  null,
  function (string $prov, string $model) use (&$calls) {
    $calls[] = $prov . '/' . $model;
    return ['ok' => false, 'http_code' => 200, 'curl_errno' => 56, 'curl_error' => 'Recv failure', 'saw_text' => true, 'stream_error' => false, 'upstream_error' => ''];
  },
  ['backoff_ms' => 0, 'log_file' => $tmpLog]
);
t('midstream_failure_never_retries', !$r5['ok'] && count($calls) === 1 && str_contains($r5['error'], 'interrupted'));

// 7f. All attempts fail -> logs redacted JSON lines without leaking API keys
$logRaw = (string)@file_get_contents($tmpLog);
$lines = array_filter(explode("\n", trim($logRaw)));
$decodedOk = count($lines) > 0;
foreach ($lines as $ln) {
  $j = json_decode($ln, true);
  if (!is_array($j) || !isset($j['ts'], $j['provider'], $j['model'], $j['reason'])) { $decodedOk = false; break; }
}
t('failure_log_is_valid_jsonl', $decodedOk);
t('failure_log_never_leaks_keys', !str_contains($logRaw, 'gsk_secret_primary_12345') && !str_contains($logRaw, 'AIzaSecretFallback12345'));
@unlink($tmpLog);
@unlink(dirname($tmpLog) . '/.ai_errors.lock');

// 8. Provider order & attempt planning
set_test_env('AI_PROVIDER', 'gemini');
set_test_env('GEMINI_API_KEY', 'AIzaDummyTestKey');
set_test_env('GEMINI_MODEL', 'gemini-2.5-flash');
set_test_env('GEMINI_FALLBACK_MODELS', 'gemini-2.0-flash');
set_test_env('GROQ_API_KEY', 'gsk_dummy_test_key');
set_test_env('GROQ_MODEL', 'llama-3.1-8b-instant');
set_test_env('GROQ_FALLBACK_MODELS', 'llama-3.3-70b-versatile');

$order = ai_provider_order();
$planned = ai_build_attempts(null, 5);
t('provider_order_respects_primary_and_includes_secondary', $order === ['gemini', 'groq']);
t('build_attempts_orders_primary_then_fallback_provider', count($planned) === 4
  && $planned[0]['provider'] === 'gemini' && $planned[0]['model'] === 'gemini-2.5-flash'
  && $planned[1]['provider'] === 'gemini' && $planned[1]['model'] === 'gemini-2.0-flash'
  && $planned[2]['provider'] === 'groq' && $planned[2]['model'] === 'llama-3.1-8b-instant'
  && $planned[3]['provider'] === 'groq' && $planned[3]['model'] === 'llama-3.3-70b-versatile');

echo "\n$pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
