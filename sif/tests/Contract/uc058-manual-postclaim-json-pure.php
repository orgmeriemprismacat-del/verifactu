<?php

declare(strict_types=1);

/**
 * UC-058 static post-claim regression, without database, mail transport,
 * filesystem output or fiscal/payment execution.
 *
 * This source contract checks that the authoritative composer revalidates
 * the persisted payload after the claim. It is NOT an SMTP/MySQL test.
 * Native PHP execution remains deferred by #1239.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

$root = dirname(__DIR__, 2);
$worker = file_get_contents($root . '/src/Service/ManualCourseReceiptDeliveryWorker.php');
$composer = file_get_contents($root . '/src/Service/ManualCourseReceiptMailComposer.php');
if (!is_string($worker) || !is_string($composer)) {
    fwrite(STDERR, "UC-058 postclaim JSON source unavailable\n");
    exit(2);
}
token_get_all($worker, TOKEN_PARSE);
token_get_all($composer, TOKEN_PARSE);

$claim = strpos($worker, '$claim = $this->delivery->claim(');
$reRead = strpos($worker, '$afterClaim = $this->load(');
$guardStart = $reRead === false ? false : strpos($worker, 'foreach ([', $reRead);
$guardEnd = $guardStart === false ? false : strpos($worker, '] as $field)', $guardStart);
$identityGuard = ($guardStart !== false && $guardEnd !== false)
    ? substr($worker, $guardStart, $guardEnd - $guardStart) : '';
$reprepare = strpos($worker, '$current = $this->composer->prepare($sif, $web, $afterClaim);');
$compare = strpos($worker, 'if ($current !== $prepared)');
$preSendFailure = strpos($worker, "'PRE_SEND_CONFLICT'");
$send = strpos($worker, '$this->transport->send(');
$mandatory = [
    'IDEMPOTENCY_KEY', 'TEMPLATE_CODE', 'TEMPLATE_VERSION',
    'RECIPIENT_TYPE', 'RECIPIENT_HASH', 'UUID_FACTURA',
    'UUID_PAYMENT', 'CORRELATION_ID',
];
$allIdentityFieldsChecked = $identityGuard !== '';
foreach ($mandatory as $field) {
    $allIdentityFieldsChecked = $allIdentityFieldsChecked
        && str_contains($identityGuard, "'".$field."'");
}

$checks = [
    'claim occurs before outbox re-read' =>
        $claim !== false && $reRead !== false && $claim < $reRead,
    'all stable identity columns still compared strictly' =>
        $allIdentityFieldsChecked
        && str_contains($worker, '($afterClaim[$field] ?? null) !== ($row[$field] ?? null)'),
    'JSON string bytes are not a postclaim identity field' =>
        !str_contains($identityGuard, "'PAYLOAD_JSON'"),
    'postclaim composer validation precedes SMTP' =>
        $reprepare !== false && $compare !== false && $send !== false
        && $reRead < $reprepare && $reprepare < $compare && $compare < $send,
    'changed semantic message fails before SMTP' =>
        $preSendFailure !== false && $compare < $preSendFailure && $preSendFailure < $send
        && str_contains($worker, '$this->delivery->complete($sif, $uuidNotification, $attempt, false'),
    'composer still compares strict types and values' =>
        str_contains($composer, 'ksort($storedPayload, SORT_STRING);')
        && str_contains($composer, 'ksort($expectedPayload, SORT_STRING);')
        && str_contains($composer, 'if ($storedPayload !== $expectedPayload)'),
    'composer still re-reads SIF/WEB source and checks email hash' =>
        str_contains($composer, '->preview($sif, $web, $paymentId)')
        && str_contains($composer, 'hash_equals((string) $row[\'RECIPIENT_HASH\']'),
];
foreach ($checks as $label => $ok) {
    if (!$ok) {
        fwrite(STDERR, "FAIL: ".$label."\n");
        exit(1);
    }
}
echo 'UC-058 manual postclaim JSON: '.count($checks)." structural checks only; no database/SMTP\n";
