<?php

declare(strict_types=1);

// Real UC090 source + handoff + workflow; canonical services/readers are
// deterministic doubles. This does NOT assert MySQL locks or invoice issuance.
namespace Prisma\Sif\Repository {
    final class EnrollmentPaymentFlowLockRepository {
        public function lockInscription(\PDO $db, int $id): void {
            if (!$db->inTransaction() || $id !== 42) throw new \DomainException('bad flow lock');
            $db->trace[]='flow';
        }
    }
    final class ManualPaymentInvoiceRepository {
        public function findByUuid(\PDO $db,string $uuid,bool $locked=false): ?array {
            if (!$locked || !$db->inTransaction()) throw new \DomainException('unlocked fiscal read');
            return $db->invoices[$uuid]??null;
        }
        public function findLatestFiscalRecordByUuid(\PDO $db,string $uuid,bool $locked=false): ?array {
            if (!$locked || !$db->inTransaction()) throw new \DomainException('unlocked ALTA');
            return $db->records[$uuid]??null;
        }
    }
}
namespace Prisma\Sif\Service {
    final class LateDiscountPostpaymentRequestEvidenceReader {
        public function inspect(\PDO $db,string $request,int $id,string $payment):array {
            if (!$db->inTransaction() || $request!==$db->intake['request_id']
                || $id!==$db->intake['id_insc'] || $payment!==$db->intake['uuid_payment']) {
                throw new \DomainException('intake binding');
            }
            $db->trace[]='intake';return $db->intake;
        }
    }
    final class LateDiscountPostpaymentCaseAccess {
        public function __construct(private array $roles) {}
        public function allowed(\PDO $db,string $actor,array $roles,array $intake):bool {
            $db->trace[]='acl';
            if ($actor!=='fiscal-secretaria' || array_intersect($this->roles,$roles)===[]) {
                throw new \DomainException('role denied');
            }
            return $db->authorized;
        }
    }
    final class LateDiscountPostpaymentApprovalEvidenceReader {
        public function inspectWithIntakeCoverage(\PDO $db,string $request,string $approval,
            string $source,string $payment,int $id):array {
            if (!$db->coverageCurrent) throw new \DomainException('coverage drift after fiscal correction');
            return $this->inspect($db,$approval,$source,$payment,$id)+['intake_binding'=>$db->link,
                'sif_coverage'=>['status'=>'SIF_COVERAGE_RECORDED_REVIEW','approval_id'=>$approval,
                    'current_matches_recorded'=>$db->coverageFlag]];
        }
        public function inspect(\PDO $db,string $approval,string $source,string $payment,int $id):array {
            if ($approval!==$db->grant['approval_id'] || $source!==$db->intake['source_ref']
                || $payment!==$db->intake['uuid_payment'] || $id!==42) throw new \DomainException('grant binding');
            $db->trace[]='grant';return $db->grant;
        }
    }
    final class LateDiscountGrantIntakeLinkJournal {
        public function inspect(\PDO $db,array $intake,array $grant):array {return $db->link;}
    }
    final class LateDiscountPostpaymentOriginalInvoiceQuoteReader {
        public function inspect(\PDO $db,array $intake):array {
            if (!$db->coverageCurrent) throw new \DomainException('not an unrectified original');
            return $db->quote;
        }
    }
    final class RectificationDecisionFingerprint {
        public function calculate(array $input):string {return hash('sha256',json_encode($input,JSON_THROW_ON_ERROR));}
    }
    final class FiscalCorrectionDecisionResolver {
        public function resolve(\PDO $db,string $decision,string $invoice,array $correction):array {
            ++$db->resolverCalls;
            if ($db->denyResolver) throw new \DomainException('canonical fiscal policy revoked');
            $c=json_decode($db->approvedEvent['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
            return $c['classification']+[
                'source_fingerprint'=>$db->loseResolverSource?str_repeat('0',64):$c['source_fingerprint'],
                'correction_fingerprint'=>$c['correction_fingerprint'],
                'decision_event_uuid'=>$decision,
            ];
        }
    }
    final class InternalRectificationScopeResolver {
        public function resolve(array $actor):array {
            if (!in_array('FISCAL',$actor['roles']??[],true)) throw new \DomainException('native fiscal ACL');
            return $actor+['rectification_scope'=>['preview'=>true,'issue'=>true]];
        }
    }
    final class FiscalCorrectionSourceGuard {
        public function assertUsable(array $invoice,array $record):void {
            if (($record['TIPUS_REGISTRE']??null)!=='ALTA' || ($record['ESTAT_AEAT']??null)==='REJECTED') {
                throw new \DomainException('ALTA invalid');
            }
        }
    }
    final class FiscalCorrectionSourceFingerprint {
        public function calculate(array $invoice,array $record):string {return $record['HASH'];}
    }
    final class RectificationCommandService {
        public function __construct(private \Uc090FiscalDb $db) {}
        public function preview(array $actor,string $invoice,array $input,array $classification,array $context=[]):array {
            ++$this->db->previews;
            return ['ok'=>true,'action'=>'preview','uuid_factura_rectificada'=>$invoice,
                'fingerprint'=>$this->db->previewHash,'classification'=>$classification,
                'fiscal_effect'=>['amount'=>$this->db->effect,'source'=>'RECTIFICATION_DELTA','refund_amount'=>null]];
        }
        public function confirm(array $actor,string $invoice,array $input,array $classification,
            string $fingerprint,array $context=[]):array {
            if ($this->db->inTransaction()) throw new \LogicException('nested canonical issuance');
            if ($context['reject_previously_rectified_original']!==true) throw new \LogicException('duplicate guard absent');
            ++$this->db->issues;
            if ($this->db->beforeCommitFailure) throw new \RuntimeException('canonical issuer rolled back');
            $r=$this->db->corrector;
            $classification['source_fingerprints']=[$invoice=>$this->db->records[$invoice]['HASH']];
            $event=['UUID_EVENT'=>'55555555-5555-4555-8555-555555555555',
                'RESOURCE_ID'=>$r,'SOURCE_ENVIRONMENT'=>'DEVELOPMENT','ACTOR_TYPE'=>'INTERNAL_USER',
                'CHANGESET_JSON'=>json_encode(['classification'=>$classification,'fingerprint'=>$fingerprint],JSON_THROW_ON_ERROR)];
            if (!$this->db->omitAudit) $this->db->events=[$event];
            $this->db->relations=[['UUID_FACTURA_RECTIFICATIVA'=>$r,'UUID_FACTURA_RECTIFICADA'=>$invoice,
                'MODE_RECTIFICACIO'=>$classification['rectification_mode']]];
            $this->db->invoices[$invoice]['ESTAT_FACTURA']='RECTIFIED';
            $this->db->invoices[$r]=['UUID_FACTURA'=>$r,'ESTAT_FACTURA'=>'ISSUED',
                'TIPUS_FACTURA'=>$classification['invoice_type'],'TOTAL'=>$this->db->correctorTotal];
            $this->db->records[$r]=['TIPUS_REGISTRE'=>'ALTA','ESTAT_AEAT'=>'PENDING','HASH'=>str_repeat('f',64)];
            $this->db->coverageCurrent=false;
            $this->db->lastCorrelation=$context['correlation_id'];
            if ($this->db->loseAck) throw new \RuntimeException('lost HTTP ACK after canonical commit');
            return ['action'=>'confirm','uuid_factura'=>$r,'uuid_factura_rectificada'=>$invoice,
                'fingerprint_verified'=>true,'fingerprint'=>$fingerprint];
        }
    }
}
namespace {
    require_once __DIR__.'/../../src/Exception/SifException.php';
    require_once __DIR__.'/../../src/Service/CourseCommercialReceiptScope.php';
    require_once __DIR__.'/../../src/Service/LateDiscountRecordedFiscalSource.php';
    require_once __DIR__.'/../../src/Service/LateDiscountFiscalRectificationHandoff.php';
    require_once __DIR__.'/../../src/Service/LateDiscountFiscalWorkflow.php';
    use Prisma\Sif\Service\LateDiscountRecordedFiscalSource;
    use Prisma\Sif\Service\LateDiscountFiscalRectificationHandoff;
    use Prisma\Sif\Service\LateDiscountFiscalWorkflow;
    use Prisma\Sif\Service\FiscalCorrectionDecisionResolver;
    use Prisma\Sif\Service\InternalRectificationScopeResolver;
    use Prisma\Sif\Service\RectificationCommandService;

