<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Repository\UsocLifecycleExecutionRepository;

/** FAC044 owner of an independent UC013 entity invoice account, never an enrollment lot. */
final class UsocEntityPendingRefund
{
    private const ACTIONS=['entity_decide','entity_confirm_fiscal','entity_preview_receipt','entity_confirm_receipt'];

    public function __construct(private PDO $db,private array $config) {}

    public static function handles(mixed $action):bool {return in_array($action,self::ACTIONS,true);}

    private static function need(bool $ok):void
    {
        if(!$ok)throw new \DomainException('USOC entity refund requires verified independent account');
    }
    private function rows(string $sql,array $args):array
    {return InvoicePaymentLinkService::rows($this->db,$sql,$args);}
    private function one(string $sql,array $args):array
    { $r=$this->rows($sql,$args);self::need(count($r)===1);return $r[0]; }
    private function tx(callable $fn):mixed
    {return (new TransactionRunner($this->db))->run(static fn(PDO $db)=>$fn());}

    public static function available(array $config):bool
    {
        return UsocEntityRefundOwner::selected()&&ManualLinkedRuntime::fenceEnabled()
            &&getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1'
            &&($config['env']??null)==='development'
            &&($config['aeat']['send_enabled']??null)===false
            &&($config['documents']['fiscal_qr_enabled']??null)===false;
    }

    private function role(array $identity,bool $refund):void
    {
        $decision=['economic_action'=>$refund?'REFUND':'NO_REFUND'];
        (new UsocCancellationExecutionScopeGuard())->assertAllowed($identity,$this->config['usoc']??[],
            ['student'=>['economic_action'=>'NO_REFUND'],'entity'=>$decision]);
    }

    /** Display availability only; handle() revalidates the requested action. */
    public function canOperate(array $identity,bool $refund):bool
    {
        try {$this->role($identity,$refund);return true;}catch(\Throwable){return false;}
    }

