<?php

declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\DiscountEvidenceOfferAcceptancePolicy as P;
use Prisma\Sif\Exception\SifException;

$ok=0;
function good(bool $cond,string $message):void {global $ok;if(!$cond)throw new RuntimeException('FAIL '.$message);$ok++;}
function bad(callable $fn,string $case):void {try{$fn();}catch(SifException $e){good(in_array($e->getCode(),[403,409,422],true),$case);return;}throw new RuntimeException('ACCEPTED '.$case);}
$decision=['WORK_STATUS'=>'AWAITING_RECONFIRMATION','DECISION'=>'REJECTED', 'SOURCE_TYPE'=>'UC116_DOC',
    'CLASSIFICATION'=>'NON_BILLABLE','UUID_INTENT'=>null,'UUID_FACTURA'=>null,'SOURCE_ID'=>'42',
    'UUID_VALIDATION'=>'validation-1','REQUEST_ID'=>'review-request-1','SUBJECT_PARTY_KEY'=>'legacy-dni-sha256:'.hash('sha256','AB2341'),
    'PRODUCT_CODE'=>'COURSE','PRODUCT_EDITION'=>'2026/10'];
$row=['ID'=>42,'IDPAG'=>16,'TIPUS_DESC'=>5,'VALID_DESC'=>0,'INSC CURS'=>'0','GENERAT'=>0,
    'FACTURA_RELACIONADA'=>null,'PAGAMENT'=>'0.00','A_PAGAR'=>'74.00','USUARI'=>'student-20',
    'DNI'=>'AB-2341','CURS'=>'COURSE','ANY'=>'2026','MES'=>'10'];
$offer=['UUID_VALIDATION'=>'validation-1','REQUEST_ID'=>'review-request-1','ID_INSC'=>42,'IDPAG'=>16,
    'DECISION'=>'REJECTED','ORIGINAL_TYPE'=>5,'TARGET_TYPE'=>1,'ORIGINAL_AMOUNT'=>'74.00',
    'TARGET_AMOUNT'=>'82.00','BASE_AMOUNT'=>'100.00','STATE'=>'AWAITING_RECONFIRMATION',
    'ACCEPTED_AT'=>null,'ACCEPTANCE_REQUEST_HASH'=>null];
$binding=['ENROLLMENT_ID'=>42,'IDPAG_SNAPSHOT'=>16,'WEB_OWNER_SNAPSHOT'=>'student-20',
    'STATUS'=>'VERIFIED','VERIFIED_AT'=>'2026-10-17','VERIFIED_BY'=>'registrar','REVOKED_AT'=>null,
    'MOODLE_ORIGIN'=>'https://campus.example','MOODLE_USER_ID'=>'55'];
$request='12345678-1234-4234-8234-123456789abc';
$run=fn($c,$r,$o,$b,$q=null)=>P::validate($c,$r,$o,$b,'https://campus.example','55',$q??$request);
$first=$run($decision,$row,$offer,$binding);
good($first['state']==='AWAITING_RECONFIRMATION','pending offer');
good($first['target_type']===1&&$first['target_amount']==='82.00','AP offer');
good($first['request_hash']===hash('sha256',$request),'request binding');
$ordinary=$offer;$ordinary['TARGET_TYPE']=0;$ordinary['TARGET_AMOUNT']='100.00';
good($run($decision,$row,$ordinary,$binding)['target_type']===0,'ordinary offer');
foreach ([['WORK_STATUS','PENDING_PROJECTION'],['DECISION','APPROVED'],['SOURCE_TYPE','CURS'],
    ['CLASSIFICATION','BILLABLE'],['SOURCE_ID','43'],['UUID_VALIDATION','wrong'],
    ['PRODUCT_CODE','OTHER'],['PRODUCT_EDITION','2025/10'],['UUID_INTENT','intent']
] as [$k,$value]){
  $v=$decision;$v[$k]=$value;bad(fn()=>$run($v,$row,$offer,$binding),'SIF '.$k);
}
foreach ([['TIPUS_DESC',4],['VALID_DESC',1],['INSC CURS','D'],['GENERAT',1],
    ['FACTURA_RELACIONADA','invoice'],['PAGAMENT','0.01'],['A_PAGAR','74.01'],
    ['USUARI','other'],['DNI','other'],['MES','11'],['IDPAG',17]
] as [$k,$value]){
  $v=$row;$v[$k]=$value;bad(fn()=>$run($decision,$v,$offer,$binding),'WEB '.$k);
}
foreach ([['STATUS','REVOKED'],['REVOKED_AT','2026-10-17'],['WEB_OWNER_SNAPSHOT','other'],
    ['IDPAG_SNAPSHOT',17],['MOODLE_USER_ID','9'],['MOODLE_ORIGIN','https://wrong'],
    ['VERIFIED_AT',null],['VERIFIED_BY','']
] as [$k,$value]){
  $v=$binding;$v[$k]=$value;bad(fn()=>$run($decision,$row,$offer,$v),'campus '.$k);
}
foreach ([['DECISION','APPROVED'],['TARGET_TYPE',5],['BASE_AMOUNT','70.00'],
    ['TARGET_AMOUNT','101.00'],['TARGET_AMOUNT','99.999'],['STATE','INVALID'],
    ['IDPAG',17],['REQUEST_ID','wrong'],['ORIGINAL_AMOUNT','-1.00']
] as [$k,$value]){
  $v=$offer;$v[$k]=$value;bad(fn()=>$run($decision,$row,$v,$binding),'offer '.$k);
}
bad(fn()=>$run($decision,$row,$offer,$binding,'INVALID'),'invalid UUID');
$accepted=$offer;$accepted['STATE']='ACCEPTED';
$accepted['ACCEPTED_AT']='2026-10-17 12:00:00';
$accepted['ACCEPTANCE_REQUEST_HASH']=hash('sha256',$request);
$paid=$row;$paid['VALID_DESC']=1;$paid['TIPUS_DESC']=1;$paid['A_PAGAR']='82.00';
$after=$decision;$after['WORK_STATUS']='OFFER_ACCEPTED';
$reused=$run($after,$paid,$accepted,$binding);
good($reused['idempotency_reused']===true,'accepted replay exact');
$badHash=$accepted;$badHash['ACCEPTANCE_REQUEST_HASH']=str_repeat('f',64);
bad(fn()=>$run($after,$paid,$badHash,$binding),'accepted replay mismatched');
echo "UC116 offer acceptance policy: {$ok} PASS / 0 FAIL\n";