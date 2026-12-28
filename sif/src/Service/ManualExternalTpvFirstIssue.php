<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\PrivatePaymentRecoveryAccess;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository;
use Prisma\Sif\Repository\SharedReceiptFundCoverageRepository;

/** First F1 for an externally verified card capture. No checkout or signed
 * callback is synthesized; use the original commercial and fiscal owners. */
final class ManualExternalTpvFirstIssue
{
    private static ?self $active=null;
    private function __construct(private PDO $db,private PDO $history,private array $config,private array $actor,private array $request){}
    private static function need(bool $ok):void{if(!$ok)throw SifException::conflict('External first fiscal issue requires original compatible coverage');}
    private static function hash(array $v):string{return (new PayloadIdempotencyValidator())->calculateHash($v);}
    public function order():string{return $this->request['ds_order'];}
    public function actorId():string{return $this->actor['actor_id'];}
    public function identity():array{return ['kind'=>$this->request['kind'],'anchor'=>$this->request['anchor'],'idpag'=>$this->request['idpag'],'request_sha256'=>self::hash($this->request)];}
    public function enabled():bool
    {
        if(ManualExternalTpvCrossFamilyReceipt::requested($this->request)){
            $roles=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($this->actor['roles']??[]));
            foreach($this->request['billing']['families'] as $family){
                if(!in_array($family['kind'],['USOC_STUDENT','USOC_ENTITY','REGAL'],true))continue;
                $allowed=$family['kind']==='REGAL'?($this->config['invoice_issue']['write_roles']??[]):($this->config['usoc']['manage_roles']??[]);
                if(!ManualLinkedRuntime::devWriteEnabled('SPECIALIST',$this->config)||!array_intersect($roles,array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)$allowed)))return false;
            }
        }
        return getenv('SIF_ENV')==='development'&&ManualLinkedRuntime::fenceEnabled()
            &&ManualLinkedRuntime::devWriteEnabled('HISTORICAL_RECEIPT',$this->config)
            &&ManualLinkedRuntime::devWriteEnabled('HISTORICAL_FISCAL',$this->config)
            &&SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled()
            &&($this->shared()?ManualWorkspaceSharedFiscalCommand::enabled($this->config):ManualLinkedRuntime::devWriteEnabled('SPECIALIST',$this->config));
    }
    private function shared():bool{return in_array($this->request['kind'],['PACK','GRUP'],true);}
    public function multifiscal():bool{return ManualExternalTpvMultifiscalReceipt::requested($this->request)||ManualExternalTpvCrossFamilyReceipt::requested($this->request);}
    public function delivery():string{return $this->request['delivery'];}
    public function assertUnclaimed(PDO $db):void
    {
        self::need($this->db===$db&&$db->inTransaction());
        ManualExternalTpvReceipt::assertOriginalUnclaimed($db,$this->history,$this->request);
    }
    public function assertMultifiscalInvoice(PDO $db,array $payload):void
    {
        $this->assertOwner($db);
        $p=$this->request;
        self::need($this->multifiscal()&&(ManualExternalTpvCrossFamilyReceipt::requested($p)?ManualExternalTpvCrossFamilyReceipt::allowsInvoice($db,$p,$payload):
            ($payload['uuid_operation']===$p['billing']['uuid_operation']&&$payload['source_type']===$p['kind']))&&$payload['source_channel']==='INTRANET'
            &&$payload['type']==='F1'&&!isset($payload['payment'])
            &&str_starts_with($payload['idempotency_key'],'INTRANET|EXTERNAL_MULTIFISCAL|'));
    }

    public static function validate(array $p):void
    {
        $keys=['kind','anchor','idpag','billing','delivery','ds_order','recipient_nif','operation_reference','amount','movement_date','merchant_code','terminal','bank_reference','bank_hash','commercial_hash','verified_at','bank_settled','commercial_confirmed','payer_type','payer_hash','split'];
        self::need(count($p)===count($keys)&&array_diff(array_keys($p),$keys)===[]
            &&in_array($p['kind'],['PACK','GRUP','REGAL','USOC_STUDENT','USOC_ENTITY'],true)&&is_int($p['anchor'])&&$p['anchor']>0
            &&is_int($p['idpag'])&&($p['kind']==='REGAL'?$p['idpag']===0:$p['idpag']>0)&&is_array($p['billing'])
            &&in_array($p['delivery'],['GESTIO','CONTACT'],true));
        // The evidence reference identifies the canonical commercial family,
        // not an invoice UUID which does not yet exist.
        if(!ManualExternalTpvCrossFamilyReceipt::requested($p))self::need($p['operation_reference']===$p['kind'].':'.(in_array($p['kind'],['PACK','GRUP'],true)?$p['idpag']:$p['anchor']));
        $proof=array_diff_key($p,array_flip(['kind','anchor','idpag','billing','delivery']))+['invoice_uuid'=>'00000000-0000-0000-0000-000000000000'];
        ManualExternalTpvInvoiceReceipt::validate($proof);
        if(!in_array($p['kind'],['PACK','GRUP'],true))self::need($p['split']===[]);
        foreach($p['split'] as $k=>$v)self::need(preg_match(ManualExternalTpvCrossFamilyReceipt::requested($p)?'/^[MGU]:[1-9][0-9]{0,9}$/D':'/^M:[1-9][0-9]{0,9}$/D',$k)===1);
        ManualExternalTpvMultifiscalReceipt::validate($p);
        ManualExternalTpvCrossFamilyReceipt::validate($p);
    }
    public function invoiceProof(string $invoice):array
    {return array_diff_key($this->request,array_flip(['kind','anchor','idpag','billing','delivery']))+['invoice_uuid'=>$invoice];}
    public function assertOwner(PDO $db):void
    {
        self::need(self::$active===$this&&$db===$this->db&&$db->inTransaction()&&$this->enabled());
        ManualExternalTpvReceipt::assertOriginalUnclaimed($db,$this->history,$this->request);
    }
    /** A partial external receipt must carry an independently verified
     * per-member split; do not silently apply the native order if it differs. */
    public static function exactSplit(array $shares,array $declared,string $amount,string $contract):array
    {
        $expected=[];
        foreach($shares as $share){
            $id=$share['enrollment_id']??null;$n=ManualLinkedSettlementPolicy::cents($share['net']??null);
            self::need(is_int($id)&&$id>0&&$n>0&&!isset($expected['M:'.$id]));
            $expected['M:'.$id]=$n;
        }
        ksort($expected,SORT_STRING);ksort($declared,SORT_STRING);
        self::need($expected!==[]&&array_sum($expected)===ManualLinkedSettlementPolicy::cents($amount)
            &&($declared===$expected||($declared===[]&&$amount===$contract)));
        return $expected;
    }
    private function draft(PDO $web,PDO $intra,?array $ids=null):array
    {
        $p=$this->request;
        $draft=(new ManualWorkspaceSharedFiscalDraft())->prepare($this->db,$web,$intra,$this->config,$this->actor,$p['anchor'],['mode'=>'NONE'],$p['billing'],$ids,null,$p['amount']);
        $scope=$draft['fiscal_scope'];$payload=$draft['payload'];
        self::need($scope['kind']===$p['kind']&&$scope['idpag']===$p['idpag']&&$scope['paid']==='0.00'
            &&$draft['recipient_identity']===$draft['original_identity']&&($draft['preview']['recipient_compatible']??null)===true
            &&$payload['billing']['nif']===$p['recipient_nif']&&$payload['totals']['total']===$p['amount']);
        $expected=self::exactSplit($draft['shares'],$p['split'],$p['amount'],$scope['net']);
        // A single F1 may not combine incompatible operation-date evidence.
        $day=InvoiceOperationDate::fromVerifiedManualAdvance($p['movement_date']);$timings=[];
        foreach($draft['snapshot']['items'] as $item)if(isset($expected['M:'.(int)$item['inscription']['ID']])){
            $start=InvoiceOperationDate::fromVerifiedManualAdvance($item['course']['DATAI']);
            $timings[Uc023ManualCommercialSnapshotProducer::classification($start,$day)]=true;
        }
        self::need(count($timings)===1);
        if(isset($timings['ADVANCE']))$payload['operation_date']=$day;
        $mail=ManualWorkspaceInvoiceMail::draftPreviews($payload['billing'],$payload['lines'],$payload['totals']['total'],'Factura',ManualWorkspaceInvoiceMail::EXTERNAL_TPV_TEMPLATE);
        self::need(isset($mail[$p['delivery']]));
        $draft['mail_to']=$mail[$p['delivery']]['to'];
        $draft['mail_preview']=$mail[$p['delivery']];
        $draft['payload']=$payload;$draft['expected_split']=$expected;
        return $draft;
    }
    public static function register(PDO $db,PDO $web,PDO $intra,PDO $history,array $config,array $actor,array $p,bool $apply,?string $fingerprint=null):array
    {
        PrivatePaymentRecoveryAccess::assertAllowed($actor);
        return self::registerOwned($db,$web,$intra,$history,$config,$actor,$p,$apply,$fingerprint,false);
    }
    /** The signed analyzer report uses the ordinary dual workspace ACL,
     * but not the private panel's arbitrary technical proof entry. */
    public static function registerReport(PDO $db,PDO $web,PDO $intra,PDO $history,array $config,array $actor,array $p,bool $apply,?string $fingerprint=null):array
    {
        ManualExternalTpvWorkspace::authorizeReport($db,$config,$actor);
        self::need(($p['billing']['mode']??null)!=='MULTIFISCAL'&&($p['billing']['mode']??null)!=='CROSS_FAMILY');
        return self::registerOwned($db,$web,$intra,$history,$config,$actor,$p,$apply,$fingerprint,true);
    }
    private static function registerOwned(PDO $db,PDO $web,PDO $intra,PDO $history,array $config,array $actor,array $p,bool $apply,?string $fingerprint,bool $report):array
    {
        TransitionalBusinessRuntime::assertDatabase($db,'sif');TransitionalBusinessRuntime::assertDatabase($web,'web');
        self::validate($p);
        $roles=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($actor['roles']??[]));
        $allowed=array_map(static fn($v)=>strtoupper(trim((string)$v)),(array)($config['payments']['reconcile_roles']??[]));
        if(!array_intersect($roles,array_filter($allowed)))throw SifException::forbidden('External first receipt requires reconciliation role');
        $owner=new self($db,$history,$config,$actor,$p);
        if($db->inTransaction()||$web->inTransaction()||getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled()||strlen($owner->actorId())>80)
            throw SifException::unavailable('External first receipt unavailable');
        if($apply&&!$owner->enabled())throw SifException::unavailable('External first receipt remains disabled');
        if($apply)\Prisma\Sif\Database\TransitionalWebGrantBoundary::assertSession($web,'web','redsys_projection');
        $run=static fn()=>self::runOwned($db,$web,$intra,$history,$config,$actor,$p,$apply,$fingerprint,$owner);
        return !$apply?$run():($report?ManualLinkedRuntime::reportFirstIssue($config,$db,$actor,$owner->shared()?'SHARED_FISCAL':'SPECIALIST',$run):ManualLinkedRuntime::privateFirstIssue($config,$db,$actor,$owner->shared()?'SHARED_FISCAL':'SPECIALIST',$run));
    }
    private static function runOwned(PDO $db,PDO $web,PDO $intra,PDO $history,array $config,array $actor,array $p,bool $apply,?string $fingerprint,self $owner):array
    {
        $alias=ManualExternalTpvReceipt::acquireAliasLock($db,$owner->order());
        try{$lock=RedsysOrderCriticalSection::acquire($db,$owner->order());try{
            if(($old=ManualExternalTpvInvoiceReceipt::resumeFirst($db,$web,$config,$owner,$apply))!==null)return $old;
            if(!$owner->shared())return $owner->specialist($web,$apply,$fingerprint);
            if($owner->multifiscal()){
                self::need(self::$active===null);
                if($apply)self::$active=$owner;
                try{$multi=ManualExternalTpvCrossFamilyReceipt::requested($p)?ManualExternalTpvCrossFamilyReceipt::run($db,$web,$config,$actor,$p,$owner,$apply,$fingerprint):ManualExternalTpvMultifiscalReceipt::run($db,$web,$config,$actor,$p,$owner,$apply,$fingerprint);}
                finally{self::$active=null;}
                if(!$apply)return $multi;
                $after=ManualExternalTpvInvoiceReceipt::resumeFirst($db,$web,$config,$owner,true);
                self::need($after!==null&&($after['uuid_payment']??null)===$multi['uuid_payment']);
                return $after;
            }

            $initial=$owner->draft($web,$intra);
            $scope=$initial['fiscal_scope'];$ids=$scope['member_ids'];
            $result=CourseCancellationIngressFence::withIdpag($db,$web,$scope['idpag'],function()use($db,$web,$intra,$history,$config,$actor,$p,$owner,$apply,$fingerprint,$initial,$ids):array{
                return (new TransactionRunner($db))->run(function(PDO $tx)use($web,$intra,$history,$config,$actor,$p,$owner,$apply,$fingerprint,$initial,$ids):array{
                    SensitiveDiscountPaymentFence::lockAndAssertIds($tx,$ids);
                    (new TransitionalEnrollmentPaymentProjection())->assertNoPending($tx,$ids);
                    foreach($ids as $member){
                        TransitionalProjectionIngress::assertNoForeignOwner($tx,$member);
                        Uc023ManualCommercialSnapshotProducer::assertNoIntent($tx,$member,$p['idpag'],true);
                    }
                    ManualExternalTpvReceipt::assertOriginalUnclaimed($tx,$history,$p);
                    $d=$owner->draft($web,$intra,$ids);
                    $hash=self::hash([$p,$d['preview']['fingerprint'],$d['payload'],$d['expected_split'],ManualWorkspaceInvoiceMail::EXTERNAL_TPV_TEMPLATE]);
                    self::need($d['preview']['fingerprint']===$initial['preview']['fingerprint']&&$d['payload']===$initial['payload']);
                    if(!$apply)return ['status'=>'ELIGIBLE','execution_available'=>$owner->enabled(),'fingerprint'=>$hash,
                        'kind'=>$p['kind'],'total'=>$d['payload']['totals']['total'],'members'=>$d['expected_split'],'billing'=>$d['payload']['billing'],'lines'=>$d['payload']['lines'],'mail_to'=>$d['mail_to'],'mail_preview'=>$d['mail_preview']];
                    self::need(is_string($fingerprint)&&hash_equals($hash,$fingerprint)&&self::$active===null);
                    self::$active=$owner;
                    try{return $owner->issueShared($tx,$web,$config,$actor,$d);}
                    finally{self::$active=null;}
                });
            },$initial['snapshot']['items']);
            if(!$apply)return $result;
            $after=ManualExternalTpvInvoiceReceipt::resumeFirst($db,$web,$config,$owner,true);
            self::need($after!==null&&($after['uuid_payment']??null)===$result['uuid_payment']);
            return $after;
        }finally{RedsysOrderCriticalSection::release($db,$lock);}}finally{RedsysOrderCriticalSection::release($db,$alias);}
    }
    /** The specialist quote and terminal are the existing original owners.
     * The private context is never accepted from an HTTP JSON invoice payload. */
    private function specialist(PDO $web,bool $apply,?string $fingerprint):array
    {
        $p=$this->request;
        (new TransactionRunner($this->db))->run(fn(PDO $tx)=>ManualExternalTpvReceipt::assertOriginalUnclaimed($tx,$this->history,$p));
        $command=new ManualWorkspaceSpecialistCommand();
        $r=['kind'=>$p['kind']==='REGAL'?'REGAL':'USOC','id'=>$p['anchor'],'operation'=>'ISSUE','billing'=>$p['billing'],'collection'=>['mode'=>'NONE']];
        $preview=$command->preview($this->db,$web,$this->config,$this->actor,$r,$this);
        self::need($preview['billing']['nif']===$p['recipient_nif']&&$preview['collection_amount']===$p['amount']&&ManualLinkedSettlementPolicy::cents($p['amount'])<=ManualLinkedSettlementPolicy::cents($preview['total']));
        $hash=self::hash([$p,$preview['fingerprint']]);$available=$this->enabled()&&$preview['execution_available'];
        if(!$apply)return ['status'=>'ELIGIBLE','execution_available'=>$available,'fingerprint'=>$hash,
            'kind'=>$p['kind'],'total'=>$preview['total'],'billing'=>$preview['billing'],'lines'=>$preview['lines'],'members'=>[],
            'mail_to'=>$preview['mail_previews'][$p['delivery']]['to']??null,'mail_preview'=>$preview['mail_previews'][$p['delivery']]??null];
        self::need($available&&is_string($fingerprint)&&hash_equals($hash,$fingerprint)&&self::$active===null);
        $draft=$preview['mail_previews'][$p['delivery']]??null;self::need(is_array($draft)&&is_string($draft['fingerprint']??null));
        $r+=['command_id'=>(new UuidGenerator())->generate(),'confirmed'=>true,'fingerprint'=>$preview['fingerprint'],
            'delivery'=>['destination'=>$p['delivery'],'fingerprint'=>$draft['fingerprint']]];
        self::$active=$this;
        try{$command->execute($this->db,$web,$this->config,$this->actor,$r,$this);}
        finally{self::$active=null;}
        $result=ManualExternalTpvInvoiceReceipt::resumeFirst($this->db,$web,$this->config,$this,true);
        self::need($result!==null);return $result;
    }
    public function specialistScope(string $kind,int $id,bool $student,?int $idpag):void
    {
        self::need($id===$this->request['anchor']&&($kind==='REGAL'?'REGAL':($student?'USOC_STUDENT':'USOC_ENTITY'))===$this->request['kind']
            &&($kind==='REGAL'||$idpag===$this->request['idpag']));
    }
    public function amount():string{return $this->request['amount'];}
    public function paymentInput():array
    {
        return ['amount'=>$this->amount(),'movement_date'=>$this->request['movement_date'],'method'=>'REDSYS',
            'reference'=>$this->request['bank_reference']];
    }
    public function paymentBlock(?int $idpag):array
    {
        return ['idempotency_key'=>ManualExternalTpvInvoiceReceipt::PREFIX.ManualIndependentHistoricalAuthorization::orderKey($this->order()),
            'method'=>'REDSYS','source_channel'=>'RECONCILIATION','amount'=>$this->amount(),'movement_date'=>$this->request['movement_date'],
            'ds_order'=>$this->order(),'provider_ref'=>$this->order(),'reference'=>$this->request['bank_reference'],
            'idpag'=>$idpag,'allocation_type'=>'INVOICE_PAYMENT'];
    }
    public function invoiceKey(string $prefix):string{return $prefix.hash('sha256',$this->request['operation_reference'].'|'.$this->order());}
    public static function ownsInitialIssue(array $payload):bool
    {
        return self::$active!==null&&!self::$active->shared()&&($payload['payment']['idempotency_key']??null)===self::$active->paymentBlock(null)['idempotency_key'];
    }
    public static function initialPayment(PDO $db,array $invoicePayload,array $payment,string $invoice,PaymentRepository $repo):array
    {
        $o=self::$active;self::need($o!==null&&self::ownsInitialIssue($invoicePayload));$o->assertOwner($db);
        $kind=$o->request['kind'];self::need(in_array($kind,['REGAL','USOC_STUDENT'],true));
        $p=$o->request;$id=$p['anchor'];$idpag=$kind==='REGAL'?null:$p['idpag'];
        $rel=$invoicePayload['relations'][0]??[];
        self::need($invoicePayload['billing']['nif']===$p['recipient_nif']&&(int)($rel['source_id']??0)===$id
            &&($rel['source_type']??null)===($kind==='REGAL'?'REGAL':'INSCRIPCIO')
            &&($payment['idpag']??null)===$idpag&&($payment['amount']??null)===$p['amount']);
        $plan=$o->simplePlan($invoice,$invoicePayload['uuid_operation'],$idpag,$kind==='REGAL'?GiftInvoiceLinkScope::KIND:'USOC_STUDENT');
        if($kind==='USOC_STUDENT')$plan['scope']['student_cap']=$invoicePayload['usoc']['student_amount'];
        return ManualExternalTpvInvoiceReceipt::firstReceipt($db,$o,$invoice,$plan,static function(array $canonical)use($payment,$repo,$db):array{
            foreach($canonical as $k=>$v)self::need(($payment[$k]??null)===$v);
            return $repo->createPayment($db,$payment)+['idempotency_reused'=>false];
        });
    }
    private function simplePlan(string $invoice,string $operation,?int $idpag,string $kind):array
    {
        $p=$this->request;$scope=['kind'=>$kind,'uuid_factura'=>$invoice,'uuid_operation'=>$operation,'members'=>$kind===GiftInvoiceLinkScope::KIND?[]:[['id_insc'=>$p['anchor'],'idpag'=>$p['idpag']]]];
        if($kind===GiftInvoiceLinkScope::KIND)$scope['gift_id']=$p['anchor'];
        return ['scope'=>$scope,'allocations'=>[['uuid_factura'=>$invoice,'amount'=>$p['amount'],'allocation_type'=>'INVOICE_PAYMENT']],
            'idpag'=>$idpag,'native'=>null,'targets'=>null,'payer'=>['type'=>$p['payer_type'],'ref'=>'DOC-SHA256:'.$p['payer_hash']]];
    }
    public function entityPayment(PDO $db,string $invoice,array $case):array
    {
        $this->assertOwner($db);$p=$this->request;
        self::need($p['kind']==='USOC_ENTITY'&&(int)$case['ID_INSC']===$p['anchor']&&(int)$case['IDPAG']===$p['idpag']&&$case['UUID_ENTITY_INVOICE']===$invoice);
        $op=InvoicePaymentLinkService::one($db,"SELECT UUID_OPERATION FROM commercial_operation WHERE UUID_FACTURA=? AND SOURCE_TYPE='USOC_ENTITAT' FOR UPDATE",[$invoice]);
        self::need($op!==null&&ManualLinkedSettlementPolicy::cents($p['amount'])<=ManualLinkedSettlementPolicy::cents($case['ENTITY_AMOUNT']));
        $plan=$this->simplePlan($invoice,$op['UUID_OPERATION'],null,UsocEntityInvoiceLinkScope::KIND);$plan['scope']['case_uuid']=$case['UUID_CASE'];
        $r=ManualExternalTpvInvoiceReceipt::firstReceipt($db,$this,$invoice,$plan,static function(array $payment)use($db):array{
            return (new PaymentService(new TransactionRunner($db),new PaymentPayloadValidator(),new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator())))->registerPaymentInTransaction($db,$payment);
        });
        $state=(new UsocCaseReconciler(new \Prisma\Sif\Repository\UsocFinancingCaseRepository(new UuidGenerator())))->reconcile($db,$p['anchor'],$p['idpag']);
        self::need($state['UUID_CASE']===$case['UUID_CASE']&&in_array($state['STATUS'],['ENTITY_PARTIAL','FINANCING_RECONCILED'],true));
        return $r;
    }
    public static function activeGift(PDO $db,string $invoice,string $order):bool
    {
        $owner=self::$active;if($owner===null||$owner->db!==$db||$owner->order()!==$order||$owner->request['kind']!=='REGAL'||!$db->inTransaction())return false;
        $r=InvoicePaymentLinkService::one($db,'SELECT UUID_PAYMENT FROM manual_external_tpv_invoice_receipt WHERE DS_ORDER=? AND UUID_FACTURA=? FOR UPDATE',[$order,$invoice]);
        if(!$r||!is_string($r['UUID_PAYMENT']))return false;
        $d=ManualExternalTpvInvoiceReceipt::verified($db,$r['UUID_PAYMENT']);
        return is_array($d['plan']['first_issue']??null)&&hash_equals(self::hash($d['plan']['first_issue']),self::hash($owner->identity()));
    }

    /** Diagnostic only: a conflicting historical assignment must not be
     * overwritten or split into invented bank charges. Return the original
     * fiscal partitions and the exact missing/excess amount for reconciliation. */
    public static function reviewPartition(string $amount,array $rows,bool $verifiedMultifiscal=false):array
    {
        $gross=ManualLinkedSettlementPolicy::cents($amount);self::need($gross>0);
        $sum=0;$seen=[];$partitions=[];$reason=[];
        foreach($rows as $row){
            $invoice=$row['invoice']??null;$recipient=$row['recipient']??null;
            $n=ManualLinkedSettlementPolicy::cents($row['amount']??null);
            self::need(is_string($invoice)&&$invoice!==''&&is_string($recipient)&&$recipient!==''&&$n>0);
            if(isset($seen[$invoice]))$reason['DUPLICATE_FISCAL_ASSIGNMENT']=true;
            $seen[$invoice]=true;$sum+=$n;$partitions[$recipient]=($partitions[$recipient]??0)+$n;
            if(($row['compatible']??null)!==true)$reason['INCOMPATIBLE_FISCAL_ASSIGNMENT']=true;
        }
        if(count($partitions)>1&&!$verifiedMultifiscal)$reason['MULTIPLE_FISCAL_RECIPIENTS']=true;
        if($sum>$gross)$reason['ASSIGNED_OVER_RECEIPT']=true;
        if($sum<$gross)$reason['UNASSIGNED_RECEIPT_BALANCE']=true;
        ksort($partitions,SORT_STRING);
        return ['status'=>$reason===[]?($verifiedMultifiscal?'MULTIFISCAL_ASSIGNMENTS_VERIFIED':'ORIGINAL_ASSIGNMENTS_COMPLETE'):'REVIEW_REQUIRED','assigned'=>ManualLinkedSettlementPolicy::money($sum),
            'remaining'=>ManualLinkedSettlementPolicy::money(max(0,$gross-$sum)),
            'excess'=>ManualLinkedSettlementPolicy::money(max(0,$sum-$gross)),
            'partitions'=>array_map([ManualLinkedSettlementPolicy::class,'money'],$partitions),'reasons'=>array_keys($reason)];
    }
    public static function reviewExisting(PDO $db,array $config,array $actor,string $order):array
    {
        PrivatePaymentRecoveryAccess::assertAllowed($actor);
        TransitionalBusinessRuntime::assertDatabase($db,'sif');
        ManualLinkedCollectionCommand::authorize($db,$config,$actor,false);
        self::need(preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$order)===1);
        $alias=ManualExternalTpvReceipt::acquireAliasLock($db,$order);
        try{return (new TransactionRunner($db))->run(static function(PDO $tx)use($order):array{
            $aliases=ManualIndependentHistoricalAuthorization::aliases($order);
            $args=ctype_digit($order)?$aliases:[strtoupper($order)];
            $condition=ctype_digit($order)?'DS_ORDER IN ('.implode(',',array_fill(0,count($args),'?')).')':'UPPER(DS_ORDER)=?';
            $rows=InvoicePaymentLinkService::rows($tx,"SELECT UUID_PAYMENT,DS_ORDER,IMPORT,ESTAT,METODE,TIPUS_MOVIMENT,IDEMPOTENCY_KEY FROM payment_transaction WHERE ($condition) LIMIT 2 FOR UPDATE",$args);
            self::need(count($rows)===1&&$rows[0]['ESTAT']==='CONFIRMED'&&$rows[0]['METODE']==='REDSYS'&&$rows[0]['TIPUS_MOVIMENT']==='CHARGE');
            $p=$rows[0];$alloc=InvoicePaymentLinkService::rows($tx,"SELECT a.UUID_FACTURA,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,f.BILLING_NIF_CIF,f.TIPUS_FACTURA,f.ESTAT_FACTURA FROM payment_allocation a JOIN factura f ON f.UUID_FACTURA=a.UUID_FACTURA WHERE a.UUID_PAYMENT=? ORDER BY a.UUID_FACTURA LIMIT 501 FOR UPDATE",[$p['UUID_PAYMENT']]);
            self::need(count($alloc)<=500);
            $parts=[];
            foreach($alloc as $a){
                try{
                    $doc=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($tx,$a['UUID_FACTURA']);
                    $billing=$doc['payload']['billing'];
                    $identity=FiscalRecipientIdentificationBoundary::toAeatIdentifier($billing);
                    $recipient=json_encode($identity,JSON_THROW_ON_ERROR);
                    $compatible=$a['BILLING_NIF_CIF']===($billing['nif']??null)&&$a['TIPUS_FACTURA']==='F1'&&$a['ESTAT_FACTURA']==='ISSUED'
                        &&in_array($a['TIPUS_ASSIGNACIO'],['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true);
                }catch(SifException $e){
                    if(!in_array($e->getCode(),[404,409,422],true))throw $e;
                    $recipient='Identitat fiscal no acreditada';$compatible=false;
                }
                $parts[]=['invoice'=>$a['UUID_FACTURA'],'recipient'=>$recipient,'amount'=>$a['IMPORT_ASSIGNAT'],'compatible'=>$compatible];
            }
            $verifiedMulti=false;$custodyMismatch=false;
            if(str_starts_with($p['IDEMPOTENCY_KEY'],ManualExternalTpvInvoiceReceipt::PREFIX)){
                try{
                    $record=ManualExternalTpvInvoiceReceipt::verified($tx,$p['UUID_PAYMENT']);
                    $verifiedMulti=isset($record['plan']['multifiscal_recipients']);
                }catch(SifException $e){
                    if(!in_array($e->getCode(),[404,409,422],true))throw $e;
                    $custodyMismatch=true;
                }
            }
            $review=self::reviewPartition($p['IMPORT'],$parts,$verifiedMulti);
            if($custodyMismatch){$review['status']='REVIEW_REQUIRED';$review['reasons'][]='CUSTODY_PROOF_MISMATCH';}
            $resolution=match(true){
                $custodyMismatch,
                in_array('INCOMPATIBLE_FISCAL_ASSIGNMENT',$review['reasons'],true),
                in_array('DUPLICATE_FISCAL_ASSIGNMENT',$review['reasons'],true),
                in_array('ASSIGNED_OVER_RECEIPT',$review['reasons'],true)=>'RECTIFICATION_OR_ECONOMIC_CORRECTION_REQUIRED',
                in_array('UNASSIGNED_RECEIPT_BALANCE',$review['reasons'],true)=>'ORIGINAL_FUNDS_ATTRIBUTION_REQUIRED',
                in_array('MULTIPLE_FISCAL_RECIPIENTS',$review['reasons'],true)=>'ORIGINAL_MULTIFISCAL_PROOF_REQUIRED',
                default=>'NO_ACTION'
            };
            return $review+['resolution'=>$resolution,'uuid_payment'=>$p['UUID_PAYMENT'],'order'=>$p['DS_ORDER'],'amount'=>$p['IMPORT'],'allocations'=>$parts];

        });}finally{RedsysOrderCriticalSection::release($db,$alias);}
    }

    private function issueShared(PDO $tx,PDO $web,array $config,array $actor,array $d):array
    {
        $this->assertOwner($tx);$p=$this->request;$scope=$d['fiscal_scope'];$net=$scope['net'];
        $uuids=new UuidGenerator();$snapshot=$d['fiscal_snapshot'];$native=$d['source_payload'];
        if($d['frozen']!==null)$op=$d['frozen']['fiscal']['uuid_operation'];
        elseif($scope['kind']==='PACK'){
            $snapshot['billing']=$native['billing'];
            $op=(new PackPaymentCommercialStager($uuids))->stage($tx,$snapshot,$scope['idpag'],$net,$actor['actor_id'])['uuid_operation'];
        }else{
            $native['created_by']=$actor['actor_id'];
            $op=(new GroupInvoiceCommercialStager($uuids))->stageAndEnrich($tx,$snapshot,$native,$scope['idpag'],true,'INTRANET')['uuid_operation'];
        }
        $locked=(new SharedInstallmentCommercialCoverageRepository())->lockForNewInvoice($tx,$op,$scope['idpag']);
        self::need($locked['recipient_identity']===$d['recipient_identity']&&$locked['fiscal']['issued_coverage']===[]&&$locked['fiscal']['paid_before']==='0.00');
        $payload=$d['payload'];$payload['idempotency_key']='INTRANET|SHARED_WORKSPACE|EXTERNAL_TPV|'.ManualIndependentHistoricalAuthorization::orderKey($p['ds_order']);
        $payload['uuid_operation']=$op;$payload['actor_type']='HUMAN';$payload['created_by']=$actor['actor_id'];
        $payload['actor_role']=(new InternalInvoiceBeforePaymentScopeResolver((array)($config['invoice_before_payment']['write_roles']??[])))->resolve($actor)['invoice_before_payment_write_role'];
        $paymentRepo=new PaymentRepository($uuids,new PaymentStatusCalculator());$pv=new PaymentPayloadValidator();
        $issuer=new InvoiceService(new TransactionRunner($tx),new InvoicePayloadValidator(),new FiscalSequenceRepository(),new InvoiceRepository($uuids,new HashCalculator()),$pv,$paymentRepo);
        $settle=function(PDO $db,array $invoice)use($op,$scope,$d,$p,$locked,$paymentRepo,$pv):array{
            $f=$invoice['uuid_factura'];$amount=$p['amount'];
            $coverage=(new SharedReceiptFundCoverageRepository())->lockForSettlement($db,$op,[['uuid_factura'=>$f,'amount'=>$amount]],[$f=>'0.00'])['rows'];
            $payer=['type'=>$p['payer_type'],'ref'=>'DOC-SHA256:'.$p['payer_hash']];
            $coord=new SharedReceiptDistributionCoordinator();
            $members=array_map(static fn($id)=>['id_insc'=>$id,'recipient_key'=>$locked['recipient_key']],$scope['member_ids']);
            $route=$coord->route($scope['kind'],$scope['idpag'],$p['ds_order'],$scope['net'],'0.00',$amount,$members,[]);
            self::need($route['new_invoice_amount']===$amount&&$route['invoice_allocations']===[]);
            $parts=[];$actual=[];
            foreach($coverage as $row){
                self::need($row['uuid_factura']===$f&&$row['paid_before']==='0.00');
                $key='M:'.$row['id_insc'];self::need(!isset($actual[$key]));
                $actual[$key]=ManualLinkedSettlementPolicy::cents($row['total']);
                $parts[]=['uuid_factura'=>$f,'invoice_line_id'=>$row['invoice_line_id'],'id_insc'=>$row['id_insc'],'amount'=>$row['total'],
                    'owner_type'=>$payer['type'],'owner_ref'=>$payer['ref'],'ownership_basis'=>'DIRECT','evidence_ref'=>'EXTERNAL_TPV|SHA256:'.self::hash($p)];
            }
            ksort($actual,SORT_STRING);self::need($actual===$d['expected_split']);
            $coord->verifyDistribution($route,$coverage,$parts,$payer,$f);
            (new SharedOrderedReceiptCommercialGuard())->assertConsistent($locked['lines'],$coverage,$parts,$amount);
            $plan=['scope'=>['kind'=>$scope['kind'],'uuid_factura'=>$f,'uuid_operation'=>$op,'shared_idpag'=>$scope['idpag'],
                'members'=>array_map(static fn($id)=>['id_insc'=>$id],$scope['member_ids'])],
                'allocations'=>[['uuid_factura'=>$f,'amount'=>$amount,'allocation_type'=>'INVOICE_PAYMENT']],
                'idpag'=>$scope['idpag'],'native'=>['route'=>$route,'coverage'=>$coverage,'attributions'=>$parts,'payer'=>$payer],'targets'=>null,'payer'=>$payer];
            $r=ManualExternalTpvInvoiceReceipt::firstReceipt($db,$this,$f,$plan,function(array $payment)use($db,$paymentRepo,$pv,$p,$route,$coverage,$parts,$payer,$f,$op):array{
                $service=new PaymentService(new TransactionRunner($db),$pv,$paymentRepo);
                return $service->registerPaymentInTransaction($db,$payment,static function(PDO $tx,array $command,array $created)use($p,$route,$coverage,$parts,$payer,$f,$op):void{
                    (new SharedReceiptFundPersistenceService())->persist($tx,$created['uuid_payment'],$p['ds_order'],$route,$coverage,$parts,$payer,$f,$op);
                });
            });
            return $invoice+['uuid_payment'=>$r['uuid_payment']];
        };
        $r=$p['amount']===$net?$issuer->issueManualSharedFullInTransaction($tx,$config,$payload,$scope,$d['shares'],null,$settle)
            :$issuer->issueManualSharedFractionInTransaction($tx,$config,$payload,$scope,$d['full_draft'],$settle);
        $fresh=$scope['kind']==='PACK'?(new \Prisma\Sif\Repository\LegacyPackSnapshotRepository())->loadCommercialByIdpag($web,$scope['idpag']):
            (new \Prisma\Sif\Repository\LegacyGroupSnapshotRepository())->loadCommercialByIdpag($web,$scope['idpag']);
        self::need($fresh===$d['snapshot']&&(new \Prisma\Sif\Repository\ManualInvoiceOriginalPricingReader())->readLockedShared($web,$tx,$p['anchor'])===$d['pricing']);return $r;
    }
}
