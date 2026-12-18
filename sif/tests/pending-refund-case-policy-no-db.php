<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Domain/PendingRefundCasePolicy.php';

use Prisma\Sif\Domain\PendingRefundCasePolicy as Policy;

$count = 0;
function check(bool $ok): void {
    global $count;
    if (!$ok) throw new RuntimeException('Assertion failed: ' . ($count + 1));
    ++$count;
}
function rejects(callable $fn): void {
    try { $fn(); } catch (DomainException $e) { check(true); return; }
    throw new RuntimeException('Expected DomainException');
}
check(Policy::project('AUTHORIZED', 10000, 10000, 0, 10000)['pending_cents'] === 10000);
check(Policy::project('PARTIAL', 10000, 10000, 4000, 6000)['pending_cents'] === 6000);
check(Policy::project('COMPLETED', 10000, 10000, 10000, 0)['unresolved'] === false);
check(Policy::project('DECISION_REQUIRED', 0, 0, 0, 8000)['reserved_cents'] === 8000);
check(Policy::project('DECISION_REQUIRED', 0, 0, 0, 8000)['pending_cents'] === 0);
check(Policy::project('REVIEW', 10000, 10000, 4000, 6000)['unresolved']);
check(Policy::project('REQUESTED', 10000, 0, 0, 0)['pending_cents'] === 0);
check(!Policy::project('CANCELLED', 10000, 0, 0, 0)['unresolved']);
rejects(fn() => Policy::project('COMPLETED', 10000, 10000, 4000, 0));
rejects(fn() => Policy::project('PARTIAL', 10000, 10000, 4000, 5000));
rejects(fn() => Policy::project('REVIEW', 10000, 10000, 4000, 0));
rejects(fn() => Policy::project('CANCELLED', 10000, 10000, 0, 0));
rejects(fn() => Policy::project('AUTHORIZED', 10000, 12000, 0, 12000));
rejects(fn() => Policy::project('AUTHORIZED', 10000, 10000, 10001, 0));
rejects(fn() => Policy::project('REQUESTED', -1, 0, 0, 0));
rejects(fn() => Policy::project('UNKNOWN', 0, 0, 0, 0));
$one = ['case_id'=>'10000000-0000-4000-8000-000000000001','state'=>'PARTIAL',
    'requested_cents'=>10000,'authorized_cents'=>10000,'confirmed_cents'=>4000,'reserved_cents'=>6000];
$two = ['case_id'=>'10000000-0000-4000-8000-000000000002','state'=>'DECISION_REQUIRED',
    'requested_cents'=>0,'authorized_cents'=>0,'confirmed_cents'=>0,'reserved_cents'=>8000];
check(Policy::totals([$one, $two]) === ['pending_cents'=>6000,'reserved_cents'=>14000,
    'confirmed_cents'=>4000,'unresolved_cases'=>2]);
rejects(fn() => Policy::totals([$one, $one]));
rejects(fn() => Policy::totals([array_replace($one,['confirmed_cents'=>'4000'])]));
echo "PASS $count pending refund projection assertions\n";
