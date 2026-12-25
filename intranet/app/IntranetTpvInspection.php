<?php
declare(strict_types=1);

/** Build and project the read-only SIF contract; keep the two sources distinct. */
final class IntranetTpvInspection
{
    public static function payload(array $rows): array
    {
        $items=[];
        foreach ($rows as $r) {
            if ($r['status']!=='PARSED') continue;
            $items[]=['source_line'=>$r['record'],'ds_order'=>$r['order'],
                'movement_type'=>$r['type']==='AUTHORIZATION'?'CHARGE':'REFUND',
                'amount'=>sprintf('%d.%02d',intdiv($r['eur_cents'],100),$r['eur_cents']%100),
                'movement_date'=>$r['date']];
        }
        return ['action'=>'inspect_tpv_file','rows'=>$items];
    }

    public static function project(array $rows,?array $reply,bool $historyAvailable): array
    {
        $expected=array_column(self::payload($rows)['rows'],'ds_order','source_line');
        $items=[];
        $available=$expected===[];
        if ($expected && $reply!==null) {
            try {
                if (($reply['_http_status']??null)!==200 || ($reply['ok']??null)!==true
                    || ($reply['status']??null)!=='INSPECTED' || ($reply['mutation_performed']??null)!==false
                    || !is_array($reply['items']??null) || !array_is_list($reply['items']))
                    throw new RuntimeException('Invalid TPV inspection response');
                foreach ($reply['items'] as $item) {
                    $line=$item['record']??null;
                    if (!is_int($line)||!isset($expected[$line])||isset($items[$line])
                        || ($item['order']??null)!==$expected[$line]
                        || !in_array($item['status']??null,['MATCHED','PENDING','CONFLICT','MISSING_SOURCE','DUPLICATE'],true)
                        || !is_int($item['sif_movement_count']??null)||$item['sif_movement_count']<0
                        || ($item['status']==='MISSING_SOURCE' && $item['sif_movement_count']!==0)
                        || ($item['status']==='MATCHED' && $item['sif_movement_count']<1)
                        || (($item['difference_code']??null)!==null && (!is_string($item['difference_code']) || !preg_match('/^[A-Z_]{1,100}$/D',$item['difference_code']))))
                        throw new RuntimeException('Invalid TPV inspection item');
                    $items[$line]=$item;
                }
                if (count($items)!==count($expected)) throw new RuntimeException('Incomplete TPV inspection');
                $available=true;
            } catch (Throwable $error) {
                error_log('INTRA_TPV_SIF_INSPECTION_INVALID_RESPONSE');
                $items=[];
            }
        }
        foreach ($rows as &$r) {
            if ($r['status']!=='PARSED') continue;
            $item=$items[$r['record']]??null;
            $legacy=$r['legacy_status']??'NOT_CHECKED';
            $r['sif_status']=$item['status']??'SIF_UNAVAILABLE';
            $r['sif_movement_count']=$item['sif_movement_count']??null;
            $r['difference_code']=$item['difference_code']??null;
            $r['status']=$r['sif_status'];
            if (!$available) {
                $r['difference_code']='SIF_INSPECTION_UNAVAILABLE';
                continue;
            }
            if ($r['status']==='MISSING_SOURCE') {
                if (!$historyAvailable || $legacy==='NOT_CHECKED') {
                    $r['status']='INCOMPLETE';
                } elseif ($legacy==='ORDER_CANDIDATE') {
                    $r['status']='HISTORICAL';
                } elseif ($legacy!=='NOT_FOUND') {
                    $r['status']='CONFLICT';
                }
            } elseif ($r['status']==='MATCHED' && in_array($legacy,['AMOUNT_CONFLICT','AMBIGUOUS'],true)) {
                $r['status']='CONFLICT';
            }
        }
        unset($r);
        return ['rows'=>$rows,'sif_available'=>$available,'history_available'=>$historyAvailable];
    }
}
