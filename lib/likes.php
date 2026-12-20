<?php
// Like identity + one-per-person like counter. No DB schema, no HTML.

function bump_likes(?PDO $pdo): int {
  // BC wrapper — now 1 per person. Default action = like once.
  $r = toggle_like($pdo, 'like');
  return $r['total'];
}

/**
 * Server-issued, signed like identity. Replaces the spoofable IP+UA hash:
 * the browser gets a random id in a signed, HttpOnly cookie, and the vote
 * is keyed to that id — not to headers the client can rotate per request.
 */
function like_identity(): string {
  $signed = (string)($_COOKIE['like_id'] ?? '');
  if ($signed !== '') {
    $id = verify_signed($signed);
    if ($id !== null && preg_match('/^[a-f0-9]{32}$/', $id)) return $id;
  }
  $id    = bin2hex(random_bytes(16));
  $fresh = sign_value($id);
  if (!headers_sent() && PHP_SAPI !== 'cli') {
    setcookie('like_id', $fresh, [
      'expires'  => time() + 365*24*3600,
      'path'     => '/',
      'secure'   => is_https(),
      'httponly' => true,
      'samesite' => 'Lax',
    ]);
  }
  $_COOKIE['like_id'] = $fresh;
  return $id;
}

function like_voter_hash(): string {
  return hash('sha256', 'like|' . like_identity());
}

function ensure_like_tables(?PDO $pdo): void {
  if (!$pdo) return;
  $pdo->exec("CREATE TABLE IF NOT EXISTS site_likes (
    id INT PRIMARY KEY DEFAULT 1, total INT DEFAULT 0
  )");
  $pdo->exec("INSERT IGNORE INTO site_likes (id,total) VALUES (1,0)");
  $pdo->exec("CREATE TABLE IF NOT EXISTS site_like_voters (
    voter_hash CHAR(64) PRIMARY KEY,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
  )");
}

function has_liked(?PDO $pdo): bool {
  if (!empty($_COOKIE['liked_portfolio'])) return true;
  if (!$pdo) return false;
  try {
    ensure_like_tables($pdo);
    $st = $pdo->prepare("SELECT 1 FROM site_like_voters WHERE voter_hash=? LIMIT 1");
    $st->execute([like_voter_hash()]);
    if ($st->fetchColumn()) {
      // sync the cookie so later checks skip the query
      set_like_cookie();
      return true;
    }
  } catch (Exception $ex) {}
  return false;
}

function set_like_cookie(): void {
  if (headers_sent() || PHP_SAPI === 'cli') return;
  setcookie('liked_portfolio', '1', [
    'expires'  => time() + 365*24*3600,
    'path'     => '/',
    'secure'   => is_https(),
    'httponly' => true,
    'samesite' => 'Lax',
  ]);
  $_COOKIE['liked_portfolio'] = '1';
}

function clear_like_cookie(): void {
  if (!headers_sent() && PHP_SAPI !== 'cli') {
    setcookie('liked_portfolio', '', [
      'expires'  => time() - 3600,
      'path'     => '/',
      'secure'   => is_https(),
      'httponly' => true,
      'samesite' => 'Lax',
    ]);
  }
  unset($_COOKIE['liked_portfolio']);
}

/**
 * 1 per person like logic.
 * $action: 'like' | 'unlike' | 'toggle' | 'status'
 * @return array{total:int, liked:bool}
 */
function toggle_like(?PDO $pdo, string $action = 'toggle'): array {
  if (!$pdo) return ['total' => 0, 'liked' => !empty($_COOKIE['liked_portfolio'])];
  try {
    ensure_like_tables($pdo);
    $hash = like_voter_hash();
    $liked = has_liked($pdo);
    $total = get_likes($pdo);

    if ($action === 'status') return ['total' => $total, 'liked' => $liked];
    if ($action === 'toggle') $action = $liked ? 'unlike' : 'like';

    if ($action === 'like') {
      if ($liked) return ['total' => $total, 'liked' => true];
      $ownTx = !$pdo->inTransaction();
      try {
        if ($ownTx) $pdo->beginTransaction();
        $ins = $pdo->prepare("INSERT IGNORE INTO site_like_voters(voter_hash) VALUES(?)");
        $ins->execute([$hash]);
        if ($ins->rowCount() === 0) {
          // Race: a concurrent insert won first — don't double-count.
          if ($ownTx) $pdo->commit();
          set_like_cookie();
          return ['total' => get_likes($pdo), 'liked' => true];
        }
        $pdo->exec("INSERT INTO site_likes(id,total) VALUES(1,1) ON DUPLICATE KEY UPDATE total=total+1");
        if ($ownTx) $pdo->commit();
      } catch (Throwable $ex) {
        if ($ownTx && $pdo->inTransaction()) $pdo->rollBack();
        return ['total' => get_likes($pdo), 'liked' => $liked];
      }
      set_like_cookie();
      return ['total' => get_likes($pdo), 'liked' => true];
    }

    if ($action === 'unlike') {
      if (!$liked) return ['total' => $total, 'liked' => false];
      $ownTx = !$pdo->inTransaction();
      try {
        if ($ownTx) $pdo->beginTransaction();
        $del = $pdo->prepare("DELETE FROM site_like_voters WHERE voter_hash=?");
        $del->execute([$hash]);
        if ($del->rowCount() > 0) {
          $pdo->exec("UPDATE site_likes SET total=GREATEST(total-1,0) WHERE id=1");
        }
        if ($ownTx) $pdo->commit();
      } catch (Throwable $ex) {
        if ($ownTx && $pdo->inTransaction()) $pdo->rollBack();
        return ['total' => get_likes($pdo), 'liked' => $liked];
      }
      clear_like_cookie();
      return ['total' => get_likes($pdo), 'liked' => false];
    }

    return ['total' => $total, 'liked' => $liked];
  } catch (Throwable $ex) { return ['total' => 0, 'liked' => false]; }
}

function get_likes(?PDO $pdo): int {
  if (!$pdo) return 0;
  try { return (int)$pdo->query("SELECT total FROM site_likes WHERE id=1")->fetchColumn(); }
  catch (Exception $ex) { return 0; }
}
