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
  }

  $logged = !empty($_SESSION['admin_id']);
}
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
      <h1>Admin · Guest notes</h1>
      <form method="POST" action="" class="logout-form">
        <?=csrf_field()?>
        <input type="hidden" name="action" value="logout">
        <button type="submit" class="btn ghost">Logout</button>
      </form>
    </div>
    <ul class="notes"></ul>
  </section>
<?php endif; ?>
</main>
</body>
</html>
