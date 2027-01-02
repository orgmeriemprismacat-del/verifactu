<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocFinancingCaseRepository;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/** Invoice-account owner for UC013 entity refunds in qualified DEV transition.
 * Does not execute a transfer at the bank and never writes an enrollment lot.
 * Existing historical entity lots need explicit reconciliation, not duplication. */
final class UsocEntityRefundOwner
{
    private static ?array $active=null;

    private static ?array $verifiedTransferRefund=null;

    public static function selected():bool
    {
        return getenv('SIF_ENV')==='development' && ManualLinkedRuntime::fenceRequested();
    }

    /** Close generic UC028/manual REFUND bypass in qualified transition.
     * The capability exists only while the owner calls the normal writer. */
    public static function assertRoute(PDO $db,array $payload,bool $reassignedOnly=false):void
    {
        if(Fac044UsocEntityTransfer::owns($db,$payload)||!self::selected())return;
        $refund=strtoupper((string)($payload['movement_type']??''))==='REFUND';
        foreach($payload['allocations']??[] as $part){
            $uuid=$part['uuid_factura']??null;if(!is_string($uuid)||trim($uuid)==='')continue;
            $uuid=trim($uuid);
            $case=(new UsocFinancingCaseRepository(new UuidGenerator()))->findByEntityInvoice($db,$uuid);
            if(!$refund){
                if($case!==null)self::need(!Fac044UsocEntityTransfer::hasEvents($db,$uuid));
                continue;
            }
            if($case===null){
                if($reassignedOnly)continue;
                $related=InvoicePaymentLinkService::rows($db,"SELECT SOURCE_ID FROM fact_rels WHERE UUID_FACTURA=? AND RELATION_TYPE='USOC_ENTITY' LIMIT 1",[$uuid]);
                if($related===[])continue;
            }
            if(Fac044UsocEntityTransfer::hasEvents($db,$uuid)){
                self::need(self::$verifiedTransferRefund===[$db,$uuid,$payload['idempotency_key']??null,$payload['amount']??null]
                    &&self::$active===[$db,$uuid]&&count($payload['allocations'])===1
                    &&!array_key_exists('source_enrollment_id',$payload)&&$part['allocation_type']==='INVOICE_REFUND'
                    &&$part['amount']===$payload['amount']);
            }elseif($reassignedOnly)continue;
            ManualLinkedRuntime::assertCoherentFence();
            self::need((self::$active===[$db,$uuid]&&count($payload['allocations'])===1
                &&!array_key_exists('source_enrollment_id',$payload))||Fac044SpecialistReceipt::owns($db,$uuid,$payload));
        }
    }

    private static function need(bool $ok):void
    {
        if(!$ok)throw SifException::conflict('USOC entity refund requires independent invoice account reconciliation');
    }

    /** Exact confirmed single-invoice entries; no cross-payer compensation or
     * historical refund may silently become the student's money. */
    public static function available(int $total,array $entries):int
    {
        self::need($total>0&&$total<=999999999999);
        $charged=0;$refunded=0;$seen=[];
        foreach($entries as $entry){
            $uuid=$entry['UUID_PAYMENT']??null;
            $kind=$entry['TIPUS_MOVIMENT']??null;
            $type=$entry['TIPUS_ASSIGNACIO']??null;
            $cents=DecimalAmount::cents($entry['IMPORT_ASSIGNAT']??'');
            self::need(is_string($uuid)&&$uuid!==''&&!isset($seen[$uuid])
                &&($entry['ESTAT']??null)==='CONFIRMED'
                &&array_key_exists('IDPAG',$entry)&&$entry['IDPAG']===null
                &&(int)($entry['ALLOCATION_COUNT']??0)===1&&(int)($entry['FUND_COUNT']??-1)===0
                &&$cents>0&&$cents===DecimalAmount::cents($entry['IMPORT']??''));
            $seen[$uuid]=true;
            if($kind==='CHARGE'&&$type==='INVOICE_PAYMENT'){
                self::need($charged<=999999999999-$cents);$charged+=$cents;
            }elseif($kind==='REFUND'&&$type==='INVOICE_REFUND'){
                self::need($refunded<=999999999999-$cents);$refunded+=$cents;
            }else self::need(false);
        }
        self::need($charged<=$total&&$refunded<=$charged);
        return $charged-$refunded;
    }

