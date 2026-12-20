<?php
// Thin controller. No HTML or SQL here — compose only.
require __DIR__ . '/lib/helpers.php';
require __DIR__ . '/lib/icons.php';
require __DIR__ . '/lib/database.php';
require __DIR__ . '/lib/content.php';
require __DIR__ . '/lib/forms.php';

csrf_start();

$pdo      = db_connect();
$projects = get_projects($pdo);
$timeline = get_timeline($pdo);
$certs    = get_certs($pdo);

// --- form actions ---
$msg_ok = contact_post_result($pdo);
guestbook_post_action($pdo);

$guest_rows = get_guestbook($pdo);
$like_total = get_likes($pdo);
$liked_now  = has_liked($pdo); // 1 per person — sets liked state on first render
$present_now = presence_count($pdo); // visitors in the last 20s — seeds the presence badge
csrf_release();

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
