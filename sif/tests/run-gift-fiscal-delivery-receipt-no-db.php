<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\GiftFiscalDeliveryReceipt as Receipt;
use Prisma\Sif\Service\GiftFiscalDeliveryPlanner as Planner;
use Prisma\Sif\Exception\SifException;

$notification='00000000-0000-4000-8000-000000000001';
$invoice='00000000-0000-4000-8000-000000000002';
$payment='00000000-0000-4000-8000-000000000003';
$attempt='00000000-0000-4000-8000-000000000004';
$key='UC017|FISCAL|'.str_repeat('a',64);
$pdf='%PDF-1.4 synthetic %%EOF';
$row=['UUID_NOTIFICATION'=>$notification,'UUID_FACTURA'=>$invoice,'UUID_PAYMENT'=>$payment,
    'IDEMPOTENCY_KEY'=>$key,'CORRELATION_ID'=>$key,'TEMPLATE_CODE'=>Planner::TEMPLATE,
    'TEMPLATE_VERSION'=>'v1','RECIPIENT_TYPE'=>'FISCAL_CONTACT',
    'RECIPIENT_HASH'=>hash('sha256','fiscal@example.test'),'STATUS'=>'SENT',
    'PAYLOAD_JSON'=>json_encode(['purpose'=>Planner::POLICY,'document_sha256'=>hash('sha256',$pdf)])];
$prepared=['ready'=>true,'to'=>'fiscal@example.test','attachments'=>[['name'=>'factura.pdf','bytes'=>$pdf]],
    'archive_payment_copy'=>false];
$attempts=[['UUID_DELIVERY_ATTEMPT'=>$attempt,'ATTEMPT_NO'=>1,'CHANNEL'=>'SMTP','STATUS'=>'SENT',
    'PROVIDER_REF'=>'synthetic-ack','ERROR_CODE'=>null,'FINISHED_AT'=>'2026-11-28 15:00:00']];
$event=static fn(array $p):array=>['REQUEST_ID'=>$p['uuid_attempt'],'SOURCE_ENVIRONMENT'=>strtoupper($p['environment']),
    'REASON_CODE'=>$p['mode'],'AFTER_HASH'=>hash('sha256',json_encode($p,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR)),
    'CHANGESET_JSON'=>json_encode($p)];
