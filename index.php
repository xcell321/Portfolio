<?php
// Thin controller. No HTML or SQL here — compose only.
require __DIR__ . '/lib/helpers.php';
require __DIR__ . '/lib/icons.php';
require __DIR__ . '/lib/database.php';
require __DIR__ . '/lib/content.php';

csrf_start();

$pdo      = db_connect();
$projects = get_projects($pdo);
$timeline = get_timeline($pdo);
$certs    = get_certs($pdo);

// --- form actions ---
$msg_ok = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact'])) {
  if (!csrf_ok()) {
    security_log('csrf_fail', ['form' => 'contact']);
    http_response_code(403);
    $msg_ok = token('contact.err');
  } elseif (($_SESSION['last_contact'] ?? 0) > time() - 30) {
    security_log('rate_limit', ['bucket' => 'contact_session']);
    http_response_code(429);
    $msg_ok = token('contact.err');
  } elseif (!rate_limit('contact', 10, 3600)) {
    security_log('rate_limit', ['bucket' => 'contact']);
    http_response_code(429);
    $msg_ok = token('contact.err');
  } else {
    $data = [
      'name'    => mb_substr(trim($_POST['name'] ?? ''), 0, 100),
      'email'   => mb_substr(trim($_POST['email'] ?? ''), 0, 150),
      'company' => mb_substr(trim($_POST['company'] ?? ''), 0, 150),
      'need'    => mb_substr(trim($_POST['need'] ?? ''), 0, 255),
      'budget'  => mb_substr(trim($_POST['budget'] ?? ''), 0, 50),
      'message' => mb_substr(trim($_POST['message'] ?? ''), 0, 5000),
    ];
    if ($data['name'] && $data['message'] && filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
      if (save_message($pdo, $data)) {
        $_SESSION['last_contact'] = time();
        $msg_ok = sprintf(token('contact.ok'), $data['name']);
      } else {
        security_log('db_fail', ['form' => 'contact']);
        http_response_code(500);
        $msg_ok = token('contact.err');
      }
    } else {
      $msg_ok = token('contact.err');
    }
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gbook'])) {
  if (!csrf_ok()) { security_log('csrf_fail', ['form' => 'gbook']); http_response_code(403); exit('Forbidden'); }
  if (($_SESSION['last_gbook'] ?? 0) > time() - 30) { security_log('rate_limit', ['bucket' => 'gbook_session']); http_response_code(429); exit('Too many requests'); }
  if (!rate_limit('gbook', 10, 600)) { security_log('rate_limit', ['bucket' => 'gbook']); http_response_code(429); exit('Too many requests'); }
  $gname = mb_substr(trim($_POST['gname'] ?? ''), 0, (int)token('guest.max_name'));
  $gmsg  = mb_substr(trim($_POST['gmsg'] ?? ''), 0, (int)token('guest.max_note'));
  // Papers are a closed set: anything outside the palette lands on the first one.
  $papers = array_keys((array)token('guest.papers'));
  $gcolor = in_array($_POST['gcolor'] ?? '', $papers, true) ? (string)$_POST['gcolor'] : $papers[0];
  // `website` is a honeypot no human fills. A bot gets the same redirect as anyone else,
  // so it learns nothing, and its note never reaches the wall.
  $human = trim((string)($_POST['website'] ?? '')) === '';
  if ($human && mb_strlen($gmsg) >= 2 && save_guestbook($pdo, $gname, $gmsg, $gcolor)) $_SESSION['last_gbook'] = time();
  header('Location: #guestbook');
  exit;
}

$guest_rows = get_guestbook($pdo);
$like_total = get_likes($pdo);
$liked_now  = has_liked($pdo); // 1 per person — sets liked state on first render
$present_now = presence_count($pdo); // visitors in the last 20s — seeds the presence badge

// --- view ---
require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/hero.php';
require __DIR__ . '/partials/about.php';
require __DIR__ . '/partials/work.php';
require __DIR__ . '/partials/journey.php';
require __DIR__ . '/partials/creds.php';
require __DIR__ . '/partials/guestbook.php';
require __DIR__ . '/partials/contact.php';
require __DIR__ . '/partials/reactions.php';
require __DIR__ . '/partials/footer.php';
