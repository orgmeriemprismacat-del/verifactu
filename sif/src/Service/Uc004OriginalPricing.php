<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualInvoiceOriginalPricingReader;

/** Shared original-price observer for the entity-based UC004 entry point.
 * The frozen member liability is always A_PAGAR, even when the displayed
 * fiscal price is gross. An unavailable source is explicitly NET_ONLY. */
final class Uc004OriginalPricing
{
    private const LABELS=['PROMOCIO_TEMPORAL'=>'Descompte promocional temporal','CODI_PROMO'=>'Descompte promocional',
        'TROBADES'=>'Descompte trobades','AFILIACIO_USOC'=>'Descompte afiliació USOC','ALUMNE_PRISMA'=>'Descompte Alumne PrisMa',
        'DESCOMPTE'=>'Descompte aplicat','HISTORICAL'=>'Descompte','PACK'=>'Descompte del pack','GRUP'=>'Descompte del grup'];

    public static function read(PDO $sif,PDO $web,array $selection):array
    {
        $reader=new ManualInvoiceOriginalPricingReader();$rows=[];$cache=[];
        foreach($selection as $r){
            $id=(int)$r['ID'];$idpag=(int)($r['IDPAG']??0);
            $net=Uc004MultilineModel::money(Uc004MultilineModel::cents((string)$r['A_PAGAR']));
            $row=null;
            if($idpag>0&&in_array($r['TIPUS_INSC']??null,['I','P'],true)
                &&($r['USOC_PAYMENT_MODEL']??null)!==UsocCheckoutModelPolicy::ENTITY_FINANCING){
                if(!array_key_exists($idpag,$cache)){
                    try{$cache[$idpag]=$reader->read($web,$sif,$id);}
                    catch(\DomainException|SifException|\PDOException){$cache[$idpag]=null;}
                }
                $reply=$cache[$idpag];
                if(($reply['state']??null)==='VERIFIED_ORIGINAL_PRICE'&&($reply['idpag']??null)===$idpag){
                    foreach($reply['members'] as $member)if($member['enrollment_id']===$id){
                        if($member['net']!==$net)throw SifException::conflict('UC004 original member net changed');
                        $row=['id_insc'=>$id,'base'=>$member['original_price'],'discount'=>$member['discount'],
                            'net'=>$net,'source'=>$member['source'],'components'=>$member['components']];
                        break;
                    }
                }
            }
            $rows[]=$row??['id_insc'=>$id,'base'=>$net,'discount'=>'0.00','net'=>$net,'source'=>'NET_ONLY','components'=>[]];
        }
        usort($rows,static fn($a,$b)=>$a['id_insc']<=>$b['id_insc']);
        return $rows;
    }

    /** Checked original commercial gross, in addition to the NET owner. */
    public static function summary(array $rows,array $members):array
    {
        if(!array_is_list($rows)||count($rows)!==count($members)||!$rows)
            throw SifException::conflict('UC004 original course pricing coverage incomplete');
        $seen=[];$discount=0;$gross=0;$parts=[];
        foreach($rows as $r){
            $id=$r['id_insc']??null;$source=$r['source']??null;
            if(!is_int($id)||!isset($members[$id])||isset($seen[$id])||!is_string($source)
                ||!in_array($source,['NET_ONLY','CURS_FROZEN_PROMOTION','CURS_FROZEN_AFFILIATE','CURS_VERIFIED_ORDINARY','CURS_VERIFIED_DOCUMENTARY','CURS_VERIFIED_AP','CURS_HISTORICAL_TARIFF','PACK_FROZEN_MARKERS','GRUP_ACCEPTED_QUOTE'],true)
                ||!is_array($r['components']??null)||!array_is_list($r['components'])||count($r['components'])>2)
                throw SifException::conflict('UC004 original course member differs');
            $g=Uc004MultilineModel::cents($r['base']??null);$d=Uc004MultilineModel::cents($r['discount']??null);
            $n=Uc004MultilineModel::cents($r['net']??null);
            if($n!==$members[$id]||$g-$d!==$n||($source==='NET_ONLY'&&$d!==0))
                throw SifException::conflict('UC004 original course amounts differ');
            $sum=0;$origins=[];
            foreach($r['components'] as $part){
                $origin=$part['origin']??null;
                if(!is_string($origin)||!isset(self::LABELS[$origin])||$origin==='HISTORICAL'||isset($origins[$origin])
                    ||($source==='CURS_HISTORICAL_TARIFF'&&$origin!=='DESCOMPTE')
                    ||($source==='CURS_VERIFIED_DOCUMENTARY'&&$origin!=='DESCOMPTE')
                    ||($source==='CURS_VERIFIED_AP'&&$origin!=='ALUMNE_PRISMA')
                    ||($source==='CURS_FROZEN_AFFILIATE'&&$origin!=='AFILIACIO_USOC')
                    ||($source==='CURS_FROZEN_PROMOTION'&&!in_array($origin,['PROMOCIO_TEMPORAL','CODI_PROMO','TROBADES'],true))
                    ||($source==='PACK_FROZEN_MARKERS'&&$origin!=='PACK')
                    ||($source==='GRUP_ACCEPTED_QUOTE'&&$origin!=='GRUP')
                    ||in_array($source,['NET_ONLY','CURS_VERIFIED_ORDINARY'],true))
                    throw SifException::conflict('UC004 original discount origin differs');
                $amount=Uc004MultilineModel::cents($part['amount']??null);
                if(!$amount)throw SifException::conflict('UC004 zero discount component');
                $origins[$origin]=true;$sum+=$amount;
                $label=$source==='CURS_HISTORICAL_TARIFF'&&$origin==='DESCOMPTE'?'HISTORICAL':$origin;
                $parts[$label]=($parts[$label]??0)+$amount;
            }
            if($sum!==$d)throw SifException::conflict('UC004 original course components differ');
            $seen[$id]=true;$discount+=$d;$gross+=$g;
        }
        if($gross>Uc004MultilineModel::MAX_CENTS)throw SifException::conflict('UC004 original course gross exceeds range');
        ksort($parts,SORT_STRING);
        $components=[];
        foreach($parts as $origin=>$amount)$components[]=['origin'=>$origin==='HISTORICAL'?'DESCOMPTE':$origin,
            'text'=>self::LABELS[$origin],'amount'=>Uc004MultilineModel::money($amount)];
        return ['gross'=>$gross,'discount'=>$discount,'components'=>$components];
    }

    /** Keep one attributed fiscal line in the legacy UC004 owner. */
    public static function line(array $line,array $price):array
    {
        $gross=Uc004MultilineModel::money($price['gross']);$discount=Uc004MultilineModel::money($price['discount']);
        $line['unit_price']=$line['base']=$line['import_base']=$gross;
        $line['discount_amount']=$discount;
        if($price['discount']>0){
            $line['discount_origin']='DESCOMPTE';$line['discount_mode']='AMOUNT';$line['discount_text']='Descompte';
        }
        return $line;
    }
}
