<?php
// CLI tests for lib/admin.php. DB changes run inside a transaction and roll back.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require __DIR__ . '/../lib/helpers.php';
require __DIR__ . '/../lib/database.php';
require __DIR__ . '/../lib/admin.php';

$pdo = db_connect();
if (!$pdo) { fwrite(STDERR, "no DB connection\n"); exit(1); }

$pass = 0;
$fail = 0;
function t(string $name, bool $cond): void {
  global $pass, $fail;
  if ($cond) { $pass++; echo "PASS  $name\n"; }
  else { $fail++; echo "FAIL  $name\n"; }
}

$fixture = ['first' => 'Test', 'last' => 'User', 'middle' => 'Mid', 'likes' => 'Chess'];
$fixtureBlob = admin_answers_blob($fixture);
$beforeIds = array_map('intval', $pdo->query('SELECT id FROM guestbook ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));

$pdo->beginTransaction();
try {
  t('normalize_case', admin_normalize("  Edsiel  ") === 'edsiel');
  t('normalize_whitespace', admin_normalize("  Video   Games ") === 'videogames');
  t('normalize_punctuation', admin_normalize(" Video-Games! ") === 'videogames');
  t('blob_order',
    admin_answers_blob(['first' => 'Test', 'last' => 'User', 'middle' => 'Mid', 'likes' => 'Chess']) === 'test|user|mid|chess'
    && admin_answers_blob([]) === '|||');

  $pdo->prepare('INSERT INTO admin_users(username, password_hash) VALUES(?, ?)')
      ->execute(['__test__', password_hash($fixtureBlob, PASSWORD_DEFAULT)]);

  t('verify_exact_true', admin_verify_answers($pdo, $fixture, '__test__') === true);
  t('verify_variation_true', admin_verify_answers($pdo, [
    'first' => ' TEST ', 'last' => 'user', 'middle' => 'MID', 'likes' => 'Chess  ',
  ], '__test__') === true);
  t('verify_wrong_false', admin_verify_answers($pdo, array_merge($fixture, ['middle' => 'Nope']), '__test__') === false);
  t('verify_unknown_user_false', admin_verify_answers($pdo, $fixture, 'nobody') === false);

  $pdo->prepare("INSERT INTO guestbook(name, message, color) VALUES('test', ?, 'lime')")->execute(['<b>t1</b>']);
  $id1 = (int)$pdo->lastInsertId();
  $pdo->prepare("INSERT INTO guestbook(name, message, color) VALUES('test', ?, 'lime')")->execute(['t2']);
  $id2 = (int)$pdo->lastInsertId();

  t('notes_newest_first', ((int)(admin_notes($pdo)[0]['id'] ?? 0)) === $id2);

  t('delete_note_true', admin_delete_note($pdo, $id1) === true && !in_array($id1, array_column(admin_notes($pdo), 'id'), true));
  t('delete_missing_false', admin_delete_note($pdo, 999999999) === false);
  t('delete_all_count_and_empty', admin_delete_all_notes($pdo) >= 1 && admin_notes($pdo) === []);
} finally {
  $pdo->rollBack();
}

$afterIds = array_map('intval', $pdo->query('SELECT id FROM guestbook ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
t('rollback_restores_existing', $afterIds === $beforeIds);

echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
