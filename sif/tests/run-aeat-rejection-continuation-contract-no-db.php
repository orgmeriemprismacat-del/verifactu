<?php

declare(strict_types=1);

/**
 * Source and release contract for verified terminal-rejection delivery.
 * No SQL connection, no SOAP, no writes and no runtime secrets required.
 */
$root = dirname(__DIR__);
$read = static function (string $path) use ($root): string {
    $src = file_get_contents($root . '/' . $path);
    if (!is_string($src) || $src === '') throw new RuntimeException('Missing AEAT source ' . $path);
    token_get_all($src, TOKEN_PARSE); // PHP syntax must be valid.
    return $src;
};
$scheduler = $read('src/Repository/FiscalQueueSchedulingHead.php');
$proof = $read('src/Service/AeatDefinitiveRejectionContinuationProof.php');
$terminal = $read('src/Service/FiscalSubsanationAeatState.php');
$alerts = $read('src/Service/AeatQueueOperationalAlerts.php');
$metrics = $read('src/Repository/FiscalQueueMetricsRepository.php');
$worker = $read('src/Aeat/SerialWorker.php');
$queue = $read('src/Repository/FiscalQueueRepository.php');
$preflight = $read('scripts/preflight-aeat-worker.php');
$cron = $read('src/Service/PostPaymentCronResultRecorder.php');
$manifest = json_decode($read('config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);
$checks = [
    'explicit gate default off' =>
        str_contains($scheduler, "SIF_AEAT_VERIFIED_REJECTION_CONTINUE_ENABLED")
        && str_contains($scheduler, "=== '1'")
        && str_contains($scheduler, "['development', 'test', 'preproduction', 'production']"),
    'same FIFO in both head and claim' =>
        str_contains($scheduler, 'function next(')
        && str_contains($queue, '->schedulingHead->next($db, true)')
        && str_contains($queue, '->schedulingHead->next($db)')
        && str_contains($worker, 'headForWorker($this->db)'),
    'no destructive processing of original rejection' =>
        !preg_match('/\\b(?:DELETE|INSERT|UPDATE|ALTER|DROP|TRUNCATE)\\s+/i', $proof)
        && !str_contains($scheduler, 'SET STATUS =')
        && str_contains($scheduler, "CONTINUED_REJECTED"),
    'canonical terminal proof reused' =>
        str_contains($proof, 'new FiscalSubsanationAeatState()')
        && str_contains($proof, 'terminalProof(')
        && str_contains($terminal, 'AeatTerminalResponseConsistency::assertConsistent')
        && str_contains($terminal, 'assertImmutablePayload'),
    'proof denies uncertain, duplicates and wrong environment' =>
        str_contains($proof, "'REJECTED'")
        && str_contains($proof, "'DEAD_LETTER'")
        && str_contains($proof, "'duplicate'")
        && str_contains($proof, "'preproduction'")
        && str_contains($proof, "EVIDENCE_HTTP_STATUS") === false
        && str_contains($terminal, 'EVIDENCE_HTTP_STATUS'),
    'fiscal incident and journal mandatory' =>
        str_contains($proof, "FROM errors_verifactu")
        && str_contains($proof, "FROM sif_incident_action")
        && str_contains($proof, "FROM operational_event")
        && str_contains($proof, "AEAT_REJECTED"),
    'human correction certificates take precedence' =>
        strpos($scheduler, 'FiscalQueueTerminalResolutionRepository::ACTION')
            < strpos($scheduler, 'new AeatDefinitiveRejectionContinuationProof()')
        && strpos($scheduler, 'AeatReviewedHeadReceipt::ACTION')
            < strpos($scheduler, 'new AeatDefinitiveRejectionContinuationProof()'),
    'fiscal unresolved remains separate from deliverability' =>
        str_contains($scheduler, "$result['continued']")
        && str_contains($scheduler, "'unresolved' =>")
        && str_contains($metrics, "'continued_terminal'")
        && str_contains($metrics, "'blocked_terminal'"),
    'alerts gated on blocking count, not open fiscal incidents' =>
        str_contains($alerts, "$deadLetterCount = max($blocking")
        && str_contains($alerts, "unresolved_dead_letter"),
    'review and flow-control continue blocking' =>
        str_contains($alerts, 'AEAT_REVIEW_REQUIRED')
        && str_contains($alerts, 'AEAT_FLOW_CONTROL_HOLD'),
    'read-only preflight and private logs expose safe counts' =>
        str_contains($preflight, "'continued_terminal'")
        && str_contains($cron, "'blocked_terminal'"),
    'normal fiscal correction remains unchanged' =>
        str_contains($terminal, 'bool $allowRejectedCancellation = false'),
    'release manifest includes new proof exactly once' =>
        count(array_filter($manifest['sifFiles'] ?? [],
            static fn ($name) => $name === 'src/Service/AeatDefinitiveRejectionContinuationProof.php')) === 1,
];
foreach ($checks as $name => $passed) {
    if (!$passed) throw new RuntimeException('AEAT rejection continuation contract FAILED: ' . $name);
    echo '[PASS] ' . $name . PHP_EOL;
}
echo "AEAT rejection continuation: ", count($checks), " PASS / 0 FAIL (NO MYSQL / NO SOAP)\n";
