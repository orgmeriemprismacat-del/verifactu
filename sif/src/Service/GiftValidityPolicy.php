<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC017: one calendar year from the confirmed purchase.
 * DATA_MOVIMENT follows the existing SIF Madrid wall-clock convention;
 * EXPIRES_AT is UTC, like the entitlement repository.
 * Anniversary is exclusive; clamp Feb 29 to the last day of February.
 */
final class GiftValidityPolicy
{
    public static function expiryFromMovement(mixed $value, ?string $verifiedReceiptDate = null): string
    {
        if (!is_string($value) || !preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})(?:\.(\d{1,6}))?$/D', $value, $m)) {
            throw SifException::conflict('Original gift purchase date unavailable');
        }
        $zone = new \DateTimeZone('Europe/Madrid');
        $canonical = $m[1];
        if ($verifiedReceiptDate !== null && $canonical !== $verifiedReceiptDate) {
            throw SifException::conflict('Gift purchase date differs from verified bank receipt');
        }
        $paid = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $canonical, $zone);
        if ($paid === false || $paid->format('Y-m-d H:i:s') !== $canonical || (int)$paid->format('Y') < 1000 || (int)$paid->format('Y') >= 9999) {
            throw SifException::conflict('Original gift purchase date invalid');
        }
        // The autumn overlap lacks an offset in the SQL value. Use the
        // earlier occurrence for the expiry (never extend by an extra hour).
        $year = (int)$paid->format('Y') + 1;
        $month = (int)$paid->format('m');
        $day = (int)$paid->format('d');
        $targetMonth = $paid->setDate($year, $month, 1);
        $day = min($day, (int)$targetMonth->format('t'));
        $target = sprintf('%04d-%02d-%02d %s', $year, $month, $day, $paid->format('H:i:s'));
        $anniversary = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $target, $zone);
        if ($anniversary === false) throw SifException::conflict('Gift anniversary unavailable');
        // If a wall clock hour is repeated, select its first instant.
        $wall = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $target, new \DateTimeZone('UTC'));
        $candidates = [];
        foreach ($zone->getTransitions($wall->getTimestamp()-86400, $wall->getTimestamp()+86400) as $transition) {
            $candidate = (new \DateTimeImmutable('@'.($wall->getTimestamp()-$transition['offset'])))->setTimezone($zone);
            if ($candidate->format('Y-m-d H:i:s') === $target) $candidates[] = $candidate->getTimestamp();
        }
        if ($candidates !== []) $anniversary = new \DateTimeImmutable('@'.min($candidates));
        // A spring-forward nonexistent anniversary follows PHP's local
        // normalization to the next valid time, documented for QA.
        return $anniversary->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /** Read an exact committed payment/allocation, not issue or migration time. */
    public static function fromCommittedCharge(\PDO $db, string $payment, string $invoice, string $amount, ?string $verifiedReceiptDate = null): string
    {
        $stmt = $db->prepare("SELECT p.DATA_MOVIMENT, p.IMPORT, pa.IMPORT_ASSIGNAT
            FROM payment_transaction p JOIN payment_allocation pa ON pa.UUID_PAYMENT=p.UUID_PAYMENT
            WHERE p.UUID_PAYMENT=? AND pa.UUID_FACTURA=? AND p.TIPUS_MOVIMENT='CHARGE'
            AND p.ESTAT='CONFIRMED' AND pa.TIPUS_ASSIGNACIO='INVOICE_PAYMENT'");
        if (!$stmt || !$stmt->execute([$payment,$invoice])) throw SifException::unavailable('Gift purchase date evidence unavailable');
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows)!==1 || !is_string($rows[0]['IMPORT']??null) || !is_string($rows[0]['IMPORT_ASSIGNAT']??null)
            || \Prisma\Sif\Domain\DecimalAmount::cents($rows[0]['IMPORT']) !== \Prisma\Sif\Domain\DecimalAmount::cents($amount)
            || \Prisma\Sif\Domain\DecimalAmount::cents($rows[0]['IMPORT_ASSIGNAT']) !== \Prisma\Sif\Domain\DecimalAmount::cents($amount)) {
            throw SifException::conflict('Gift purchase payment evidence mismatch');
        }
        return self::expiryFromMovement($rows[0]['DATA_MOVIMENT']??null, $verifiedReceiptDate);
    }

    /** Existing gift F1, fully funded by distinct manually verified transfers.
     * The last real movement date, not the last registration or first payment,
     * is the completion date. Do not allow a mixed or partially allocated lot. */
    public static function manualInstallmentEvidence(\PDO $db,string $invoice,string $total):array
    {
        $q=$db->prepare("SELECT p.UUID_PAYMENT,p.DATA_MOVIMENT,p.IMPORT,p.METODE,p.SOURCE_CHANNEL,p.ESTAT,p.TIPUS_MOVIMENT,p.DS_ORDER,
            p.REFERENCIA_BANCARIA,p.IDPAG,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,
            (SELECT COUNT(*) FROM payment_allocation b WHERE b.UUID_PAYMENT=p.UUID_PAYMENT) AS ALLOCATION_COUNT
            FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT
            WHERE a.UUID_FACTURA=? ORDER BY p.UUID_PAYMENT LIMIT 201".($db->inTransaction()?' FOR UPDATE':''));
        if(!$q||!$q->execute([$invoice]))throw SifException::unavailable('Gift installment evidence unavailable');
        $rows=$q->fetchAll(\PDO::FETCH_ASSOC);$verified=[];$external=[];
        foreach($rows as &$row)if($row['METODE']==='REDSYS'){
            if($row['SOURCE_CHANNEL']==='RECONCILIATION'){
                $proof=ManualExternalTpvInvoiceReceipt::verified($db,$row['UUID_PAYMENT']);
                $joint=null;foreach($proof['plan']['families']??[] as $f)if(isset($f['entity_direct'])&&$f['scope']['kind']===GiftInvoiceLinkScope::KIND&&$f['scope']['uuid_factura']===$invoice)$joint=$f;
                if($joint!==null){
                    if($joint['entity_direct']['cents']!==ManualLinkedSettlementPolicy::cents($row['IMPORT_ASSIGNAT']))throw SifException::conflict('Gift joint slice differs');
                    $row['IMPORT']=$row['IMPORT_ASSIGNAT'];$row['ALLOCATION_COUNT']=1;
                }elseif(($proof['plan']['scope']['kind']??null)!==GiftInvoiceLinkScope::KIND||$proof['proof']['invoice_uuid']!==$invoice)
                    throw SifException::conflict('Gift external receipt owner differs');
                if($proof['proof']['ds_order']!==$row['DS_ORDER'])throw SifException::conflict('Gift external order differs');
                $external[$row['UUID_PAYMENT']]=$row['DS_ORDER'];continue;
            }
            $intent=(new \Prisma\Sif\Repository\RedsysPaymentIntentRepository())->findByDsOrder($db,$row['DS_ORDER']);
            if(($intent['SOURCE_TYPE']??null)==='REGAL')GiftFirstCardInstallment::assertReceipt($db,$invoice,$row,$intent);
            else GiftInvoiceLinkScope::assertSettledCard($db,$invoice,$row);
            $verified[$row['UUID_PAYMENT']]=$row['DS_ORDER'];
        }
        unset($row);return self::manualInstallmentPlan($total,$rows,$verified,$external);
    }

    public static function manualInstallmentPlan(string $total,array $rows,array $verifiedCards=[],array $verifiedExternal=[]):array
    {
        $cap=ManualLinkedSettlementPolicy::cents($total);$sum=0;$seen=[];$refs=[];$last=null;
        if($cap<=0||count($rows)>200)throw SifException::conflict('Invalid gift installment scope');
        foreach($rows as $row){
            $uuid=$row['UUID_PAYMENT']??null;$date=$row['DATA_MOVIMENT']??null;$reference=$row['REFERENCIA_BANCARIA']??null;
            $n=ManualLinkedSettlementPolicy::cents($row['IMPORT']??null);
            $card=($row['METODE']??null)==='REDSYS';
            $order=$row['DS_ORDER']??null;
            $original=$card?in_array($row['SOURCE_CHANNEL']??null,['REDSYS','RECONCILIATION'],true)&&is_string($order)&&preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$order)
                &&is_string($uuid)&&(($row['SOURCE_CHANNEL']==='REDSYS'?$verifiedCards[$uuid]??null:$verifiedExternal[$uuid]??null)===$order)
                :($row['METODE']??null)==='TRANSFERENCIA'&&($row['SOURCE_CHANNEL']??null)==='INTRANET'&&$order===null&&is_string($reference)&&trim($reference)!=='';
            $receiptKey=$card?'CARD:'.$order:'TRANSFER:'.$reference;
            if(!is_string($uuid)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$uuid)||isset($seen[$uuid])
                ||($row['ESTAT']??null)!=='CONFIRMED'||($row['TIPUS_MOVIMENT']??null)!=='CHARGE'||!$original
                ||($row['IDPAG']??null)!==null||isset($refs[$receiptKey])
                ||(int)($row['ALLOCATION_COUNT']??0)!==1||($row['TIPUS_ASSIGNACIO']??null)!=='INVOICE_PAYMENT'
                ||$row['IMPORT_ASSIGNAT']!==$row['IMPORT']||$n<=0||$sum+$n>$cap)
                throw SifException::conflict('Gift installments require distinct fully assigned original receipts');
            self::expiryFromMovement($date); // validate real Madrid wall-clock date even for a partial
            $seen[$uuid]=true;$refs[$receiptKey]=true;$sum+=$n;
            if($last===null||strcmp($date,$last)>0)$last=$date;
        }
        $ids=array_keys($seen);sort($ids,SORT_STRING);
        return ['paid'=>ManualLinkedSettlementPolicy::money($sum),'pending'=>ManualLinkedSettlementPolicy::money($cap-$sum),
            'receipt_ids'=>$ids,'expires_at'=>$sum===$cap?self::expiryFromMovement($last):null];
    }

    public static function isUnavailable(mixed $expiry, ?\DateTimeImmutable $now = null): bool
    {
        if (!is_string($expiry) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d{1,6})?$/D',$expiry)) return true;
        $base=substr($expiry,0,19);
        $utc=new \DateTimeZone('UTC');
        $parsed=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$base,$utc);
        if ($parsed===false || $parsed->format('Y-m-d H:i:s')!==$base || (int)$parsed->format('Y')<1000) return true;
        $now ??= new \DateTimeImmutable('now',$utc);
        return new \DateTimeImmutable($expiry,$utc) <= $now;
    }
}
