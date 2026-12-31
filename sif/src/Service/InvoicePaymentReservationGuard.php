<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use PDO;
use Prisma\Sif\Exception\SifException;

/** Shared invoice-row mutex. Pending invoice TPV orders remain a barrier
 * even when the publication flag is switched OFF. No new table dependency
 * in existing monetary writers. A callback capability is process-local,
 * never an input flag or an unverified DS_ORDER supplied by a caller. */
final class InvoicePaymentReservationGuard
{
    private static ?array $settling=null;
    public static function isSettlingInvoice(string $invoice,mixed $order):bool
    { return is_string($order)&&$order!==''&&self::$settling!==null&&self::$settling[1]===$invoice&&self::$settling[2]===$order; }

    public static function isSettlingOn(PDO $db,string $invoice,string $order):bool
    { return self::$settling===[$db,$invoice,$order]; }

    public static function duringVerifiedSettlement(PDO $db,string $invoice,string $order,callable $run):array
    {
        if (self::$settling!==null) throw new \LogicException('Nested invoice settlement');
        self::$settling=[$db,$invoice,$order];
        try{return $run();}finally{self::$settling=null;}
    }
    public static function assertPayment(PDO $db,array $payload):void
    {
        $ids=[];foreach(($payload['allocations']??[]) as $a){if(is_string($a['uuid_factura']??null))$ids[$a['uuid_factura']]=true;}
        $ids=array_keys($ids);sort($ids,SORT_STRING);
        foreach($ids as $uuid) self::assertAvailable($db,$uuid,$payload['ds_order']??null);
        Fac044UsocStudentTransfer::assertPayment($db,$payload);
    }
    public static function assertEnrollmentAvailable(PDO $db,int $id):void
    {
        if(getenv('SIF_ENV')!=='development')return;
        $q=$db->prepare("SELECT i.* FROM redsys_payment_intent i
            WHERE i.SOURCE_TYPE='INVOICE_COLLECTION' AND (
                EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=i.SOURCE_ID AND r.SOURCE_TYPE='INSCRIPCIO' AND r.RELATION_TYPE IN ('ORIGIN','USOC_ENTITY') AND r.SOURCE_ID=?)
                OR (JSON_CONTAINS_PATH(i.SNAPSHOT_JSON,'one','$.invoice_collection.shared_invoices')=1
                    AND JSON_CONTAINS(JSON_EXTRACT(i.SNAPSHOT_JSON,'$.invoice_collection.members'),JSON_OBJECT('id_insc',CAST(? AS UNSIGNED)))=1))
            AND (JSON_CONTAINS_PATH(i.SNAPSHOT_JSON,'one','$.invoice_charge_cents')=1
                OR JSON_CONTAINS_PATH(i.SNAPSHOT_JSON,'one','$.invoice_collection.shared_invoices')=1
                OR (JSON_CONTAINS_PATH(i.SNAPSHOT_JSON,'one','$.invoice_collection.kind','$.invoice_collection.fiscal_document')=0
                    AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(i.SNAPSHOT_JSON,'$.invoice_collection.partial_coverage')),'false')='false'
                    AND JSON_LENGTH(JSON_EXTRACT(i.SNAPSHOT_JSON,'$.invoice_collection.members'))>1)
                OR NOT EXISTS (SELECT 1 FROM payment_transaction p JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT
              WHERE BINARY p.DS_ORDER=BINARY i.DS_ORDER AND p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT='CHARGE' AND p.IMPORT=i.EXPECTED_AMOUNT
                AND a.UUID_FACTURA=i.SOURCE_ID AND a.IMPORT_ASSIGNAT=p.IMPORT)) FOR UPDATE");
        if(!$q||!$q->execute([(string)$id,$id]))throw SifException::unavailable('Enrollment invoice reservation unavailable');
        try{$rows=$q->fetchAll(PDO::FETCH_ASSOC);}finally{$q->closeCursor();}
        foreach($rows as $row){if($row['STATUS']==='CANCELLED'){InvoicePaymentLinkRecovery::assertRetired($db,$row);continue;}if(InvoiceCollectionSettledVersion::hasMarker($row)?InvoiceCollectionSettledVersion::proof($db,$row)!==null:(self::settledMulti($db,$row)||self::settledOrdinaryMulti($db,$row)))continue;if(self::$settling!==[$db,$row['SOURCE_ID'],$row['DS_ORDER']])throw SifException::conflict('Enrollment has an unresolved invoice card authorization');}
    }
    public static function assertAvailable(PDO $db,string $invoice,?string $order=null):void
    {
        // The invoice-link terminal is DEV-only. Preserve unrelated production/test
        // contracts; DEV custody is enforced independently of the issuance bit.
        if(getenv('SIF_ENV')!=='development')return;
        if(!$db->inTransaction())throw new \LogicException('Invoice reservation requires transaction');
        $f=$db->prepare('SELECT UUID_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE');
        if(!$f||!$f->execute([$invoice]))throw SifException::unavailable('Invoice reservation lookup unavailable');
        $exists=$f->fetchColumn();$f->closeCursor();if($exists===false)return;
        ManualExternalTpvInvoiceReceipt::assertPendingInvoice($db,$invoice);
        ManualIndependentTpvService::assertAvailable($db,$invoice,$order);
        $q=$db->prepare("SELECT i.* FROM redsys_payment_intent i WHERE i.SOURCE_TYPE='INVOICE_COLLECTION' AND (i.SOURCE_ID=? OR JSON_CONTAINS(JSON_EXTRACT(i.SNAPSHOT_JSON,'$.invoice_collection.shared_invoices'),JSON_OBJECT('uuid_factura',?))=1)
            AND (JSON_CONTAINS_PATH(i.SNAPSHOT_JSON,'one','$.invoice_charge_cents')=1
                OR JSON_CONTAINS_PATH(i.SNAPSHOT_JSON,'one','$.invoice_collection.shared_invoices')=1
                OR (JSON_CONTAINS_PATH(i.SNAPSHOT_JSON,'one','$.invoice_collection.kind','$.invoice_collection.fiscal_document')=0
                    AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(i.SNAPSHOT_JSON,'$.invoice_collection.partial_coverage')),'false')='false'
                    AND JSON_LENGTH(JSON_EXTRACT(i.SNAPSHOT_JSON,'$.invoice_collection.members'))>1)
                OR NOT EXISTS (SELECT 1 FROM payment_transaction p JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT
              WHERE BINARY p.DS_ORDER=BINARY i.DS_ORDER AND p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT='CHARGE'
                AND p.IMPORT=i.EXPECTED_AMOUNT AND a.UUID_FACTURA=i.SOURCE_ID AND a.IMPORT_ASSIGNAT=p.IMPORT)) FOR UPDATE");
        if(!$q||!$q->execute([$invoice,$invoice]))throw SifException::unavailable('Invoice reservation lookup unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);$q->closeCursor();
        $orders=[];foreach($rows as $row){if($row['STATUS']==='CANCELLED'){InvoicePaymentLinkRecovery::assertRetired($db,$row);continue;}if(InvoiceCollectionSettledVersion::hasMarker($row)?InvoiceCollectionSettledVersion::proof($db,$row)!==null:(self::settledMulti($db,$row)||self::settledOrdinaryMulti($db,$row)))continue;$orders[]=$row;}
        if(count($orders)===0)return;
        if(count($orders)===1&&is_string($order)&&$orders[0]['DS_ORDER']===$order&&self::$settling===[$db,$orders[0]['SOURCE_ID'],$order])return;
        throw SifException::conflict('Invoice has an unresolved card authorization; reconcile before another movement');
    }

    /** A split fiscal allocation may release the reservation only once
     * the original signed native link is settled with an exact journal. */
    private static function settledOrdinaryMulti(PDO $db,array $intent):bool
    {
        $scope=json_decode($intent['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR)['invoice_collection']??[];
        if(isset($scope['kind'])||count($scope['members']??[])<2||!empty($scope['partial_coverage'])||isset($scope['fiscal_document']))return false;
        $link=InvoicePaymentLinkService::one($db,'SELECT STATE,UUID_PAYMENT,DS_ORDER FROM invoice_payment_link WHERE UUID_FACTURA=? FOR UPDATE',[$intent['SOURCE_ID']]);
        if(!$link||$link['STATE']!=='SETTLED'||$link['DS_ORDER']!==$intent['DS_ORDER']||!is_string($link['UUID_PAYMENT']))return false;
        $proof=RedsysOrdinaryInvoiceReceiptAssignment::verifiedSplit($db,$link['UUID_PAYMENT'],$intent['SOURCE_ID']);
        if($proof!==null)return $proof['uuid_intent']===$intent['UUID_INTENT'];
        // Preserve the established complete native path (and V1 journals).
        // A PENDING link never clears the fence solely on a fiscal row.
        $rows=InvoicePaymentLinkService::rows($db,"SELECT a.UUID_FACTURA,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,p.IMPORT,p.DS_ORDER,p.ESTAT,p.TIPUS_MOVIMENT,p.METODE
            FROM payment_transaction p JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT WHERE p.UUID_PAYMENT=? FOR UPDATE",[$link['UUID_PAYMENT']]);
        return count($rows)===1&&$rows[0]['UUID_FACTURA']===$intent['SOURCE_ID']&&$rows[0]['TIPUS_ASSIGNACIO']==='INVOICE_PAYMENT'
            &&$rows[0]['DS_ORDER']===$intent['DS_ORDER']&&$rows[0]['ESTAT']==='CONFIRMED'&&$rows[0]['TIPUS_MOVIMENT']==='CHARGE'
            &&$rows[0]['METODE']==='REDSYS'&&$rows[0]['IMPORT']===$intent['EXPECTED_AMOUNT']&&$rows[0]['IMPORT_ASSIGNAT']===$rows[0]['IMPORT'];
    }

    /** Multiple allocations cannot satisfy the legacy one-invoice receipt
     * shortcut. Only the exact native committed link + receipt removes this
     * barrier, never a partial allocation or queue status alone. */
    private static function settledMulti(PDO $db,array $intent):bool
    {
        $snapshot=json_decode($intent['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $scope=$snapshot['invoice_collection']??[];
        if(!isset($scope['shared_invoices']))return false;
        $plan=RedsysInvoiceCollectionHandler::plan($scope);
        $link=InvoicePaymentLinkService::one($db,'SELECT * FROM invoice_payment_link WHERE UUID_FACTURA=? FOR UPDATE',[$intent['SOURCE_ID']]);
        if(!$link||$link['STATE']!=='SETTLED'||$link['DS_ORDER']!==$intent['DS_ORDER']||$link['PUBLIC_ID']!==($snapshot['public_id']??null)
            ||(int)$link['VERSION_NO']!==($snapshot['link_version']??null)||$scope['uuid_factura']!==$intent['SOURCE_ID']
            ||$intent['EXPECTED_AMOUNT']!==InvoicePaymentLinkService::money($scope['pending_cents'])
            ||(new PayloadIdempotencyValidator())->calculateHash(json_decode($link['SCOPE_JSON'],true,32,JSON_THROW_ON_ERROR))!==(new PayloadIdempotencyValidator())->calculateHash($scope))return false;
        $p=InvoicePaymentLinkService::one($db,"SELECT UUID_PAYMENT,IMPORT,IDPAG FROM payment_transaction WHERE BINARY DS_ORDER=BINARY ? AND ESTAT='CONFIRMED' AND TIPUS_MOVIMENT='CHARGE' AND METODE='REDSYS' FOR UPDATE",[$intent['DS_ORDER']]);
        if(!$p||$p['UUID_PAYMENT']!==$link['UUID_PAYMENT']||$p['IMPORT']!==$intent['EXPECTED_AMOUNT']||(int)$p['IDPAG']!==$scope['shared_idpag'])return false;
        $a=InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$p['UUID_PAYMENT']]);
        return self::matchesMultiAllocation($plan,$a);
    }

    public static function matchesMultiAllocation(array $plan,array $allocations):bool
    {
        $expected=[];$actual=[];
        foreach($plan as $part)$expected[$part['uuid_factura']]=($expected[$part['uuid_factura']]??0)+ManualLinkedSettlementPolicy::cents($part['amount']);
        foreach($allocations as $a){
            $uuid=$a['UUID_FACTURA']??null;
            if(!is_string($uuid)||isset($actual[$uuid])||($a['TIPUS_ASSIGNACIO']??null)!=='INVOICE_PAYMENT')return false;
            $actual[$uuid]=ManualLinkedSettlementPolicy::cents($a['IMPORT_ASSIGNAT']??null);
        }
        ksort($expected);ksort($actual);
        return $expected!==[]&&$expected===$actual;
    }
}

