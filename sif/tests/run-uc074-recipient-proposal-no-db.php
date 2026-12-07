<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit(1);}
require __DIR__.'/bootstrap.php';
require_once __DIR__.'/Unit/ManualRectificationPayloadBuilderTest.php';
use Prisma\Sif\Service\{FiscalCorrectionClassifier,ManualRectificationPayloadBuilder,FiscalCorrectionDecisionGuard,RectificationDecisionFingerprint};
use Prisma\Sif\Repository\{ManualPaymentInvoiceRepository,FiscalCorrectionDecisionRepository,SifAuditEventRepository};
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
final class ProposalPdo extends PDO {
 public bool $tx=false;public array $events=[];public int $operations=0;private array $before=[];
 public function __construct(public array $invoice,public array $record){}
 public function beginTransaction():bool{if($this->tx)throw new RuntimeException('Nested transaction');$this->tx=true;$this->before=[$this->events,$this->operations];return true;}
 public function inTransaction():bool{return $this->tx;}
 public function commit():bool{$this->tx=false;return true;}
 public function rollBack():bool{[$this->events,$this->operations]=$this->before;$this->tx=false;return true;}
 public function prepare(string $sql,array $options=[]):PDOStatement|false{return new ProposalStatement($this,$sql);}
}
final class ProposalStatement extends PDOStatement {
 private mixed $row=false;
 public function __construct(private ProposalPdo $db,private string $sql){}
 public function execute(?array $params=null):bool {
  $p=$params??[];$this->row=false;
  if(str_contains($this->sql,'SELECT * FROM factura_registres')){$this->row=$this->db->record;return true;}
  if(str_contains($this->sql,'SELECT * FROM factura WHERE')){$this->row=$this->db->invoice;return true;}
  if(str_contains($this->sql,'INSERT INTO operational_event')){++$this->db->operations;return true;}
  if(str_contains($this->sql,'INSERT INTO sif_audit_event')){
   $this->db->events[]=['ID'=>count($this->db->events)+1,'UUID_EVENT'=>$p[0],'REQUEST_ID'=>$p[1],'CAUSATION_ID'=>$p[3],
    'ACTION'=>$p[4],'RESULT'=>$p[5],'RESOURCE_TYPE'=>$p[6],'RESOURCE_ID'=>$p[7],'SOURCE_ENVIRONMENT'=>$p[8],
    'ACTOR_ID'=>$p[11],'REASON_CODE'=>$p[13],'CHANGESET_JSON'=>$p[16]];return true;
  }
  if(str_contains($this->sql,'FROM sif_audit_event')){
   foreach(array_reverse($this->db->events) as $e){$c=json_decode($e['CHANGESET_JSON'],true);
    if(str_contains($this->sql,"ACTION = 'RECTIFICATION_CONFIRM'"))$match=$e['ACTION']==='RECTIFICATION_CONFIRM'&&in_array($e['RESULT'],['SUCCEEDED','REUSED'],true)&&($c['classification']['decision_event_uuid']??'')===$p[0];
    elseif(str_contains($this->sql,'WHERE CAUSATION_ID'))$match=$e['CAUSATION_ID']===$p[0]&&$e['ACTOR_ID']===$p[1]&&$e['RESOURCE_ID']===$p[2]&&in_array($e['ACTION'],['FISCAL_CORRECTION_CLASSIFIED','FISCAL_CORRECTION_CLASSIFICATION_REUSED'],true);
    elseif(str_contains($this->sql,'WHERE UUID_EVENT'))$match=$e['UUID_EVENT']===$p[0]&&$e['ACTION']==='FISCAL_CORRECTION_PROPOSED';
    elseif(str_contains($this->sql,'JSON_UNQUOTE'))$match=$e['ACTION']==='FISCAL_CORRECTION_CLASSIFIED'&&$e['RESOURCE_ID']===$p[0]&&$e['REASON_CODE']===$p[1]&&$e['SOURCE_ENVIRONMENT']===$p[2]&&$c['correction_fingerprint']===$p[3]&&$c['source_fingerprint']===$p[4]&&$c['classification']['policy_version']===$p[5]&&$c['classification']['invoice_type']===$p[6]&&$c['classification']['rectification_mode']===$p[7];
    else $match=$e['ACTION']==='FISCAL_CORRECTION_PROPOSED'&&$e['RESOURCE_ID']===$p[0]&&$e['ACTOR_ID']===$p[1]&&$e['SOURCE_ENVIRONMENT']===$p[2];
    if($match){$this->row=$e;break;}
   }return true;
  }
  throw new RuntimeException('Unexpected SQL: '.$this->sql);
 }
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->row;}
}
$fixture=new Prisma\Sif\Tests\Unit\ManualRectificationPayloadBuilderTest();
$invoice=(new ReflectionMethod($fixture,'invoice'))->invoke($fixture,['UUID_FACTURA'=>'11111111-1111-4111-8111-111111111111','TIPUS_SERIE'=>'A','TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'ISSUED','ESTAT_AEAT'=>'ACCEPTED','IMPORT_BASE'=>'120.00','TOTAL'=>'120.00']);
$aeat=(new ReflectionMethod($fixture,'officialOriginal'))->invoke($fixture);
$record=['UUID_FACTURA'=>$invoice['UUID_FACTURA'],'TIPUS_REGISTRE'=>'ALTA','ESTAT_AEAT'=>'ACCEPTED','HASH_FACT'=>str_repeat('a',64),'FISCAL_ORDER'=>1,'PAYLOAD_JSON'=>json_encode(['aeat'=>$aeat])];
$db=new ProposalPdo($invoice,$record);
function classifier(ProposalPdo $db,string $policy='TEST-POLICY'):FiscalCorrectionClassifier{return new FiscalCorrectionClassifier($db,new TransactionRunner($db),new ManualPaymentInvoiceRepository(),new FiscalCorrectionDecisionRepository(),new SifAuditEventRepository(new UuidGenerator()),new FiscalCorrectionDecisionGuard(),new ManualRectificationPayloadBuilder(),new RectificationDecisionFingerprint(),'TEST',$policy);}
$c=classifier($db);$uuid=$invoice['UUID_FACTURA'];$actor=['actor_id'=>'synthetic-operator','request_id'=>'synthetic-proposal','fiscal_correction_role'=>'FACTURACIO','fiscal_correction_scope'=>['classify'=>true,'approve_rectification'=>true]];
$billing=['name'=>'Client Exemple','nif'=>'12345678Z','address'=>'Carrer Corregit 2','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'client@example.test'];
$pass=0;$fail=0;
function check(bool $ok,string $name):void{global $pass,$fail;echo($ok?'[PASS] ':'[FAIL] '),$name,"\n";$ok?++$pass:++$fail;}
function reject(callable $f,int $code,string $name):void{try{$f();check(false,$name);}catch(SifException $e){check($e->getCode()===$code,$name);}}
$p=$c->proposeRecipientCorrection($actor,$uuid,$billing,'Correcció sintètica documentada del domicili.');
check($p['state']==='PROPOSED'&&$p['classification']['invoice_type']==='R4'&&$p['classification']['rectification_mode']==='SUBSTITUCIO','SIF determines the existing recipient rule');
check($p['totals']['total']==='120.00'&&$db->operations===0,'proposal preserves authoritative amounts without issue/payment');
$status=$c->proposalStatus($actor,$uuid);check($status['proposal_uuid']===$p['proposal_uuid'],'resume proposal by actor/invoice');
$other=$actor;$other['actor_id']='another-operator';reject(fn()=>$c->approveProposal($other,$uuid,$p['proposal_uuid']),403,'proposal actor binding');
reject(fn()=>classifier($db,'OTHER-POLICY')->approveProposal($actor,$uuid,$p['proposal_uuid']),409,'proposal policy binding');
$old=$db->invoice['TOTAL'];$db->invoice['TOTAL']='121.00';reject(fn()=>$c->approveProposal($actor,$uuid,$p['proposal_uuid']),409,'source change rejected inside approval transaction');$db->invoice['TOTAL']=$old;
$original=$db->events[0]['CHANGESET_JSON'];$expired=json_decode($original,true);$expired['expires_at']=time()-1;$db->events[0]['CHANGESET_JSON']=json_encode($expired);
reject(fn()=>$c->approveProposal($actor,$uuid,$p['proposal_uuid']),409,'expired proposal cannot be approved');$db->events[0]['CHANGESET_JSON']=$original;
$a=$c->approveProposal($actor,$uuid,$p['proposal_uuid']);check($a['state']==='APPROVED'&&isset($a['decision_event_uuid'],$a['correction']),'explicit approval returns server-owned executable correction');
$r=$c->approveProposal($actor,$uuid,$p['proposal_uuid']);check($r['decision_event_uuid']===$a['decision_event_uuid']&&count($db->events)===2,'repeat approval recovers without new event');
$canonicalBilling=$billing;$canonicalBilling['name'].=' ';
$again=$c->proposeRecipientCorrection($actor,$uuid,$canonicalBilling,'Reintent sintètic de la mateixa correcció.');
$second=$c->approveProposal($actor,$uuid,$again['proposal_uuid']);check($second['decision_event_uuid']===$a['decision_event_uuid'],'equivalent proposals reuse the same fiscal approval identity');
check(classifier($db,'OTHER-POLICY')->proposalStatus($actor,$uuid)['state']==='APPROVED','policy change does not hide an already approved recovery result');
$classified=array_filter($db->events,fn($e)=>$e['ACTION']==='FISCAL_CORRECTION_CLASSIFIED');check(count($classified)===1,'one classified event for equivalent correction');
check($c->proposalStatus($actor,$uuid)['decision_event_uuid']===$a['decision_event_uuid'],'resume reused approval after a lost response');
$bad=$billing;$bad['nif']='INVALID';reject(fn()=>$c->proposeRecipientCorrection($actor,$uuid,$bad,'Fets documentats per comprovació.'),422,'invalid recipient rejected');
$originalBilling=$billing;$originalBilling['address']=$invoice['BILLING_ADRECA'];reject(fn()=>$c->proposeRecipientCorrection($actor,$uuid,$originalBilling,'Fets documentats per comprovació.'),422,'no actual recipient change rejected');
$contactOnly=$originalBilling;$contactOnly['email']='another@example.test';reject(fn()=>$c->proposeRecipientCorrection($actor,$uuid,$contactOnly,'Només canvia un contacte no fiscal.'),409,'contact-only changes require review, not an automatic R');
check($db->invoice===$invoice,'original invoice unchanged');
$floatTotal=$db->invoice['TOTAL'];$db->invoice['TOTAL']=120.0;
reject(fn()=>$c->proposeRecipientCorrection($actor,$uuid,$billing,'Fets documentats de comprovació.'),422,'authoritative total cannot be laundered from float');$db->invoice['TOTAL']=$floatTotal;
$mixedInvoice=$invoice;$mixedInvoice['IMPORT_BASE']=$mixedInvoice['BASE_IMPOSABLE']='140.00';$mixedInvoice['IVA_IMPORT']='4.20';$mixedInvoice['TOTAL']='144.20';$mixedInvoice['IVA_REGIM']='MIXED';$mixedInvoice['CAUSA_EXEMPCIO_NO_SUBJECTA']=null;
$mixedAeat=$aeat;$mixedAeat['record']['ImporteTotal']='144.20';$mixedAeat['record']['CuotaTotal']='4.20';
$mixedAeat['record']['Desglose']['DetalleDesglose'][]=['Impuesto'=>'01','ClaveRegimen'=>'01','CalificacionOperacion'=>'S1','TipoImpositivo'=>'21.00','BaseImponibleOimporteNoSujeto'=>'20.00','CuotaRepercutida'=>'4.20'];
$mixedRecord=$record;$mixedRecord['PAYLOAD_JSON']=json_encode(['aeat'=>$mixedAeat]);$mixedDb=new ProposalPdo($mixedInvoice,$mixedRecord);
reject(fn()=>classifier($mixedDb)->proposeRecipientCorrection($actor,$uuid,$billing,'Fets documentats de comprovació.'),409,'mixed original without frozen lines is held for review');
$mixedLines=[['concept'=>'Original exempt','taxable_base'=>'120.00','iva_regim'=>'EXEMPT','iva_pct'=>'0.00','iva_import'=>'0.00','total'=>'120.00','exemption_reason'=>'E1','tax_code'=>'01','tax_regime_key'=>'01'],['concept'=>'Original subjecte','taxable_base'=>'20.00','iva_regim'=>'GENERAL','iva_pct'=>'21.00','iva_import'=>'4.20','total'=>'24.20','tax_qualification'=>'S1','tax_code'=>'01','tax_regime_key'=>'01']];
$mixedDb->record['PAYLOAD_JSON']=json_encode(['aeat'=>$mixedAeat,'lines'=>$mixedLines]);
$mix=classifier($mixedDb)->proposeRecipientCorrection($actor,$uuid,$billing,'Fets documentats de comprovació.');
$mixStatus=classifier($mixedDb)->proposalStatus($actor,$uuid);
check($mixStatus['correction']['fiscal_lines']===$mixedLines&&$mix['totals']['total']==='144.20','mixed proposal preserves explicitly classified immutable original lines');
// Another operator's later decision must not hide this proposal's committed audit.
$terminal=(new SifAuditEventRepository(new UuidGenerator()))->append($db,[
 'request_id'=>'terminal-fixture','correlation_id'=>'fixture','action'=>'RECTIFICATION_CONFIRM','result'=>'SUCCEEDED',
 'resource_type'=>'FACTURA','resource_id'=>'44444444-4444-4444-8444-444444444444','source_environment'=>'TEST',
 'source_channel'=>'INTERNAL_API','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],
 'changeset'=>['classification'=>['decision_event_uuid'=>$a['decision_event_uuid']]],
]);
$recovery=$c->proposalStatus($actor,$uuid);
check(($recovery['execution']['decision_event_uuid']??null)===$a['decision_event_uuid']&&($recovery['execution']['audit_event_uuid']??null)===$terminal,'recover exact proposal execution from canonical audit lookup');
$db->events[array_key_last($db->events)]['RESULT']='REQUESTED';
check(!isset($c->proposalStatus($actor,$uuid)['execution']),'requested confirmation does not prove a committed execution');
echo "UC074 recipient proposal: $pass passed, $fail failed (real service, FakePDO; no MySQL/HTTP)\n";exit($fail?1:0);
