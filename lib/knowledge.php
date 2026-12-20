<?php
// Auto-knowledge RAG: build chunks from site content, embed with Gemini, cache and select context.
// No SSE, no HTTP response. Every failure returns empty/null so chat falls back to the static prompt.

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/tokens.php';
require_once __DIR__ . '/content.php';

// 768 keeps the committed JSON small while staying in Gemini embedding's supported range.
const KNOWLEDGE_EMBED_DIM = 768;
// Gemini embeddings place relevant paraphrases around 0.65-0.85 and unrelated text near 0.2-0.5.
const KNOWLEDGE_MIN_SIMILARITY = 0.60;
const KNOWLEDGE_TOP_K = 3;
// Bounds for inline rebuilds triggered by a visitor chat request.
const KNOWLEDGE_WEB_BUILD_DEADLINE = 15.0;
const KNOWLEDGE_SEQUENTIAL_FALLBACK_MAX = 5;
const KNOWLEDGE_INDEX_MAX_BYTES = 5242880;
const KNOWLEDGE_INDEX_MAX_CHUNKS = 5000;

function knowledge_slug(string $text): string {
  return trim(strtolower((string)preg_replace('/[^a-z0-9]+/i', '-', $text)), '-');
}

function knowledge_valid_vector($v): bool {
  if (!is_array($v) || !$v || !array_is_list($v)) return false;
  foreach ($v as $n) {
    if (!is_numeric($n) || !is_finite((float)$n)) return false;
  }
  return true;
}

function knowledge_placeholder_reason(array $row, string $urlKey): string {
  $title = trim((string)($row['title'] ?? ''));
  if (preg_match('/^(?:Project (?:Beta|Gamma|Delta)|Sample Certificate \d+)$/i', $title)) {
    return 'starter placeholder title';
  }
  $text = implode(' ', array_filter([
    (string)($row['title'] ?? ''),
    (string)($row['desc'] ?? ''),
    (string)($row['long_desc'] ?? ''),
  ]));
  if (preg_match('/(?:^|\b)(?:sample project\.|tell me what to add here|every description is yours to edit|sample project for a client portfolio)/i', $text)) {
    return 'starter placeholder text';
  }
  return '';
}

