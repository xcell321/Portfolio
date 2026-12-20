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
    if (is_int($t) && $t <= $now && $t > $now - $window) $hits[] = $t;
  }
  $ok = count($hits) < $max;
  if ($ok) {
    $hits[] = $now;
    $encoded = json_encode(['hits' => $hits]);
    $written = false;
    if (is_string($encoded) && @ftruncate($fh, 0) && rewind($fh)) {
      $n = @fwrite($fh, $encoded);
      $written = is_int($n) && $n === strlen($encoded);
    }
    @fflush($fh);
    @flock($fh, LOCK_UN);
    fclose($fh);
    if (!$written) {
      security_log('storage_error', ['area' => 'rate_limit_write']);
      @error_log('[portfolio] rate limit state could not be saved');
      return false;
    }
    return true;
  }
  @flock($fh, LOCK_UN);
  fclose($fh);
  return false;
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
 * Resolve the client IP, honoring X-Forwarded-For / CF-Connecting-IP only when
 * REMOTE_ADDR is in TRUSTED_PROXIES (never trust spoofed headers directly).
 */
function client_ip(): string {
  $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
  $trusted = function_exists('is_trusted_proxy') && is_trusted_proxy();
  if ($trusted) {
    $cf = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
    if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP)) return $cf;
    $xff = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
    if ($xff !== '') {
      foreach (explode(',', $xff) as $part) {
        $ip = trim($part);
        if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
      }
    }
  }
  return ($remote !== '' && filter_var($remote, FILTER_VALIDATE_IP)) ? $remote : 'unknown';
}

/**
 * File-based rate limit. Returns true while under $max hits per $window seconds.
 * Keyed by bucket + client IP.
 */
function rate_limit(string $bucket, int $max, int $window): bool {
  return rate_limit_subject($bucket, client_ip(), $max, $window);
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

/** Serialize security-log rotation/append/retention on one lock file. */
function security_log_lock() {
  $dir = portfolio_private_dir('logs');
  if ($dir === null) return null;
  $lockFile = $dir . '/.security.lock';
  $h = @fopen($lockFile, 'c');
  if (!$h) return null;
  @chmod($lockFile, 0600);
  if (!@flock($h, LOCK_EX)) { fclose($h); return null; }
  return $h;
}

function security_log_unlock($h): void {
  if (is_resource($h)) { @flock($h, LOCK_UN); fclose($h); }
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
  $lock = security_log_lock();
  try {
    if (is_file($file) && (int)@filesize($file) > 1048576) {
      @unlink($file . '.1');
      @rename($file, $file . '.1');
      @chmod($file . '.1', 0600);
    }
    $line = json_encode([
      'ts'    => date('c'),
      'event' => $event,
      'ip'    => (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'),
      'ctx'   => $ctx,
    ], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if (!is_string($line)) {
      @error_log('[portfolio] security log encode failed for event ' . $event);
      return;
    }
    $fh = @fopen($file, 'ab');
    if (!$fh) {
      @error_log('[portfolio] security log write failed for event ' . $event);
      return;
    }
    @chmod($file, 0600);
    @flock($fh, LOCK_EX);
    $n = @fwrite($fh, $line . "\n");
    @fflush($fh);
    @flock($fh, LOCK_UN);
    fclose($fh);
    if ($n === false || $n !== strlen($line . "\n")) {
      @error_log('[portfolio] security log write failed for event ' . $event);
    }
  } finally {
    security_log_unlock($lock);
  }
}

/** Append a security event for roughly one in $every hits (flood-resistant logging). */
function security_log_sampled(string $event, array $ctx = [], int $every = 20): void {
  if ($every <= 1) { security_log($event, $ctx); return; }
  try { $hit = random_int(1, $every) === 1; } catch (Throwable $ex) { $hit = (time() % $every) === 0; }
  if ($hit) security_log($event, $ctx);
}

/** Delete stale per-subject rate files from the private rate directory. */
function security_prune_rate_files(int $maxAge = 86400): int {
  $dir = portfolio_private_dir('rate');
  if ($dir === null) return 0;
  $cutoff = time() - max(0, $maxAge);
  $removed = 0;
  foreach ((array)@scandir($dir) as $entry) {
    if (!is_string($entry) || $entry === '.' || $entry === '..' || !str_ends_with($entry, '.json')) continue;
    $path = $dir . DIRECTORY_SEPARATOR . $entry;
    if (!is_file($path)) continue;
    $mtime = @filemtime($path);
    if ($mtime !== false && $mtime < $cutoff && @unlink($path)) $removed++;
  }
  return $removed;
}

/** True on a non-local deployment (APP_ENV=production wins over host detection). */
function app_is_production(): bool {
  return env_is_production();
}

/** Server-side secret for signing cookies: APP_SECRET; production requires >=32 chars. */
function app_secret(): string {
  static $s = null;
  if ($s !== null) return $s;
  $env = trim((string)env_get('APP_SECRET', ''));
  if ($env !== '') {
    if (strlen($env) >= 32) return $s = $env;
    security_log('config_error', ['invalid' => 'APP_SECRET']);
    @error_log('[portfolio] APP_SECRET must be at least 32 characters');
    if (app_is_production()) return $s = '';
  }
  if (app_is_production()) {
    security_log('config_error', ['missing' => 'APP_SECRET']);
    @error_log('[portfolio] APP_SECRET is required in production');
    return $s = '';
  }
  $dir = portfolio_private_dir('secrets');
  if ($dir === null) return $s = '';
  $file = $dir . '/app_secret';
  $lockFile = $dir . '/.app_secret.lock';
  $lock = @fopen($lockFile, 'c');
  if (!$lock) return $s = '';
  @chmod($lockFile, 0600);
  if (!@flock($lock, LOCK_EX)) { fclose($lock); return $s = ''; }
  try {
    if (is_file($file)) {
      // On Windows / builds without posix_geteuid(), POSIX owner/mode bits are unavailable.
      $trusted = true;
      if (function_exists('posix_geteuid')) {
        $owner = @fileowner($file);
        $perms = @fileperms($file);
        $trusted = $owner !== false && $perms !== false && $owner === posix_geteuid() && ($perms & 0077) === 0;
      }
      if ($trusted) {
        $v = trim((string)@file_get_contents($file));
        if (strlen($v) >= 32) return $s = $v;
      }
    }
    $v = bin2hex(random_bytes(32));
    if (@file_put_contents($file, $v, LOCK_EX) === false) return $s = '';
    @chmod($file, 0600);
    return $s = $v;
  } finally {
    @flock($lock, LOCK_UN);
    fclose($lock);
  }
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
