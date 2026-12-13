<?php
// Content fetchers + fallback. All SQL lives here, not in index.php.

function fallback_projects(): array {
  return [
    ['id'=>5,'num'=>'01','role'=>'Open Source · Developer Tooling','year'=>'2026','title'=>'reviewer-harness','desc'=>'One harness for every AI coding agent — guardrail rules and skills synced to 8 runtimes.','long_desc'=>'reviewer-harness is a zero-dependency Node.js CLI that writes anti-breakage rules, skills and prompts into each AI coding runtime\'s native format. One config syncs 15 skills and 6 rules to Claude Code, OpenCode, Gemini CLI, Cline and four more, with a secret scan that blocks the sync if a key leaks.','tags'=>'Node.js,JavaScript,CSS','live_url'=>'https://reviewer-harness-landing.vercel.app/','case_url'=>'https://reviewer-harness-landing.vercel.app/','icon'=>'shield','image'=>'assets/img/work/reviewer-harness.webp','image_mobile'=>'assets/img/work/reviewer-harness-mobile.webp'],
    ['id'=>1,'num'=>'02','role'=>'Developer · Full Stack','year'=>'2026','title'=>'Remotee','desc'=>'One remote. Every device. Control it all from your browser.','long_desc'=>'Remotee consolidates control of the devices you use every day into a single browser-based remote. Setup, pairing, and command dispatch share one surface, backed by a PHP, MySQL, CSS, and JavaScript stack designed to stay fast, secure, and easy to maintain.','tags'=>'PHP,MySQL,CSS,JavaScript','live_url'=>'https://remotee.infinityfreeapp.com/','case_url'=>'https://remotee.infinityfreeapp.com/','icon'=>'mobile','image'=>'assets/img/work/remotee.png','image_mobile'=>'assets/img/work/remotee-mobile.png'],
    ['id'=>2,'num'=>'03','role'=>'Freelance · Web App','year'=>'2025','title'=>'Project Beta','desc'=>'Sample project. Tell me what to add here.','tags'=>'PHP,JavaScript,CSS','live_url'=>'#','case_url'=>'#','icon'=>'chart'],
    ['id'=>3,'num'=>'04','role'=>'Personal · UI/UX','year'=>'2025','title'=>'Project Gamma','desc'=>'Sample project. Every description is yours to edit.','tags'=>'Figma,PHP,MySQL','live_url'=>'#','case_url'=>'#','icon'=>'note'],
    ['id'=>4,'num'=>'05','role'=>'Client Work · Website','year'=>'2024','title'=>'Project Delta','desc'=>'Sample project for a client portfolio showcase.','tags'=>'PHP,Bootstrap,MySQL','live_url'=>'#','case_url'=>'#','icon'=>'building'],
  ];
}

function get_projects(?PDO $pdo): array {
  if (!$pdo) $rows = fallback_projects();
  else {
    try { $rows = $pdo->query("SELECT * FROM projects ORDER BY sort_order ASC, id ASC")->fetchAll(); }
    catch (Exception $ex) { $rows = []; }
    if (!$rows) $rows = fallback_projects();
  }
  // Only http(s) links may reach the page; anything else becomes "#".
  foreach ($rows as &$r) {
    $url = (string)($r['live_url'] ?? '');
    if (!preg_match('#^https?://#i', $url)) $r['live_url'] = '#';
  }
  unset($r);
  return $rows;
}

function get_timeline(?PDO $pdo): array {
  $fb = [
    ['year'=>'Present','title'=>'Building the future','desc'=>'Continuously learning and evolving. Focused on creating exceptional digital experiences and helping businesses reach their goals through technology.','tags'=>'AI,Security,Product'],
    ['year'=>'2026','title'=>'Full stack expertise','desc'=>'Became proficient in full stack development, mobile apps with React Native, and UI/UX design. Took on more complex and challenging projects.','tags'=>'Full Stack,React Native,UI/UX'],
    ['year'=>'2026','title'=>'Professional growth','desc'=>'Joined a development team, contributed to large-scale applications, and sharpened my skills in TypeScript, databases, and cloud services.','tags'=>'TypeScript,Databases,Cloud'],
    ['year'=>'2026','title'=>'Expanded my skills','desc'=>'Learned React, Next.js, and backend development with Node.js. Started freelancing and delivered solutions for small businesses and startups.','tags'=>'React,Next.js,Node.js'],
    ['year'=>'2025','title'=>'Started my journey','desc'=>'Began learning web development with HTML, CSS, and JavaScript. Built my first projects and found my passion for creating digital experiences.','tags'=>'HTML,CSS,JavaScript'],
  ];
  if (!$pdo) return $fb;
  try { $r = $pdo->query("SELECT * FROM timeline ORDER BY sort_order DESC")->fetchAll(); return $r ?: $fb; }
  catch (Exception $ex) { return $fb; }
}

