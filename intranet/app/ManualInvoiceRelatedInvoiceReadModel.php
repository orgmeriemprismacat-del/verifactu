<?php
declare(strict_types=1);

/**
 * Positive evidence only through the canonical UC007 invoice search.
 * Search visibility and fact_rels are not proof that no other fiscal
 * coverage exists (e.g. historic, line-only or not visible to the actor).
 * Never derive financial availability, payment authorization or an issue plan.
 */
final class ManualInvoiceRelatedInvoiceReadModel
{
    public static function read(array $ids,Closure $search):array
    {
        if(!array_is_list($ids)||$ids===[]||count($ids)>500)throw new InvalidArgumentException('Àmbit no confirmat',422);
        foreach($ids as $id)if(!is_int($id)||$id<1||$id>2147483647)throw new InvalidArgumentException('Inscripció no vàlida',422);
        if(count(array_unique($ids))!==count($ids))throw new InvalidArgumentException('Àmbit duplicat',422);
        $invoices=[];$truncated=false;
        try {
            // StudentEconomicReadRepository recognizes both source aliases.
            // UC007 search covers fact_rels plus its rectification closure.
            foreach(array_chunk($ids,200) as $chunk)foreach(['INSCRIPCIO','ENROLLMENT'] as $type){
                $reply=$search(['source_type'=>$type,'source_ids'=>$chunk]);
                if(($reply['_http_status']??null)!==200||($reply['ok']??null)!==true
                    ||!is_array($reply['results']??null)||!array_is_list($reply['results'])
                    ||count($reply['results'])>100||($reply['count']??null)!==count($reply['results'])
                    ||!is_bool($reply['has_more']??null))throw new RuntimeException('Consulta fiscal incompleta');
                $truncated=$truncated||$reply['has_more'];
                foreach($reply['results'] as $row){
                    if(!is_array($row))throw new RuntimeException('Resposta fiscal invàlida');
                    $uuid=$row['uuid_factura']??null;
                    if(!is_string($uuid)||!preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/Di',$uuid)
                        ||!is_string($row['num_visible']??null)||trim($row['num_visible'])===''||strlen($row['num_visible'])>40
                        ||!is_string($row['tipus_factura']??null)||strlen($row['tipus_factura'])>12
                        ||!is_string($row['estat_factura']??null)||strlen($row['estat_factura'])>30
                        ||!is_string($row['estat_cobrament']??null)||strlen($row['estat_cobrament'])>30
                        ||!is_bool($row['is_before_payment']??null)||!is_bool($row['is_rectificative']??null))
                        throw new RuntimeException('Projecció fiscal incompleta');
                    $summary=['uuid_factura'=>strtolower($uuid),'num_visible'=>$row['num_visible'],
                        'type'=>$row['tipus_factura'],'invoice_status'=>$row['estat_factura'],
                        'payment_status'=>$row['estat_cobrament'],'before_payment'=>$row['is_before_payment'],
                        'rectificative'=>$row['is_rectificative']];
                    $key=$summary['uuid_factura'];
                    if(isset($invoices[$key])&&$invoices[$key]!==$summary)
                        throw new RuntimeException('Factures canviades durant la consulta');
                    $invoices[$key]=$summary;
                }
            }
        } catch (RuntimeException $error) {
            return ['state'=>'UNAVAILABLE','items'=>[],'coverage_confirmed'=>false];
        }
        // Never conclude that no invoices exist, even if both searches are empty.
        return ['state'=>$truncated?'PARTIAL':'VISIBLE_RELATIONS','items'=>array_values($invoices),'coverage_confirmed'=>false];
    }

