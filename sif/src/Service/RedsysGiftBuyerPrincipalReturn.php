<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CommercialEntitlementRepository;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Repository\PaymentRepository;

/** FAC044 account of the purchaser, never the enrollment receiving the gift.
 * Full principal, one confirmed original Redsys receipt, unused gift and
 * independently committed UC074/UC005 difference rectification only. */
final class RedsysGiftBuyerPrincipalReturn
{
    private static function need(bool $ok):void
    {if (!$ok) throw new \DomainException('FAC044 gift principal requires independent reconciliation');}

    private static function rows(PDO $db,string $sql,array $args=[]):array
    {
        $q=$db->prepare($sql);
        if (!$q||!$q->execute($args)) throw new \RuntimeException('FAC044 gift principal read failed');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function one(PDO $db,string $sql,array $args=[]):array
    {
        $r=self::rows($db,$sql,$args);self::need(count($r)===1);return $r[0];
    }

    public static function origin(string $order):string
    {
        RedsysUnallocatedReceiptOwner::identity($order);
        return 'FAC044|REGAL|PRINCIPAL|'.$order;
    }

    public static function assertUnused(array $e,int $amount):void
    {
        self::need($amount>0&&in_array($e['STATUS']??null,['ISSUED','ACTIVE'],true)
            &&array_key_exists('RESERVED_AT',$e)&&$e['RESERVED_AT']===null
            &&array_key_exists('CONSUMED_AT',$e)&&$e['CONSUMED_AT']===null
            &&array_key_exists('CONSUMED_UUID_OPERATION',$e)&&$e['CONSUMED_UUID_OPERATION']===null
            &&array_key_exists('CANCELLED_AT',$e)&&$e['CANCELLED_AT']===null
            &&($e['CURRENCY']??null)==='EUR'&&DecimalAmount::cents($e['FACE_VALUE']??'')===$amount);
    }

    /** A partial price correction retains the original commercial product,
     * but not its original redeemable monetary amount. No R-type inference. */
    public static function difference(array $o,array $r,int $amount):int
    {
        $payer=static fn(array $x):string=>strtoupper((string)preg_replace('/[\s.\-]+/','',trim((string)($x['BILLING_NIF_CIF']??''))));
        $returned=-DecimalAmount::cents($r['TOTAL']);
        self::need($o['TIPUS_FACTURA']==='F1'&&$o['TIPUS_SERIE']==='A'&&in_array($o['ESTAT_FACTURA'],['ISSUED','RECTIFIED'],true)
            &&str_starts_with($r['TIPUS_FACTURA'],'R')&&$r['TIPUS_SERIE']==='R'&&$r['ESTAT_FACTURA']==='ISSUED'
            &&$amount>0&&DecimalAmount::cents($o['TOTAL'])===$amount&&$returned>0&&$returned<=$amount
            &&($returned<$amount||$o['ESTAT_FACTURA']==='RECTIFIED')
            &&$payer($o)!==''&&$payer($o)===$payer($r));
        return $returned;
    }

    public static function assertFullDifference(array $o,array $r,int $amount):void
    {self::need(self::difference($o,$r,$amount)===$amount);}

    private static function lock(PDO $db,string $order):void
    {
        self::need(RedsysUnallocatedReceiptOwner::enabled()&&ManualLinkedRuntime::fenceEnabled()&&$db->inTransaction());
        CourseReceiptOwnershipJournal::assertEvidenceSifConnection($db);
        $lock=self::one($db,'SELECT IS_USED_LOCK(?)=CONNECTION_ID() AS OWNED',['sif:redsys:order:'.substr(hash('sha256',$order),0,40)]);
        self::need((int)$lock['OWNED']===1);
    }

    /** Acquire the same named source lock as native REGAL checkout. The
     * caller already owns the order lock; acquire without waiting. */
    public static function acquireGiftLock(PDO $db,string $order):string
    {
        self::need(!$db->inTransaction());
        $i=self::one($db,"SELECT SOURCE_ID FROM redsys_payment_intent WHERE BINARY DS_ORDER=BINARY ? AND SOURCE_TYPE='REGAL' LIMIT 2",[$order]);
        $gift=(string)$i['SOURCE_ID'];
        self::need(preg_match('/^[1-9][0-9]{0,9}$/D',$gift)===1&&(int)$gift<=2147483647);
        $lock='uc017_gift_intent_'.$gift;
        self::need((int)self::one($db,'SELECT GET_LOCK(?,0) AS OWNED',[$lock])['OWNED']===1);
        return $lock;
    }

    public static function releaseGiftLock(PDO $db,string $lock):void
    {
        self::need((int)self::one($db,'SELECT RELEASE_LOCK(?) AS RELEASED',[$lock])['RELEASED']===1);
    }

    /** Source facts before returning a cent. No trust in browser or gift code
     * as payer identity. Lock the entitlement before any commercial mutation. */
    public static function context(PDO $db,PDO $web,string $order):array
    {
        self::lock($db,$order);
        self::need($web!==$db&&$web->inTransaction());
        CourseReceiptOwnershipJournal::assertEvidenceWebConnection($web);
        $n=self::one($db,"SELECT PAYLOAD_HASH FROM redsys_notifications WHERE BINARY DS_ORDER=BINARY ?
            AND STATUS='VALIDATED' AND SIGNATURE_VALID=1 LIMIT 2 FOR UPDATE",[$order]);
        $a=RedsysReceiptDisposition::assignment($db,$order,$n['PAYLOAD_HASH']);
        self::need($a['source_type']==='REGAL'&&preg_match('/^[1-9][0-9]{0,15}$/D',(string)$a['source_id'])===1);
        $gift=(string)$a['source_id'];$amount=$a['amount_cents'];$payment=$a['uuid_payment'];
        self::need(preg_match('/^[1-9][0-9]{0,9}$/D',$gift)===1&&(int)$gift<=2147483647);
        SignedDeniedGiftIntentRetirement::assertSourceLock($db,(int)$gift);
        $intent=self::one($db,"SELECT DS_ORDER FROM redsys_payment_intent WHERE SOURCE_TYPE='REGAL' AND SOURCE_ID=? LIMIT 2 FOR UPDATE",[$gift]);
        self::need($intent['DS_ORDER']===$order);

        $op=self::one($db,"SELECT UUID_OPERATION,UUID_FACTURA,UUID_PAYMENT,NET_AMOUNT,CURRENCY,STATUS,IDEMPOTENCY_KEY
            FROM commercial_operation WHERE SOURCE_TYPE='REGAL' AND SOURCE_ID=? AND OPERATION_TYPE='GIFT_PURCHASE' LIMIT 2 FOR UPDATE",[$gift]);
        $invoice=$op['UUID_FACTURA'];
        self::need($op['UUID_PAYMENT']===$payment&&$op['STATUS']==='PAID'&&$op['CURRENCY']==='EUR'
            &&$op['IDEMPOTENCY_KEY']==='GIFT|PURCHASE|REGAL:'.$gift&&CourseReceiptOwnershipJournal::uuid($invoice)
            &&DecimalAmount::cents($op['NET_AMOUNT'])===$amount);
        $ent=self::one($db,"SELECT * FROM commercial_entitlement WHERE ORIGIN_UUID_OPERATION=? AND ENTITLEMENT_TYPE='GIFT' LIMIT 2 FOR UPDATE",[$op['UUID_OPERATION']]);
        self::assertUnused($ent,$amount);
        self::need(CourseReceiptOwnershipJournal::uuid($ent['UUID_ENTITLEMENT'])&&CourseReceiptOwnershipJournal::sha($ent['CODE_HASH']));
        // WEB's existing redemption path calls SIF. Confirm the original row
        // is not already linked and hold a shared read lock through SIF commit.
        $legacy=self::one($web,'SELECT ID,CODI,IMPORT,USAT FROM regal WHERE ID=? FOR SHARE',[$gift]);
        self::need((string)$legacy['ID']===$gift&&in_array($legacy['USAT'],[null,0,'0',''],true)
            &&hash_equals($ent['CODE_HASH'],hash('sha256',(string)$legacy['CODI']))
            &&DecimalAmount::cents($legacy['IMPORT'])===$amount);
        $cash=self::one($db,"SELECT p.UUID_PAYMENT,p.ESTAT,p.TIPUS_MOVIMENT,p.METODE,p.DS_ORDER,p.IDPAG,p.IMPORT,p.DATA_MOVIMENT,
            a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,
            (SELECT COUNT(*) FROM payment_allocation b WHERE b.UUID_PAYMENT=p.UUID_PAYMENT) AS ALLOCATION_COUNT
            FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT
            WHERE a.UUID_FACTURA=? LIMIT 2 FOR UPDATE",[$invoice]);
        self::need($cash['UUID_PAYMENT']===$payment&&$cash['ESTAT']==='CONFIRMED'&&$cash['TIPUS_MOVIMENT']==='CHARGE'
            &&$cash['METODE']==='REDSYS'&&$cash['DS_ORDER']===$order&&$cash['IDPAG']===null
            &&$cash['TIPUS_ASSIGNACIO']==='INVOICE_PAYMENT'&&(int)$cash['ALLOCATION_COUNT']===1
            &&DecimalAmount::cents($cash['IMPORT'])===$amount&&DecimalAmount::cents($cash['IMPORT_ASSIGNAT'])===$amount);
        $rel=self::one($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,IDPAG FROM fact_rels WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE',[$invoice]);
        self::need($rel['SOURCE_TYPE']==='REGAL'&&(string)$rel['SOURCE_ID']===$gift&&$rel['RELATION_TYPE']==='ORIGIN'&&$rel['IDPAG']===null);
        $fiscalRel=self::one($db,'SELECT UUID_FACTURA_RECTIFICATIVA,MODE_RECTIFICACIO FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 2 FOR UPDATE',[$invoice]);
        $rect=$fiscalRel['UUID_FACTURA_RECTIFICATIVA'];
        self::need(CourseReceiptOwnershipJournal::uuid($rect));
        TransitionalCourseChangeFiscalHandoff::assertSingleDifferenceRelation($fiscalRel,
            self::rows($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? LIMIT 2 FOR UPDATE',[$rect]),$invoice,$rect);
        self::need(self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE',[$rect])===[]);
        $header='SELECT UUID_FACTURA,TIPUS_FACTURA,TIPUS_SERIE,ESTAT_FACTURA,TOTAL,BILLING_NIF_CIF,NUM_VISIBLE FROM factura WHERE UUID_FACTURA=? FOR UPDATE';
        $o=self::one($db,$header,[$invoice]);$r=self::one($db,$header,[$rect]);
        $returned=self::difference($o,$r,$amount);
        $repo=new InvoiceDocumentSnapshotRepository();
        $of=$repo->loadFrozen($db,$invoice);$rf=$repo->loadFrozen($db,$rect);
        $fr=$of['payload']['relations']??null;
        self::need(is_array($fr)&&count($fr)===1&&is_array($fr[0]));
        $fr=array_change_key_case($fr[0],CASE_UPPER);
        self::need(($fr['SOURCE_TYPE']??null)==='REGAL'&&(string)($fr['SOURCE_ID']??'')===$gift
            &&($fr['RELATION_TYPE']??null)==='ORIGIN'&&($fr['IDPAG']??null)===null
            &&DecimalAmount::cents($of['payload']['totals']['total']??'')===$amount
            &&DecimalAmount::cents($rf['payload']['totals']['total']??'')===-$returned
            &&CourseReceiptOwnershipJournal::sha($of['record']['hash']??null)&&CourseReceiptOwnershipJournal::sha($rf['record']['hash']??null));
        // A rectification must already be classified and issued by its own
        // native fiscal service. No arbitrary document chosen by the signer.
        $class=[];
        $audits=self::rows($db,"SELECT CHANGESET_JSON FROM sif_audit_event WHERE ACTION='RECTIFICATION_CONFIRM'
            AND RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? AND RESULT IN ('SUCCEEDED','REUSED') ORDER BY ID LIMIT 101 FOR UPDATE",[$rect]);
        self::need(count($audits)<=100);
        foreach($audits as $audit) {
            $c=json_decode($audit['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR)['classification']['decision_event_uuid']??null;
            self::need(CourseReceiptOwnershipJournal::uuid($c));$class[$c]=true;
        }
        self::need(count($class)===1);
        $audit=TransitionalCourseChangeFiscalHandoff::rectificationAudit($db,$invoice,$rect,array_key_first($class));
        self::need(self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? OR UUID_FACTURA IN (?,?) OR SOURCE_UUID_FACTURA IN (?,?) OR DESTINATION_UUID_FACTURA IN (?,?) LIMIT 1 FOR UPDATE',
            [$payment,$invoice,$rect,$invoice,$rect,$invoice,$rect])===[]);
        self::need(self::rows($db,'SELECT ID FROM payment_allocation WHERE UUID_FACTURA=? LIMIT 1 FOR UPDATE',[$rect])===[]);
        InvoicePaymentReservationGuard::assertAvailable($db,$invoice);
        $facts=['schema'=>'FAC044_REGAL_PRINCIPAL_CONTEXT_V1','ds_order'=>$order,'gift_id'=>$gift,'uuid_payment'=>$payment,
            'receipt_sha256'=>$a['receipt_sha256'],'assignment_sha256'=>$a['assignment_sha256'],'amount_cents'=>$amount,
            'invoice_uuid'=>$invoice,'rectification_invoice_uuid'=>$rect,'entitlement_uuid'=>$ent['UUID_ENTITLEMENT'],
            'uuid_operation'=>$op['UUID_OPERATION'],'entitlement_status'=>$ent['STATUS'],'payment_date'=>$cash['DATA_MOVIMENT'],
            'document_hashes'=>[$of['record']['hash'],$rf['record']['hash']]]+$audit;
        if($returned<$amount){
            $facts['schema']=RedsysGiftPrincipalAccount::RESIDUAL_CONTEXT;
            $facts['authorized_cents']=$returned;
            $facts['redeemable_cents']=$amount-$returned;
        }
        return ['facts'=>$facts,'fingerprint'=>TransitionalCourseChangeEventBinding::digest($facts),
            'display'=>['reference'=>'REGAL-'.$gift,'student'=>(string)($of['payload']['billing']['name']??'Comprador REGAL'),
                'dni'=>(string)($of['payload']['billing']['nif']??''),'course'=>'Regal','course_code'=>'REGAL',
                'origin'=>'Retorn de regal','enrollment_ids'=>[],'specialist_role'=>'REGAL','unallocated_receipt'=>true,
                'gift_buyer_principal_account'=>true,'fiscal_status'=>'RECTIFIED',
                'invoices'=>[['number'=>$o['NUM_VISIBLE'],'type'=>$o['TIPUS_FACTURA'],'related'=>null,'cents'=>$amount],
                    ['number'=>$r['NUM_VISIBLE'],'type'=>$r['TIPUS_FACTURA'],'related'=>$o['NUM_VISIBLE'],'cents'=>-$returned]],
                'charges'=>[['reference'=>$order,'owner'=>'Comprador REGAL','method'=>'REDSYS','cents'=>$amount,'date'=>$cash['DATA_MOVIMENT']]]]];
    }

    public static function nextContext(PDO $db,PDO $web,string $order):array
    {
        self::lock($db,$order);
        $j=RedsysGiftPrincipalAccount::read($db,$order,true);
        return $j===null?self::context($db,$web,$order):RedsysGiftPrincipalAccount::context($db,$web,$order,$j);
    }

    public static function confirm(PDO $db,PDO $web,string $order,array $roster,bool $apply):array
    {
        self::lock($db,$order);
        $res=RedsysGiftPrincipalAccount::resume($db,$web,$order,$apply);
        if($res!==null)return $res;
        $cases=new PendingRefundCases($db);
        $prior=$cases->giftPrincipalTerminal($order);
        if($prior!==null){self::verify($db,$prior,true);return ['status'=>'REUSED','case_id'=>$prior['case_id']];}
        $c=self::context($db,$web,$order);$f=$c['facts'];
        $signed=RedsysReceiptDisposition::published($order,$c['fingerprint'],'gift-principal');
        if($signed===null)return ['status'=>'WAITING_DISPOSITION'];
        if(in_array($signed['decision'],['ACCOUNTED_GIFT_PRINCIPAL_AUTHORIZE','ACCOUNTED_GIFT_RESIDUAL_AUTHORIZE'],true))
            return RedsysGiftPrincipalAccount::authorize($db,$c,$signed,$roster,$apply);
        self::need(!RedsysGiftPrincipalAccount::isResidual($f)&&$signed['decision']==='ACCOUNTED_GIFT_PRINCIPAL_RETURN'
            &&$signed['return_cents']===$f['amount_cents']&&$signed['return_provider_ref']!==$order
            &&strcmp($signed['return_date'],$f['payment_date'])>=0);
        foreach(['uuid_payment','receipt_sha256','assignment_sha256','amount_cents','invoice_uuid','rectification_invoice_uuid',
            'classification_event_uuid','entitlement_uuid'] as $k)self::need($signed[$k]===$f[$k]);
        $key='FAC044|REGAL|PRINCIPAL|'.hash('sha256',$order);
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        self::need($repo->findByIdempotencyKey($db,$key,true)===null
            &&$repo->findByExternalReceipt($db,['provider_ref'=>$signed['return_provider_ref']],true)===null);
        if(!$apply)return ['status'=>'DISPOSITION_READY'];
        $e=['schema'=>'FAC044_REGAL_PRINCIPAL_TERMINAL_V1','context'=>$f,'context_sha256'=>$c['fingerprint'],
            'idempotency_key'=>$key,'return_cents'=>$signed['return_cents'],'return_date'=>$signed['return_date'],
            'return_provider_ref'=>$signed['return_provider_ref'],'pair_sha256'=>$signed['pair_sha256']];
        $money=sprintf('%d.%02d',intdiv($f['amount_cents'],100),$f['amount_cents']%100);
        $writer=new PaymentService(new TransactionRunner($db),new PaymentPayloadValidator(),$repo);
        $result=$writer->registerPaymentInTransaction($db,['idempotency_key'=>$key,'movement_type'=>'REFUND',
            'method'=>'REDSYS','source_channel'=>'INTRANET','amount'=>$money,'movement_date'=>$signed['return_date'],
            'provider_ref'=>$signed['return_provider_ref'],'allocations'=>[['uuid_factura'=>$f['invoice_uuid'],'amount'=>$money,
                'allocation_type'=>'INVOICE_REFUND']],'notes'=>'FAC044 original REGAL principal externally settled']);
        self::need(($result['ok']??false)===true&&!($result['idempotency_reused']??true));
        $e['uuid_refund']=$result['uuid_payment'];
        $now=(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $q=$db->prepare("UPDATE commercial_entitlement SET STATUS='CANCELLED',CANCELLED_AT=? WHERE UUID_ENTITLEMENT=?
            AND STATUS=? AND RESERVED_AT IS NULL AND CONSUMED_AT IS NULL AND CONSUMED_UUID_OPERATION IS NULL AND CANCELLED_AT IS NULL");
        self::need($q->execute([$now,$f['entitlement_uuid'],$f['entitlement_status']])&&$q->rowCount()===1);
        $e['entitlement_event']=(new CommercialEntitlementRepository(new UuidGenerator()))->appendEvent($db,[
            'uuid_entitlement'=>$f['entitlement_uuid'],'action'=>'CANCEL','result'=>'SUCCEEDED','from_status'=>$f['entitlement_status'],
            'to_status'=>'CANCELLED','uuid_operation'=>$f['uuid_operation'],'actor_type'=>'SYSTEM','actor_id'=>RedsysUnallocatedReceiptOwner::ACTOR,
            'correlation_id'=>$e['uuid_refund'],'causation_id'=>$f['classification_event_uuid'],'reason_code'=>'FAC044_GIFT_PRINCIPAL_RETURN',
            'changeset'=>['uuid_refund'=>$e['uuid_refund'],'pair_sha256'=>$e['pair_sha256']],'occurred_at'=>$now]);
        $e['cancelled_at']=$now;
        $e['case_id']=$cases->recordGiftPrincipalTerminal($order,$c['display'],$e,$roster);
        self::verify($db,$e,true);
        return ['status'=>'COMPLETED','case_id'=>$e['case_id']];
    }

    public static function verify(PDO $db,array $e,bool $locked=false):void
    {
        $f=$e['context'];$s=$locked?' FOR UPDATE':'';
        self::need(($e['schema']??null)==='FAC044_REGAL_PRINCIPAL_TERMINAL_V1'&&$e['return_cents']===$f['amount_cents']
            &&($e['idempotency_key']??null)==='FAC044|REGAL|PRINCIPAL|'.hash('sha256',$f['ds_order'])
            &&CourseReceiptOwnershipJournal::sha($e['pair_sha256']??null)
            &&($e['context_sha256']??null)===TransitionalCourseChangeEventBinding::digest($f));
        // JSON storage can reorder keys. The context digest is signed at
        // intake; the persisted IDs and monetary effects are read again.
        $original=self::one($db,'SELECT TIPUS_MOVIMENT,ESTAT,METODE,DS_ORDER,IDPAG,IMPORT FROM payment_transaction WHERE UUID_PAYMENT=?'.$s,[$f['uuid_payment']]);
        self::need($original['TIPUS_MOVIMENT']==='CHARGE'&&$original['ESTAT']==='CONFIRMED'&&$original['METODE']==='REDSYS'
            &&$original['DS_ORDER']===$f['ds_order']&&$original['IDPAG']===null&&DecimalAmount::cents($original['IMPORT'])===$f['amount_cents']);
        $originalPart=self::one($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=?'.$s,[$f['uuid_payment']]);
        self::need($originalPart['UUID_FACTURA']===$f['invoice_uuid']&&$originalPart['TIPUS_ASSIGNACIO']==='INVOICE_PAYMENT'
            &&DecimalAmount::cents($originalPart['IMPORT_ASSIGNAT'])===$f['amount_cents']);
        if($locked){
            $repo=new InvoiceDocumentSnapshotRepository();
            $o=$repo->loadFrozen($db,$f['invoice_uuid']);$r=$repo->loadFrozen($db,$f['rectification_invoice_uuid']);
            self::need([$o['record']['hash'],$r['record']['hash']]===$f['document_hashes']);
            $audit=TransitionalCourseChangeFiscalHandoff::rectificationAudit($db,$f['invoice_uuid'],$f['rectification_invoice_uuid'],$f['classification_event_uuid']);
            foreach($audit as $k=>$v)self::need($f[$k]===$v);
        }
        $p=self::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=?'.$s,[$e['uuid_refund']]);
        self::need($p['TIPUS_MOVIMENT']==='REFUND'&&$p['ESTAT']==='CONFIRMED'&&$p['IDPAG']===null&&$p['DS_ORDER']===null
            &&$p['METODE']==='REDSYS'&&$p['IDEMPOTENCY_KEY']===$e['idempotency_key']&&$p['PROVIDER_REF']===$e['return_provider_ref']
            &&$p['DATA_MOVIMENT']===$e['return_date']&&DecimalAmount::cents($p['IMPORT'])===$e['return_cents']);
        $a=self::one($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=?'.$s,[$e['uuid_refund']]);
        $claim=self::one($db,'SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY=?'.$s,['PROVIDER_REF|'.$e['return_provider_ref']]);
        self::need($a['UUID_FACTURA']===$f['invoice_uuid']&&$a['TIPUS_ASSIGNACIO']==='INVOICE_REFUND'
            &&DecimalAmount::cents($a['IMPORT_ASSIGNAT'])===$e['return_cents']&&$claim['UUID_PAYMENT']===$e['uuid_refund']);
        $ent=self::one($db,'SELECT STATUS,CANCELLED_AT,CONSUMED_UUID_OPERATION,ORIGIN_UUID_OPERATION FROM commercial_entitlement WHERE UUID_ENTITLEMENT=?'.$s,[$f['entitlement_uuid']]);
        $ev=self::one($db,'SELECT UUID_ENTITLEMENT,ACTION,RESULT,FROM_STATUS,TO_STATUS,CORRELATION_ID,CAUSATION_ID FROM commercial_entitlement_event WHERE UUID_EVENT=?'.$s,[$e['entitlement_event']]);
        self::need($ent['STATUS']==='CANCELLED'&&$ent['CANCELLED_AT']===$e['cancelled_at']&&$ent['CONSUMED_UUID_OPERATION']===null
            &&$ent['ORIGIN_UUID_OPERATION']===$f['uuid_operation']&&$ev['UUID_ENTITLEMENT']===$f['entitlement_uuid']
            &&$ev['ACTION']==='CANCEL'&&$ev['RESULT']==='SUCCEEDED'&&$ev['FROM_STATUS']===$f['entitlement_status']
            &&$ev['TO_STATUS']==='CANCELLED'&&$ev['CORRELATION_ID']===$e['uuid_refund']&&$ev['CAUSATION_ID']===$f['classification_event_uuid']
            &&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? LIMIT 1'.$s,[$e['uuid_refund']])===[]);
        $rel=self::one($db,'SELECT UUID_FACTURA_RECTIFICATIVA,MODE_RECTIFICACIO FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=?'.$s,[$f['invoice_uuid']]);
        TransitionalCourseChangeFiscalHandoff::assertSingleDifferenceRelation($rel,self::rows($db,
            'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=?'.$s,[$f['rectification_invoice_uuid']]),
            $f['invoice_uuid'],$f['rectification_invoice_uuid']);
    }

    public static function projectionStatus(PDO $db,string $id,int $version,int $confirmed):string
    {
        try {
            self::need($version===1&&$confirmed>0);
            $row=self::one($db,"SELECT allocation_json FROM pending_refund_event WHERE case_id=? AND version=1 AND action_name='gift_buyer_principal_return'",[$id]);
            $e=json_decode($row['allocation_json'],true,32,JSON_THROW_ON_ERROR);
            self::need($e['case_id']===$id&&$e['return_cents']===$confirmed);
            self::verify($db,$e);
            return 'ACKNOWLEDGED';
        } catch(\Throwable) {return 'REVIEW';}
    }
}

