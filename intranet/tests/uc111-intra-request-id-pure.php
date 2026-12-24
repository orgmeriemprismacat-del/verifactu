<?php

declare(strict_types=1);

/**
 * UC-111: independent INTRA/SIF journal request-id parity; no DB/HTTP/SMTP.
 * Run with php -n; uses real helper and real SIF policy.
 */
require dirname(__DIR__) . '/NoviceValidationRequestMemo.php';
require dirname(__DIR__, 2) . '/sif/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\NoviceSecretaryDecisionJournalPolicy;

$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$passed;
};
$memo = [];
foreach (['req-111', 'A_0:z', 'A.B-C:9', '  req-111  ', str_repeat('x', 120)] as $i => $valid) {
    $expected = trim($valid);
    $check(NoviceValidationRequestMemo::canonicalRequestId($valid) === $expected,
        'INTRA canonical '.$i);
    $check(NoviceSecretaryDecisionJournalPolicy::canonicalRequestId($valid) === $expected,
        'SIF canonical '.$i);
}
$invalid = [null, false, true, 0, 1, 1.0, 1.3, [], ['req-111'],
    ['id'=>'req-111'], new stdClass(), '', ' ', 'x y', 'é',
    "x\n", "\nx", "x\r\n", "\tx", "x\0", "x\x7f",
    'x/y', str_repeat('x', 121), 'x\\n'];
foreach ($invalid as $i => $raw) {
    try {
        NoviceValidationRequestMemo::canonicalRequestId($raw);
        throw new LogicException('INTRA accepted malformed ID '.$i);
    } catch (InvalidArgumentException $error) {
        $check($error->getCode() === 422, 'INTRA refusal '.$i);
    }
    try {
        NoviceSecretaryDecisionJournalPolicy::canonicalRequestId($raw);
        throw new LogicException('SIF accepted malformed ID '.$i);
    } catch (SifException $error) {
        $check($error->getCode() === 422, 'SIF refusal '.$i);
    }
    if (is_string($raw)) {
        $before = $memo;
        try {
            NoviceValidationRequestMemo::rememberSuccess($memo, $raw, 77, 1, 'secretary', 'ok');
            throw new LogicException('Memo stored malformed ID '.$i);
        } catch (InvalidArgumentException $error) {
            $check($memo === $before, 'Invalid session key not saved '.$i);
        }
        try {
            NoviceValidationRequestMemo::cachedResponse($memo, $raw, 77, 1, 'secretary');
            throw new LogicException('Memo read malformed ID '.$i);
        } catch (InvalidArgumentException $error) {
            $check($memo === $before, 'Invalid session key not read '.$i);
        }
    }
}
NoviceValidationRequestMemo::rememberSuccess($memo, 'req-111', 77, 1, 'secretary', 'ok');
$check(NoviceValidationRequestMemo::cachedResponse($memo, 'req-111', 77, 1, 'secretary') === 'ok',
    'valid memo replay');
$check(count($memo) === 1 && isset($memo['req-111']), 'single canonical memo key');
$handlerPath = dirname(__DIR__).'/app/ajax/alumnes/sendMsgValidatProfessorNovell.php';
if (is_file($handlerPath)) {
    $handler = file_get_contents($handlerPath);
    $check(is_string($handler)
        && str_contains($handler, 'NoviceValidationRequestMemo::canonicalRequestId($_POST')
        && !str_contains($handler, "trim((string) (\$_POST['requestId']")
        && strpos($handler, 'http_response_code(503);') < strpos($handler, 'LegacyInvoiceReadContext::open('),
        'HTTP handler validates before memo and retains unconditional 503');
} elseif (getenv('UC111_PARTIAL_OFFLINE_FIXTURE') !== '1') {
    throw new RuntimeException('Canonical INTRA handler is required for release test');
} else {
    echo "[SKIP] HTTP handler static parity: partial checkout only\n";
}
echo "UC111 INTRA/SIF request-id parity: {$passed} PASS / 0 FAIL; no DB/HTTP/SMTP.\n";