function knowledge_token_chunks(): array {
  $chunks = [];
  $name = trim((string)token('owner_name', ''));
  $profile = [];
  $add = function (string $label, $value) use (&$profile): void {
    if (is_array($value)) $value = implode(' ', array_map('strval', $value));
    $value = trim((string)$value);
    if ($value !== '') $profile[] = $label . ': ' . $value;
  };

  $add('Name', token('owner_name'));
  $add('First name', token('first_name'));
  $add('Role', token('role'));
  $add('Also describes himself as', token('hero.sub_role'));
  $add('Location', token('location'));
  $add('From', token('hero.sub_place'));
  $add('Tagline', token('tagline'));

  $heroLine = trim(implode(' ', array_filter([
    trim((string)token('hero.line1')),
    trim((string)token('hero.line2')),
    trim((string)token('hero.line3')),
    trim(implode(' ', array_map('strval', (array)token('hero.rot', [])))),
  ])));
  $add('Hero headline', $heroLine);
  $add('Hero description', token('hero.desc'));
  $add('Availability', token('hero.badge'));
  $add('GitHub', token('social.github'));
  $add('LinkedIn', token('social.linkedin'));
  $add('Facebook', token('social.facebook'));

  $stats = [];
  foreach ((array)token('stats', []) as $st) {
    if (!is_array($st)) continue;
    $num = trim((string)($st['num'] ?? ''));
    $label = trim((string)($st['label'] ?? ''));
    if ($num !== '' && $label !== '') $stats[] = $num . ' ' . $label;
  }
  if ($stats) $add('Portfolio stats', implode('; ', $stats));
  if ($profile) {
    $chunks[] = ['id' => 'profile', 'title' => 'Profile: ' . ($name !== '' ? $name : 'Site owner'), 'text' => implode("\n", $profile)];
  }

  $about = [];
  foreach (['about.title', 'about.lead'] as $k) {
    $v = trim((string)token($k));
    if ($v !== '') $about[] = $v;
  }
  for ($i = 1; $i <= 3; $i++) {
    $ct = trim((string)token('about.card' . $i . '_title'));
    $cd = trim((string)token('about.card' . $i . '_desc'));
    if ($ct !== '' || $cd !== '') $about[] = ($ct !== '' ? $ct . ': ' : '') . $cd;
  }
  $skillsUpdated = trim((string)token('about.skills_updated'));
  if ($skillsUpdated !== '') $about[] = 'Skills update: ' . $skillsUpdated;
  if ($about) {
    $chunks[] = ['id' => 'about', 'title' => 'About ' . (trim((string)token('first_name')) ?: 'Edsiel'), 'text' => implode("\n", $about)];
  }

  $services = array_values(array_filter(array_map(static fn($v) => trim((string)$v), (array)token('services', []))));
  if ($services) {
    $chunks[] = ['id' => 'services', 'title' => 'Services offered', 'text' => "Services Edsiel offers:\n- " . implode("\n- ", $services)];
  }

  $skillLines = [];
  foreach ((array)token('skills', []) as $row) {
    if (!is_array($row)) continue;
    $area = trim((string)($row[0] ?? ''));
    if ($area === '') continue;
    $line = $area;
    $tools = trim((string)($row[1] ?? ''));
    $desc = trim((string)($row[2] ?? ''));
    if ($tools !== '') $line .= ': ' . $tools;
    if ($desc !== '') $line .= ' — ' . $desc;
    $skillLines[] = $line;
  }
  if ($skillLines) {
    $chunks[] = ['id' => 'skills', 'title' => 'Skills', 'text' => "Edsiel's skills:\n- " . implode("\n- ", $skillLines)];
  }

  $toolLines = [];
  $toolkit = array_values(array_filter(array_map(static fn($v) => trim((string)$v), (array)token('toolkit', []))));
  if ($toolkit) $toolLines[] = 'Daily toolkit: ' . implode(', ', $toolkit) . '.';
  $notes = [];
  foreach ((array)token('tech_notes', []) as $k => $v) {
    $k = trim((string)$k);
    $v = trim((string)$v);
    if ($k !== '' && $v !== '') $notes[] = '- ' . $k . ': ' . $v;
  }
  if ($notes) $toolLines[] = "Skill notes:\n" . implode("\n", $notes);
  if ($toolLines) {
    $chunks[] = ['id' => 'toolkit', 'title' => 'Toolkit & skill notes', 'text' => implode("\n", $toolLines)];
  }

  $contact = [];
  $addContact = function (string $label, $value) use (&$contact): void {
    $value = trim((string)$value);
    if ($value !== '') $contact[] = $label . ': ' . $value;
  };
  $addContact('Email', token('email'));
  $addContact('Phone', token('phone'));
  $addContact('Location', token('location'));
  $addContact('Availability', token('contact.avail'));
  $addContact('Remote', token('contact.remote'));
  $addContact('Currently', token('contact.now'));
  $addContact('Contact note', token('contact.lead'));
  if ($contact) $chunks[] = ['id' => 'contact', 'title' => 'Contact & availability', 'text' => implode("\n", $contact)];

  $workLines = [];
  foreach (['work.title', 'work.lead'] as $k) {
    $v = trim((string)token($k));
    if ($v !== '') $workLines[] = $v;
  }
  if ($workLines) $chunks[] = ['id' => 'work-overview', 'title' => 'Selected work overview', 'text' => implode("\n", $workLines)];

  return $chunks;
}

