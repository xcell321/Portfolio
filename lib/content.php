<?php
// Content fetchers + fallback. All SQL lives here, not in index.php.

function fallback_projects(): array {
  return [
    ['id'=>5,'num'=>'01','role'=>'Open Source · Developer Tooling','year'=>'2026','title'=>'reviewer-harness','desc'=>'One harness for every AI coding agent — guardrail rules and skills synced to 8 runtimes.','long_desc'=>'reviewer-harness is a zero-dependency Node.js CLI that writes anti-breakage rules, skills and prompts into each AI coding runtime\'s native format. One config syncs 15 skills and 6 rules to Claude Code, OpenCode, Gemini CLI, Cline and four more, with a secret scan that blocks the sync if a key leaks.','tags'=>'Node.js,JavaScript,CSS','live_url'=>'https://reviewer-harness-landing.vercel.app/','case_url'=>'https://reviewer-harness-landing.vercel.app/','icon'=>'shield','image'=>'assets/img/work/reviewer-harness.webp','image_mobile'=>'assets/img/work/reviewer-harness-mobile.webp'],
    ['id'=>1,'num'=>'02','role'=>'Developer · Full Stack','year'=>'2026','title'=>'Remotee','desc'=>'One remote. Every device. Control it all from your browser.','long_desc'=>'Remotee consolidates control of the devices you use every day into a single browser-based remote. Setup, pairing, and command dispatch share one surface, backed by a PHP, MySQL, CSS, and JavaScript stack designed to stay fast, secure, and easy to maintain.','tags'=>'PHP,MySQL,CSS,JavaScript','live_url'=>'https://remotee.infinityfreeapp.com/','case_url'=>'https://remotee.infinityfreeapp.com/','icon'=>'mobile','image'=>'assets/img/work/remotee.png','image_mobile'=>'assets/img/work/remotee-mobile.png'],
  ];
}

function is_placeholder_project(array $row): bool {
  $title = trim((string)($row['title'] ?? ''));
  if (preg_match('/^Project (?:Beta|Gamma|Delta)$/i', $title)) return true;
  $text = implode(' ', [
    $title,
    (string)($row['desc'] ?? ''),
    (string)($row['long_desc'] ?? ''),
  ]);
  return (bool)preg_match(
    '/(?:dugang\/edit via admin > projects|tanan text imoha ra|showcase para sa client work|sample project\.|tell me what to add here|every description is yours to edit|sample project for a client portfolio)/i',
    $text
  );
}

function get_projects(?PDO $pdo): array {
  if (!$pdo) $rows = fallback_projects();
  else {
    try { $rows = $pdo->query("SELECT * FROM projects ORDER BY sort_order ASC, id ASC")->fetchAll(); }
    catch (Exception $ex) { $rows = []; }
    $rows = array_values(array_filter($rows, static fn(array $r): bool => !is_placeholder_project($r)));
    if (!$rows) $rows = fallback_projects();
  }
  // Only http(s) links may reach the page; anything else becomes "#".
  // Renumber sequentially (01, 02, 03...) so removed rows never leave gaps.
  foreach ($rows as $i => &$r) {
    $r['num'] = sprintf('%02d', $i + 1);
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
  ];
  if (!$pdo) return $fb;
  try { $r = $pdo->query("SELECT * FROM certificates ORDER BY id ASC")->fetchAll(); return $r ?: $fb; }
  catch (Exception $ex) { return $fb; }
}

function get_guestbook(?PDO $pdo, int $limit = 500): array {
  if (!$pdo) return [];
  $limit = max(1, min(500, $limit));
  try { return $pdo->query("SELECT * FROM guestbook ORDER BY id DESC LIMIT " . $limit)->fetchAll(); }
  catch (Exception $ex) { return []; }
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

/**
 * Which shipped projects used a given tech word — derived from project tags, never authored.
 * Matching is exact and case-insensitive: the tag list is the contract. Containment was the
 * first idea and it lied — "Tailwind CSS" matched a plain "CSS" tag and claimed a project
 * used Tailwind. A word with no matching tag still gets its note, just no shots.
 * Only rows with a real screenshot file come back.
 *
 * @return list<array{title:string, img:string, url:string}>
 */
function tech_usage(string $word, array $projects, int $max = 2): array {
  static $tagMemo = [], $fileMemo = [], $resultMemo = [];
  $w = strtolower(trim($word));
  if ($w === '') return [];
  $key = $w . '|' . $max . '|' . count($projects) . '|' . (string)($projects[0]['id'] ?? '') . '|' . (string)($projects[0]['title'] ?? '');
  if (isset($resultMemo[$key])) return $resultMemo[$key];
  $out = [];
  foreach ($projects as $p) {
    $rawTags = (string)($p['tags'] ?? '');
    if (!isset($tagMemo[$rawTags])) {
      $tagMemo[$rawTags] = array_map(static fn($t) => strtolower(trim($t)), explode(',', $rawTags));
    }
    if (!in_array($w, $tagMemo[$rawTags], true)) continue;
    $img = trim((string)($p['image'] ?? ''));
    if ($img === '') continue;
    if (!isset($fileMemo[$img])) $fileMemo[$img] = is_file(__DIR__ . '/../' . $img);
    if (!$fileMemo[$img]) continue;
    $out[] = ['title' => (string)($p['title'] ?? ''), 'img' => $img, 'url' => trim((string)($p['live_url'] ?? ''))];
    if (count($out) >= $max) break;
  }
  $resultMemo[$key] = $out;
  return $out;
}

