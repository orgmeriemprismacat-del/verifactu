<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\Fac044IndividualCancellationRectification as Individual;
use Prisma\Sif\Service\EnrollmentCancellationApprovalProducer as Producer;
use Prisma\Sif\Service\Fac044MassCancellationRectification as Mass;

$n=0;
function check(bool $ok):void {global $n;if(!$ok)throw new RuntimeException('contract failed at '.$n);++$n;}
$uuid='a0000000-0000-4000-8000-000000000001';
$request='CANCEL-'.str_repeat('a',32);
$partial=['choice'=>'REFUND_PARTIAL','paid'=>18000,'refund'=>6000,'keep'=>12000,'hold'=>0];
$full=['choice'=>'REFUND_TOTAL','paid'=>18000,'refund'=>18000,'keep'=>0,'hold'=>0];
check(Individual::amount($partial,18000,18000)===6000);
check(Individual::amount($full,18000,18000)===18000);
check(Individual::amount(array_replace($partial,['refund'=>1,'keep'=>17999]),18000,18000)===1);
foreach([
    array_replace($partial,['refund'=>0,'keep'=>18000]),
    array_replace($partial,['refund'=>18000,'keep'=>0]),
    array_replace($partial,['keep'=>11999]),
    array_replace($partial,['hold'=>1]),
    array_replace($partial,['choice'=>'REVIEW']),
    array_replace($partial,['choice'=>'KEEP']),
    array_replace($partial,['choice'=>'REFUND_TOTAL']),
    array_replace($partial,['refund'=>'6000']),
] as $intent)check(Individual::amount($intent,18000,18000)===null);
check(Individual::amount($partial,18001,18000)===6000);
check(Individual::amount($partial,17999,18000)===null);
check(Individual::amount($partial,18000,18001)===null);
check(Individual::amount($partial,18000,6000)===null);
// V4 instalment: 180 course price, paid and invoiced 60; only the billed amount
// can be corrected automatically. A pre-issued invoice for the whole course
// stays in the already classified manual path.
$instalment=['choice'=>'REFUND_PARTIAL','paid'=>6000,'refund'=>2000,'keep'=>4000,'hold'=>0];
$instalmentFull=['choice'=>'REFUND_TOTAL','paid'=>6000,'refund'=>6000,'keep'=>0,'hold'=>0];
check(Individual::amount($instalment,18000,6000)===2000);
check(Individual::amount($instalmentFull,18000,6000)===6000);
check(Individual::amount($instalment,18000,18000)===null);
check(Individual::amount($instalmentFull,18000,18000)===null);
check(Individual::amount($instalment,18000,10000)===null);
check(Individual::amount($instalment,18000,5999)===null);
check(Individual::amount($instalment,5999,6000)===null);
check(Individual::amount(array_replace($instalment,['hold'=>1]),18000,6000)===null);
check(Individual::amount(['choice'=>'NO_PAYMENT','paid'=>0,'refund'=>0,'keep'=>0,'hold'=>0],18000,18000)===null);
$draft=['source'=>['price_cents'=>18000],'intent'=>$partial,'input_hash'=>str_repeat('b',64),'source_hash'=>str_repeat('c',64)];
$input=Individual::correctionRequest($request,$uuid,$draft,18000);
check($input['details']['invoice_type']==='R1'&&$input['details']['correction']['mode']==='DIFERENCIES');
check($input['details']['correction']['amount']==='-60.00');
check(Individual::correctionRequest($request,$uuid,array_replace($draft,['intent'=>$full]),18000)['details']['correction']['amount']==='-180.00');
check(Individual::correctionRequest($request,$uuid,$draft,18000)===$input);
check($input['operation_request_id']!==Mass::correctionRequest($request,$uuid,18000)['operation_request_id']);
check($input['operation_request_id']!==Individual::operationKey('CANCEL-'.str_repeat('b',32)));
$stored=$input;unset($stored['action']);
$case=['request'=>$stored,'operation_request_id'=>$input['operation_request_id'],'uuid_factura'=>$uuid];
check(Individual::sameIntent($case,$input));
check(!Individual::sameIntent($case,Individual::correctionRequest($request,$uuid,array_replace($draft,['intent'=>$full]),18000)));
check(!Individual::sameIntent($case,Individual::correctionRequest($request,$uuid,array_replace($draft,['input_hash'=>str_repeat('d',64)]),18000)));
check(!Individual::sameIntent($case,Individual::correctionRequest($request,$uuid,array_replace($draft,['source_hash'=>str_repeat('d',64)]),18000)));
$other='a0000000-0000-4000-8000-000000000002';
check(!Individual::sameIntent($case,Individual::correctionRequest($request,$other,$draft,18000)));
check($input['operation_request_id']===Individual::correctionRequest($request,$other,$draft,18000)['operation_request_id']);
$instDraft=array_replace($draft,['intent'=>$instalment]);
$instInput=Individual::correctionRequest($request,$uuid,$instDraft,6000);
check($instInput['details']['correction']['amount']==='-20.00');
check(Individual::correctionRequest($request,$uuid,array_replace($instDraft,['intent'=>$instalmentFull]),6000)['details']['correction']['amount']==='-60.00');
check(Producer::operatorRectificationBalance(['total'=>'60.00','estat_factura'=>'RECTIFIED'],
    ['TOTAL'=>'-20.00','ESTAT_FACTURA'=>'ISSUED'],6000,18000,4000)
    ===['reduction'=>2000,'protected'=>4000]);