function knowledge_collect(?PDO $pdo): array {
  $chunks = knowledge_token_chunks();
  $excluded = [];
  $seenIds = [];
  $uniqueId = static function (string $base) use (&$seenIds): string {
    $n = ($seenIds[$base] ?? 0) + 1;
    $seenIds[$base] = $n;
    return $n === 1 ? $base : $base . ':' . $n;
  };

  $projectSummaries = [];
  foreach (get_projects($pdo) as $p) {
    $title = trim((string)($p['title'] ?? ''));
    $reason = knowledge_placeholder_reason($p, 'live_url');
    if ($title === '') $reason = $reason ?: 'missing title';
    if ($reason !== '') {
      $excluded[] = ['type' => 'project', 'title' => $title !== '' ? $title : '(untitled)', 'reason' => $reason];
      continue;
    }
    $summary = trim((string)($p['desc'] ?? ($p['summary'] ?? '')));
    $projectSummaries[] = $summary !== '' ? ($title . ' — ' . $summary) : $title;
    $lines = ['Project: ' . $title];
    foreach ([
      'Role' => $p['role'] ?? '',
      'Year' => $p['year'] ?? '',
      'Summary' => $summary,
      'Details' => $p['long_desc'] ?? '',
      'Tech stack' => $p['tags'] ?? '',
      'Live URL' => $p['live_url'] ?? '',
    ] as $label => $v) {
      $v = trim((string)$v);
      if ($v !== '') $lines[] = $label . ': ' . $v;
    }
    $chunks[] = [
      'id' => $uniqueId('project:' . knowledge_slug($title)),
      'title' => 'Project: ' . $title,
      'text' => implode("\n", $lines),
    ];
  }
  if ($projectSummaries) {
    $overviewLine = "Edsiel's shipped and selected projects:\n- " . implode("\n- ", $projectSummaries);
    foreach ($chunks as &$c) {
      if ($c['id'] === 'work-overview') {
        $c['text'] .= "\n" . $overviewLine;
        break;
      }
    }
    unset($c);
  }

  $timeline = get_timeline($pdo);
  foreach ($timeline as $i => $t) {
    if (!is_array($t)) continue;
    $year = trim((string)($t['year'] ?? ''));
    $title = trim((string)($t['title'] ?? ''));
    $desc = trim((string)($t['desc'] ?? ''));
    $tags = trim((string)($t['tags'] ?? ''));
    if ($title === '' && $desc === '') continue;
    $lines = ['Journey milestone: ' . ($title !== '' ? $title : $year)];
    if ($year !== '') $lines[] = 'Year: ' . $year;
    if ($desc !== '') $lines[] = 'Details: ' . $desc;
    if ($tags !== '') $lines[] = 'Tags: ' . $tags;
    $chunks[] = [
      'id' => 'timeline:' . ($year !== '' ? $year : 'entry') . ':' . knowledge_slug($title) . ':' . $i,
      'title' => 'Journey: ' . ($title !== '' ? $title : $year),
      'text' => implode("\n", $lines),
    ];
  }

  foreach (get_certs($pdo) as $c) {
    $title = trim((string)($c['title'] ?? ''));
    $reason = knowledge_placeholder_reason($c, 'verify_url');
    if ($title === '') $reason = $reason ?: 'missing title';
    if ($reason !== '') {
      $excluded[] = ['type' => 'certificate', 'title' => $title !== '' ? $title : '(untitled)', 'reason' => $reason];
      continue;
    }
    $lines = ['Credential: ' . $title];
    foreach ([
      'Issuer' => $c['org'] ?? '',
      'Date' => $c['date'] ?? '',
      'Verify URL' => $c['verify_url'] ?? '',
    ] as $label => $v) {
      $v = trim((string)$v);
      if ($v !== '') $lines[] = $label . ': ' . $v;
    }
    $chunks[] = [
      'id' => $uniqueId('cert:' . knowledge_slug($title)),
      'title' => 'Credential: ' . $title,
      'text' => implode("\n", $lines),
    ];
  }

  return ['chunks' => $chunks, 'excluded' => $excluded];
}

function knowledge_chunks(?PDO $pdo): array {
  return knowledge_collect($pdo)['chunks'];
}

function knowledge_exclusions(?PDO $pdo): array {
  return knowledge_collect($pdo)['excluded'];
}

function knowledge_source_hash(array $chunks, string $model = '', int $dim = KNOWLEDGE_EMBED_DIM): string {
  $texts = [];
  foreach ($chunks as $c) $texts[] = (string)($c['text'] ?? '');
  return hash('sha256', $model . '|' . $dim . "\n" . implode("\n---\n", $texts));
}