$count=0;
$check=static function(bool $ok,string $label)use(&$count):void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$count;echo 'PASS: '.$label.PHP_EOL;
};
$proof=Receipt::dispatchProof($row,$attempt,$prepared,'preproduction','qa@example.test');
$audit=[$event($proof)];
$prodProof=Receipt::dispatchProof($row,$attempt,$prepared,'production','qa@example.test');
$check(Receipt::classify($row,$attempts,[$event($prodProof)])==='SMTP_ACCEPTED_FISCAL_CONTACT','PROD fiscal ACK is not DEV QA');
$check(Receipt::classify($row,$attempts,[array_replace($event($prodProof),['SOURCE_ENVIRONMENT'=>'PREPRODUCTION'])])==='ACCEPTANCE_REVIEW','production audit environment mismatch');
$check(Receipt::classify($row,$attempts,$audit)==='SMTP_ACCEPTED_FISCAL_CONTACT','accepted fiscal contact');
$qaProof=Receipt::dispatchProof($row,$attempt,array_replace($prepared,['to'=>'qa@example.test']),'development','qa@example.test');
$check(Receipt::classify($row,$attempts,[$event($qaProof)])==='SMTP_ACCEPTED_QA','QA not fiscal acceptance');
$check(!str_contains(json_encode($qaProof),'@')&&!str_contains(json_encode($qaProof),'synthetic'),'proof has no raw address or PDF');
$check(Receipt::classify($row,$attempts,[])==='ACCEPTANCE_REVIEW','historical SENT lacks dispatch proof');
$check(Receipt::classify($row,$attempts,[$audit[0],$audit[0]])==='ACCEPTANCE_REVIEW','duplicate audit');
foreach ([
    'no ACK'=>['PROVIDER_REF'=>null],
    'ambiguous'=>['STATUS'=>'SENDING'],
    'wrong channel'=>['CHANNEL'=>'OTHER'],
    'wrong attempt'=>['UUID_DELIVERY_ATTEMPT'=>$invoice],
    'missing completion'=>['FINISHED_AT'=>null],
] as $label=>$change) {
    $check(Receipt::classify($row,[array_replace($attempts[0],$change)],$audit)==='ACCEPTANCE_REVIEW',$label);
}
$check(Receipt::classify(array_replace($row,['STATUS'=>'SENDING']),$attempts,$audit)==='ACCEPTANCE_REVIEW','not terminal SENT');
$check(Receipt::classify($row,$attempts,[array_replace($audit[0],['AFTER_HASH'=>str_repeat('c',64)])])==='ACCEPTANCE_REVIEW','bad audit hash');
$changed=$row;$changed['PAYLOAD_JSON']=json_encode(['purpose'=>Planner::POLICY,'document_sha256'=>hash('sha256',$pdf),'extra'=>'modified']);
$check(Receipt::classify($changed,$attempts,$audit)==='ACCEPTANCE_REVIEW','payload changed');
foreach ([
    ['wrong fiscal destination',array_replace($prepared,['to'=>'other@example.test']),'preproduction'],
    ['wrong QA destination',$prepared,'development'],
    ['wrong attachment',array_replace($prepared,['attachments'=>[['name'=>'factura.pdf','bytes'=>'bad']]]),'preproduction'],
    ['extra attachment',array_replace($prepared,['attachments'=>[$prepared['attachments'][0],$prepared['attachments'][0]]]),'preproduction'],
    ['archive copy',array_replace($prepared,['archive_payment_copy'=>true]),'preproduction'],
    ['production recipient mismatch',array_replace($prepared,['to'=>'other@example.test']),'production'],
    ['reserved resguard',array_replace($prepared,['to'=>'resguard.gestio@formacio.prisma.cat']),'production'],
    ['test environment denied',$prepared,'test'],
] as [$label,$message,$env]) {
    $failed=false;
    try { Receipt::dispatchProof($row,$attempt,$message,$env,'qa@example.test'); }
    catch (SifException) { $failed=true; }
    $check($failed,$label);
}
// The existing PHPMailer adapter must not substitute a different actual
// destination after the fiscal dispatch proof has been recorded.
$transport=\Prisma\Sif\Service\NotificationPhpMailerTransport::class;
$qaPrepared=array_replace($prepared,['to'=>'qa@example.test']);
foreach ([
    ['PRE fiscal envelope',$prepared,$key,'fiscal@example.test','preproduction','preproduction',true],
    ['DEV QA envelope',$qaPrepared,$key,'qa@example.test','development','development',true],
    ['DEV QA configuration drift',$qaPrepared,$key,'wrong@example.test','development','development',false],
    ['transport environment drift',$prepared,$key,'fiscal@example.test','development','preproduction',false],
    ['PROD remains disabled',$prepared,$key,'fiscal@example.test','production','production',false],
    ['recipient substituted',$prepared,$key,'buyer@example.test','preproduction','preproduction',false],
    ['fiscal BCC prohibited',array_replace($prepared,['archive_payment_copy'=>true]),$key,'fiscal@example.test','preproduction','preproduction',false],
    ['gift PDF prohibited',array_replace($prepared,['attachments'=>[['name'=>'regal.pdf','bytes'=>$pdf]]]),$key,'fiscal@example.test','preproduction','preproduction',false],
    ['malformed fiscal key',$prepared,'UC017|FISCAL|bad','fiscal@example.test','preproduction','preproduction',false],
    ['other templates unchanged',$prepared,'OTHER|PAYMENT','qa@example.test','development','development',true],
] as [$label,$message,$messageKey,$destination,$transportEnv,$runtimeEnv,$expected]) {
    $ok=true;
    try { $transport::assertGiftFiscalDestination($message,$messageKey,$destination,$transportEnv,$runtimeEnv); }
    catch (RuntimeException) { $ok=false; }
    $check($ok===$expected,$label);
}
// The pre-SMTP proof must own exactly one durable active attempt.
$active=array_replace($attempts[0],['STATUS'=>'SENDING','PROVIDER_REF'=>null,'ERROR_CODE'=>null,'FINISHED_AT'=>null]);
$prior=array_replace($attempts[0],['UUID_DELIVERY_ATTEMPT'=>$notification,'STATUS'=>'FAILED',
    'PROVIDER_REF'=>null,'ERROR_CODE'=>'PRE_SEND_CONFLICT']);
$second=array_replace($active,['ATTEMPT_NO'=>2]);
foreach ([
    ['one active attempt',[$active],[],true],
    ['definitive pre-send failure before active',[$prior,$second],[],true],
    ['no active attempt',[],[],false],
    ['wrong active attempt',[array_replace($active,['UUID_DELIVERY_ATTEMPT'=>$invoice])],[],false],
    ['prior dispatch audit blocks',[$active],[['REQUEST_ID'=>$attempt]],false],
    ['prior accepted SMTP',[$attempts[0],$second],[],false],
    ['prior ambiguous SMTP',[array_replace($prior,['ERROR_CODE'=>'SMTP_SEND_FAILED']),$second],[],false],
    ['two active attempts',[array_replace($active,['UUID_DELIVERY_ATTEMPT'=>$invoice]),$second],[],false],
    ['attempt numbering gap',[array_replace($active,['ATTEMPT_NO'=>2])],[],false],
    ['duplicate attempt UUID',[array_replace($prior,['UUID_DELIVERY_ATTEMPT'=>$attempt]),$second],[],false],
    ['active provider reference',[array_replace($active,['PROVIDER_REF'=>'unexpected'])],[],false],
    ['active completed timestamp',[array_replace($active,['FINISHED_AT'=>'2026-11-28 15:00:00'])],[],false],
    ['active wrong channel',[array_replace($active,['CHANNEL'=>'OTHER'])],[],false],
    ['active error code',[array_replace($active,['ERROR_CODE'=>'ERROR'])],[],false],
] as [$label,$ledger,$previousAudit,$expected]) {
    $ok=true;
    try { Receipt::assertActiveAttempt($attempt,$ledger,$previousAudit); }
    catch (SifException) { $ok=false; }
    $check($ok===$expected,$label);
}
echo $count.' checks passed'.PHP_EOL;
