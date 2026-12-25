<?php
declare(strict_types=1);

/** UC007 read-only original search for the manual workspace. UC005 remains
 * the sole authority for the rectification classification and execution. */
final class ManualInvoiceRectificationSearch
{
    public static function criteria(mixed $criterion,mixed $raw):array
    {
        if(!is_string($criterion)||!in_array($criterion,['factNum','dni','factRel'],true)
            ||!is_string($raw)||trim($raw)!==$raw||$raw===''||!preg_match('//u',$raw)
            ||preg_match('/[\x00-\x1f\x7f]/',$raw))
            throw new InvalidArgumentException('Criteri de factura no vàlid',422);
        if($criterion==='factRel'){
            if(!preg_match('/^[1-9][0-9]{0,18}$/D',$raw)||(string)(int)$raw!==$raw)
                throw new InvalidArgumentException('Identificador de factura relacionada no vàlid',422);
            return ['factura_relacionada'=>$raw];
        }
        if(strlen($raw)>($criterion==='dni'?32:40)||preg_match('/[%_]/',$raw))
            throw new InvalidArgumentException('Introdueix el número o document exacte',422);
        return [$criterion==='dni'?'billing_nif':'num_visible'=>mb_strtoupper($raw,'UTF-8')];
    }

    /** Do not infer eligibility or expose fiscal recipient or raw payment data
     * from a UC007 result. Even R/original states are checked by UC005 there. */
    public static function project(array $result):array
    {
        if(($result['_http_status']??null)!==200||($result['ok']??null)!==true
            ||!is_array($result['results']??null)||!array_is_list($result['results'])
            ||count($result['results'])>50||($result['count']??null)!==count($result['results'])
            ||!is_bool($result['has_more']??null))
            {
                error_log('INTRA_MANUAL_SIF_REPLY action=RECTIFICATION_SEARCH http='.(int)($result['_http_status']??0));
                throw new RuntimeException('Consulta de factures no disponible',503);
            }
        $items=[];$seen=[];
        foreach($result['results'] as $r){
            $uuid=$r['uuid_factura']??null;
            if(!is_string($uuid)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/Di',$uuid)
                ||isset($seen[strtolower($uuid)])||!is_string($r['num_visible']??null)
                ||trim($r['num_visible'])===''||strlen($r['num_visible'])>40)
                throw new RuntimeException('Resultat de factura ambigu',503);
            $seen[strtolower($uuid)]=true;
            $total=$r['totals']['total']??null;
            if(!is_string($total)||!preg_match('/^-?(?:0|[1-9][0-9]{0,11})\.[0-9]{2}$/D',$total))$total=null;
            $date=$r['data_emissio']??null;
            if(!is_string($date)||!preg_match('/^\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}:\d{2})?$/D',$date))$date=null;
            $items[]=['uuid_factura'=>strtolower($uuid),'number'=>$r['num_visible'],'type'=>self::state($r['tipus_factura']??null),
                'invoice_status'=>self::state($r['estat_factura']??null),'payment_status'=>self::state($r['estat_cobrament']??null),
                'date'=>$date===null?null:substr($date,0,10),'total'=>$total,
                'before_payment'=>($r['is_before_payment']??null)===true,
                'rectificative'=>($r['is_rectificative']??null)===true,
                'rectified'=>($r['is_rectified_original']??null)===true,
                'can_rectify'=>false];
        }
        return ['items'=>$items,'has_more'=>$result['has_more'],'execution_owner'=>'UC005'];
    }

    private static function state(mixed $raw):?string
    {return is_string($raw)&&preg_match('/^[A-Z0-9_]{1,30}$/D',$raw)?$raw:null;}
}
