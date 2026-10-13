<?php
declare(strict_types=1);

// The retired writer must stay blocked even with apparently complete settings.
$runner = dirname(__DIR__) . '/scripts/sync-sif-incidents.php';
$process = proc_open([PHP_BINARY, '-d', 'display_errors=1', $runner],
    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, [
        'INTRA_NOTIFICATION_DB_DSN' => 'invalid:must-never-be-opened',
        'INTRA_NOTIFICATION_DB_USER' => 'synthetic',
        'SIF_NOTIFICATION_SYNC_ACTOR_ID' => 'synthetic',
        'SIF_NOTIFICATION_SYNC_ACTOR_ROLES' => 'ADMIN',
        'INTRA_NOTIFICATION_RECIPIENT_ROLE_IDS' => '1',
    ]);
if (!is_resource($process)) throw new RuntimeException('Cannot start disabled writer probe');
$output = stream_get_contents($pipes[1]);
$errors = stream_get_contents($pipes[2]);
fclose($pipes[1]); fclose($pipes[2]);
$status = proc_close($process);
if ($status !== 2 || $output !== ''
    || $errors !== "Alternate incident projection is disabled; see issue #819.\n") {
    throw new RuntimeException('Alternate writer did not stop before runtime configuration');
}
echo "PASS: alternate writer blocked before configuration/dependencies; no DB/HMAC\n";
