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
        if(self::isIndependentFree($frozen,$invoice))return true;
        foreach($frozen['relations']??[] as $r){
            if(in_array($r['source_type']??null,$types,true)||($r['relation_type']??null)==='USOC_ENTITY')return true;
        }
        // Older fiscal records may omit the outer source type. The original
        // immutable key is still a native owner identity, not a UI assertion.
        return preg_match('/(?:^|\|)(?:PACK|GRUP|REGAL|USOC_ALUMNE|USOC_ENTITAT|USOC_STUDENT_PART)(?:\||:|$)/D',
            (string)($invoice['IDEMPOTENCY_KEY']??''))===1;
    }

    /** A non-native F1 with exclusively independent positive fiscal lines
     * may use the same ordinal-based fiscal correction contract. No member,
     * commercial discount allocation or economic ownership is inferred. */
    public static function isIndependentFree(array $frozen,array $invoice):bool
    {
        if(!UsocEntityRefundOwner::selected()||!ManualLinkedRuntime::fenceEnabled()
            ||($invoice['TIPUS_FACTURA']??null)!=='F1'||($invoice['TIPUS_SERIE']??null)!=='A'
            ||($frozen['relations']??null)!==[]||!is_array($frozen['lines']??null)
            ||!array_is_list($frozen['lines'])||$frozen['lines']===[]||count($frozen['lines'])>100)return false;
        foreach($frozen['lines'] as $line){
            if(!is_array($line)||!in_array($line['source_type']??null,[null,'','FREE'],true)
                ||($line['source_id']??null)!==null||!is_string($line['total']??null)
                ||!preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$line['total']))return false;
        }
        return true;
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

    /** Classifier entrypoint for specialist amount corrections. An amount
     * alone is enough only for an unambiguous single exempt original line.
     * For multiple lines the approving owner must supply the exact line
     * allocation; neither a pro-rata split nor a new fiscal concept is
     * inferred. This is purely fiscal, never a cash refund or a gift change. */
    public static function forCorrection(array $invoice,array $frozen,array $aeat,array $correction):array
    {
        if(!self::isSpecialist($frozen,$invoice)||isset($correction['grouped_uc004_members']))return $correction;
        $mode=$correction['mode']??null;
        if(!in_array($mode,['DIFERENCIES','SUBSTITUCIO'],true))return $correction;
        $expanded=self::fullDifference($invoice,$frozen,$aeat,$correction);
        if(isset($expanded['fiscal_lines']))return $expanded;
        if(($invoice['ESTAT_FACTURA']??'ISSUED')!=='ISSUED'||($aeat['record']['TipoFactura']??null)!=='F1'
            ||empty($correction['reference']))throw SifException::conflict('Specialist correction requires an identified original F1');
        $lines=self::copy($frozen,$aeat);
        if(count($lines)!==1)throw SifException::conflict('Specialist partial correction requires explicit fiscal line allocation');
        $line=$lines[0];$old=self::cents($line['total']);$target=self::cents($correction['amount']??null);
        if($old<=0||$old!==self::cents($invoice['TOTAL'])||$old!==self::cents($invoice['BASE_IMPOSABLE'])
            ||$old!==self::cents($line['taxable_base'])||$line['iva_regim']!=='EXEMPT'||$invoice['IVA_REGIM']!=='EXEMPT'
            ||$line['iva_pct']!=='0.00'||$line['iva_import']!=='0.00'||$invoice['IVA_IMPORT']!=='0.00'
            ||($mode==='DIFERENCIES'?($target>=0||$target<0-$old):($target<0||$target>$old)))
            throw SifException::conflict('Specialist correction requires explicit original line and tax evidence');
        // A no-change substitution preserves the exact original gross and
        // commercial discount. A changed consideration is a new fiscal net.
        $amount=\Prisma\Sif\Domain\DecimalAmount::format($target);
        if($mode==='DIFERENCIES'||$target!==$old){
            $line['import_base']=$amount;$line['taxable_base']=$amount;
            $line['discount_amount']='0.00';$line['total']=$amount;
        }
        $fiscal=['import_base'=>$line['import_base'],'taxable_base'=>$amount,'iva_regim'=>'EXEMPT',
            'iva_pct'=>'0.00','iva_import'=>'0.00','total'=>$amount,'exemption_reason'=>$line['exemption_reason']];
        if(isset($correction['fiscal']))foreach($correction['fiscal'] as $k=>$v)
            if(!array_key_exists($k,$fiscal)||$fiscal[$k]!==$v)
                throw SifException::conflict('Specialist correction fiscal amount differs from original line');
        $correction['fiscal']=$fiscal;$correction['fiscal_lines']=[$line];
        return $correction;
    }

    /** Exact frozen line selection for an initial specialist correction.
     * Each ordinal identifies a fiscal line in the immutable ALTA, never
     * an enrollment ID or permission to change the economic owner. */
    public static function selectableLines(array $invoice,array $frozen,array $aeat):array
    {
        if(!self::isSpecialist($frozen,$invoice)||($invoice['ESTAT_FACTURA']??null)!=='ISSUED'
            ||($aeat['record']['TipoFactura']??null)!=='F1'||$invoice['IVA_REGIM']!=='EXEMPT'
            ||$invoice['IVA_IMPORT']!=='0.00')return [];
        $lines=self::copy($frozen,$aeat);$sum=0;$members=[];
        $exemption=$lines[0]['exemption_reason']??null;
        foreach($lines as $i=>$line){
            $n=self::cents($line['total']);$sum+=$n;
            // Do not attribute a standalone commercial discount to a
            // particular participant; exact net original lines are required.
            if($n<0||$line['iva_regim']!=='EXEMPT'||$line['iva_pct']!=='0.00'||$line['iva_import']!=='0.00'
                ||self::cents($line['taxable_base'])!==$n||($line['exemption_reason']??null)!==$exemption
                ||self::cents($line['import_base'])-self::cents($line['discount_amount'])!==$n)return [];
            $members[]=['line_index'=>$i+1,'concept'=>$line['concept'],'detail'=>$line['detail']??null,
                'original_amount'=>$line['total'],'current_amount'=>$line['total']];
        }
        if($sum<=0||$sum!==self::cents($invoice['TOTAL'])||$sum!==self::cents($invoice['BASE_IMPOSABLE']))return [];
        return $members;
    }

    public static function scopedReduction(array $invoice,array $frozen,array $aeat,array $scope,string $mode,string $type):array
    {
        $members=self::selectableLines($invoice,$frozen,$aeat);
        if($members===[]||!in_array($mode,['DIFERENCIES','SUBSTITUCIO'],true)||$scope===[]||count($scope)>count($members))
            throw SifException::conflict('Original specialist line allocation unavailable');
        $lines=self::copy($frozen,$aeat);$after=[];$selected=[];$out=[];$before=[];
        foreach($members as $m)$before[$m['line_index']]=$m['current_amount'];
        $after=$before;
        foreach($scope as $row){
            $i=$row['line_index']??null;$value=$row['final_amount']??null;
            if(!is_array($row)||count($row)!==2||!is_int($i)||!isset($before[$i])||isset($selected[$i])
                ||!is_string($value)||self::cents($value)<0||self::cents($value)>=self::cents($before[$i]))
                throw SifException::validation('Invalid specialist fiscal line reduction');
            $selected[$i]=true;$after[$i]=$value;
        }
        $total=0;$gross=0;
        foreach($lines as $j=>$line){
            $i=$j+1;$net=self::cents($after[$i]);$original=self::cents($before[$i]);
            if($mode==='DIFERENCIES'&&!isset($selected[$i]))continue;
            if($mode==='DIFERENCIES'||isset($selected[$i])){
                $n=$mode==='DIFERENCIES'?$net-$original:$net;
                $money=\Prisma\Sif\Domain\DecimalAmount::format($n);
                $line['import_base']=$money;$line['taxable_base']=$money;$line['total']=$money;$line['discount_amount']='0.00';
            }
            $total+=self::cents($line['total']);$gross+=self::cents($line['import_base']);$out[]=$line;
        }
        $amount=\Prisma\Sif\Domain\DecimalAmount::format($total);
        $reference='SPECIALIST-LINES:'.hash('sha256',json_encode([$invoice['UUID_FACTURA'],$before,$after,$mode,$type],JSON_THROW_ON_ERROR));
        return ['amount'=>$amount,'reason'=>'SPECIALIST_LINE_CORRECTION','reference'=>$reference,'mode'=>$mode,
            'fiscal'=>['import_base'=>\Prisma\Sif\Domain\DecimalAmount::format($gross),'taxable_base'=>$amount,
                'iva_regim'=>'EXEMPT','iva_pct'=>'0.00','iva_import'=>'0.00','total'=>$amount,'exemption_reason'=>$lines[0]['exemption_reason']],
            'fiscal_lines'=>$out];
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


