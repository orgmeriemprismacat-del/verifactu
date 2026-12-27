<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\{ManualUsocStudentInstallment as U,LegacyUsocInvoicePayloadBuilder,UsocIntentSnapshotValidator,UsocStudentPaymentNoticeVerifier,CoursePaymentBillingRecipient,OriginalPaymentMailTemplate};
use Prisma\Sif\Exception\SifException;
function check(bool $valid,string $label):void{if(!$valid)throw new RuntimeException($label);}
function reject(callable $fn,string $label):void{try{$fn();}catch(SifException){return;}throw new RuntimeException($label);}
$quote=['student_amount'=>'10.00','entity_amount'=>'90.00','base_amount'=>'110.00','discount_amount'=>'10.00','contract_amount'=>'100.00','price_id'=>1,'contract_ref'=>'CONTRACT','approval_ref'=>'APPROVED','tipus_desc'=>4,'valid_desc'=>1];
$s=['inscription'=>['ID'=>5,'IDPAG'=>42,'ANY'=>2026,'MES'=>'10','CURS'=>'TEST','NOM'=>'Student','DNI'=>'12345678Z',
    'TIPUS_DESC'=>4,'VALID_DESC'=>1,'USOC_PAYMENT_MODEL'=>'ENTITY_FINANCING','A_PAGAR'=>'10.00','PAGAMENT'=>'0.00'],
    'course'=>['NOM_CURS'=>'Course','ID_PREU'=>1],'payment'=>['idpag'=>42,'amount'=>'4.25'],'usoc'=>$quote,'usoc_checkout_model'=>'ENTITY_FINANCING',
    'confirmed_billing'=>['nif'=>'12345678Z','name'=>'Student','address'=>'Test','cp'=>'08001','city'=>'Barcelona','country'=>'ES','email'=>'test@example.org'],
    'student_installment'=>['version'=>'UC019A_V1','before_cents'=>0,'ledger_hash'=>U::fingerprint(U::plan([],1000))]];
$v=new UsocIntentSnapshotValidator();$v->validateFrozenForEmission($s);
$p=(new LegacyUsocInvoicePayloadBuilder())->buildCardStudentInstallment($s);
check($p['totals']['total']==='4.25'&&$p['lines'][0]['total']==='4.25'&&!isset($p['payment']),'first card F1 draft without monetary write');
check($p['usoc']['student_amount']==='10.00'&&$p['usoc']['entity_amount']==='90.00','commercial obligations separated');
$card=U::cardKey(42,0,'1234FIRST');check(U::isKey($card)&&$card!==U::issueKey(42,0,'1234FIRST'),'channel-bound idempotency');
foreach([['payment'=>['idpag'=>42,'amount'=>'10.01']],['student_installment'=>['version'=>'UC019A_V1','before_cents'=>600,'ledger_hash'=>str_repeat('a',64)]],
    ['confirmed_billing'=>array_replace($s['confirmed_billing'],['nif'=>'87654321X'])],
    ['student_installment'=>['version'=>'OTHER','before_cents'=>0,'ledger_hash'=>str_repeat('a',64)]]] as $change)
    reject(fn()=>$v->validateFrozenForEmission(array_replace($s,$change)),'bad frozen interval');
$notice=['source_type'=>'USOC_ALUMNE','recipient_resolution'=>CoursePaymentBillingRecipient::RESOLUTION,
    'student_installment_version'=>'UC019A_V1','payment_status'=>'PARTIALLY_PAID','payment_amount'=>'4.25','confirmed_amount'=>'4.25',
    'projected_payment'=>'4.25','remaining_after'=>'5.75','contract_total'=>'10.00','course_title'=>'Course','ds_order'=>'1234FIRST','num_visible'=>'A-2026-1'];
UsocStudentPaymentNoticeVerifier::assertPayload($notice);
reject(fn()=>UsocStudentPaymentNoticeVerifier::assertPayload(array_replace($notice,['remaining_after'=>'0.00'])),'false fully paid');
reject(fn()=>UsocStudentPaymentNoticeVerifier::assertPayload(array_replace($notice,['contract_total'=>'100.00'])),'entity total excluded');
$legacy=$notice;unset($legacy['student_installment_version']);
reject(fn()=>UsocStudentPaymentNoticeVerifier::assertPayload($legacy),'legacy notice cannot become partial');
$mail=OriginalPaymentMailTemplate::course($notice,'Student');
check(str_contains($mail['text'],'5,75')&&str_contains($mail['text'],'quota de l’entitat USOC'),'partial receipt mail states remaining student share and entity disclaimer');
echo "PASS first card payload, frozen-interval validation and original USOC mail\n";
