<?php
// Rate limiting, security log, signing. No DB, no HTML.

require_once __DIR__ . '/env.php';

/**
 * Shared sliding-window counter for one file. Returns true while under
 * $max hits per $window seconds; guarded with flock for concurrent requests.
 * Storage failure fails closed so limits cannot be bypassed.
 */
function _rate_hit(string $file, int $max, int $window): bool {
  $fh = @fopen($file, 'c+');
  if (!$fh) {
    security_log('storage_error', ['area' => 'rate_limit']);
    @error_log('[portfolio] rate limit storage is not writable');
    return false;
  }
  if (!@flock($fh, LOCK_EX)) {
    fclose($fh);
    security_log('storage_error', ['area' => 'rate_limit_lock']);
    @error_log('[portfolio] rate limit lock failed');
    return false;
  }
  $raw = stream_get_contents($fh);
  $j = json_decode(is_string($raw) ? $raw : '', true);
  $now = time();
  $hits = [];
  foreach ((array)($j['hits'] ?? []) as $t) {
    if (is_int($t) && $t > $now - $window) $hits[] = $t;
  }
  $ok = count($hits) < $max;
  if ($ok) $hits[] = $now;
  $encoded = json_encode(['hits' => $hits]);
  $written = @ftruncate($fh, 0) && rewind($fh) && $encoded !== false && @fwrite($fh, $encoded) !== false;
  @fflush($fh);
  @flock($fh, LOCK_UN);
  fclose($fh);
  if (!$written) {
    security_log('storage_error', ['area' => 'rate_limit_write']);
    @error_log('[portfolio] rate limit state could not be saved');
    return false;
  }
  return $ok;
}

/**
 * File-based rate limit keyed by bucket + arbitrary subject (IP, signed identity, ...).
 * Returns true while under $max hits per $window seconds.
 */
function rate_limit_subject(string $bucket, string $subject, int $max, int $window): bool {
  $dir = portfolio_private_dir('rate');
  if ($dir === null) {
    security_log('storage_error', ['area' => 'rate_limit_dir']);
    @error_log('[portfolio] rate limit directory unavailable');
    return false;
  }
  $file = $dir . '/' . preg_replace('/[^a-z0-9_]/i', '', $bucket) . '_'
        . hash('sha256', $subject) . '.json';
  return _rate_hit($file, $max, $window);
}

/**
 * File-based rate limit. Returns true while under $max hits per $window seconds.
 * Keyed by bucket + client IP.
 */
function rate_limit(string $bucket, int $max, int $window): bool {
  return rate_limit_subject($bucket, (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), $max, $window);
}

/**
 * Global (not per-IP) cap for a shared budget, e.g. a paid AI API.
 * Stops one client from draining the whole allowance.
 */
function global_rate_limit(string $bucket, int $max, int $window): bool {
  $dir = portfolio_private_dir('rate');
  if ($dir === null) {
    security_log('storage_error', ['area' => 'rate_limit_dir']);
    @error_log('[portfolio] rate limit directory unavailable');
    return false;
  }
  $file = $dir . '/global_' . preg_replace('/[^a-z0-9_]/i', '', $bucket) . '.json';
  return _rate_hit($file, $max, $window);
}

/**
 * Append a security event (timestamp + IP, never secrets) to a private log file.
 */
function security_log(string $event, array $ctx = []): void {
  $dir = portfolio_private_dir('logs');
  if ($dir === null) {
    @error_log('[portfolio] security log storage unavailable for event ' . $event);
    return;
  }
  $file = $dir . '/security.log';
  if (!is_file($file)) { @touch($file); @chmod($file, 0600); }
  $line = json_encode([
    'ts'    => date('c'),
    'event' => $event,
    'ip'    => (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'),
    'ctx'   => $ctx,
  ], JSON_UNESCAPED_SLASHES);
  if (@error_log($line . "\n", 3, $file) === false) {
    @error_log('[portfolio] security log write failed for event ' . $event);
  }
}

/** True on a non-local deployment (APP_ENV=production wins over host detection). */
function app_is_production(): bool {
  $env = strtolower(trim((string)env_get('APP_ENV', '')));
  if ($env !== '') return $env === 'production';
  $host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
  $host = preg_replace('/:\d+$/', '', $host);
  return $host !== '' && !in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1'], true);
}

/** Server-side secret for signing cookies: APP_SECRET; production requires it. */
function app_secret(): string {
  static $s = null;
  if ($s !== null) return $s;
  $env = trim((string)env_get('APP_SECRET', ''));
  if ($env !== '') return $s = $env;
  if (app_is_production()) {
    security_log('config_error', ['missing' => 'APP_SECRET']);
    @error_log('[portfolio] APP_SECRET is required in production');
    return $s = '';
  }
  $dir = portfolio_private_dir('secrets');
  if ($dir === null) return $s = '';
  $file = $dir . '/app_secret';
  if (is_file($file)) {
    $v = trim((string)@file_get_contents($file));
    if (strlen($v) >= 32) return $s = $v;
  }
  $v = bin2hex(random_bytes(32));
  if (@file_put_contents($file, $v, LOCK_EX) === false) return $s = '';
  @chmod($file, 0600);
  return $s = $v;
}

/** Sign a value as "value.hmac". */
function sign_value(string $value): string {
  $secret = app_secret();
  if ($secret === '') return '';
  return $value . '.' . hash_hmac('sha256', $value, $secret);
}

/** Verify a signed value; returns the value, or null when missing/tampered. */
function verify_signed(string $signed): ?string {
  $secret = app_secret();
  if ($secret === '') return null;
  $pos = strrpos($signed, '.');
  if ($pos === false) return null;
  $value = substr($signed, 0, $pos);
  $mac   = substr($signed, $pos + 1);
  if ($value === '' || $mac === '') return null;
  return hash_equals(hash_hmac('sha256', $value, $secret), $mac) ? $value : null;
}