    public function handle(array $identity,array $cmd):array
    {
        self::need(self::available($this->config)&&self::handles($cmd['action']??null)
            &&CourseReceiptOwnershipJournal::uuid($cmd['case_id']??null)
            &&is_int($cmd['version']??null)&&$cmd['version']>0&&$cmd['version']<4294967295
            &&is_string($cmd['name']??null)&&trim($cmd['name'])!==''&&mb_strlen($cmd['name'])<=200);
        $action=$cmd['action'];$receipt=in_array($action,['entity_preview_receipt','entity_confirm_receipt'],true);
        $this->role($identity,$receipt);
        $allowed=['case_id','version','name','action'];
        $allowed=array_merge($allowed,match($action){
            'entity_decide'=>['amount_cents','reason','fiscal_action','fiscal_reason','type','mode','fiscal_amount','legal_basis'],
            'entity_confirm_fiscal'=>['fingerprint'],
            'entity_preview_receipt'=>['digest','observation'],
            'entity_confirm_receipt'=>['digest','preview_hash','observation'],
        });
        self::need(array_diff(array_keys($cmd),$allowed)===[]);
        $identity=PendingRefundRuntimeOwner::economicIdentity($identity);
        $actor=$identity['actor_id'];
        // Serialize the independent UC074 / UC005 transactions and the final FAC044 ACK.
        $lock='sif:fac044:entity:'.substr(hash('sha256',$cmd['case_id']),0,40);
        self::need((int)$this->one('SELECT GET_LOCK(?,5) AS acquired',[$lock])['acquired']===1);
        $claim=null;
        try {
            if($receipt){
                self::need(getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')==='1'&&getenv('SIF_PENDING_REFUNDS_REGISTER_DEV')==='1');
                $refundConfig=RefundRegistrationConfiguration::fromEnvironment($this->config);
                $policy=$refundConfig['refund_registration']??[];
                self::need(($policy['enabled']??false)===true&&($policy['transitional_only']??false)===true
                    &&array_intersect($identity['roles'],array_map('strtoupper',$policy['write_roles']??[]))!==[]);
                $digest=$cmd['digest']??null;self::need(is_string($digest)&&preg_match('/^[a-f0-9]{64}$/D',$digest)===1);
                $claim=RefundRegistrationReceiptClaim::acquire($this->db,'DEVELOPMENT',$digest);
                $id=RefundRegistrationReceiptClaim::imported($this->db,'DEVELOPMENT',$digest);self::need(is_string($id));
                $evidence=(new RefundRegistrationEvidenceSource($refundConfig))->load($id);
                self::need($evidence['source_evidence_sha256']===$digest);
                return $this->tx(fn()=>RefundRegistrationSourceResolver::specialist($evidence)['allocations']!==[]
                    ?Fac044SpecialistReceipt::handleLocked($this->db,$refundConfig,$identity,$cmd,$evidence)
                    :$this->receipt($actor,$cmd,$evidence));
            }
            $ctx=$this->tx(fn()=>$this->context($actor,$cmd));
            if($action==='entity_decide')return $this->decide($identity,$cmd,$ctx);
            return $this->confirmFiscal($identity,$cmd,$ctx);
        } finally {
            try {if($claim!==null)RefundRegistrationReceiptClaim::release($this->db,$claim);}
            finally {self::need((int)$this->one('SELECT RELEASE_LOCK(?) AS released',[$lock])['released']===1);}
        }
    }

    private function context(string $actor,array $cmd):array
    {
        $id=$cmd['case_id'];
        $origin=$this->one("SELECT allocation_json FROM pending_refund_event WHERE case_id=? AND version=1 AND action_name='usoc_entity_review'",[$id]);
        $raw=json_decode($origin['allocation_json'],true,16,JSON_THROW_ON_ERROR);
        $keys=['schema','request','enrollment_id','idpag','account','invoice_uuid','invoice_hash','available_cents','deferred_economic','deferred_fiscal'];
        $proof=[];foreach($keys as $k){self::need(array_key_exists($k,$raw));$proof[$k]=$raw[$k];}
        self::need(count($raw)===count($keys)&&$proof['schema']==='FAC044_USOC_ENTITY_V1'
            &&is_int($proof['enrollment_id'])&&is_int($proof['available_cents'])&&is_bool($proof['deferred_economic'])&&is_bool($proof['deferred_fiscal']));
        $account=UsocEntityRefundOwner::lockedAccount($this->db,$proof['enrollment_id'],$proof['invoice_uuid']);
        $case=$this->one('SELECT c.* FROM pending_refund_case c JOIN pending_refund_access a ON a.case_id=c.case_id WHERE c.case_id=? AND a.actor_id=? FOR UPDATE',[$id,$actor]);
        self::need((int)$case['version']===$cmd['version']
            &&hash_equals($case['input_hash'],hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR),true))
            &&hash_equals($case['origin_key'],hash('sha256','UC013|ENTITY|'.$proof['invoice_uuid'],true))
            &&$account['financing_case']===$proof['account']&&$account['idpag']===$proof['idpag']
            &&$account['invoice_hash']===$proof['invoice_hash']
            &&$account['paid_cents']===$proof['available_cents']-(int)$case['confirmed_cents']-($account['entity_transfer']['spent']??0)
            &&(int)$case['requested_cents']===($proof['deferred_economic']?$proof['available_cents']:0)
            &&$this->rows('SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? FOR UPDATE',[$id])===[]);
        $display=json_decode($case['display_json'],true,16,JSON_THROW_ON_ERROR);
        self::need(($display['usoc_entity_account']??null)===true&&($display['enrollment_ids']??null)===[]);
        $execution=(new UsocLifecycleExecutionRepository(new UuidGenerator()))->findByRequestId($this->db,$proof['request']);
        self::need(is_array($execution)&&$execution['STATE']==='COMPLETED');
        $life=json_decode($execution['RESULT_JSON'],true,24,JSON_THROW_ON_ERROR);
        $payer=$life['payers']['entity']??[];
        self::need(($life['entity_pending_refund_case']??null)===$id&&($life['id_insc']??null)===$proof['enrollment_id']
            &&($life['idpag']??null)===$proof['idpag']&&($payer['invoice_uuid']??null)===$proof['invoice_uuid']
            &&($payer['payer_role']??null)==='entity'
            &&(($payer['fiscal_action']??null)==='DEFER_FISCAL')===$proof['deferred_fiscal']
            &&(($payer['economic_action']??null)==='DEFER_REFUND')===$proof['deferred_economic']);
        $events=$this->rows("SELECT version,action_name,allocation_json FROM pending_refund_event WHERE case_id=? AND version>1 ORDER BY version FOR UPDATE",[$id]);
        $decision=null;$fiscal=null;$returned=0;$payments=[];
        foreach($events as $e){
            $data=json_decode($e['allocation_json'],true,24,JSON_THROW_ON_ERROR);
            self::need(($data['schema']??null)==='FAC044_USOC_ENTITY_TERMINAL_V1');
            if($e['action_name']==='usoc_entity_decision'){
                self::need($decision===null);$decision=$data;
            }elseif($e['action_name']==='usoc_entity_fiscal'){
                self::need($decision!==null&&$fiscal===null);$fiscal=$data;
            }elseif($e['action_name']==='usoc_entity_return'){
                self::need($decision!==null&&$fiscal!==null&&is_int($data['cents']??null)&&$data['cents']>0
                    &&!isset($payments[$data['uuid_payment']]));
                self::verifyReturnEvent($this->db,$id,$proof['invoice_uuid'],$data);
                $payments[$data['uuid_payment']]=$data['cents'];$returned+=$data['cents'];
            }else self::need(false);
        }
        self::need(count($events)===(int)$case['version']-1&&$returned===(int)$case['confirmed_cents']);
        if($decision!==null){
            self::need($decision['charges']===self::charges($account,true));
            foreach($payments as $uuid=>$cents){
                self::need(count(array_filter($account['entries'],static fn($e)=>$e['UUID_PAYMENT']===$uuid
                    &&$e['TIPUS_MOVIMENT']==='REFUND'&&DecimalAmount::cents($e['IMPORT_ASSIGNAT'])===$cents))===1);
            }
        }
        return compact('case','proof','account','display','decision','fiscal','payer');
    }

    /** Reuse the native UC013 proof, ACL, terminal decision and fiscal event. */
    public function transferSource(string $actor,string $invoice):array
    {
        $case=$this->one('SELECT case_id,version FROM pending_refund_case WHERE origin_key=? FOR UPDATE',
            [hash('sha256','UC013|ENTITY|'.$invoice,true)]);
        $ctx=$this->context($actor,['case_id'=>$case['case_id'],'version'=>(int)$case['version']]);
        $c=$ctx['case'];$d=$ctx['display'];$r=$ctx['fiscal']['uuid']??null;
        self::need($c['state']==='CANCELLED'&&$d['resolution']==='ENTITY_NO_RETURN'&&$d['fiscal_status']==='RECTIFIED'
            &&(int)$c['authorized_cents']===0&&(int)$c['confirmed_cents']===0&&(int)$c['reserved_cents']===0
            &&$ctx['proof']['deferred_economic']&&$ctx['decision']['amount_cents']===0
            &&$d['entity_retained_cents']===$ctx['account']['total_cents']&&CourseReceiptOwnershipJournal::uuid($r));
        $this->assertFiscalRelation($ctx,$r);
        return $ctx;
    }

    private static function charges(array $account,bool $includeApplied=false):array
    {
        $ids=[];foreach($account['entries'] as $entry)if($entry['TIPUS_MOVIMENT']==='CHARGE'||($includeApplied&&$entry['TIPUS_MOVIMENT']==='COMPENSATION'))$ids[]=$entry['UUID_PAYMENT'];
        sort($ids,SORT_STRING);return $ids;
    }

    /** Evidence must identify the frozen entity NIF, not a student's fiscal identity.
     * The signed DIRECT ownership assertion, not the NIF alone, proves entitlement. */
    public static function receiptAmount(array $account,array $evidence):int
    {
        return self::receiptScope($account,$evidence)['cents'];
    }

    public static function receiptScope(array $account,array $evidence):array
    {
        $plan=(new RefundRegistrationSourceResolver())->plan($evidence);
        RefundRegistrationTransitionalScope::assertPlan($evidence,$plan);
        self::need(count($plan['parts'])===1);
        $part=$plan['parts'][0];$billing=$account['document']['payload']['billing'];
        $nif=strtoupper(trim((string)($billing['nif']??$billing['document']??'')));
        self::need($nif!==''&&($evidence['beneficiary']['type']??null)==='ENTITY'
            &&($evidence['beneficiary']['ref']??null)==='NIF:'.$nif
            &&($part['owner_type']??null)==='ENTITY'&&$part['owner_ref']==='NIF:'.$nif
            &&$part['ownership_basis']==='DIRECT'&&$part['uuid_credit']===null
            &&$part['source_enrollment_id']===$account['enrollment_id']
            &&$part['uuid_factura']===$account['invoice_uuid']);
        $amount=RefundRegistrationSourceResolver::cents($plan['amount']);
        $app=null;
        if(isset($account['entity_transfer'])){
            $trace=$account['entity_transfer'];
            self::need($trace['spent']===0&&!isset($part['credit_ownership_bindings'])
                &&count($part['origin_payment_uuids'])===1&&$amount>0
                &&$amount<=($trace['funding'][$part['origin_payment_uuids'][0]]??0));
        }elseif(isset($part['credit_ownership_bindings'])){
            $app=IndependentInvoiceRefundLedger::select($account['applications']??[],$account['indirect_returns']??[],$part,$evidence);
        }else self::need($part['origin_payment_uuids']===self::charges($account)&&$amount<=$account['available_cents']);
        return ['cents'=>$amount,'application'=>$app,'part'=>$part];
    }

    private static function explanation(mixed $s,int $min=12):string
    {
        self::need(is_string($s)&&mb_strlen(trim($s))>=$min&&mb_strlen(trim($s))<=850);return trim($s);
    }

    /** Case authorization never derives a fiscal decision from the amount. */
    public static function decisionInput(array $cmd,array $proof):array
    {
        $amount=$cmd['amount_cents']??null;
        self::need(is_int($amount)&&$amount>=0&&$amount<=($proof['deferred_economic']?$proof['available_cents']:0));
        $action=$cmd['fiscal_action']??null;
        self::need($proof['deferred_fiscal']?in_array($action,['NO_FISCAL_EFFECT','RECTIFY'],true):$action==='ALREADY_RESOLVED');
        $out=['amount_cents'=>$amount,'reason'=>self::explanation($cmd['reason']??null),'fiscal_action'=>$action];
        if($action!=='ALREADY_RESOLVED')$out['fiscal_reason']=self::explanation($cmd['fiscal_reason']??null);
        if($action==='RECTIFY'){
            $mode=$cmd['mode']??null;$type=$cmd['type']??null;$amount=$cmd['fiscal_amount']??null;
            self::need(in_array($mode,['DIFERENCIES','SUBSTITUCIO'],true)&&in_array($type,['R1','R3','R4'],true)
                &&is_string($amount)&&preg_match('/^-?(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$amount)===1
                &&$amount!=='0.00'&&$amount!=='-0.00'&&($mode!=='SUBSTITUCIO'||!str_starts_with($amount,'-')));
            $out+=['mode'=>$mode,'type'=>$type,'fiscal_amount'=>$amount,'legal_basis'=>self::explanation($cmd['legal_basis']??null)];
        }
        return $out;
    }

    private function fiscalActor(array $identity):array
    {
        $policy=$this->config['fiscal_correction']??[];
        self::need(($policy['enabled']??null)===true);
        return (new InternalFiscalCorrectionScopeResolver($policy['write_roles']??[]))->resolve($identity);
    }

    private function assertFiscalRelation(array $ctx,?string $uuid):void
    {
        $rows=$this->rows('SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? FOR UPDATE',[$ctx['proof']['invoice_uuid']]);
        self::need($uuid===null?$rows===[]:count($rows)===1&&$rows[0]['UUID_FACTURA_RECTIFICATIVA']===$uuid);
        if($uuid!==null)(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($this->db,$uuid);
    }

    private function decide(array $identity,array $cmd,array $ctx):array
    {
        self::need($ctx['decision']===null&&in_array($ctx['case']['state'],['REVIEW','FISCAL_REVIEW'],true));
        $d=self::decisionInput($cmd,$ctx['proof']);
        $this->role($identity,$d['amount_cents']>0);
        $d['charges']=self::charges($ctx['account'],true);
        $fiscal=null;$preview=null;
        if($d['fiscal_action']==='RECTIFY'){
            $actor=$this->fiscalActor($identity);
            $fiscalService=new UsocEntityPendingRefundFiscal($this->db,$this->config);
            $preview=$fiscalService->approveAndPreview($identity,$actor,$cmd['case_id'],$ctx['proof']['invoice_uuid'],$d);
            $d['classification_uuid']=$preview['classification_uuid'];$d['fingerprint']=$preview['fingerprint'];
            $d['correlation']=$preview['correlation'];$d['correction']=$preview['correction'];
            $d['preview']=$preview['preview'];
        }elseif($d['fiscal_action']==='NO_FISCAL_EFFECT'){
            $fiscalActor=$this->fiscalActor($identity);
            $fiscal=['action'=>'NO_FISCAL_EFFECT','uuid'=>null,'reason'=>$d['fiscal_reason'],'role'=>$fiscalActor['fiscal_correction_role']];
        }else{
            $p=$ctx['payer'];self::need(in_array($p['fiscal_action'],['NO_FISCAL_EFFECT','RECTIFY'],true));
            $fiscal=['action'=>$p['fiscal_action'],'uuid'=>$p['uuid_rectifying_invoice']??null,'reason'=>'Resolució UC013 prèvia'];
            self::need($fiscal['action']==='RECTIFY'?CourseReceiptOwnershipJournal::uuid($fiscal['uuid']):$fiscal['uuid']===null);
        }
        return $this->tx(function()use($identity,$cmd,$d,$fiscal){
            $ctx=$this->context($identity['actor_id'],$cmd);
            self::need($ctx['decision']===null&&$d['charges']===self::charges($ctx['account'],true));
            $this->assertFiscalRelation($ctx,$fiscal['uuid']??null);
            $display=$ctx['display'];$display['entity_stage']=$fiscal===null?'FISCAL_PREVIEWED':'RESOLVED';
            if($fiscal===null)$display['entity_fiscal_preview']=$d['preview'];
            $this->append($ctx,$identity['actor_id'],$cmd['name'],'usoc_entity_decision',$d['reason'],$d,$display);
            if($fiscal!==null){
                $next=$cmd;$next['version']++;
                $ctx=$this->context($identity['actor_id'],$next);
                $this->settleDecision($ctx,$identity,$cmd['name'],$fiscal);
            }
            return ['ok'=>true,'status'=>$fiscal===null?'FISCAL_PREVIEWED':'AUTHORIZED'];
        });
    }

    private function confirmFiscal(array $identity,array $cmd,array $ctx):array
    {
        $decision=$ctx['decision'];
        self::need(is_array($decision)&&$ctx['fiscal']===null&&$decision['fiscal_action']==='RECTIFY'
            &&($cmd['fingerprint']??null)===$decision['fingerprint']);
        $this->role($identity,$decision['amount_cents']>0);$this->fiscalActor($identity);
        $uuid=(new UsocEntityPendingRefundFiscal($this->db,$this->config))->confirm($identity,$ctx['proof']['invoice_uuid'],$decision);
        return $this->tx(function()use($identity,$cmd,$uuid){
            $ctx=$this->context($identity['actor_id'],$cmd);
            $this->assertFiscalRelation($ctx,$uuid);
            $this->settleDecision($ctx,$identity,$cmd['name'],['action'=>'RECTIFY','uuid'=>$uuid,'reason'=>'Rectificativa UC005 confirmada']);
            return ['ok'=>true,'status'=>'FISCAL_CONFIRMED'];
        });
    }

    private function settleDecision(array $ctx,array $identity,string $name,array $fiscal):void
    {
        $this->assertFiscalRelation($ctx,$fiscal['uuid']);
        $display=$ctx['display'];unset($display['entity_fiscal_preview']);
        $display['entity_stage']='RESOLVED';$display['fiscal_status']=$fiscal['uuid']===null?'NOT_REQUIRED':'RECTIFIED';
        if($fiscal['uuid']!==null){
            $doc=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($this->db,$fiscal['uuid']);
            $display['invoices'][]=['number'=>$doc['invoice']['num_visible'],'type'=>$doc['invoice']['type'],
                'related'=>$display['invoices'][0]['number'],'cents'=>DecimalAmount::cents($doc['payload']['totals']['total'])];
        }
        $amount=$ctx['decision']['amount_cents'];
        $display['resolution']=$amount>0?'ENTITY_REFUND_AUTHORIZED':'ENTITY_NO_RETURN';
        $display['entity_retained_cents']=(int)$ctx['case']['requested_cents']-$amount;
        $this->append($ctx,$identity['actor_id'],$name,'usoc_entity_fiscal',$fiscal['reason'],$fiscal,$display,
            $amount>0?'AUTHORIZED':'CANCELLED',$amount,0,$amount);
    }

    private function receipt(string $actor,array $cmd,array $evidence):array
    {
        $ctx=$this->context($actor,$cmd);$case=$ctx['case'];
        self::need(is_array($ctx['fiscal'])&&is_array($ctx['decision'])&&in_array($case['state'],['AUTHORIZED','PARTIAL'],true));
        $this->assertFiscalRelation($ctx,$ctx['fiscal']['uuid']);
        $scope=self::receiptScope($ctx['account'],$evidence);$cents=$scope['cents'];
        if(isset($evidence['redsys_origin'])||$scope['application']!==null)IndependentInvoiceRefundLedger::assertTpvOrigin($this->db,$evidence);
        if($scope['application']!==null){
            IndependentInvoiceRefundLedger::assertBacking($this->db,$scope['application'],$scope['part']);
        }
        $due=(int)$case['authorized_cents']-(int)$case['confirmed_cents'];
        self::need($cents>0&&$cents<=$due&&$cents<=$ctx['account']['paid_cents']);
        $observation=PendingRefundCases::returnObservation($cmd['observation']??null);
        $hash=hash('sha256',json_encode([$cmd['case_id'],$cmd['version'],$actor,$evidence['evidence_id'],$cents,$due,...($observation===''?[]:[$observation])],JSON_THROW_ON_ERROR));
        if($cmd['action']==='entity_preview_receipt')return ['ok'=>true,'status'=>'PREVIEW','preview_hash'=>$hash,
            'cents'=>$cents,'remaining'=>$due-$cents,'beneficiary'=>$evidence['beneficiary']['name'],
            'reference'=>$evidence['reference'],'date'=>$evidence['settled_at']];
        self::need(is_string($cmd['preview_hash']??null)&&hash_equals($hash,$cmd['preview_hash']));
        // The global claims and the case UPDATE are committed together; no WEB projection.
        $result=UsocEntityRefundOwner::registerVerified($this->db,$ctx['proof']['enrollment_id'],
            $ctx['proof']['invoice_uuid'],$evidence,$cmd['case_id']);
        $paid=(int)$case['confirmed_cents']+$cents;$remaining=$due-$cents;
        $display=$ctx['display'];$display['entity_stage']=$remaining===0?'SETTLED':'RESOLVED';
        $binding=isset($ctx['account']['entity_transfer'])?['transfer_charge'=>$scope['part']['origin_payment_uuids'][0]]:[];
        $this->append($ctx,$actor,$cmd['name'],'usoc_entity_return','Retorn extern acreditat'.PendingRefundCases::observationSuffix($observation),
            ['uuid_payment'=>$result['uuid_payment'],'evidence_id'=>$evidence['evidence_id'],'digest'=>$evidence['source_evidence_sha256'],'cents'=>$cents,'application'=>$scope['application']['payment']??null]+$binding,
            $display,$remaining===0?'COMPLETED':'PARTIAL',(int)$case['authorized_cents'],$paid,$remaining);
        if($binding){
            $account=$ctx['account'];
            $after=UsocEntityRefundOwner::lockedAccount($this->db,$account['enrollment_id'],$account['invoice_uuid']);
            self::need($after['paid_cents']===$account['paid_cents']-$cents
                &&$after['entity_transfer']['refunded']===$paid);
        }
        return ['ok'=>true,'status'=>$remaining===0?'COMPLETED':'PARTIAL'];
    }

    /** Read-only verification of the committed invoice account, not WEB ACK. */
    public static function projectionStatus(PDO $db,string $id,int $version,int $confirmed):string
    {
        try {
            $origin=InvoicePaymentLinkService::one($db,"SELECT allocation_json FROM pending_refund_event WHERE case_id=? AND version=1 AND action_name='usoc_entity_review'",[$id]);
            $proof=json_decode($origin['allocation_json'],true,16,JSON_THROW_ON_ERROR);
            $events=InvoicePaymentLinkService::rows($db,"SELECT allocation_json FROM pending_refund_event WHERE case_id=? AND action_name='usoc_entity_return' AND version<=? ORDER BY version",[$id,$version]);
            $sum=0;$seen=[];
            foreach($events as $row){
                $e=json_decode($row['allocation_json'],true,16,JSON_THROW_ON_ERROR);
                self::need(($e['schema']??null)==='FAC044_USOC_ENTITY_TERMINAL_V1'&&is_int($e['cents']??null)&&$e['cents']>0
                    &&!isset($seen[$e['uuid_payment']]));
                $seen[$e['uuid_payment']]=true;
                self::verifyReturnEvent($db,$id,$proof['invoice_uuid'],$e);
                $sum+=$e['cents'];
            }
            return $sum===$confirmed&&$sum>0?'ACKNOWLEDGED':'REVIEW';
        } catch(\Throwable) {return 'REVIEW';}
    }

    /** A single USOC case event can now represent multiple distinct applied
     * credits and its own cash share of a heterogeneous physical receipt. */
    private static function verifyReturnEvent(PDO $db,string $id,string $invoice,array $e):void
    {
        $returns=IndependentInvoiceRefundLedger::forInvoice($db,$e['uuid_payment'],$invoice);
        if(isset($e['returns'])){
            self::need($returns!==[]&&self::hash($returns)===self::hash($e['returns'])
                &&array_sum(array_column($returns,'cents'))===$e['cents']);
            foreach($returns as $r)self::need($r['case']===$id&&$r['evidence_id']===$e['evidence_id']&&$r['digest']===$e['digest']);
        }else{
            self::need(count($returns)<=1&&($e['application']??null)===($returns[0]['application']['payment']??null));
            if($returns!==[])self::need($returns[0]['case']===$id&&$returns[0]['cents']===$e['cents']
                &&$returns[0]['evidence_id']===$e['evidence_id']&&$returns[0]['digest']===$e['digest']);
            else{
                $p=InvoicePaymentLinkService::one($db,"SELECT p.IMPORT,p.ESTAT,p.TIPUS_MOVIMENT,p.IDPAG,a.UUID_FACTURA,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,
                    (SELECT COUNT(*) FROM payment_allocation b WHERE b.UUID_PAYMENT=p.UUID_PAYMENT) AS ALLOCATION_COUNT,
                    (SELECT COUNT(*) FROM enrollment_fund_movement m WHERE m.UUID_PAYMENT=p.UUID_PAYMENT) AS FUND_COUNT
                    FROM payment_transaction p JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT WHERE p.UUID_PAYMENT=?",[$e['uuid_payment']]);
                self::need(is_array($p)&&$p['UUID_FACTURA']===$invoice&&$p['ESTAT']==='CONFIRMED'&&$p['TIPUS_MOVIMENT']==='REFUND'
                    &&$p['TIPUS_ASSIGNACIO']==='INVOICE_REFUND'&&$p['IDPAG']===null&&(int)$p['ALLOCATION_COUNT']===1&&(int)$p['FUND_COUNT']===0
                    &&DecimalAmount::cents($p['IMPORT'])===$e['cents']&&DecimalAmount::cents($p['IMPORT_ASSIGNAT'])===$e['cents']
                    &&RefundRegistrationReceiptClaim::imported($db,'DEVELOPMENT',$e['digest'])===$e['evidence_id']);
            }
        }
    }

    private static function hash(array $v):string{return (new PayloadIdempotencyValidator())->calculateHash($v);}

    /** Resolve marked USOC portions through the same cancellation, fiscal
     * decision and role boundary as the existing independent terminal. */
    public function prepareBatch(array $identity,array $evidence):array
    {
        $parts=RefundRegistrationSourceResolver::selectKind($evidence,'USOC')['allocations'];
        if($parts===[])return [];
        self::need(self::available($this->config));
        $this->role($identity,true);$actor=$identity['actor_id'];
        $group=[];$items=[];$used=[];
        foreach($parts as $p)$group[$p['uuid_factura']][]=$p;
        ksort($group,SORT_STRING);
        foreach($group as $root=>$rootParts){
            $rows=$this->rows("SELECT c.case_id,c.version FROM pending_refund_case c
                JOIN pending_refund_access a ON a.case_id=c.case_id
                WHERE c.origin_key=? AND a.actor_id=? AND c.state IN ('AUTHORIZED','PARTIAL') FOR UPDATE",
                [hash('sha256','UC013|ENTITY|'.$root,true),$actor]);
            self::need(count($rows)===1);
            $id=$rows[0]['case_id'];$ctx=$this->context($actor,['case_id'=>$id,'version'=>(int)$rows[0]['version']]);
            self::need(is_array($ctx['fiscal'])&&is_array($ctx['decision']));
            $this->assertFiscalRelation($ctx,$ctx['fiscal']['uuid']);
            $account=$ctx['account'];$c=$ctx['case'];
            self::need(!isset($account['entity_transfer']));
            $due=(int)$c['authorized_cents']-(int)$c['confirmed_cents'];
            self::need($due>0&&(int)$c['reserved_cents']===$due&&$ctx['proof']['invoice_uuid']===$root);
            $nif=strtoupper(trim($account['document']['payload']['billing']['nif']));
            $slices=[];$cash=0;$comp=0;
            usort($rootParts,static fn($x,$y)=>RefundRegistrationSourceResolver::applicationIdentity($x)<=>RefundRegistrationSourceResolver::applicationIdentity($y));
            foreach($rootParts as $part){
                self::need($part['source_enrollment_id']===$account['enrollment_id']&&$part['owner_type']==='ENTITY'
                    &&$part['owner_ref']==='NIF:'.$nif);
                IndependentInvoiceRefundLedger::assertOwnerRight($part,$evidence['beneficiary']);
                $app=null;$amount=RefundRegistrationSourceResolver::cents($part['amount']);
                if(isset($part['credit_ownership_bindings'])){
                    $app=IndependentInvoiceRefundLedger::select($account['applications'],$account['indirect_returns'],$part,$evidence);
                    self::need(!isset($used[$app['payment']]));$used[$app['payment']]=true;
                    IndependentInvoiceRefundLedger::assertBacking($this->db,$app,$part);$comp+=$amount;
                }else{
                    $origins=$part['origin_payment_uuids'];sort($origins,SORT_STRING);
                    self::need($cash===0&&$origins===self::charges($account));$cash+=$amount;
                }
                $slices[]=['case'=>$id,'application'=>$app,'cents'=>$amount,'part'=>$part];
            }
            $total=$cash+$comp;
            self::need($total>0&&$total<=$due&&$cash<=$account['available_cents']&&$comp<=$account['compensated_cents']);
            $items[$id]=['case'=>$c,'context'=>$ctx,'root'=>$root,'cents'=>$total,'cash'=>$cash,'comp'=>$comp,'remaining'=>$due-$total,'slices'=>$slices];
        }
        ksort($items,SORT_STRING);return $items;
    }

    public function completeBatch(array $items,array $records,string $actor,string $name,array $observations=[]):array
    {
        $proof=[];
        foreach($items as $id=>$item){
            $ctx=$item['context'];$account=$ctx['account'];$c=$ctx['case'];
            $after=UsocEntityRefundOwner::lockedAccount($this->db,$account['enrollment_id'],$item['root']);
            self::need($after['paid_cents']===$account['paid_cents']-$item['cents']
                &&$after['available_cents']===$account['available_cents']-$item['cash']
                &&$after['compensated_cents']===$account['compensated_cents']-$item['comp']);
            $returns=array_values(array_filter($records,static fn($r)=>$r['case']===$id));
            self::need(count($returns)===count($item['slices'])&&array_sum(array_column($returns,'cents'))===$item['cents']);
            $e=['uuid_payment'=>$returns[0]['payment'],'evidence_id'=>$returns[0]['evidence_id'],'digest'=>$returns[0]['digest'],
                'cents'=>$item['cents'],'returns'=>$returns];
            $display=$ctx['display'];$remaining=$item['remaining'];$display['entity_stage']=$remaining===0?'SETTLED':'RESOLVED';
            $this->append($ctx,$actor,$name,'usoc_entity_return','Retorn extern acreditat conjunt'.PendingRefundCases::observationSuffix($observations[$id]??''),$e,$display,
                $remaining===0?'COMPLETED':'PARTIAL',(int)$c['authorized_cents'],(int)$c['confirmed_cents']+$item['cents'],$remaining);
            $proof[$id]=['version'=>(int)$c['version']+1,'action'=>'usoc_entity_return','event'=>['schema'=>'FAC044_USOC_ENTITY_TERMINAL_V1']+$e];
        }
        return $proof;
    }

    private function append(array $ctx,string $actor,string $name,string $action,string $reason,array $payload,array $display,
        ?string $state=null,?int $authorized=null,?int $confirmed=null,?int $reserved=null):void
    {
        $c=$ctx['case'];
        \Prisma\Sif\Domain\PendingRefundCasePolicy::project($state??$c['state'],(int)$c['requested_cents'],
            $authorized??(int)$c['authorized_cents'],$confirmed??(int)$c['confirmed_cents'],$reserved??(int)$c['reserved_cents']);
        $v=(int)$c['version']+1;$id=$c['case_id'];
        $q=$this->db->prepare('UPDATE pending_refund_case SET version=?,state=?,authorized_cents=?,confirmed_cents=?,reserved_cents=?,display_json=? WHERE case_id=? AND version=?');
        $q->execute([$v,$state??$c['state'],$authorized??$c['authorized_cents'],$confirmed??$c['confirmed_cents'],$reserved??$c['reserved_cents'],
            json_encode($display,JSON_THROW_ON_ERROR),$id,$c['version']]);self::need($q->rowCount()===1);
        $q=$this->db->prepare('INSERT INTO pending_refund_event(case_id,version,actor_id,actor_name,action_name,reason,allocation_json) VALUES(?,?,?,?,?,?,?)');
        $q->execute([$id,$v,$actor,$name,$action,$reason,json_encode(['schema'=>'FAC044_USOC_ENTITY_TERMINAL_V1']+$payload,JSON_THROW_ON_ERROR)]);
        self::need($q->rowCount()===1);
    }
}
