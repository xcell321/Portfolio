<?php
// Privacy notice page. Thin controller: compose only.
require __DIR__ . '/lib/helpers.php';
require __DIR__ . '/lib/icons.php';

$home        = 'index.php';
$hero_active = false;
$projects    = [];
$page_title  = 'Privacy Notice | ' . token('owner_name');
$page_desc   = "Privacy notice for Edsiel Ursal's portfolio: what the guestbook, contact form, reactions, and live presence collect, and how your information is handled.";

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/privacy.php';
require __DIR__ . '/partials/footer.php';
