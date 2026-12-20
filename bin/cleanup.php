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
require __DIR__ . '/../lib/security.php';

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
$dropped = 0;
$logDir = portfolio_private_dir('logs');
$log = $logDir === null ? null : $logDir . DIRECTORY_SEPARATOR . 'security.log';
if ($log !== null && is_file($log)) {
  $lock = security_log_lock();
  try {
    $lines = file($log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (is_array($lines)) {
      $cutoff = time() - 90 * 86400;
      $out = [];
      foreach ($lines as $line) {
        $j = json_decode($line, true);
        if (!is_array($j)) { $dropped++; continue; }
        $ts = strtotime((string)($j['ts'] ?? ''));
        if ($ts === false) { $dropped++; continue; }
        if ($ts >= $cutoff) {
          $out[] = $line;
          $kept++;
        } else {
          $removed++;
        }
      }
      if ($removed > 0 || $dropped > 0) {
        $payload = $out ? implode(PHP_EOL, $out) . PHP_EOL : '';
        $n = @file_put_contents($log, $payload, LOCK_EX);
        if (!is_int($n) || $n !== strlen($payload)) {
          fwrite(STDERR, "Security log rewrite failed.\n");
          exit(1);
        }
      }
    }
  } finally {
    security_log_unlock($lock);
  }
}

$prunedRates = security_prune_rate_files(86400);

echo "Deleted contact messages older than 12 months: {$deletedMsgs}\n";
echo "Removed security log lines older than 90 days: {$removed} (dropped malformed: {$dropped}, kept {$kept})\n";
echo "Pruned stale rate-limit files: {$prunedRates}\n";
echo "Security log path: " . ($log ?? '(unavailable)') . "\n";