check(Producer::operatorRectificationBalance(['total'=>'60.00','estat_factura'=>'RECTIFIED'],
    ['TOTAL'=>'-60.00','ESTAT_FACTURA'=>'ISSUED'],6000,18000,0)
    ===['reduction'=>6000,'protected'=>0]);
check(Producer::operatorRectificationBalance(['total'=>'180.00','estat_factura'=>'RECTIFIED'],
    ['TOTAL'=>$input['details']['correction']['amount'],'ESTAT_FACTURA'=>'ISSUED'],18000,18000,12000)
    ===['reduction'=>6000,'protected'=>12000]);
echo "PASS $n AL012 ordinary rectification amount, frozen request and retained coverage contracts\n";

// Preflight invokes the real existing scope resolvers with synthetic test
// configuration only; it performs no SQL, fiscal action or role grant.
$authorityConfig=['fiscal_correction'=>['enabled'=>true,'workflow_enabled'=>true,'write_roles'=>['FISCAL']],
    'rectification'=>['enabled'=>true,'write_roles'=>['RECTIFY']]];
$operator=['actor_id'=>'staff-test','roles'=>['FISCAL','RECTIFY']];
check(Individual::authorityPreflight($authorityConfig,$operator)==='READY');
foreach([
    ['fiscal_correction','write_roles',[],'AL012_FISCAL_UC074_ROLES_CONFIG'],
    ['rectification','write_roles',[],'AL012_FISCAL_UC005_ROLES_CONFIG'],
    ['fiscal_correction','write_roles',['OTHER'],'AL012_FISCAL_UC074_PERMISSION'],
    ['rectification','write_roles',['OTHER'],'AL012_FISCAL_UC005_PERMISSION'],
    ['fiscal_correction','enabled',false,'AL012_FISCAL_UC074_GATE'],
    ['fiscal_correction','workflow_enabled',false,'AL012_FISCAL_UC074_GATE'],
    ['rectification','enabled',false,'AL012_FISCAL_UC005_GATE'],
] as [$key,$field,$value,$expected]){
    $cfg=$authorityConfig;$cfg[$key][$field]=$value;
    check(Individual::authorityPreflight($cfg,$operator)===$expected);
}
$issueDisabled=$authorityConfig;$issueDisabled['rectification']['enabled']=false;
$authority=new ReflectionMethod(Individual::class,'fiscalAuthority');
check($authority->invoke(null,$issueDisabled,$operator,false)['actor_id']==='staff-test');
foreach(['AL012_FISCAL_UC074_ROLES_CONFIG','AL012_FISCAL_UC005_ROLES_CONFIG'] as $reason){
    check(Individual::authorityFailure(\Prisma\Sif\Exception\SifException::unavailable($reason))===$reason);
    check(Individual::authorityFailure(\Prisma\Sif\Exception\SifException::forbidden($reason))===null);
    check(Individual::authorityFailure(new RuntimeException($reason,503))===null);
}
check(Individual::authorityFailure(new RuntimeException('private sql/password'))===null);
// The current main permits narrowly scoped UC005 reuse in DEV. Distinguish
// actual UC005 gates and roles from an explicit UC074 denial.
$shared=$authorityConfig;$shared['env']='development';$shared['fiscal_correction']['write_roles']=[];
check(Individual::authorityPreflight($shared,$operator)==='READY');
foreach([
    ['rectification','write_roles',[],'AL012_FISCAL_UC005_ROLES_CONFIG'],
    ['rectification','write_roles',['OTHER'],'AL012_FISCAL_UC005_PERMISSION'],
    ['rectification','enabled',false,'AL012_FISCAL_UC005_GATE'],
    ['fiscal_correction','enabled',false,'AL012_FISCAL_UC074_GATE'],
    ['fiscal_correction','workflow_enabled',false,'AL012_FISCAL_UC074_GATE'],
    ['fiscal_correction','write_roles',['OTHER'],'AL012_FISCAL_UC074_PERMISSION'],
] as [$key,$field,$value,$expected]){
    $cfg=$shared;$cfg[$key][$field]=$value;
    check(Individual::authorityPreflight($cfg,$operator)===$expected);
}
check(Individual::authorityPreflight(array_replace($shared,['env'=>'preproduction']),$operator)==='AL012_FISCAL_UC074_ROLES_CONFIG');

