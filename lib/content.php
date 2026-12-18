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
  $w = strtolower(trim($word));
  if ($w === '') return [];
  $out = [];
  foreach ($projects as $p) {
    $tags = array_map(static fn($t) => strtolower(trim($t)), explode(',', (string)($p['tags'] ?? '')));
    if (!in_array($w, $tags, true)) continue;
    $img = trim((string)($p['image'] ?? ''));
    if ($img === '' || !is_file(__DIR__ . '/../' . $img)) continue;
    $out[] = ['title' => (string)($p['title'] ?? ''), 'img' => $img, 'url' => trim((string)($p['live_url'] ?? ''))];
    if (count($out) >= $max) break;
  }
  return $out;
}

