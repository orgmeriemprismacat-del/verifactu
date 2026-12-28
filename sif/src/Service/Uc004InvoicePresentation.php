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
        if(!isset($ctx['multiline']['course_text']))return null;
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
        return ['version'=>$ctx['multiline']['presentation_version']??1,'participants'=>$ctx['participant_names'],'lines'=>array_merge($rows,array_slice($payload['lines'],1))];
    }

    /** ALTA payload is already hash-verified by the document/mail owner. */
    public static function from(array $payload):?array
    {
        return $payload['uc004_presentation']??self::freeze($payload);
    }
}
