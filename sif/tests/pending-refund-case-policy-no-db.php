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
// V5.3: 35 EUR authorized, 65 undecided, all 100 held.
check(Policy::project('AUTHORIZED',10000,3500,0,10000)['pending_cents']===3500);
check(Policy::project('PARTIAL',10000,3500,1500,8500)['pending_cents']===2000);
check(Policy::project('DECISION_REQUIRED',10000,3500,3500,6500)['unresolved']);
check(Policy::project('PARTIAL',10000,10000,3500,6500)['pending_cents']===6500);
rejects(fn()=>Policy::project('DECISION_REQUIRED',10000,3500,2500,7500));
rejects(fn()=>Policy::project('AUTHORIZED',10000,3500,0,10001));
rejects(fn()=>Policy::project('COMPLETED',10000,3500,3500,6500));
$lots=[['enrollment_id'=>42,'lot_uuid'=>'A','reserved_cents'=>6000],
    ['enrollment_id'=>43,'lot_uuid'=>'B','reserved_cents'=>4000]];
$proof=Policy::partialAuthorization($lots,[3500,0]);
check($proof['authorized_cents']===3500 && $proof['undecided_cents']===6500);
check(Policy::partialAuthorizationSelection($proof)===[3500,0]);
check(Policy::authorizedLotCaps([42=>['A'=>6000],43=>['B'=>4000]],10000,3500,$proof)===[42=>['A'=>3500],43=>['B'=>0]]);
check(Policy::authorizedLotCaps([42=>['A'=>4500],43=>['B'=>4000]],8500,2000,$proof)===[42=>['A'=>2000],43=>['B'=>0]]);
check(Policy::authorizedLotCaps([42=>['A'=>2500],43=>['B'=>4000]],6500,0,$proof)===[42=>['A'=>0],43=>['B'=>0]]);
check(Policy::afterSettlement(2000,8500)==='PARTIAL');
check(Policy::afterSettlement(0,6500)==='DECISION_REQUIRED');
check(Policy::afterSettlement(0,0)==='COMPLETED');
check(Policy::authorizedLotCaps([42=>['A'=>2500],43=>['B'=>4000]],6500,6500,null)===[42=>['A'=>2500],43=>['B'=>4000]]);
$second=Policy::partialAuthorization([['enrollment_id'=>42,'lot_uuid'=>'A','reserved_cents'=>2500],$lots[1]],[0,2000]);
check(Policy::authorizedLotCaps([42=>['A'=>2500],43=>['B'=>4000]],6500,2000,$second)===[42=>['A'=>0],43=>['B'=>2000]]);
rejects(fn()=>Policy::authorizedLotCaps([42=>['A'=>6000],43=>['B'=>4000]],10000,3500,null));
rejects(fn()=>Policy::authorizedLotCaps([42=>['A'=>6000],43=>['B'=>2500]],8500,2000,$proof)); // wrong lot
rejects(fn()=>Policy::authorizedLotCaps([42=>['A'=>2500]],2500,0,$proof)); // missing held lot
rejects(fn()=>Policy::authorizedLotCaps([42=>['A'=>6500],43=>['B'=>4000]],10500,4000,$proof)); // expanded source
rejects(fn()=>Policy::partialAuthorization($lots,[6000,4000]));
rejects(fn()=>Policy::partialAuthorization($lots,[0,0]));
rejects(fn()=>Policy::partialAuthorization($lots,[0,4001]));
rejects(fn()=>Policy::partialAuthorizationSelection(array_replace($proof,['undecided_cents'=>0])));
rejects(fn()=>Policy::partialAuthorizationSelection(array_replace($proof,['authorized_cents'=>'3500'])));
$one = ['case_id'=>'10000000-0000-4000-8000-000000000001','state'=>'PARTIAL',
    'requested_cents'=>10000,'authorized_cents'=>10000,'confirmed_cents'=>4000,'reserved_cents'=>6000];
$two = ['case_id'=>'10000000-0000-4000-8000-000000000002','state'=>'DECISION_REQUIRED',
    'requested_cents'=>0,'authorized_cents'=>0,'confirmed_cents'=>0,'reserved_cents'=>8000];
check(Policy::totals([$one, $two]) === ['pending_cents'=>6000,'reserved_cents'=>14000,
    'confirmed_cents'=>4000,'unresolved_cases'=>2]);
rejects(fn() => Policy::totals([$one, $one]));
rejects(fn() => Policy::totals([array_replace($one,['confirmed_cents'=>'4000'])]));
echo "PASS $count pending refund projection assertions\n";