function get_certs(?PDO $pdo): array {
  $fb = [
    ['title'=>'Networking Basics','org'=>'Cisco Networking Academy','date'=>'Dec 2026','verify_url'=>'https://www.credly.com/badges/e6e8db69-3c4c-4ac8-a24c-b4ac87b1e005/public_url','image'=>'assets/certs/networking-basics-certificate.png','icon'=>'award'],
    ['title'=>'Sample Certificate 2','org'=>'IBM SkillsBuild','date'=>'Feb 2026','verify_url'=>'#','icon'=>'bot'],
    ['title'=>'Sample Certificate 3','org'=>'Cisco × IBM','date'=>'Feb 2026','verify_url'=>'#','icon'=>'brain'],
    ['title'=>'Sample Certificate 4','org'=>'Cisco Networking','date'=>'Jan 2026','verify_url'=>'#','icon'=>'chart'],
  ];
  if (!$pdo) return $fb;
  try { $r = $pdo->query("SELECT * FROM certificates ORDER BY id ASC")->fetchAll(); return $r ?: $fb; }
  catch (Exception $ex) { return $fb; }
}

function get_guestbook(?PDO $pdo, int $limit = 24): array {
  if (!$pdo) return [];
  try { return $pdo->query("SELECT * FROM guestbook ORDER BY id DESC LIMIT " . (int)$limit)->fetchAll(); }
  catch (Exception $ex) { return []; }
}

function get_likes(?PDO $pdo): int {
  if (!$pdo) return 0;
  try { return (int)$pdo->query("SELECT total FROM site_likes WHERE id=1")->fetchColumn(); }
  catch (Exception $ex) { return 0; }
}

function save_message(?PDO $pdo, array $d): bool {
  if (!$pdo) return false;
  try {
    $pdo->prepare("INSERT INTO messages(name,email,company,need,budget,message) VALUES(?,?,?,?,?,?)")
        ->execute([$d['name'],$d['email'],$d['company'],$d['need'],$d['budget'],$d['message']]);
    return true;
  } catch (Exception $ex) { return false; }
}

function save_guestbook(?PDO $pdo, string $name, string $msg, string $color = 'lime'): bool {
  if (!$pdo || !$msg) return false;
  try { $pdo->prepare("INSERT INTO guestbook(name,message,color) VALUES(?,?,?)")->execute([$name,$msg,$color]); return true; }
  catch (Exception $ex) { return false; }
}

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
    $total = (int)$pdo->query("SELECT total FROM site_likes WHERE id=1")->fetchColumn();
    $liked = has_liked($pdo);
    $hash = like_voter_hash();

    if ($action === 'status') return ['total' => $total, 'liked' => $liked];

    if ($action === 'like') {
      if ($liked) return ['total' => $total, 'liked' => true];
      $ins = $pdo->prepare("INSERT IGNORE INTO site_like_voters(voter_hash) VALUES(?)");
      $ins->execute([$hash]);
      if ($ins->rowCount() === 0) {
        // race: a concurrent insert won first — don't double-count
        set_like_cookie();
        return ['total' => $total, 'liked' => true];
      }
      $pdo->exec("INSERT INTO site_likes(id,total) VALUES(1,1) ON DUPLICATE KEY UPDATE total=total+1");
      set_like_cookie();
      $total = (int)$pdo->query("SELECT total FROM site_likes WHERE id=1")->fetchColumn();
      return ['total' => $total, 'liked' => true];
    }

    if ($action === 'unlike') {
      if (!$liked) return ['total' => $total, 'liked' => false];
      $pdo->prepare("DELETE FROM site_like_voters WHERE voter_hash=?")->execute([$hash]);
      $pdo->exec("UPDATE site_likes SET total=GREATEST(total-1,0) WHERE id=1");
      clear_like_cookie();
      $total = (int)$pdo->query("SELECT total FROM site_likes WHERE id=1")->fetchColumn();
      return ['total' => $total, 'liked' => false];
    }

    // toggle (default for the button)
    return $liked ? toggle_like($pdo, 'unlike') : toggle_like($pdo, 'like');
  } catch (Exception $ex) { return ['total' => 0, 'liked' => false]; }
}

// ---------------------------------------------------------------------------
// Emoji reaction bar + presence. Replaces the reference build's PartyKit socket
// with MySQL polling: reactions are broadcast through reaction_events, presence
// through the last_seen column. Emoji artwork is Twemoji (the same files the
// reference loads from jsDelivr), served locally from assets/img/emoji/.
// ---------------------------------------------------------------------------

/** The reaction palette. Emoji must stay byte-identical to what api_react.php accepts. */
function reaction_set(): array {
  return [
    ['emoji' => '👏', 'label' => 'Clap', 'file' => '1f44f'],
    ['emoji' => '🔥', 'label' => 'Fire', 'file' => '1f525'],
    ['emoji' => '🤍', 'label' => 'Love', 'file' => '1f90d'],
  ];
}

/** Emoji shown on the bar's toggle button. */
function reaction_toggle_emoji(): array {
  return ['emoji' => '🎉', 'label' => 'React', 'file' => '1f389'];
}

