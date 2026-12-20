<?php
// HTTP/CSRF helpers. No DB, no HTML.

require_once __DIR__ . '/env.php';
env_load();

/** True when an IP address falls inside an exact IP or CIDR rule (IPv4/IPv6). */
function ip_matches_cidr(string $ip, string $rule): bool {
  $rule = trim($rule);
  if ($rule === '') return false;
  $ipBin = @inet_pton($ip);
  if ($ipBin === false) return false;
  if (!str_contains($rule, '/')) {
    $ruleBin = @inet_pton($rule);
    return $ruleBin !== false && hash_equals($ipBin, $ruleBin);
  }
  [$net, $bits] = explode('/', $rule, 2);
  if (!ctype_digit($bits)) return false;
  $netBin = @inet_pton(trim($net));
  if ($netBin === false || strlen($netBin) !== strlen($ipBin)) return false;
  $bits = (int)$bits;
  $max = strlen($ipBin) * 8;
  if ($bits < 0 || $bits > $max) return false;
  $full = intdiv($bits, 8);
  $rem = $bits % 8;
  if ($full > 0 && substr($ipBin, 0, $full) !== substr($netBin, 0, $full)) return false;
  if ($rem > 0) {
    $mask = (0xFF << (8 - $rem)) & 0xFF;
    if ((ord($ipBin[$full]) & $mask) !== (ord($netBin[$full]) & $mask)) return false;
  }
  return true;
}

/** True when REMOTE_ADDR matches the configured TRUSTED_PROXIES list (IPs/CIDRs). */
function is_trusted_proxy(): bool {
  $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
  if ($remote === '' || !filter_var($remote, FILTER_VALIDATE_IP)) return false;
  $raw = (string)env_get('TRUSTED_PROXIES', '');
  foreach (preg_split('/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $rule) {
    if (ip_matches_cidr($remote, $rule)) return true;
  }
  return false;
}

/** True when the request is HTTPS (directly, or via a configured trusted proxy). */
function is_https(): bool {
  if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
  if (!is_trusted_proxy()) return false;
  $proto = explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0] ?? '';
  return strtolower(trim($proto)) === 'https';
}

/** Start the session once, before any output, with a safe cookie. */
function csrf_start(): void {
  if (!empty($GLOBALS['__portfolio_session_released'])) return;
  if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli' && !headers_sent()) {
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/', 'secure' => is_https() || env_is_production()]);
    session_start();
  }
}

/** Per-session CSRF token. */
function csrf_token(): string {
  csrf_start();
  if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
  return $_SESSION['csrf'];
}

/** Persist session writes and release the lock before rendering the page. */
function csrf_release(): void {
  csrf_token();
  if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
  $GLOBALS['__portfolio_session_released'] = true;
}

/** Hidden input for forms. */
function csrf_field(): string {
  return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** True when the POST carries the session's token. */
function csrf_ok(): bool {
  csrf_start();
  $sent = post_string('csrf');
  if ($sent === null || $sent === '') return false;
  return !empty($_SESSION['csrf']) && hash_equals((string)$_SESSION['csrf'], $sent);
}

/** A POST field as a string, or null when it is an array/object. Missing = ''. */
function post_string(string $key): ?string {
  if (!array_key_exists($key, $_POST)) return '';
  return is_string($_POST[$key]) ? $_POST[$key] : null;
}

/**
 * Read the raw POST body with a hard byte cap. Checks Content-Length before
 * touching php://input, and still bounds the read for chunked requests.
 * Returns null when the body is missing, invalid or over the cap.
 */
function request_content_length_within(int $maxBytes): bool {
  $len = $_SERVER['CONTENT_LENGTH'] ?? null;
  if ($len === null || $len === '') return true;
  return is_string($len) && ctype_digit($len) && (int)$len <= $maxBytes;
}

function request_body_raw(int $maxBytes): ?string {
  $len = $_SERVER['CONTENT_LENGTH'] ?? null;
  if ($len !== null && $len !== '') {
    if (!is_string($len) || !ctype_digit($len) || (int)$len > $maxBytes) return null;
  }
  $raw = @file_get_contents('php://input', false, null, 0, $maxBytes + 1);
  if ($raw === false) $raw = '';
  return strlen($raw) > $maxBytes ? null : $raw;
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
  $host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
  if ($host === '') return false;
  $hp = parse_url('http://' . $host);
  if (!$hp || empty($hp['host'])) return false;
  if (strtolower((string)$hp['host']) !== strtolower((string)$o['host'])) return false;
  $scheme = strtolower((string)($o['scheme'] ?? ''));
  $originPort = isset($o['port']) ? (int)$o['port'] : ($scheme === 'https' ? 443 : 80);
  $requestPort = isset($hp['port']) ? (int)$hp['port'] : (is_https() ? 443 : 80);
  return $originPort === $requestPort;
}
