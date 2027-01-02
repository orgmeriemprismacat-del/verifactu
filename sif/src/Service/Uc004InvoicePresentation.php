<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Document rows are a lossless expansion of the fiscal course line. Do not
 * turn presentation discounts into independent economic owners. The ALTA
 * stores this exact presentation for new UC004 proposals, never older PDFs. */
final class Uc004InvoicePresentation
{
    public static function freeze(array $payload): ?array
    {
        $ctx=$payload['uc004_context']??[];
        if(isset($ctx['original_course_pricing']))return self::priced($payload,$ctx);
        if(!isset($ctx['multiline']['course_text'])&&empty($ctx['group_original_pricing']))return null;
        $first=$payload['lines'][0];
        $gross=Uc004MultilineModel::cents($first['import_base']);
        $discount=Uc004MultilineModel::cents($first['discount_amount']);
        $net=Uc004MultilineModel::cents($first['total']);
        if($first['iva_regim']!=='EXEMPT'||$first['iva_import']!=='0.00'||$gross-$discount!==$net)
            throw SifException::conflict('UC004 presentation does not reconcile to fiscal course');
        $units=array_column($ctx['group_original_pricing']??$ctx['multiline_ownership']['members'],
            isset($ctx['group_original_pricing'])?'base':'gross');
        $quantity=1;$price=$gross;
        if($units!==[]&&count(array_unique($units))===1){
            $unit=Uc004MultilineModel::cents($units[0]);
            if($unit*count($units)===$gross){$quantity=count($units);$price=$unit;}
        }
        if(isset($ctx['multiline']['course_units'])){
            $u=$ctx['multiline']['course_units'];$quantity=$u['quantity'];$price=Uc004MultilineModel::cents($u['unit_price']);
            if($quantity*$price!==$gross)throw SifException::conflict('UC004 presentation units differ from fiscal gross');
        }
        $commercial=0;
        foreach($ctx['group_original_pricing']??[] as $member)$commercial+=Uc004MultilineModel::cents($member['discount']);
        if($commercial>$discount)throw SifException::conflict('UC004 presentation discount differs');
        $rows=[['concept'=>$first['concept'],'detail'=>$first['detail'],'quantity'=>$quantity.'.00',
            'unit_price'=>Uc004MultilineModel::money($price),'total'=>Uc004MultilineModel::money($gross),
            'discount_amount'=>'0.00','iva_regim'=>'EXEMPT','exemption_reason'=>'E1','iva_pct'=>'0.00','iva_import'=>'0.00']];
        $discountRows=($ctx['multiline']['presentation_version']??null)===2 && isset($ctx['group_original_pricing'])
            ? [['Descompte de grup aplicat',$discount]] : [['Descompte de grup aplicat',$commercial],['Descompte addicional',$discount-$commercial]];
        foreach($discountRows as [$label,$amount]){
            if($amount===0)continue;
            $value='-'.Uc004MultilineModel::money($amount);
            $rows[]=['concept'=>$label,'detail'=>'','quantity'=>'1.00','unit_price'=>$value,'total'=>$value,
                'discount_amount'=>'0.00','iva_regim'=>'EXEMPT','exemption_reason'=>'E1','iva_pct'=>'0.00','iva_import'=>'0.00'];
        }
        return ['version'=>$ctx['multiline']['presentation_version']??1,'participants'=>$ctx['participant_names']??[],'lines'=>array_merge($rows,array_slice($payload['lines'],1))];
    }

    /** Legacy UC004 has one attributed NET fiscal line; its authenticated
     * presentation separates the commercial discount without inventing a
     * second economic owner. Preserve the historic V7 layout for old payloads. */
    private static function priced(array $payload,array $ctx):array
    {
        $prices=$ctx['original_course_pricing'];$byId=array_column($prices,null,'id_insc');
        $members=[];foreach($prices as $p)$members[$p['id_insc']]=Uc004MultilineModel::cents($p['net']);
        $summary=Uc004OriginalPricing::summary($prices,$members);
        $grouped=isset($ctx['line_schema']);$lines=$payload['lines'];$display=[];
        $courseLines=$grouped?[$lines[0]]:$lines;
        foreach($courseLines as $line){
            if($grouped)$price=$summary;
            else{
                $id=$line['source_id']??null;
                if(!isset($byId[$id]))throw SifException::conflict('UC004 presentation member missing');
                $price=Uc004OriginalPricing::summary([$byId[$id]],[$id=>$members[$id]]);
            }
            $gross=Uc004MultilineModel::cents($line['import_base']);
            $discount=Uc004MultilineModel::cents($line['discount_amount']);
            if($gross!==$price['gross']||$discount<$price['discount']
                ||$gross-$discount!==Uc004MultilineModel::cents($line['total'])
                ||$line['iva_regim']!=='EXEMPT'||$line['iva_import']!=='0.00')
                throw SifException::conflict('UC004 original presentation disagrees with fiscal line');
            $quantity=1;$unit=$gross;
            if($grouped){
                $units=array_column($prices,'base');
                if(count(array_unique($units))===1&&Uc004MultilineModel::cents($units[0])*count($units)===$gross){
                    $quantity=count($units);$unit=Uc004MultilineModel::cents($units[0]);
                }
                if(isset($ctx['multiline']['course_units'])){
                    $quantity=$ctx['multiline']['course_units']['quantity'];
                    $unit=Uc004MultilineModel::cents($ctx['multiline']['course_units']['unit_price']);
                    if($quantity*$unit!==$gross)throw SifException::conflict('UC004 presentation units disagree');
                }
            }
            $tax=['iva_regim'=>'EXEMPT','exemption_reason'=>'E1','iva_pct'=>'0.00','iva_import'=>'0.00','discount_amount'=>'0.00'];
            $display[]=['concept'=>$line['concept'],'detail'=>$line['detail']??'','quantity'=>$quantity.'.00',
                'unit_price'=>Uc004MultilineModel::money($unit),'total'=>Uc004MultilineModel::money($gross)]+$tax;
            $components=$price['components'];
            if($discount>$price['discount'])$components[]=['text'=>'Descompte addicional',
                'amount'=>Uc004MultilineModel::money($discount-$price['discount'])];
            foreach($components as $component){
                $minus='-'.$component['amount'];
                $display[]=['concept'=>$component['text'],'detail'=>'','quantity'=>'1.00','unit_price'=>$minus,'total'=>$minus]+$tax;
            }
        }
        if($grouped)$display=array_merge($display,array_slice($lines,1));
        return ['version'=>$ctx['multiline']['presentation_version']??1,'participants'=>$ctx['participant_names']??[],
            'lines'=>$display];
    }

    /** ALTA payload is already hash-verified by the document/mail owner. */
    public static function from(array $payload):?array
    {
        return $payload['uc004_presentation']??self::freeze($payload);
    }
}
