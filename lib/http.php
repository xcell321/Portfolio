<?php
// HTTP/CSRF helpers. No DB, no HTML.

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
