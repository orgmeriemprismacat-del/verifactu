<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Service/ManualInvoiceMailCronReport.php';
use Prisma\Sif\Service\ManualInvoiceMailCronReport as R;
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function row(string $code,string $status,int $total,int $deferred=0):array{
    return ['TEMPLATE_CODE'=>$code,'STATUS'=>$status,'TOTAL'=>(string)$total,'DEFERRED'=>(string)$deferred];
}
$all=['INDEPENDENT','LINKED'];$enabled=['INDEPENDENT'];
$empty=R::summarize([],[],$all,$enabled);
check($empty['ok']===true&&$empty['status']==='BATCH_COMPLETED','empty queue');
$due=R::summarize([],[row('INDEPENDENT','PENDING',2)],$all,$enabled);
check($due['status']==='BATCH_PENDING'&&$due['eligible_due']===2&&$due['processed']===0,'due never reported as sent');
$deferred=R::summarize([['status'=>'WAIT_DOCUMENT'],['status'=>'WAIT_SETTLEMENT'],['status'=>'NOT_DUE_YET']],
    [row('INDEPENDENT','PENDING',3,3)],$all,$enabled);
check($deferred['status']==='BATCH_DEFERRED'&&$deferred['ok']&&$deferred['wait_document']===1&&$deferred['wait_settlement']===1&&$deferred['not_sent']===3,'normal waiting states');
$gated=R::summarize([],[row('LINKED','PENDING',4),row('INDEPENDENT','PENDING',2,1)],$all,$enabled);
check(!$gated['ok']&&$gated['status']==='BATCH_GATED'&&$gated['pending']===6&&$gated['gated_pending']===4&&$gated['eligible_due']===1,'disabled lanes distinct');
$review=R::summarize([['status'=>'FAILED_PRE_SEND'],['status'=>'AMBIGUOUS_REVIEW'],['status'=>'WAIT_PREPARATION'],['status'=>'SENT','sent'=>true],['status'=>'ALREADY_SENT','sent'=>false]],
    [row('INDEPENDENT','FAILED',1),row('INDEPENDENT','SENDING',1),row('INDEPENDENT','PENDING',1,1)],$all,$enabled);
check(!$review['ok']&&$review['status']==='BATCH_REVIEW'&&$review['processed']===1&&$review['failed']===2&&$review['failed_existing']===1&&$review['inflight']===1&&$review['wait_preparation']===1&&$review['already_terminal']===1,'review is not double counted');
try{R::summarize([],[row('OTHER','PENDING',1)],$all,$enabled);throw new LogicException('accepted foreign scope');}catch(RuntimeException $e){check($e->getMessage()==='Manual mail backlog scope invalid','reject foreign scope');}
try{R::assertDocumentRoot('',dirname(__DIR__));throw new LogicException('accepted empty root');}catch(RuntimeException $e){check($e->getMessage()==='MANUAL_SMTP_DOCUMENT_ROOT_INVALID','empty root rejected');}
try{R::assertDocumentRoot(dirname(__DIR__),dirname(__DIR__));throw new LogicException('accepted app root');}catch(RuntimeException $e){check($e->getMessage()==='MANUAL_SMTP_DOCUMENT_ROOT_INVALID','application root rejected');}
$cron=file_get_contents(__DIR__.'/../scripts/comvive-manual-invoice-mail.php');
$worker=file_get_contents(__DIR__.'/../src/Service/PrivatePaymentNotificationWorker.php');
$policy=file_get_contents(__DIR__.'/../src/Service/TransitionalCronEnvironment.php');
$recorder=file_get_contents(__DIR__.'/../src/Service/PostPaymentCronResultRecorder.php');
check(strpos($cron,'assertConnectedDatabases($sif,$web)')<strpos($cron,'runBatch($sif,$web')&&strpos($cron,'assertDocumentRoot($documentRoot,$root)')<strpos($cron,'runBatch($sif,$web'),'pre-claim schema and storage fence');
check(str_contains($cron,'manualInvoiceEligibleCodes()')&&str_contains($worker,'$eligible = $this->manualInvoiceScope ? self::manualInvoiceEligibleCodes()'),'one eligible scope');
check(str_contains($worker,"WHERE UUID_NOTIFICATION=? AND STATUS='PENDING' AND TEMPLATE_CODE=?")&&str_contains($worker,'NEXT_ATTEMPT_AT <=> ?'),'postpone is conditional and never changes SENDING');
check(str_contains($worker,'Manual mail authorization changed after claim')&&str_contains($worker,'AMBIGUOUS_REVIEW'),'no ambiguous transport retry');
check(str_contains($policy,"if (\$scope === 'MANUAL') return self::manualMailBlockReason() === null;")&&str_contains($policy,'MANUAL_SMTP_PROD_DRAIN_REQUIRED'),'policy report and admission same, PROD drain retained');
check(str_contains($recorder,"'wait_document','wait_settlement','wait_preparation'")&&str_contains($recorder,"'already_terminal','eligible_due','gated_pending'"),'private report whitelist');
echo "PASS manual invoice mail cron diagnostics: due, deferred, gated, review, exact scope, private storage, guarded preparation and no duplicate SMTP\n";
