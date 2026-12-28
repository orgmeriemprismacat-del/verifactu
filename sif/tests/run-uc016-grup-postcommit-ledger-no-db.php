<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupPaymentAllocationPayloadAdapter;
use Prisma\Sif\Service\GroupPaymentAllocationPlanner;
use Prisma\Sif\Service\SharedReceiptLegacyLedgerPolicy;

/**
 * UC-016: pure cross-service regression for one commercial IDPAG with three
 * GRUP enrollments and one legitimate pre-issued invoice. No PDO/HTTP/SMTP.
 * Source IDs and invoice coverage are fixture data, not persisted evidence.
 */
$operation = '00000000-0000-4000-8000-000000001501';
$invoice = '00000000-0000-4000-8000-000000001500';
$ids = [701, 702, 703];
$lines = array_map(static fn (int $id): array => ['id_insc' => $id, 'amount' => '100.00'], $ids);
$intervals = [['0.00', '80.00'], ['80.00', '200.00'], ['200.00', '300.00']];
$payments = [
    '00000000-0000-4000-8000-000000001502',
    '00000000-0000-4000-8000-000000001503',
    '00000000-0000-4000-8000-000000001504',
];
$planner = new GroupPaymentAllocationPlanner();
$adapter = new GroupPaymentAllocationPayloadAdapter();
$guard = new SharedReceiptLegacyLedgerPolicy();
$allocations = [];
$lots = [];
foreach ($intervals as $i => [$before, $after]) {
    $plan = $planner->plan($lines, $before, $after);
    $rows = $adapter->adapt($invoice, $plan);
    $allocations[] = [
        'uuid_payment' => $payments[$i], 'uuid_factura' => $invoice,
        'amount' => $plan['payment_amount'], 'receipt_amount' => $plan['payment_amount'],
        'global_allocated' => $plan['payment_amount'], 'status' => 'CONFIRMED',
        'movement_type' => 'CHARGE',
    ];
    foreach ($rows as $row) {
        $id = $row['id_insc'];
        $lots[] = [
            'uuid_payment' => $payments[$i], 'uuid_factura' => $invoice,
            'amount' => $row['amount'], 'id_insc' => $id,
            'invoice_line_id' => $id - 690, 'movement_type' => 'EXTERNAL_ALLOCATION',
            'owner_evidence' => 'fixed-test-owner-proof-' . $i . '-' . $id,
            'owner_source_type' => 'GRUP', 'fiscal_source_type' => 'INSCRIPCIO',
            'fiscal_source_id' => $id, 'line_operation' => $operation,
            'link_type' => 'MATERIALISED_AS',
        ];
    }
}
$caps = [701 => ['cap' => 10000, 'paid' => 0], 702 => ['cap' => 10000, 'paid' => 0], 703 => ['cap' => 10000, 'paid' => 0]];
$fixture = ['allocations' => $allocations, 'lots' => $lots, 'caps' => $caps, 'required' => $payments[2]];

function uc016LedgerSame(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . json_encode($expected) . ', got ' . json_encode($actual));
    }
}

function uc016LedgerReject(callable $action): void
{
    try {
        $action();
    } catch (SifException $e) {
        uc016LedgerSame(409, $e->getCode());
        return;
    }
    throw new RuntimeException('Expected SifException 409');
}

