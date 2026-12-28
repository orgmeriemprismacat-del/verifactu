<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\PrivatePaymentRecoveryAccess;
use Prisma\Sif\Repository\PaymentRepository;

/** Private bank-reviewed receipt over an existing specialist fiscal owner.
 * No synthetic intent, callback, new fiscal document or guessed payer split. */
final class ManualExternalTpvInvoiceReceipt
{
    public const PREFIX='PAYMENT|EXTERNAL_TPV_INVOICE|';
    private const TABLE='manual_external_tpv_invoice_receipt';
    private static ?array $active=null;
    private static ?PDO $scopeOwner=null;
    private static ?array $projecting=null;
    public static function ownsScope(PDO $db):bool{return self::$scopeOwner===$db&&getenv('SIF_ENV')==='development'&&ManualLinkedRuntime::fenceEnabled();}
    public static function jointScope(PDO $db,ManualExternalTpvFirstIssue $owner,callable $run):array
    {
        self::need(self::$scopeOwner===null&&$db->inTransaction());$owner->assertUnclaimed($db);
        self::$scopeOwner=$db;try{return $run();}finally{self::$scopeOwner=null;}
    }
    private static function need(bool $ok):void{if(!$ok)throw SifException::conflict('External specialist TPV evidence requires reconciliation');}
    private static function hash(array $a):string{return (new PayloadIdempotencyValidator())->calculateHash($a);}
    private static function present(PDO $db):bool{return (int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".self::TABLE."'")->fetchColumn()===1;}
    private static function row(PDO $db,string $order):?array{return InvoicePaymentLinkService::one($db,'SELECT * FROM '.self::TABLE.' WHERE ORDER_KEY=?'.($db->inTransaction()?' FOR UPDATE':''),[ManualIndependentHistoricalAuthorization::orderKey($order)]);}
    public static function activeKey(string $key):bool{return self::$active!==null&&self::$active['key']===$key;}
    public static function assertNotReserved(PDO $db,string $order,?string $bank=null,?string $commercial=null):void
    {
        if(!self::present($db))return;
        self::need(self::row($db,$order)===null);
        if($bank!==null)self::need(!InvoicePaymentLinkService::rows($db,'SELECT UUID_AUTHORIZATION FROM '.self::TABLE.' WHERE BANK_REFERENCE=? OR COMMERCIAL_EVIDENCE_SHA256=?'.($db->inTransaction()?' FOR UPDATE':''),[$bank,$commercial]));
    }
    public static function assertPendingInvoice(PDO $db,string $invoice):void
    {
        if(!self::present($db))return;
        foreach(InvoicePaymentLinkService::rows($db,"SELECT UUID_AUTHORIZATION FROM ".self::TABLE." WHERE PROJECTED_AT IS NULL AND (UUID_FACTURA=? OR JSON_CONTAINS(JSON_EXTRACT(PLAN_JSON,'$.allocations'),JSON_OBJECT('uuid_factura',?))) FOR UPDATE",[$invoice,$invoice]) as $r)
            self::assertPendingOwner($db,$r['UUID_AUTHORIZATION']);
    }
    public static function assertPendingMember(PDO $db,int $id):void
    {
        if(!self::present($db))return;
        foreach(InvoicePaymentLinkService::rows($db,"SELECT UUID_AUTHORIZATION FROM ".self::TABLE." WHERE PROJECTED_AT IS NULL AND JSON_CONTAINS(JSON_EXTRACT(PLAN_JSON,'$.scope.members'),JSON_OBJECT('id_insc',CAST(? AS UNSIGNED))) FOR UPDATE",[$id]) as $r)
            self::assertPendingOwner($db,$r['UUID_AUTHORIZATION']);
    }
    private static function assertPendingOwner(PDO $db,string $id):void
    {
        self::need(self::$projecting===[$db,$id]||(self::$active!==null&&self::$active['db']===$db&&self::$active['id']===$id));
    }
    public static function assertPaymentOwner(PDO $db,array $p):void
    {
        $key=$p['idempotency_key']??null;$order=$p['ds_order']??null;
        if(is_string($key)&&str_starts_with(strtoupper($key),self::PREFIX)){
            self::need(self::$active!==null&&self::$active['db']===$db&&self::$active['key']===$key&&self::$active['order']===$order);
            return;
        }
        if(($p['movement_type']??null)!=='CHARGE')return;
        $aliases=array_unique(array_filter([$order,$p['provider_ref']??null],static fn($x)=>is_string($x)&&preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$x)));
        $bank=$p['reference']??null;
        if(($aliases===[]&&(!is_string($bank)||$bank===''))||!self::present($db))return;
        foreach($aliases as $alias)self::assertNotReserved($db,$alias);
        if(is_string($bank)&&$bank!=='')
            self::need(!InvoicePaymentLinkService::rows($db,'SELECT UUID_AUTHORIZATION FROM '.self::TABLE.' WHERE BANK_REFERENCE=?'.($db->inTransaction()?' FOR UPDATE':''),[$p['reference']]));
    }
    public static function validate(array $p):void
    {
        $keys=['invoice_uuid','ds_order','recipient_nif','operation_reference','amount','movement_date','merchant_code','terminal','bank_reference','bank_hash','commercial_hash','verified_at','bank_settled','commercial_confirmed','payer_type','payer_hash','split'];
        self::need(count($p)===count($keys)&&array_diff(array_keys($p),$keys)===[]);
        ManualIndependentHistoricalTpvService::validate($p);
        self::need(preg_match('/^(?:0|[1-9][0-9]{0,8})\.\d{2}$/D',$p['amount'])===1
            &&in_array($p['payer_type'],['PERSON','ENTITY'],true)&&is_string($p['payer_hash'])&&preg_match('/^[a-f0-9]{64}$/D',$p['payer_hash'])===1
            &&is_array($p['split'])&&count($p['split'])<=200);
        foreach($p['split'] as $k=>$v)self::need(is_string($k)&&preg_match('/^(?:[MEGU]:[1-9][0-9]{0,9}|[a-f0-9-]{36}\/[1-9][0-9]{0,9})$/D',$k)===1&&is_int($v)&&$v>0);
        if($p['split']!==[])self::need(array_sum($p['split'])===ManualLinkedSettlementPolicy::cents($p['amount']));
    }
    /** Exact destinations from locked native coverage; partial receipts need
     * an explicit evidence-backed partition, never proportional allocation. */
    public static function split(array $pending,array $explicit,int $amount):array
    {
        self::need($amount>0&&$amount<=array_sum($pending));
        if($explicit===[]){self::need($amount===array_sum($pending));$explicit=array_filter($pending,static fn($v)=>$v>0);}
        foreach($explicit as $k=>$v)self::need(is_int($v)&&$v>0&&isset($pending[$k])&&$v<=$pending[$k]);
        self::need(array_sum($explicit)===$amount);ksort($explicit,SORT_STRING);return $explicit;
    }
    private static function plan(PDO $db,array $scope,array $p):array
    {
        $kind=$scope['kind']??null;$invoice=$p['invoice_uuid'];$amount=ManualLinkedSettlementPolicy::cents($p['amount']);
        self::need(in_array($kind,['PACK','GRUP',UsocEntityInvoiceLinkScope::KIND,GiftInvoiceLinkScope::KIND,Uc004MultilineInvoiceLinkScope::KIND],true)
            &&($scope['replacement_preflight_ready']??false)===true&&!($scope['partial_coverage']??false)
            &&$amount<=$scope['pending_cents']&&($scope['fiscal_document']??$invoice)===$invoice);
        self::need($p['operation_reference']===($scope['uuid_operation']??$scope['case_uuid']??$invoice));
        $payer=['type'=>$p['payer_type'],'ref'=>'DOC-SHA256:'.$p['payer_hash']];
        $alloc=[['uuid_factura'=>$invoice,'amount'=>$p['amount'],'allocation_type'=>'INVOICE_PAYMENT']];
        $native=null;$targets=null;$idpag=null;
        if(SharedInvoicePaymentLinkScope::isShared($scope)){
            $native=SharedInvoicePaymentLinkScope::settlement($scope,$payer,$p['ds_order']);
            $pending=[];$lines=[];
            foreach($native['attributions'] as $a){$k=$a['uuid_factura'].'/'.$a['id_insc'];self::need(!isset($pending[$k]));$pending[$k]=ManualLinkedSettlementPolicy::cents($a['amount']);$lines[$k]=$a;}
            $split=self::split($pending,$p['split'],$amount);
            $parts=[];foreach($split as $k=>$v){$a=$lines[$k];$a['amount']=InvoicePaymentLinkService::money($v);$a['evidence_ref']='EXTERNAL_TPV|SHA256:'.self::hash($p);$parts[]=$a;}
            $idpag=$scope['shared_idpag'];
            $coverage=$scope['shared_invoices']??null;
            $net=0;$paid=0;foreach($native['coverage'] as $r){$net+=ManualLinkedSettlementPolicy::cents($r['total']);$paid+=ManualLinkedSettlementPolicy::cents($r['paid_before']);}
            $coverage??=[['uuid_factura'=>$invoice,'issue_order'=>$scope['issue_order'],'covered_amount'=>InvoicePaymentLinkService::money($net),'allocated_before'=>InvoicePaymentLinkService::money($paid),'recipient_key'=>$scope['recipient_key']]];
            $participants=array_map(fn($m)=>['id_insc'=>$m['id_insc'],'recipient_key'=>$scope['recipient_key']],$scope['members']);
            $route=(new SharedReceiptDistributionCoordinator())->route($kind,$idpag,$p['ds_order'],InvoicePaymentLinkService::money($net),InvoicePaymentLinkService::money($paid),$p['amount'],$participants,$coverage,'PREINVOICE_REQUIRED');
            self::need(($route['new_invoice_amount']??null)===null);
            $native['route']=$route;$native['attributions']=$parts;
            (new SharedReceiptDistributionCoordinator())->verifyDistribution($route,$native['coverage'],$parts,$payer);
            $commercial=(new \Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository())->lockForNewInvoice($db,$scope['uuid_operation'],$idpag);
            (new SharedOrderedReceiptCommercialGuard())->assertConsistent($commercial['lines'],$native['coverage'],$parts,$p['amount']);
            $alloc=array_map(static fn($a)=>$a+['allocation_type'=>'INVOICE_PAYMENT'],$route['invoice_allocations']);
        }elseif($kind===Uc004MultilineInvoiceLinkScope::KIND){
            $targets=self::split(Uc004MultilineInvoiceLinkScope::plan($scope),$p['split'],$amount);
        }else self::need($p['split']===[]);
        foreach($alloc as $a){
            InvoicePaymentReservationGuard::assertAvailable($db,$a['uuid_factura']);
            $f=InvoicePaymentLinkService::one($db,'SELECT BILLING_NIF_CIF,TIPUS_FACTURA,ESTAT_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$a['uuid_factura']]);
            self::need($f!==null&&$f['BILLING_NIF_CIF']===$p['recipient_nif']&&$f['TIPUS_FACTURA']==='F1'&&$f['ESTAT_FACTURA']==='ISSUED');
        }
        (new PaymentSingleRecipientGuard())->assertLocked($db,['movement_type'=>'CHARGE','allocations'=>$alloc]);
        $canonical=$kind===GiftInvoiceLinkScope::KIND?array_intersect_key($scope,array_flip(['uuid_factura','pending_cents','members','kind','gift_id','uuid_operation','gift_code_hash','gift_total','gift_receipt_ids'])):InvoicePaymentLinkService::canonical($scope);
        return ['scope'=>$canonical,'allocations'=>$alloc,'idpag'=>$idpag,'native'=>$native,'targets'=>$targets,'payer'=>$payer];
    }
    private static function enabled(array $config):bool{return getenv('SIF_ENV')==='development'&&ManualLinkedRuntime::fenceEnabled()&&ManualLinkedRuntime::devWriteEnabled('HISTORICAL_RECEIPT',$config)&&ManualLinkedRuntime::devWriteEnabled('HISTORICAL_FISCAL',$config)&&SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled();}
    private static function payload(array $p,array $plan):array
    {
        return ['idempotency_key'=>self::PREFIX.ManualIndependentHistoricalAuthorization::orderKey($p['ds_order']),'movement_type'=>'CHARGE','method'=>'REDSYS','source_channel'=>'RECONCILIATION','amount'=>$p['amount'],'movement_date'=>$p['movement_date'],'provider_ref'=>$p['ds_order'],'ds_order'=>$p['ds_order'],'reference'=>$p['bank_reference'],'idpag'=>$plan['idpag'],'allocations'=>$plan['allocations']];
    }
    public static function register(PDO $db,PDO $web,PDO $history,array $config,array $actor,array $p,bool $apply,?string $fingerprint=null):array
    {
        PrivatePaymentRecoveryAccess::assertAllowed($actor);
        return self::registerOwned($db,$web,$history,$config,$actor,$p,$apply,$fingerprint);
    }
    public static function registerReport(PDO $db,PDO $web,PDO $history,array $config,array $actor,array $p,bool $apply,?string $fingerprint=null):array
    {
        ManualExternalTpvWorkspace::authorizeReport($db,$config,$actor);
        return self::registerOwned($db,$web,$history,$config,$actor,$p,$apply,$fingerprint);
    }
    /** Use the real native locked scope, without creating a checkout. */
    public static function reportScope(PDO $db,PDO $web,array $config,array $actor,string $invoice):array
    {
        ManualExternalTpvWorkspace::authorizeReport($db,$config,$actor);
        self::need(self::$scopeOwner===null);
        self::$scopeOwner=$db;
        try{return (new InvoicePaymentLinkService())->underScope($db,$web,$invoice,static fn(array $scope)=>$scope);}
        finally{self::$scopeOwner=null;}
    }
    private static function registerOwned(PDO $db,PDO $web,PDO $history,array $config,array $actor,array $p,bool $apply,?string $fingerprint=null):array
    {
        TransitionalBusinessRuntime::assertDatabase($db,'sif');TransitionalBusinessRuntime::assertDatabase($web,'web');self::validate($p);
        if(!self::present($db)||getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled()||$db->inTransaction()||$web->inTransaction()||strlen($actor['actor_id'])>80)
            throw SifException::unavailable('External specialist receipt unavailable');
        if($apply&&!self::enabled($config))throw SifException::unavailable('External specialist receipt remains disabled');
        if($apply)\Prisma\Sif\Database\TransitionalWebGrantBoundary::assertSession($web,'web','redsys_projection');
        $alias=ManualExternalTpvReceipt::acquireAliasLock($db,$p['ds_order']);
        try{$lock=RedsysOrderCriticalSection::acquire($db,$p['ds_order']);try{
            $old=self::row($db,$p['ds_order']);
            if($old!==null){
                $data=(new TransactionRunner($db))->run(fn(PDO $tx)=>self::verified($tx,$old['UUID_PAYMENT']));
                self::need(hash_equals($data['row']['PROOF_SHA256'],self::hash($p)));
                return $apply?self::project($db,$web,$data,$config):['status'=>'REGISTERED','uuid_payment'=>$old['UUID_PAYMENT'],'uuid_factura'=>$data['row']['UUID_FACTURA'],'invoices'=>array_column($data['plan']['allocations'],'uuid_factura'),'projection_complete'=>$data['row']['PROJECTED_AT']!==null,'execution_available'=>self::enabled($config)];
            }
            self::need(self::$scopeOwner===null);self::$scopeOwner=$db;
            try{$data=(new InvoicePaymentLinkService())->underScope($db,$web,$p['invoice_uuid'],function(array $scope,callable $checkpoint)use($db,$web,$history,$config,$actor,$p,$apply,$fingerprint):array{
                ManualExternalTpvReceipt::assertOriginalUnclaimed($db,$history,$p);
                $plan=self::plan($db,$scope,$p);
                $hash=self::hash([$p,$plan]);if(!$apply)return ['status'=>'ELIGIBLE','fingerprint'=>$hash,'execution_available'=>self::enabled($config),'kind'=>$scope['kind'],'amount'=>$p['amount'],'allocations'=>$plan['allocations'],'targets'=>$plan['targets'],'members'=>$plan['native']['attributions']??[]];
                self::need(is_string($fingerprint)&&hash_equals($hash,$fingerprint));
                $id=(new UuidGenerator())->generate();$payload=self::payload($p,$plan);
                InvoicePaymentLinkService::execute($db,'INSERT INTO '.self::TABLE.' (UUID_AUTHORIZATION,DS_ORDER,ORDER_KEY,BANK_REFERENCE,COMMERCIAL_EVIDENCE_SHA256,UUID_FACTURA,PROOF_JSON,PROOF_SHA256,PLAN_JSON,PLAN_SHA256,AUTHORIZED_BY) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                    [$id,$p['ds_order'],ManualIndependentHistoricalAuthorization::orderKey($p['ds_order']),$p['bank_reference'],$p['commercial_hash'],$p['invoice_uuid'],InvoicePaymentLinkService::json($p),self::hash($p),InvoicePaymentLinkService::json($plan),self::hash($plan),$actor['actor_id']],1);
                $payments=new PaymentService(new TransactionRunner($db),new PaymentPayloadValidator(),new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()));
                self::need(self::$active===null);self::$active=['db'=>$db,'key'=>$payload['idempotency_key'],'order'=>$p['ds_order'],'id'=>$id,'plan'=>$plan,'command'=>$payload];
                try{
                    if($plan['targets']!==null)$result=Uc004MultilinePaymentOwner::charge($db,$payments,$payload,$plan['targets'],$web);
                    elseif($plan['native']!==null){
                        $n=$plan['native'];
                        $persist=static function(PDO $tx,array $command,array $created)use($plan,$p,$n):void{
                            self::need(($created['idempotency_reused']??null)===false);
                            (new SharedReceiptFundPersistenceService())->persist($tx,$created['uuid_payment'],$p['ds_order'],$n['route'],$n['coverage'],$n['attributions'],$n['payer'],null,$plan['scope']['uuid_operation']);
                        };
                        $nativeRoot=false;foreach($plan['allocations'] as $a)if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$a['uuid_factura'])!==null)$nativeRoot=true;
                        $result=$nativeRoot?Uc004MultilinePaymentOwner::registerSharedCharge($db,$payments,$payload,$n['attributions'],$scope['kind'],$scope['uuid_operation'],$persist):$payments->registerPaymentInTransaction($db,$payload,$persist);
                    }else $result=$payments->registerPaymentInTransaction($db,$payload);
                    self::need(($result['idempotency_reused']??null)===false);
                    InvoicePaymentLinkService::execute($db,'UPDATE '.self::TABLE.' SET UUID_PAYMENT=? WHERE UUID_AUTHORIZATION=? AND UUID_PAYMENT IS NULL',[$result['uuid_payment'],$id],1);
                    $data=self::verified($db,$result['uuid_payment']);
                    if($scope['kind']===UsocEntityInvoiceLinkScope::KIND){
                        $m=$scope['members'][0];$case=(new UsocCaseReconciler(new \Prisma\Sif\Repository\UsocFinancingCaseRepository(new UuidGenerator())))->reconcile($db,$m['id_insc'],$m['idpag']);
                        self::need(($case['UUID_CASE']??null)===$scope['case_uuid']&&in_array($case['STATUS']??null,['ENTITY_PARTIAL','FINANCING_RECONCILED'],true));
                        self::need(!InvoicePaymentLinkService::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? FOR UPDATE',[$result['uuid_payment']]));
                    }elseif($scope['kind']===GiftInvoiceLinkScope::KIND){
                        GiftInvoiceLinkScope::completeExternal($db,$web,$scope,$result['uuid_payment'],$p['ds_order'],$actor['actor_id']);
                    }
                    $checkpoint();return $data;
                }finally{self::$active=null;}
            });}finally{self::$scopeOwner=null;}
            return !$apply?$data:self::project($db,$web,$data,$config);
        }finally{RedsysOrderCriticalSection::release($db,$lock);}}finally{RedsysOrderCriticalSection::release($db,$alias);}
    }
    /** First fiscal issuance uses the same durable receipt custody and global
     * aliases as the existing-invoice terminal. Only the private first-issue
     * owner can enter; its fiscal transaction must already have created F1. */
    public static function firstReceipt(PDO $db,ManualExternalTpvFirstIssue $owner,string $invoice,array $plan,callable $settle,?callable $afterVerified=null):array
    {
        $owner->assertOwner($db);
        $p=$owner->invoiceProof($invoice);
        self::validate($p);
        self::need(self::$active===null&&self::present($db)&&self::row($db,$p['ds_order'])===null);
        $f=InvoicePaymentLinkService::one($db,'SELECT BILLING_NIF_CIF,TIPUS_FACTURA,ESTAT_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        self::need($f!==null&&$f['BILLING_NIF_CIF']===$p['recipient_nif']&&$f['TIPUS_FACTURA']==='F1'&&$f['ESTAT_FACTURA']==='ISSUED');
        $plan['first_issue']=$owner->identity();
        if(isset($plan['multifiscal_recipients'])){
            self::need($owner->multifiscal());
            self::assertRecipientMap($db,$plan,$p);
        }else self::need(!$owner->multifiscal());
        if(in_array($plan['scope']['kind'],['PACK','GRUP','MIXED_SHARED'],true)){
            $plan['mail']=[];
            $mailIds=$plan['new_invoices']??array_column($plan['allocations'],'uuid_factura');
            self::need(is_array($mailIds)&&array_is_list($mailIds)&&count($mailIds)===count(array_unique($mailIds))
                &&array_diff($mailIds,array_column($plan['allocations'],'uuid_factura'))===[]);
            foreach($mailIds as $uuid){
                $frozen=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($db,$uuid);
                $mail=ManualWorkspaceInvoiceMail::render($frozen,$owner->delivery(),ManualWorkspaceInvoiceMail::EXTERNAL_TPV_TEMPLATE);
                $plan['mail'][$uuid]=['destination'=>$owner->delivery(),'recipient_hash'=>hash('sha256',$mail['to']),'fiscal_hash'=>$frozen['record']['hash'],'template_version'=>ManualWorkspaceInvoiceMail::EXTERNAL_TPV_TEMPLATE];
            }
        }

        $id=(new UuidGenerator())->generate();$payload=self::payload($p,$plan);
        InvoicePaymentLinkService::execute($db,'INSERT INTO '.self::TABLE.' (UUID_AUTHORIZATION,DS_ORDER,ORDER_KEY,BANK_REFERENCE,COMMERCIAL_EVIDENCE_SHA256,UUID_FACTURA,PROOF_JSON,PROOF_SHA256,PLAN_JSON,PLAN_SHA256,AUTHORIZED_BY) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
            [$id,$p['ds_order'],ManualIndependentHistoricalAuthorization::orderKey($p['ds_order']),$p['bank_reference'],$p['commercial_hash'],$invoice,InvoicePaymentLinkService::json($p),self::hash($p),InvoicePaymentLinkService::json($plan),self::hash($plan),$owner->actorId()],1);
        self::$active=['db'=>$db,'key'=>$payload['idempotency_key'],'order'=>$p['ds_order'],'id'=>$id,'plan'=>$plan,'command'=>$payload];
        try{
            $result=$settle($payload);
            self::need(($result['idempotency_reused']??null)===false&&is_string($result['uuid_payment']??null));
            InvoicePaymentLinkService::execute($db,'UPDATE '.self::TABLE.' SET UUID_PAYMENT=? WHERE UUID_AUTHORIZATION=? AND UUID_PAYMENT IS NULL',[$result['uuid_payment'],$id],1);
            self::verified($db,$result['uuid_payment']);
            if($afterVerified!==null)$afterVerified($db,$result['uuid_payment']);
            return $result;
        }finally{self::$active=null;}
    }

    /** Return the only in-process authorization for a mixed CHARGE. The
     * physical receipt, full allocation vector and frozen recipients must
     * match the just-reserved private custody plan. No public selector opens it. */
    public static function activeRecipientMap(PDO $db,array $payload):?array
    {
        $a=self::$active;
        if($a===null||$a['db']!==$db||!isset($a['plan']['multifiscal_recipients']))return null;
        self::need($db->inTransaction()&&($payload['idempotency_key']??null)===$a['key']
            &&($payload['source_channel']??null)==='RECONCILIATION'&&($payload['method']??null)==='REDSYS'
            &&($payload['ds_order']??null)===$a['order']&&($payload['idpag']??null)===$a['plan']['idpag']
            &&self::hash($payload['allocations']??[])===self::hash($a['plan']['allocations']));
        self::need(isset($a['command']));
        foreach($a['command'] as $field=>$value){
            self::need(array_key_exists($field,$payload)&&($field==='allocations'
                ?self::hash($payload[$field])===self::hash($value)
                :$payload[$field]===$value));
        }
        return $a['plan']['multifiscal_recipients'];
    }

    public static function activeJoint(PDO $db,array $command,array $families):bool
    {
        return self::$active!==null&&self::$active['db']===$db&&isset(self::$active['plan']['families'])
            &&self::hash(self::$active['plan']['families'])===self::hash($families)&&self::activeRecipientMap($db,$command)!==null;
    }

    /** The local specialist has already proved its route through activeCrossFamily.
     * Compare the physical full vector, not the smaller local allocation. */
    public static function assertActiveJointAllocations(PDO $db,string $payment,array $actual):void
    {
        self::need(self::$active!==null&&self::$active['db']===$db&&isset(self::$active['plan']['families']));
        $row=InvoicePaymentLinkService::one($db,'SELECT IDEMPOTENCY_KEY FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$payment]);
        self::need($row!==null&&$row['IDEMPOTENCY_KEY']===self::$active['key']);
        $wanted=[];foreach(self::$active['plan']['allocations'] as $a)$wanted[$a['uuid_factura']]=ManualLinkedSettlementPolicy::cents($a['amount']);
        ksort($wanted);ksort($actual);self::need($wanted===$actual);
    }

    private static function assertRecipientMap(PDO $db,array $plan,array $proof):void
    {
        $map=$plan['multifiscal_recipients'];
        self::need(is_array($map)&&(isset($plan['families'])?count($map)>=1:count(array_unique($map))>=2)&&($map[$proof['invoice_uuid']]??null)===$proof['recipient_nif']);
        $ids=array_column($plan['allocations'],'uuid_factura');$keys=array_keys($map);sort($ids);sort($keys);
        self::need($ids===$keys&&count($ids)===count(array_unique($ids)));
        foreach($map as $uuid=>$nif){
            $f=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($db,$uuid);
            self::need(($f['invoice']['type']??null)==='F1'&&FiscalRecipientIdentificationBoundary::toAeatIdentifier($f['payload']['billing'])===['NIF'=>$nif]);
            $header=InvoicePaymentLinkService::one($db,'SELECT BILLING_NIF_CIF FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
            self::need($header!==null&&$header['BILLING_NIF_CIF']===$nif);
        }
    }

    /** Existing scoped readers accept only a proved historical exception,
     * never an arbitrary mixed allocation or a synthetic Redsys callback. */
    public static function verifiedSharedHistorical(PDO $db,array $payment,string $operation,int $idpag,string $source):?array
    {
        if(!str_starts_with((string)($payment['IDEMPOTENCY_KEY']??''),self::PREFIX))return null;
        self::need($db->inTransaction());
        $d=self::verified($db,$payment['UUID_PAYMENT']);
        $whole=$d['plan'];
        if(isset($whole['families'])){
            foreach($whole['families'] as $family){$s=$family['scope'];if(($s['uuid_operation']??null)===$operation&&$s['shared_idpag']===$idpag&&$s['kind']===$source)return $family+['cross_family'=>true];}
            self::need(false);
        }
        $scope=$whole['scope'];
        self::need($scope['uuid_operation']===$operation&&($scope['shared_idpag']??null)===$idpag&&$scope['kind']===$source&&$d['plan']['native']!==null);
        return $d['plan'];
    }

    /** Exact proof-bound replay, including projection after a lost response. */
    public static function resumeFirst(PDO $db,PDO $web,array $config,ManualExternalTpvFirstIssue $owner,bool $apply):?array
    {
        if(!self::present($db))throw SifException::unavailable('External receipt custody migration missing');
        $r=self::row($db,$owner->order());
        if($r===null)return null;
        $d=(new TransactionRunner($db))->run(fn(PDO $tx)=>self::verified($tx,$r['UUID_PAYMENT']));
        self::need(is_array($d['plan']['first_issue']??null)&&hash_equals(self::hash($d['plan']['first_issue']),self::hash($owner->identity())));
        $invoices=array_column($d['plan']['allocations'],'uuid_factura');
        $new=$d['plan']['new_invoices']??$invoices;
        if(!$apply)return ['status'=>'REGISTERED','uuid_payment'=>$r['UUID_PAYMENT'],'uuid_factura'=>$r['UUID_FACTURA'],'invoices'=>$invoices,'new_invoices'=>$new,'projection_complete'=>$d['row']['PROJECTED_AT']!==null,'execution_available'=>$owner->enabled()];
        $mail=ManualWorkspaceInvoiceMail::continueExternalTpv($db,$d);
        try{$result=self::project($db,$web,$d,$config);}
        catch(\Throwable $e){
            // The original receipt was fully verified above. Retry projection
            // from custody; never issue a second F1 because WEB did not ACK.
            error_log('MANUAL_EXTERNAL_TPV_PROJECTION_REQUIRES_RECOVERY '.get_class($e));
            $result=['status'=>'REGISTERED_PENDING_PROJECTION','uuid_payment'=>$r['UUID_PAYMENT'],'kind'=>$d['plan']['scope']['kind']];
        }
        return $result+['uuid_factura'=>$r['UUID_FACTURA'],'invoices'=>$invoices,'new_invoices'=>$new,'mail'=>$mail];

    }

    /** Called only by the native shared owner while this exact receipt commits. */
    public static function activeShared(PDO $db,string $order,array $route,array $coverage,array $attributions,array $payer,?string $operation):bool
    {
        if(self::$active===null||self::$active['db']!==$db||self::$active['order']!==$order)return false;
        $plan=self::$active['plan'];
        foreach($plan['families']??[$plan] as $family)if(($family['scope']['uuid_operation']??null)===$operation&&($family['native']??null)===['route'=>$route,'coverage'=>$coverage,'attributions'=>$attributions,'payer'=>$payer])return true;
        return false;
    }
    public static function activeCrossFamily(PDO $db,string $uuidPayment,string $operation,array $route,array $coverage,array $attributions,array $payer):bool
    {
        if(!isset(self::$active['plan']['families'])||!self::activeShared($db,$route['receipt_reference'],$route,$coverage,$attributions,$payer,$operation))return false;
        $p=InvoicePaymentLinkService::one($db,'SELECT IDEMPOTENCY_KEY,IMPORT,IDPAG FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$uuidPayment]);
        self::need($p!==null&&$p['IDEMPOTENCY_KEY']===self::$active['key']&&$p['IDPAG']===null&&$p['IMPORT']===self::$active['command']['amount']);
        return true;
    }
    public static function activeGift(PDO $db,string $invoice,string $order):bool
    {
        if(self::$active===null||self::$active['db']!==$db||self::$active['order']!==$order)return false;
        $plan=self::$active['plan'];
        if(($plan['scope']['uuid_factura']??null)===$invoice&&$plan['scope']['kind']===GiftInvoiceLinkScope::KIND)return true;
        foreach($plan['families']??[] as $f)if(isset($f['entity_direct'])&&$f['scope']['kind']===GiftInvoiceLinkScope::KIND&&$f['scope']['uuid_factura']===$invoice)return true;
        return false;
    }
    /** Count entity money only against the exact private custody plan, never
     * as enrollment funds or as a caller-supplied exception. */
    public static function jointEntityAmounts(PDO $db,string $uuid):array
    {
        $pay=InvoicePaymentLinkService::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$uuid]);
        if(!$pay||!str_starts_with($pay['IDEMPOTENCY_KEY'],self::PREFIX))return [];
        if(self::$active!==null&&self::$active['db']===$db&&self::$active['key']===$pay['IDEMPOTENCY_KEY']){
            $plan=self::$active['plan'];$command=self::$active['command'];
        }else{
            $r=InvoicePaymentLinkService::one($db,'SELECT * FROM '.self::TABLE.' WHERE UUID_PAYMENT=? FOR UPDATE',[$uuid]);self::need($r!==null);
            $proof=json_decode($r['PROOF_JSON'],true,64,JSON_THROW_ON_ERROR);$plan=json_decode($r['PLAN_JSON'],true,64,JSON_THROW_ON_ERROR);self::validate($proof);
            self::need(hash_equals($r['PROOF_SHA256'],self::hash($proof))&&hash_equals($r['PLAN_SHA256'],self::hash($plan)));
            if(!isset($plan['families']))return [];
            ManualExternalTpvCrossFamilyReceipt::assertPlan($plan,$proof['amount'],$proof['split']);$command=self::payload($proof,$plan);
        }
        if(!isset($plan['families']))return [];
        self::need($pay['IDEMPOTENCY_KEY']===$command['idempotency_key']&&$pay['ESTAT']==='CONFIRMED'&&$pay['TIPUS_MOVIMENT']==='CHARGE'
            &&$pay['METODE']==='REDSYS'&&$pay['SOURCE_CHANNEL']==='RECONCILIATION'&&$pay['DS_ORDER']===$command['ds_order']
            &&$pay['REFERENCIA_BANCARIA']===$command['reference']&&$pay['IMPORT']===$command['amount']&&$pay['IDPAG']===null);
        $alloc=InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$uuid]);
        self::need(InvoicePaymentReservationGuard::matchesMultiAllocation($plan['allocations'],$alloc));
        $out=[];foreach($plan['families'] as $f){
            if(!isset($f['entity_direct']))continue;
            $s=$f['scope'];$u=$s['uuid_factura'];self::need(!isset($out[$u]));
            if($s['kind']===GiftInvoiceLinkScope::KIND)self::need(GiftInvoiceLinkScope::discover($db,$u)===$s['gift_id']);
            else{$case=UsocEntityInvoiceLinkScope::discover($db,$u);self::need($s['kind']===UsocEntityInvoiceLinkScope::KIND&&($case['UUID_CASE']??null)===$s['case_uuid']);}
            $out[$u]=$f['entity_direct']['cents'];
        }
        return $out;
    }
    public static function entityScope(PDO $db,string $payment,string $invoice,string $kind):?array
    {
        $p=InvoicePaymentLinkService::one($db,'SELECT IDEMPOTENCY_KEY FROM payment_transaction WHERE UUID_PAYMENT=?',[$payment]);
        if(!$p||!str_starts_with($p['IDEMPOTENCY_KEY'],self::PREFIX))return null;
        $proof=self::verified($db,$payment);
        foreach($proof['plan']['families']??[] as $f)if(isset($f['entity_direct'])&&$f['scope']['kind']===$kind&&$f['scope']['uuid_factura']===$invoice)return $f['scope'];
        return null;
    }
    public static function verified(PDO $db,string $uuid):array
    {
        if(!$db->inTransaction())return (new TransactionRunner($db))->run(static fn(PDO $tx)=>self::verified($tx,$uuid));
        self::need(self::present($db));$r=InvoicePaymentLinkService::one($db,'SELECT * FROM '.self::TABLE.' WHERE UUID_PAYMENT=?'.($db->inTransaction()?' FOR UPDATE':''),[$uuid]);self::need($r!==null);
        $p=json_decode($r['PROOF_JSON'],true,64,JSON_THROW_ON_ERROR);$plan=json_decode($r['PLAN_JSON'],true,64,JSON_THROW_ON_ERROR);self::validate($p);
        self::need(hash_equals($r['PROOF_SHA256'],self::hash($p))&&hash_equals($r['PLAN_SHA256'],self::hash($plan))
            &&$r['DS_ORDER']===$p['ds_order']&&$r['ORDER_KEY']===ManualIndependentHistoricalAuthorization::orderKey($p['ds_order'])&&$r['BANK_REFERENCE']===$p['bank_reference']&&$r['COMMERCIAL_EVIDENCE_SHA256']===$p['commercial_hash']&&$r['UUID_FACTURA']===$p['invoice_uuid']);
        $c=self::payload($p,$plan);
        $payment=InvoicePaymentLinkService::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=?'.($db->inTransaction()?' FOR UPDATE':''),[$uuid]);
        self::need($payment!==null&&$payment['IDEMPOTENCY_KEY']===$c['idempotency_key']&&$payment['ESTAT']==='CONFIRMED'&&$payment['TIPUS_MOVIMENT']==='CHARGE'
            &&$payment['METODE']==='REDSYS'&&$payment['SOURCE_CHANNEL']==='RECONCILIATION'&&$payment['DS_ORDER']===$p['ds_order']&&$payment['PROVIDER_REF']===$p['ds_order']&&$payment['REFERENCIA_BANCARIA']===$p['bank_reference']
            &&$payment['IMPORT']===$p['amount']&&$payment['DATA_MOVIMENT']===$p['movement_date']&&($payment['IDPAG']===null?null:(int)$payment['IDPAG'])===$plan['idpag']);
        $claimed=(new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()))->findByExternalReceipt($db,$c,$db->inTransaction());
        self::need($claimed!==null&&$claimed['UUID_PAYMENT']===$uuid);
        $alloc=InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=?'.($db->inTransaction()?' FOR UPDATE':''),[$uuid]);
        self::need(InvoicePaymentReservationGuard::matchesMultiAllocation($plan['allocations'],$alloc));
        ManualExternalTpvReceipt::assertNoLateBankEvidence($db,$p['ds_order']);
        if(isset($plan['multifiscal_recipients']))self::assertRecipientMap($db,$plan,$p);
        if(isset($plan['new_invoices'])){
            self::need(is_array($plan['new_invoices'])&&array_is_list($plan['new_invoices'])
                &&count($plan['new_invoices'])===count(array_unique($plan['new_invoices']))
                &&array_diff($plan['new_invoices'],array_column($plan['allocations'],'uuid_factura'))===[]
                &&array_keys($plan['mail']??[])===$plan['new_invoices']);
        }
        if(isset($plan['families'])){
            ManualExternalTpvCrossFamilyReceipt::assertPlan($plan,$p['amount'],$p['split']);
            (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$uuid);
            $lots=InvoicePaymentLinkService::rows($db,"SELECT m.UUID_FACTURA,m.UUID_OPERATION,m.ID_FACTURA_LINIA,m.ID_INSC_DESTI,m.IMPORT,o.SOURCE_TYPE,o.PAYER_TYPE,o.PAYER_REF,o.FUND_OWNER_TYPE,o.FUND_OWNER_REF,o.EVIDENCE_REF FROM enrollment_fund_movement m LEFT JOIN shared_receipt_fund_ownership o ON o.UUID_MOVEMENT=m.UUID_MOVEMENT AND o.UUID_PAYMENT=m.UUID_PAYMENT WHERE m.UUID_PAYMENT=? AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION'".($db->inTransaction()?' FOR UPDATE':''),[$uuid]);
            $expected=[];$nativeSplits=[];
            foreach($plan['families'] as $f){
                if(isset($f['entity_direct']))continue;
                if(isset($f['native_direct'])){
                    $d=$f['native_direct'];foreach($d['split'] as $target=>$amount){$id=(int)substr($target,2);$k=$d['root'].'/'.$id;self::need(!isset($expected[$k]));
                        $expected[$k]=[null,$d['line'],ManualLinkedSettlementPolicy::money($amount),null,null,null,null,null,null];
                        $nativeSplits[$d['root']][$target]=$amount;}
                    continue;
                }
                foreach($f['native']['attributions'] as $a){$k=$a['uuid_factura'].'/'.$a['id_insc'];self::need(!isset($expected[$k]));
                    $expected[$k]=[$f['scope']['uuid_operation'],$a['invoice_line_id'],$a['amount'],$f['scope']['kind'],$a['owner_type'],$a['owner_ref'],$a['owner_type'],$a['owner_ref'],$a['evidence_ref']];
                    if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$a['uuid_factura'])!==null)$nativeSplits[$a['uuid_factura']]['M:'.$a['id_insc']]=ManualLinkedSettlementPolicy::cents($a['amount']);
                }
            }
            $actual=[];foreach($lots as $l){$k=$l['UUID_FACTURA'].'/'.$l['ID_INSC_DESTI'];self::need(!isset($actual[$k]));$actual[$k]=[$l['UUID_OPERATION'],(int)$l['ID_FACTURA_LINIA'],$l['IMPORT'],$l['SOURCE_TYPE'],$l['PAYER_TYPE'],$l['PAYER_REF'],$l['FUND_OWNER_TYPE'],$l['FUND_OWNER_REF'],$l['EVIDENCE_REF']];}
            ksort($expected);ksort($actual);self::need($expected===$actual);
            foreach($nativeSplits as $root=>$split){
                $a=(new \Prisma\Sif\Repository\Uc004MultilineEconomicJournal())->account($db,$root);$event=null;
                foreach($a['events'] as $e)if($e['uuid']===$uuid)$event=$e;
                self::need(($event['kind']??null)==='CHARGE'&&$event['amount']===array_sum($split)&&self::hash($event['allocations'])===self::hash($split));
            }
        }elseif($plan['native']!==null){
            (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$uuid);
            $lots=InvoicePaymentLinkService::rows($db,"SELECT m.UUID_FACTURA,m.ID_FACTURA_LINIA,m.ID_INSC_DESTI,m.IMPORT,o.PAYER_TYPE,o.PAYER_REF,o.FUND_OWNER_TYPE,o.FUND_OWNER_REF,o.EVIDENCE_REF FROM enrollment_fund_movement m JOIN shared_receipt_fund_ownership o ON o.UUID_MOVEMENT=m.UUID_MOVEMENT AND o.UUID_PAYMENT=m.UUID_PAYMENT WHERE m.UUID_PAYMENT=? AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION'".($db->inTransaction()?' FOR UPDATE':''),[$uuid]);
            $expected=[];foreach($plan['native']['attributions'] as $a)$expected[$a['uuid_factura'].'/'.$a['id_insc']]=[$a['invoice_line_id'],$a['amount'],$a['owner_type'],$a['owner_ref'],$a['owner_type'],$a['owner_ref'],$a['evidence_ref']];
            $actual=[];foreach($lots as $l){$k=$l['UUID_FACTURA'].'/'.$l['ID_INSC_DESTI'];self::need(!isset($actual[$k]));$actual[$k]=[(int)$l['ID_FACTURA_LINIA'],$l['IMPORT'],$l['PAYER_TYPE'],$l['PAYER_REF'],$l['FUND_OWNER_TYPE'],$l['FUND_OWNER_REF'],$l['EVIDENCE_REF']];}
            ksort($expected);ksort($actual);self::need($expected===$actual);
        }elseif($plan['targets']!==null){
            $account=(new \Prisma\Sif\Repository\Uc004MultilineEconomicJournal())->account($db,$p['invoice_uuid']);
            $event=null;foreach($account['events'] as $e)if($e['uuid']===$uuid)$event=$e;
            self::need(($event['kind']??null)==='CHARGE'&&($event['amount']??null)===ManualLinkedSettlementPolicy::cents($p['amount'])&&self::hash($event['allocations'])===self::hash($plan['targets']));
        }
        return ['row'=>$r,'proof'=>$p,'plan'=>$plan];
    }
    private static function project(PDO $db,PDO $web,array $data,array $config):array
    {
        $r=$data['row'];$p=$data['proof'];$s=$data['plan']['scope'];
        if($r['PROJECTED_AT']===null){
            self::need(self::$projecting===null);self::$projecting=[$db,$r['UUID_AUTHORIZATION']];
            try{if(isset($data['plan']['families'])){
                $direct=[];foreach($data['plan']['families'] as $family){$scope=$family['scope'];
                    if(isset($family['entity_direct'])){
                        if($scope['kind']===GiftInvoiceLinkScope::KIND){
                            if(getenv('SIF_UC047_WEB_WRITE_ENABLED')!=='1')return ['status'=>'REGISTERED_PENDING_PROJECTION','uuid_payment'=>$r['UUID_PAYMENT'],'kind'=>$s['kind']];
                            $ack=GiftInvoiceLinkScope::locked($db,$scope['gift_id'],static function()use($db,$web,$config,$scope,$r):array{
                                $writer=\Prisma\Sif\Database\Uc047LegacyWebWriterConnection::open($config,$web);
                                return (new LegacySummaryRecoveryService(new LegacySyncPostCommitVerifier(new \Prisma\Sif\Repository\LegacySyncRepository())))->refresh($db,$writer,$scope['uuid_factura'],$r['UUID_PAYMENT']);
                            });self::need(($ack['status']??null)==='VERIFIED');
                        }
                        continue;
                    }
                    if(isset($family['native_direct'])){$direct[$family['native_direct']['root']]=true;continue;}
                    $ack=(new SharedReceiptLegacyProjectionService())->syncCrossFamily($db,$web,$r['UUID_PAYMENT'],$scope['uuid_operation'],$scope['shared_idpag'],$scope['kind']);self::need(($ack['ok']??null)===true);}
                foreach(array_keys($direct) as $root){$ack=(new Uc004MultilineWebProjection())->sync($db,$web,$root);self::need(($ack['ok']??null)===true);}
            }elseif(SharedInvoicePaymentLinkScope::isShared($s)){
                $ack=(new SharedReceiptLegacyProjectionService())->sync($db,$web,['uuid_operation'=>$s['uuid_operation'],'source_type'=>$s['kind'],'idpag'=>$s['shared_idpag'],'ds_order'=>$p['ds_order'],'movement_date'=>$p['movement_date']]);
                self::need(($ack['ok']??null)===true);
            }elseif($s['kind']===GiftInvoiceLinkScope::KIND){
                if(getenv('SIF_UC047_WEB_WRITE_ENABLED')!=='1')return ['status'=>'REGISTERED_PENDING_PROJECTION','uuid_payment'=>$r['UUID_PAYMENT'],'kind'=>$s['kind']];
                $ack=GiftInvoiceLinkScope::locked($db,$s['gift_id'],function()use($db,$web,$config,$p,$r):array{
                    $writer=\Prisma\Sif\Database\Uc047LegacyWebWriterConnection::open($config,$web);
                    return (new LegacySummaryRecoveryService(new LegacySyncPostCommitVerifier(new \Prisma\Sif\Repository\LegacySyncRepository())))->refresh($db,$writer,$p['invoice_uuid'],$r['UUID_PAYMENT']);
                });self::need(($ack['status']??null)==='VERIFIED');
            }elseif($s['kind']==='USOC_STUDENT'){
                if(getenv('SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED')!=='1')return ['status'=>'REGISTERED_PENDING_PROJECTION','uuid_payment'=>$r['UUID_PAYMENT'],'kind'=>$s['kind']];
                $m=$s['members'][0];
                $writer=\Prisma\Sif\Database\ConnectionFactory::makeLegacy(Uc002WebPaymentProjectionRuntime::writerConfig($config));
                $ledger=ManualUsocStudentInstallment::project($db,$writer,$m['id_insc'],$m['idpag'],$s['student_cap'],$p['invoice_uuid'],$r['UUID_PAYMENT']);
                self::need(in_array($r['UUID_PAYMENT'],$ledger['payments'],true));
            }elseif($s['kind']===Uc004MultilineInvoiceLinkScope::KIND){
                $ack=(new Uc004MultilineWebProjection())->sync($db,$web,$p['invoice_uuid'],array_column($s['members'],'idpag','id_insc'));self::need(($ack['ok']??null)===true);
            }
            (new TransactionRunner($db))->run(function(PDO $tx)use($r):void{
                $d=self::verified($tx,$r['UUID_PAYMENT']);
                if($d['row']['PROJECTED_AT']===null)InvoicePaymentLinkService::execute($tx,'UPDATE '.self::TABLE.' SET PROJECTED_AT=CURRENT_TIMESTAMP WHERE UUID_AUTHORIZATION=? AND PROJECTED_AT IS NULL',[$r['UUID_AUTHORIZATION']],1);
            });}finally{self::$projecting=null;}
        }
        return ['status'=>'PROJECTED','uuid_payment'=>$r['UUID_PAYMENT'],'kind'=>$s['kind'],'uuid_factura'=>$r['UUID_FACTURA'],'invoices'=>array_column($data['plan']['allocations'],'uuid_factura')];
    }
}
