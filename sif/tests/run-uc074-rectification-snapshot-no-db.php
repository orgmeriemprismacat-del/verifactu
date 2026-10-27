<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require __DIR__.'/bootstrap.php';
require_once __DIR__.'/Unit/ManualRectificationPayloadBuilderTest.php';
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\{ManualPaymentInvoiceRepository,SifAuditEventRepository};
use Prisma\Sif\Service\{FiscalCorrectionApprovalService,FiscalCorrectionDecisionGuard,FiscalRectificationTypeCompatibility,FiscalCorrectionSourceGuard,FiscalCorrectionSourceFingerprint,RectificationDecisionFingerprint,InvoiceQueryService,FiscalCorrectionClassifier,ManualRectificationPayloadBuilder};

// Execute actual producer, repositories, builder, fingerprint and reader. Only
// the PDO driver/SQL outcomes are synthetic; no MySQL/locks/HTTP are exercised.
final class SnapshotPdo extends PDO {
 public bool $tx=false;public int $commits=0;public int $rollbacks=0;public array $events=[];
 public function __construct(public array $invoice,public array $record){}
 public function inTransaction():bool{return $this->tx;}
 public function beginTransaction():bool{$this->tx=true;return true;}
 public function commit():bool{$this->tx=false;++$this->commits;return true;}
 public function rollBack():bool{$this->tx=false;++$this->rollbacks;return true;}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new SnapshotStatement($this,$query);}
}
final class SnapshotStatement extends PDOStatement {
 private mixed $row=false; private mixed $column=false;
 public function __construct(private SnapshotPdo $db,private string $sql){}
 public function execute(?array $params=null):bool {
  $p=$params??[];$this->row=false;$this->column=false;
  if(str_contains($this->sql,'GET_LOCK')){$this->column=1;return true;}
  if(str_contains($this->sql,'RELEASE_LOCK'))return true;
  if(str_contains($this->sql,'SELECT * FROM factura_registres')){$this->row=$this->db->record;return true;}
  if(str_contains($this->sql,'SELECT * FROM factura WHERE')){$this->row=$this->db->invoice;return true;}
  if(str_contains($this->sql,'INSERT INTO sif_audit_event')){
   $this->db->events[]=['UUID_EVENT'=>$p[0],'REQUEST_ID'=>$p[1],'ACTION'=>$p[4],'RESULT'=>$p[5],'RESOURCE_TYPE'=>$p[6],'RESOURCE_ID'=>$p[7],'SOURCE_ENVIRONMENT'=>$p[8],'ACTOR_ID'=>$p[11],'REASON_CODE'=>$p[13],'CHANGESET_JSON'=>$p[16]];return true;
  }
  if(str_contains($this->sql,'FROM sif_audit_event')&&str_contains($this->sql,'REQUEST_ID = ?')){
   foreach($this->db->events as $e)if($e['REQUEST_ID']===$p[0]){$this->row=$e;break;}return true;
  }
  throw new RuntimeException('Unexpected SQL in snapshot fixture: '.$this->sql);
 }
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->row;}
 public function fetchColumn(int $column=0):mixed{return $this->column;}
}
$fixture=new Prisma\Sif\Tests\Unit\ManualRectificationPayloadBuilderTest();
$call=static fn(string $name,array $args=[])=>(new ReflectionMethod($fixture,$name))->invokeArgs($fixture,$args);
$invoice=$call('invoice',[['UUID_FACTURA'=>'11111111-1111-4111-8111-111111111111','TIPUS_FACTURA'=>'F1','TIPUS_SERIE'=>'A','ESTAT_FACTURA'=>'ISSUED','ESTAT_AEAT'=>'ACCEPTED','IMPORT_BASE'=>'140.00','BASE_IMPOSABLE'=>'140.00','IVA_IMPORT'=>'4.20','TOTAL'=>'144.20']]);
$aeat=$call('officialOriginal');
$aeat['record']['Desglose']['DetalleDesglose'][]=['Impuesto'=>'01','ClaveRegimen'=>'01','CalificacionOperacion'=>'S1','TipoImpositivo'=>'21.00','BaseImponibleOimporteNoSujeto'=>'20.00','CuotaRepercutida'=>'4.20'];
$aeat['record']['ImporteTotal']='144.20';$aeat['record']['CuotaTotal']='4.20';
$record=['UUID_FACTURA'=>$invoice['UUID_FACTURA'],'TIPUS_REGISTRE'=>'ALTA','ESTAT_AEAT'=>'ACCEPTED','HASH_FACT'=>str_repeat('a',64),'FISCAL_ORDER'=>1,'PAYLOAD_JSON'=>json_encode(['aeat'=>$aeat],JSON_THROW_ON_ERROR)];
$input=$call('mixedInput');unset($input['type']);$input['operation_description']='Ajust fiscal sintètic';
$classification=['decision'=>'RECTIFICATION','source_uc'=>'UC-74','reason_code'=>'AMOUNT_DECREASE','policy_version'=>'TEST-UC074','invoice_type'=>'R4','rectification_mode'=>'DIFERENCIES'];
$actor=['actor_id'=>'synthetic-operator','request_id'=>'snapshot-request-1','fiscal_correction_role'=>'FACTURACIO','fiscal_correction_scope'=>['approve_rectification'=>true]];
$evidence=['legal_basis'=>'Fonament fiscal sintètic per prova','business_facts'=>'Fets sintètics explícits sense pagaments'];
$service=new FiscalCorrectionApprovalService(new ManualPaymentInvoiceRepository(),new SifAuditEventRepository(new UuidGenerator()),new FiscalCorrectionDecisionGuard(),new FiscalRectificationTypeCompatibility(),new FiscalCorrectionSourceGuard(),new FiscalCorrectionSourceFingerprint(),new RectificationDecisionFingerprint(),'TEST');
$db=new SnapshotPdo($invoice,$record);$pass=0;$fail=0;
function check(bool $ok,string $name):void{global $pass,$fail;echo ($ok?'[PASS] ':'[FAIL] '),$name,"\n";$ok?++$pass:++$fail;}
function rejected(callable $fn,int $code,string $name):void{try{$fn();check(false,$name);}catch(SifException $e){check($e->getCode()===$code,$name);}}
$reader=(new ReflectionClass(InvoiceQueryService::class))->newInstanceWithoutConstructor();
$project=new ReflectionMethod($reader,'correctionDecisionProjection');
$first=$service->approve($db,$actor,$invoice['UUID_FACTURA'],$input,$classification,$evidence);
$stored=json_decode($db->events[0]['CHANGESET_JSON'],true,512,JSON_THROW_ON_ERROR);
check(($stored['correction']??null)===$input,'actual approval persists exact executable snapshot');
if (!is_array($stored['correction']??null)) { echo "Remaining checks NO EXECUTAT: producer omitted snapshot\n"; exit(1); }
$view=$project->invoke($reader,$db->events[0]);
check(($view['ready_for_uc005_ui']??false)===true,'actual reader accepts actual approval event');
check(($view['correction']['fiscal_lines']??null)===$input['fiscal_lines'],'reader preserves both tax lines');
check(($view['correction']['operation_description']??null)===$input['operation_description'],'reader preserves description');
$hashes=new RectificationDecisionFingerprint();
check($hashes->calculate($view['correction'])===$stored['correction_fingerprint'],'same fingerprint through producer and reader');
$payload=(new ManualRectificationPayloadBuilder())->forOriginalInvoice($invoice,array_merge($view['correction'],['type'=>'R4']),$aeat);
check(count($payload['lines'])===2&&$payload['totals']['total']==='-62.10','read snapshot still builds existing mixed-tax payload');
$retry=$service->approve($db,$actor,$invoice['UUID_FACTURA'],$input,$classification,$evidence);
check($retry['idempotency_reused']===true&&$retry['decision_event_uuid']===$first['decision_event_uuid']&&count($db->events)===1,'replay reuses event without append or mutation');
$changed=$input;$changed['operation_description']='Other approved facts';
rejected(fn()=>$service->approve($db,$actor,$invoice['UUID_FACTURA'],$changed,$classification,$evidence),409,'changed executable snapshot cannot reuse key');
$sourceTotal=$db->invoice['TOTAL'];$db->invoice['TOTAL']='144.21';
rejected(fn()=>$service->approve($db,$actor,$invoice['UUID_FACTURA'],$input,$classification,$evidence),409,'changed original source cannot reuse approval');
$db->invoice['TOTAL']=$sourceTotal;
$event=$db->events[0];$bad=$stored;$bad['correction']['fiscal_lines'][0]['total']='-49.00';$event['CHANGESET_JSON']=json_encode($bad);
check(($project->invoke($reader,$event)['ready_for_uc005_ui']??true)===false,'altered line invalidates UI fingerprint');
$bad=$stored;$bad['correction']['fiscal_lines'][0]['aeat_fields']=['TipoFactura'=>'R5'];$event['CHANGESET_JSON']=json_encode($bad);
check(($project->invoke($reader,$event)['ready_for_uc005_ui']??true)===false,'native AEAT addition cannot disappear into valid projection');
$bad=$stored;unset($bad['correction']);$db->events[0]['CHANGESET_JSON']=json_encode($bad);
rejected(fn()=>$service->approve($db,$actor,$invoice['UUID_FACTURA'],$input,$classification,$evidence),409,'legacy approval without snapshot needs a new approval key');
check(count($db->events)===1,'legacy audit not backfilled');
$db->events=[];$broken=$input;$broken['fiscal_lines'][0]['taxable_base']='-50.001';
rejected(fn()=>$service->approve($db,$actor,$invoice['UUID_FACTURA'],$broken,$classification,$evidence),422,'invalid line cannot be approved');
check($db->events===[]&&!$db->tx,'validation rolls back before audit append');
$extra=$input;$extra['untrusted']='not a correction';
rejected(fn()=>$service->approve($db,$actor,$invoice['UUID_FACTURA'],$extra,$classification,$evidence),422,'unknown snapshot field rejected before transaction');
// The dedicated producer has the same list contract; execute its real pure normalizer.
$dedicated=(new ReflectionClass(FiscalCorrectionClassifier::class))->newInstanceWithoutConstructor();
$normalize=new ReflectionMethod($dedicated,'normalizeCorrection');
$normal=$normalize->invoke($dedicated,$input);
check($normal['fiscal_lines']===$input['fiscal_lines'],'dedicated classifier preserves lines');
foreach([1.0,'1,00','1e1','1.000'] as $i=>$money){$bad=$input;$bad['amount']=$money;rejected(fn()=>$normalize->invoke($dedicated,$bad),422,'dedicated money rejects invalid representation '.$i);}
$bad=$input;$bad['fiscal_lines']=[];rejected(fn()=>$normalize->invoke($dedicated,$bad),422,'dedicated producer rejects empty lines');
$db->events=[];
$short=$input;$short['amount']='-62.1';$short['fiscal']['iva_import']='-2.1';
$short['reason']=' ajust_import ';
$canonicalApproval=$service->approve($db,$actor,$invoice['UUID_FACTURA'],$short,$classification,$evidence);
$canonicalEvent=$db->events[0];$canonicalStored=json_decode($canonicalEvent['CHANGESET_JSON'],true);
$canonicalView=$project->invoke($reader,$canonicalEvent);
check($canonicalStored['correction']['amount']==='-62.10'&&$canonicalStored['correction']['reason']==='AJUST_IMPORT','alternate shares canonical header normalization');
check($canonicalView['ready_for_uc005_ui']===true,'canonicalized alternate snapshot is reader-ready');
$transportOnly=$input;$transportOnly['created_by']='untrusted-actor';$transportOnly['aeat_fields']=['ignored'=>'not published'];
$db->events=[];$service->approve($db,$actor,$invoice['UUID_FACTURA'],$transportOnly,$classification,$evidence);
$publicSnapshot=json_decode($db->events[0]['CHANGESET_JSON'],true)['correction'];
check(!isset($publicSnapshot['created_by'])&&!isset($publicSnapshot['aeat_fields']),'ignored server fields never enter readable snapshot');
$optional=$input;$optional['detail']=null;$optional['fiscal']['exemption_reason']=null;
$optional=FiscalCorrectionClassifier::normalizeCorrection($optional);
check(!array_key_exists('detail',$optional)&&!array_key_exists('exemption_reason',$optional['fiscal']),'absent optional fields canonicalized before hashing');
if(isset($argv[1])){
 // Cross-owner composition, still helpers only: argv[1] is a local proxy file.
 $source=file_get_contents($argv[1]);$start=strpos($source,'function normalizeCorrection(');if($start===false)throw new RuntimeException('Proxy helpers absent');eval(substr($source,$start));
 $roundtrip=normalizeCorrection($view['correction']);
 check($hashes->calculate($roundtrip)===$stored['correction_fingerprint'],'cross-owner reader -> proxy retains approved fingerprint');
 check(($roundtrip['fiscal_lines']??null)===$input['fiscal_lines'],'cross-owner proxy -> builder retains lines');
 $optionalRoundtrip=normalizeCorrection($optional);
 check($hashes->calculate($optionalRoundtrip)===$hashes->calculate($optional),'optional null fields cannot break proxy fingerprint');
 $canonicalRoundtrip=normalizeCorrection($canonicalView['correction']);
 check($hashes->calculate($canonicalRoundtrip)===$canonicalApproval['correction_fingerprint'],'noncanonical caller spelling normalized before approval survives proxy');
}
echo "UC074 actual approval/reader snapshot: $pass passed, $fail failed (FakePDO, no MySQL/HTTP)\n";exit($fail?1:0);
