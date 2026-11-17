<?php

declare(strict_types=1);

/**
 * Static release boundary: the real SMTP/PDF workers must stay bounded, use
 * their canonical per-row delivery claims and preserve the AEAT 60s pacing.
 * No database, no SMTP, no fiscal IO and no Comvive runtime required.
 */
$root = dirname(__DIR__);
$read = static function (string $file) use ($root): string {
    $contents = file_get_contents($root . '/' . $file);
    if (!is_string($contents)) {
        throw new RuntimeException('Missing batch worker source: ' . $file);
    }
    return $contents;
};
$assert = static function (bool $valid, string $label): void {
    if (!$valid) {
        throw new RuntimeException('FAIL ' . $label);
    }
};
$discount = $read('scripts/process-discount-evidence-notices-batch.php');
$usoc = $read('scripts/process-usoc-secretary-notifications-batch.php');
$novice = $read('scripts/process-uc111-secretary-outbox-batch.php');
$pdf = $read('scripts/run-document-worker-batch.php');
$aeat = $read('scripts/run-aeat-worker.php');
$flow = $read('src/Aeat/FlowControlledTransport.php');

foreach ([
    'Discount' => $discount,
    'USOC' => $usoc,
    'Novice' => $novice,
] as $name => $source) {
    $assert(str_contains($source, 'batchLimit')
        && str_contains($source, '20')
        && str_contains($source, '45.0')
        && str_contains($source, 'microtime(true)')
        && str_contains($source, 'batchSent'), $name . ' bounded batch');
    $assert(str_contains($source, 'batchOk')
        && (str_contains($source, 'exit($batchOk?0:2)')
            || str_contains($source, 'exit($batchOk ? 0 : 2)')),
        $name . ' never reports SENDING/FAILED as a successful cron');
    $assert(str_contains($source, 'NotificationOutboxDeliveryService')
        && str_contains($source, '->claim(')
        && str_contains($source, '->complete(')
        && str_contains($source, '->send('), $name . ' canonical per-notice claim/ACK');
    $assert(str_contains($source, 'SENDING')
        && (str_contains($source, 'AMBIGUOUS_SMTP')
            || str_contains($source, 'SMTP_OUTCOME_AMBIGUOUS_REQUIRES_REVIEW')),
        $name . ' ambiguous SMTP must require review');
}
$assert(str_contains($discount, 'POSTCLAIM_RECHECK')
    && str_contains($discount, "status']??null)!=='SENT'")
    && str_contains($discount, 'nextReady($sif'), 'Discount revalidation, ACK, due selector');
$assert(str_contains($usoc, 'USOC delivery source changed after claim')
    && str_contains($usoc, "STATUS = 'PENDING'")
    && str_contains($usoc, 'NEXT_ATTEMPT_AT')
    && str_contains($usoc, "requestedUuid === '' ? 20 : 1")
    && str_contains($usoc, "\$stmt->errorCode() !== '00000'"),
    'USOC due scope, strict SQLSTATE and single UUID');
$assert(str_contains($novice, 'NoviceSecretarySmtpRecipientGuard')
    && str_contains($novice, 'NoviceSecretaryPendingNotificationSelector::next($db)')
    && str_contains($novice, "requested===''?20:1"), 'Novice journal guard and single UUID');
$assert(str_contains($pdf, '$index < 10')
    && str_contains($pdf, '->processNext()')
    && str_contains($pdf, "'COMPLETED'")
    && str_contains($pdf, '++$failed;'), 'PDF fenced batch stops on failed job');
$assert(substr_count($aeat, '->runOnce(') === 1
    && str_contains($flow, 'max(60, $wait)')
    && str_contains($flow, 'NEXT_SEND_AT'), 'AEAT flow-control remains at least 60s');
echo "Notification cron batch contract: PASS (no DB, SMTP, HTTP or fiscal traffic)\n";