    /** A mixed receipt is approved as a whole, not as the purchase
     * selected in the form. Require exact selected-scope identity and
     * canonical UC007 visibility for every invoice in the full plan. */
    public static function mixedHistorical(array $preview,array $selected,array $receipt,Closure $search):?array
    {
        $scope=$preview['scope']??null;$mixed=$preview['mixed_receipt']??null;
        $ids=$scope['member_ids']??null;$purchases=$scope['purchases']??null;
        if(($receipt['mixed_purchase_receipt']??false)!==true||($scope['kind']??null)!=='MIXED_ORDINARY'
            ||($preview['status']??null)!=='HISTORICAL_RECEIPT_ASSIGNMENT_PREVIEW'||($preview['creates_payment']??null)!==false
            ||($preview['creates_invoice']??null)!==false||($preview['amount']??null)!==($receipt['total']??null)
            ||!is_array($ids)||!array_is_list($ids)||count($ids)<2||count($ids)>200
            ||!is_array($purchases)||!array_is_list($purchases)||count($purchases)!==count($ids)
            ||!is_array($mixed)||!is_int($mixed['binding_count']??null)||$mixed['binding_count']<0
            ||$mixed['binding_count']>500)return null;
        $found=false;$last=0;$idpags=[];
        foreach($ids as $i=>$id){
            $p=$purchases[$i];$idpag=$p['idpag']??null;
            if(!is_int($id)||$id<=$last||!is_int($idpag)||$idpag<1||isset($idpags[$idpag])
                ||($p['kind']??null)!=='CURS'||($p['member_ids']??null)!==[$id])return null;
            $last=$id;$idpags[$idpag]=true;
            if($p===$selected)$found=true;
        }
        if(!$found)return null;
        $visible=self::read($ids,$search);
        if($visible['state']!=='VISIBLE_RELATIONS')return null;
        $byId=array_column($visible['items'],null,'uuid_factura');$delta=[];$sumDelta=0;
        foreach($preview['allocations']??[] as $a){
            $f=$a['uuid_factura']??null;$n=$a['amount_cents']??null;
            if(!is_string($f)||!isset($byId[$f])||isset($delta[$f])||!is_int($n)||$n<=0)return null;
            $delta[$f]=$n;$sumDelta+=$n;
        }
        $items=[];$sum=0;$seen=[];
        foreach($mixed['full_allocations']??[] as $a){
            $f=$a['uuid_factura']??null;$n=$a['amount_cents']??null;
            if(!is_string($f)||!isset($byId[$f])||isset($seen[$f])||!is_int($n)||$n<=0||($delta[$f]??0)>$n)return null;
            $seen[$f]=true;$sum+=$n;
            $money=static fn(int $c):string=>intdiv($c,100).'.'.str_pad((string)($c%100),2,'0',STR_PAD_LEFT);
            $items[]=$byId[$f]+['amount'=>$money($n),'pending_amount'=>$money($delta[$f]??0)];
        }
        if($items===[]||array_diff_key($delta,$seen)!==[]||$sum!==(int)str_replace('.','',(string)$receipt['total'])
            ||$sumDelta!==(int)str_replace('.','',(string)$receipt['unreconciled'])||($sumDelta===0&&$mixed['binding_count']===0))return null;
        return ['assignments'=>$items,'mixed_purchase_count'=>count($ids),'binding_count'=>$mixed['binding_count']];
    }

    /** Only expose invoice links visible through UC007; never trust the raw
     * receipt result as a document-authorization capability. */
    public static function receipt(array $receipt,array $visible):array
    {
        $assignments=$receipt['invoice_assignments']??null;
        unset($receipt['invoice_assignments']);
        $receipt['invoices']=[];$receipt['invoice_visibility_complete']=false;
        if(!is_array($assignments)||!array_is_list($assignments)||count($assignments)>500
            ||!is_array($visible['items']??null))return $receipt;
        $matches=[];foreach($visible['items'] as $item)$matches[$item['uuid_factura']]=$item;
        $seen=[];$sum=0;$result=[];
        foreach($assignments as $a){
            $uuid=$a['uuid_factura']??null;$amount=$a['amount']??null;
            if(!is_string($uuid)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$uuid)
                ||isset($seen[$uuid])||!is_string($amount)||!preg_match('/^(0|[1-9][0-9]{0,8})\.[0-9]{2}$/D',$amount)
                ||$amount==='0.00')return $receipt;
            $seen[$uuid]=true;$sum+=(int)str_replace('.','',$amount);
            if(isset($matches[$uuid]))$result[]=$matches[$uuid]+['amount'=>$amount];
        }
        if(!is_string($receipt['assigned']??null)||!preg_match('/^(0|[1-9][0-9]{0,8})\.[0-9]{2}$/D',$receipt['assigned'])
            ||$sum!==(int)str_replace('.','',$receipt['assigned'])){
            $receipt['invoices']=[];return $receipt;
        }
        $receipt['invoices']=$result;
        $receipt['invoice_visibility_complete']=count($result)===count($assignments);
        return $receipt;
    }
}

