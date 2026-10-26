<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require __DIR__.'/bootstrap.php';
$root=dirname(__DIR__,2);
if (!is_file($root.'/intranet/InvoiceTreatmentWorkflow.php')
    || !method_exists(Prisma\Sif\Service\FiscalCorrectionClassifier::class,'proposeRecipientCorrection')) {
    fwrite(STDERR,"NO EXECUTAT: compose the reviewed UC074 and Intranet owner files first. No branch merge or DB is performed by this runner.\n");exit(2);
}
require $root.'/intranet/InvoiceTreatmentWorkflow.php';
require_once __DIR__.'/Unit/ManualRectificationPayloadBuilderTest.php';
use Prisma\Sif\Service\{FiscalCorrectionClassifier,ManualRectificationPayloadBuilder,FiscalCorrectionDecisionGuard,RectificationDecisionFingerprint,InvoiceQueryService,ResolvedInvoiceVisibilityPolicy,FiscalCorrectionDecisionResolver,RectificationCommandService,ManualRectificationService,PayloadIdempotencyValidator};
use Prisma\Sif\Repository\{ManualPaymentInvoiceRepository,FiscalCorrectionDecisionRepository,SifAuditEventRepository,InvoiceReadRepository,RectificationRepository,OperationalEventRepository};
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Tests\Integration\IssueInvoiceTest;
// SQL outcomes only: no driver, schema, fiscal issue, real lock, HTTP or rollback proof.
final class CompositionPdo extends PDO {
    public bool $tx=false;public array $events=[];public int $writes=0;private array $before=[];
    public function __construct(public array $invoice,public array $record){}
    public function beginTransaction():bool{$this->before=$this->events;$this->tx=true;return true;}
    public function inTransaction():bool{return $this->tx;}
    public function commit():bool{$this->tx=false;return true;}
    public function rollBack():bool{$this->events=$this->before;$this->tx=false;return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new CompositionStatement($this,$query);}
}
final class CompositionStatement extends PDOStatement {
    private array $rows=[];private int $offset=0;
    public function __construct(private CompositionPdo $db,private string $sql){}
    public function execute(?array $params=null):bool {
        $p=$params??[];$this->rows=[];$this->offset=0;
        if(str_contains($this->sql,'INSERT INTO sif_audit_event')){
            $keys=['UUID_EVENT','REQUEST_ID','CORRELATION_ID','CAUSATION_ID','ACTION','RESULT','RESOURCE_TYPE','RESOURCE_ID','SOURCE_ENVIRONMENT','SOURCE_CHANNEL','ACTOR_TYPE','ACTOR_ID','ACTOR_ROLE','REASON_CODE','BEFORE_HASH','AFTER_HASH','CHANGESET_JSON','ERROR_CODE','OCCURRED_AT'];
            $e=array_combine($keys,$p);$e['ID']=count($this->db->events)+1;$e['RECORDED_AT']=$e['OCCURRED_AT'];$this->db->events[]=$e;return true;
        }
        if(str_contains($this->sql,'INSERT INTO operational_event'))return true;
        if(str_contains($this->sql,'FROM factura WHERE')){$this->rows=[$this->db->invoice];return true;}
        if(str_contains($this->sql,'FROM factura_registres')){$this->rows=[$this->db->record];return true;}
        if(str_contains($this->sql,'FROM sif_audit_event')){
            foreach(array_reverse($this->db->events) as $e){$c=json_decode($e['CHANGESET_JSON'],true);
                if(str_contains($this->sql,"ACTION = 'RECTIFICATION_CONFIRM'"))$match=$e['ACTION']==='RECTIFICATION_CONFIRM'&&in_array($e['RESULT'],['SUCCEEDED','REUSED'],true)&&($c['classification']['decision_event_uuid']??'')===$p[0];
                elseif(str_contains($this->sql,'WHERE CAUSATION_ID'))$match=$e['CAUSATION_ID']===$p[0]&&$e['ACTOR_ID']===$p[1]&&$e['RESOURCE_ID']===$p[2]&&$e['SOURCE_ENVIRONMENT']===$p[3]&&in_array($e['ACTION'],['FISCAL_CORRECTION_CLASSIFIED','FISCAL_CORRECTION_CLASSIFICATION_REUSED'],true);
                elseif(str_contains($this->sql,'WHERE UUID_EVENT'))$match=$e['UUID_EVENT']===$p[0];
                elseif(str_contains($this->sql,'JSON_UNQUOTE'))$match=$e['ACTION']==='FISCAL_CORRECTION_CLASSIFIED'&&$e['RESOURCE_ID']===$p[0]&&$e['REASON_CODE']===$p[1]&&$e['SOURCE_ENVIRONMENT']===$p[2]&&$c['correction_fingerprint']===$p[3]&&$c['source_fingerprint']===$p[4]&&$c['classification']['policy_version']===$p[5]&&$c['classification']['invoice_type']===$p[6]&&$c['classification']['rectification_mode']===$p[7];
                elseif(str_contains($this->sql,"ACTION = 'FISCAL_CORRECTION_PROPOSED'"))$match=$e['ACTION']==='FISCAL_CORRECTION_PROPOSED'&&$e['RESOURCE_ID']===$p[0]&&$e['ACTOR_ID']===$p[1]&&$e['SOURCE_ENVIRONMENT']===$p[2];
                elseif(str_contains($this->sql,"ACTION = 'FISCAL_CORRECTION_CLASSIFIED'"))$match=$e['ACTION']==='FISCAL_CORRECTION_CLASSIFIED'&&$e['RESOURCE_ID']===$p[0];
                else throw new RuntimeException('Unhandled audit select: '.$this->sql);
                if($match){$this->rows=[$e];break;}
            }return true;
        }
        // Explicitly empty related data in this original-invoice fixture.
        foreach(['factura_rectificacio','fact_rels','factura_linia','payment_allocation','factura_documents','document_job'] as $table){
            if(preg_match('/\bFROM\s+'.preg_quote($table,'/').'\b/i',$this->sql))return true;
        }
        ++$this->db->writes;throw new RuntimeException('Unexpected SQL (no fiscal write allowed): '.$this->sql);
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->rows[$this->offset++]??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetchColumn(int $column=0):mixed{$row=$this->fetch();return $row===false?false:array_values($row)[$column];}
}
$fixture=new Prisma\Sif\Tests\Unit\ManualRectificationPayloadBuilderTest();
$invoice=(new ReflectionMethod($fixture,'invoice'))->invoke($fixture,[
    'UUID_FACTURA'=>'11111111-1111-4111-8111-111111111111','TIPUS_SERIE'=>'A','TIPUS_FACTURA'=>'F1','NUM_SEQ'=>1,
    'ESTAT_FACTURA'=>'ISSUED','ESTAT_AEAT'=>'ACCEPTED','IMPORT_BASE'=>'120.00','TOTAL'=>'120.00','DATA_OPERACIO'=>'2026-10-01',
    'EMESA_ABANS_COBRAMENT'=>0,'E_FACT'=>0,'ESTAT_COBRAMENT'=>'PENDING','DESC_IMPORT'=>'0.00','SOURCE_CHANNEL'=>'INTERNAL_API','CREATED_BY'=>'fixture','CREATED_AT'=>'2026-10-01 10:00:00']);
$aeat=(new ReflectionMethod($fixture,'officialOriginal'))->invoke($fixture);
$db=new CompositionPdo($invoice,['ID'=>1,'UUID_FACTURA'=>$invoice['UUID_FACTURA'],'TIPUS_REGISTRE'=>'ALTA','ESTAT_AEAT'=>'ACCEPTED','HASH_FACT'=>str_repeat('a',64),'FISCAL_ORDER'=>1,'PAYLOAD_JSON'=>json_encode(['aeat'=>$aeat])]);
$uuid=$invoice['UUID_FACTURA'];$r='44444444-4444-4444-8444-444444444444';
$actor=['actor_id'=>'operator-A','request_id'=>'composed-test','roles'=>['FACTURACIO'],'fiscal_correction_role'=>'FACTURACIO','fiscal_correction_scope'=>['approve_rectification'=>true],'rectification_role'=>'FACTURACIO','rectification_scope'=>['preview'=>true,'issue'=>true],'invoice_scope'=>['invoices'=>[$uuid=>'FULL']]];
$reader=new InvoiceQueryService($db,new InvoiceReadRepository(),new ResolvedInvoiceVisibilityPolicy());
$classifier=new FiscalCorrectionClassifier($db,new TransactionRunner($db),new ManualPaymentInvoiceRepository(),new FiscalCorrectionDecisionRepository(),new SifAuditEventRepository(new UuidGenerator()),new FiscalCorrectionDecisionGuard(),new ManualRectificationPayloadBuilder(),new RectificationDecisionFingerprint(),'TEST','TEST-POLICY');
$resolver=new FiscalCorrectionDecisionResolver(new FiscalCorrectionDecisionRepository(),new FiscalCorrectionDecisionGuard(),new RectificationDecisionFingerprint(),'TEST-POLICY','TEST',true);
$invoices=new ManualPaymentInvoiceRepository();$builder=new ManualRectificationPayloadBuilder();
$commands=new RectificationCommandService($db,$invoices,$builder,new ManualRectificationService($invoices,new RectificationRepository(),$builder,IssueInvoiceTest::serviceFor($db)),new FiscalCorrectionDecisionGuard(),new PayloadIdempotencyValidator(),new SifAuditEventRepository(new UuidGenerator()),new OperationalEventRepository(new UuidGenerator()),'TEST',requireSourceFingerprint:true);
$requests=[];$lost=false;
$gateway=function(array $p)use(&$actor,$classifier,$resolver,$commands,$db,&$requests,&$lost,$r){
    $requests[]=$p;$p=json_decode(json_encode($p,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR);
    $answer=match($p['action']){
        'proposal_status'=>$classifier->proposalStatus($actor,$p['uuid_factura']),
        'propose_recipient_correction'=>$classifier->proposeRecipientCorrection($actor,$p['uuid_factura'],$p['billing'],$p['facts']),
        'approve_proposal'=>$classifier->approveProposal($actor,$p['uuid_factura'],$p['proposal_uuid']),
        'preview'=>$commands->preview($actor,$p['uuid_factura'],$p['correction'],$resolver->resolve($db,$p['classification_event_uuid'],$p['uuid_factura'],$p['correction'])),
        'confirm'=>(function()use($p,&$actor,$resolver,$db,$r,&$lost){
            $resolved=$resolver->resolve($db,$p['classification_event_uuid'],$p['uuid_factura'],$p['correction']);
            if(!$lost)throw new RuntimeException('No fiscal issuance permitted in this no-DB test');
            // A terminal audit fixture, NOT an issued invoice or a real commit.
            (new SifAuditEventRepository(new UuidGenerator()))->append($db,['request_id'=>'lost-result-fixture','correlation_id'=>'fixture','action'=>'RECTIFICATION_CONFIRM','result'=>'SUCCEEDED','resource_type'=>'FACTURA','resource_id'=>$r,'source_environment'=>'TEST','source_channel'=>'INTERNAL_API','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],'changeset'=>['classification'=>$resolved]]);
            throw new RuntimeException('Synthetic response lost after terminal audit fixture',502);
        })(),
        default=>throw new RuntimeException('Unexpected gateway action'),
    };return json_decode(json_encode($answer,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR);
};
$state=[];$pass=0;$fail=0;
function compositionCheck(bool $ok,string $name):void{global $pass,$fail;echo($ok?'[PASS] ':'[FAIL] '),$name,"\n";$ok?++$pass:++$fail;}
function compositionReject(callable $f,int $code,string $name):void{try{$f();compositionCheck(false,$name);}catch(RuntimeException $e){compositionCheck($e->getCode()===$code,$name);}}
$run=function(string $action,array $extra=[])use(&$state,$uuid,&$actor,$reader,$gateway){return InvoiceTreatmentWorkflow::dispatch($uuid,array_merge(['uuid_factura'=>$uuid,'action'=>$action],in_array($action,['approve','preview','confirm'],true)?['view_token'=>$state['view_token']??'']:[],$extra),$state,fn($u)=>$reader->view($actor,$u),$gateway,true);};
$billing=['name'=>'Client Exemple','nif'=>'12345678Z','address'=>'Carrer Corregit 2','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'client@example.test'];
compositionCheck($run('context')['state']==='NONE','actual read and status find no proposal');
$proposal=$run('propose',['billing'=>$billing,'facts'=>'Correcció sintètica del domicili documentada.']);
compositionCheck($proposal['state']==='PROPOSED'&&$proposal['totals']['total']==='120.00','actual producer consumed with authoritative totals');
$approved=$run('approve',['confirmed'=>true]);$decisionA=$state['approved']['decision_event_uuid'];
compositionCheck($approved['state']==='APPROVED'&&!isset($approved['correction']),'actual approval accepted without browser snapshot');
$view=$reader->view($actor,$uuid);
compositionCheck($view['fiscal_correction_decision']['ready_for_uc005_ui']===true,'public reader accepts the actual dedicated approval');
compositionCheck($view['fiscal_correction_decision']['event_uuid']===$decisionA,'reader and private channel reference the same decision');
$preview=$run('preview');
compositionCheck($preview['state']==='PREVIEWED'&&$preview['preview']['fiscal_effect']['amount']==='0.00','actual strict resolver and command preview preserve zero fiscal delta');
compositionCheck($preview['preview']['totals']['total']==='120.00','zero delta does not erase substitution final total');
compositionCheck($db->invoice===$invoice&&$db->writes===0,'preview performs no invoice/payment/document fiscal write');
$db->invoice['TOTAL']='121.00';
compositionReject(fn()=>$run('preview'),409,'actual resolver rejects changed original');$db->invoice=$invoice;
compositionReject(fn()=>$run('confirm',['confirmed'=>true]),409,'failed refresh cannot use older preview');
$run('preview');$lost=true;compositionReject(fn()=>$run('confirm',['confirmed'=>true]),502,'terminal audit fixture plus lost response yields UNKNOWN');
compositionCheck($state['phase']==='UNKNOWN','unknown is retained before recovery');
$count=count($requests);compositionReject(fn()=>$run('preview'),409,'no blind retry before status');compositionCheck(count($requests)===$count,'unknown retry never reaches gateway');
// Operator B approves a different proposal on the same original before A recovers.
$actorA=$actor;$stateA=$state;$actor['actor_id']='operator-B';$state=[];
$billing['address']='Carrer Corregit 3';$run('propose',['billing'=>$billing,'facts'=>'Una segona proposta sintètica, d’un altre operador.']);$run('approve',['confirmed'=>true]);
$decisionB=$state['approved']['decision_event_uuid'];
compositionCheck($decisionB!==$decisionA,'another operator has an independent later approval');
$actor=$actorA;$state=$stateA;$latest=$reader->view($actor,$uuid)['fiscal_correction_decision'];
compositionCheck($latest['event_uuid']===$decisionB&&!$latest['executed'],'latest read decision is not the executed decision A');
$recovered=$run('status');
compositionCheck($recovered['state']==='COMMITTED','recover exact proposal execution even when a later decision is visible');
compositionCheck(($recovered['execution']['uuid_factura_rectificativa']??null)===$r,'recover correct rectification from persisted terminal audit fixture');
$count=count($requests);try{$known=$run('confirm',['confirmed'=>true]);compositionCheck($known['state']==='COMMITTED'&&count($requests)===$count,'known recovery does not send another fiscal confirm');}catch(RuntimeException){compositionCheck(false,'known recovery does not send another fiscal confirm');}
compositionCheck($db->writes===0,'no real fiscal issue was exercised or simulated as a PASS');
echo "UC005 composed recipient producer-reader-resolver-preview/recovery: $pass passed, $fail failed (actual services; synthetic SQL and terminal audit, no fiscal issue/HTTP/MySQL)\n";exit($fail?1:0);
