<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
require __DIR__.'/Support/Uc020bProjectionFlowPdo.php';
require __DIR__.'/../private/checkout-release/inc/JasomNovicePaymentGate.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\DiscountEvidenceNoticePlan;
use Prisma\Sif\Service\DiscountEvidenceNoticeDeliverySource;
use Prisma\Sif\Service\DiscountEvidenceNoticeMessageFactory;
use Prisma\Sif\Service\DiscountValidationPaymentAccess;
use Prisma\Sif\Service\DiscountEvidenceNoticeContent;
final class HistoricalDocumentaryPdo extends Uc020bProjectionFlowPdo {
 public function prepare(string $sql,array $options=[]):PDOStatement|false {
  $sql=preg_replace('/\s+/',' ',trim($sql));$d=&$this->data;$rows=null;
  if($this->side==='SIF'){
   if(str_contains($sql,"o.SOURCE_TYPE='INSCRIPCIO'")||str_contains($sql,"JSON_UNQUOTE(JSON_EXTRACT(o.PRICE_SNAPSHOT_JSON"))$rows=[];
   elseif(str_contains($sql,"SOURCE_TYPE='UC116_DOC'"))$rows=isset($d['operation'])?[$d['operation']]:[];
   elseif(str_contains($sql,'w.STATUS AS WORK_STATUS'))$rows=[self::source($d)];
   elseif(str_starts_with($sql,'SELECT COUNT(*) FROM discount_evidence'))$rows=[['count'=>1]];
   elseif(str_contains($sql,'FROM discount_evidence_work')&&str_contains($sql,"WORK_KIND='REVIEW'"))$rows=[$d['review']];
  }else{
   if(str_contains($sql,'FROM discount_documentary_projection'))$rows=[$d['historical_projection']];
   elseif(str_contains($sql,'FROM discount_documentary_acceptance'))$rows=[];
   elseif(str_contains($sql,'FROM inscripcions')&&str_contains($sql,'WHERE IDPAG=?'))$rows=[$d['web']];
  }
  if($rows!==null){$this->queries[]=$sql;return new HistoricalDocumentaryRows($rows);}
  return parent::prepare($sql,$options);
 }
 public static function source(array $d):array{return ['REQUEST_ID'=>$d['review']['REQUEST_ID'],'WORK_STATUS'=>$d['review']['STATUS'],
  'DECISION_STATUS'=>$d['case']['STATUS'],'SOURCE_TYPE'=>'UC116_DOC','SOURCE_ID'=>'712','CLASSIFICATION'=>'NON_BILLABLE',
  'UUID_INTENT'=>null,'UUID_FACTURA'=>null,'IDPAG'=>901];}
}
final class HistoricalDocumentaryRows extends PDOStatement {
 public function __construct(private array $rows){}
 public function execute(?array $parameters=null):bool{return true;}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $o=PDO::FETCH_ORI_NEXT,int $off=0):mixed{return $this->rows[0]??false;}
 public function fetchColumn(int $column=0):mixed{return isset($this->rows[0])?array_values($this->rows[0])[$column]:false;}
 public function errorCode():?string{return '00000';}
}
function v1Fixture(int $type,string $decision,int $target=0,bool $awaiting=false):array{
 $sif=new HistoricalDocumentaryPdo('SIF');$web=new HistoricalDocumentaryPdo('WEB');
 $target=$decision==='APPROVED'?$type:$target;$net=$decision==='APPROVED'?'80.00':($target===1?'90.00':'100.00');
 $web->data['web']['TIPUS_DESC']=$awaiting?$type:$target;$web->data['web']['VALID_DESC']=$awaiting?0:1;$web->data['web']['A_PAGAR']=$awaiting?'80.00':$net;
 $web->data['web']+=['NOM'=>'Synthetic','COGNOMS'=>'Historical','TELEFON'=>'600000000','ADRECA'=>'Synthetic address','Codi_Postal'=>'08000','Poblacio'=>'Synthetic town','PERFIL'=>'Teacher','Titulacio'=>'Education','FRACCIONAT'=>0,'INSC_MAILING'=>0];
 $web->data['catalogue']['courses'][0]+=['NOM_CURS'=>'Historical synthetic course','DATAI'=>'2026-12-01','DATAF'=>'2026-12-20','DATA_RESOL'=>null,'CURS_ESCOLAR'=>'2026/2027'];
 $sif->data['operation']=array_replace($sif->data['operation'],['SOURCE_TYPE'=>'UC116_DOC','CLASSIFICATION'=>'NON_BILLABLE',
  'PRODUCT_EDITION'=>'2026/O1','GROSS_AMOUNT'=>'0.00','DISCOUNT_AMOUNT'=>'0.00','NET_AMOUNT'=>'0.00']);
 $subject='legacy-dni-sha256:'.hash('sha256','12345678Z');$sif->data['party']=['PARTY_KEY'=>$subject];
 $sif->data['case']=array_replace($sif->data['case'],['DISCOUNT_TYPE'=>(string)$type,'SUBJECT_PARTY_KEY'=>$subject,'STATUS'=>$decision,'RULE_SNAPSHOT_JSON'=>json_encode(['document_only'=>true,'idpag'=>901])]);
 $sif->data['review']['STATUS']=$awaiting?'AWAITING_RECONFIRMATION':'PROJECTED';$sif->data['review']['ACTOR_ID']='reviewer';
 $sif->data['evidence']+=['EVIDENCE_TYPE'=>'SOCIAL_DISCOUNT_PROOF','PURPOSE_CODE'=>'DISCOUNT_VALIDATION'];
 $projection=['ID_INSC'=>712,'IDPAG'=>901,'REQUEST_ID'=>$sif->data['review']['REQUEST_ID'],
  'UUID_VALIDATION'=>$sif->data['case']['UUID_VALIDATION'],'ORIGINAL_TYPE'=>$type,'TARGET_TYPE'=>$target,'DECISION'=>$decision,
  'ORIGINAL_AMOUNT'=>'80.00','BASE_AMOUNT'=>'100.00','TARGET_AMOUNT'=>$net,'STATE'=>$awaiting?'AWAITING_RECONFIRMATION':'APPLIED'];
 $web->data['historical_projection']=$projection;
 $plan=(new DiscountEvidenceNoticePlan())->build(HistoricalDocumentaryPdo::source($sif->data),$web->data['web'],$projection);
 $uuid='44444444-4444-4444-8444-444444444444';
 $notice=['UUID_NOTIFICATION'=>$uuid,'STATUS'=>'PENDING','UUID_PAYMENT'=>null,'UUID_FACTURA'=>null];
 foreach(['idempotency_key','template_code','template_version','recipient_type','recipient_hash','correlation_id'] as $key)$notice[strtoupper($key)]=$plan[$key];
 $notice['PAYLOAD_JSON']=json_encode($plan['payload']);$sif->data['outbox'][$plan['idempotency_key']]=$notice;
 return [$sif,$web,$uuid];
}
$n=0;
function v1Check(bool $yes,string $why):void{global $n;if(!$yes)throw new RuntimeException('FAIL '.$why);++$n;}
function v1Blocked(callable $fn,string $why):void{try{$fn();}catch(SifException $e){v1Check($e->getCode()===409,$why);return;}throw new RuntimeException('ALLOWED '.$why);}
putenv('SIF_ENV=development');putenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED=1');putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1');
putenv('SIF_PAY_WEB_ROOT='.realpath(__DIR__.'/../private/checkout-release'));putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET='.str_repeat('synthetic-only-',4));
foreach([5,6,7,8] as $type){
 foreach([['APPROVED',0],['REJECTED',0],['REJECTED',1]] as [$decision,$target]){
  [$sif,$web,$uuid]=v1Fixture($type,$decision,$target);
  $source=(new DiscountEvidenceNoticeDeliverySource())->load($sif,$web,$uuid);
  $built=(new DiscountEvidenceNoticeMessageFactory())->build($sif,$web,$source,['from_email'=>'secretary@example.test']);
  v1Check(str_contains($built['message']['html'],'https://pay-dev.prisma.cat/pagament/#')&&!str_contains($built['message']['html'],'/pagament/#v1.')&&str_contains($built['message']['text'],'Historical synthetic course'),"type $type $decision target $target real v1 reader/guard/factory produces full verified mail");
  v1Check($sif->writes===0&&$web->writes===0&&!$sif->inTransaction()&&!$web->inTransaction(),"type $type v1 access is read-only");
  $row=$web->data['web'];$browser=['enrollment_id'=>712,'course_code'=>'CF01','course_title'=>'Historical course','course_price'=>$row['A_PAGAR'],'already_paid'=>'0.00','discount_type'=>$row['TIPUS_DESC'],'discount_status'=>$row['VALID_DESC'],'fractional'=>0,'novice_row_present'=>false];
  $authorized=JasomNovicePaymentGate::authorizeEnrollment($browser,['idPag'=>'901','importPagare'=>$row['A_PAGAR']]);
  v1Check($authorized['payment_amount']===$row['A_PAGAR']&&$authorized['uc019_denied_offer']===null,"type $type v1 projected tariff remains payable without USOC reinterpretation");
  $web->data['historical_projection']['TARGET_AMOUNT']='1.00';
  v1Blocked(fn()=>(new DiscountEvidenceNoticeMessageFactory())->build($sif,$web,$source,['from_email'=>'secretary@example.test']),"type $type factory never grants legacy status exception before full amount provenance");
  $web->data['historical_projection']['TARGET_AMOUNT']=$row['A_PAGAR'];$sif->data['case']['SUBJECT_PARTY_KEY']='other';
  v1Blocked(fn()=>(new DiscountEvidenceNoticeMessageFactory())->build($sif,$web,$source,['from_email'=>'secretary@example.test']),"type $type v1 participant drift blocks factory");
  $sif->data['case']['SUBJECT_PARTY_KEY']=$sif->data['party']['PARTY_KEY'];$web->data['novice']=[['ID'=>7,'ID_INSC'=>712,'VALIDAT'=>0]];
  $waiting=(new DiscountEvidenceNoticeMessageFactory())->build($sif,$web,$source,['from_email'=>'secretary@example.test']);
  v1Check(!str_contains($waiting['message']['html'],'/pagament/#')&&str_contains($waiting['message']['text'],'Historical synthetic course'),"type $type v1 full mail waits for other novice decision");
 }
 [$sif,$web,$uuid]=v1Fixture($type,'REJECTED',1,true);$source=(new DiscountEvidenceNoticeDeliverySource())->load($sif,$web,$uuid);
 $built=(new DiscountEvidenceNoticeMessageFactory())->build($sif,$web,$source,['from_email'=>'secretary@example.test']);
 v1Check($built['message']===DiscountEvidenceNoticeContent::build($source['email']),"type $type historical acceptance-pending outbox keeps exact v1 content");
 v1Check(!str_contains($built['message']['html'],'href=')&&!str_contains($built['message']['text'],'100')&&$sif->writes===0&&$web->writes===0,"type $type unresolved historical price never receives URL or invented amount");
}
echo "Documentary historical v1 compatibility: $n PASS / 0 FAIL (real guards, source and factory; no SMTP).\n";
