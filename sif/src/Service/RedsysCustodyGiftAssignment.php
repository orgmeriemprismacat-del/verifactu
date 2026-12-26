<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;

/** Fiscal application of the original custody CHARGE to an existing REGAL
 * account. No new fiscal document, enrollment root, entitlement or bank call.
 * The two independent disposition signatures bind the exact locked invoice. */
final class RedsysCustodyGiftAssignment
{
    private function __construct(private PDO $db,private string $order,private array $previous,
        private array $signed,private array $account) {}

    private static function need(bool $ok):void
    {if (!$ok) throw new \DomainException('FAC044 custody gift assignment requires reconciliation');}

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if (!$q||!$q->execute($args)) throw new \RuntimeException('FAC044 gift account read failed');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    /** No partial return / excess may be silently allocated as the gross. */
    public static function assertGross(array $old,array $signed):void
    {
        self::need(($old['return_cents']??null)===0&&($old['returns']??null)===[]
            && is_int($old['amount_cents']??null)&&$old['amount_cents']>0
            && $old['bank_balance_cents']===$old['amount_cents']
            && ($signed['decision']??null)==='CUSTODY_ASSIGN_GIFT_INVOICE'
            && ($signed['amount_cents']??null)===$old['amount_cents']
            && ($signed['receipt_sha256']??null)===$old['receipt_sha256']
            && CourseReceiptOwnershipJournal::uuid($signed['uuid_payment']??null)
            && ($old['payments']['charge']??null)===$signed['uuid_payment']);
    }

    /** The returned portion was never allocated to this fiscal account.
     * Preserve every existing refund/claim; only the remaining bank balance
     * can be attached. A different return sequence requires a new signature. */
    public static function returnsDigest(array $old):string
    {
        $returns=$old['returns']??null;
        self::need(is_array($returns)&&array_is_list($returns));
        $canonical=[];$seen=[];$sum=0;
        foreach ($returns as $r) {
            self::need(is_array($r)&&is_string($r['provider_ref']??null)&&!isset($seen[$r['provider_ref']])
                && is_int($r['cents']??null)&&$r['cents']>0&&is_string($r['date']??null));
            $seen[$r['provider_ref']]=true;$sum+=$r['cents'];
            $canonical[]=['provider_ref'=>$r['provider_ref'],'cents'=>$r['cents'],'date'=>$r['date']];
        }
        self::need($sum===($old['return_cents']??null));
        return hash('sha256',json_encode($canonical,JSON_THROW_ON_ERROR));
    }

    public static function assertAssignment(array $old,array $signed):void
    {
        if (($signed['decision']??null)==='CUSTODY_ASSIGN_GIFT_INVOICE') {
            self::assertGross($old,$signed);return;
        }
        $gross=$old['amount_cents']??null;$balance=$old['bank_balance_cents']??null;
        self::need(($signed['decision']??null)==='CUSTODY_ASSIGN_GIFT_REMAINDER'
            &&is_int($gross)&&is_int($balance)&&$balance>0&&$gross>$balance
            &&($old['return_cents']??null)===$gross-$balance
            &&($signed['amount_cents']??null)===$gross&&($signed['bank_balance_cents']??null)===$balance
            &&($signed['return_cents']??null)===$gross-$balance
            &&($signed['returns_sha256']??null)===self::returnsDigest($old)
            &&($signed['receipt_sha256']??null)===$old['receipt_sha256']
            &&CourseReceiptOwnershipJournal::uuid($signed['uuid_payment']??null)
            &&($old['payments']['charge']??null)===$signed['uuid_payment']);
    }