    public static function lockedAvailable(PDO $db,int $id,string $invoice):int
    {
        return self::lockedAccount($db,$id,$invoice)['available_cents'];
    }

    /** Evidence for the independent FAC044 account, not an enrollment lot. */
    public static function lockedAccount(PDO $db,int $id,string $invoice):array
    {
        self::need(self::selected()&&ManualLinkedRuntime::fenceEnabled()&&$db->inTransaction()&&$id>0);
        (new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$id);
        $case=(new UsocFinancingCaseRepository(new UuidGenerator()))->findByEntityInvoice($db,$invoice,true);
        self::need(is_array($case)&&(int)$case['ID_INSC']===$id&&$case['UUID_ENTITY_INVOICE']===$invoice
            &&$case['UUID_STUDENT_INVOICE']!==$invoice&&(int)$case['IDPAG']>0);
        // The entity's fiscal document/case remains the sole owner. If the
        // student leg is grouped, validate just its signed quota, not its
        // entire invoice balance or any free line.
        Uc004MultilineUsocQuota::student($db,$case);
        $header=InvoicePaymentLinkService::one($db,'SELECT TOTAL,TIPUS_FACTURA,TIPUS_SERIE,ESTAT_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        self::need(is_array($header)&&$header['TIPUS_FACTURA']==='F1'&&$header['TIPUS_SERIE']==='A'
            &&in_array($header['ESTAT_FACTURA'],['ISSUED','RECTIFIED'],true)
            &&DecimalAmount::cents($header['TOTAL'])===DecimalAmount::cents($case['ENTITY_AMOUNT']));
        $rels=InvoicePaymentLinkService::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,RELATION_TYPE,VISIBLE_ALUMNE FROM fact_rels WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        self::need(count($rels)===1&&UsocEntityInvoiceLinkScope::matchesRelation($rels[0],$id,(int)$case['IDPAG']));
        $frozen=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($db,$invoice);
        $fr=$frozen['payload']['relations']??null;
        self::need(is_array($fr)&&count($fr)===1&&UsocEntityInvoiceLinkScope::matchesRelation(array_change_key_case($fr[0],CASE_UPPER),$id,(int)$case['IDPAG'])
            &&DecimalAmount::cents($frozen['payload']['totals']['total']??'')===DecimalAmount::cents($header['TOTAL']));
        InvoicePaymentReservationGuard::assertAvailable($db,$invoice);
        // Any historical enrollment source or consumer for this invoice is
        // a reconciliation case, even if its net balance happens to be zero.
        self::need(InvoicePaymentLinkService::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_FACTURA=? LIMIT 1 FOR UPDATE',[$invoice])===[]);
        $entries=InvoicePaymentLinkService::rows($db,"SELECT p.UUID_PAYMENT,p.ESTAT,p.TIPUS_MOVIMENT,p.IMPORT,p.IDPAG,
            a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,
            (SELECT COUNT(*) FROM payment_allocation b WHERE b.UUID_PAYMENT=p.UUID_PAYMENT) AS ALLOCATION_COUNT,
            (SELECT COUNT(*) FROM enrollment_fund_movement m WHERE m.UUID_PAYMENT=p.UUID_PAYMENT) AS FUND_COUNT
            FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT
            WHERE a.UUID_FACTURA=? ORDER BY a.ID FOR UPDATE",[$invoice]);
        $transfer=Fac044UsocEntityTransfer::posted($db,$invoice);
        $cash=[];$compensated=0;$applications=[];$returned=[];
        if($transfer!==null){
            $available=$transfer['remaining'];
        }else{
            foreach($entries as $entry){
                if($entry['TIPUS_MOVIMENT']==='COMPENSATION'){
                    $proof=IndependentInvoiceCompensationOwner::prior($db,$entry['UUID_PAYMENT']);
                    self::need($proof['kind']==='USOC_ENTITY'&&$proof['case']===$case['UUID_CASE']&&$proof['invoice']===$invoice
                        &&$proof['cents']===DecimalAmount::cents($entry['IMPORT_ASSIGNAT']));
                    $compensated+=$proof['cents'];$applications[$proof['payment']]=$proof;
                }elseif($entry['TIPUS_MOVIMENT']==='REFUND'&&($returns=IndependentInvoiceRefundLedger::forInvoice($db,$entry['UUID_PAYMENT'],$invoice))!==[]){
                    $direct=0;$sum=0;
                    foreach($returns as $return){
                        $app=$return['application'];$sum+=$return['cents'];
                        if($app===null){
                            self::need(($return['part']['usoc_entity_account']??null)===true
                                &&$return['part']['source_enrollment_id']===$id
                                &&$return['part']['owner_ref']==='NIF:'.strtoupper(trim($frozen['payload']['billing']['nif'])));
                            $direct+=$return['cents'];
                        }else{
                            self::need($app['invoice']===$invoice&&$app['kind']==='USOC_ENTITY'&&$app['case']===$case['UUID_CASE']);
                            $returned[$app['payment']]=($returned[$app['payment']]??0)+$return['cents'];
                        }
                    }
                    self::need($sum===DecimalAmount::cents($entry['IMPORT_ASSIGNAT']));
                    // V3 has already proved the full external receipt and absence
                    // of enrollment funds for this root. Only the cash slice
                    // participates in the independent cash account.
                    if($direct>0)$cash[]=array_replace($entry,['IMPORT'=>RefundRegistrationSourceResolver::amount($direct),
                        'IMPORT_ASSIGNAT'=>RefundRegistrationSourceResolver::amount($direct),'ALLOCATION_COUNT'=>1,'FUND_COUNT'=>0]);
                }else $cash[]=$entry;
            }
            foreach($returned as $pay=>$cents){
                self::need(isset($applications[$pay])&&$cents<=$applications[$pay]['cents']);
            }
            $compensated-=array_sum($returned);
            $available=self::available(DecimalAmount::cents($header['TOTAL']),$cash);
        }
        self::need($available+$compensated<=DecimalAmount::cents($header['TOTAL']));
        return ['enrollment_id'=>$id,'idpag'=>(int)$case['IDPAG'],'financing_case'=>$case['UUID_CASE'],
            'invoice_uuid'=>$invoice,'invoice_hash'=>$frozen['record']['hash'],'total_cents'=>DecimalAmount::cents($header['TOTAL']),
            'available_cents'=>$available,'compensated_cents'=>$compensated,'paid_cents'=>$available+$compensated,
            'entries'=>$entries,'document'=>$frozen,'applications'=>$applications,'indirect_returns'=>$returned,'entity_transfer'=>$transfer];
    }

    /** Only the FAC044 invoice-account terminal may supply a verified receipt.
     * The caller commits the exact case journal in this same transaction. */
    public static function registerVerified(PDO $db,int $id,string $invoice,array $evidence,string $caseId):array
    {
        $account=self::lockedAccount($db,$id,$invoice);
        $scope=UsocEntityPendingRefund::receiptScope($account,$evidence);
        $amount=$scope['cents'];$app=$scope['application'];
        self::need(self::$active===null && $amount>0 && $amount<=$account['paid_cents']);
        if($app!==null){
            IndependentInvoiceRefundLedger::assertTpvOrigin($db,$evidence);
            IndependentInvoiceRefundLedger::assertBacking($db,$app,$scope['part']);
        }
        $writer=new PaymentService(new TransactionRunner($db),new PaymentPayloadValidator(),
            new \Prisma\Sif\Repository\PaymentRepository(new UuidGenerator(),new \Prisma\Sif\Domain\PaymentStatusCalculator()));
        $key='FAC044|USOC|'.hash('sha256',$caseId.'|'.$evidence['evidence_id']);
        if(isset($account['entity_transfer']))self::$verifiedTransferRefund=[$db,$invoice,$key,$evidence['amount']];
        self::$active=[$db,$invoice];
        try {
            $result=$writer->registerPaymentInTransaction($db,[
                'idempotency_key'=>$key,
                'movement_type'=>'REFUND','method'=>$evidence['method'],'source_channel'=>'INTRANET',
                'amount'=>$evidence['amount'],'movement_date'=>$evidence['settled_at'],
                'provider_ref'=>$evidence['external_refund_id'],'reference'=>$evidence['reference'],'bank'=>$evidence['bank'],
                'allocations'=>[['uuid_factura'=>$invoice,'amount'=>$evidence['amount'],'allocation_type'=>'INVOICE_REFUND']],
                'notes'=>'FAC044 USOC entity verified external refund',
            ]);
        } finally {self::$active=null;self::$verifiedTransferRefund=null;}
        self::need(($result['ok']??false)===true&&!($result['idempotency_reused']??true));
        $uuid=$result['uuid_payment'];
        if($app!==null)IndependentInvoiceRefundLedger::append($db,$uuid,$app,$amount,$evidence,$caseId);
        // Reassigned receipts are reconciled by the terminal immediately after
        // appending the origin binding, within the same transaction.
        if(!isset($account['entity_transfer'])){
            $after=self::lockedAccount($db,$id,$invoice);
            self::need($after['paid_cents']===$account['paid_cents']-$amount
                &&$after['available_cents']===$account['available_cents']-($app===null?$amount:0)
                &&$after['compensated_cents']===$account['compensated_cents']-($app!==null?$amount:0));
        }
        $payment=InvoicePaymentLinkService::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$uuid]);
        self::need(is_array($payment)&&$payment['PROVIDER_REF']===$evidence['external_refund_id']
            &&$payment['REFERENCIA_BANCARIA']===$evidence['reference']&&$payment['BANK_NAME']===$evidence['bank']
            &&$payment['DATA_MOVIMENT']===$evidence['settled_at']&&$payment['METODE']===$evidence['method']);
        foreach ([['PROVIDER_REF|'.$evidence['external_refund_id']],
            ['BANK_REFERENCE|'.$evidence['reference'],'BANK_REF|'.$evidence['reference']]] as $keys) {
            $rows=InvoicePaymentLinkService::rows($db,'SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY IN ('.implode(',',array_fill(0,count($keys),'?')).') FOR UPDATE',$keys);
            self::need($rows!==[]);
            foreach($rows as $row)self::need($row['UUID_PAYMENT']===$uuid);
        }
        return $result;
    }

