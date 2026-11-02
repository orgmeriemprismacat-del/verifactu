<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/CoursePromotionClaimFingerprint.php';

$base = [
    'ID'=>5, 'CODI_DESCOMPTE'=>'PROMO10', 'DNI'=>'00000000T', 'MES'=>'10',
    'CURS'=>'30', 'PERCENTATGE'=>10, 'USED'=>0,
    'DATAI'=>'2026-10-01 00:00:00', 'DATAF'=>'2026-10-31 23:59:59',
    'TIPUS_CALC'=>0, 'PREU'=>'0.00', 'PREU_FIX'=>'0.00', 'ACUM'=>0,
];
$count=0;
$expect = static function (bool $okay, string $name) use (&$count): void {
    if (!$okay) throw new RuntimeException('FAIL '.$name);
    $count++;
};
$proof = CoursePromotionClaimFingerprint::fingerprint($base);
$expect(strlen($proof) === 64, 'sha256');
$expect(CoursePromotionClaimFingerprint::matches($proof, $base), 'unchanged row');
foreach ([
    'ID'=>6, 'CODI_DESCOMPTE'=>'ANOTHER', 'DNI'=>'11111111H',
    'MES'=>'11', 'CURS'=>'40', 'PERCENTATGE'=>15,
    'USED'=>1, 'DATAI'=>'2026-10-02 00:00:00',
    'DATAF'=>'2026-10-30 23:59:59', 'TIPUS_CALC'=>1,
    'PREU'=>'20.00', 'PREU_FIX'=>'15.00', 'ACUM'=>1,
] as $field=>$changed) {
    $row=$base;
    $row[$field]=$changed;
    $expect(!CoursePromotionClaimFingerprint::matches($proof,$row), 'changed '.$field);
}
$expect(!CoursePromotionClaimFingerprint::matches('oops',$base), 'reject forged digest');
$expect(!CoursePromotionClaimFingerprint::matches(null,$base), 'reject missing digest');
$coerced=$base;
$coerced['USED']='0';
$coerced['PERCENTATGE']='10';
$expect(CoursePromotionClaimFingerprint::matches($proof,$coerced), 'stable numeric fetch');
$nullHolder=$base;
$nullHolder['DNI']=null;
$expect(!CoursePromotionClaimFingerprint::matches($proof,$nullHolder), 'holder null distinguishable');
foreach (['DNI','ID','DATAF'] as $missing) {
    $invalid=$base;
    unset($invalid[$missing]);
    try {
        CoursePromotionClaimFingerprint::fingerprint($invalid);
        throw new LogicException('Invalid row accepted '.$missing);
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) throw $e;
        $expect($e->getMessage() === 'COURSE_PROMOTION_CLAIM_EVIDENCE_INCOMPLETE','missing '.$missing);
    }
}
$invalid=$base;
$invalid['DNI']=[];
try {
    CoursePromotionClaimFingerprint::fingerprint($invalid);
    throw new LogicException('Array holder accepted');
} catch (RuntimeException $e) {
    if ($e instanceof LogicException) throw $e;
    $expect($e->getMessage() === 'COURSE_PROMOTION_CLAIM_EVIDENCE_INVALID','non-scalar');
}
$expect(!str_contains($proof,'00000000T'), 'no cleartext holder');
echo "UC020dClaimFingerprint: {$count} PASS\n";
