<?php
declare(strict_types=1);

// UC-020c: invoke the real WEB proof, sequential quote, dual-fingerprint
// writer and PAY/SIF fiscal policy. All data synthetic; no database,
// coupon claim, Redsys payment, invoice, AEAT or side effect.
require_once dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require_once dirname(__DIR__, 2) . '/src/Repository/TemporalCourseSnapshotPolicy.php';
require_once dirname(__DIR__, 2) . '/src/Repository/TemporalCourseStackedSnapshotPolicy.php';
require_once dirname(__DIR__, 3) . '/web/app/inc/CourseTemporalPromotionProof.php';
require_once dirname(__DIR__, 3) . '/web/app/inc/CoursePromotionSequentialQuote.php';
require_once dirname(__DIR__, 3) . '/web/app/inc/CourseTemporalStackedEvidence.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\TemporalCourseStackedSnapshotPolicy;

$checks = 0;
$check = static function (bool $yes, string $label) use (&$checks): void {
    if (!$yes) throw new LogicException('UC020c stacked: ' . $label);
    ++$checks;
};
$rejectWeb = static function (callable $run, string $label) use (&$checks): void {
    try { $run(); }
    catch (RuntimeException $error) { ++$checks; return; }
    throw new LogicException('UC020c WEB stack admitted: ' . $label);
};
$rejectSif = static function (callable $run, string $label) use (&$checks): void {
    try { $run(); }
    catch (SifException $error) {
        if ($error->getCode() !== 409) throw new LogicException('Wrong conflict: ' . $label);
        ++$checks; return;
    }
    throw new LogicException('UC020c SIF stack admitted: ' . $label);
};

$rule = [
    'ID'=>'33','ID_PREU'=>'4','TIPUS'=>'20','CURS'=>'ABC','MES'=>'OCT',
    'PERCENTATGE'=>'20','PREU'=>'80.00',
    'START_EPOCH'=>'100','END_EPOCH'=>'300',
];
$original = CourseTemporalPromotionProof::fromSelectedRow(
    $rule,4,'ABC','30','OCT','100.00',200
);
$coupon = [
    'ID'=>'42','CODI_DESCOMPTE'=>'AUTUMN10','ACUM'=>'1',
    'TIPUS_CALC'=>'0','PERCENTATGE'=>'10','PREU'=>'0.00',
    'PREU_FIX'=>'0.00','USED'=>'0','VALID_NOW'=>'1',
];
$quote = CoursePromotionSequentialQuote::calculate(10000,8000,$coupon);
$couponRowProof = str_repeat('a',64); // Synthetic stand-in for #967 row CAS proof.
$row = CourseTemporalStackedEvidence::freeze($original,$quote,$couponRowProof,91,8123);
$check($row['BASE_AMOUNT']==='100.00' && $row['TEMPORAL_NET_AMOUNT']==='80.00',
    'original price and first net frozen');
$check($row['TEMPORAL_DISCOUNT_AMOUNT']==='20.00'
    && $row['COUPON_DISCOUNT_AMOUNT']==='8.00','two different reductions');
$check($row['TOTAL_DISCOUNT_AMOUNT']==='28.00'
    && $row['FINAL_NET_AMOUNT']==='72.00','sequential net is 72 EUR');
$check($row['COUPON_ACUM']===1 && $row['COUPON_CODE']==='AUTUMN10',
    'coupon identity and accumulation frozen');
$check(strlen($row['COMPOSITE_FINGERPRINT'])===64
    && $row['TEMPORAL_RULE_FINGERPRINT']===$original['rule_fingerprint'],
    'commercial fingerprint links to original promotion');

$temporal = [
    'IDPAG'=>'8123','ID_PREU'=>'4','TIPUS'=>'20','DESCOMPTE_ID'=>'33',
    'CURS_SCOPE'=>'ABC','MES_SCOPE'=>'OCT',
    'ENROLLMENT_COURSE_CODE'=>'ABC','ENROLLMENT_HOURS'=>'30',
    'ENROLLMENT_EDITION'=>'OCT',
    'RULE_VALID_FROM_EPOCH'=>'100','RULE_VALID_TO_EPOCH'=>'300',
    'RULE_EVALUATED_AT_EPOCH'=>'200','PERCENTATGE'=>'20',
    'BASE_AMOUNT'=>'100.00','DISCOUNT_AMOUNT'=>'20.00',
    'NET_AMOUNT'=>'80.00','RULE_FINGERPRINT'=>$original['rule_fingerprint'],
];
$inscription = [
    'ID'=>91,'CURS'=>'ABC','MES'=>'OCT','TIPUS_DESC'=>20,'A_PAGAR'=>'72.00',
];
$course = ['ID_PREU'=>999,'HORES'=>'60']; // Mutable course must not reprice.
$read = static fn(array $r,array $orig,array $insc) =>
    TemporalCourseStackedSnapshotPolicy::fromRows($r,$orig,$insc,[],8123);
