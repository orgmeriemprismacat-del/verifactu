<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** FAC-001 observation only. No reconciliation run, fiscal or payment command. */
final class TpvMovementInspection
{
    public static function validate(array $payload): array
    {
        if (count($payload)!==2 || ($payload['action']??null)!=='inspect_tpv_file'
            || !is_array($payload['rows']??null) || !array_is_list($payload['rows'])
            || count($payload['rows'])<1 || count($payload['rows'])>5000) {
            throw SifException::validation('Invalid TPV inspection batch');
        }
        $seen=[];
        foreach ($payload['rows'] as $r) {
            if (!is_array($r) || count($r)!==5
                || !is_int($r['source_line']??null) || $r['source_line']<1 || isset($seen[$r['source_line']])
                || !is_string($r['ds_order']??null) || !preg_match('/^[A-Za-z0-9]{1,32}$/D',$r['ds_order'])
                || preg_match('/^0+$/D',$r['ds_order'])
                || !in_array($r['movement_type']??null,['CHARGE','REFUND'],true)
                || !is_string($r['amount']??null) || self::cents($r['amount'])===null || self::cents($r['amount'])<=0
                || !is_string($r['movement_date']??null) || !self::validDate($r['movement_date'])) {
                throw SifException::validation('Invalid TPV inspection movement');
            }
            $seen[$r['source_line']]=true;
        }
        return $payload['rows'];
    }

