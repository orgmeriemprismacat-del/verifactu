<?php

declare(strict_types=1);

/**
 * UC-058: manual receipt worker postclaim terminal-state boundary.
 * Pure PHP and source guards only: no PDO connections, claim, SMTP or HTTP.
 * Native execution here does not certify MySQL concurrency or delivery.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1) {
    fwrite(STDERR, "UC-058 manual postclaim source test is CLI only\n");
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\ManualCourseReceiptDeliveryWorker;

$file = dirname(__DIR__) . '/src/Service/ManualCourseReceiptDeliveryWorker.php';
$source = file_get_contents($file);
if (!is_string($source)) {
    throw new RuntimeException('UC-058 manual worker source is missing');
}
token_get_all($source, TOKEN_PARSE);

$guard = new ReflectionMethod(ManualCourseReceiptDeliveryWorker::class, 'stillClaimedForDispatch');
if (!$guard->isStatic() || !$guard->isPrivate()) {
    throw new RuntimeException('UC-058 manual postclaim state guard is not a private static method');
}

$checks = 0;
foreach ([
    ['active claim', ['STATUS' => 'SENDING'], true],
    ['completed by reconciliation', ['STATUS' => 'SENT'], false],
    ['operator cancellation', ['STATUS' => 'CANCELLED'], false],
    ['known failure', ['STATUS' => 'FAILED'], false],
    ['claim not persisted', ['STATUS' => 'PENDING'], false],
    ['unknown status', ['STATUS' => 'REVIEW'], false],
    ['missing status', [], false],
    ['null status', ['STATUS' => null], false],
    ['lowercase status', ['STATUS' => 'sending'], false],
    ['numeric status', ['STATUS' => 1], false],
] as [$case, $row, $expected]) {
    if ($guard->invoke(null, $row) !== $expected) {
        throw new RuntimeException('Manual postclaim state guard failed: ' . $case);
    }
    ++$checks;
}

// The actual processOne must check state after reloading its own UUID and
// before recipient/content revalidation or a transport invocation. A mere
// helper present elsewhere in the class is not a sufficient integration.
$claim = strpos($source, '$claim = $this->delivery->claim(');
$load = strpos($source, '$afterClaim = $this->load(', $claim === false ? 0 : $claim);
$guardAt = strpos($source, 'if (!is_array($afterClaim) || !self::stillClaimedForDispatch($afterClaim))', $load === false ? 0 : $load);
$identity = strpos($source, 'foreach ([', $guardAt === false ? 0 : $guardAt);
$compose = strpos($source, '$current = $this->composer->prepare(', $identity === false ? 0 : $identity);
$send = strpos($source, '$this->transport->send(', $compose === false ? 0 : $compose);
if ($claim === false || $load === false || $guardAt === false || $identity === false
    || $compose === false || $send === false
    || !($claim < $load && $load < $guardAt && $guardAt < $identity
        && $identity < $compose && $compose < $send)) {
    throw new RuntimeException('Manual postclaim SENDING guard must precede SMTP');
}
++$checks;

// A terminal status or missing row cannot be turned into a fresh FAILED
// attempt: the branch must return before the catch that calls complete().
$end = strpos($source, "\n            }", $guardAt);
$terminalBranch = $end === false ? '' : substr($source, $guardAt, $end - $guardAt);
if ($terminalBranch === ''
    || !str_contains($terminalBranch, 'return [')
    || !str_contains($terminalBranch, "'status' => 'REVIEW_REQUIRED'")
    || !str_contains($terminalBranch, "'reason' => 'POSTCLAIM_STATUS_CHANGED'")
    || !str_contains($terminalBranch, "'sent' => false")
    || str_contains($terminalBranch, '->complete(')
    || str_contains($terminalBranch, '->send(')) {
    throw new RuntimeException('Manual terminal postclaim must not be completed or sent');
}
++$checks;

// Ordinary pre-transport payload/recipient changes still have their
// existing definitive handling; the fix must not silently drop this guard.
if (!str_contains($source, "'PRE_SEND_CONFLICT'")
    || !str_contains($source, '$current !== $prepared')
    || !str_contains($source, "'AMBIGUOUS_REVIEW'")
    || !str_contains($source, "'ACCEPTED_UNRECORDED_REVIEW'")) {
    throw new RuntimeException('Existing pre-send and ambiguous SMTP fences must be retained');
}
++$checks;

echo "UC-058 manual postclaim state: {$checks} PASS / 0 FAIL (no DB/SMTP)\n";
