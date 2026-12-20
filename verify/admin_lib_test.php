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

// env_get falls back to $_ENV and $_SERVER when getenv() is empty (e.g. putenv disabled)
$_ENV['TEST_ENV_ONLY'] = 'from_env';
t('env_get_falls_back_to_env', env_get('TEST_ENV_ONLY') === 'from_env');
unset($_ENV['TEST_ENV_ONLY']);
$_SERVER['TEST_SERVER_ONLY'] = 'from_server';
t('env_get_falls_back_to_server', env_get('TEST_SERVER_ONLY') === 'from_server');
unset($_SERVER['TEST_SERVER_ONLY']);

// db_config reads DB_* via env_get() even when only $_ENV/$_SERVER is populated
$origPort = getenv('DB_PORT');
if ($origPort === false || $origPort === '') {
  $_ENV['DB_PORT'] = '3307';
  $cfg = db_config();
  t('db_config_uses_env_get_fallback', ($cfg['port'] ?? '') === '3307');
  unset($_ENV['DB_PORT']);
} else {
  t('db_config_uses_env_get_fallback', (db_config()['port'] ?? '') === $origPort);
}

// client_ip ignores X-Forwarded-For unless REMOTE_ADDR is in TRUSTED_PROXIES
$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.2';
$_ENV['TRUSTED_PROXIES'] = '';
t('client_ip_ignores_untrusted_xff', client_ip() === '203.0.113.10');
$_ENV['TRUSTED_PROXIES'] = '203.0.113.0/24';
t('client_ip_honors_trusted_xff', client_ip() === '198.51.100.2');
unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_X_FORWARDED_FOR'], $_ENV['TRUSTED_PROXIES']);
t('private_rate_dir_writable', ($rd = portfolio_private_dir('rate')) !== null && is_writable($rd));
t('private_data_fallback_rejects_arbitrary_root', _portfolio_dir_usable(dirname(__DIR__) . '/lib', true) === null);

echo "$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
