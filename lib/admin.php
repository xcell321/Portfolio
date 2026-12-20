<?php
// Admin guest-note logic: password check, note list, deletes. No HTML.

require_once __DIR__ . '/env.php';

/**
 * True only when the submitted password matches ADMIN_PASSWORD_HASH.
 * Fail closed when the environment hash is missing or malformed.
 */
function admin_verify_password(string $password): bool {
  if ($password === '') return false;
  $hash = trim((string)env_get('ADMIN_PASSWORD_HASH', ''));
  if ($hash === '' || !preg_match('/^\$(?:2[aby]|argon2i|argon2id)\$/', $hash)) return false;
  return password_verify($password, $hash);
}

/** All guest notes, newest first. */
function admin_notes(?PDO $pdo): array {
  if (!$pdo) return [];
  try {
    $st = $pdo->prepare('SELECT id, name, message, color, created_at FROM guestbook ORDER BY id DESC');
    $st->execute();
    return $st->fetchAll();
  } catch (Throwable $ex) {
    return [];
  }
}

/** Delete one note. True when a row was removed. */
function admin_delete_note(?PDO $pdo, int $id): bool {
  if (!$pdo || $id <= 0) return false;
  try {
    $st = $pdo->prepare('DELETE FROM guestbook WHERE id = ?');
    $st->execute([$id]);
    return $st->rowCount() > 0;
  } catch (Throwable $ex) {
    return false;
  }
}

/** Delete every note. Returns rows removed. */
function admin_delete_all_notes(?PDO $pdo): int {
  if (!$pdo) return 0;
  try {
    $st = $pdo->prepare('DELETE FROM guestbook');
    $st->execute();
    return $st->rowCount();
  } catch (Throwable $ex) {
    return 0;
  }
}
