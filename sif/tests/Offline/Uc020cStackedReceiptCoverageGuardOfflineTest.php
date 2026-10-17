<?php
declare(strict_types=1);

// Invoke the real production fiscal guard using synthetic frozen WEB arrays.
// No PDO/MySQL, checkout, payment, invoice, PDF or AEAT side effects.
require_once dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require_once dirname(__DIR__, 2) . '/src/Service/TemporalCourseInvoiceSnapshotGuard.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\TemporalCourseInvoiceSnapshotGuard;

$checks = 0;
$pass = static function (bool $yes, string $label) use (&$checks): void {
    if (!$yes) throw new LogicException('UC020c receipt coverage: '.$label);
    ++$checks;
};
$reject = static function (array $snapshot, string $label) use (&$checks): void {
    try {
        TemporalCourseInvoiceSnapshotGuard::assertReady($snapshot);
    } catch (SifException $e) {
        if ($e->getCode() !== 409) {
            throw new LogicException('Wrong refusal: '.$label, 0, $e);
        }
        ++$checks;
        return;
    }
    throw new LogicException('Invalid receipt was accepted: '.$label);
};
$discount = [
    'base'=>'100.00', 'amount'=>'28.00',
    'origin'=>'PROMOCIO_TEMPORAL', 'mode'=>'PERCENT',
    'code'=>null, 'id'=>33, 'pct'=>20,
    // Correlation digest, not a fiscal signature or authority to invoice.
    'stacked_composite_fingerprint'=>str_repeat('a', 64),
    'components'=>[
        ['origin'=>'PROMOCIO_TEMPORAL', 'amount'=>'20.00',
         'mode'=>'PERCENT', 'pct'=>20, 'id'=>33, 'code'=>null],
        ['origin'=>'CODI_PROMO', 'amount'=>'8.00',
         'mode'=>'PERCENT', 'pct'=>10, 'id'=>42, 'code'=>'AUTUMN10']
    ],
];
$source = [
    'inscription'=>['TIPUS_DESC'=>20, 'A_PAGAR'=>'72.00'],
    'discount'=>$discount,
    'payment'=>['amount'=>'72.00', 'contract_total'=>'72.00',
        'paid_before'=>'0.00', 'covered_before'=>'0.00']
];
$withPayment=static function (array $values) use ($source): array {
    $copy=$source;
    $copy['payment']=$values;
    return $copy;
};
$envBefore=getenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED');
try {
    putenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED');
    $reject($source, 'explicit fiscal stack gate OFF');
    putenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED=1');

    TemporalCourseInvoiceSnapshotGuard::assertReady($source);
    $pass(true,'full 72-euro payment with immutable contract passes');
    $partial = $withPayment([
        'amount'=>'36.00', 'contract_total'=>'72.00',
        'paid_before'=>'36.00', 'covered_before'=>'36.00'
    ]);
    TemporalCourseInvoiceSnapshotGuard::assertReady($partial);
    $pass(true,'36-euro fraction with frozen contract and paid-before passes');

    TemporalCourseInvoiceSnapshotGuard::assertReady($withPayment(['amount'=>'72.00']));
    $pass(true,'full amount requires no implied prior installment history');

    foreach ([
        'missing receipt amount'=>['contract_total'=>'72.00','paid_before'=>'0.00'],
        'zero receipt amount'=>['amount'=>'0.00','contract_total'=>'72.00'],
        'greater than course net'=>['amount'=>'72.01','contract_total'=>'72.00'],
        'float receipt'=>['amount'=>36.0,'contract_total'=>'72.00'],
        'wrong decimal precision'=>['amount'=>'36.001','contract_total'=>'72.00'],
        'negative receipt'=>['amount'=>'-1.00','contract_total'=>'72.00'],
        'partial without contract'=>['amount'=>'36.00','paid_before'=>'0.00'],
        'partial without paid-before'=>['amount'=>'36.00','contract_total'=>'72.00'],
        'partial without either'=>['amount'=>'36.00'],
        'partial wrong contract'=>[
            'amount'=>'36.00','contract_total'=>'80.00','paid_before'=>'0.00'
        ],
        'full receipt but coverage with no contract'=>[
            'amount'=>'72.00','covered_before'=>'36.00'
        ],
        'full receipt but paid-before with no contract'=>[
            'amount'=>'72.00','paid_before'=>'36.00'
        ],
    ] as $name=>$values) {
        $reject($withPayment($values), $name);
    }
} finally {
    if ($envBefore === false) putenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED');
    else putenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED='.$envBefore);
}
echo "UC020c stacked receipt coverage fiscal guard: {$checks} PASS "
    ."(synthetic, no DB or invoice)\n";
