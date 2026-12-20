<?php
// Retention cleanup:
//   - deletes contact messages from `messages` older than 12 months
//   - removes security.log lines older than 90 days
// CLI only. Run from the project root:
//   C:\xampp\php\php.exe bin\cleanup.php
// Schedule monthly/quarterly with Windows Task Scheduler or cron.

if (PHP_SAPI !== 'cli') {
  http_response_code(403);
  exit("CLI only\n");
}

require __DIR__ . '/../lib/env.php';
require __DIR__ . '/../lib/database.php';

$pdo = db_connect();
if (!$pdo) {
  fwrite(STDERR, "Database connection failed.\n");
  exit(1);
}

$deletedMsgs = 0;
try {
  $st = $pdo->prepare("DELETE FROM messages WHERE created_at < NOW() - INTERVAL 12 MONTH");
  $st->execute();
  $deletedMsgs = $st->rowCount();
} catch (Throwable $ex) {
  fwrite(STDERR, "Messages cleanup failed: " . $ex->getMessage() . "\n");
  exit(1);
}

$removed = 0;
$kept = 0;
$logDir = portfolio_private_dir('logs');
$log = $logDir === null ? null : $logDir . DIRECTORY_SEPARATOR . 'security.log';
if ($log !== null && is_file($log)) {
  $lines = file($log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
  if (is_array($lines)) {
    $cutoff = time() - 90 * 86400;
    $out = [];
    foreach ($lines as $line) {
      $j = json_decode($line, true);
      $ts = is_array($j) ? strtotime((string)($j['ts'] ?? '')) : false;
      if ($ts === false || $ts >= $cutoff) {
        $out[] = $line;
        $kept++;
      } else {
        $removed++;
      }
    }
    if ($removed > 0) {
      file_put_contents($log, $out ? implode(PHP_EOL, $out) . PHP_EOL : '', LOCK_EX);
    }
  }
}

echo "Deleted contact messages older than 12 months: {$deletedMsgs}\n";
echo "Removed security log lines older than 90 days: {$removed} (kept {$kept})\n";
echo "Security log path: " . ($log ?? '(unavailable)') . "\n";