function knowledge_embed_base(): string {
  return rtrim((string)env_get('GEMINI_API_BASE', 'https://generativelanguage.googleapis.com/v1beta'), '/');
}

function knowledge_embed_key(): string {
  $key = trim((string)env_get('GEMINI_API_KEY', ''));
  if ($key === '') $key = trim((string)env_get('AI_API_KEY', ''));
  return $key;
}

function knowledge_http_json(string $url, array $headers, $body = null, int $timeout = 8): array {
  if (!function_exists('curl_init')) return ['ok' => false, 'code' => 0, 'body' => ''];
  $ch = curl_init($url);
  if ($ch === false) return ['ok' => false, 'code' => 0, 'body' => ''];
  $opts = [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => $timeout,
    CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
    CURLOPT_HTTPHEADER     => $headers,
  ];
  if ($body !== null) {
    $opts[CURLOPT_POST] = true;
    $opts[CURLOPT_POSTFIELDS] = is_string($body) ? $body : json_encode($body);
    $opts[CURLOPT_HTTPHEADER] = array_merge($headers, ['Content-Type: application/json']);
  }
  curl_setopt_array($ch, $opts);
  $res = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
  curl_close($ch);
  return ['ok' => is_string($res) && $code >= 200 && $code < 300, 'code' => $code, 'body' => is_string($res) ? $res : ''];
}

function knowledge_cache_put_atomic(string $file, array $data): bool {
  $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
  if (!is_string($json)) return false;
  try { $suffix = bin2hex(random_bytes(4)); } catch (Throwable $e) { $suffix = (string)mt_rand(); }
  $tmp = $file . '.tmp.' . getmypid() . '.' . $suffix;
  if (@file_put_contents($tmp, $json, LOCK_EX) !== strlen($json)) { @unlink($tmp); return false; }
  if (@rename($tmp, $file)) return true;
  @unlink($file);
  if (@rename($tmp, $file)) return true;
  @unlink($tmp);
  return false;
}

function knowledge_embed_model(string $key): string {
  $forced = trim((string)env_get('GEMINI_EMBED_MODEL', ''));
  if ($forced !== '' && strtolower($forced) !== 'auto') {
    return (string)preg_replace('#^models/#', '', $forced);
  }
  $cache = portfolio_cache_file('ai_embed_model.json');
  $readCache = static function () use ($cache): string {
    if ($cache === null || !is_file($cache)) return '';
    $j = json_decode((string)@file_get_contents($cache), true);
    if (is_array($j) && !empty($j['model']) && is_string($j['model'])) {
      $ts = (int)($j['ts'] ?? 0);
      $ttl = !empty($j['negative']) ? 300 : 86400;
      if ($ts > 0 && $ts <= time() && (time() - $ts) < $ttl) return (string)$j['model'];
    }
    return '';
  };
  $cached = $readCache();
  if ($cached !== '') return $cached;

  $lockFile = portfolio_cache_file('ai_embed_model.lock');
  $lock = $lockFile !== null ? @fopen($lockFile, 'c') : null;
  if ($lock && !@flock($lock, LOCK_EX)) { fclose($lock); $lock = null; }
  try {
    $cached = $readCache();
    if ($cached !== '') return $cached;

    $best = '';
    $bestScore = null;
    $listed = false;
    $r = knowledge_http_json(knowledge_embed_base() . '/models?pageSize=200', ['x-goog-api-key: ' . $key], null, 10);
    if ($r['ok']) {
      $j = json_decode($r['body'], true);
      if (is_array($j)) $listed = true;
      foreach ((array)($j['models'] ?? []) as $m) {
        $id = (string)preg_replace('#^models/#', '', (string)($m['name'] ?? ''));
        $methods = (array)($m['supportedGenerationMethods'] ?? []);
        if (!in_array('embedContent', $methods, true) && !in_array('batchEmbedContents', $methods, true)) continue;
        if (!preg_match('/embedding/i', $id)) continue;
        $score = 0;
        if (str_starts_with($id, 'gemini-embedding')) $score += 1000;
        if ($id === 'gemini-embedding-001') $score += 200;
        if ($id === 'text-embedding-004') $score += 100;
        if (preg_match('/preview|exp/i', $id)) $score -= 50;
        if ($best === '' || $score > $bestScore) { $best = $id; $bestScore = $score; }
      }
    }
    if ($best === '') $best = 'gemini-embedding-001';
    if ($cache !== null) {
      knowledge_cache_put_atomic($cache, ['model' => $best, 'ts' => time(), 'negative' => !$listed]);
    }
    return $best;
  } finally {
    if ($lock) { @flock($lock, LOCK_UN); fclose($lock); }
  }
}

