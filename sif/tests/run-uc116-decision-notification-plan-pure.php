<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/Exception/SifException.php';
require dirname(__DIR__).'/src/Service/DiscountEvidenceDecisionNotificationPlan.php';

use Prisma\Sif\Service\DiscountEvidenceDecisionNotificationPlan as P;
use Prisma\Sif\Exception\SifException;
$p=new P();$count=0;
function ok(bool $condition,string $name):void{
    global $count;
    if(!$condition)throw new RuntimeException('FAIL '.$name);
    $count++;
}
function fails(callable $call,string $name):void{
    try{$call();}
    catch(SifException $e){ok(in_array($e->getCode(),[409,422],true),$name);return;}
    throw new RuntimeException('FAIL accepted '.$name);
}
$review='UC116:REVIEW-12345678';
$approved=$p->build(42,81,'STUDENT@EXAMPLE.COM','APPROVED','APPLIED',$review);
ok($approved['template_code']==='UC116_DECISION_APPROVED_ALUMNE','approved template');
ok($approved['recipient_hash']===hash('sha256','student@example.com'),'recipient hash');
ok($approved['idempotency_key']==='NOTIFY|UC116|DECISION|ID_INSC:42','stable identity');
ok($approved['payload']['document_attached']===false,'no attachment');
ok($approved['payload']['contains_secret_or_code']===false,'no secret');
ok(!isset($approved['payload']['document_type']),'no sensitive category');
ok(!isset($approved['payload']['projection_state']),'mutable snapshot omitted');
$rejected=$p->build(42,81,' student@example.com ','REJECTED','AWAITING_RECONFIRMATION',$review);
ok($rejected['template_code']==='UC116_DECISION_REJECTED_ALUMNE','rejected template');
ok($rejected['payload']['page_hint']==='MATRICULA_OFFER_REVIEW','generic portal direction');
$accepted=$p->build(42,81,'student@example.com','REJECTED','ACCEPTED',$review);
ok($accepted['payload']===$rejected['payload'],'accepted offer does not duplicate notice');
ok($accepted['idempotency_key']===$rejected['idempotency_key'],'one decision email per enrollment');
foreach ([['APPROVED','PENDING_PROJECTION'],['APPROVED','AWAITING_RECONFIRMATION'],
    ['REJECTED','PROJECTED'],['REJECTED','PENDING_PROJECTION'],
    ['INVALID','APPLIED']] as [$decision,$status]) {
    fails(fn()=>$p->build(42,81,'student@example.com',$decision,$status,$review),'state '.$decision.'/'.$status);
}
foreach ([0,-1] as $id) {
    fails(fn()=>$p->build($id,81,'student@example.com','APPROVED','APPLIED',$review),'bad enrollment');
    fails(fn()=>$p->build(42,$id,'student@example.com','APPROVED','APPLIED',$review),'bad IDPAG');
}
foreach (['','not-an-email',"x@example.com\r\nBcc: bad@example.com"] as $email) {
    fails(fn()=>$p->build(42,81,$email,'APPROVED','APPLIED',$review),'bad email');
}
foreach (['','short',str_repeat('a',121)] as $id) {
    fails(fn()=>$p->build(42,81,'student@example.com','APPROVED','APPLIED',$id),'bad review');
}
echo "UC116 generic notification plan: {$count} PASS / 0 FAIL\n";