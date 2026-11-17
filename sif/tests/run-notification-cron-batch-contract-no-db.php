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
$legacy = [
    'scripts/process-discount-evidence-notices.php' => '4858e94cfd55e87540ff62e448e837f905779db9',
    'scripts/process-usoc-secretary-notifications.php' => 'e14543387e76754ad6875be55dabd2889c3ce653',
    'scripts/process-uc111-secretary-outbox.php' => 'c6a38b0f8b3428e18e185381a19ffc92c6a4c465',
    'scripts/run-document-worker.php' => '1cde063625da89b6c8efb6d62fa8f3ce9ed5bf3d',
    'scripts/comvive-discount-evidence-notices.php' => 'd9f1d7f01a8b9f6fb691dec204cc5869c232b00e',
    'scripts/comvive-usoc-secretary-notifications.php' => '4886efaa6938b75c5a5fe001305ff2f8fee8aa22',
    'scripts/comvive-novice-secretary-notifications.php' => 'c721cd9935f61cf04f2266173370dbf060763495',
    'scripts/comvive-postpayment-pdf.php' => '72037982193b162b569611c83fc4feccd25d88b4',
];
foreach ($legacy as $file => $expectedBlob) {
    $bytes = $read($file);
    $blob = sha1('blob ' . strlen($bytes) . "\0" . $bytes);
    $assert(hash_equals($expectedBlob, $blob), 'Legacy unchanged: ' . $file);
}
foreach ([
    'discount-evidence-notices',
    'usoc-secretary-notifications',
    'novice-secretary-notifications',
    'postpayment-pdf',
] as $name) {
    $wrapper = $read('scripts/comvive-batch-' . $name . '.php');
    $assert(str_contains($wrapper, '-batch.php'), 'Dedicated batch launcher: ' . $name);
}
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