function knowledge_embed_request(string $text, string $taskType, string $model): array {
  return [
    'model' => 'models/' . $model,
    'content' => ['parts' => [['text' => $text]]],
    'taskType' => $taskType,
    'outputDimensionality' => KNOWLEDGE_EMBED_DIM,
  ];
}

function knowledge_embed_single(string $text, string $taskType, string $model, string $key, int $timeout = 8): ?array {
  $url = knowledge_embed_base() . '/models/' . rawurlencode($model) . ':embedContent';
  $r = knowledge_http_json($url, ['x-goog-api-key: ' . $key], knowledge_embed_request($text, $taskType, $model), $timeout);
  if (!$r['ok']) return null;
  $j = json_decode($r['body'], true);
  $v = $j['embedding']['values'] ?? null;
  return knowledge_valid_vector($v) ? array_map('floatval', array_values($v)) : null;
}

function knowledge_embed_documents(array $texts, string $key, ?string $model = null, ?float $deadline = null): array {
  $texts = array_values(array_map('strval', $texts));
  if (!$texts || $key === '') return [];
  if ($model === null || $model === '') $model = knowledge_embed_model($key);
  if ($model === '') return [];
  $out = [];
  $sequentialLeft = KNOWLEDGE_SEQUENTIAL_FALLBACK_MAX;
  $offset = 0;
  foreach (array_chunk($texts, 100) as $batch) {
    $count = count($batch);
    if ($deadline !== null && microtime(true) >= $deadline) return $out;
    $requests = [];
    foreach ($batch as $t) $requests[] = knowledge_embed_request($t, 'RETRIEVAL_DOCUMENT', $model);
    $url = knowledge_embed_base() . '/models/' . rawurlencode($model) . ':batchEmbedContents';
    $timeout = 30;
    if ($deadline !== null) $timeout = max(1, (int)ceil(min(30.0, $deadline - microtime(true))));
    $r = knowledge_http_json($url, ['x-goog-api-key: ' . $key], ['requests' => $requests], $timeout);
    if ($r['ok']) {
      $j = json_decode($r['body'], true);
      $embs = is_array($j['embeddings'] ?? null) ? $j['embeddings'] : [];
      if (count($embs) === $count) {
        $valid = true;
        $vectors = [];
        foreach ($embs as $e) {
          $v = $e['values'] ?? null;
          if (!knowledge_valid_vector($v)) { $valid = false; break; }
          $vectors[] = array_map('floatval', array_values($v));
        }
        if ($valid) {
          foreach ($vectors as $k => $v) $out[$offset + $k] = $v;
          $offset += $count;
          continue;
        }
      }
      // Wrong count or invalid vectors: fall through to bounded sequential fallback.
    } elseif (in_array((int)$r['code'], [401, 403, 429], true)) {
      // Quota/auth failure: stop instead of hammering sequential quota or writing a partial index.
      return [];
    }
    // Batch unsupported/failed: fall back to a bounded number of sequential calls.
    foreach ($batch as $k => $t) {
      if ($sequentialLeft <= 0) return $out;
      $singleTimeout = 15;
      if ($deadline !== null) {
        $remaining = $deadline - microtime(true);
        if ($remaining <= 0) return $out;
        $singleTimeout = max(1, (int)ceil(min(15.0, $remaining)));
      }
      $sequentialLeft--;
      $v = knowledge_embed_single($t, 'RETRIEVAL_DOCUMENT', $model, $key, $singleTimeout);
      if ($v !== null) $out[$offset + $k] = $v;
    }
    $offset += $count;
  }
  return $out;
}

