<?php
declare(strict_types=1);

/** Build only the original commercial concept preview from the exact selected
 * WEB scope and signed SIF original prices, never a fiscal issuance payload. */
final class ManualInvoiceOriginalPricingProjection
{
    private const SOURCES=['CURS'=>['CURS_FROZEN_PROMOTION','CURS_FROZEN_AFFILIATE','CURS_VERIFIED_ORDINARY','CURS_VERIFIED_DOCUMENTARY','CURS_VERIFIED_AP','CURS_HISTORICAL_TARIFF'],
        'PACK'=>['PACK_FROZEN_MARKERS'],'GRUP'=>['GRUP_ACCEPTED_QUOTE']];
    private const LABELS=['PROMOCIO_TEMPORAL'=>'Descompte promocional temporal','CODI_PROMO'=>'Descompte promocional',
        'TROBADES'=>'Descompte trobades','AFILIACIO_USOC'=>'Descompte afiliació USOC',
        'PACK'=>'Descompte del pack','GRUP'=>'Descompte del grup','DESCOMPTE'=>'Descompte aplicat','ALUMNE_PRISMA'=>'Descompte Alumne PrisMa'];

    public static function apply(array $scope,array $reply):array
    {
        $scope['original_pricing']=['state'=>'REVIEW','lines'=>[]];
        foreach($scope['members'] as &$member){
            $member['original_price']=$member['discount']=null;
            unset($member['discount_components'],$member['price_source']);
        }
        unset($member);
        if(($reply['state']??null)!=='VERIFIED_ORIGINAL_PRICE')return $scope;
        try{
            $kind=$scope['kind']??null;
            if(!is_string($kind)||!isset(self::SOURCES[$kind])||($reply['kind']??null)!==$kind
                ||($reply['idpag']??null)!==($scope['idpag']??null)||($reply['can_issue_invoice']??null)!==false
                ||($reply['can_register_payment']??null)!==false||!is_array($reply['members']??null)
                ||!array_is_list($reply['members'])||count($reply['members'])!==count($scope['members']))
                throw new RuntimeException('Scope mismatch');
            $map=[];foreach($scope['members'] as $m){
                if(!is_int($m['enrollment_id']??null)||isset($map[$m['enrollment_id']]))throw new RuntimeException('Member mismatch');
                $map[$m['enrollment_id']]=$m;
            }
            $lines=[];$discounts=[];$gross=$discount=$net=0;$seen=[];$priced=[];
            foreach($reply['members'] as $p){
                $id=$p['enrollment_id']??null;
                if(!is_int($id)||!isset($map[$id])||isset($seen[$id])||!in_array($p['source']??null,self::SOURCES[$kind],true))
                    throw new RuntimeException('Unexpected price member');
                $m=$map[$id];
                $g=self::cents($p['original_price']??null);$d=self::cents($p['discount']??null);$n=self::cents($p['net']??null);
                if($g-$d!==$n||$n!==self::cents($m['net']??null)
                    ||!is_array($p['components']??null)||!array_is_list($p['components'])||count($p['components'])>2)
                    throw new RuntimeException('Original price changed');
                $partSum=0;$parts=[];$origins=[];
                foreach($p['components'] as $part){
                    $origin=$part['origin']??null;$amount=self::cents($part['amount']??null);
                    if(!is_string($origin)||!isset(self::LABELS[$origin])||isset($origins[$origin])||$amount===0
                        ||($kind==='PACK'&&$origin!=='PACK')||($kind==='GRUP'&&$origin!=='GRUP')
                        ||($kind==='CURS'&&in_array($origin,['PACK','GRUP'],true))
                        ||($p['source']==='CURS_FROZEN_AFFILIATE'&&$origin!=='AFILIACIO_USOC')
                        ||($p['source']==='CURS_FROZEN_PROMOTION'&&!in_array($origin,['PROMOCIO_TEMPORAL','CODI_PROMO','TROBADES'],true))
                        ||(in_array($p['source'],['CURS_VERIFIED_DOCUMENTARY','CURS_HISTORICAL_TARIFF'],true)&&$origin!=='DESCOMPTE')
                        ||($p['source']==='CURS_VERIFIED_AP'&&$origin!=='ALUMNE_PRISMA')
                        ||$p['source']==='CURS_VERIFIED_ORDINARY')
                        throw new RuntimeException('Invalid discount components');
                    $origins[$origin]=true;$partSum+=$amount;
                    $parts[]=['label'=>$p['source']==='CURS_HISTORICAL_TARIFF'?'Descompte':self::LABELS[$origin],'amount'=>self::money($amount)];
                    $label=$p['source']==='CURS_HISTORICAL_TARIFF'?'HISTORICAL':$origin;
                    $discounts[$label]=($discounts[$label]??0)+$amount;
                }
                if($partSum!==$d||(in_array($p['source'],['CURS_VERIFIED_DOCUMENTARY','CURS_VERIFIED_AP','CURS_HISTORICAL_TARIFF'],true)&&$d===0))throw new RuntimeException('Incomplete discount components');
                $gross+=$g;$discount+=$d;$net+=$n;$seen[$id]=true;
                $priced[$id]=['original_price'=>self::money($g),'discount'=>self::money($d),'discount_components'=>$parts,'price_source'=>$p['source']];
                // Do not include student, phone, address or DNI in a concept.
                $lines[]=['kind'=>'CONCEPT','concept'=>$m['title'],'amount'=>self::money($g)];
            }
            if(count($seen)!==count($map)||$net!==self::cents($scope['net']??null)||$gross-$discount!==$net)
                throw new RuntimeException('Original total differs from selected purchase');
            // PACK/GRUP discount is one distinct negative row, never included
            // in the course's amount and never repeated per participant.
            foreach($discounts as $origin=>$amount)
                $lines[]=['kind'=>'DISCOUNT','concept'=>$origin==='HISTORICAL'?'Descompte':self::LABELS[$origin],'amount'=>'-'.self::money($amount)];
            foreach($scope['members'] as &$m)$m=array_replace($m,$priced[$m['enrollment_id']]);
            unset($m);
            $scope['original_pricing']=['state'=>'VERIFIED_ORIGINAL_PRICE','lines'=>$lines,'gross'=>self::money($gross),
                'discount'=>self::money($discount),'net'=>self::money($net)];
            return $scope;
        }catch(RuntimeException $e){return $scope;}
    }
    private static function cents(mixed $v):int
    {
        if(!is_string($v)||!preg_match('/^(0|[1-9][0-9]{0,11})\.([0-9]{2})$/D',$v,$m))
            throw new RuntimeException('Exact price required');
        return (int)$m[1]*100+(int)$m[2];
    }
    private static function money(int $v):string{return intdiv($v,100).'.'.str_pad((string)($v%100),2,'0',STR_PAD_LEFT);}
}
