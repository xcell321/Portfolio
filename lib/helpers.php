<?php
// Small helpers. No DB, no HTML.

function app_tokens(): array {
  static $t = null;
  if ($t === null) $t = require __DIR__ . '/../config/tokens.php';
  return $t;
}

function token(string $key, $fallback = '') {
  $t = app_tokens();
  return $t[$key] ?? $fallback;
}

/** Escape output. */
function e($v): string {
  return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

/** True when the request is HTTPS (directly or via a TLS-terminating proxy). */
function is_https(): bool {
  return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
      || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

/** Start the session once, before any output, with a safe cookie. */
function csrf_start(): void {
  if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli' && !headers_sent()) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/', 'secure' => is_https()]);
    session_start();
  }
}

/** Per-session CSRF token. */
function csrf_token(): string {
  csrf_start();
  if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
  return $_SESSION['csrf'];
}

/** Hidden input for forms. */
function csrf_field(): string {
  return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** True when the POST carries the session's token. */
function csrf_ok(): bool {
  csrf_start();
  $sent = (string)($_POST['csrf'] ?? '');
  return $sent !== '' && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $sent);
}

/**
 * Same-origin guard for the public JSON APIs. Blocks cross-site form/fetch
 * POSTs (CSRF), and is NOT authentication: these endpoints are public by
 * design, so requests without browser headers (curl, scripts) pass through.
 * Do not treat a true result as proof of a logged-in or trusted caller.
 */
function same_origin_post(): bool {
  $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
  if ($site !== '') return $site === 'same-origin' || $site === 'none';
  $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
  if ($origin === '') return true;
  $o = parse_url($origin);
  if (!$o || empty($o['host'])) return false;
  $oh = strtolower($o['host'] . (isset($o['port']) ? ':' . $o['port'] : ''));
  return $oh === strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
}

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

/** External link attrs — always open in a new tab. */
function ext(string $url): string {
  return 'href="' . e($url) . '" target="_blank" rel="noopener"';
}

/**
 * How long ago a note was pinned, in the short form a note wall reads:
 * just now, 5m ago, 3h ago, 12d ago, then a plain "Nov 3" once it is older than a month.
 */
function time_ago(string $when, ?int $now = null): string {
  $ts = strtotime($when);
  if ($ts === false) return '';
  $now = $now ?? time();
  $s = max(1, $now - $ts);
  if ($s < 60) return 'just now';
  $m = (int) round($s / 60);
  if ($m < 60) return $m . 'm ago';
  $h = (int) round($m / 60);
  if ($h < 24) return $h . 'h ago';
  $d = (int) round($h / 24);
  if ($d < 30) return $d . 'd ago';
  return date('M j', $ts);
}

/**
 * Two-tone section title:
 * first words plain, last N words dim (stone-500).
 * e.g. split_title('One partner, from concept to shipped release.', 3)
 *   => '<span>One partner, from concept</span> <span class=dim>to shipped release.</span>'
 */
function split_title(string $text, int $words = 3): string {
  $parts = preg_split('/\s+/', trim($text));
  $n = count($parts);
  if ($n <= $words) return e($text);
  $head = implode(' ', array_slice($parts, 0, $n - $words));
  $tail = implode(' ', array_slice($parts, $n - $words));
  return e($head) . ' <span class="dim">' . e($tail) . '</span>';
}

/**
 * Section marker: "04 CREDENTIALS" -> accent number, short rule, muted label.
 * Every section eyebrow renders through this so the pattern lives in one place.
 */
function eyebrow(string $kicker, string $extra = ''): string {
  $parts = preg_split('/\s+/', trim($kicker), 2);
  $num = (count($parts) === 2 && preg_match('/^\d+$/', $parts[0] ?? '')) ? $parts[0] : '';
  $label = $num !== '' ? $parts[1] : trim($kicker);
  $cls = 'sec-eyebrow' . ($extra !== '' ? ' ' . $extra : '');
  $out = '<div class="' . $cls . '">';
  if ($num !== '') $out .= '<span class="mono acc">' . e($num) . '</span><span class="rule"></span>';
  return $out . '<span class="eyebrow">' . e($label) . '</span></div>';
}

/**
 * Which shipped projects used a given tech word — derived from project tags, never authored.
 * Matching is exact and case-insensitive: the tag list is the contract. Containment was the
 * first idea and it lied — "Tailwind CSS" matched a plain "CSS" tag and claimed a project
 * used Tailwind. A word with no matching tag still gets its note, just no shots.
 * Only rows with a real screenshot file come back.
 *
 * @return list<array{title:string, img:string, url:string}>
 */
function tech_usage(string $word, array $projects, int $max = 2): array {
  $w = strtolower(trim($word));
  if ($w === '') return [];
  $out = [];
  foreach ($projects as $p) {
    $tags = array_map(static fn($t) => strtolower(trim($t)), explode(',', (string)($p['tags'] ?? '')));
    if (!in_array($w, $tags, true)) continue;
    $img = trim((string)($p['image'] ?? ''));
    if ($img === '' || !is_file(__DIR__ . '/../' . $img)) continue;
    $out[] = ['title' => (string)($p['title'] ?? ''), 'img' => $img, 'url' => trim((string)($p['live_url'] ?? ''))];
    if (count($out) >= $max) break;
  }
  return $out;
}