function knowledge_embed_query(string $text, string $key, string $model): ?array {
  $text = trim($text);
  if ($text === '' || $key === '' || $model === '') return null;
  $cache = function_exists('portfolio_cache_file')
    ? portfolio_cache_file('qembed_' . hash('sha256', $model . '|' . strtolower($text)) . '.json')
    : null;
  $now = time();
  if ($cache !== null && is_file($cache)) {
    $j = json_decode((string)@file_get_contents($cache), true);
    if (is_array($j) && (int)($j['ts'] ?? 0) > $now - 86400 && knowledge_valid_vector($j['v'] ?? null)) {
      return $j['v'];
    }
  }
  $v = knowledge_embed_single($text, 'RETRIEVAL_QUERY', $model, $key, 8);
  if (is_array($v) && $cache !== null) {
    @file_put_contents($cache, json_encode(['ts' => $now, 'v' => $v]), LOCK_EX);
  }
  return $v;
}

function knowledge_index_path(): string {
  return __DIR__ . '/../data/knowledge_index.json';
}

function knowledge_data_dir(): string {
  return dirname(knowledge_index_path());
}

function knowledge_index_read(): ?array {
  $path = knowledge_index_path();
  if (!is_file($path)) return null;
  $size = @filesize($path);
  if (!is_int($size) || $size <= 0 || $size > KNOWLEDGE_INDEX_MAX_BYTES) return null;
  $raw = @file_get_contents($path);
  if (!is_string($raw) || $raw === '') return null;
  $j = json_decode($raw, true);
  return is_array($j) ? $j : null;
}

function knowledge_index_valid(array $j): bool {
  if (empty($j['chunks']) || !is_array($j['chunks']) || count($j['chunks']) > KNOWLEDGE_INDEX_MAX_CHUNKS) return false;
  if (!isset($j['source_hash'], $j['embedding_model'], $j['embedding_dim'])) return false;
  if (!is_string($j['source_hash']) || trim($j['source_hash']) === '') return false;
  if (!is_string($j['embedding_model']) || trim($j['embedding_model']) === '') return false;
  if (!is_int($j['embedding_dim']) && !(is_string($j['embedding_dim']) && ctype_digit($j['embedding_dim']))) return false;
  $dim = (int)$j['embedding_dim'];
  if ($dim !== KNOWLEDGE_EMBED_DIM) return false;
  $ids = [];
  foreach ($j['chunks'] as $c) {
    if (!is_array($c) || !isset($c['id'], $c['title'], $c['text'])) return false;
    if (!is_string($c['id']) || !is_string($c['title']) || !is_string($c['text'])) return false;
    if ($c['id'] === '' || strlen($c['id']) > 200 || strlen($c['title']) > 500 || strlen($c['text']) > 20000) return false;
    if (isset($ids[$c['id']])) return false;
    $ids[$c['id']] = true;
    if (!knowledge_valid_vector($c['vector'] ?? null)) return false;
    if (count($c['vector']) !== $dim) return false;
  }
  return true;
}

function knowledge_index_write(array $payload): bool {
  if (!knowledge_index_valid($payload)) return false;
  $dir = knowledge_data_dir();
  if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) return false;
  if (!is_writable($dir)) return false;
  $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
  if (!is_string($json)) return false;
  $path = knowledge_index_path();
  try { $suffix = bin2hex(random_bytes(4)); } catch (Throwable $e) { $suffix = (string)mt_rand(); }
  $tmp = $dir . '/.knowledge_index.' . getmypid() . '.' . $suffix . '.tmp';
  $written = @file_put_contents($tmp, $json, LOCK_EX);
  if (!is_int($written) || $written !== strlen($json)) { @unlink($tmp); return false; }
  if (@rename($tmp, $path)) return true;
  @unlink($tmp);
  return false;
}