    public static function register(PDO $db,ManualRefundService $writer,int $id,string $invoice,array $input):array
    {
        foreach(['source_enrollment_id','id_insc_origin','id_insc_origen'] as $key)self::need(!array_key_exists($key,$input));
        self::need(is_string($input['idempotency_key']??null)&&trim($input['idempotency_key'])!==''
            &&is_string($input['reference']??null)&&trim($input['reference'])!=='');
        $run=static function(PDO $tx)use($writer,$id,$invoice,$input):array{
            $available=self::lockedAvailable($tx,$id,$invoice);
            self::need(InvoicePaymentLinkService::rows($tx,'SELECT case_id FROM pending_refund_case WHERE origin_key=? FOR UPDATE',[hash('sha256','UC013|ENTITY|'.$invoice,true)])===[]);
            $amount=DecimalAmount::cents($input['amount']);
            self::need($amount>0&&$amount<=$available);
            self::need(self::$active===null);
            self::$active=[$tx,$invoice];
            try{$result=$writer->registerByUuid($tx,$invoice,$input);}
            finally{self::$active=null;}
            // UC013 returns a recorded REFUND, not a transfer executed or bank-confirmed.
            self::need(($result['ok']??false)===true&&!($result['idempotency_reused']??true)
                &&self::lockedAvailable($tx,$id,$invoice)===$available-$amount);
            return $result;
        };
        return $db->inTransaction()?$run($db):(new TransactionRunner($db))->run($run);
    }
}
