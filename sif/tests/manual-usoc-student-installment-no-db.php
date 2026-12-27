<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Exception/SifException.php';
require_once __DIR__.'/../src/Domain/DecimalAmount.php';
require_once __DIR__.'/../src/Service/FiscalYearResolver.php';
require_once __DIR__.'/../src/Service/InvoiceOperationDate.php';
require_once __DIR__.'/../src/Service/ManualUsocStudentInstallment.php';
require_once __DIR__.'/../src/Service/LegacyUsocInvoicePayloadBuilder.php';
use Prisma\Sif\Service\{ManualUsocStudentInstallment as U,LegacyUsocInvoicePayloadBuilder};
use Prisma\Sif\Exception\SifException;
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function reject(callable $fn,string $label):void{try{$fn();}catch(SifException){return;}throw new RuntimeException($label);}
function fraction(int $before,int $amount,string $id):array{
    return ['before'=>$before,'amount'=>$amount,'invoice'=>'invoice-'.$id,'payment'=>'payment-'.$id,'lot'=>'lot-'.$id,
        'recipient'=>['recipient_key'=>'NIF:TEST'],'quote'=>['student_amount'=>'10.00','entity_amount'=>'90.00'],'date'=>'2026-10-01'];
}
$a=fraction(0,350,'a');$b=fraction(350,650,'b');
check(U::plan([],1000)['pending']==='10.00','empty student share');
check(U::plan([$a],1000)['pending']==='6.50','partial amount');
check(U::plan([$b,$a],1000)['pending']==='0.00','full coverage in cent order');
reject(fn()=>U::plan([$a,fraction(349,651,'b')],1000),'overlapping fractions');
reject(fn()=>U::plan([$a,fraction(351,649,'b')],1000),'gap');
reject(fn()=>U::plan([$a,fraction(350,651,'b')],1000),'overpayment');
reject(fn()=>U::plan([$a,array_replace($b,['payment'=>$a['payment']])],1000),'duplicate CHARGE');
reject(fn()=>U::plan([$a,array_replace($b,['recipient'=>['recipient_key'=>'NIF:OTHER']])],1000),'other recipient');
reject(fn()=>U::plan([$a,array_replace($b,['quote'=>['student_amount'=>'10.00','entity_amount'=>'80.00']])],1000),'changed quote');
reject(fn()=>U::plan([$a],9000),'entity amount is not student quota');
$quote=['student_amount'=>'10.00','entity_amount'=>'90.00','base_amount'=>'100.00','discount_amount'=>'0.00','contract_amount'=>'100.00'];
$s=['inscription'=>['ID'=>1,'IDPAG'=>2147483647,'TIPUS_DESC'=>4,'VALID_DESC'=>1,'NOM'=>'Example','COGNOMS'=>'Student','DNI'=>'12345678Z','ANY'=>2026,'MES'=>'11','CURS'=>'TEST'],
    'course'=>['NOM_CURS'=>'Course','DATAI'=>'2026-11-01'],'usoc'=>$quote,'payment'=>['idpag'=>2147483647,'amount'=>'10.00']];
$billing=['name'=>'Example Student','nif'=>'12345678Z','address'=>'Test Street','cp'=>'08001','city'=>'Barcelona','country'=>'ES','email'=>'example@example.org'];
$transfer=['amount'=>'3.50','method'=>'TRANSFERENCIA','bank'=>'BBVA','reference'=>'TEST-REF','movement_date'=>'2026-10-01'];
$p=(new LegacyUsocInvoicePayloadBuilder())->buildManualStudentInstallment($s,$billing,$transfer,0,'test');
check($p['totals']['total']==='3.50'&&$p['lines'][0]['total']==='3.50'&&$p['payment']['amount']==='3.50','invoice equals receipt, not full quote');
check($p['usoc']['entity_amount']==='90.00'&&$p['usoc']['student_amount']==='10.00'&&$p['relations'][0]['visible_alumne']===1,'separate entity share');
check(strlen($p['idempotency_key'])<=100&&U::isKey($p['idempotency_key']),'valid namespaced fiscal key');
check(!isset($p['operation_date'])&&$p['payment']['movement_date']==='2026-10-01','bank date is not a guessed fiscal operation date');
check(U::issueKey(1,0,'a')!==U::issueKey(1,350,'a')&&U::issueKey(1,0,'a')!==U::issueKey(2,0,'a'),'scope-bound idempotency');
reject(fn()=>(new LegacyUsocInvoicePayloadBuilder())->buildManualStudentInstallment($s,$billing,$transfer,651,'test'),'fraction over cap');
reject(fn()=>(new LegacyUsocInvoicePayloadBuilder())->buildManualStudentInstallment($s,array_replace($billing,['nif'=>'87654321X']),$transfer,0,'test'),'entity/another payer rejected');
echo "PASS manual USOC student installment (16 checks)\n";
