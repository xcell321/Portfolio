<?php
// Admin guest-notes page: login, session guard, logout. No public page changes.
require __DIR__ . '/../lib/helpers.php';
require __DIR__ . '/../lib/database.php';
require __DIR__ . '/../lib/admin.php';

csrf_start();
$pdo = db_connect();
$error = '';
$logged = !empty($_SESSION['admin_id']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = (string)($_POST['action'] ?? '');

  if ($action === 'login') {
    if (!csrf_ok()) {
      http_response_code(403);
      $error = 'Forbidden';
    } elseif (!rate_limit('admin_login', 5, 900)) {
      http_response_code(429);
      $error = 'Too many tries. Wait 15 minutes.';
    } elseif (admin_verify_answers($pdo, [
      'first'  => $_POST['first'] ?? '',
      'last'   => $_POST['last'] ?? '',
      'middle' => $_POST['middle'] ?? '',
      'likes'  => $_POST['likes'] ?? '',
    ])) {
      session_regenerate_id(true);
      $_SESSION['admin_id'] = 1;
      $_SESSION['admin_user'] = 'edsiel';
      header('Location: ./');
      exit;
    } else {
      security_log('admin_login_fail');
      http_response_code(401);
      $error = 'Wrong answers';
    }
  } elseif ($action === 'logout' && $logged) {
    if (!csrf_ok()) {
      http_response_code(403);
      exit('Forbidden');
    }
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
    session_destroy();
    header('Location: ./');
    exit;
  } elseif ($action === 'delete' && $logged) {
    if (!csrf_ok()) {
      http_response_code(403);
      exit('Forbidden');
    }
    admin_delete_note($pdo, (int)($_POST['id'] ?? 0));
    header('Location: ./');
    exit;
  } elseif ($action === 'delete_all' && $logged) {
    if (!csrf_ok()) {
      http_response_code(403);
      exit('Forbidden');
    }
    admin_delete_all_notes($pdo);
    header('Location: ./');
    exit;
  }

  $logged = !empty($_SESSION['admin_id']);
}
$notes = $logged ? admin_notes($pdo) : [];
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
    <p class="sub">Answer the questions to manage guest notes.</p>
    <?php if ($error !== ''): ?><p class="error" role="alert"><?=e($error)?></p><?php endif; ?>
    <form method="POST" action="" class="login-form">
      <?=csrf_field()?>
      <input type="hidden" name="action" value="login">
      <label>First name <input type="text" name="first" autocomplete="given-name" required></label>
      <label>Last name <input type="text" name="last" autocomplete="family-name" required></label>
      <label>Middle name <input type="text" name="middle" required></label>
      <label>What you like playing <input type="text" name="likes" required></label>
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
    <?php if (!$notes): ?>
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