    private static function validDate(string $v): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v)) return false;
        $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$v);
        return $d!==false && $d->format('Y-m-d')===$v;
    }

    private static function cents(mixed $v): ?int
    {
        if (!is_string($v) && !is_int($v)) return null;
        if (!preg_match('/^(\d{1,12})(?:\.(\d{1,2})0*)?$/D',(string)$v,$m)) return null;
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }

    private static function key(string $v): string { return 'k:'.strtoupper($v); }

    /** Bounded batched SELECTs; an overflow is unavailable, never evidence of absence. */
    private static function grouped(\PDO $db,string $sql,string $column,array $keys): array
    {
        $out=[]; $total=0;
        foreach (array_chunk(array_values(array_unique($keys)),200) as $chunk) {
            $stmt=$db->prepare($sql.' IN ('.implode(',',array_fill(0,count($chunk),'?')).') LIMIT 10001');
            $stmt->execute($chunk);
            $found=$stmt->fetchAll(\PDO::FETCH_ASSOC);
            $total+=count($found);
            if (count($found)>10000 || $total>50000) throw SifException::unavailable('TPV inspection evidence exceeds review limit');
            foreach ($found as $r) $out[self::key((string)$r[$column])][]=$r;
        }
        return $out;
    }

    public function inspect(\PDO $db,array $rows): array
    {
        $orders=array_column($rows,'ds_order');
        $payments=self::grouped($db,'SELECT UUID_PAYMENT,TIPUS_MOVIMENT,METODE,IMPORT,DATA_MOVIMENT,DS_ORDER,ESTAT,SOURCE_CHANNEL FROM payment_transaction WHERE DS_ORDER','DS_ORDER',$orders);
        $notifications=self::grouped($db,'SELECT DS_ORDER,IMPORT,RESPONSE_CODE,STATUS,SIGNATURE_VALID,PAYLOAD_HASH FROM redsys_notifications WHERE DS_ORDER','DS_ORDER',$orders);
        $signed=self::grouped($db,'SELECT DS_ORDER,PAYLOAD_HASH,IMPORT,RESPONSE_CODE,STATUS FROM redsys_signed_callback_evidence WHERE DS_ORDER','DS_ORDER',$orders);
        $ids=[];
        foreach ($payments as $group) foreach ($group as $p) $ids[]=(string)$p['UUID_PAYMENT'];
        $allocations=self::grouped($db,'SELECT pa.UUID_PAYMENT,pa.UUID_FACTURA,pa.IMPORT_ASSIGNAT,f.UUID_FACTURA AS INVOICE_UUID FROM payment_allocation pa LEFT JOIN factura f ON f.UUID_FACTURA=pa.UUID_FACTURA WHERE pa.UUID_PAYMENT','UUID_PAYMENT',$ids);
        $counts=[];
        foreach ($rows as $r) {
            $key=self::csvKey($r); $counts[$key]=($counts[$key]??0)+1;
        }
        $items=[];
        foreach ($rows as $r) {
            $key=self::key($r['ds_order']);
            $items[]=self::classify($r,$payments[$key]??[],$notifications[$key]??[],$signed[$key]??[],$allocations,$counts[self::csvKey($r)]>1);
        }
        return $items;
    }

    private static function csvKey(array $r): string
    {
        // Several distinct partial refunds may share one Redsys order.
        return self::key($r['ds_order']).'|'.$r['movement_type']
            .($r['movement_type']==='REFUND'?'|'.$r['movement_date'].'|'.self::cents($r['amount']):'');
    }

    public static function classify(array $r,array $payments,array $notifications,array $signed,array $allocations,bool $duplicateCsv=false): array
    {
        $typed=array_values(array_filter($payments,static fn($p)=>($p['TIPUS_MOVIMENT']??null)===$r['movement_type']));
        $amount=self::cents($r['amount']);
        $exact=array_values(array_filter($typed,static fn($p)=>self::cents($p['IMPORT']??null)===$amount
            && substr((string)($p['DATA_MOVIMENT']??''),0,10)===$r['movement_date']));
        $result=static fn(string $status,?string $code):array=>[
            'record'=>$r['source_line'],'order'=>$r['ds_order'],'status'=>$status,
            'difference_code'=>$code,'sif_movement_count'=>count($typed),
        ];
        if ($duplicateCsv) return $result('DUPLICATE','DUPLICATE_CSV_MOVEMENT');
        foreach (array_merge($payments,$notifications,$signed) as $e) {
            if (($e['DS_ORDER']??null)!==$r['ds_order']) return $result('CONFLICT','SIF_ORDER_CASE_MISMATCH');
        }
        if (count($exact)>1 || ($r['movement_type']==='CHARGE' && count($typed)>1))
            return $result('DUPLICATE','MULTIPLE_SIF_MOVEMENTS');
        if (!$exact && $typed) return $result('CONFLICT','SIF_AMOUNT_OR_DATE_MISMATCH');
        if (!$typed && $r['movement_type']==='CHARGE' && $payments)
            return $result('CONFLICT','SIF_MOVEMENT_TYPE_MISMATCH');

        // The Redsys notification describes the original authorization, not
        // the amount/date of an individual refund. Never compare a refund to it.
        $charge=$r['movement_type']==='CHARGE';
        if (count($notifications)>1 || count($signed)>1)
            return $result('CONFLICT','AMBIGUOUS_REDSYS_EVIDENCE');
        $notification=$notifications[0]??null;
        $evidence=$signed[0]??null;
        if ($notification!==null) {
            $code=(string)($notification['RESPONSE_CODE']??'');
            if ((int)($notification['SIGNATURE_VALID']??0)!==1 || !ctype_digit($code) || (int)$code>99)
                return $result('CONFLICT','INVALID_REDSYS_NOTIFICATION');
            if ($charge && self::cents($notification['IMPORT']??null)!==$amount)
                return $result('CONFLICT','REDSYS_AMOUNT_MISMATCH');
            if ($evidence!==null && (($evidence['STATUS']??null)!=='CAPTURED'
                || ($evidence['PAYLOAD_HASH']??'')==='' || ($notification['PAYLOAD_HASH']??'')===''
                || !hash_equals((string)$notification['PAYLOAD_HASH'],(string)$evidence['PAYLOAD_HASH'])
                || (string)$evidence['RESPONSE_CODE']!==$code
                || self::cents($evidence['IMPORT']??null)!==self::cents($notification['IMPORT']??null)))
                return $result('CONFLICT','SIGNED_EVIDENCE_MISMATCH');
        } elseif ($evidence!==null && $charge) {
            $code=(string)($evidence['RESPONSE_CODE']??'');
            if (($evidence['STATUS']??null)!=='CAPTURED' || !ctype_digit($code) || (int)$code>99
                || self::cents($evidence['IMPORT']??null)!==$amount)
                return $result('CONFLICT','SIGNED_EVIDENCE_MISMATCH');
        }
        if (!$exact) {
            if ($charge && ($notification!==null || $evidence!==null))
                return $result('PENDING','REDSYS_MOVEMENT_NOT_REGISTERED');
            return $result('MISSING_SOURCE','NO_SIF_MOVEMENT');
        }
        $p=$exact[0];
        if (($p['METODE']??null)!=='REDSYS') return $result('CONFLICT','SIF_METHOD_MISMATCH');
        if (($p['ESTAT']??null)!=='CONFIRMED') return $result('PENDING','SIF_MOVEMENT_NOT_CONFIRMED');
        $links=$allocations[self::key((string)$p['UUID_PAYMENT'])]??[];
        $sum=0;
        foreach ($links as $link) {
            $c=self::cents($link['IMPORT_ASSIGNAT']??null);
            if (($link['INVOICE_UUID']??null)===null || $c===null || $c<=0)
                return $result('CONFLICT','SIF_INVALID_ALLOCATION');
            $sum+=$c;
        }
        if (!$links || $sum!==$amount) return $result('CONFLICT','SIF_ALLOCATION_AMOUNT_MISMATCH');
        // Historic provenance is explicit on the payment, not inferred from
        // the date or an old invoice. An imported charge need not have an
        // original signed callback. Never suppress contradictory or existing
        // unfinished evidence, even for an imported payment.
        if ($charge && ($p['SOURCE_CHANNEL']??null)==='MIGRATION'
            && $notification===null && $evidence===null)
            return $result('MATCHED','SIF_HISTORICAL_NO_TPV_EVIDENCE');
        // A new/unknown-origin registered movement with missing/unfinished
        // charge evidence stays visible as registered, pending verification.
        if ($charge && ($notification===null || ($notification['STATUS']??null)!=='VALIDATED'))
            return $result('CONFLICT','SIF_CHARGE_WITH_UNCONFIRMED_SOURCE');
        return $result('MATCHED',null);
    }
}
