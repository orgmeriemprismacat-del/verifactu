<?php
declare(strict_types=1);

// Executes exact production WEB-proof, SIF policy and SIF intent-validator
// classes. No database, network, payments, callbacks or fiscal writes.
require_once dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require_once dirname(__DIR__, 2) . '/src/Repository/TemporalCourseSnapshotPolicy.php';
require_once dirname(__DIR__, 2) . '/src/Service/CourseIntentSnapshotValidator.php';
require_once dirname(__DIR__, 3) . '/web/inc/CourseTemporalPromotionProof.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\TemporalCourseSnapshotPolicy;
use Prisma\Sif\Service\CourseIntentSnapshotValidator;

$checks = 0;
$assert = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new LogicException('UC020C ' . $label . ' FAILED');
    ++$checks;
};
$reject = static function (callable $action, int $expected, string $label) use (&$checks): void {
    try { $action(); }
    catch (SifException $error) {
        if ($error->getCode() !== $expected) throw new LogicException('UC020C ' . $label . ' wrong status');
        ++$checks;
        return;
    }
    throw new LogicException('UC020C ' . $label . ' not rejected');
};
$catalogue = [
    'ID'=>'33','ID_PREU'=>'4','TIPUS'=>'20','CURS'=>'ABC','MES'=>'OCT',
    'START_EPOCH'=>'100','END_EPOCH'=>'300','PERCENTATGE'=>'20','PREU'=>'80.00',
];
$proof = CourseTemporalPromotionProof::fromSelectedRow($catalogue,4,'ABC','30','OCT','100.00',200);
$row = [
    'IDPAG'=>'8123','ID_PREU'=>'4','TIPUS'=>'20','DESCOMPTE_ID'=>'33',
    'CURS_SCOPE'=>'ABC','MES_SCOPE'=>'OCT',
    'ENROLLMENT_COURSE_CODE'=>'ABC','ENROLLMENT_HOURS'=>'30',
    'ENROLLMENT_EDITION'=>'OCT','RULE_VALID_FROM_EPOCH'=>'100',
    'RULE_VALID_TO_EPOCH'=>'300','RULE_EVALUATED_AT_EPOCH'=>'200',
    'PERCENTATGE'=>'20','BASE_AMOUNT'=>'100.00',
    'DISCOUNT_AMOUNT'=>'20.00','NET_AMOUNT'=>'80.00',
    'RULE_FINGERPRINT'=>$proof['rule_fingerprint'],
];
$inscription = [
    'ID'=>91,'IDPAG'=>8123,'ANY'=>2026,'MES'=>'OCT','CURS'=>'ABC',
    'NOM'=>'Persona','DNI'=>'12345678Z','TIPUS_DESC'=>20,'A_PAGAR'=>'80.00',
];
$course = ['NOM_CURS'=>'Curs exemple','ID_PREU'=>4,'HORES'=>'30'];
$discount = TemporalCourseSnapshotPolicy::fromRow($row,$inscription,$course,8123);
$mutableCourse = ['NOM_CURS'=>'Títol actualitzat','ID_PREU'=>999,'HORES'=>'42'];
$original = TemporalCourseSnapshotPolicy::fromRow($row,$inscription,$course,8123);
$changed = TemporalCourseSnapshotPolicy::fromRow($row,$inscription,$mutableCourse,8123);
$assert($original === $changed, 'mutable current price/hours do not retroactively alter frozen commercial terms');
$reject(static fn()=>TemporalCourseSnapshotPolicy::fromRow(
    array_replace($row,['ENROLLMENT_COURSE_CODE'=>'XYZ']),$inscription,$course,8123
),409,'wrong frozen enrollment code');
$reject(static fn()=>TemporalCourseSnapshotPolicy::fromRow(
    array_replace($row,['ENROLLMENT_EDITION'=>'NOV']),$inscription,$course,8123
),409,'wrong frozen edition');
$reject(static fn()=>TemporalCourseSnapshotPolicy::fromRow(
    array_replace($row,['ENROLLMENT_HOURS'=>'']),$inscription,$course,8123
),409,'empty frozen enrollment hours');
$validator = new CourseIntentSnapshotValidator();
$full = ['inscription'=>$inscription,'course'=>$course,
    'payment'=>['idpag'=>8123,'amount'=>'80.00','contract_total'=>'80.00','paid_before'=>'0.00'],
    'discount'=>$discount];
$validator->validate($full,8123,'91','80.00');
$assert(true,'full receipt');
$first = $full;
$first['payment']['amount'] = '40.00';
$validator->validate($first,8123,'91','40.00');
$assert(true,'first installment');
$second = $first;
$second['payment']['paid_before'] = '40.00';
$validator->validate($second,8123,'91','40.00');
$assert(true,'last installment');
$reject(static fn()=> $validator->validate($first,8123,'91','41.00'),409,'bank amount mismatch');
$reject(static fn()=> $validator->validate($first,8124,'91','40.00'),409,'IDPAG mismatch');
$reject(static fn()=> $validator->validate($first,8123,'92','40.00'),409,'inscription identity mismatch');
$overpay = $second;
$overpay['payment']['amount'] = '50.00';
$reject(static fn()=> $validator->validate($overpay,8123,'91','50.00'),409,'installment exceeds contract');
$forged = $first;
$forged['payment']['contract_total'] = '81.00';
$reject(static fn()=> $validator->validate($forged,8123,'91','40.00'),409,'altered contract net');
$forged = $first;
$forged['discount']['amount'] = '30.00';
$reject(static fn()=> $validator->validate($forged,8123,'91','40.00'),409,'reduction does not reconcile');
$bad = $first;
$bad['discount']['origin'] = '';
$reject(static fn()=> $validator->validate($bad,8123,'91','40.00'),422,'missing discount origin');
$bad = $first;
$bad['payment']['amount'] = '0.00';
$reject(static fn()=> $validator->validate($bad,8123,'91','0.00'),422,'zero receipt prohibited');
echo "UC-020c frozen course-intent validator: {$checks} PASS (no DB / no Redsys)\n";
