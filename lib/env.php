<?php
// Minimal .env loader (no dependencies). Real environment variables win.

function env_load(?string $path = null): void {
  static $done = false;
  if ($done) return;
  $done = true;
  $path = $path ?: dirname(__DIR__) . '/.env';
  if (!is_file($path)) return;
  $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
  if (!is_array($lines)) return;
  foreach ($lines as $line) {
    $line = trim($line);
    if ($line === '' || $line[0] === '#' || $line[0] === ';') continue;
    $pos = strpos($line, '=');
    if ($pos === false) continue;
    $key = trim(substr($line, 0, $pos));
    $val = trim(substr($line, $pos + 1));
    if ($key === '') continue;
    $len = strlen($val);
    if ($len >= 2 && ($val[0] === '"' || $val[0] === "'") && $val[$len - 1] === $val[0]) {
      $val = substr($val, 1, -1);
    }
    if (getenv($key) !== false && getenv($key) !== '') continue;
    putenv($key . '=' . $val);
    $_ENV[$key] = $val;
    $_SERVER[$key] = $val;
  }
}

function env_get(string $key, $default = '') {
  env_load();
  $v = getenv($key);
  if ($v === false || $v === '') return $default;
  return $v;
}

/**
 * Private writable storage outside the webroot (rate limits, logs, caches, secrets).
 * Override with PRIVATE_STORAGE_DIR; returns null when unavailable or inside the app root.
 */
function portfolio_private_dir(string $name = ''): ?string {
  static $base = null;
  if ($base === null) {
    $configured = trim((string)env_get('PRIVATE_STORAGE_DIR', ''));
    $base = $configured !== ''
      ? rtrim($configured, "/\\")
      : rtrim(sys_get_temp_dir(), "/\\") . DIRECTORY_SEPARATOR . 'portfolio_private';
  }
  $dir = $base;
  if ($name !== '') {
    $clean = preg_replace('/[^a-z0-9_-]/i', '', $name);
    if ($clean === '') return null;
    $dir .= DIRECTORY_SEPARATOR . $clean;
  }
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
  if ($realNorm === $rootNorm || str_starts_with($realNorm, rtrim($rootNorm, '/') . '/')) return null;
  return is_writable($real) ? $real : null;
}

/** Path to a named file in the private cache directory, or null when storage is unavailable. */
function portfolio_cache_file(string $name): ?string {
  $clean = preg_replace('/[^a-z0-9_.-]/i', '', $name);
  if ($clean === '' || $clean === '.' || $clean === '..' || str_contains($clean, '..')) return null;
  $dir = portfolio_private_dir('cache');
  return $dir === null ? null : $dir . DIRECTORY_SEPARATOR . $clean;
}