function react_allowed(string $emoji): bool {
  foreach (reaction_set() as $r) { if ($r['emoji'] === $emoji) return true; }
  return false;
}

/** Session id is client-generated; keep it URL/paste-safe before it reaches SQL. */
function clean_session_id(string $s): string {
  $s = preg_replace('/[^A-Za-z0-9_-]/', '', $s);
  return substr((string)$s, 0, 64);
}

function ensure_reaction_tables(?PDO $pdo): void {
  if (!$pdo) return;
  // emoji columns are utf8mb4_bin: the default ci collation treats distinct emoji as equal
  $pdo->exec("CREATE TABLE IF NOT EXISTS reactions (
    emoji VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin PRIMARY KEY,
    total INT NOT NULL DEFAULT 0
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $pdo->exec("CREATE TABLE IF NOT EXISTS reaction_events (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    emoji VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    session_id VARCHAR(64) NOT NULL DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $pdo->exec("CREATE TABLE IF NOT EXISTS presence (
    session_id VARCHAR(64) PRIMARY KEY,
    last_seen TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $ins = $pdo->prepare("INSERT IGNORE INTO reactions (emoji,total) VALUES (?,0)");
  foreach (reaction_set() as $r) { $ins->execute([$r['emoji']]); }
}

function touch_presence(?PDO $pdo, string $session): void {
  if (!$pdo || $session === '') return;
  try {
    $pdo->prepare("INSERT INTO presence (session_id,last_seen) VALUES (?,NOW())
                   ON DUPLICATE KEY UPDATE last_seen=NOW()")->execute([$session]);
  } catch (Exception $ex) {}
}

/** Visitors seen in the last 20 seconds (includes the current one). */
function presence_count(?PDO $pdo): int {
  if (!$pdo) return 1;
  try {
    ensure_reaction_tables($pdo);
    return max(1, (int)$pdo->query("SELECT COUNT(*) FROM presence WHERE last_seen >= NOW() - INTERVAL 20 SECOND")->fetchColumn());
  } catch (Exception $ex) { return 1; }
}

function react_counts(?PDO $pdo): array {
  if (!$pdo) return [];
  try {
    $out = [];
    foreach ($pdo->query("SELECT emoji,total FROM reactions") as $r) { $out[$r['emoji']] = (int)$r['total']; }
    return $out;
  } catch (Exception $ex) { return []; }
}

/** Record one reaction. Returns the new event id so the sender can skip its own echo. */
function react_send(?PDO $pdo, string $emoji, string $session): array {
  if (!$pdo || !react_allowed($emoji)) return ['ok' => false];
  try {
    ensure_reaction_tables($pdo);
    $pdo->prepare("INSERT INTO reactions (emoji,total) VALUES (?,1)
                   ON DUPLICATE KEY UPDATE total=total+1")->execute([$emoji]);
    $pdo->prepare("INSERT INTO reaction_events (emoji,session_id) VALUES (?,?)")->execute([$emoji, $session]);
    $id = (int)$pdo->lastInsertId(); // read before touch_presence, whose upsert resets it
    touch_presence($pdo, $session);
    return ['ok' => true, 'id' => $id];
  } catch (Exception $ex) { return ['ok' => false]; }
}

/** Poll: refresh presence, hand back new events, the cursor and the totals. */
function react_poll(?PDO $pdo, int $since, string $session): array {
  if (!$pdo) return ['ok' => false, 'events' => [], 'last' => $since, 'present' => 1, 'counts' => []];
  try {
    ensure_reaction_tables($pdo);
    touch_presence($pdo, $session);
    // prune closed tabs and replayed reactions occasionally instead of every poll
    if (random_int(1, 20) === 1) {
      $pdo->exec("DELETE FROM presence WHERE last_seen < NOW() - INTERVAL 2 MINUTE");
      $pdo->exec("DELETE FROM reaction_events WHERE created_at < NOW() - INTERVAL 5 MINUTE");
    }
    $last = (int)$pdo->query("SELECT COALESCE(MAX(id),0) FROM reaction_events")->fetchColumn();
    // $since = 0 means "first poll" — sync the cursor without replaying history
    $events = [];
    if ($since > 0 && $last > $since) {
      $st = $pdo->prepare("SELECT id,emoji,session_id FROM reaction_events WHERE id > ? ORDER BY id ASC LIMIT 40");
      $st->execute([$since]);
      $events = $st->fetchAll();
    }
    return [
      'ok' => true,
      'events' => $events,
      'last' => $last,
      'present' => max(1, (int)$pdo->query("SELECT COUNT(*) FROM presence WHERE last_seen >= NOW() - INTERVAL 20 SECOND")->fetchColumn()),
      'counts' => react_counts($pdo),
    ];
  } catch (Exception $ex) {
    return ['ok' => false, 'events' => [], 'last' => $since, 'present' => 1, 'counts' => []];
  }
}
