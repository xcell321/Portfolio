<?php
// Minimal .env loader (no dependencies). Real environment variables win.

function env_load(?string $path = null): void {
  static $done = false;
  if ($done) return;
  $done = true;
  $path = $path ?: dirname(__DIR__) . '/.env';
  if (!is_file($path)) return;
  $raw = @file_get_contents($path);
  if (!is_string($raw) || $raw === '') return;
  if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) $raw = substr($raw, 3);
  $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
  $seen = [];
  foreach ($lines as $line) {
    $line = trim($line);
    if ($line === '' || $line[0] === '#' || $line[0] === ';') continue;
    $line = (string)preg_replace('/^export\s+/i', '', $line);
    $pos = strpos($line, '=');
    if ($pos === false) continue;
    $key = trim(substr($line, 0, $pos));
    if ($key === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) continue;
    if (isset($seen[$key])) continue;
    $seen[$key] = true;
    $val = trim(substr($line, $pos + 1));
    if ($val !== '' && ($val[0] === '"' || $val[0] === "'")) {
      $quote = $val[0];
      $end = -1;
      $len = strlen($val);
      for ($i = 1; $i < $len; $i++) {
        if ($quote === '"' && $val[$i] === '\\' && $i + 1 < $len) { $i++; continue; }
        if ($val[$i] === $quote) { $end = $i; break; }
      }
      if ($end > 0) {
        $val = substr($val, 1, $end - 1);
        if ($quote === '"') {
          $val = str_replace(['\\n', '\\r', '\\t', '\\"', '\\\\'], ["\n", "\r", "\t", '"', '\\'], $val);
        }
      }
    } else {
      $val = trim((string)preg_replace('/\s+[#;].*$/', '', $val));
    }
    $real = getenv($key);
    if (($real !== false && $real !== '') || (isset($_ENV[$key]) && $_ENV[$key] !== '') || (isset($_SERVER[$key]) && $_SERVER[$key] !== '')) continue;
    if (function_exists('putenv')) @putenv($key . '=' . $val);
    $_ENV[$key] = $val;
    $_SERVER[$key] = $val;
  }
}

function env_get(string $key, $default = '') {
  env_load();
  $v = getenv($key);
  if ($v !== false && $v !== '') return $v;
  if (isset($_ENV[$key]) && $_ENV[$key] !== '') return (string)$_ENV[$key];
  if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') return (string)$_SERVER[$key];
  return $default;
}

/**
 * True on a non-local deployment.
 * Known local env names only allow non-prod when not contradicted by a non-local
 * request; unknown/typo APP_ENV values fail closed as production (N11).
 * When APP_ENV is unset, localhost/loopback Host headers also require a loopback
 * REMOTE_ADDR so a spoofed Host: localhost header cannot disable prod mode (M6).
 */
function env_is_production(): bool {
  $env = strtolower(trim((string)env_get('APP_ENV', '')));
  if ($env !== '') {
    if (in_array($env, ['production', 'prod', 'live'], true)) return true;
    if (!in_array($env, ['local', 'dev', 'development', 'test', 'testing'], true)) return true;
    return false;
  }
  if (PHP_SAPI === 'cli') return false;
  $host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
  $host = preg_replace('/:\d+$/', '', $host);
  if (!in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1'], true)) return true;
  $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
  return !in_array($remote, ['127.0.0.1', '::1'], true);
}

function _portfolio_dir_usable(string $dir, bool $allowDataPrivate = false): ?string {
  if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) return null;
  $root = realpath(dirname(__DIR__));
  $real = realpath($dir);
  if ($root === false || $real === false) return null;
  $rootNorm = str_replace('\\', '/', $root);
  $realNorm = str_replace('\\', '/', $real);
  if (DIRECTORY_SEPARATOR === '\\') {
    $rootNorm = strtolower($rootNorm);
    $realNorm = strtolower($realNorm);
  }
  $insideRoot = ($realNorm === $rootNorm || str_starts_with($realNorm, rtrim($rootNorm, '/') . '/'));
  if ($insideRoot) {
    $dataPriv = rtrim($rootNorm, '/') . '/data/.private_';
    if (!$allowDataPrivate || !str_starts_with($realNorm, $dataPriv)) return null;
  }
  // On Windows / builds without posix_geteuid(), POSIX owner/mode bits are unavailable;
  // trust relies on the directory living outside the app root (or in .htaccess-denied data/) and being writable.
  if (function_exists('posix_geteuid')) {
    $owner = @fileowner($real);
    $perms = @fileperms($real);
    if ($owner === false || $perms === false || $owner !== posix_geteuid()) return null;
    if (($perms & 0077) !== 0) {
      @chmod($real, 0700);
      clearstatcache(true, $real);
      $perms = @fileperms($real);
      if ($perms === false) return null;
    }
    // Never allow group/world-writable dirs; InfinityFree/shared hosts may keep 0755.
    if (($perms & 0022) !== 0) return null;
  }
  return is_writable($real) ? $real : null;
}

/**
 * Private writable storage outside the webroot (rate limits, logs, caches, secrets).
 * Override with PRIVATE_STORAGE_DIR; in production falls back to an APP_SECRET-salted
 * /tmp dir or .htaccess-denied data/.private_<hmac> when /tmp is blocked by open_basedir.
 */
function portfolio_private_dir(string $name = ''): ?string {
  static $base = null;
  static $allowData = false;
  if ($base === null) {
    $configured = trim((string)env_get('PRIVATE_STORAGE_DIR', ''));
    if ($configured !== '') {
      $base = rtrim($configured, "/\\");
    } elseif (env_is_production()) {
      $secret = trim((string)env_get('APP_SECRET', ''));
      if (strlen($secret) < 32) return null;
      $tag = substr(hash_hmac('sha256', dirname(__DIR__), $secret), 0, 16);
      $tmpBase = rtrim(sys_get_temp_dir(), "/\\") . DIRECTORY_SEPARATOR . 'portfolio_private_' . $tag;
      if (_portfolio_dir_usable($tmpBase, false) !== null) {
        $base = $tmpBase;
      } else {
        $base = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . '.private_' . $tag;
        $allowData = true;
        if (_portfolio_dir_usable($base, true) !== null) {
          $ht = $base . DIRECTORY_SEPARATOR . '.htaccess';
          if (!is_file($ht)) @file_put_contents($ht, "Require all denied\nDeny from all\n");
        }
      }
    } else {
      $tmpBase = rtrim(sys_get_temp_dir(), "/\\") . DIRECTORY_SEPARATOR . 'portfolio_private';
      if (_portfolio_dir_usable($tmpBase, false) !== null) {
        $base = $tmpBase;
      } else {
        $base = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . '.private_local';
        $allowData = true;
      }
    }
  }
  $dir = $base;
  if ($name !== '') {
    $clean = preg_replace('/[^a-z0-9_-]/i', '', $name);
    if ($clean === '') return null;
    $dir .= DIRECTORY_SEPARATOR . $clean;
  }
  return _portfolio_dir_usable($dir, $allowData);
}

/** Path to a named file in the private cache directory, or null when storage is unavailable. */
function portfolio_cache_file(string $name): ?string {
  $clean = preg_replace('/[^a-z0-9_.-]/i', '', $name);
  if ($clean === '' || $clean === '.' || $clean === '..' || str_contains($clean, '..')) return null;
  $dir = portfolio_private_dir('cache');
  return $dir === null ? null : $dir . DIRECTORY_SEPARATOR . $clean;
}
