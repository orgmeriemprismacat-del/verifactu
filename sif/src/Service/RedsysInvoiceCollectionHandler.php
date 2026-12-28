<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/** Signed bank receipt -> one existing F1 payment + exact per-member lots.
 * No invoice issue, no AEAT submission, no generic Redsys fallback. */
final class RedsysInvoiceCollectionHandler implements RedsysIntentHandler
{
    public function __construct(private PDO $web,private PaymentService $payments,private PaymentEnrollmentFundAllocationService $funds,private RedsysNotificationRepository $notifications){}
    public function sourceType():string{return InvoicePaymentLinkService::SOURCE;}
    public function issueFromIntentSnapshot(PDO $db,string $order,array $snapshot):array
    {
        // Turning publication off must not prevent consuming an already
        // reserved signed charge. The underlying cross-channel fence remains required.
        if(getenv('SIF_ENV')!=='development'||!ManualLinkedRuntime::fenceEnabled())throw SifException::unavailable('Invoice settlement fence disabled');
        TransitionalBusinessRuntime::assertDatabase($db,'sif');TransitionalBusinessRuntime::assertDatabase($this->web,'web');
        $scope=$snapshot['invoice_collection']??null;
        $invoice=$scope['uuid_factura']??null;
        if(!is_array($scope)||!is_string($invoice)||!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$invoice)||!preg_match('/^[0-9]{12}$/D',$order))throw SifException::conflict('Invalid invoice collection evidence');
        if(array_key_exists(InvoiceCollectionInstallmentPolicy::KEY,$snapshot))InvoiceCollectionInstallmentPolicy::cents($snapshot);
        if(($scope['kind']??null)===GiftInvoiceLinkScope::KIND)return GiftInvoiceLinkScope::settle($db,$this->web,$this->payments,$order,$snapshot);
        $installment=array_key_exists(InvoiceCollectionInstallmentPolicy::KEY,$snapshot);
        $plan=$installment?InvoiceCollectionInstallmentPolicy::plan($snapshot):self::plan($scope);$multiline=($scope['kind']??null)===Uc004MultilineInvoiceLinkScope::KIND;$shared=SharedInvoicePaymentLinkScope::isShared($scope);$native=$shared?SharedInvoicePaymentLinkScope::settlement($scope,$snapshot['shared_declared_payer']??null,$order,$installment?InvoiceCollectionInstallmentPolicy::cents($snapshot):null):null;$entity=($scope['kind']??null)===UsocEntityInvoiceLinkScope::KIND;$ids=array_column($scope['members'],'id_insc');
        // Admit the process-local exception only for an already validated bank order.
        $prior=(new RedsysPaymentIntentRepository())->findByDsOrder($db,$order);
        $signed=$this->notifications->findByDsOrder($db,$order);
        if(!$prior||$prior['SOURCE_TYPE']!==$this->sourceType()||$prior['SOURCE_ID']!==$invoice||!$signed||$signed['STATUS']!=='VALIDATED'||(int)$signed['SIGNATURE_VALID']!==1)throw SifException::conflict('Unverified invoice collection order');
        return InvoicePaymentReservationGuard::duringVerifiedSettlement($db,$invoice,$order,fn()=>TransitionalProjectionIngress::runOrdinaryScope($db,$this->web,$ids,function(callable $checkpoint)use($db,$order,$snapshot,$scope,$invoice,$plan,$ids,$entity,$shared,$native,$multiline,$installment):array{
            if(!$db->beginTransaction())throw SifException::unavailable('Invoice settlement unavailable');
            try{
                foreach($ids as $id)(new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$id);
                $f=InvoicePaymentLinkService::one($db,'SELECT UUID_FACTURA,NUM_VISIBLE FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
                $link=InvoicePaymentLinkService::one($db,'SELECT * FROM invoice_payment_link WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
                $intent=(new RedsysPaymentIntentRepository())->findByDsOrder($db,$order,true);
                $note=$this->notifications->findByDsOrder($db,$order,true);
                $amount=InvoicePaymentLinkService::expectedAmount($snapshot);
                $hash=new PayloadIdempotencyValidator();
                if(!$f||!$link||!$intent||!$note||$link['DS_ORDER']!==$order||!in_array($link['STATE'],['PENDING','SETTLED'],true)
                    ||$link['PUBLIC_ID']!==($snapshot['public_id']??null)||(int)$link['VERSION_NO']!==($snapshot['link_version']??null)
                    ||$hash->calculateHash(json_decode($link['SCOPE_JSON'],true,32,JSON_THROW_ON_ERROR))!==$hash->calculateHash($scope)
                    ||$intent['SOURCE_TYPE']!==$this->sourceType()||$intent['SOURCE_ID']!==$invoice||$intent['IDPAG']!==null
                    ||$intent['CURRENCY']!=='EUR'||$intent['EXPECTED_AMOUNT']!==$amount||$intent['STATUS']!=='PENDING'
                    ||$hash->calculateHash(json_decode($intent['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR))!==$hash->calculateHash($snapshot)
                    ||$note['STATUS']!=='VALIDATED'||(int)$note['SIGNATURE_VALID']!==1||$note['IDPAG']!==null||$note['IMPORT']!==$amount
                    ||(string)$note['TERMINAL']!==(string)$intent['TERMINAL']||(string)$note['CURRENCY_CODE']!=='978')
                    throw SifException::conflict('Invoice collection does not match signed bank evidence');
                if($installment){
                    if(!InvoicePaymentLinkService::one($db,'SELECT DS_ORDER FROM redsys_signed_callback_evidence WHERE BINARY DS_ORDER=BINARY ? FOR UPDATE',[$order]))
                        throw SifException::conflict('Missing signed installment evidence');
                    (new \Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db,$order);
                }
                $date=(new ConfirmedRedsysReceiptDate())->fromNotification($note)??(string)($note['CREATED_AT']??'');
                if($date==='')throw SifException::conflict('Missing signed receipt date');
                $payload=['idempotency_key'=>'PAYMENT|REDSYS|INVOICE:'.$order,'movement_type'=>'CHARGE','method'=>'REDSYS','source_channel'=>'REDSYS',
                    'amount'=>$amount,'movement_date'=>$date,'provider_ref'=>$order,'ds_order'=>$order,'idpag'=>$shared?$scope['shared_idpag']:null,
                    'allocations'=>$shared?array_map(static fn(array $a)=>$a+['allocation_type'=>'INVOICE_PAYMENT'],$native['route']['invoice_allocations']):[['uuid_factura'=>$invoice,'amount'=>$amount,'allocation_type'=>'INVOICE_PAYMENT']], 'enrollment_allocations'=>($entity||$shared||$multiline)?[]:$plan];
                $original=(!$installment&&!$shared&&!$entity&&!$multiline)?RedsysOrdinaryInvoiceReceiptAssignment::discover($db,$scope,$intent,$note,$link,$payload):null;
                if($link['STATE']==='PENDING'){
                    $current=(new InvoicePaymentLinkScope())->readLocked($db,$this->web,$invoice,$original);
                    if(!$current['replacement_preflight_ready']||($installment&&!empty($current['installment_excluded'])))throw SifException::conflict('Invoice collection requires reconciliation');
                    InvoicePaymentLinkService::assertScope($link,$current);
                    if($shared)SharedInvoicePaymentLinkScope::assertBlocked($db,$current);
                }
                if($link['STATE']==='PENDING'){
                    $document=InvoicePaymentLinkService::documentForScope($db,$scope);
                }else{
                    // Replay reports the document originally reserved, never
                    // moves the receipt to a newer replacement.
                    $document=$scope['fiscal_document']??$invoice;
                }
                if($document!==$invoice){
                    $f=InvoicePaymentLinkService::one($db,'SELECT UUID_FACTURA,NUM_VISIBLE FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$document]);
                    if(!$f)throw SifException::conflict('Replacement fiscal document unavailable');
                }
                if($link['STATE']==='SETTLED'){
                    $receipt=InvoicePaymentLinkService::one($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE DS_ORDER=? AND BINARY DS_ORDER=BINARY ? AND ESTAT=\'CONFIRMED\' AND TIPUS_MOVIMENT=\'CHARGE\' AND IMPORT=?',[$order,$order,$amount]);
                    if(!$receipt||$receipt['UUID_PAYMENT']!==$link['UUID_PAYMENT'])throw SifException::conflict('Invoice collection replay lacks its original receipt');
                }
                if($multiline){
                    $result=Uc004MultilinePaymentOwner::charge($db,$this->payments,$payload,$plan,$this->web);
                }elseif($original!==null){
                    if($document!==$invoice)throw SifException::conflict('Original mixed TPV requires exact reserved invoice');
                    $uuid=$original->uuid($db);
                    if($link['STATE']==='PENDING'){
                        (new \Prisma\Sif\Repository\PaymentRepository(new \Prisma\Sif\Domain\UuidGenerator(),new \Prisma\Sif\Domain\PaymentStatusCalculator()))
                            ->appendOrdinaryInvoiceReceiptAssignment($db,$original);
                    }else{
                        (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$uuid);
                    }
                    $result=['ok'=>true,'idempotency_reused'=>$link['STATE']==='SETTLED','reconciled_existing'=>true,'uuid_payment'=>$uuid];
                }else $result=$this->payments->registerPaymentInTransaction($db,$payload,function(PDO $tx,array $command,array $created)use($plan,$amount,$entity,$scope,$shared,$native,$order):void{
                    if($shared){
                        (new SharedReceiptFundPersistenceService())->persist($tx,$created['uuid_payment'],$order,$native['route'],$native['coverage'],$native['attributions'],$native['payer'],null,$scope['uuid_operation']);
                        return;
                    }
                    if($entity){
                        $member=$scope['members'][0];
                        $case=(new UsocCaseReconciler(new \Prisma\Sif\Repository\UsocFinancingCaseRepository(new \Prisma\Sif\Domain\UuidGenerator())))->reconcile($tx,$member['id_insc'],$member['idpag']);
                        if(InvoicePaymentLinkService::rows($tx,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? FOR UPDATE',[$created['uuid_payment']]))throw SifException::conflict('USOC entity payment must not fund student enrollment');
                        if(($case['UUID_CASE']??null)!==$scope['case_uuid']||($case['STATUS']??null)!=='FINANCING_RECONCILED')throw SifException::conflict('USOC entity settlement did not reconcile');
                        return;
                    }
                    $allocated=$this->funds->allocate($tx,$command,$created,true);
                    if(($allocated['count']??0)!==count($plan)||($allocated['amount']??null)!==$amount)throw SifException::conflict('Invoice member allocation failed');
                    (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($tx,$created['uuid_payment']);
                });
                $payment=$result['uuid_payment'];
                if($link['STATE']==='PENDING'){
                    if(($result['idempotency_reused']??null)!==false)throw SifException::conflict('Existing receipt without invoice link custody');
                    InvoicePaymentLinkService::execute($db,"UPDATE invoice_payment_link SET STATE='SETTLED',UUID_PAYMENT=? WHERE UUID_FACTURA=? AND STATE='PENDING' AND DS_ORDER=?",[$payment,$invoice,$order],1);
                    InvoicePaymentLinkService::event($db,$invoice,(int)$link['VERSION_NO'],'SETTLE','REDSYS_WORKER');
                }elseif($payment!==$link['UUID_PAYMENT']||($result['idempotency_reused']??null)!==true)throw SifException::conflict('Invoice settlement replay changed');
                $checkpoint();if(!$db->commit())throw SifException::unavailable('Invoice payment commit uncertain');
                return $result+['uuid_factura'=>$invoice,'num_visible'=>$f['NUM_VISIBLE'],'fiscal_document'=>$document,'no_new_invoice'=>true,'invoice_allocations'=>$payload['allocations'], 'invoice_collection_idpags'=>array_column($scope['members'],'idpag','id_insc'),'invoice_collection_kind'=>$scope['kind']??'ORDINARY','shared_invoice_collection'=>$shared?['source_type'=>$scope['kind'],'uuid_operation'=>$scope['uuid_operation'],'idpag'=>$scope['shared_idpag'],'ds_order'=>$order,'movement_date'=>$date]:null];
            }finally{if($db->inTransaction())$db->rollBack();}
        }));
    }
    public static function plan(array $scope):array
    {
        if(($scope['kind']??null)===GiftInvoiceLinkScope::KIND)return GiftInvoiceLinkScope::plan($scope);
        if(($scope['kind']??null)===Uc004MultilineInvoiceLinkScope::KIND)return Uc004MultilineInvoiceLinkScope::plan($scope);
        $total=$scope['pending_cents']??null;$members=$scope['members']??null;$invoice=$scope['uuid_factura']??null;
        if(!is_int($total)||$total<=0||$total>999999999999||!is_array($members)||!array_is_list($members)||count($members)<1||count($members)>200||!is_string($invoice))throw SifException::conflict('Invalid frozen invoice collection plan');
        $sum=0;$plan=[];$last=0;$idpags=[];$lineIds=[];$paid=0;$shared=SharedInvoicePaymentLinkScope::isShared($scope);
        if($shared&&(!is_int($scope['shared_idpag']??null)||$scope['shared_idpag']<1||count($members)<2||!is_int($scope['issue_order']??null)||$scope['issue_order']<1||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',(string)($scope['uuid_operation']??''))||!preg_match('/^NIF:[A-Z0-9]{1,30}$/D',(string)($scope['recipient_key']??''))))throw SifException::conflict('Invalid shared frozen invoice scope');
        foreach($members as $m){$id=$m['id_insc']??null;$idpag=$m['idpag']??null;$pending=$m['pending_cents']??null;
            if(!is_int($id)||$id<=$last||!is_int($idpag)||$idpag<1||(!$shared&&isset($idpags[$idpag]))||($shared&&$idpag!==$scope['shared_idpag'])||!is_int($pending)||$pending<0||$pending>$total-$sum||!is_int($m['line_id']??null)||$m['line_id']<1||($shared&&($scope['shared_native']??false)!==true&&isset($lineIds[$m['line_id']])))throw SifException::conflict('Invalid frozen invoice member');
            if($shared){
                $before=$m['shared_paid_before_cents']??0;
                if(!is_int($before)||$before<0||$before>999999999999-$total-$paid||($pending===0&&$before===0))
                    throw SifException::conflict('Invalid frozen shared prior member funds');
                $paid+=$before;
            }
            $last=$id;$lineIds[$m['line_id']]=true;$idpags[$idpag]=true;$sum+=$pending;
            if($pending>0)$plan[]=['uuid_factura'=>$invoice,'id_insc'=>$id,'amount'=>InvoicePaymentLinkService::money($pending)];
        }
        if($shared){
            $prior=$scope['shared_prior_receipts']??[];
            if(!is_array($prior)||!array_is_list($prior)||count($prior)>200||(($scope['shared_native']??false)===true?($paid>0&&$prior===[]):(($paid>0)!==($prior!==[]))))
                throw SifException::conflict('Missing shared original receipt identities');
            $lastReceipt='';foreach($prior as $uuid){
                if(!is_string($uuid)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$uuid)||strcmp($uuid,$lastReceipt)<=0)
                    throw SifException::conflict('Invalid shared original receipt identities');
                $lastReceipt=$uuid;
            }
        }
        if($sum!==$total)throw SifException::conflict('Invoice amount not conserved');
        if(($scope['shared_native']??false)===true&&!isset($scope['shared_invoices'],$scope['shared_lines']))throw SifException::conflict('Native shared scope requires complete fiscal graph');
        if(array_key_exists('shared_invoices',$scope)||array_key_exists('shared_lines',$scope)){
            if(!$shared)throw SifException::conflict('Foreign shared coverage graph');
            return SharedInvoicePaymentLinkScope::multiPlan($scope);
        }
        if(!$shared&&isset($scope['kind'])&&($scope['kind']!==UsocEntityInvoiceLinkScope::KIND||count($plan)!==1||!is_string($scope['case_uuid']??null)||!is_string($scope['student_invoice']??null)||$scope['student_invoice']===$invoice))throw SifException::conflict('Invalid USOC entity plan');
        return $plan;
    }
}

