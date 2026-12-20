<?php
// Rebuild data/knowledge_index.json from the site's own tokens + DB content.
// CLI only:
//   C:\xampp\php\php.exe tools/build_knowledge_index.php
//   C:\xampp\php\php.exe tools/build_knowledge_index.php --list

if (PHP_SAPI !== 'cli') {
  http_response_code(403);
  exit("CLI only\n");
}

require __DIR__ . '/../lib/env.php';
require __DIR__ . '/../lib/tokens.php';
require __DIR__ . '/../lib/database.php';
require __DIR__ . '/../lib/content.php';
require __DIR__ . '/../lib/knowledge.php';

$args = $argv ?? [];
$listOnly = in_array('--list', $args, true);
$force = in_array('--force', $args, true);
$pdo = db_connect();
if (!$listOnly) {
  if (!$pdo) {
    fwrite(STDERR, "DB unavailable: refusing to rebuild the committed index from fallback content (use --list to preview only).\n");
    exit(1);
  }
  if (!knowledge_db_ready($pdo) || (!$force && !knowledge_db_has_content($pdo))) {
    fwrite(STDERR, "DB content tables are unavailable or empty; pass --force to override.\n");
    exit(1);
  }
}
$collect = knowledge_collect($pdo);
$chunks = $collect['chunks'];
$excluded = $collect['excluded'];

echo 'DB: ' . ($pdo ? 'connected' : 'fallback (no DB)') . "\n";
echo 'Chunks: ' . count($chunks) . "\n";
echo 'Excluded placeholders: ' . count($excluded) . "\n";
foreach ($excluded as $x) {
  echo '  - [' . $x['type'] . '] ' . $x['title'] . ' — ' . $x['reason'] . "\n";
}

if ($listOnly) {
  foreach ($chunks as $i => $c) {
    echo "\n[" . ($i + 1) . '] ' . $c['id'] . ' — ' . $c['title'] . "\n";
    echo $c['text'] . "\n";
  }
  exit(0);
}

$key = knowledge_embed_key();
if ($key === '') {
  fwrite(STDERR, "Embedding key missing: set GEMINI_API_KEY (or AI_API_KEY) in .env.\n");
  exit(1);
}

$lockFile = portfolio_cache_file('knowledge_refresh.lock');
$lock = $lockFile !== null ? @fopen($lockFile, 'c') : null;
if ($lockFile !== null && !$lock) {
  fwrite(STDERR, "Could not open the knowledge refresh lock.\n");
  exit(1);
}
if ($lock) @flock($lock, LOCK_EX);
try {
  $index = knowledge_index_build($pdo, $key, $chunks);
  if (!is_array($index)) {
    fwrite(STDERR, "Embedding failed; committed index left unchanged.\n");
    exit(1);
  }
  if (!knowledge_index_write($index)) {
    fwrite(STDERR, "Could not write data/knowledge_index.json (check folder permissions).\n");
    exit(1);
  }
} finally {
  if ($lock) { @flock($lock, LOCK_UN); fclose($lock); }
}

echo 'Model: ' . $index['embedding_model'] . "\n";
echo 'Source hash: ' . $index['source_hash'] . "\n";
echo 'Wrote data/knowledge_index.json (' . count($index['chunks']) . " chunks)\n";
