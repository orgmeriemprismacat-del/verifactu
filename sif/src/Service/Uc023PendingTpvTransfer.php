<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * An abandoned checkout is not a receipt. A separately verified bank
 * transfer may reuse the same immutable ordinary course commercial event.
 * Never retire the intent or manufacture a payment/notification for it.
 */
final class Uc023PendingTpvTransfer
{
    /** Pure identity check; the caller must also prove absence of TPV money. */
    public static function identity(array $op,array $intent,int $id,int $idpag,string $amount):array
    {
        $order=$intent['DS_ORDER']??null;
        $f=json_decode((string)($intent['SNAPSHOT_JSON']??''),true,64,JSON_THROW_ON_ERROR);
        $p=$f['payment']??[];$i=$f['inscription']??[];
        $price=json_decode((string)($op['PRICE_SNAPSHOT_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        if(!is_string($order)||!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$order)
            ||!is_string($intent['UUID_INTENT']??null)||$intent['UUID_INTENT']===''
            ||!is_string($op['UUID_OPERATION']??null)||$op['UUID_OPERATION']===''
            ||($op['UUID_INTENT']??null)!==$intent['UUID_INTENT']
            ||($op['STATUS']??null)!=='INTENT_CREATED'
            ||!in_array($intent['STATUS']??null,['CREATED','PENDING'],true)
            ||($intent['SOURCE_TYPE']??null)!=='CURS'||(string)($intent['SOURCE_ID']??'')!==(string)$id
            ||(string)($intent['IDPAG']??'')!==(string)$idpag||($intent['CURRENCY']??null)!=='EUR'
            ||($op['SOURCE_TYPE']??null)!=='CURS_PAYMENT'
            ||($op['SOURCE_ID']??null)!=='ID_INSC:'.$id.'|IDPAG:'.$idpag.'|PAID_BEFORE:0'
            ||($op['CURRENCY']??null)!=='EUR'||($op['NET_AMOUNT']??null)!==$amount
            ||($intent['EXPECTED_AMOUNT']??null)!==$amount||($p['amount']??null)!==$amount
            ||($f['operation']['uuid']??null)!==($op['UUID_OPERATION']??null)
            ||(string)($i['ID']??'')!==(string)$id||(string)($p['idpag']??'')!==(string)$idpag
            ||($p['paid_before']??null)!=='0.00'||($p['before_payment_invoice_uuid']??null)!==null
            ||($price['source']??null)!=='legacy_pending_balance'||array_key_exists('contract_gross',$price)
            ||($p['contract_total']??null)!==($price['contract_total']??null)
            ||($p['fractional']??null)!==($price['fractional']??null)
            ||($price['requested_amount']??null)!==$amount||($price['paid_before']??null)!=='0.00'
            ||(string)($i['CURS']??'')!==($op['PRODUCT_CODE']??null)
            ||(string)($i['ANY']??'').'/'.str_pad((string)($i['MES']??''),2,'0',STR_PAD_LEFT)!==($op['PRODUCT_EDITION']??null))
            throw SifException::conflict('UC023 prior TPV intent differs from the requested transfer');
        return ['uuid_intent'=>$intent['UUID_INTENT'],'order'=>$order,'amount'=>$amount,
            'snapshot_sha256'=>hash('sha256',$intent['SNAPSHOT_JSON'])];
    }

    /** Before fiscal preparation/commit, the owner holds the same order lock
     * used by signed ingress and its worker, across all separate commits. */
    public static function assertOrderLock(PDO $db,string $order):void
    {
        $q=$db->prepare('SELECT IS_USED_LOCK(?) = CONNECTION_ID()');
        if(!$q||!$q->execute(['sif:redsys:order:'.substr(hash('sha256',$order),0,40)])
            ||(int)$q->fetchColumn()!==1)
            throw SifException::conflict('UC023 pending TPV requires original order lock');
        $q->closeCursor();
    }

    /** No bank cancellation needed: only no captured or reserved TPV
     * evidence. Check again in the monetary transaction, not just in AJAX. */
    public static function observe(PDO $db,array $op,int $id,int $idpag,string $amount,bool $locked,?array $candidate=null):array
    {
        $lock=$locked?' FOR UPDATE':'';
        $intents=self::rows($db,"SELECT * FROM redsys_payment_intent WHERE IDPAG=? OR
            (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=?) LIMIT 2".$lock,[$idpag,(string)$id]);
        if(count($intents)!==1)throw SifException::conflict('UC023 ambiguous TPV intention history');
        $proof=self::identity($op,$intents[0],$id,$idpag,$amount);
        if($candidate!==null){
            $f=json_decode($intents[0]['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);
            $price=json_decode($candidate['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            $tax=json_decode($candidate['TAX_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            if(substr((string)($f['course']['DATAI']??''),0,10)!==($tax['course_start_date']??null)
                ||substr((string)($f['course']['DATAF']??''),0,10)!==($tax['course_end_date']??null))
                throw SifException::conflict('UC023 prior TPV edition dates changed');
            Uc023HistoricalCommercialReconciliation::assertDiscountMatches($f['discount']??null,$price);
        }
        $order=$proof['order'];$uuid=$proof['uuid_intent'];
        $aliases=ManualIndependentHistoricalAuthorization::aliases($order);
        $args=ctype_digit($order)?$aliases:[strtoupper($order)];
        $where=ctype_digit($order)?'DS_ORDER IN ('.implode(',',array_fill(0,count($args),'?')).')':'UPPER(DS_ORDER)=?';
        $same=self::rows($db,"SELECT UUID_INTENT,DS_ORDER FROM redsys_payment_intent WHERE $where".$lock,$args);
        if(count($same)!==1||$same[0]['UUID_INTENT']!==$uuid||$same[0]['DS_ORDER']!==$order)
            throw SifException::conflict('UC023 ambiguous TPV order aliases');
        foreach(['redsys_notifications','redsys_signed_callback_evidence','fact_rels',
            'course_payment_fiscal_link','shared_receipt_verified_owner','invoice_payment_link',
            'manual_independent_tpv_reconciliation','manual_independent_tpv_authorization'] as $table)
            if(self::rows($db,"SELECT DS_ORDER FROM $table WHERE $where LIMIT 1".$lock,$args)!==[])
                throw SifException::conflict('UC023 prior TPV has economic or notification evidence');
        foreach(['redsys_payment_intent_revocation','redsys_verified_intent_retirement','redsys_callback_queue'] as $table)
            if(self::rows($db,"SELECT UUID_INTENT FROM $table WHERE UUID_INTENT=? LIMIT 1".$lock,[$uuid])!==[])
                throw SifException::conflict('UC023 prior TPV is already under another owner');
        $ref=str_replace('DS_ORDER','PROVIDER_REF',$where);
        $claim=str_replace('DS_ORDER','RECEIPT_VALUE',$where);
        if(self::rows($db,"SELECT UUID_PAYMENT FROM payment_transaction WHERE ($where) OR ($ref) LIMIT 1".$lock,[...$args,...$args])!==[]
            ||self::rows($db,"SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_TYPE IN ('DS_ORDER','PROVIDER_REF') AND ($claim) LIMIT 1".$lock,$args)!==[])
            throw SifException::conflict('UC023 prior TPV already has a payment claim');
        ManualExternalTpvReceipt::assertNotReserved($db,$order);
        return $proof;
    }

    /** Locate the order for locking only; this read is not an admission. */
    public static function orderForAnchor(PDO $db,int $id):?string
    {
        $rows=self::rows($db,"SELECT i.DS_ORDER FROM commercial_operation o JOIN redsys_payment_intent i
            ON i.UUID_INTENT=o.UUID_INTENT WHERE o.SOURCE_TYPE='CURS_PAYMENT'
            AND o.SOURCE_ID LIKE CONCAT('ID_INSC:',?,'|IDPAG:%') AND o.STATUS='INTENT_CREATED'
            AND i.STATUS IN ('CREATED','PENDING') AND o.UUID_FACTURA IS NULL AND o.UUID_PAYMENT IS NULL LIMIT 2",[(string)$id]);
        return count($rows)===1?(string)$rows[0]['DS_ORDER']:null;
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if(!$q||!$q->execute($args))throw SifException::unavailable('UC023 pending TPV evidence unavailable');
        try{return $q->fetchAll(PDO::FETCH_ASSOC);}finally{$q->closeCursor();}
    }
}
