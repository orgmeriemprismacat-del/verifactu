<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** R4/S recipient-only corrections preserve the original specialist concept
 * and tax amounts, without acquiring any commercial or payment operation. */
final class SpecialistRecipientRectificationLines
{
    public static function isSpecialist(array $frozen, array $invoice):bool
    {
        $types=['PACK','GRUP','REGAL','USOC_ALUMNE','USOC_ENTITAT'];
        if(in_array($frozen['source_type']??null,$types,true))return true;
        foreach($frozen['relations']??[] as $r){
            if(in_array($r['source_type']??null,$types,true)||($r['relation_type']??null)==='USOC_ENTITY')return true;
        }
        // Older fiscal records may omit the outer source type. The original
        // immutable key is still a native owner identity, not a UI assertion.
        return preg_match('/(?:^|\|)(?:PACK|GRUP|REGAL|USOC_ALUMNE|USOC_ENTITAT|USOC_STUDENT_PART)(?:\||:|$)/D',
            (string)($invoice['IDEMPOTENCY_KEY']??''))===1;
    }

    /** Exact full negative fiscal delta from the frozen original. Never
     * choose the affected student, gift right or monetary exit here: the
     * native economic owner and UC074 approval remain separate. Partial
     * differences need an explicit, independently approved line allocation. */
    public static function fullDifference(array $invoice,array $frozen,array $aeat,array $correction):array
    {
        if(($correction['mode']??null)!=='DIFERENCIES'||isset($correction['fiscal_lines'])
            ||isset($correction['grouped_uc004_members'])||!self::isSpecialist($frozen,$invoice)
            ||($correction['amount']??null)!==self::negative($invoice['TOTAL']??null)
            ||!is_string($correction['reference']??null)||$correction['reference']==='')return $correction;
        if(($invoice['ESTAT_FACTURA']??'ISSUED')!=='ISSUED'
            ||self::cents($invoice['TOTAL'])<=0||($aeat['record']['TipoFactura']??null)!=='F1')
            throw SifException::conflict('Specialist full difference requires an unrectified original F1');
        $lines=self::copy($frozen,$aeat);
        $sums=['taxable_base'=>0,'iva_import'=>0,'total'=>0];
        foreach($lines as &$line){
            // A fiscal difference cancels the original NET consideration;
            // it is not a new sale with a negative commercial discount.
            foreach(array_keys($sums) as $field){
                $n=self::cents($line[$field]);$sums[$field]+=$n;
                $line[$field]=self::negative($line[$field]);
            }
            $line['import_base']=$line['taxable_base'];$line['discount_amount']='0.00';
        }
        unset($line);
        foreach(['taxable_base'=>'BASE_IMPOSABLE','iva_import'=>'IVA_IMPORT','total'=>'TOTAL'] as $field=>$column)
            if($sums[$field]!==self::cents($invoice[$column]??null))throw SifException::conflict('Original specialist fiscal header differs from its lines');
        $fiscal=[
            'import_base'=>self::negative($invoice['BASE_IMPOSABLE']),
            'taxable_base'=>self::negative($invoice['BASE_IMPOSABLE']),
            'iva_regim'=>$invoice['IVA_REGIM'],'iva_pct'=>$invoice['IVA_PCT'],
            'iva_import'=>self::negative($invoice['IVA_IMPORT']),'total'=>self::negative($invoice['TOTAL']),
        ];
        if(!empty($invoice['CAUSA_EXEMPCIO_NO_SUBJECTA']))$fiscal['exemption_reason']=$invoice['CAUSA_EXEMPCIO_NO_SUBJECTA'];
        elseif($invoice['IVA_REGIM']==='EXEMPT'){
            $reasons=array_unique(array_column($lines,'exemption_reason'));
            if(count($reasons)!==1)throw SifException::conflict('Original specialist exemption differs');
            $fiscal['exemption_reason']=$reasons[0];
        }
        // Never reinterpret another explicitly approved header. Preserve its
        // fields only when all values agree with the exact native delta.
        if(isset($correction['fiscal'])){
            foreach($correction['fiscal'] as $k=>$v)
                if(!array_key_exists($k,$fiscal)||$fiscal[$k]!==$v)
                    throw SifException::conflict('Specialist full difference requires exact original net fiscal totals');
        }
        $correction['fiscal']=$fiscal;$correction['fiscal_lines']=$lines;
        return $correction;
    }

    private static function cents(mixed $n):int
    {
        if(!is_string($n)||!preg_match('/^-?(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$n))
            throw SifException::conflict('Original specialist amount must be exact');
        return \Prisma\Sif\Domain\DecimalAmount::cents($n);
    }

    private static function negative(mixed $n):string
    {
        return \Prisma\Sif\Domain\DecimalAmount::format(-self::cents($n));
    }

    /** The original ALTA provides the single fiscal classification. Do not
     * invent tax codes for a mixed breakdown, or infer gross/discount from
     * the net commercial amount. Multi-tax lines need their own frozen codes. */
    public static function copy(array $frozen,array $aeat):array
    {
        $lines=$frozen['lines']??null;$tax=$aeat['record']['Desglose']['DetalleDesglose']??null;
        if(!is_array($lines)||!array_is_list($lines)||$lines===[]||count($lines)>100
            ||!is_array($tax)||$tax===[])throw SifException::conflict('Original specialist fiscal lines unavailable');
        $single=count($tax)===1?$tax[0]:null;
        $fields=array_flip(['concept','detail','import_base','discount_amount','taxable_base','iva_regim','iva_pct','iva_import',
            'total','exemption_reason','tax_code','tax_regime_key','tax_qualification']);
        $out=[];
        foreach($lines as $l){
            if(!is_array($l)||!isset($l['taxable_base'],$l['iva_regim'],$l['iva_pct'],$l['iva_import'],$l['total'])
                ||(!array_key_exists('import_base',$l)&&!array_key_exists('base',$l)))
                throw SifException::conflict('Incomplete original specialist line');
            $item=array_intersect_key($l,$fields);
            $item['import_base']=$l['import_base']??$l['base'];
            $item['discount_amount']=$l['discount_amount']??'0.00';
            if(is_array($single)){
                // Missing local classification fields can be completed only
                // from the sole actual official breakdown of this same F1.
                foreach(['tax_code'=>'Impuesto','tax_regime_key'=>'ClaveRegimen'] as $field=>$official){
                    if(!isset($single[$official])||(isset($item[$field])&&(string)$item[$field]!== (string)$single[$official]))
                        throw SifException::conflict('Original specialist tax classification differs');
                    $item[$field]=(string)$single[$official];
                }
                if($item['iva_regim']==='EXEMPT'){
                    if(!isset($single['OperacionExenta'])||($item['exemption_reason']??$single['OperacionExenta'])!==$single['OperacionExenta'])
                        throw SifException::conflict('Original specialist exemption differs');
                    $item['exemption_reason']=$single['OperacionExenta'];
                }else{
                    if(!isset($single['CalificacionOperacion'])||($item['tax_qualification']??$single['CalificacionOperacion'])!==$single['CalificacionOperacion'])
                        throw SifException::conflict('Original specialist tax qualification differs');
                    $item['tax_qualification']=$single['CalificacionOperacion'];
                }
            }
            $out[]=$item;
        }
        return $out;
    }
}

