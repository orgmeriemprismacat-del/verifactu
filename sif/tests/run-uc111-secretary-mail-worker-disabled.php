<?php

declare(strict_types=1);

$worker = dirname(__DIR__) . '/scripts/process-uc111-secretary-outbox.php';
if (!is_file($worker) || !function_exists('proc_open')) {
    throw new RuntimeException('Missing worker or subprocess support.');
}
$env = array_merge($_ENV, ['SIF_UC111_SECRETARY_SMTP_ENABLED' => '0']);
$process = proc_open(
    [PHP_BINARY, '-n', $worker],
    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
    $pipes, null, $env
);
if (!is_resource($process)) throw new RuntimeException('Cannot launch disabled worker.');
fclose($pipes[0]);
$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exit = proc_close($process);
$data = json_decode((string) $stdout, true);
if ($exit !== 1 || $stderr !== ''
    || ($data['status'] ?? null) !== 'DISABLED'
    || ($data['reason'] ?? null) !== 'UC111_SECRETARY_SMTP_DISABLED') {
    throw new RuntimeException('UC111 worker must be disabled before database or SMTP.');
}
$source = file_get_contents($worker);
if (!is_string($source)
    || !str_contains($source, "NoviceSecretarySmtpRecipientGuard")
    || !str_contains($source, "NotificationOutboxDeliveryService")
    || !str_contains($source, "SMTP_OUTCOME_AMBIGUOUS_REQUIRES_REVIEW")
    || !str_contains($source, "SIF_DEV_SMTP_TEST_RECIPIENT")
    || !str_contains($source, "NoviceSecretaryNotificationTemplate")
) {
    throw new RuntimeException('UC111 worker and claim/recipient guards drifted.');
}
$manifestPath = dirname(__DIR__) . '/config/pay-domain-deployment.json';
$selectorPath = dirname(__DIR__) . '/src/Service/NoviceSecretaryPendingNotificationSelector.php';
$manifest = json_decode(
    (string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR
);
$shipped = is_array($manifest['sifFiles'] ?? null) ? $manifest['sifFiles'] : [];
$selector = 'src/Service/NoviceSecretaryPendingNotificationSelector.php';
if (!is_file($selectorPath)
    || count(array_filter($shipped, static fn(mixed $entry): bool => $entry === $selector)) !== 1
    || !in_array('scripts/process-uc111-secretary-outbox.php', $shipped, true)
    || !str_contains($source, 'NoviceSecretaryPendingNotificationSelector::next($db)')
    || str_contains($source, 'function uc111NextNotification(')) {
    throw new RuntimeException('UC111 secretary worker missing its canonical PAY runtime selector dependency.');
}
echo "UC111 worker OFF and manifest boundary: 3 PASS / 0 FAIL (no SMTP, DB, HTTP)\n";
