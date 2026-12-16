<?php
// Config token access. No DB, no HTML.

function app_tokens(): array {
  static $t = null;
  if ($t === null) $t = require __DIR__ . '/../config/tokens.php';
  return $t;
}

function token(string $key, $fallback = '') {
  $t = app_tokens();
  return $t[$key] ?? $fallback;
}
