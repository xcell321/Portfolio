<?php
// Admin guest-note logic: password check, note list, deletes. No HTML.

require_once __DIR__ . '/env.php';

/**
 * True only when the submitted password matches ADMIN_PASSWORD_HASH.
 * Fail closed when the environment hash is missing or malformed.
 */
function admin_verify_password(string $password): bool {
  if ($password === '' || strlen($password) > 1024) return false;
  $hash = trim((string)env_get('ADMIN_PASSWORD_HASH', ''));
  if ($hash === '' || !preg_match('/^\$(?:2[aby]|argon2i|argon2id)\$/', $hash)) {
    // Spend comparable work on missing/malformed config so timing does not reveal it.
    password_verify($password, '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');
    return false;
  }
  return password_verify($password, $hash);
}

/** All guest notes, newest first. $error is set on DB failure so callers can tell it from empty. */
function admin_notes(?PDO $pdo, ?string &$error = null): array {
  $error = null;
  if (!$pdo) { $error = 'Database unavailable.'; return []; }
  try {
    $st = $pdo->prepare('SELECT id, name, message, color, created_at FROM guestbook ORDER BY id DESC LIMIT 500');
    $st->execute();
    return $st->fetchAll();
  } catch (Throwable $ex) {
    $error = 'Could not load notes.';
    return [];
  }
}

/** Delete one note. True when a row was removed. $error is set on failure. */
function admin_delete_note(?PDO $pdo, int $id, ?string &$error = null): bool {
  $error = null;
  if (!$pdo) { $error = 'Database unavailable.'; return false; }
  if ($id <= 0) { $error = 'Invalid note id.'; return false; }
  try {
    $st = $pdo->prepare('DELETE FROM guestbook WHERE id = ?');
    $st->execute([$id]);
    if ($st->rowCount() > 0) return true;
    $error = 'Note not found.';
    return false;
  } catch (Throwable $ex) {
    $error = 'Could not delete note.';
    return false;
  }
}

/** Delete every note. Returns rows removed. $error is set on DB failure. */
function admin_delete_all_notes(?PDO $pdo, ?string &$error = null): int {
  $error = null;
  if (!$pdo) { $error = 'Database unavailable.'; return 0; }
  try {
    $st = $pdo->prepare('DELETE FROM guestbook');
    $st->execute();
    return $st->rowCount();
  } catch (Throwable $ex) {
    $error = 'Could not delete notes.';
    return 0;
  }
}
