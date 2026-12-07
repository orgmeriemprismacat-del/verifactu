<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/Exception/SifException.php';
require dirname(__DIR__).'/src/Service/DiscountEvidenceNoticePlan.php';
use Prisma\Sif\Service\DiscountEvidenceNoticePlan;
use Prisma\Sif\Exception\SifException;
$checks=0;
function ck(bool $cond,string $name):void{global $checks;if(!$cond)throw new RuntimeException('FAILED '.$name);$checks++;}
function denied(callable $fn,string $name):void{try{$fn();}catch(SifException $x){ck($x->getCode()===409,$name);return;}throw new RuntimeException('ALLOWED '.$name);}
$plan=new DiscountEvidenceNoticePlan();
$sif=['SOURCE_ID'=>'42','IDPAG'=>17,'REQUEST_ID'=>'UC116:REQUEST:12345','WORK_STATUS'=>'PROJECTED',
'DECISION_STATUS'=>'APPROVED','SOURCE_TYPE'=>'UC116_DOC','CLASSIFICATION'=>'NON_BILLABLE','UUID_INTENT'=>null,'UUID_FACTURA'=>null];
$web=['ID'=>42,'IDPAG'=>17,'TIPUS_DESC'=>'5','VALID_DESC'=>'1','INSC CURS'=>'0','PAGAMENT'=>'0.00','CORREU'=>'Example@domain.test'];
$projection=['ID_INSC'=>42,'IDPAG'=>17,'REQUEST_ID'=>'UC116:REQUEST:12345','ORIGINAL_TYPE'=>5,'STATE'=>'APPLIED'];
$notice=$plan->build($sif,$web,$projection);
ck($notice['recipient_hash']===hash('sha256','example@domain.test'),'email hash only');
ck($notice['payload']['contains_sensitive_document']===false,'no evidence');
ck(!str_contains(json_encode($notice),'discap')&&!str_contains(json_encode($notice),'Example@domain'),'no PII or sensitive category');
ck($notice['template_code']==='UC116_REVIEW_COMPLETED_ALUMNE','generic template');
$reject=$sif;$reject['DECISION_STATUS']='REJECTED';$reject['WORK_STATUS']='AWAITING_RECONFIRMATION';
$wr=$web;$wr['VALID_DESC']='0';$p=$projection;$p['STATE']='AWAITING_RECONFIRMATION';
$notice2=$plan->build($reject,$wr,$p);ck($notice2['payload']===$notice['payload'],'generic identical message payload');
ck($notice2['idempotency_key']===$notice['idempotency_key'],'stable idempotency');
foreach([['SOURCE_TYPE','CURS'],['CLASSIFICATION','BILLABLE'],['WORK_STATUS','PENDING_PROJECTION'],['REQUEST_ID','wrong'],['UUID_INTENT','uuid']] as [$k,$v]){
  $x=$sif;$x[$k]=$v;denied(fn()=>$plan->build($x,$web,$projection),'bad SIF '.$k);
}
foreach([['ID',99],['IDPAG',22],['TIPUS_DESC','1'],['VALID_DESC','0'],['INSC CURS','D'],['PAGAMENT','10.00'],['CORREU','bad']] as [$k,$v]){
  $x=$web;$x[$k]=$v;denied(fn()=>$plan->build($sif,$x,$projection),'bad WEB '.$k);
}
foreach([['STATE','PENDING'],['ORIGINAL_TYPE',4],['REQUEST_ID','new']] as [$k,$v]){
  $x=$projection;$x[$k]=$v;denied(fn()=>$plan->build($sif,$web,$x),'bad projection '.$k);
}
echo "UC116 privacy notice: {$checks} PASS / 0 FAIL\n";
