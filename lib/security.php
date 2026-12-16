<?php
// Rate limiting, security log, signing. No DB, no HTML.

/**
 * Shared sliding-window counter for one file. Returns true while under
 * $max hits per $window seconds; guarded with flock for concurrent requests.
 */
function _rate_hit(string $file, int $max, int $window): bool {
  $fh = @fopen($file, 'c+');
  if (!$fh) return true;
  @flock($fh, LOCK_EX);
  $j = json_decode((string)stream_get_contents($fh), true);
  $now = time();
  $hits = [];
  foreach ((array)($j['hits'] ?? []) as $t) {
    if (is_int($t) && $t > $now - $window) $hits[] = $t;
  }
  $ok = count($hits) < $max;
  if ($ok) $hits[] = $now;
  ftruncate($fh, 0);
  rewind($fh);
  fwrite($fh, json_encode(['hits' => $hits]));
  @flock($fh, LOCK_UN);
  fclose($fh);
  return $ok;
}

/**
 * File-based rate limit. Returns true while under $max hits per $window seconds.
 * Keyed by bucket + client IP.
 */
function rate_limit(string $bucket, int $max, int $window): bool {
  $dir = sys_get_temp_dir() . '/portfolio_rate';
  if (!is_dir($dir)) @mkdir($dir, 0700, true);
  $file = $dir . '/' . preg_replace('/[^a-z0-9_]/i', '', $bucket) . '_'
        . hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown')) . '.json';
  return _rate_hit($file, $max, $window);
}

/**
 * Global (not per-IP) cap for a shared budget, e.g. a paid AI API.
 * Stops one client from draining the whole allowance.
 */
function global_rate_limit(string $bucket, int $max, int $window): bool {
  $dir = sys_get_temp_dir() . '/portfolio_rate';
  if (!is_dir($dir)) @mkdir($dir, 0700, true);
  $file = $dir . '/global_' . preg_replace('/[^a-z0-9_]/i', '', $bucket) . '.json';
  return _rate_hit($file, $max, $window);
}

/**
 * Append a security event (timestamp + IP, never secrets) to a private log file.
 */
function security_log(string $event, array $ctx = []): void {
  $dir = sys_get_temp_dir() . '/portfolio_logs';
  if (!is_dir($dir)) @mkdir($dir, 0700, true);
  $file = $dir . '/security.log';
  if (!is_file($file)) { @touch($file); @chmod($file, 0600); }
  $line = json_encode([
    'ts'    => date('c'),
    'event' => $event,
    'ip'    => (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'),
    'ctx'   => $ctx,
  ], JSON_UNESCAPED_SLASHES);
  @error_log($line . "\n", 3, $file);
}

/** Server-side secret for signing cookies: APP_SECRET, else a persisted random key. */
function app_secret(): string {
  static $s = null;
  if ($s !== null) return $s;
  $env = getenv('APP_SECRET');
  if (is_string($env) && $env !== '') return $s = $env;
  $file = sys_get_temp_dir() . '/portfolio_app_secret';
  if (is_file($file)) {
    $v = trim((string)@file_get_contents($file));
    if (strlen($v) >= 32) return $s = $v;
  }
  $v = bin2hex(random_bytes(32));
  @file_put_contents($file, $v, LOCK_EX);
  @chmod($file, 0600);
  return $s = $v;
}

/** Sign a value as "value.hmac". */
function sign_value(string $value): string {
  return $value . '.' . hash_hmac('sha256', $value, app_secret());
}

/** Verify a signed value; returns the value, or null when missing/tampered. */
function verify_signed(string $signed): ?string {
  $pos = strrpos($signed, '.');
  if ($pos === false) return null;
  $value = substr($signed, 0, $pos);
  $mac   = substr($signed, $pos + 1);
  if ($value === '' || $mac === '') return null;
  return hash_equals(hash_hmac('sha256', $value, app_secret()), $mac) ? $value : null;
}
