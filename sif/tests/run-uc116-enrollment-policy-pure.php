<?php

declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Service/DiscountEvidenceEnrollmentPolicy.php';

use Prisma\Sif\Service\DiscountEvidenceEnrollmentPolicy as Policy;
use Prisma\Sif\Exception\SifException;

$passes = 0;
function check(bool $ok, string $name): void {
    global $passes;
    if (!$ok) throw new RuntimeException('FAIL: ' . $name);
    $passes++;
}
function mustReject(array $data, string $case): void {
    try { Policy::validate($data, 42, 712); }
    catch (SifException $e) { check($e->getCode() === ($case==='FACTURA_RELACIONADA invalid'?503:409), $case); return; }
    throw new RuntimeException('FAIL: accepted ' . $case);
}
$base = ['ID'=>42,'IDPAG'=>712,'TIPUS_DESC'=>5,'VALID_DESC'=>0,'DNI'=>' AB-1234 ',
    'CURS'=>'FORM01','ANY'=>2026,'MES'=>'10','INSC CURS'=>'0','TIPUS_INSC'=>null,
    'PAGAMENT'=>'0.00','GENERAT'=>0,'FACTURA_RELACIONADA'=>null];
foreach([null,'',0,'0'] as $relation){$row=$base;$row['FACTURA_RELACIONADA']=$relation;check(Policy::validate($row,42,712)['enrollment_id']===42,'valid absence marker');}
foreach ([5,6,7,8] as $type) {
    $case=$base; $case['TIPUS_DESC']=$type;
    $result=Policy::validate($case,42,712);
    check($result['discount_type']===(string)$type && $result['enrollment_id']===42, 'valid type');
}
foreach ([
    ['VALID_DESC',1],['VALID_DESC',2],['TIPUS_DESC',4],['TIPUS_DESC',9],
    ['PAGAMENT','0.01'],['GENERAT',1],['FACTURA_RELACIONADA','invoice'],
    ['INSC CURS','D'],['INSC CURS','M'],['TIPUS_INSC','T'],
    ['DNI','?'],['CURS',''],['ANY','202'],['MES','13'],['IDPAG',999],
] as [$field,$value]) {
    $case=$base; $case[$field]=$value;mustReject($case,$field.' invalid');
}
check(str_starts_with(Policy::validate($base,42,712)['subject'],'legacy-dni-sha256:'), 'stable protected party key');
try {Policy::validate($base,41,712);throw new RuntimeException('wrong enrollment accepted');}
catch(SifException $error) {check($error->getCode()===409,'wrong enrollment');}
try {Policy::validate($base,42,713);throw new RuntimeException('wrong IDPAG accepted');}
catch(SifException $error) {check($error->getCode()===409,'wrong IDPAG');}
echo "UC116 enrollment policy: {$passes} PASS / 0 FAIL\n";
