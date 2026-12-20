<?php
// Form actions: contact message save and guestbook note save. No HTML, no SQL.

function contact_post_result(?PDO $pdo): string {
  if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['contact'])) return '';
  $msg_ok = '';
  if (!request_content_length_within(32768)) {
    security_log('invalid_form', ['form' => 'contact', 'reason' => 'too_large']);
    http_response_code(413);
    return token('contact.err');
  }
  if (!csrf_ok()) {
    security_log_sampled('csrf_fail', ['form' => 'contact']);
    http_response_code(403);
    $msg_ok = token('contact.err');
  } elseif (($_SESSION['last_contact'] ?? 0) > time() - 30) {
    security_log('rate_limit', ['bucket' => 'contact_session']);
    http_response_code(429);
    $msg_ok = token('contact.err');
  } elseif (!rate_limit('contact', 10, 3600) || !global_rate_limit('contact_global', 60, 3600)) {
    security_log('rate_limit', ['bucket' => 'contact']);
    http_response_code(429);
    $msg_ok = token('contact.err');
  } else {
    $limits = ['name' => 100, 'email' => 150, 'company' => 150, 'need' => 255, 'budget' => 50, 'message' => 5000];
    $data = [];
    foreach ($limits as $field => $max) {
      $raw = post_string($field);
      if ($raw === null) {
        security_log('invalid_form', ['form' => 'contact', 'field' => $field]);
        http_response_code(422);
        return token('contact.err');
      }
      $value = trim($raw);
      if (mb_strlen($value, 'UTF-8') > $max) {
        security_log('invalid_form', ['form' => 'contact', 'field' => $field, 'reason' => 'too_long']);
        http_response_code(422);
        return token('contact.err');
      }
      $data[$field] = $value;
    }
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
  return $msg_ok;
}

function guestbook_flash_redirect(string $type, string $msg, array $old = []): void {
  $_SESSION['gbook_flash'] = ['type' => $type, 'msg' => $msg];
  if ($old) $_SESSION['gbook_old'] = $old;
  else unset($_SESSION['gbook_old']);
  header('Location: #guestbook', true, 303);
  exit;
}

function guestbook_post_action(?PDO $pdo): void {
  if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['gbook'])) return;
  $gnameRaw = post_string('gname');
  $gmsgRaw  = post_string('gmsg');
  $gcolorRaw = post_string('gcolor');
  $websiteRaw = post_string('website');
  $maxNote = (int)token('guest.max_note');
  $maxName = (int)token('guest.max_name');
  $old = [
    'gname' => is_string($gnameRaw) ? mb_substr(trim($gnameRaw), 0, $maxName) : '',
    'gmsg' => is_string($gmsgRaw) ? mb_substr(trim($gmsgRaw), 0, $maxNote) : '',
    'gcolor' => is_string($gcolorRaw) ? $gcolorRaw : '',
  ];
  if (!request_content_length_within(32768)) {
    security_log('invalid_form', ['form' => 'gbook', 'reason' => 'too_large']);
    guestbook_flash_redirect('error', sprintf(token('guest.err_invalid'), $maxNote), $old);
  }
  if (!csrf_ok()) {
    security_log_sampled('csrf_fail', ['form' => 'gbook']);
    guestbook_flash_redirect('error', token('guest.err_csrf'));
  }
  if (($_SESSION['last_gbook'] ?? 0) > time() - 30) {
    security_log('rate_limit', ['bucket' => 'gbook_session']);
    guestbook_flash_redirect('error', token('guest.err_rate'), $old);
  }
  if (!rate_limit('gbook', 10, 600) || !global_rate_limit('gbook_global', 120, 600)) {
    security_log('rate_limit', ['bucket' => 'gbook']);
    guestbook_flash_redirect('error', token('guest.err_rate'), $old);
  }
  if ($gnameRaw === null || $gmsgRaw === null || $gcolorRaw === null || $websiteRaw === null) {
    security_log('invalid_form', ['form' => 'gbook']);
    guestbook_flash_redirect('error', sprintf(token('guest.err_invalid'), $maxNote), $old);
  }
  $gnameTrim = trim($gnameRaw);
  $gmsgTrim  = trim($gmsgRaw);
  if (mb_strlen($gnameTrim, 'UTF-8') > $maxName || mb_strlen($gmsgTrim, 'UTF-8') > $maxNote) {
    security_log('invalid_form', ['form' => 'gbook', 'reason' => 'too_long']);
    guestbook_flash_redirect('error', sprintf(token('guest.err_invalid'), $maxNote), $old);
  }
  $gname = $gnameTrim;
  $gmsg  = $gmsgTrim;
  // Papers are a closed set: anything outside the palette lands on the first one.
  $papers = array_keys((array)token('guest.papers'));
  $gcolor = in_array($gcolorRaw, $papers, true) ? $gcolorRaw : ($papers[0] ?? 'lime');
  $old['gcolor'] = $gcolor;
  // `website` is a honeypot no human fills. A bot gets the same response as anyone else,
  // so it learns nothing, and its note never reaches the wall.
  $human = trim($websiteRaw) === '';
  if ($human && mb_strlen($gmsg) < 2) {
    guestbook_flash_redirect('error', sprintf(token('guest.err_invalid'), $maxNote), $old);
  }
  if ($human) {
    if (!save_guestbook($pdo, $gname, $gmsg, $gcolor)) {
      security_log('db_fail', ['form' => 'gbook']);
      guestbook_flash_redirect('error', token('guest.err_save'), $old);
    }
    $_SESSION['last_gbook'] = time();
  }
  guestbook_flash_redirect('ok', token('guest.ok'));
}
