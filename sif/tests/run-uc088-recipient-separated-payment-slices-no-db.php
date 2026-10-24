<?php

declare(strict_types=1);

/**
 * DEC-UC088 pure one-recipient-per-payment partition. NO DB, no bank, no AEAT.
 * Native execution with full checkout is deferred to release test phase.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackRecipientPaymentSlicePlanner as Planner;

$checks = 0;
$ok = static function (bool $value, string $reason) use (&$checks): void {
    if (!$value) throw new RuntimeException('FAIL: ' . $reason);
    ++$checks;
};
$reject = static function (int $status, callable $action, string $reason) use ($ok): void {
    try {
        $action();
    } catch (SifException $error) {
        $ok($error->getCode() === $status, $reason . ' error code');
        return;
    }
    throw new RuntimeException('FAIL: accepted ' . $reason);
};
$A = 'NIF:12345678Z';
$B = 'NIF:B12345678';
$locked = [
    ['idpag'=>940,'id_insc'=>703, 'uuid_line'=>'aaaa0003-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'recipient_key'=>$B, 'pending_amount'=>'0.45',
        'coverage_status'=>'LOCKED_RECONCILED','invoice_uuid'=>null],
    ['idpag'=>940,'id_insc'=>701, 'uuid_line'=>'aaaa0001-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'recipient_key'=>$A, 'pending_amount'=>'0.30',
        'coverage_status'=>'LOCKED_RECONCILED',
        'invoice_uuid'=>'22222222-2222-4222-8222-222222222222'],
    ['idpag'=>940,'id_insc'=>704, 'uuid_line'=>'aaaa0004-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'recipient_key'=>$B, 'pending_amount'=>'0.00',
        'coverage_status'=>'LOCKED_RECONCILED', 'invoice_uuid'=>null],
    ['idpag'=>940,'id_insc'=>702, 'uuid_line'=>'aaaa0002-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'recipient_key'=>$A, 'pending_amount'=>'0.20',
        'coverage_status'=>'LOCKED_RECONCILED', 'invoice_uuid'=>null],
];
$plan = Planner::fromReconciledScope(940, $locked);
$summary = $plan->payableRecipients();
$ok(count($summary) === 2, 'two economic payments are necessary');
$ok($summary[0]['recipient_key'] === $A, 'canonical recipient sorting A');
$ok($summary[1]['recipient_key'] === $B, 'canonical recipient sorting B');
$ok($summary[0]['pending_amount'] === '0.50', 'A exact sum');
$ok($summary[1]['pending_amount'] === '0.45', 'B exact sum excluding fully covered');
$ok($summary[0]['inscription_ids'] === [701,702], 'enrollment order independent of caller');
$ok($summary[1]['inscription_ids'] === [703], 'fully covered B skipped');

$first = $plan->selectPayment($A, '0.40');
$ok($first['recipient_key'] === $A && $first['idpag'] === 940, 'first receipt identity');
$ok($first['receipt_amount'] === '0.40', 'first receipt exact amount');
$ok($first['remaining_for_recipient'] === '0.10', 'A pending balance after receipt');
$ok(array_column($first['allocations'], 'amount') === ['0.30', '0.10'],
    'partial A allocation is exact and enrollment ordered');
$ok(array_column($first['allocations'], 'id_insc') === [701,702], 'A stays within its own enrollments');

// DEC-UC088 explicit selected enrollment subset: the same fiscal receiver
// may own multiple enrollments, but a payment may select only one of them.
$selected = $plan->selectPayment($A, '0.20', [702]);
$ok(array_column($selected['allocations'], 'id_insc') === [702],
    'explicit selection cannot debit earlier same-recipient enrollment');
$ok(array_column($selected['allocations'], 'amount') === ['0.20'],
    'selection transfers exactly its own cents');
$ok($selected['remaining_for_recipient'] === '0.30',
    'remaining amount includes all same-recipient enrollment debt');
$reject(409, static fn() => $plan->selectPayment($A, '0.20', [703]),
    'other recipient enrollment cannot enter selected subset');
$reject(409, static fn() => $plan->selectPayment($A, '0.21', [702]),
    'selected enrollment cannot overdraw another same-receiver balance');
$reject(409, static fn() => $plan->selectPayment($A, '0.25', [701,702]),
    'all explicitly selected enrollments must receive positive cents');
$reject(422, static fn() => $plan->selectPayment($A, '0.20', []),
    'empty selection invalid');
$reject(422, static fn() => $plan->selectPayment($A, '0.20', ['702']),
    'string-selected enrollment invalid');
$reject(422, static fn() => $plan->selectPayment($A, '0.20', [702,702]),
    'duplicate selected enrollment invalid');
$reject(422, static fn() => $plan->selectPayment($A, '0.20', [702 => 702]),
    'associative selection invalid');

$second = $plan->selectPayment($B, '0.45');
$ok($second['receipt_amount'] === '0.45', 'separate B full receipt');
$ok($second['remaining_for_recipient'] === '0.00', 'B settled');
$ok(array_column($second['allocations'], 'id_insc') === [703], 'B cannot use A invoice');
$ok(!array_key_exists('ds_order', $first) && !array_key_exists('uuid_payment', $second),
    'pure plan never invents a bank charge or payment UUID');
$ok(Planner::fromReconciledScope(940, array_reverse($locked))->payableRecipients() === $summary,
    'deterministic independent of query row ordering');

$reject(409, static fn() => $plan->selectPayment('NIF:OTHER1234', '0.01'),
    'foreign recipient cannot share this IDPAG scope');
$reject(409, static fn() => $plan->selectPayment($A, '0.51'),
    'A cannot consume B pending cents');
$reject(409, static fn() => $plan->selectPayment($B, '0.46'),
    'B cannot consume A pending cents');
foreach (['0.00', '0.001', '-0.01', '01.00', '1e0', ' 0.10', '0,10'] as $bad) {
    $reject(422, static fn() => $plan->selectPayment($A, $bad),
        'invalid or zero exact payment ' . $bad);
}
foreach ([
    ['idpag'=>941], ['recipient_key'=>'NIF:1234567Z'],
    ['coverage_status'=>'REVIEW'], ['pending_amount'=>'0.001'],
    ['pending_amount'=>'-0.01'], ['pending_amount'=>1.25],
    ['uuid_line'=>'bad'], ['id_insc'=>'701'], ['id_insc'=>0],
] as $bad) {
    $scope = $locked;
    $scope[1] = array_replace($scope[1], $bad);
    $reject(str_contains(json_encode($bad), 'pending_amount') ? 422 : 409,
        static fn() => Planner::fromReconciledScope(940, $scope),
        'untrusted commercial row ' . json_encode($bad));
}
$scope = $locked; $scope[1]['id_insc'] = 702;
$reject(409, static fn() => Planner::fromReconciledScope(940, $scope),
    'duplicated enrollment');
$scope = $locked; $scope[1]['uuid_line'] = $scope[0]['uuid_line'];
$reject(409, static fn() => Planner::fromReconciledScope(940, $scope),
    'duplicated commercial line');
$scope = $locked; $scope[0]['invoice_uuid'] = $scope[1]['invoice_uuid'];
$reject(409, static fn() => Planner::fromReconciledScope(940, $scope),
    'same historical invoice cannot be assigned to different recipients');
$scope = $locked;
foreach ($scope as &$row) $row['recipient_key'] = $A;
unset($row);
$reject(409, static fn() => Planner::fromReconciledScope(940, $scope),
    'single recipient continues on existing payment path');
$scope = $locked;
foreach ($scope as &$row) $row['pending_amount'] = '0.00';
unset($row);
$reject(409, static fn() => Planner::fromReconciledScope(940, $scope),
    'all fiscal coverage already settled');
echo "DEC-UC088 separated PACK payment slice pure: {$checks} PASS (no DB/REDSYS).\n";
