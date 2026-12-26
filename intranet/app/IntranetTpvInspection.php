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

    /** Classify only safe, allowlisted diagnostics; never return a raw upstream body. */
    public static function diagnostic(?array $reply, bool $invalidContract=false): array
    {
        $http=$reply['_http_status']??null;
        $http=is_int($http)&&$http>=100&&$http<=599?$http:null;
        $reported=$reply['diagnostic_code']??null;
        $failure=$reply['_tpv_failure']??null;
        $remoteCodes=['TPV_PAY_CONFIG','TPV_PAY_ENVIRONMENT','TPV_PAY_INPUT','TPV_PAY_DATABASE',
            'TPV_PAY_AUTH','TPV_PAY_AUTH_CONFIG','TPV_PAY_AUTH_JOURNAL','TPV_PAY_AUTH_REPLAY',
            'TPV_PAY_ROLE','TPV_PAY_SNAPSHOT','TPV_PAY_QUERY','TPV_PAY_SCHEMA'];
        if ($http!==null && $http>=400 && in_array($reported,$remoteCodes,true)) $code=$reported;
        elseif ($failure==='CLIENT_ENVIRONMENT') $code='TPV_CLIENT_ENVIRONMENT';
        elseif ($failure==='CLIENT_CONFIG') $code='TPV_CLIENT_CONFIG';
        elseif ($failure==='TRANSPORT') $code='TPV_TRANSPORT';
        elseif ($http===404||$http===405) $code='TPV_ENDPOINT';
        elseif ($http===401) $code='TPV_AUTH';
        elseif ($http===403) $code='TPV_ROLE_OR_ENVIRONMENT';
        elseif ($http!==null && $http>=300 && $http<400) $code='TPV_REDIRECT';
        elseif ($http!==null && $http>=500) $code='TPV_UPSTREAM';
        elseif ($failure==='NON_JSON') $code='TPV_NON_JSON';
        elseif ($invalidContract) $code='TPV_CONTRACT';
        else $code='TPV_UNAVAILABLE';
        $remoteRef=$reply['diagnostic_ref']??null;
        $remoteRef=in_array($code,$remoteCodes,true)&&is_string($remoteRef)&&preg_match('/^[a-f0-9]{16}$/D',$remoteRef)?$remoteRef:null;
        $ref=bin2hex(random_bytes(8));
        error_log('INTRA_TPV_SIF_INSPECTION_FAIL ref='.$ref.' code='.$code.' http='.($http??'-').' pay_ref='.($remoteRef??'-'));
        return ['code'=>$code,'reference'=>$ref,'http_status'=>$http,'pay_reference'=>$remoteRef];
    }

    public static function project(array $rows,?array $reply,bool $historyAvailable): array
    {
        $expected=array_column(self::payload($rows)['rows'],'ds_order','source_line');
        $items=[];
        $available=$expected===[];
        $diagnostic=null;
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
                $diagnostic=self::diagnostic($reply,true);
                $items=[];
            }
        }
        if (!$available && $diagnostic===null) $diagnostic=self::diagnostic($reply);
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
            // This precise SIF reason is emitted only after one exact confirmed
            // REDSYS charge and valid full invoice allocations. A missing
            // validated callback is an evidence warning, not absent funds.
            if ($r['status']==='CONFLICT' && $r['difference_code']==='SIF_CHARGE_WITH_UNCONFIRMED_SOURCE'
                && ($r['type']??null)==='AUTHORIZATION' && $r['sif_movement_count']===1) {
                $r['sif_status']='REGISTERED_EVIDENCE_PENDING';
                if (!in_array($legacy,['AMOUNT_CONFLICT','AMBIGUOUS','HOLDER_CANDIDATE'],true))
                    $r['status']='REGISTERED_EVIDENCE_PENDING';
                continue;
            }
            if ($r['status']==='MISSING_SOURCE') {
                if (!$historyAvailable || $legacy==='NOT_CHECKED') {
                    $r['status']='INCOMPLETE';
                } elseif ($legacy==='ORDER_CANDIDATE') {
                    $r['status']='HISTORICAL';
                } elseif ($legacy==='HOLDER_CANDIDATE') {
                    // Same holder, amount and day, but no provable order.
                    $r['status']='POSSIBLE_MATCH';
                } elseif ($legacy!=='NOT_FOUND') {
                    $r['status']='CONFLICT';
                }
            } elseif ($r['status']==='MATCHED' && in_array($legacy,['AMOUNT_CONFLICT','AMBIGUOUS'],true)) {
                $r['status']='CONFLICT';
            }
        }
        unset($r);
        return ['rows'=>$rows,'sif_available'=>$available,'history_available'=>$historyAvailable,'sif_diagnostic'=>$diagnostic];
    }
}
