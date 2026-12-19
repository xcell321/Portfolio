<?php
// Admin guest-note logic: answer hash check, note list, deletes. No HTML.

/** Lowercase and keep letters/digits only — ignores case, spaces and punctuation. */
function admin_normalize(string $s): string {
  $s = preg_replace('/[^\p{L}\p{N}]+/u', '', $s) ?? '';
  return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
}

/** Combine the four normalized answers into the string that is hashed. */
function admin_answers_blob(array $answers): string {
  $parts = [];
  foreach (['first', 'last', 'middle', 'likes'] as $key) {
    $parts[] = admin_normalize((string)($answers[$key] ?? ''));
  }
  return implode('|', $parts);
}

/** True only when every normalized answer matches the stored hash for $username. */
function admin_verify_answers(?PDO $pdo, array $answers, string $username = 'edsiel'): bool {
  if (!$pdo) return false;
  try {
    $st = $pdo->prepare('SELECT password_hash FROM admin_users WHERE username = ? LIMIT 1');
    $st->execute([$username]);
    $hash = $st->fetchColumn();
  } catch (Throwable $ex) {
    return false;
  }
  return is_string($hash) && $hash !== '' && password_verify(admin_answers_blob($answers), $hash);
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
