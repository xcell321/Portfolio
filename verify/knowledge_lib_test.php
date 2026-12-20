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

echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
