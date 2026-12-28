<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository as Links;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository as Coverage;

/** Transfer the fiscal completion of an already materialised, signed TPV receipt
 * to the existing historical workspace. Never take a live worker's lease,
 * recreate its CHARGE, change its payment hash or pretend the worker ran.
 * The queue terminal result is committed with the original fiscal allocation. */
final class ManualHistoricalTpvHandoff
{
    public const TERMINAL_RELEASED=false;
    public const RESOURCE='MANUAL_HISTORICAL_TPV_HANDOFF';

    public static function enabled(array $config):bool
    {
        return ((self::TERMINAL_RELEASED&&($config['env']??null)==='development'&&getenv('SIF_ENV')==='development')||ManualLinkedRuntime::writeEnabled('TPV',$config))
            &&getenv('SIF_MANUAL_TPV_QUEUE_RECOVERY_ENABLED')==='1'
            &&SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled();
    }

    /** Frozen owner and original recorded receipt, not a new payment intent. */
    public static function proof(array $scope,array $intent,array $notification,array $signed,array $payment,?array $job,array $existing,bool $ackOnly=false):array
    {
        $order=$intent['DS_ORDER']??'';
        $e=ManualWorkspaceTpvRecovery::evidence($scope,$intent,$notification,$signed,$order);
        if(!Links::uuid($payment['UUID_PAYMENT']??null)||($payment['DS_ORDER']??null)!==$order
            ||($payment['METODE']??null)!=='REDSYS'||($payment['TIPUS_MOVIMENT']??null)!=='CHARGE'
            ||($payment['ESTAT']??null)!=='CONFIRMED'||(string)($payment['IDPAG']??'')!==(string)$e['idpag']
            ||($payment['IMPORT']??null)!==$e['amount']||!preg_match('/^[a-f0-9]{64}$/D',(string)($payment['PAYLOAD_HASH']??'')))
            throw SifException::conflict('Original signed TPV charge differs');
        $allocated=0;
        foreach($existing as $a){
            if(!Links::uuid($a['UUID_FACTURA']??null)||!in_array($a['TIPUS_ASSIGNACIO']??null,['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true))
                throw SifException::conflict('Original TPV allocation is not a fiscal receipt');
            $n=ManualLinkedSettlementPolicy::cents($a['IMPORT_ASSIGNAT']??null);
            if($n<=0)throw SifException::conflict('Invalid original TPV assignment');
            $allocated+=$n;
        }
        if($allocated>ManualLinkedSettlementPolicy::cents($e['amount']))
            throw SifException::conflict('Original TPV charge overallocated');
        if($job!==null){
            if(!in_array($job['STATUS']??null,$ackOnly?['INCIDENT','QUEUED','RETRY']:['INCIDENT'],true)||!Links::uuid($job['UUID_JOB']??null)
                ||($job['UUID_INTENT']??null)!==$e['uuid_intent']||(int)($job['NOTIFICATION_ID']??0)!==$e['notification_id']
                ||(int)($job['ID']??0)<1||(int)($job['ATTEMPTS']??-1)<(($ackOnly&&$job['STATUS']==='QUEUED')?0:1))
                throw SifException::conflict('Original TPV task is not a terminal incident');
            foreach(['LOCKED_AT','LOCKED_BY','RESULT_JSON','PROCESSED_AT'] as $field)
                if(!array_key_exists($field,$job)||$job[$field]!==null)throw SifException::conflict('Original TPV task already has a lease or result');
            if(($job['UUID_PAYMENT']??null)!==null&&$job['UUID_PAYMENT']!==$payment['UUID_PAYMENT'])
                throw SifException::conflict('Original TPV task refers to a foreign payment');
            if(($job['UUID_FACTURA']??null)!==null&&!in_array($job['UUID_FACTURA'],array_column($existing,'UUID_FACTURA'),true))
                throw SifException::conflict('Original TPV task refers to a foreign invoice');
        }
        $snapshot=json_decode($intent['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);
        $operation=$snapshot['operation']['uuid']??null;
        if(!Links::uuid($operation))throw SifException::conflict('Original TPV commercial owner unavailable');
        $billing=$snapshot['confirmed_billing']??null;
        if(!is_array($billing)){
            $builder=match($scope['kind']){
                'CURS'=>new LegacyCourseInvoicePayloadBuilder(),
                'PACK'=>new LegacyPackInvoicePayloadBuilder(),
                'GRUP'=>new LegacyGroupInvoicePayloadBuilder(),
                default=>throw SifException::conflict('TPV fiscal owner unsupported')};
            $billing=$builder->build($snapshot)['billing'];
        }
        $recipient=Coverage::billingIdentity($billing);
        if($scope['kind']==='GRUP'&&(string)$intent['SOURCE_ID']!=='IDPAG:'.$scope['idpag'].'|PAID_BEFORE:'.ManualLinkedSettlementPolicy::cents($snapshot['payment']['paid_before']??null))
            throw SifException::conflict('Original group TPV event differs');
        $contract=$snapshot['payment']['contract_total']??$snapshot['payment']['total']??$scope['net'];
        if(ManualLinkedSettlementPolicy::cents($contract)!==ManualLinkedSettlementPolicy::cents($scope['net']))
            throw SifException::conflict('Original TPV contract differs from selected purchase');
        // The signed provider day must not contradict the recorded receipt.
        $day=(new ConfirmedRedsysReceiptDate())->fromNotification($notification);
        $receiptDay=InvoiceOperationDate::fromVerifiedManualAdvance($payment['DATA_MOVIMENT']);
        if($day!==null&&substr($day,0,10)!==$receiptDay)
            throw SifException::conflict('Original TPV receipt date differs');
        return $e+['order'=>$order,'uuid_operation'=>$operation,'uuid_payment'=>$payment['UUID_PAYMENT'],
            'payment_hash'=>$payment['PAYLOAD_HASH'],'family_payment_ids'=>[$payment['UUID_PAYMENT']],'recipient_identity'=>$recipient,'contract_total'=>$scope['net'],'receipt_day'=>$receiptDay,
            'signed_receipt_date'=>$day,'job_id'=>$job===null?null:(int)$job['ID'],
            'uuid_job'=>$job['UUID_JOB']??null,'job_status'=>$job['STATUS']??null,'attempts'=>$job===null?null:(int)$job['ATTEMPTS'],
            'job_updated_at'=>$job['UPDATED_AT']??null,'job_payment'=>$job['UUID_PAYMENT']??null,'job_invoice'=>$job['UUID_FACTURA']??null,'prior_allocated_cents'=>$allocated];
    }

    /** Links to the same frozen original commercial event. */
    public static function assertOperation(array $proof,array $op,bool $ackOnly=false):void
    {
        if(($op['UUID_OPERATION']??null)!==$proof['uuid_operation']||($op['CURRENCY']??null)!=='EUR'
            ||!in_array($op['STATUS']??null,['READY_FOR_PAYMENT','INTENT_CREATED','PAID','INVOICED','COMPLETED'],true)
            ||(!in_array($op['UUID_PAYMENT']??null,[null,'',...($proof['type']==='CURS'&&!$ackOnly?[$proof['uuid_payment']]:$proof['family_payment_ids'])],true)))
            throw SifException::conflict('Original TPV operation changed');
        if($proof['type']==='CURS'){
            $scope=(new CourseCommercialReceiptScope())->resolve($op,$proof['member_ids'][0],$proof['idpag'],$proof['amount']);
            $intentMatches=($op['UUID_INTENT']??null)===$proof['uuid_intent']
                ||($ackOnly&&($op['SOURCE_TYPE']??null)==='CURS'
                    &&in_array($op['UUID_INTENT']??null,$proof['family_operation_intent_ids']??[],true));
            if($scope['contract_total']!==$proof['contract_total']||!$intentMatches)
                throw SifException::conflict('Original TPV course event differs');
        }else{
            $prefix='IDPAG:'.$proof['idpag'];
            if(ManualLinkedSettlementPolicy::cents($op['NET_AMOUNT']??null)!==ManualLinkedSettlementPolicy::cents($proof['contract_total']))
                throw SifException::conflict('Original shared TPV commercial total differs');
            if(($proof['type']==='PACK'&&(($op['SOURCE_TYPE']??null)!=='PACK_PAYMENT'||!str_starts_with((string)($op['SOURCE_ID']??''),$prefix.'|PACK:')))
                ||($proof['type']==='GRUP'&&(($op['SOURCE_TYPE']??null)!=='GRUP_INVOICE'||($op['SOURCE_ID']??null)!==$prefix)))
                throw SifException::conflict('Original TPV shared event differs');
        }
    }

    public static function withOrder(PDO $db,?array $proof,callable $fn):mixed
    {
        if($proof===null)return $fn();
        $lock=RedsysOrderCriticalSection::acquire($db,$proof['order']);
        try{return $fn();}finally{RedsysOrderCriticalSection::release($db,$lock);}
    }

    /** Build the original course fiscal lines, prorated on covered (not
     * merely collected) amount. No payment block or new receipt identity. */
    public static function coursePayload(array $proof,array $snapshot,array $ev,array $recipient):array
    {
        $snapshot['payment']['amount']=$ev['new_amount'];
        $snapshot['payment']['paid_before']=$ev['fiscal_before'];
        $payload=(new LegacyCourseInvoicePayloadBuilder())->build($snapshot);
        if(Coverage::billingIdentity($payload['billing'])!==Coverage::billingIdentity($recipient))
            throw SifException::conflict('Original TPV fiscal recipient differs; use rectification if applicable');
        $payload['billing']=$recipient;
        foreach($payload['lines'] as &$line)if(($line['source_type']??null)==='INSCRIPCIO')
            $line['concept']='Curs '.trim((string)$snapshot['course']['NOM_CURS']);
        unset($line);
        $start=InvoiceOperationDate::fromVerifiedManualAdvance($snapshot['course']['DATAI']);
        if($proof['receipt_day']<$start){
            if($proof['signed_receipt_date']===null)throw SifException::conflict('Original TPV advance lacks signed receipt date');
            $payload['operation_date']=InvoiceOperationDate::fromConfirmedAdvance($proof['signed_receipt_date']);
        }
        if(isset($payload['payment'])||$payload['totals']['total']!==$ev['new_amount']
            ||($payload['uuid_operation']??null)!==$proof['uuid_operation'])
            throw SifException::conflict('Original TPV course fiscal amount differs');
        return $payload;
    }

    /** Fiscal receipt link classification is shared with the canonical
     * course projections; existing invoice collection is not new coverage. */
    public static function result(array $proof,array $plan,?string $newInvoice,?string $newClassification):array
    {
        $sum=0;$seen=[];$rows=[];
        foreach($plan as $a){
            $f=$a['uuid_factura']??null;$n=$a['amount_cents']??null;
            if(!Links::uuid($f)||!is_int($n)||$n<=0||isset($seen[$f]))throw SifException::conflict('Invalid TPV fiscal completion');
            $seen[$f]=true;$sum+=$n;
            $rows[]=['uuid_factura'=>$f,'amount'=>ManualLinkedSettlementPolicy::money($n),
                'fiscal_type'=>$f===$newInvoice?($newClassification??'INSTALLMENT_INVOICE'):'INVOICE_COLLECTION'];
        }
        if($rows===[]||$sum!==ManualLinkedSettlementPolicy::cents($proof['amount'])||($newInvoice!==null&&!isset($seen[$newInvoice])))
            throw SifException::conflict('TPV fiscal completion does not conserve original charge');
        usort($rows,static fn($a,$b)=>strcmp($a['uuid_factura'],$b['uuid_factura']));
        $primary=$newInvoice??$rows[0]['uuid_factura'];
        return ['ok'=>true,'status'=>'PROCESSED','completion_mode'=>'MANUAL_HISTORICAL_FISCAL',
            'uuid_factura'=>$primary,'uuid_payment'=>$proof['uuid_payment'],'invoice_allocations'=>$rows,
            'fiscal_payment_type'=>$newInvoice===null?'INVOICE_COLLECTION':($newClassification??'INSTALLMENT_INVOICE'),
            'idempotency_reused'=>true,'payment_registered'=>false];
    }

    /** Atomic terminal handoff. No status is asserted before fiscal and
     * economic ledgers are independently revalidated in this transaction. */
    public static function complete(PDO $db,array $config,array $proof,array $plan,?string $invoice,?string $classification,string $command,array $actor):array
    {
        if(!self::enabled($config)||!$db->inTransaction()||!Links::uuid($command))
            throw SifException::unavailable('Manual historical TPV handoff disabled');
        $p=ManualHistoricalFiscalEvidence::rows($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$proof['uuid_payment']],1)[0]??null;
        if(!$p||$p['PAYLOAD_HASH']!==$proof['payment_hash']||$p['DS_ORDER']!==$proof['order']||$p['IMPORT']!==$proof['amount'])
            throw SifException::conflict('Original TPV payment changed before handoff');
        $i=(new RedsysPaymentIntentRepository())->findByDsOrder($db,$proof['order'],true);
        $n=(new RedsysNotificationRepository())->findByDsOrder($db,$proof['order'],true);
        (new RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db,$proof['order']);
        if(!$i||!$n||$i['UUID_INTENT']!==$proof['uuid_intent']||hash('sha256',$i['SNAPSHOT_JSON'])!==$proof['snapshot_hash']
            ||(int)$n['ID']!==$proof['notification_id']||$n['PAYLOAD_HASH']!==$proof['signed_hash'])
            throw SifException::conflict('Original TPV bank proof changed before handoff');
        (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$proof['uuid_payment']);
        $result=self::result($proof,$plan,$invoice,$classification);
        $actual=ManualWorkspaceHistoricalReceiptCommand::allocations(ManualHistoricalFiscalEvidence::rows($db,
            'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID FOR UPDATE',[$proof['uuid_payment']]));
        if($actual!==$plan)throw SifException::conflict('Original TPV complete allocation no longer matches approved plan');
        foreach($result['invoice_allocations'] as $a){
            $f=ManualHistoricalFiscalEvidence::rows($db,"SELECT NUM_VISIBLE,TOTAL FROM factura WHERE UUID_FACTURA=? AND TIPUS_FACTURA='F1' AND ESTAT_FACTURA='ISSUED'
                AND EXISTS (SELECT 1 FROM factura_registres x WHERE x.UUID_FACTURA=factura.UUID_FACTURA AND x.TIPUS_REGISTRE='ALTA') FOR UPDATE",[$a['uuid_factura']],1)[0]??null;
            if(!$f||ManualLinkedSettlementPolicy::cents($a['amount'])>ManualLinkedSettlementPolicy::cents($f['TOTAL']))
                throw SifException::conflict('TPV fiscal terminal invoice unavailable');
            if($a['uuid_factura']===$result['uuid_factura'])$result['num_visible']=$f['NUM_VISIBLE'];
        }
        if($proof['type']==='CURS')self::courseProjection($db,$proof,$result);
        $queue=(new RedsysCallbackQueueRepository(new UuidGenerator()))->completeHistoricalFiscalHandoff($db,$config,$proof,$result);
        (new SifAuditEventRepository())->append($db,['request_id'=>$command,'correlation_id'=>$command,
            'action'=>'COMPLETE','result'=>'SUCCEEDED','resource_type'=>self::RESOURCE,'resource_id'=>$proof['uuid_payment'],
            'source_environment'=>ManualLinkedRuntime::auditEnvironment(),'source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],
            'reason_code'=>'MANUAL_HISTORICAL_TPV_FISCAL_HANDOFF','changeset'=>['proof'=>$proof,'result'=>$result,'uuid_job'=>$queue['UUID_JOB']]]);
        return $result;
    }

    public const ACK_MODE='MANUAL_EXISTING_FISCAL_ACK';
    public const ACK_RESOURCE='MANUAL_TPV_EXISTING_FISCAL_ACK';

    /** A terminal ACK describes the actual pre-existing result. No allocation
     * type is inferred from invoice order or from the current date. */
    public static function acknowledgementResult(array $proof,array $plan,array $invoices,?array $header,array $splits):array
    {
        $amounts=[];
        foreach($plan as $a){
            $f=$a['uuid_factura']??null;$n=$a['amount_cents']??null;
            if(!Links::uuid($f)||!is_int($n)||$n<=0||isset($amounts[$f])||!isset($invoices[$f])
                ||($invoices[$f]['recipient']??null)!==$proof['recipient_identity']
                ||$n>$invoices[$f]['net_cents']||!in_array($a['allocation_type']??null,['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true))
                throw SifException::conflict('Original TPV fiscal ACK has foreign or invalid coverage');
            $amounts[$f]=$n;
        }
        if($amounts===[]||array_sum($amounts)!==ManualLinkedSettlementPolicy::cents($proof['amount'])
            ||($proof['prior_allocated_cents']??null)!==array_sum($amounts))
            throw SifException::conflict('Original TPV fiscal ACK does not conserve the payment');
        if(($proof['job_invoice']??null)!==null&&!isset($amounts[$proof['job_invoice']]))
            throw SifException::conflict('Original TPV task points to foreign invoice');
        $types=[];$classification=null;
        if($proof['type']==='CURS'){
            // Native CURS completion persists the receipt header and split
            // in the same transaction as the original economic result.
            // Missing/contradictory projection is not a missing queue ACK.
            $valid=['ADVANCE','INSTALLMENT_INVOICE','FULL_PAYMENT_INVOICE','INVOICE_COLLECTION'];
            if($header===null||($header['DS_ORDER']??null)!==$proof['order']
                ||(int)($header['ID_INSC']??0)!==$proof['member_ids'][0]||(int)($header['IDPAG']??0)!==$proof['idpag']
                ||($header['UUID_PAYMENT']??null)!==$proof['uuid_payment']||!isset($amounts[$header['UUID_FACTURA']??''])
                ||($header['IMPORT']??null)!==$proof['amount']||($header['TOTAL_CONTRACTE']??null)!==$proof['contract_total']
                ||!in_array($header['FISCAL_TYPE']??null,$valid,true))
                throw SifException::conflict('Original course fiscal receipt projection is missing or inconsistent');
            $primary=$header['UUID_FACTURA'];$classification=$header['FISCAL_TYPE'];
            if(($proof['job_invoice']??null)!==null&&$proof['job_invoice']!==$primary)
                throw SifException::conflict('Original course job and fiscal primary invoice differ');
            foreach($splits as $a){
                $f=$a['UUID_FACTURA']??null;$type=$a['FISCAL_TYPE']??null;
                if(!isset($amounts[$f])||isset($types[$f])||ManualLinkedSettlementPolicy::cents($a['IMPORT_ASSIGNAT']??null)!==$amounts[$f]
                    ||$type!==($f===$primary?$classification:'INVOICE_COLLECTION'))
                    throw SifException::conflict('Original course fiscal ACK split differs');
                $types[$f]=$type;
            }
            if(count($types)!==count($amounts))throw SifException::conflict('Original course fiscal ACK split incomplete');
        }else{
            // Shared receipts do not use the CURS-only projection. Preserve
            // a known job invoice; select an actual F1 deterministically if
            // the absent ACK never recorded a primary.
            if($header!==null||$splits!==[])throw SifException::conflict('Shared TPV has a foreign course projection');
            $ids=array_keys($amounts);
            usort($ids,static fn($a,$b)=>$invoices[$a]['issue_order']<=>$invoices[$b]['issue_order']?:strcmp($a,$b));
            $primary=$proof['job_invoice']??$ids[0];
        }
        ksort($amounts,SORT_STRING);$rows=[];
        foreach($amounts as $f=>$n){
            $row=['uuid_factura'=>$f,'amount'=>ManualLinkedSettlementPolicy::money($n)];
            if(isset($types[$f]))$row['fiscal_type']=$types[$f];
            $rows[]=$row;
        }
        $r=['ok'=>true,'status'=>'PROCESSED','completion_mode'=>self::ACK_MODE,'uuid_factura'=>$primary,
            'uuid_payment'=>$proof['uuid_payment'],'invoice_allocations'=>$rows,'idempotency_reused'=>true,
            'payment_registered'=>false,'invoice_created'=>false];
        if($classification!==null)$r['fiscal_payment_type']=$classification;
        return $r;
    }

    /** Preview exact family, signed charge, immutable F1 graph and native
     * course projection. Re-run under original DS_ORDER and FLOW at confirm. */
    public static function prepareAcknowledgement(PDO $db,PDO $web,int $anchor,string $order,?array $lockedIds=null):array
    {
        $ev=ManualHistoricalReceiptFamily::read($db,$web,$anchor,['mode'=>'EXISTING','reference'=>$order],$lockedIds,true);
        $proof=$ev['tpv_handoff'];
        if($proof===null||$proof['order']!==$order)throw SifException::conflict('Original TPV ACK unavailable');
        $plan=ManualWorkspaceHistoricalReceiptCommand::allocations($ev['allocations'][$proof['uuid_payment']]??[]);
        $suffix=$lockedIds===null?'':' FOR UPDATE';
        $header=ManualHistoricalFiscalEvidence::rows($db,'SELECT DS_ORDER,ID_INSC,IDPAG,UUID_FACTURA,UUID_PAYMENT,IMPORT,TOTAL_CONTRACTE,FISCAL_TYPE
            FROM course_payment_fiscal_link WHERE DS_ORDER=?'.$suffix,[$order],1)[0]??null;
        $splits=ManualHistoricalFiscalEvidence::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,FISCAL_TYPE FROM course_payment_fiscal_allocation
            WHERE DS_ORDER=? ORDER BY UUID_FACTURA'.$suffix,[$order]);
        $result=self::acknowledgementResult($proof,$plan,$ev['invoices'],$header,$splits);
        $f=ManualHistoricalFiscalEvidence::rows($db,"SELECT NUM_VISIBLE FROM factura WHERE UUID_FACTURA=? AND TIPUS_FACTURA='F1' AND ESTAT_FACTURA='ISSUED'".$suffix,
            [$result['uuid_factura']],1)[0]??null;
        if(!$f||!is_string($f['NUM_VISIBLE'])||trim($f['NUM_VISIBLE'])==='')throw SifException::conflict('Original TPV invoice number unavailable');
        $result['num_visible']=$f['NUM_VISIBLE'];
        return ['scope'=>$ev['scope'],'proof'=>$proof,'plan'=>$plan,'result'=>$result,'fingerprint'=>(new PayloadIdempotencyValidator())->calculateHash([$ev,$plan,$header,$splits,$result])];
    }

    /** ACK only: the sole writes are the original queue terminal and its
     * audit event. The canonical economic and fiscal result is read-only. */
    public static function acknowledgeExisting(PDO $db,array $config,array $prepared,array $actor):array
    {
        if(!self::enabled($config)||!$db->inTransaction())throw SifException::unavailable('Manual original TPV ACK disabled');
        $proof=$prepared['proof'];$result=$prepared['result'];
        if(($result['completion_mode']??null)!==self::ACK_MODE)throw SifException::conflict('Invalid original TPV ACK');
        (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$proof['uuid_payment']);
        $actual=ManualWorkspaceHistoricalReceiptCommand::allocations(ManualHistoricalFiscalEvidence::rows($db,
            'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID FOR UPDATE',[$proof['uuid_payment']]));
        if($actual!==$prepared['plan'])throw SifException::conflict('Original TPV ACK allocations changed');
        if((new RedsysWorkerResultClassifier())->classify($result)!=='PROCESSED')
            throw SifException::conflict('Invalid original TPV ACK result');
        $queue=(new RedsysCallbackQueueRepository(new UuidGenerator()))->completeHistoricalFiscalHandoff($db,$config,$proof,$result);
        (new SifAuditEventRepository())->append($db,['request_id'=>$actor['request_id'],'correlation_id'=>$queue['UUID_JOB'],
            'action'=>'COMPLETE','result'=>'SUCCEEDED','resource_type'=>self::ACK_RESOURCE,'resource_id'=>$proof['uuid_payment'],
            'source_environment'=>ManualLinkedRuntime::auditEnvironment(),'source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],
            'reason_code'=>'MANUAL_TPV_EXISTING_FISCAL_ACK','after_hash'=>$prepared['fingerprint'],
            'changeset'=>['proof'=>$proof,'result'=>$result,'uuid_job'=>$queue['UUID_JOB']]]);
        return $result;
    }

    /** An uncertain response is recovered from the same signed order, not
     * by sending the old worker through an already materialised receipt. */
    public static function acknowledgementRecorded(PDO $db,array $e,array $payment,array $allocations,array $job):bool
    {
        $result=json_decode((string)($job['RESULT_JSON']??''),true);
        if(!is_array($result)||($result['completion_mode']??null)!==self::ACK_MODE
            ||($result['ok']??null)!==true||($result['status']??null)!=='PROCESSED'
            ||($result['uuid_payment']??null)!==$payment['UUID_PAYMENT']||($result['uuid_factura']??null)!==$job['UUID_FACTURA']
            ||($result['payment_registered']??null)!==false||($result['invoice_created']??null)!==false)return false;
        $rows=ManualHistoricalFiscalEvidence::rows($db,"SELECT CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND CORRELATION_ID=? AND ACTION='COMPLETE' AND RESULT='SUCCEEDED'
            AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND SOURCE_CHANNEL='INTRANET' AND ACTOR_TYPE='HUMAN' LIMIT 2",
            [self::ACK_RESOURCE,$payment['UUID_PAYMENT'],$job['UUID_JOB']],1);
        if(count($rows)!==1)return false;
        $audit=json_decode($rows[0]['CHANGESET_JSON'],true,64,JSON_THROW_ON_ERROR);
        $proof=$audit['proof']??[];
        if(($audit['result']??null)!=$result||($audit['uuid_job']??null)!==$job['UUID_JOB']
            ||($proof['uuid_payment']??null)!==$payment['UUID_PAYMENT']||($proof['payment_hash']??null)!==$payment['PAYLOAD_HASH']
            ||($proof['order']??null)!==$payment['DS_ORDER']||($proof['uuid_intent']??null)!==$e['uuid_intent']
            ||($proof['notification_id']??null)!==$e['notification_id']||($proof['signed_hash']??null)!==$e['signed_hash']
            ||($proof['snapshot_hash']??null)!==$e['snapshot_hash'])return false;
        $actual=[];foreach($allocations as $a)$actual[$a['UUID_FACTURA']]=($actual[$a['UUID_FACTURA']]??0)+ManualLinkedSettlementPolicy::cents($a['IMPORT_ASSIGNAT']);
        $expected=[];foreach($result['invoice_allocations']??[] as $a){
            if(isset($expected[$a['uuid_factura']]))return false;
            $expected[$a['uuid_factura']]=ManualLinkedSettlementPolicy::cents($a['amount']);
        }
        ksort($actual);ksort($expected);
        return $actual===$expected&&array_sum($actual)===ManualLinkedSettlementPolicy::cents($e['amount']);
    }

    /** Never report a recovered operation unless both immutable journal and
     * the original queue terminal agree with the committed allocation. */
    public static function committed(PDO $db,array $proof,string $command,array $actor,array $plan):bool
    {
        $rows=ManualHistoricalFiscalEvidence::rows($db,"SELECT CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND REQUEST_ID=? AND BINARY ACTOR_ID=BINARY ?
            AND ACTION='COMPLETE' AND RESULT='SUCCEEDED' AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND SOURCE_CHANNEL='INTRANET' LIMIT 2",
            [self::RESOURCE,$proof['uuid_payment'],$command,$actor['actor_id']],1);
        if(count($rows)!==1)return false;
        $event=json_decode($rows[0]['CHANGESET_JSON'],true,64,JSON_THROW_ON_ERROR);
        $result=$event['result']??null;
        $job=(new RedsysCallbackQueueRepository(new UuidGenerator()))->findByNotificationId($db,$proof['notification_id']);
        if(($event['proof']??null)!=$proof||!is_array($result)||!$job||($job['STATUS']??null)!=='PROCESSED'
            ||$job['UUID_INTENT']!==$proof['uuid_intent']||$job['UUID_PAYMENT']!==$proof['uuid_payment']
            ||$job['UUID_JOB']!==($event['uuid_job']??null)||$job['UUID_FACTURA']!==($result['uuid_factura']??null)
            ||($result['completion_mode']??null)!=='MANUAL_HISTORICAL_FISCAL'
            ||json_decode($job['RESULT_JSON']??'',true)!=$result)return false;
        $actual=[];foreach($result['invoice_allocations']??[] as $a)$actual[$a['uuid_factura']]=ManualLinkedSettlementPolicy::cents($a['amount']);
        $expected=[];foreach($plan as $a)$expected[$a['uuid_factura']]=($expected[$a['uuid_factura']]??0)+$a['amount_cents'];
        ksort($actual);ksort($expected);
        return $actual===$expected;
    }

    /** Persist the actual canonical fiscal receipt projection, including the
     * old fully/partially collected invoices, with no business payment replay. */
    /** Persist the receipt-only read model after a verified fiscal terminal. */
    public static function courseProjection(PDO $db,array $proof,array $result):void
    {
        if(!$db->inTransaction())throw SifException::conflict('Course TPV projection requires a locked transaction');
        $args=[$proof['order'],$proof['member_ids'][0],$proof['idpag'],$result['uuid_factura'],$proof['uuid_payment'],
            $proof['amount'],$proof['contract_total'],$result['fiscal_payment_type']];
        $existing=ManualHistoricalFiscalEvidence::rows($db,'SELECT DS_ORDER,ID_INSC,IDPAG,UUID_FACTURA,UUID_PAYMENT,IMPORT,TOTAL_CONTRACTE,FISCAL_TYPE
            FROM course_payment_fiscal_link WHERE DS_ORDER=? FOR UPDATE',[$proof['order']],1);
        if($existing!==[]){
            if(array_map('strval',array_values($existing[0]))!==array_map('strval',$args))
                throw SifException::conflict('Original TPV course receipt projection differs');
        }else{
            $q=$db->prepare('INSERT INTO course_payment_fiscal_link (DS_ORDER,ID_INSC,IDPAG,UUID_FACTURA,UUID_PAYMENT,IMPORT,TOTAL_CONTRACTE,FISCAL_TYPE) VALUES (?,?,?,?,?,?,?,?)');
            if(!$q->execute($args)||$q->rowCount()!==1)throw SifException::conflict('TPV course receipt projection not persisted');
        }
        $expected=[];foreach($result['invoice_allocations'] as $a)$expected[$a['uuid_factura']]=[$a['amount'],$a['fiscal_type']];
        $old=ManualHistoricalFiscalEvidence::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,FISCAL_TYPE FROM course_payment_fiscal_allocation WHERE DS_ORDER=? ORDER BY UUID_FACTURA FOR UPDATE',[$proof['order']]);
        foreach($old as $r){
            if(($expected[$r['UUID_FACTURA']]??null)!==[$r['IMPORT_ASSIGNAT'],$r['FISCAL_TYPE']])
                throw SifException::conflict('Original TPV course fiscal split differs');
            unset($expected[$r['UUID_FACTURA']]);
        }
        foreach($expected as $f=>$a){
            $q=$db->prepare('INSERT INTO course_payment_fiscal_allocation (DS_ORDER,UUID_FACTURA,IMPORT_ASSIGNAT,FISCAL_TYPE) VALUES (?,?,?,?)');
            if(!$q->execute([$proof['order'],$f,...$a])||$q->rowCount()!==1)throw SifException::conflict('TPV course fiscal split not persisted');
        }
    }
}
