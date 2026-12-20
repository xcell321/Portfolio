<?php
// Admin guest-notes page: login, session guard, logout. No public page changes.
require __DIR__ . '/../lib/helpers.php';
require __DIR__ . '/../lib/database.php';
require __DIR__ . '/../lib/admin.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
csrf_start();
$pdo = db_connect();
$error = '';
$logged = !empty($_SESSION['admin_id']);
$idle_seconds = 1800;
$absolute_seconds = 8 * 3600;

$end_session = static function (): void {
  $_SESSION = [];
  if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', [
      'expires'  => time() - 42000,
      'path'     => $p['path'],
      'domain'   => $p['domain'],
      'secure'   => $p['secure'],
      'httponly' => $p['httponly'],
      'samesite' => 'Lax',
    ]);
  }
  if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
};

$timedOut = false;
if ($logged) {
  $last_seen = (int)($_SESSION['admin_last_seen'] ?? 0);
  $started = (int)($_SESSION['admin_started_at'] ?? 0);
  if ($last_seen <= 0 || $last_seen < time() - $idle_seconds || $started <= 0 || $started < time() - $absolute_seconds) {
    unset($_SESSION['admin_id'], $_SESSION['admin_user'], $_SESSION['admin_started_at'], $_SESSION['admin_last_seen']);
    session_regenerate_id(true);
    security_log('admin_idle_timeout');
    $logged = false;
    $timedOut = true;
  } else {
    $_SESSION['admin_last_seen'] = time();
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
  if ($action !== 'login' && !$logged) {
    if (!csrf_ok()) {
      http_response_code(403);
      exit('Forbidden');
    }
    http_response_code(401);
    exit('Session expired. Please log in again.');
  }

  if ($action === 'login') {
    if (!csrf_ok()) {
      http_response_code(403);
      $error = 'Forbidden';
    } elseif (!rate_limit('admin_login', 5, 900)) {
      security_log('rate_limit', ['bucket' => 'admin_login']);
      http_response_code(429);
      $error = 'Too many tries. Wait 15 minutes.';
    } elseif (admin_verify_password(is_string($_POST['password'] ?? null) ? $_POST['password'] : '')) {
      session_regenerate_id(true);
      $_SESSION['csrf'] = bin2hex(random_bytes(32));
      $_SESSION['admin_id'] = 1;
      $_SESSION['admin_user'] = 'admin';
      $_SESSION['admin_started_at'] = time();
      $_SESSION['admin_last_seen'] = time();
      header('Location: ./');
      exit;
    } else {
      security_log('admin_login_fail');
      if (!global_rate_limit('admin_login_global', 30, 900)) {
        security_log('admin_login_global_alert', ['window' => '15m']);
      }
      http_response_code(401);
      $error = 'Wrong password';
    }
  } elseif ($action === 'logout' && $logged) {
    if (!csrf_ok()) {
      http_response_code(403);
      exit('Forbidden');
    }
    $end_session();
    header('Location: ./');
    exit;
  } elseif ($action === 'delete' && $logged) {
    if (!csrf_ok()) {
      http_response_code(403);
      exit('Forbidden');
    }
    $idRaw = post_string('id');
    if ($idRaw === null || !preg_match('/^[1-9][0-9]*$/', $idRaw)) {
      security_log('invalid_form', ['form' => 'admin_delete']);
      http_response_code(422);
      exit('Invalid note id');
    }
    $deleteError = null;
    if (admin_delete_note($pdo, (int)$idRaw, $deleteError)) {
      header('Location: ./');
      exit;
    }
    security_log('admin_delete_fail', ['id' => (int)$idRaw]);
    http_response_code(500);
    $error = $deleteError ?? 'Could not delete note.';
  } elseif ($action === 'delete_all' && $logged) {
    if (!csrf_ok()) {
      http_response_code(403);
      exit('Forbidden');
    }
    $deleteAllError = null;
    admin_delete_all_notes($pdo, $deleteAllError);
    if ($deleteAllError === null) {
      header('Location: ./');
      exit;
    }
    security_log('admin_delete_all_fail');
    http_response_code(500);
    $error = $deleteAllError;
  }

  $logged = !empty($_SESSION['admin_id']);
}
$notesError = null;
$notes = $logged ? admin_notes($pdo, $notesError) : [];
csrf_release();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title>Admin — Edsiel Ursal</title>
  <link rel="stylesheet" href="admin.css">
</head>
<body>
<main class="wrap">
<?php if (!$logged): ?>
  <section class="card login-card" aria-label="Admin login">
    <h1>Admin</h1>
    <p class="sub">Enter the admin password to manage guest notes.</p>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?=e($error)?></p><?php endif; ?>
    <form method="POST" action="" class="login-form">
      <?=csrf_field()?>
      <input type="hidden" name="action" value="login">
      <label>Password <input type="password" name="password" autocomplete="current-password" required></label>
      <button type="submit" class="btn">Log in</button>
    </form>
  </section>
<?php else: ?>
  <section aria-label="Guest notes admin">
    <div class="head">
      <div>
        <h1>Admin · Guest notes</h1>
        <p class="sub count"><?=count($notes)?> <?=count($notes) === 1 ? 'note' : 'notes'?></p>
      </div>
      <form method="POST" action="" class="logout-form">
        <?=csrf_field()?>
        <input type="hidden" name="action" value="logout">
        <button type="submit" class="btn ghost">Logout</button>
      </form>
    </div>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?=e($error)?></p><?php endif; ?>
    <?php if ($notesError !== null): ?>
      <p class="error" role="alert"><?=e($notesError)?></p>
    <?php elseif (!$notes): ?>
      <p class="empty">No notes yet.</p>
    <?php else: ?>
      <ul class="notes">
        <?php foreach ($notes as $n): ?>
          <li class="note-row" data-id="<?=(int)$n['id']?>">
            <p class="note-text"><?=nl2br(e((string)$n['message']))?></p>
            <div class="note-foot">
              <span class="note-meta">— <?=e(trim((string)$n['name']) !== '' ? (string)$n['name'] : 'Anonymous')?> · <?=e(date('M j', strtotime((string)$n['created_at']) ?: time()))?> · <?=e((string)$n['color'])?></span>
              <form method="POST" action="" onsubmit="return confirm('Delete this note?')">
                <?=csrf_field()?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?=(int)$n['id']?>">
                <button type="submit" class="btn danger">Delete</button>
              </form>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
      <form method="POST" action="" class="delete-all-form" onsubmit="return confirm('Delete ALL notes?')">
        <?=csrf_field()?>
        <input type="hidden" name="action" value="delete_all">
        <button type="submit" class="btn danger">Delete all notes</button>
      </form>
    <?php endif; ?>
  </section>
<?php endif; ?>
</main>
</body>
</html>
