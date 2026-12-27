<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentRepository;

/** Record an already settled excess return to the original REGAL purchaser.
 * No entitlement or enrollment movement, no bank instruction and no new fiscal
 * document. Deliberately excludes rectified families and previous refunds. */
final class RedsysGiftBuyerExcessReturn
{
    private static function need(bool $ok):void
    {if (!$ok) throw new \DomainException('FAC044 gift buyer account requires independent reconciliation');}

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if (!$q||!$q->execute($args)) throw new \RuntimeException('FAC044 gift account read failed');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    /** All the excess must be covered by the selected original cash receipt.
     * Other receipts must be independently verified by the caller. */
    public static function excess(int $total,array $charges,string $selected):int
    {
        self::need($total>0&&$total<=999999999999&&count($charges)>=2&&count($charges)<=200);
        $sum=0;
        foreach ($charges as $uuid=>$cents) {
            self::need(CourseReceiptOwnershipJournal::uuid($uuid)&&is_int($cents)&&$cents>0&&$sum<=999999999999-$cents);
            $sum+=$cents;
        }
        $excess=$sum-$total;
        self::need(isset($charges[$selected])&&$excess>0&&$excess<=$charges[$selected]);
        return $excess;
    }

    public static function register(PDO $db,array $proof,array $signed,bool $apply):array
    {
        $p=$proof['original'];$order=$p['ds_order'];$gift=$p['source_id'];$invoice=$signed['invoice_uuid'];
        self::need(RedsysUnallocatedReceiptOwner::enabled()&&$db->inTransaction()
            &&$p['source_type']==='REGAL'&&in_array($p['diagnostic_kind'],['EXCESS_REVIEW','DUPLICATE_REVIEW','UNCLASSIFIED'],true)
            &&$signed['decision']==='ACCOUNTED_GIFT_EXCESS_RETURN'&&$signed['uuid_payment']===$proof['uuid_payment']
            &&$signed['receipt_sha256']===$p['receipt_sha256']&&$signed['amount_cents']===$p['bank_cents']);
        $lock=self::rows($db,'SELECT IS_USED_LOCK(?)=CONNECTION_ID() AS OWNED',['sif:redsys:order:'.substr(hash('sha256',$order),0,40)]);
        self::need((int)($lock[0]['OWNED']??0)===1);
        $a=RedsysReceiptDisposition::assignment($db,$order,$p['receipt_sha256']);
        self::need($a['assignment_sha256']===$signed['assignment_sha256']&&$a['uuid_payment']===$proof['uuid_payment']);
        $f=self::rows($db,'SELECT TOTAL,TIPUS_FACTURA,TIPUS_SERIE,ESTAT_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        self::need(count($f)===1&&$f[0]['TIPUS_FACTURA']==='F1'&&$f[0]['TIPUS_SERIE']==='A'&&$f[0]['ESTAT_FACTURA']==='ISSUED');
        $total=DecimalAmount::cents($f[0]['TOTAL']);
        $rel=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,IDPAG FROM fact_rels WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE',[$invoice]);
        self::need(count($rel)===1&&$rel[0]['SOURCE_TYPE']==='REGAL'&&(string)$rel[0]['SOURCE_ID']===$gift&&$rel[0]['RELATION_TYPE']==='ORIGIN'&&$rel[0]['IDPAG']===null);
        $op=self::rows($db,"SELECT UUID_OPERATION,UUID_FACTURA,UUID_PAYMENT,STATUS,NET_AMOUNT,CURRENCY,IDEMPOTENCY_KEY FROM commercial_operation
            WHERE SOURCE_TYPE='REGAL' AND SOURCE_ID=? AND OPERATION_TYPE='GIFT_PURCHASE' LIMIT 2 FOR UPDATE",[$gift]);
        self::need(count($op)===1&&$op[0]['UUID_FACTURA']===$invoice&&$op[0]['CURRENCY']==='EUR'&&$op[0]['STATUS']==='PAID'
            &&$op[0]['IDEMPOTENCY_KEY']==='GIFT|PURCHASE|REGAL:'.$gift&&DecimalAmount::cents($op[0]['NET_AMOUNT'])===$total);
        $entitlement=self::rows($db,"SELECT UUID_ENTITLEMENT,FACE_VALUE FROM commercial_entitlement
            WHERE ORIGIN_UUID_OPERATION=? AND ENTITLEMENT_TYPE='GIFT' LIMIT 2 FOR UPDATE",[$op[0]['UUID_OPERATION']]);
        self::need(count($entitlement)===1&&DecimalAmount::cents($entitlement[0]['FACE_VALUE'])===$total);
        $frozen=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($db,$invoice);
        $rels=$frozen['payload']['relations']??null;
        self::need(is_array($rels)&&count($rels)===1&&is_array($rels[0]));
        $fr=array_change_key_case($rels[0],CASE_UPPER);
        self::need(($fr['SOURCE_TYPE']??null)==='REGAL'
            &&(string)($fr['SOURCE_ID']??'')===$gift&&($fr['RELATION_TYPE']??null)==='ORIGIN'&&($fr['IDPAG']??null)===null
            &&DecimalAmount::cents($frozen['payload']['totals']['total']??'')===$total);
        self::need(self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? OR UUID_FACTURA_RECTIFICATIVA=? LIMIT 1 FOR UPDATE',[$invoice,$invoice])===[]);
        self::need(self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_FACTURA=? OR SOURCE_UUID_FACTURA=? OR DESTINATION_UUID_FACTURA=? LIMIT 1 FOR UPDATE',[$invoice,$invoice,$invoice])===[]);
        InvoicePaymentReservationGuard::assertAvailable($db,$invoice);
        $entries=self::rows($db,"SELECT p.UUID_PAYMENT,p.TIPUS_MOVIMENT,p.ESTAT,p.IMPORT,p.IDPAG,p.DS_ORDER,p.METODE,p.DATA_MOVIMENT,
            a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,
            (SELECT COUNT(*) FROM payment_allocation b WHERE b.UUID_PAYMENT=p.UUID_PAYMENT) AS ALLOCATION_COUNT
            FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT
            WHERE a.UUID_FACTURA=? ORDER BY p.UUID_PAYMENT LIMIT 201 FOR UPDATE",[$invoice]);
        $charges=[];
        foreach ($entries as $e) {
            $id=$e['UUID_PAYMENT'];$gross=DecimalAmount::cents($e['IMPORT']);
            self::need(!isset($charges[$id])&&$e['TIPUS_MOVIMENT']==='CHARGE'&&$e['ESTAT']==='CONFIRMED'&&$e['IDPAG']===null
                &&$e['METODE']==='REDSYS'&&is_string($e['DS_ORDER'])&&(int)$e['ALLOCATION_COUNT']===1
                &&in_array($e['TIPUS_ASSIGNACIO'],['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true)
                &&DecimalAmount::cents($e['IMPORT_ASSIGNAT'])===$gross);
            $r=self::rows($db,"SELECT PAYLOAD_HASH FROM redsys_notifications WHERE BINARY DS_ORDER=BINARY ?
                AND STATUS='VALIDATED' AND SIGNATURE_VALID=1 LIMIT 2 FOR UPDATE",[$e['DS_ORDER']]);
            self::need(count($r)===1);
            $verified=RedsysReceiptDisposition::assignment($db,$e['DS_ORDER'],$r[0]['PAYLOAD_HASH']);
            self::need($verified['source_type']==='REGAL'&&(string)$verified['source_id']===$gift
                &&$verified['uuid_payment']===$id&&$verified['amount_cents']===$gross);
            if ($id===$proof['uuid_payment']) self::need($e['DS_ORDER']===$order&&strcmp($e['DATA_MOVIMENT'],$signed['return_date'])<=0);
            $charges[$id]=$gross;
        }
        // The original purchase payment must itself cover the gift. This
        // does not reinterpret installment completion or revoke a gift right.
        self::need(count($charges)===2&&$op[0]['UUID_PAYMENT']!==$proof['uuid_payment']
            &&($charges[$op[0]['UUID_PAYMENT']]??null)===$total);
        $amount=self::excess($total,$charges,$proof['uuid_payment']);
        self::need($amount===$signed['return_cents']&&$signed['return_provider_ref']!==$order);
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        $key='FAC044|REGAL|EXCESS|'.hash('sha256',$order);
        self::need($repo->findByIdempotencyKey($db,$key,true)===null
            &&$repo->findByExternalReceipt($db,['provider_ref'=>$signed['return_provider_ref']],true)===null);
        $event=['schema'=>'FAC044_REGAL_BUYER_EXCESS_V1','ds_order'=>$order,'uuid_payment'=>$proof['uuid_payment'],
            'invoice_uuid'=>$invoice,'gift_id'=>$gift,'return_cents'=>$amount,'return_provider_ref'=>$signed['return_provider_ref'],
            'return_date'=>$signed['return_date'],'idempotency_key'=>$key,'assignment_sha256'=>$signed['assignment_sha256'],
            'pair_sha256'=>$signed['pair_sha256'],'custody_fingerprint'=>hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR))];
        if (!$apply) return $event;
        $money=sprintf('%d.%02d',intdiv($amount,100),$amount%100);
        $writer=new PaymentService(new TransactionRunner($db),new PaymentPayloadValidator(),$repo);
        $result=$writer->registerPaymentInTransaction($db,['idempotency_key'=>$key,'movement_type'=>'REFUND',
            'method'=>'REDSYS','source_channel'=>'INTRANET','amount'=>$money,'movement_date'=>$signed['return_date'],
            'provider_ref'=>$signed['return_provider_ref'],'allocations'=>[['uuid_factura'=>$invoice,'amount'=>$money,
                'allocation_type'=>'INVOICE_REFUND']],'notes'=>'FAC044 original REGAL buyer excess externally settled']);
        self::need(($result['ok']??false)===true&&!($result['idempotency_reused']??true));
        $event['uuid_refund']=$result['uuid_payment'];
        self::verifyReturn($db,$event);
        return $event;
    }

    /** Replay from the committed journal, without a new attestation or write. */
    public static function verifyReturn(PDO $db,array $e):void
    {
        self::need(($e['schema']??null)==='FAC044_REGAL_BUYER_EXCESS_V1'
            &&CourseReceiptOwnershipJournal::uuid($e['uuid_refund']??null)&&CourseReceiptOwnershipJournal::uuid($e['invoice_uuid']??null)
            &&($e['idempotency_key']??null)==='FAC044|REGAL|EXCESS|'.hash('sha256',$e['ds_order']));
        $r=self::rows($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$e['uuid_refund']]);
        self::need(count($r)===1&&$r[0]['TIPUS_MOVIMENT']==='REFUND'&&$r[0]['ESTAT']==='CONFIRMED'
            &&$r[0]['IDPAG']===null&&$r[0]['DS_ORDER']===null&&$r[0]['METODE']==='REDSYS'
            &&$r[0]['IDEMPOTENCY_KEY']===$e['idempotency_key']&&$r[0]['PROVIDER_REF']===$e['return_provider_ref']
            &&$r[0]['DATA_MOVIMENT']===$e['return_date']&&DecimalAmount::cents($r[0]['IMPORT'])===$e['return_cents']);
        $parts=self::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$e['uuid_refund']]);
        self::need(count($parts)===1&&$parts[0]['UUID_FACTURA']===$e['invoice_uuid']&&$parts[0]['TIPUS_ASSIGNACIO']==='INVOICE_REFUND'
            &&DecimalAmount::cents($parts[0]['IMPORT_ASSIGNAT'])===$e['return_cents']);
        $claim=self::rows($db,'SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY=? FOR UPDATE',['PROVIDER_REF|'.$e['return_provider_ref']]);
        self::need(count($claim)===1&&$claim[0]['UUID_PAYMENT']===$e['uuid_refund']
            &&self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? LIMIT 1 FOR UPDATE',[$e['uuid_refund']])===[]);
    }
}