    private static function account(PDO $db,string $order,array $old,string $invoice):array
    {
        $i=self::rows($db,'SELECT UUID_INTENT,SOURCE_TYPE,SOURCE_ID,IDPAG,EXPECTED_AMOUNT,SNAPSHOT_JSON
            FROM redsys_payment_intent WHERE BINARY DS_ORDER=BINARY ? LIMIT 2 FOR UPDATE',[$order]);
        self::need(count($i)===1&&$i[0]['SOURCE_TYPE']==='REGAL'&&$i[0]['IDPAG']===null);
        $intent=$i[0];$scope=RedsysUnallocatedReceiptOwner::specialistScope($intent);
        $snapshot=json_decode($intent['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $operation=$snapshot['operation']['uuid']??null;
        $balance=$old['bank_balance_cents'];
        self::need(is_int($balance)&&$balance>0);
        $amount=intdiv($balance,100).'.'.str_pad((string)($balance%100),2,'0',STR_PAD_LEFT);
        self::need(CourseReceiptOwnershipJournal::uuid($operation)&&$intent['EXPECTED_AMOUNT']===$amount);
        $o=self::rows($db,'SELECT UUID_OPERATION,UUID_INTENT,SOURCE_TYPE,SOURCE_ID,OPERATION_TYPE,STATUS,
            CURRENCY,NET_AMOUNT,UUID_FACTURA,UUID_PAYMENT FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE',[$operation]);
        self::need(count($o)===1&&$o[0]['UUID_INTENT']===$intent['UUID_INTENT']&&$o[0]['SOURCE_TYPE']==='REGAL'
            && (string)$o[0]['SOURCE_ID']===(string)$intent['SOURCE_ID']&&$o[0]['OPERATION_TYPE']==='GIFT_PURCHASE'
            && $o[0]['STATUS']==='INVOICED'&&$o[0]['CURRENCY']==='EUR'&&$o[0]['NET_AMOUNT']===$amount
            && $o[0]['UUID_FACTURA']===$invoice&&$o[0]['UUID_PAYMENT']===null);
        $f=self::rows($db,'SELECT TOTAL,TIPUS_FACTURA,TIPUS_SERIE,ESTAT_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        self::need(count($f)===1&&$f[0]===['TOTAL'=>$amount,'TIPUS_FACTURA'=>'F1','TIPUS_SERIE'=>'A','ESTAT_FACTURA'=>'ISSUED']);
        $rel=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,IDPAG,DS_ORDER FROM fact_rels WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        self::need(count($rel)===1&&$rel[0]['SOURCE_TYPE']==='REGAL'&&(string)$rel[0]['SOURCE_ID']===(string)$intent['SOURCE_ID']
            && $rel[0]['RELATION_TYPE']==='ORIGIN'&&$rel[0]['IDPAG']===null&&$rel[0]['DS_ORDER']===null);
        $frozen=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$invoice);
        $fr=$frozen['payload']['relations']??null;
        self::need(is_array($fr)&&count($fr)===1&&is_array($fr[0]));
        $fr=array_change_key_case($fr[0],CASE_UPPER);
        self::need(($fr['SOURCE_TYPE']??null)==='REGAL'&&(string)($fr['SOURCE_ID']??'')===(string)$intent['SOURCE_ID']
            && ($fr['RELATION_TYPE']??null)==='ORIGIN'&&($fr['IDPAG']??null)===null&&($fr['DS_ORDER']??null)===null
            && ($frozen['payload']['totals']['total']??null)===$amount);
        InvoicePaymentReservationGuard::assertAvailable($db,$invoice);
        foreach ([
            'SELECT 1 FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE',
            'SELECT 1 FROM payment_allocation WHERE UUID_FACTURA=? LIMIT 1 FOR UPDATE',
            'SELECT 1 FROM enrollment_fund_movement WHERE UUID_FACTURA=? LIMIT 1 FOR UPDATE',
        ] as $sql) self::need(self::rows($db,$sql,[$invoice])===[]);
        return ['schema'=>'FAC044_CUSTODY_GIFT_ACCOUNT_V1','invoice_uuid'=>$invoice,'invoice_hash'=>$frozen['record']['hash'],
            'intent_uuid'=>$intent['UUID_INTENT'],'operation_uuid'=>$operation,'source_id'=>(string)$intent['SOURCE_ID'],
            'commercial_scope_sha256'=>$scope,'payment_uuid'=>$old['payments']['charge'],'amount'=>$amount];
    }

    /** Signable but not authorized context; only for the existing account.
     * The caller owns the same order lock and read-only transaction. */
    public static function preview(PDO $db,string $order):?array
    {
        $ctx=RedsysCustodyBalance::existingContext($db,$order);
        if ($ctx===null) return null;
        $old=$ctx['previous'];
        if (($old['bank_balance_cents']??0)<=0
            ||$old['custody_fingerprint']!==$ctx['fingerprint']) return null;
        $i=self::rows($db,"SELECT SNAPSHOT_JSON FROM redsys_payment_intent
            WHERE BINARY DS_ORDER=BINARY ? AND SOURCE_TYPE='REGAL' LIMIT 2 FOR UPDATE",[$order]);
        if (count($i)!==1) return null;
        $snapshot=json_decode($i[0]['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $operation=$snapshot['operation']['uuid']??null;
        if (!CourseReceiptOwnershipJournal::uuid($operation)) return null;
        $o=self::rows($db,'SELECT UUID_FACTURA FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE',[$operation]);
        if (count($o)!==1||!CourseReceiptOwnershipJournal::uuid($o[0]['UUID_FACTURA']??null)) return null;
        $account=self::account($db,$order,$old,$o[0]['UUID_FACTURA']);
        return $account+['assignment_sha256'=>self::digest($account),'bank_balance_cents'=>$old['bank_balance_cents'],
            'return_cents'=>$old['return_cents'],'returns_sha256'=>self::returnsDigest($old)];
    }

    public static function fromCurrentSource(PDO $db,string $order,array $previous):?self
    {
        // Establish the original immutable custody position and existing order lock.
        $ctx=RedsysCustodyBalance::existingContext($db,$order);
        self::need($ctx!==null&&$ctx['journal']===$previous);
        $signed=RedsysReceiptDisposition::published($order,$ctx['fingerprint']);
        if ($signed===null||!in_array($signed['decision'],['CUSTODY_ASSIGN_GIFT_INVOICE','CUSTODY_ASSIGN_GIFT_REMAINDER'],true)) return null;
        self::need(RedsysCustodyBalance::verify($db,$order,$previous));
        self::assertAssignment($previous,$signed);
        $account=self::account($db,$order,$previous,$signed['invoice_uuid']);
        self::need(hash_equals($signed['assignment_sha256'],self::digest($account)));
        return new self($db,$order,$previous,$signed,$account);
    }

    public static function digest(array $account):string
    {ksort($account,SORT_STRING);return hash('sha256',json_encode($account,JSON_THROW_ON_ERROR));}

    /** The repository receives only a capability created from the signed source. */
    public function command(PDO $db):array
    {
        self::need($db===$this->db&&RedsysCustodyBalance::verify($db,$this->order,$this->previous));
        $actual=self::account($db,$this->order,$this->previous,$this->account['invoice_uuid']);
        self::need($actual===$this->account);
        return ['uuid_payment'=>$actual['payment_uuid'],'allocation'=>['uuid_factura'=>$actual['invoice_uuid'],
            'amount'=>$actual['amount'],'allocation_type'=>'INVOICE_PAYMENT']];
    }

    public function event():array
    {
        return ['schema'=>'FAC044_CUSTODY_GIFT_ASSIGNMENT_V1','ds_order'=>$this->order,
            'previous'=>$this->previous,'account'=>$this->account,'disposition'=>$this->signed];
    }

    public static function verify(PDO $db,string $order,array $event):bool
    {
        if (($event['schema']??null)!=='FAC044_CUSTODY_GIFT_ASSIGNMENT_V1'||($event['ds_order']??null)!==$order
            ||!is_array($event['account']??null)||!is_array($event['previous']??null)||!is_array($event['disposition']??null)) return false;
        $a=$event['account'];$d=$event['disposition'];self::assertAssignment($event['previous'],$d);
        $balance=$event['previous']['bank_balance_cents'];
        $amount=intdiv($balance,100).'.'.str_pad((string)($balance%100),2,'0',STR_PAD_LEFT);
        if (($a['amount']??null)!==$amount||($d['assignment_sha256']??null)!==self::digest($a)||($d['invoice_uuid']??null)!==($a['invoice_uuid']??null)
            ||($d['uuid_payment']??null)!==($a['payment_uuid']??null)) return false;
        return RedsysCustodyBalance::verify($db,$order,$event['previous'],false,
            ['UUID_FACTURA'=>$a['invoice_uuid'],'IMPORT_ASSIGNAT'=>$a['amount'],'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']);
    }
}