echo "PASS AL012 live authority preflight, exact refusal transport and reconciliation gate distinction\n";

// The check shares the real fiscal row contract used at confirmation.
// These are synthetic inputs only; no document has been read or emitted.
$invoice=['TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'ISSUED','SOURCE_CHANNEL'=>'WEB',
    'IVA_REGIM'=>'EXEMPT','IVA_PCT'=>'0.00','IVA_IMPORT'=>'0.00','TOTAL'=>'180.00'];
$line=['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'123','TOTAL'=>'180.00'];
check(Individual::documentShape($invoice,[$line],123,18000)==='READY');
foreach([
    ['TIPUS_FACTURA'=>'F2'],['SOURCE_CHANNEL'=>'MIGRACIO'],['IVA_REGIM'=>'GENERAL'],
    ['IVA_PCT'=>'21.00'],['IVA_IMPORT'=>'37.80'],
] as $change) check(Individual::documentShape(array_replace($invoice,$change),[$line],123,18000)==='MANUAL_REVIEW');
check(Individual::documentShape($invoice,[$line,$line],123,18000)==='MANUAL_REVIEW');
check(Individual::documentShape($invoice,[array_replace($line,['SOURCE_ID'=>'124'])],123,18000)==='MANUAL_REVIEW');
check(Individual::documentShape($invoice,[array_replace($line,['SOURCE_TYPE'=>'ENTITAT'])],123,18000)==='MANUAL_REVIEW');
foreach([
    ['ESTAT_FACTURA'=>'RECTIFIED'],['TOTAL'=>'179.99'],['IVA_PCT'=>null],
    ['IVA_IMPORT'=>'invalid'],['SOURCE_CHANNEL'=>null],
] as $change) check(Individual::documentShape(array_replace($invoice,$change),[$line],123,18000)==='UNVERIFIED');
check(Individual::documentShape(null,[$line],123,18000)==='UNVERIFIED');
check(Individual::documentShape($invoice,[],123,18000)==='UNVERIFIED');
check(Individual::documentShape($invoice,[array_replace($line,['TOTAL'=>'179.99'])],123,18000)==='UNVERIFIED');
check(Individual::documentShape(array_replace($invoice,['TOTAL'=>'60.00']),
    [array_replace($line,['TOTAL'=>'60.00'])],123,6000)==='READY');
echo "PASS $n AL012 ordinary-document preflight and locked issue eligibility contracts\n";