$verified = $read($row,$temporal,$inscription);
$check($verified['base']==='100.00' && $verified['amount']==='28.00',
    'SIF preserves 100 gross and 28 cumulative discount');
$check(count($verified['components'])===2,
    'SIF has exactly two separately accounted reductions');
$check($verified['components'][0]['amount']==='20.00'
    && $verified['components'][0]['origin']==='PROMOCIO_TEMPORAL',
    'first component temporal original');
$check($verified['components'][1]['amount']==='8.00'
    && $verified['components'][1]['code']==='AUTUMN10'
    && $verified['components'][1]['pct']===10,
    'second component coupon on previous net');
$check($verified['stacked_composite_fingerprint']===$row['COMPOSITE_FINGERPRINT'],
    'SIF composite fingerprint exactly identical to WEB frozen fingerprint');
$check($verified['components'][0]['id']===33
    && $verified['components'][1]['id']===42,
    'sources remain separate with distinct IDs');

foreach ([
    'wrong paid net'=>[$row,$temporal,array_replace($inscription,['A_PAGAR'=>'80.00'])],
    'wrong coupon amount'=>[array_replace($row,['COUPON_DISCOUNT_AMOUNT'=>'9.00']),$temporal,$inscription],
    'wrong original discount'=>[array_replace($row,['TEMPORAL_DISCOUNT_AMOUNT'=>'19.00']),$temporal,$inscription],
    'wrong final net'=>[array_replace($row,['FINAL_NET_AMOUNT'=>'71.00']),$temporal,$inscription],
    'wrong coupon basis'=>[array_replace($row,['COUPON_BASIS_AMOUNT'=>'100.00']),$temporal,$inscription],
    'wrong coupon ID'=>[array_replace($row,['COUPON_ID'=>43]),$temporal,$inscription],
    'wrong code'=>[array_replace($row,['COUPON_CODE'=>'FAKE10']),$temporal,$inscription],
    'wrong accumulation'=>[array_replace($row,['COUPON_ACUM'=>0]),$temporal,$inscription],
    'wrong mode'=>[array_replace($row,['COUPON_MODE'=>1]),$temporal,$inscription],
    'wrong percent'=>[array_replace($row,['COUPON_PERCENT'=>11]),$temporal,$inscription],
    'corrupt quote'=>[array_replace($row,['QUOTE_FINGERPRINT'=>str_repeat('0',64)]),$temporal,$inscription],
    'corrupt composite'=>[array_replace($row,['COMPOSITE_FINGERPRINT'=>str_repeat('0',64)]),$temporal,$inscription],
    'different coupon row proof'=>[array_replace($row,['COUPON_ROW_FINGERPRINT'=>str_repeat('b',64)]),$temporal,$inscription],
    'different temporal proof'=>[array_replace($row,['TEMPORAL_RULE_FINGERPRINT'=>str_repeat('b',64)]),$temporal,$inscription],
    'wrong enrollment'=>[array_replace($row,['ID_INSC'=>92]),$temporal,$inscription],
    'wrong IDPAG'=>[array_replace($row,['IDPAG'=>8124]),$temporal,$inscription],
    'tampered original'=>[$row,array_replace($temporal,['DESCOMPTE_ID'=>'34']),$inscription],
    'wrong original type'=>[$row,$temporal,array_replace($inscription,['TIPUS_DESC'=>21])],
] as $label=>[$stack,$temporalInput,$insc]) {
    $rejectSif(static fn()=>$read($stack,$temporalInput,$insc),$label);
}
$rejectWeb(
    static fn()=>CourseTemporalStackedEvidence::freeze(
        $original,CoursePromotionSequentialQuote::calculate(
            10000,8000,array_replace($coupon,['ACUM'=>'0'])
        ),$couponRowProof,91,8123
    ),
    'nonaccumulative coupon is not a dual temporal component'
);
$rejectWeb(
    static fn()=>CourseTemporalStackedEvidence::freeze(
        $original,$quote,'abc',91,8123
    ),'not a canonical row fingerprint'
);
$badQuote = $quote;
$badQuote['promotion_reduction_cents'] = 801;
$rejectWeb(
    static fn()=>CourseTemporalStackedEvidence::freeze(
        $original,$badQuote,$couponRowProof,91,8123
    ),'modified reduction cannot replace approved quote'
);
echo "UC-020c WEB/SIF dual immutable evidence parity: {$checks} PASS (pure, no claim/invoice)\n";
