<?php
declare(strict_types=1);

// UC-020c / UC-020d: execute the REAL production fiscal snapshot guard.
// No database, AEAT, external HTTP, invoice or payment write.
// Use PHP -n; synthetic fixtures, explicit flag reset at the end.
require_once dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require_once dirname(__DIR__, 2) . '/src/Service/TemporalCourseInvoiceSnapshotGuard.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\TemporalCourseInvoiceSnapshotGuard;

$checks = 0;
$assert = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new LogicException('FAIL ' . $label);
    ++$checks;
};
$reject = static function (callable $callback, string $label) use (&$checks): void {
    try {
        $callback();
    } catch (SifException $error) {
        if ($error->getCode() !== 409) {
            throw new LogicException('FAIL wrong conflict for ' . $label, 0, $error);
        }
        ++$checks;
        return;
    }
    throw new LogicException('FAIL admitted ' . $label);
};

$discount = [
    'base' => '100.00',
    'amount' => '28.00',
    'origin' => 'PROMOCIO_TEMPORAL',
    'mode' => 'PERCENT',
    'code' => null,
    'id' => 33,
    'pct' => 20,
    // Digest is a correlation field, NOT an authorization signature.
    'stacked_composite_fingerprint' => str_repeat('a', 64),
    'components' => [
        ['origin'=>'PROMOCIO_TEMPORAL', 'amount'=>'20.00', 'mode'=>'PERCENT',
         'pct'=>20, 'id'=>33, 'code'=>null],
        ['origin'=>'CODI_PROMO', 'amount'=>'8.00', 'mode'=>'PERCENT',
         'pct'=>10, 'id'=>42, 'code'=>'AUTUMN10'],
    ],
];
$snapshot = [
    'inscription' => ['TIPUS_DESC'=>20, 'A_PAGAR'=>'72.00'],
    'discount' => $discount,
    'payment' => ['amount'=>'72.00','contract_total'=>'72.00','paid_before'=>'0.00'],
];
$verify = static fn(array $s) => TemporalCourseInvoiceSnapshotGuard::assertReady($s);
$previous = getenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED');
try {
    putenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED');
    $reject(static fn() => $verify($snapshot), 'stacked flag OFF refuses fiscal payload');
    putenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED=1');
    $verify($snapshot);
    $assert(true, '100 gross minus 20 temporal and 8 coupon = 72 net');
    $partial = $snapshot;
    $partial['payment'] = [
        'amount'=>'36.00', 'contract_total'=>'72.00', 'paid_before'=>'36.00'
    ];
    $verify($partial);
    $assert(true, 'fraction with complete frozen contract passes');
    $ordinary = $snapshot;
    unset($ordinary['discount']['components'],
          $ordinary['discount']['stacked_composite_fingerprint']);
    $ordinary['discount']['amount'] = '20.00';
    $ordinary['inscription']['A_PAGAR'] = '80.00';
    $ordinary['payment'] = ['amount'=>'80.00','contract_total'=>'80.00'];
    $verify($ordinary);
    $assert(true, 'ordinary single temporal discount remains valid');
    putenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED=0');
    $verify($ordinary);
    $assert(true, 'ordinary temporal-only mode still valid with stack OFF');
    putenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED=1');

    foreach ([
        'bad accumulated net' => ['inscription'=>['A_PAGAR'=>'80.00']],
        'wrong category' => ['inscription'=>['TIPUS_DESC'=>0]],
        'coerced category text' => ['inscription'=>['TIPUS_DESC'=>'20junk']],
        'coerced category float' => ['inscription'=>['TIPUS_DESC'=>20.0]],
        'no fiscal payment' => ['payment'=>null],
        'wrong contract total' => ['payment'=>['amount'=>'72.00','contract_total'=>'80.00']],
        'fraction without contract' => ['payment'=>['amount'=>'36.00','paid_before'=>'36.00']],
        'first fraction without frozen contract' => ['payment'=>['amount'=>'36.00']],
        'fraction without ledger paid-before' => ['payment'=>['amount'=>'36.00','contract_total'=>'72.00']],
        'overpayment without matching enrollment' => ['payment'=>['amount'=>'73.00','contract_total'=>'72.00']],
        'zero current payment' => ['payment'=>['amount'=>'0.00','contract_total'=>'72.00']],
        'paid-before plus full net over contract' => ['payment'=>['amount'=>'72.00','contract_total'=>'72.00','paid_before'=>'36.00']],
        'paid-before plus new half exceeds contract' => ['payment'=>['amount'=>'36.00','contract_total'=>'72.00','paid_before'=>'50.00']],
        'explicit null paid-before cannot masquerade as absent' => ['payment'=>['amount'=>'36.00','contract_total'=>'72.00','paid_before'=>null]],
        'nonzero covered-before without paid-before' => ['payment'=>['amount'=>'72.00','contract_total'=>'72.00','covered_before'=>'36.00']],
    ] as $label=>$replacement) {
        $changed = array_replace($snapshot, $replacement);
        $reject(static fn()=>$verify($changed), $label);
    }
    $patch = static function (string $key, mixed $value) use ($snapshot): array {
        $changed = $snapshot;
        $changed['discount'][$key] = $value;
        return $changed;
    };
    foreach ([
        'untrusted origin'=>['origin'=>'BROWSER'],
        'missing source digest'=>['stacked_composite_fingerprint'=>null],
        'invalid source digest'=>['stacked_composite_fingerprint'=>str_repeat('z',64)],
        'bad total reduction'=>['amount'=>'29.00'],
        'gross mismatch'=>['base'=>'101.00'],
        'wrong first percent'=>['pct'=>21],
        'wrong discount mode'=>['mode'=>'FIXED'],
        'null code replaced'=>['code'=>'FAKE'],
        'not two components'=>['components'=>[$discount['components'][0]]],
        'three components'=>['components'=>array_merge($discount['components'],[$discount['components'][1]])],
    ] as $label=>$field) {
        $changed=$snapshot;
        $changed['discount']=array_replace($discount,$field);
        $reject(static fn()=>$verify($changed),$label);
    }
    foreach ([
        'changed first amount'=>[0,'amount','19.00'],
        'changed first origin'=>[0,'origin','CODI_PROMO'],
        'changed first code'=>[0,'code','TEST'],
        'changed first percent'=>[0,'pct',21],
        'changed first ID'=>[0,'id',34],
        'changed second amount'=>[1,'amount','9.00'],
        'changed second origin'=>[1,'origin','PROMOCIO_TEMPORAL'],
        'changed second code'=>[1,'code','AUTUMN#10'],
        'changed second mode'=>[1,'mode','OTHER'],
        'changed second percent'=>[1,'pct',11],
        'changed second ID'=>[1,'id',null],
        'nonpercentage coupon with percent'=>[1,'mode','AMOUNT'],
    ] as $label=>[$index,$field,$value]) {
        $changed=$snapshot;
        $changed['discount']['components'][$index][$field]=$value;
        $reject(static fn()=>$verify($changed),$label);
    }
    $relabel = $snapshot;
    $relabel['inscription']['TIPUS_DESC'] = 0;
    $relabel['discount']['origin'] = 'CODI_PROMO';
    $reject(static fn() => $verify($relabel),
        'stacked fingerprint cannot bypass temporal guard by relabeling type and origin');
    $relabelNoMarker = $relabel;
    unset($relabelNoMarker['discount']['stacked_composite_fingerprint']);
    $reject(static fn() => $verify($relabelNoMarker),
        'temporal component alone still requires original temporal source/type');
    $generic = $relabelNoMarker;
    $generic['discount']['components'][0]['origin'] = 'CODI_PROMO';
    $verify($generic);
    $assert(true, 'unrelated non-temporal component decision retains its own guard');
    foreach (['AMOUNT','FIXED'] as $mode) {
        $changed=$snapshot;
        $changed['discount']['components'][1]['mode']=$mode;
        $changed['discount']['components'][1]['pct']=null;
        $verify($changed);
        $assert(true, 'nonpercentage coupon ' . $mode . ' remains separate');
    }
} finally {
    if ($previous === false) putenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED');
    else putenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED=' . $previous);
}
echo "UC020cStackedFiscalGuardOfflineTest: {$checks} PASS; no DB/SMTP/Redsys/AEAT\n";