function knowledge_index_assemble(array $chunks, array $vectors, string $model): ?array {
  if (!$chunks || $model === '') return null;
  $out = [];
  foreach ($chunks as $i => $c) {
    $v = $vectors[$i] ?? null;
    if (!knowledge_valid_vector($v)) return null;
    $out[] = [
      'id' => (string)$c['id'],
      'title' => (string)$c['title'],
      'text' => (string)$c['text'],
      'vector' => array_values(array_map('floatval', $v)),
    ];
  }
  if (count($out) !== count($chunks)) return null;
  return [
    'version' => 1,
    'embedding_model' => $model,
    'embedding_dim' => KNOWLEDGE_EMBED_DIM,
    'source_hash' => knowledge_source_hash($chunks, $model, KNOWLEDGE_EMBED_DIM),
    'built_at' => gmdate('c'),
    'chunks' => $out,
  ];
}

function knowledge_index_build(?PDO $pdo, string $key, ?array $chunks = null, ?float $deadline = null): ?array {
  if ($key === '') return null;
  if ($chunks === null) $chunks = knowledge_chunks($pdo);
  if (!$chunks) return null;
  $model = knowledge_embed_model($key);
  if ($model === '') return null;
  $texts = [];
  foreach ($chunks as $c) $texts[] = trim((string)$c['title'] . "\n" . (string)$c['text']);
  $vectors = knowledge_embed_documents($texts, $key, $model, $deadline);
  if (!$vectors) return null;
  return knowledge_index_assemble($chunks, $vectors, $model);
}

/** True when the DB connection is alive and the content tables can be read. */
function knowledge_db_ready(PDO $pdo): bool {
  try {
    foreach (['projects', 'timeline', 'certificates'] as $table) {
      $pdo->query("SELECT 1 FROM `{$table}` LIMIT 1")->fetchColumn();
    }
    return true;
  } catch (Throwable $ex) {
    return false;
  }
}

/** True when every content table exists and holds at least one row. */
function knowledge_db_has_content(PDO $pdo): bool {
  try {
    foreach (['projects', 'timeline', 'certificates'] as $table) {
      $row = $pdo->query("SELECT 1 FROM `{$table}` LIMIT 1")->fetchColumn();
      if ($row === false) return false;
    }
    return true;
  } catch (Throwable $ex) {
    return false;
  }
}

/**
 * Return the current index. Rebuilding costs embedding quota, so only callers that
 * explicitly opt in ($allowRebuild) may trigger a web rebuild; unauthenticated chat
 * must use the committed index (CLI rebuilds it via tools/build_knowledge_index.php).
 */
