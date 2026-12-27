<?php
declare(strict_types=1);
/** Read discovery only. Gift codes remain in WEB and never cross the SIF boundary. */
final class ManualInvoiceSpecialistSearch
{
    public static function exactInvoice(string $term,Closure $search,Closure $view):array
    {
        $criteria=ManualInvoiceRectificationSearch::criteria('factNum',$term);
        $reply=$search($criteria);
        $projection=ManualInvoiceRectificationSearch::project($reply);
        if($projection['has_more']||count($projection['items'])>1)
            throw new RuntimeException('Número de factura ambigu',409);
        $invoices=$projection['items'];$ids=[];$gifts=[];$uuid=null;
        if($invoices===[])return compact('invoices','ids','gifts','uuid');
        $item=$invoices[0];
        // An existing fiscal number is a lookup, not permission to reissue.
        $detail=$view($item['uuid_factura']);
        if(($detail['_http_status']??null)!==200||($detail['ok']??null)!==true
            ||($detail['invoice']['uuid_factura']??null)!==$item['uuid_factura']
            ||($detail['invoice']['num_visible']??null)!==$item['number']
            ||!is_array($detail['relations']??null)||count($detail['relations'])>500)
            throw new RuntimeException('Relacions de factura no verificables',409);
        if($item['rectificative']||$item['rectified']||$item['invoice_status']!=='ISSUED')
            return compact('invoices','ids','gifts','uuid');
        foreach($detail['relations'] as $rel){
            if(($rel['UUID_FACTURA']??null)!==$item['uuid_factura'])continue;
            $id=self::id($rel['SOURCE_ID']??null);
            if($id===null)continue;
            if(in_array($rel['SOURCE_TYPE']??null,['INSCRIPCIO','ENROLLMENT'],true))$ids[$id]=$id;
            if(($rel['SOURCE_TYPE']??null)==='REGAL')$gifts[$id]=$id;
        }
        $ids=array_values($ids);$gifts=array_values($gifts);
        if($item['before_payment'])$uuid=$item['uuid_factura'];
        return compact('invoices','ids','gifts','uuid');
    }
    public static function candidates(string $criterion,string $term,Closure $web,array $invoice):array
    {
        $gifts=$invoice['gifts'];$ids=$invoice['ids'];
        if($criterion==='REGALA'){
            $matches=$web('SELECT ID FROM regal WHERE BINARY CODI=BINARY ? LIMIT 2','s',[$term]);
            if(count($matches)>1)throw new RuntimeException('Referència REGALA ambigua',409);
            $gifts=array_column($matches,'ID');$ids=[];
        } elseif($criterion!=='INVOICE'){
            $where='';$params=[];$types='s';
            if($criterion==='IDPAG'){$where='IDPAG=?';$types='i';$params=[(int)$term];}
            elseif($criterion==='SCHOOL'){
                // USOC is the explicit WEB financing entity, not a guessed CIF.
                $where="ENTITAT='USOC' AND 'USOC' LIKE ?";
                $params=[mb_strtoupper($term,'UTF-8').'%'];
            } else {
                $col=['NAME'=>'NOM','SURNAME'=>'COGNOMS','DNI'=>'DNI','PHONE'=>'TELEFON','EMAIL'=>'CORREU'][$criterion]??null;
                if($col===null)throw new InvalidArgumentException('Criteri no vàlid',422);
                $where=$col.($criterion==='EMAIL'?" LIKE ? ESCAPE '!'":' LIKE ?');
                $params=[$criterion==='EMAIL'?'%'.strtr($term,['!'=>'!!','%'=>'!%','_'=>'!_']).'%':($criterion==='DNI'?$term.'%':'%'.$term.'%')];
            }
            $rows=$web("SELECT ID FROM inscripcions WHERE ($where) AND USOC_PAYMENT_MODEL='ENTITY_FINANCING' AND TIPUS_DESC=4 AND VALID_DESC=1 AND `INSC CURS` IN ('0','1','M') ORDER BY ID LIMIT 51",$types,$params);
            $ids=array_column($rows,'ID');

        }
        foreach([$gifts,$ids] as $list)if(count($list)>50)throw new InvalidArgumentException('Acota la cerca d’operacions especials',422);
        $out=[];
        foreach(['REGAL'=>$gifts,'USOC'=>$ids] as $kind=>$list)foreach($list as $raw){
            $id=self::id($raw);if($id===null)throw new RuntimeException('Identitat comercial no vàlida',409);
            $out[$kind.':'.$id]=['kind'=>$kind,'id'=>$id];
        }
        return array_values($out);
    }
    private static function id(mixed $raw):?int
    {
        return (is_int($raw)||is_string($raw))&&preg_match('/^[1-9][0-9]{0,9}$/D',(string)$raw)&& (int)$raw<=2147483647?(int)$raw:null;
    }
    public static function assertExistingInvoicePlan(string $uuid,array $plan):void
    {
        if(($plan['action']??null)!=='REGISTER_COLLECTION_ON_ISSUED_INVOICES'
            ||($plan['mode']??null)!=='TRANSFER'||!is_array($plan['invoice_allocations']??null)
            ||$plan['invoice_allocations']===[])
            throw new RuntimeException('La cerca per número només permet cobrar la factura original',409);
        foreach($plan['invoice_allocations'] as $row)
            if(($row['uuid_factura']??null)!==$uuid)
                throw new RuntimeException('La proposta no correspon exclusivament a la factura cercada',409);
    }
}
