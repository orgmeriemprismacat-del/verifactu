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
    }
    public static function assertEnrollmentAvailable(PDO $db,int $id):void
    {
        if(getenv('SIF_ENV')!=='development')return;
        $q=$db->prepare("SELECT i.* FROM redsys_payment_intent i JOIN fact_rels r ON r.UUID_FACTURA=i.SOURCE_ID
            WHERE i.SOURCE_TYPE='INVOICE_COLLECTION' AND r.SOURCE_TYPE='INSCRIPCIO' AND r.RELATION_TYPE IN ('ORIGIN','USOC_ENTITY') AND r.SOURCE_ID=?
            AND NOT EXISTS (SELECT 1 FROM payment_transaction p JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT
              WHERE BINARY p.DS_ORDER=BINARY i.DS_ORDER AND p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT='CHARGE' AND p.IMPORT=i.EXPECTED_AMOUNT
                AND a.UUID_FACTURA=i.SOURCE_ID AND a.IMPORT_ASSIGNAT=p.IMPORT) FOR UPDATE");
        if(!$q||!$q->execute([(string)$id]))throw SifException::unavailable('Enrollment invoice reservation unavailable');
        try{$rows=$q->fetchAll(PDO::FETCH_ASSOC);}finally{$q->closeCursor();}
        foreach($rows as $row){if($row['STATUS']==='CANCELLED'){InvoicePaymentLinkRecovery::assertRetired($db,$row);continue;}if(self::$settling!==[$db,$row['SOURCE_ID'],$row['DS_ORDER']])throw SifException::conflict('Enrollment has an unresolved invoice card authorization');}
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
        $q=$db->prepare("SELECT i.* FROM redsys_payment_intent i WHERE i.SOURCE_TYPE='INVOICE_COLLECTION' AND i.SOURCE_ID=?
            AND NOT EXISTS (SELECT 1 FROM payment_transaction p JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT
              WHERE BINARY p.DS_ORDER=BINARY i.DS_ORDER AND p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT='CHARGE'
                AND p.IMPORT=i.EXPECTED_AMOUNT AND a.UUID_FACTURA=i.SOURCE_ID AND a.IMPORT_ASSIGNAT=p.IMPORT) FOR UPDATE");
        if(!$q||!$q->execute([$invoice]))throw SifException::unavailable('Invoice reservation lookup unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);$q->closeCursor();
        $orders=[];foreach($rows as $row){if($row['STATUS']==='CANCELLED'){InvoicePaymentLinkRecovery::assertRetired($db,$row);continue;}$orders[]=$row['DS_ORDER'];}$rows=$orders;
        if(count($rows)===0)return;
        if(count($rows)===1&&is_string($order)&&$rows[0]===$order&&self::$settling===[$db,$invoice,$order])return;
        throw SifException::conflict('Invoice has an unresolved card authorization; reconcile before another movement');
    }
}