function knowledge_index_current(?PDO $pdo, string $key, bool $force = false, bool $allowRebuild = false): ?array {
  $existing = knowledge_index_read();
  $existingValid = is_array($existing) && knowledge_index_valid($existing);
  // A DB outage must never rebuild the committed index from fallback content.
  if (!$pdo) {
    if ($existingValid) { $existing['stale'] = true; return $existing; }
    return null;
  }
  // Empty-but-existing tables would replace real chunks with fallback content.
  if (!$force) {
    if (!knowledge_db_has_content($pdo)) {
      if ($existingValid) { $existing['stale'] = true; return $existing; }
      return null;
    }
  } elseif (!knowledge_db_ready($pdo)) {
    if ($existingValid) { $existing['stale'] = true; return $existing; }
    return null;
  }
  try { $chunks = knowledge_chunks($pdo); } catch (Throwable $ex) { $chunks = []; }
  if (!$chunks) {
    if ($existingValid) { $existing['stale'] = true; return $existing; }
    return null;
  }

  if (!$allowRebuild) {
    if (!$existingValid) return null;
    $existingHash = knowledge_source_hash($chunks, (string)$existing['embedding_model'], KNOWLEDGE_EMBED_DIM);
    if (!hash_equals((string)$existing['source_hash'], $existingHash)) {
      $existing['stale'] = true;
    }
    return $existing;
  }

  $model = $key !== '' ? knowledge_embed_model($key) : '';
  if ($model === '' && $existingValid) $model = (string)$existing['embedding_model'];
  $hash = knowledge_source_hash($chunks, $model, KNOWLEDGE_EMBED_DIM);
  if ($existingValid && hash_equals((string)$existing['embedding_model'], $model)
      && hash_equals((string)$existing['source_hash'], $hash)) return $existing;
  if ($key === '') {
    if ($existingValid) { $existing['stale'] = true; return $existing; }
    return null;
  }

  $dir = knowledge_data_dir();
  if (!is_dir($dir)) @mkdir($dir, 0775, true);
  if (!is_dir($dir) || !is_writable($dir)) return $existingValid ? $existing : null;

  $lockFile = portfolio_cache_file('knowledge_refresh.lock');
  if ($lockFile === null) return $existingValid ? $existing : null;
  $lock = @fopen($lockFile, 'c');
  if (!$lock || !@flock($lock, LOCK_EX | LOCK_NB)) {
    if ($lock) fclose($lock);
    return $existingValid ? $existing : null;
  }

  try {
    // Another request may have rebuilt or self-healed the index while we waited.
    $current = knowledge_index_read();
    $currentValid = is_array($current) && knowledge_index_valid($current);
    if ($currentValid && hash_equals((string)$current['embedding_model'], $model)
        && hash_equals((string)$current['source_hash'], $hash)) return $current;

    $cool = portfolio_cache_file('knowledge_refresh_' . substr(md5(__DIR__), 0, 8) . '.json');
    if ($cool !== null && is_file($cool)) {
      $c = json_decode((string)@file_get_contents($cool), true);
      if (is_array($c) && ($c['hash'] ?? '') === $hash && (int)($c['until'] ?? 0) > time()) {
        return $currentValid ? $current : null;
      }
    }
    $deadline = microtime(true) + (PHP_SAPI === 'cli' ? 120.0 : KNOWLEDGE_WEB_BUILD_DEADLINE);
    $built = knowledge_index_build($pdo, $key, $chunks, $deadline);
    if (is_array($built) && knowledge_index_write($built)) {
      if ($cool !== null) @unlink($cool);
      return $built;
    }
    if ($cool !== null) @file_put_contents($cool, json_encode(['hash' => $hash, 'until' => time() + 300]), LOCK_EX);
    return $currentValid ? $current : null;
  } finally {
    @flock($lock, LOCK_UN);
    fclose($lock);
  }
}

function knowledge_cosine(array $a, array $b): float {
  if (!$a || count($a) !== count($b)) return 0.0;
  $a = array_values($a); $b = array_values($b);
  $dot = 0.0; $na = 0.0; $nb = 0.0;
  for ($i = 0, $n = count($a); $i < $n; $i++) {
    $x = (float)$a[$i]; $y = (float)$b[$i];
    $dot += $x * $y; $na += $x * $x; $nb += $y * $y;
  }
  if ($na <= 0.0 || $nb <= 0.0) return 0.0;
  $sim = $dot / (sqrt($na) * sqrt($nb));
  return is_finite($sim) ? $sim : 0.0;
}

function knowledge_select_chunks(array $chunks, array $queryVector, int $top = KNOWLEDGE_TOP_K, float $min = KNOWLEDGE_MIN_SIMILARITY, bool $vectorsValidated = false): array {
  if (!knowledge_valid_vector($queryVector)) return [];
  $scored = [];
  foreach ($chunks as $idx => $c) {
    if (!is_array($c)) continue;
    if (!$vectorsValidated && !knowledge_valid_vector($c['vector'] ?? null)) continue;
    $sim = knowledge_cosine($c['vector'], $queryVector);
    if ($sim < $min) continue;
    $scored[] = [$sim, $idx, $c];
  }
  usort($scored, static fn(array $x, array $y): int => ($y[0] <=> $x[0]) ?: ($x[1] <=> $y[1]));
  $out = [];
  foreach (array_slice($scored, 0, max(0, $top)) as $row) {
    $c = $row[2];
    $out[] = ['id' => (string)($c['id'] ?? ''), 'title' => (string)($c['title'] ?? ''), 'text' => (string)($c['text'] ?? '')];
  }
  return $out;
}