    final class Uc090FiscalDb extends PDO {
        public bool $active=false,$authorized=true,$coverageCurrent=true,$denyResolver=false,$loseResolverSource=false;
        public bool $beginFails=false,$commitFails=false,$prepareFails=false,$executeFails=false,$lockGranted=true,$releaseGranted=true;
        public bool $beforeCommitFailure=false,$loseAck=false,$omitAudit=false,$coverageFlag=true;
        public int $begins=0,$commits=0,$rollbacks=0,$resolverCalls=0,$previews=0,$issues=0,$releases=0;
        public array $contractOperations=[];
        public array $intake=[],$grant=[],$quote=[],$link=[],$approvedEvent=[],$events=[],$relations=[],$invoices=[],$records=[],$trace=[];
        public string $previewHash,$corrector='44444444-4444-4444-8444-444444444444',$effect='-20.00',$correctorTotal='-20.00',$lastCorrelation='';
        public function __construct() {$this->previewHash=str_repeat('9',64);}
        public function inTransaction():bool{return $this->active;}
        public function beginTransaction():bool {++$this->begins;if($this->beginFails)return false;$this->active=true;return true;}
        public function commit():bool {++$this->commits;if($this->commitFails)return false;$this->active=false;return true;}
        public function rollBack():bool {++$this->rollbacks;$this->active=false;return true;}
        public function prepare(string $sql,array $options=[]):PDOStatement|false {
            return $this->prepareFails?false:new Uc090FiscalStatement($this,$sql);
        }
    }
    final class Uc090FiscalStatement extends PDOStatement {
        private array $rows=[];
        private mixed $column=false;
        public function __construct(private Uc090FiscalDb $db,private string $sql) {}
        public function execute(?array $args=null):bool {
            if ($this->db->executeFails)return false;
            if (str_contains($this->sql,'GET_LOCK'))$this->column=$this->db->lockGranted?'1':'0';
            elseif(str_contains($this->sql,'RELEASE_LOCK')){++$this->db->releases;$this->column=$this->db->releaseGranted?'1':'0';}
            elseif(str_contains($this->sql,'FROM uc090_postpayment_request')){
                $i=$this->db->intake;
                $this->rows=$args[0]===$i['request_id']?[['REQUEST_ID'=>$i['request_id'],'ID_INSC'=>'42','UUID_PAYMENT'=>$i['uuid_payment']]]:[];
            }elseif(str_contains($this->sql,'FROM operation_line_invoice_link')){
                $this->rows=$this->db->contractOperations;
            }elseif(str_contains($this->sql,'WHERE UUID_EVENT=')){
                $this->rows=$args[0]===$this->db->approvedEvent['UUID_EVENT']?[$this->db->approvedEvent]:[];
            }elseif(str_contains($this->sql,'WHERE CORRELATION_ID=')){
                if (!$this->db->active)throw new LogicException('audit must be locked');
                $this->rows=$this->db->events;
            }elseif(str_contains($this->sql,'FROM factura_rectificacio')){
                if (!$this->db->active)throw new LogicException('relation must be locked');
                $this->rows=$this->db->relations;
            }else throw new LogicException('Unexpected SQL '.$this->sql);
            return true;
        }
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
        public function fetchColumn(int $column=0):mixed{return $this->column;}
    }
    function fixture():array {
        $db=new Uc090FiscalDb();
        $request='11111111-1111-4111-8111-111111111111';$invoice='22222222-2222-4222-8222-222222222222';
        $decision='33333333-3333-4333-8333-333333333333';$payment='66666666-6666-4666-8666-666666666666';
        $case='UC090-GRANT-42';$hash=str_repeat('a',64);
        $correction=['mode'=>'DIFERENCIES','amount'=>'-20.00'];
        $actor=['actor_id'=>'fiscal-secretaria','roles'=>['FISCAL'],'request_id'=>'transport-request-1'];
        $db->intake=['request_id'=>$request,'id_insc'=>42,'idpag'=>70,'frozen_payment_cents'=>10000,'uuid_payment'=>$payment,
            'source_ref'=>'UC090.REQUEST.'.str_repeat('0',64),'source_fingerprint'=>$hash,
            'snapshot'=>['funds'=>[['uuid_factura'=>$invoice,'invoice_line_id'=>7]]]];
        $db->contractOperations=[['UUID_OPERATION'=>'77777777-7777-4777-8777-777777777777',
            'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'42','CURRENCY'=>'EUR','NET_AMOUNT'=>'100.00','PRICE_SNAPSHOT_JSON'=>'{}']];
        $db->grant=['approval_id'=>$case,'status'=>'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW',
            'source_snapshot_hash'=>$hash,'snapshot_fingerprint'=>str_repeat('b',64),
            'before_net_cents'=>10000,'after_net_cents'=>8000,'candidate_reduction_cents'=>2000,'line_ref'=>'UC090.LINIA.7'];
        $db->quote=['invoice_uuid'=>$invoice,'line_ref'=>'UC090.LINIA.7','before_net_cents'=>10000];
        $db->link=['status'=>'BOUND_PENDING_FISCAL'];
        $classification=['decision'=>'RECTIFICATION','source_uc'=>'UC-74','reason_code'=>'LATE_DISCOUNT',
            'policy_version'=>'APPROVED-V1','invoice_type'=>'R1','rectification_mode'=>'DIFERENCIES'];
        $db->approvedEvent=['UUID_EVENT'=>$decision,'ACTION'=>'FISCAL_CORRECTION_CLASSIFIED','RESULT'=>'SUCCEEDED',
            'RESOURCE_TYPE'=>'FACTURA','RESOURCE_ID'=>$invoice,'SOURCE_ENVIRONMENT'=>'DEVELOPMENT',
            'ACTOR_TYPE'=>'INTERNAL_USER','ACTOR_ID'=>'independent-fiscal-reviewer','ACTOR_ROLE'=>'FISCAL',
            'CHANGESET_JSON'=>json_encode(['classification'=>$classification,'source_fingerprint'=>str_repeat('c',64),
                'correction_fingerprint'=>hash('sha256',json_encode($correction,JSON_THROW_ON_ERROR)),
                'approval_evidence'=>['legal_basis'=>'Recorded approved legal basis','business_facts'=>'Recorded facts for this invoice']],JSON_THROW_ON_ERROR)];
        $db->invoices[$invoice]=['UUID_FACTURA'=>$invoice,'ESTAT_FACTURA'=>'ISSUED','TIPUS_FACTURA'=>'F1','TOTAL'=>'100.00'];
        $db->records[$invoice]=['TIPUS_REGISTRE'=>'ALTA','ESTAT_AEAT'=>'PENDING','HASH'=>str_repeat('d',64)];
        $source=new LateDiscountRecordedFiscalSource($db,$actor,['FISCAL'],$request,$decision,$correction,
            new FiscalCorrectionDecisionResolver(),'development');
        $handoff=new LateDiscountFiscalRectificationHandoff(new RectificationCommandService($db),
            new InternalRectificationScopeResolver(),Closure::fromCallable($source));
        $flow=new LateDiscountFiscalWorkflow($db,$source,$handoff);
        return [$db,$source,$flow,$actor,$case,$invoice];
    }
    $passes=0;
    $ok=static function(bool $check,string $label)use(&$passes):void{
        if(!$check)throw new RuntimeException('FAIL '.$label);++$passes;
    };
    $reject=static function(callable $call,string $label)use($ok):void{
        try{$call();}catch(DomainException|InvalidArgumentException|LogicException|RuntimeException|JsonException $e){$ok(true,$label);return;}
        throw new RuntimeException('Expected rejection '.$label);
    };
    [$db,$source,$flow,$actor,$case,$invoice]=fixture();
    $preview=$flow->preview($actor,$case,$invoice);
    $ok($preview['approved_reduction_cents']===2000,'real source -> handoff exact amount');
    $ok($db->resolverCalls===1,'canonical recorded decision resolved');
    $ok($db->trace===['flow','intake','acl','grant'],'ordered flow, intake, case permission, grant');
    $ok(!$db->active && $db->issues===0,'preview cannot emit or leave transaction open');
    $ok($preview['financial_effect_authorized']===false,'preview cannot authorize money');
    $done=$flow->confirm($actor,$case,$invoice,$preview['fingerprint'],$preview['uc090_binding_fingerprint']);
    $ok($done['status']==='FISCAL_CORRECTION_RECORDED','canonical ACK with actual relation');
    $ok($done['rectification_uuid']===$db->corrector,'native corrector returned');
    $ok($done['fiscal_effect_cents']===-2000,'exact fiscal reduction');
    $ok($done['aeat_status']==='PENDING','AEAT pending not accepted');
    $ok($done['customer_choice_authorized']===false && $done['financial_effect_authorized']===false,'fiscal ACK is not cash');
    $ok($db->issues===1 && !$db->active && $db->releases===1,'one issuer, resolved transactions and session mutex');
    $ok($db->lastCorrelation===LateDiscountFiscalRectificationHandoff::correlation($case,$invoice),'canonical correlation');
    $retry=$flow->confirm($actor,$case,$invoice,$preview['fingerprint'],$preview['uc090_binding_fingerprint']);
    $ok($retry['reused']===true && $db->issues===1,'retry never calls issuer after canonical ACK');
    $ok($flow->status($case,$invoice)['rectification_uuid']===$done['rectification_uuid'],'status survives legitimate post-fiscal coverage drift');
    $reject(fn()=>$flow->preview($actor,$case,$invoice),'new preview does not reread rectified source as original');
    $reject(fn()=>$flow->confirm($actor,$case,$invoice,str_repeat('0',64),$preview['uc090_binding_fingerprint']),'retry mismatched fiscal hash');
    $reject(fn()=>$flow->confirm($actor,$case,$invoice,$preview['fingerprint'],str_repeat('0',64)),'retry mismatched commercial binding');
    $ok($db->issues===1,'all failed replays have no invoice side effect');

    [$db,$source,$flow,$actor,$case,$invoice]=fixture();$p=$flow->preview($actor,$case,$invoice);$db->loseAck=true;
    $reject(fn()=>$flow->confirm($actor,$case,$invoice,$p['fingerprint'],$p['uc090_binding_fingerprint']),'lost ACK after fiscal commit');
    $ok($db->issues===1 && count($db->events)===1,'committed result remains despite timeout');
    $ok($db->releases===1,'unknown ACK still releases session mutex');
    $r=$flow->confirm($actor,$case,$invoice,$p['fingerprint'],$p['uc090_binding_fingerprint']);
    $ok($r['reused']===true && $db->issues===1,'lost-ACK retry recovers rather than reissuing');

    // Every input/evidence failure must be rejected by the REAL source/workflow.
    $mutations=[
        'case ACL false'=>static function($d){$d->authorized=false;},
        'missing frozen contract'=>static function($d){$d->contractOperations=[];},
        'ambiguous frozen contract'=>static function($d){$d->contractOperations[]=$d->contractOperations[0];},
        'wrong commercial enrollment'=>static function($d){$d->contractOperations[0]['SOURCE_ID']='43';},
        'floating point contract'=>static function($d){$d->contractOperations[0]['NET_AMOUNT']=100.0;},
        'invoice not full contract price'=>static function($d){$d->contractOperations[0]['NET_AMOUNT']='120.00';},
        'coverage diff returned by reader'=>static function($d){$d->coverageFlag=false;},
        'missing grant link'=>static function($d){$d->link=['status'=>'UNBOUND'];},
        'grant source changed'=>static function($d){$d->grant['source_snapshot_hash']=str_repeat('f',64);},
        'grant cents noninteger'=>static function($d){$d->grant['candidate_reduction_cents']='2000';},
        'grant amount differs'=>static function($d){$d->grant['after_net_cents']=7000;},
        'grant fingerprint absent'=>static function($d){unset($d->grant['snapshot_fingerprint']);},
        'wrong invoice lot'=>static function($d){$d->intake['snapshot']['funds'][0]['uuid_factura']=$d->corrector;},
        'multiple original lines'=>static function($d){$f=$d->intake['snapshot']['funds'][0];$f['invoice_line_id']=8;$d->intake['snapshot']['funds'][]=$f;},
        'grant different line'=>static function($d){$d->grant['line_ref']='UC090.LINIA.8';},
        'original quote changed'=>static function($d){$d->quote['before_net_cents']=9000;},
        'unapproved event'=>static function($d){$d->approvedEvent['RESULT']='FAILED';},
        'wrong event environment'=>static function($d){$d->approvedEvent['SOURCE_ENVIRONMENT']='PRODUCTION';},
        'not human actor'=>static function($d){$d->approvedEvent['ACTOR_TYPE']='SYSTEM';},
        'missing fiscal role'=>static function($d){$d->approvedEvent['ACTOR_ROLE']='';},
        'canonical resolver rejected'=>static function($d){$d->denyResolver=true;},
        'canonical source lost'=>static function($d){$d->loseResolverSource=true;},
        'query prepare false'=>static function($d){$d->prepareFails=true;},
        'query execute false'=>static function($d){$d->executeFails=true;},
        'begin false'=>static function($d){$d->beginFails=true;},
        'commit false'=>static function($d){$d->commitFails=true;},
        'wrong fiscal preview amount'=>static function($d){$d->effect='-19.99';},
    ];
    foreach($mutations as $label=>$mutate){
        [$db,$source,$flow,$actor,$case,$invoice]=fixture();$mutate($db);
        $reject(fn()=>$flow->preview($actor,$case,$invoice),$label);
        $ok($db->issues===0 && !$db->active,$label.' never emits and cleans transaction');
    }
    foreach(['legal_basis','business_facts'] as $field){
        [$db,$source,$flow,$actor,$case,$invoice]=fixture();
        $c=json_decode($db->approvedEvent['CHANGESET_JSON'],true);$c['approval_evidence'][$field]='';
        $db->approvedEvent['CHANGESET_JSON']=json_encode($c);
        $reject(fn()=>$flow->preview($actor,$case,$invoice),'missing human '.$field);
    }
    [$db,$source,$flow,$actor,$case,$invoice]=fixture();
    $c=json_decode($db->approvedEvent['CHANGESET_JSON'],true);$c['correction_fingerprint']=str_repeat('0',64);
    $db->approvedEvent['CHANGESET_JSON']=json_encode($c);
    $reject(fn()=>$flow->preview($actor,$case,$invoice),'supplied correction not approved by UC074');
    [$db,$source,$flow,$actor,$case,$invoice]=fixture();$db->active=true;
    $reject(fn()=>$flow->preview($actor,$case,$invoice),'cannot borrow caller transaction');
    $ok($db->active && $db->rollbacks===0,'caller transaction left untouched');
    [$db,$source,$flow,$actor,$case,$invoice]=fixture();$p=$flow->preview($actor,$case,$invoice);$db->lockGranted=false;
    $reject(fn()=>$flow->confirm($actor,$case,$invoice,$p['fingerprint'],$p['uc090_binding_fingerprint']),'another in-flight command');
    $ok($db->issues===0 && $db->releases===0,'unowned mutex not released');
    [$db,$source,$flow,$actor,$case,$invoice]=fixture();$p=$flow->preview($actor,$case,$invoice);$db->beforeCommitFailure=true;
    $reject(fn()=>$flow->confirm($actor,$case,$invoice,$p['fingerprint'],$p['uc090_binding_fingerprint']),'canonical issuer failure');
    $ok($db->events===[] && $flow->status($case,$invoice)['status']==='FISCAL_NOT_RECORDED','failed issue not reported as corrected');
    [$db,$source,$flow,$actor,$case,$invoice]=fixture();$p=$flow->preview($actor,$case,$invoice);$db->omitAudit=true;
    $reject(fn()=>$flow->confirm($actor,$case,$invoice,$p['fingerprint'],$p['uc090_binding_fingerprint']),'issuer ACK without canonical audit');
    $ok($db->issues===1,'unknown postcommit result not automatically reissued');

    $terminalChanges=[
        'duplicate audit'=>static function($d){$d->events[]=$d->events[0];},
        'missing relation'=>static function($d){$d->relations=[];},
        'wrong original relation'=>static function($d){$d->relations[0]['UUID_FACTURA_RECTIFICADA']=$d->corrector;},
        'wrong correction total'=>static function($d){$d->invoices[$d->corrector]['TOTAL']='-19.99';},
        'wrong correction type'=>static function($d){$d->invoices[$d->corrector]['TIPUS_FACTURA']='R4';},
        'missing ALTA'=>static function($d){unset($d->records[$d->corrector]);},
        'rejected fiscal record'=>static function($d){$d->records[$d->corrector]['ESTAT_AEAT']='REJECTED';},
        'different original source'=>static function($d){$id=$d->intake['snapshot']['funds'][0]['uuid_factura'];$d->records[$id]['HASH']=str_repeat('0',64);},
        'recovery revoked case access'=>static function($d){$d->authorized=false;},
    ];
    foreach($terminalChanges as $label=>$mutate){
        [$db,$source,$flow,$actor,$case,$invoice]=fixture();$p=$flow->preview($actor,$case,$invoice);
        $flow->confirm($actor,$case,$invoice,$p['fingerprint'],$p['uc090_binding_fingerprint']);$mutate($db);
        $reject(fn()=>$flow->status($case,$invoice),$label);
        $ok($db->issues===1 && !$db->active,$label.' recovery has no second issue');
    }
    [$db,$source,$flow,$actor,$case,$invoice]=fixture();
    $db->intake['frozen_payment_cents']=5000;
    $db->grant['before_net_cents']=5000;$db->grant['after_net_cents']=3000;
    $db->quote['before_net_cents']=5000;
    $db->invoices[$invoice]['TOTAL']='50.00';
    $reject(fn()=>$flow->preview($actor,$case,$invoice),'50 EUR first F1 cannot masquerade as full 100 EUR contract');
    $ok($db->issues===0,'partial receipt ambiguity cannot emit wrong discount');
    [$db,$source,$flow,$actor,$case,$invoice]=fixture();
    $db->intake['frozen_payment_cents']=5000;
    $ok($flow->preview($actor,$case,$invoice)['approved_reduction_cents']===2000,
        'full 100 EUR F1 with 50 EUR paid remains a valid fiscal reduction, not a refund');
    echo "$passes PASS / 0 FAIL\n";
}
