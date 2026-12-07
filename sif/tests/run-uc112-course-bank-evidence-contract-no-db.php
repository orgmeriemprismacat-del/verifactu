<?php

declare(strict_types=1);

/**
 * UC-112 / UC-063: source-only, intentionally NONBLOCKING diagnostic for the
 * CURS and USOC_ALUMNE linked-intent return paths owned by PR #1098.
 *
 * This is not a bank/SQL/E2E test. It does not modify any source or database.
 * A GAP means that the inspected method does not itself evidence five-source
 * custody checks. An owner-approved delegation must be audited separately;
 * this source diagnostic cannot certify a delegated implementation.
 *
 *   php sif/tests/run-uc112-course-bank-evidence-contract-no-db.php
 *   php sif/tests/run-uc112-course-bank-evidence-contract-no-db.php --self-test
 *   php sif/tests/run-uc112-course-bank-evidence-contract-no-db.php --stdin < reviewed-source.php
 *
 * Exit 0 = all structural checks present, 1 = documented source GAP,
 * exit 2 = source unavailable. Not wired into the 34-process parent suite
 * while #1098 owns the corresponding runtime changes.
 */

function uc112ReuseMethodSource(string $source, string $method): ?string
{
    $pattern = '/\bprivate\s+function\s+' . preg_quote($method, '/') . '\s*\(/';
    if (preg_match($pattern, $source, $match, PREG_OFFSET_CAPTURE) !== 1) {
        return null;
    }
    $start = $match[0][1];
    $rest = substr($source, $start);
    if (preg_match('/\n\s*(?:public|private|protected)\s+function\s+[A-Za-z_][A-Za-z_0-9]*\s*\(/', $rest, $next, PREG_OFFSET_CAPTURE) === 1) {
        return substr($rest, 0, $next[0][1]);
    }
    return $rest;
}

/** Read-only token inventory. A PASS is not proof of SQL lock correctness. */
function uc112DirectBankSources(string $source): array
{
    $names = [
        'redsys_signed_callback_evidence',
        'redsys_notifications',
        'payment_transaction',
        'payment_external_receipt_claim',
        'redsys_callback_queue',
    ];
    $found = [];
    foreach ($names as $name) {
        if (str_contains($source, $name)) {
            $found[] = $name;
        }
    }
    return $found;
}

if (in_array('--self-test', $argv, true)) {
    $complete = "private function existingIntentResult() {\n"
        . "/* redsys_signed_callback_evidence redsys_notifications "
        . "payment_transaction payment_external_receipt_claim "
        . "redsys_callback_queue */ FOR UPDATE\n"
        . "return ['idempotency_reused' => true];\n}\n"
        . "private function reuseUsocIntent() { return []; }\n";
    $method = uc112ReuseMethodSource($complete, 'existingIntentResult');
    $other = uc112ReuseMethodSource($complete, 'reuseUsocIntent');
    $cases = [
        'exact first method extracted' => is_string($method)
            && str_contains($method, 'redsys_callback_queue')
            && !str_contains($method, 'private function reuseUsocIntent'),
        'second method extracted independently' => is_string($other)
            && !str_contains($other, 'redsys_signed_callback_evidence'),
        'method absent returns null' => uc112ReuseMethodSource($complete, 'notHere') === null,
        'complete token inventory' => is_string($method)
            && count(uc112DirectBankSources($method)) === 5,
        'single missing bank source is detected' => is_string($method)
            && count(uc112DirectBankSources(str_replace('payment_transaction', '', $method))) === 4,
        'token outside method does not count' => is_string($other)
            && uc112DirectBankSources($other) === [],
    ];
    foreach ($cases as $name => $ok) {
        echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    }
    $bad = count(array_filter($cases, static fn (bool $v): bool => !$v));
    echo 'UC-112 custody diagnostic fixtures: ' . (count($cases) - $bad)
        . ' PASS / ' . $bad . ' FAIL' . PHP_EOL;
    exit($bad === 0 ? 0 : 1);
}

$filename = dirname(__DIR__) . '/src/Service/RedsysCoursePaymentIntentService.php';
$source = in_array('--stdin', $argv, true)
    ? stream_get_contents(STDIN) : @file_get_contents($filename);
if (!is_string($source)) {
    fwrite(STDERR, '[NOT EXECUTED] Missing reviewed CURS/USOC service source' . PHP_EOL);
    exit(2);
}

$gaps = 0;
foreach (['existingIntentResult', 'reuseUsocIntent'] as $methodName) {
    $method = uc112ReuseMethodSource($source, $methodName);
    $found = is_string($method) ? uc112DirectBankSources($method) : [];
    $missing = array_values(array_diff([
        'redsys_signed_callback_evidence', 'redsys_notifications',
        'payment_transaction', 'payment_external_receipt_claim',
        'redsys_callback_queue',
    ], $found));
    if ($method === null || $missing !== []) {
        ++$gaps;
        echo '[GAP] ' . $methodName . ': direct evidence sources found=' . count($found)
            . '/5; missing=' . implode(',', $missing) . PHP_EOL;
    } else {
        echo '[PASS/source only] ' . $methodName
            . ': all five names appear; verify locking/ordering with the owner' . PHP_EOL;
    }
}
echo 'UC-112 CURS/USOC bank reuse source diagnostic: ' . (2 - $gaps)
    . ' SOURCE PASS / ' . $gaps . ' GAP. Other owner #1098; MySQL/Redsys NOT TESTED.' . PHP_EOL;
exit($gaps === 0 ? 0 : 1);