$verify = static function (array $f) use ($guard, $operation): array {
    return $guard->verify($operation, $f['required'], 'GRUP', $f['allocations'], $f['lots'], $f['caps']);
};
$tests = [
    'three receipts reconcile all three enrollments on one invoice' => static function () use ($verify, $fixture): void {
        uc016LedgerSame([
            'paid_by_enrollment' => [701 => 10000, 702 => 10000, 703 => 10000],
            'payment_count' => 3, 'lot_count' => 4,
        ], $verify($fixture));
    },
    'first receipt can project partial verified balance only' => static function () use ($verify, $fixture): void {
        $f = $fixture;
        $f['allocations'] = [$f['allocations'][0]];
        $f['lots'] = [$f['lots'][0]];
        $f['required'] = $f['allocations'][0]['uuid_payment'];
        uc016LedgerSame([701 => 8000, 702 => 0, 703 => 0], $verify($f)['paid_by_enrollment']);
    },
    'distinct installment lots may not reuse one original ownership UUID' => static function () use ($verify, $fixture): void {
        $f=$fixture;$f['lots'][1]['owner_evidence']=$f['lots'][0]['owner_evidence'];
        uc016LedgerReject(static fn () => $verify($f));
    },
    'partition initialization without a receipt contains zero paid amounts' => static function () use ($guard,$operation,$caps): void {
        uc016LedgerSame([701=>0,702=>0,703=>0],$guard->verify($operation,null,'GRUP',[],[],$caps)['paid_by_enrollment']);
    },
    'missing final member lot blocks WEB projection' => static function () use ($verify, $fixture): void {
        $f = $fixture; array_pop($f['lots']);
        uc016LedgerReject(static fn () => $verify($f));
    },
    'duplicate fund lot blocks replay projection' => static function () use ($verify, $fixture): void {
        $f = $fixture; $f['lots'][] = $f['lots'][0];
        uc016LedgerReject(static fn () => $verify($f));
    },
    'different fiscal enrollment source blocked' => static function () use ($verify, $fixture): void {
        $f = $fixture; $f['lots'][0]['fiscal_source_id'] = 702;
        uc016LedgerReject(static fn () => $verify($f));
    },
    'numeric-string canonical lot identifiers remain valid' => static function () use ($verify, $fixture): void {
        $f = $fixture;
        $f['lots'][0]['id_insc'] = '701';
        $f['lots'][0]['fiscal_source_id'] = '701';
        $f['lots'][0]['invoice_line_id'] = '11';
        uc016LedgerSame([701 => 10000, 702 => 10000, 703 => 10000], $verify($f)['paid_by_enrollment']);
    },
    'noncanonical lot fiscal source must not alias a real inscription' => static function () use ($verify, $fixture): void {
        foreach (['701tail', '0701', '7.01e2', '701.0', '99999999999999999999999', true, []] as $alias) {
            $f = $fixture;
            $f['lots'][0]['fiscal_source_id'] = $alias;
            uc016LedgerReject(static fn () => $verify($f));
        }
    },
    'noncanonical lot enrollment destination must not alias a real inscription' => static function () use ($verify, $fixture): void {
        foreach (['701tail', '0701', '7.01e2', '99999999999999999999999', true, []] as $alias) {
            $f = $fixture;
            $f['lots'][0]['id_insc'] = $alias;
            uc016LedgerReject(static fn () => $verify($f));
        }
    },
    'noncanonical invoice line ID must not alias a fiscal line' => static function () use ($verify, $fixture): void {
        foreach (['11tail', '011', '1.1e1', '99999999999999999999999', true, []] as $alias) {
            $f = $fixture;
            $f['lots'][0]['invoice_line_id'] = $alias;
            uc016LedgerReject(static fn () => $verify($f));
        }
    },
    'missing immutable fund owner blocks projection' => static function () use ($verify, $fixture): void {
        $f = $fixture; $f['lots'][0]['owner_evidence'] = '';
        uc016LedgerReject(static fn () => $verify($f));
    },
    'foreign commercial operation blocks projection' => static function () use ($verify, $fixture): void {
        $f = $fixture; $f['lots'][0]['line_operation'] = '00000000-0000-4000-8000-000000001599';
        uc016LedgerReject(static fn () => $verify($f));
    },
    'unallocated bank balance blocks projection' => static function () use ($verify, $fixture): void {
        $f = $fixture; $f['allocations'][0]['global_allocated'] = '79.99';
        uc016LedgerReject(static fn () => $verify($f));
    },
    'unconfirmed receipt cannot be projected to members' => static function () use ($verify, $fixture): void {
        $f = $fixture; $f['allocations'][1]['status'] = 'PENDING';
        uc016LedgerReject(static fn () => $verify($f));
    },
    'foreign invoice fund lot blocks projection' => static function () use ($verify, $fixture): void {
        $f = $fixture; $f['lots'][1]['uuid_factura'] = '00000000-0000-4000-8000-000000001599';
        uc016LedgerReject(static fn () => $verify($f));
    },
    'missing required receipt blocks projection' => static function () use ($verify, $fixture): void {
        $f = $fixture; $f['required'] = '00000000-0000-4000-8000-000000001599';
        uc016LedgerReject(static fn () => $verify($f));
    },
    'member overpayment cannot be hidden by group balance' => static function () use ($verify, $fixture): void {
        $f = $fixture;
        $f['lots'][3]['id_insc'] = 702;
        $f['lots'][3]['fiscal_source_id'] = 702;
        $f['lots'][3]['invoice_line_id'] = 12;
        uc016LedgerReject(static fn () => $verify($f));
    },
];
// A previously approved cash debit and a later compensation are separate
// economic events. Input proof is the output of the locked owner reader.
$tests['approved shared refund and compensation preserve net member funds'] = static function()use($guard,$operation,$fixture,$invoice):void{
    $f=$fixture;$proofs=[];
    foreach([['REFUND','REFUND_EXIT','00000000-0000-4000-8000-000000001601','exit-1','20.00'],
             ['COMPENSATION','COMPENSATION_ALLOCATION','00000000-0000-4000-8000-000000001602','allocation-1','15.00']] as [$kind,$type,$pay,$move,$amount]){
        $f['allocations'][]=['uuid_payment'=>$pay,'uuid_factura'=>$invoice,'amount'=>$amount,'receipt_amount'=>$amount,
            'global_allocated'=>$amount,'status'=>'CONFIRMED','movement_type'=>$kind];
        $lot=array_replace($f['lots'][0],['uuid_payment'=>$pay,'movement_type'=>$type,'owner_evidence'=>$move,'amount'=>$amount]);
        $f['lots'][]=$lot;
        $proofs[$move]=[$pay,$invoice,11,701,(int)$amount*100,$type];
    }
    uc016LedgerSame([701=>9500,702=>10000,703=>10000],
        $guard->verify($operation,$pay,'GRUP',$f['allocations'],$f['lots'],$f['caps'],[],$proofs)['paid_by_enrollment']);
    uc016LedgerReject(fn()=>$guard->verify($operation,$pay,'GRUP',$f['allocations'],$f['lots'],$f['caps']));
    $proofs['allocation-1'][3]=702;
    uc016LedgerReject(fn()=>$guard->verify($operation,$pay,'GRUP',$f['allocations'],$f['lots'],$f['caps'],[],$proofs));
};

$pass = 0; $fail = 0;
foreach ($tests as $name => $test) {
    try { $test(); echo "[PASS] {$name}\n"; ++$pass; }
    catch (Throwable $e) { echo "[FAIL] {$name}: {$e->getMessage()}\n"; ++$fail; }
}
echo "{$pass} PASS / {$fail} FAIL (UC-016 pure ledger projection, no DB or Redsys)\n";
exit($fail === 0 ? 0 : 1);
