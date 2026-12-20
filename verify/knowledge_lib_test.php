<?php
// CLI tests for lib/knowledge.php: chunking, placeholder filter, cosine + threshold.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require __DIR__ . '/../lib/env.php';
require __DIR__ . '/../lib/tokens.php';
require __DIR__ . '/../lib/database.php';
require __DIR__ . '/../lib/content.php';
require __DIR__ . '/../lib/knowledge.php';

$pass = 0;
$fail = 0;
function t(string $name, bool $cond): void {
  global $pass, $fail;
  if ($cond) { $pass++; echo "PASS  $name\n"; }
  else { $fail++; echo "FAIL  $name\n"; }
}

$pdo = db_connect();
$collect = knowledge_collect($pdo);
$chunks = $collect['chunks'];
$excluded = $collect['excluded'];
$ids = array_column($chunks, 'id');

$tokenChunks = knowledge_token_chunks();
t('token_chunks_have_shape', count($tokenChunks) > 0 && !array_filter($tokenChunks, fn($c) => !isset($c['id'], $c['title'], $c['text']) || trim($c['text']) === ''));
t('chunks_have_shape', !array_filter($chunks, fn($c) => !isset($c['id'], $c['title'], $c['text']) || trim($c['text']) === ''));
t('chunk_ids_unique', count($ids) === count(array_unique($ids)));
t('placeholder_rows_reported', !array_filter($excluded, fn($x) => !isset($x['type'], $x['title'], $x['reason']) || $x['reason'] === ''));
t('placeholder_title_reason', knowledge_placeholder_reason(['title' => 'Project Beta'], 'live_url') !== ''
  && knowledge_placeholder_reason(['title' => 'Project Gamma'], 'live_url') !== ''
  && knowledge_placeholder_reason(['title' => 'Project Delta'], 'live_url') !== ''
  && knowledge_placeholder_reason(['title' => 'Sample Certificate 2'], 'verify_url') !== '');
t('placeholder_text_reason', knowledge_placeholder_reason(['title' => 'Real title', 'desc' => 'Tell me what to add here'], 'live_url') !== '');
t('real_row_not_placeholder', knowledge_placeholder_reason(['title' => 'Networking Basics', 'desc' => 'A real credential', 'live_url' => '#'], 'verify_url') === '');

$hash1 = knowledge_source_hash($chunks);
$changed = $chunks;
$last = count($changed) - 1;
$changed[$last]['text'] .= ' changed';
t('source_hash_changes', $hash1 !== knowledge_source_hash($changed));

$fake = [
  ['id' => 'a', 'title' => 'A', 'text' => 'A', 'vector' => [1.0, 0.0, 0.0]],
  ['id' => 'b', 'title' => 'B', 'text' => 'B', 'vector' => [0.8, 0.6, 0.0]],
  ['id' => 'c', 'title' => 'C', 'text' => 'C', 'vector' => [0.0, 1.0, 0.0]],
];
$q = [1.0, 0.0, 0.0];
t('cosine_identical_is_one', abs(knowledge_cosine([1, 2, 3], [1, 2, 3]) - 1.0) < 1e-9);
t('cosine_orthogonal_is_zero', abs(knowledge_cosine([1, 0], [0, 1])) < 1e-9);
t('cosine_dim_mismatch_zero', knowledge_cosine([1, 0], [1, 0, 0]) === 0.0);
$top = knowledge_select_chunks($fake, $q, 4, 0.60);
t('nearest_chunk_ranks_first', count($top) === 2 && $top[0]['id'] === 'a' && $top[1]['id'] === 'b');
t('below_threshold_returns_empty', knowledge_select_chunks($fake, [0.0, 0.0, 1.0], 4, 0.60) === []);
t('invalid_index_vectors_rejected', !knowledge_index_valid([
  'source_hash' => 'x', 'embedding_model' => 'm',
  'chunks' => [['id' => 'a', 'title' => 'A', 'text' => 'A', 'vector' => []]],
]));
t('associative_vector_rejected', !knowledge_valid_vector(['x' => 1.0, 'y' => 0.0]));
t('valid_vector_accepted', knowledge_valid_vector([1.0, 0.0, -0.5]));
t('empty_index_rejected', !knowledge_index_valid([
  'source_hash' => 'x', 'embedding_model' => 'm', 'chunks' => [],
]));

// N2: partial vectors must not assemble or stamp source_hash
$twoChunks = [
  ['id' => 'c1', 'title' => 'T1', 'text' => 'Body 1'],
  ['id' => 'c2', 'title' => 'T2', 'text' => 'Body 2'],
];
$fullVecs = [
  array_fill(0, KNOWLEDGE_EMBED_DIM, 0.1),
  array_fill(0, KNOWLEDGE_EMBED_DIM, 0.2),
];
$partialVecs = [
  array_fill(0, KNOWLEDGE_EMBED_DIM, 0.1),
];
$assembledFull = knowledge_index_assemble($twoChunks, $fullVecs, 'gemini-embedding-001');
t('n2_full_vectors_assemble', is_array($assembledFull) && count($assembledFull['chunks']) === 2 && !empty($assembledFull['source_hash']));
t('n2_partial_vectors_rejected', knowledge_index_assemble($twoChunks, $partialVecs, 'gemini-embedding-001') === null);

// N3: stale or DB-down web chat path serves existing valid index (degraded), never null
$n3NoDb = knowledge_index_current(null, '', false, false);
t('n3_db_down_serves_existing_index', is_array($n3NoDb) && !empty($n3NoDb['chunks']) && !empty($n3NoDb['stale']));
$n3Web = knowledge_index_current($pdo, 'dummy-key', false, false);
t('n3_web_chat_serves_existing_index', is_array($n3Web) && !empty($n3Web['chunks']));

echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
