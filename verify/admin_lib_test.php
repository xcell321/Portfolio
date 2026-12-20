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

$beforeIds = array_map('intval', $pdo->query('SELECT id FROM guestbook ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));

$testPassword = 'correct horse battery staple';
$testHash = password_hash($testPassword, PASSWORD_DEFAULT);
putenv('ADMIN_PASSWORD_HASH=' . $testHash);
t('password_exact_true', admin_verify_password($testPassword) === true);
t('password_wrong_false', admin_verify_password('not the password') === false);
putenv('ADMIN_PASSWORD_HASH=not-a-valid-hash');
t('password_malformed_false', admin_verify_password($testPassword) === false);
putenv('ADMIN_PASSWORD_HASH=');
t('password_missing_false', admin_verify_password($testPassword) === false);
putenv('ADMIN_PASSWORD_HASH=' . $testHash);

$pdo->beginTransaction();
try {
  $pdo->prepare("INSERT INTO guestbook(name, message, color) VALUES('test', ?, 'lime')")->execute(['<b>t1</b>']);
  $id1 = (int)$pdo->lastInsertId();
  $pdo->prepare("INSERT INTO guestbook(name, message, color) VALUES('test', ?, 'lime')")->execute(['t2']);
  $id2 = (int)$pdo->lastInsertId();

  t('notes_newest_first', ((int)(admin_notes($pdo)[0]['id'] ?? 0)) === $id2);

  $deleted = admin_delete_note($pdo, $id1);
  $afterDeleteIds = array_map('intval', array_column(admin_notes($pdo), 'id'));
  t('delete_note_true', $deleted === true && !in_array($id1, $afterDeleteIds, true));
  t('delete_missing_false', admin_delete_note($pdo, 999999999) === false);
  t('delete_all_count_and_empty', admin_delete_all_notes($pdo) >= 1 && admin_notes($pdo) === []);
} finally {
  $pdo->rollBack();
}

$afterIds = array_map('intval', $pdo->query('SELECT id FROM guestbook ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
t('rollback_restores_existing', $afterIds === $beforeIds);

echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
