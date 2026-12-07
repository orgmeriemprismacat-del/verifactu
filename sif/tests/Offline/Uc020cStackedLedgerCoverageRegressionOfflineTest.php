<?php
declare(strict_types=1);

// UC-020c: protect frozen stacked receipt coverage with the REAL fiscal guard.
// The owner #978 patch rejects paid_before=null as malformed, not missing.
// This used to fail before owner fix and is now a normal offline regression.
// Invokes the actual fiscal guard, not a mock. No DB, HTTP or payment.
require_once dirname(__DIR__, 2).'/src/Exception/SifException.php';
require_once dirname(__DIR__, 2).'/src/Service/TemporalCourseInvoiceSnapshotGuard.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\TemporalCourseInvoiceSnapshotGuard;

$original = getenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED');
$discount = [
    'base'=>'100.00','amount'=>'28.00','origin'=>'PROMOCIO_TEMPORAL',
    'mode'=>'PERCENT','code'=>null,'id'=>33,'pct'=>20,
    'stacked_composite_fingerprint'=>str_repeat('a',64),
    'components'=>[
        ['origin'=>'PROMOCIO_TEMPORAL','amount'=>'20.00','mode'=>'PERCENT','pct'=>20,'id'=>33,'code'=>null],
        ['origin'=>'CODI_PROMO','amount'=>'8.00','mode'=>'PERCENT','pct'=>10,'id'=>42,'code'=>'AUTUMN10'],
    ],
];
$invalid = [
    'paid_before not a decimal'=>'not-an-amount',
    'paid_before null'=>null,
    'negative paid_before'=>'-1.00',
    'paid_before exceeds contract'=>'999.00',
    'paid_before plus receipt exceeds contract'=>'60.00',
];
$failures = [];
try {
    putenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED=1');
    foreach ($invalid as $name=>$paidBefore) {
        $snapshot = [
            'inscription'=>['TIPUS_DESC'=>20,'A_PAGAR'=>'72.00'],
            'discount'=>$discount,
            'payment'=>[
                'amount'=>'36.00',
                'contract_total'=>'72.00',
                'paid_before'=>$paidBefore,
            ],
        ];
        try {
            TemporalCourseInvoiceSnapshotGuard::assertReady($snapshot);
            $failures[] = $name;
        } catch (SifException $e) {
            if ($e->getCode() !== 409) {
                throw new LogicException('Unexpected conflict code for '.$name, 0, $e);
            }
        }
    }
} finally {
    if ($original === false) putenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED');
    else putenv('SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED='.$original);
}
if ($failures !== []) {
    fwrite(STDERR, 'FAIL UC020c fiscal guard accepted '.count($failures).
        ' invalid frozen installment coverage cases: '.implode('; ', $failures)."\n");
    exit(1);
}
echo 'UC020c stacked frozen ledger coverage regression: '.count($invalid).
    " PASS (synthetic, no DB)\n";
