<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC004 V7: deterministic economic topology, independent of the fiscal
 * numbering and the enrollment fund ledger. Amounts are integer euro cents.
 * The original discount belongs to its original target. A later correction
 * reduces the *net* base; it does not restore a commercial discount.
 */
final class Uc004MultilineEconomicPlan
{
    public const SCHEMA='UC004_MULTILINE_ECONOMIC_V1';

    /** @return array<string,array> Ordered targets, M:<ID> first then E:<line order>. */
    public static function targets(array $payload):array
    {
        if(($payload['uc004_context']['line_schema']??null)!==Uc004MultilineModel::SCHEMA)
            throw SifException::conflict('UC004 V7 fiscal manifest required');
        $members=Uc004MultilineModel::validate($payload);
        $owner=$payload['uc004_context']['multiline_ownership'];
        $entity=$payload['uc004_context']['billing_entity_id'];
        $out=[];
        foreach($owner['members'] as $m){
            $id=$m['id_insc'];$idpag=$members[$id]['idpag']??null;
            if($idpag!==null&&(!is_int($idpag)||$idpag<1))throw SifException::conflict('Invalid UC004 member payment identity');
            $base=self::cents($m['net']);
            $out['M:'.$id]=['kind'=>'MEMBER','id_insc'=>$id,'idpag'=>$idpag,'entity_id'=>null,'line_order'=>1,
                'gross'=>self::cents($m['gross']),'discount'=>self::cents($m['discount']),'base'=>$base,'vat'=>0,'rate'=>0,'total'=>$base];
        }
        foreach($owner['entity_lines'] as $e){
            $order=$e['order'];$line=$payload['lines'][$order-1];
            $rate=match($line['iva_pct']){'0.00'=>0,'4.00'=>4,'10.00'=>10,'21.00'=>21,default=>throw SifException::conflict('Unexpected UC004 VAT rate')};
            $base=self::cents($line['taxable_base']);$vat=self::cents($line['iva_import']);
            if($e['entity_id']!==$entity||$vat!==self::vat($base,$rate))throw SifException::conflict('UC004 free line fiscal qualification changed');
            $out['E:'.$order]=['kind'=>'ENTITY','id_insc'=>null,'idpag'=>null,'entity_id'=>$entity,'line_order'=>$order,
                'gross'=>self::cents($line['import_base']),'discount'=>self::cents($line['discount_amount']),'base'=>$base,
                'vat'=>$vat,'rate'=>$rate,'total'=>self::cents($e['total'])];
        }
        foreach($out as $t)if($t['gross']-$t['discount']!==$t['base']||$t['base']+$t['vat']!==$t['total'])
            throw SifException::conflict('UC004 target amounts disagree');
        if(array_sum(array_column($out,'total'))!==self::cents($payload['totals']['total']))
            throw SifException::conflict('UC004 target total does not conserve invoice');
        return $out;
    }

    /** Current net fiscal bases, preserving exact rate and original targets. */
    public static function balances(array $targets):array
    {
        $out=[];
        foreach($targets as $key=>$target)$out[$key]=['base'=>$target['base'],'vat'=>$target['vat'],'total'=>$target['total']];
        return $out;
    }

    private static function assertState(array $targets,array $balances):void
    {
        if($targets===[]||array_keys($targets)!==array_keys($balances))
            throw SifException::conflict('UC004 target topology changed');
        foreach($targets as $key=>$target){
            $row=$balances[$key];
            if(!is_int($row['base']??null)||$row['base']<0||$row['base']>$target['base']
                ||($row['vat']??null)!==self::vat($row['base'],$target['rate'])
                ||($row['total']??null)!==$row['base']+$row['vat'])
                throw SifException::conflict('UC004 fiscal target balance changed');
        }
    }

    /**
     * A receipt from the invoice debtor is ordered by member ID then free line
     * order, unless an authenticated owner gives an explicit target split.
     * An enrollment-specific receipt must supply its single M:<ID> target.
     * Never transfer a credit/excess between targets.
     */
    public static function charge(array $targets,array $balances,array $paid,int $amount,?array $explicit=null):array
    {
        self::assertState($targets,$balances);
        self::assertPaid($targets,$paid);
        if($amount<1||$amount>Uc004MultilineModel::MAX_CENTS)
            throw SifException::validation('Invalid UC004 receipt amount');
        $pending=[];
        foreach($balances as $key=>$b)$pending[$key]=max(0,$b['total']-$paid[$key]);
        if($amount>array_sum($pending))throw SifException::conflict('UC004 receipt exceeds net pending balances');
        $plan=[];$left=$amount;
        if($explicit!==null){
            foreach($explicit as $key=>$cents){
                if(!isset($pending[$key])||!is_int($cents)||$cents<=0||$cents>$pending[$key]||$cents>$left)
                    throw SifException::conflict('UC004 explicit allocation exceeds target');
                $left-=$cents;
            }
            foreach($targets as $key=>$_)if(isset($explicit[$key]))$plan[$key]=$explicit[$key];
        }else{
            foreach($pending as $key=>$cap){
                $part=min($cap,$left);
                if($part>0){$plan[$key]=$part;$left-=$part;}
            }
        }
        if($left!==0)throw SifException::conflict('UC004 receipt allocation is incomplete');
        return $plan;
    }

    /** Exact net-base reduction; free-line VAT is the difference of the
     * original and remaining rounded quotas, not a separately rounded delta.
     * Returns line-grouped fiscal effects and per-target outstanding/refundable.
     */
    public static function correction(array $targets,array $before,array $paid,array $finalBases,string $mode):array
    {
        self::assertState($targets,$before);self::assertPaid($targets,$paid);
        if(!in_array($mode,['DIFERENCIES','SUBSTITUCIO'],true)||$finalBases===[])
            throw SifException::validation('UC004 explicit correction required');
        $after=$before;$changed=false;
        foreach($finalBases as $key=>$base){
            if(!isset($targets[$key])||!is_int($base)||$base<0||$base>$before[$key]['base'])
                throw SifException::conflict('UC004 correction increases or invents target balance');
            $vat=self::vat($base,$targets[$key]['rate']);
            $after[$key]=['base'=>$base,'vat'=>$vat,'total'=>$base+$vat];
            $changed=$changed||$after[$key]!==$before[$key];
        }
        if(!$changed&&$mode==='DIFERENCIES')throw SifException::conflict('UC004 no fiscal reduction');
        if($mode==='SUBSTITUCIO'&&array_sum(array_column($after,'total'))===0)
            throw SifException::conflict('Zero substituted invoice requires a full difference');
        $lines=[];$pending=[];$excess=[];
        foreach($targets as $key=>$t){
            $order=$t['line_order'];$b=$after[$key];$old=$before[$key];
            $base=$mode==='DIFERENCIES'?$b['base']-$old['base']:$b['base'];
            $vat=$mode==='DIFERENCIES'?$b['vat']-$old['vat']:$b['vat'];
            if($base!==0||$vat!==0){
                $lines[$order]??=['base'=>0,'vat'=>0,'total'=>0,'rate'=>$t['rate']];
                if($lines[$order]['rate']!==$t['rate'])throw SifException::conflict('UC004 mixed rate in same line');
                $lines[$order]['base']+=$base;$lines[$order]['vat']+=$vat;$lines[$order]['total']+=$base+$vat;
            }
            $pending[$key]=max(0,$b['total']-$paid[$key]);
            $excess[$key]=max(0,$paid[$key]-$b['total']);
        }
        ksort($lines,SORT_NUMERIC);
        return ['schema'=>self::SCHEMA,'mode'=>$mode,'before'=>$before,'after'=>$after,
            'lines'=>$lines,'pending'=>$pending,'excess'=>$excess,'total'=>array_sum(array_column($lines,'total'))];
    }

    /** Read actual receipt roots and exact earlier refund slices. The caller
     * must give the root being returned (Redsys or evidenced bank payment).
     * A fiscal correction itself never creates a refund or credit. */
    public static function refund(array $targets,array $balances,array $paid,array $roots,string $target,string $charge,int $amount):array
    {
        self::assertState($targets,$balances);self::assertPaid($targets,$paid);
        $r=$roots[$charge][$target]??null;
        if(!isset($targets[$target])||!is_array($r)||!is_int($r['charged']??null)||!is_int($r['returned']??null)
            ||$r['charged']<=0||$r['returned']<0||$r['returned']>$r['charged']
            ||$amount<=0||$amount>$r['charged']-$r['returned']
            ||$amount>max(0,$paid[$target]-$balances[$target]['total']))
            throw SifException::conflict('UC004 refund exceeds this corrected target or original receipt');
        return ['target'=>$target,'charge_uuid'=>$charge,'amount'=>$amount];
    }

    /** Validate all slices against the same starting account, consuming
     * refundable capacity sequentially so no two parts can reserve it twice. */
    public static function refundBatch(array $account,array $parts):array
    {
        if($parts===[]||!array_is_list($parts))throw SifException::conflict('UC004 empty refund scope');
        $paid=$account['state']['paid'];$roots=$account['state']['roots'];$result=[];$seen=[];
        foreach($parts as $part){
            $target=$part['target']??null;$charge=$part['charge_uuid']??null;$amount=$part['amount']??null;
            if(!is_string($target)||!is_string($charge)||!is_int($amount)||isset($seen[$target.'|'.$charge]))
                throw SifException::conflict('UC004 ambiguous return scope');
            $seen[$target.'|'.$charge]=true;
            $result[]=self::refund($account['targets'],$account['state']['balances'],$paid,$roots,$target,$charge,$amount);
            $roots[$charge][$target]['returned']+=$amount;$paid[$target]-=$amount;
        }
        usort($result,static fn($a,$b)=>[$a['target'],$a['charge_uuid']]<=>[$b['target'],$b['charge_uuid']]);
        return $result;
    }

    /** Rebuild the live state from the original signed targets and ordered,
     * immutable event evidence. Every movement is consumed once and belongs
     * to exactly one target. No negative or phantom capacities. */
    public static function replay(array $targets,array $events):array
    {
        $balances=self::balances($targets);
        $paid=array_fill_keys(array_keys($targets),0);
        $roots=[];$seen=[];$last=null;$released=[];$creditCreated=0;
        foreach($events as $event){
            $kind=$event['kind']??null;$uuid=$event['uuid']??null;
            if(!is_string($uuid)||!preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D',$uuid)||isset($seen[$uuid]))
                throw SifException::conflict('UC004 repeated or unidentified economic event');
            $seen[$uuid]=true;
            if(in_array($kind,['CHARGE','COMPENSATION'],true)){
                if($kind==='COMPENSATION'&&(!CourseReceiptOwnershipJournal::uuid($event['credit_uuid']??null)
                    ||!is_array($event['allocations']??null)||array_filter(array_keys($event['allocations']),static fn($k)=>!str_starts_with((string)$k,'M:'))!==[]))
                    throw SifException::conflict('UC004 compensation requires a money-backed member allocation');
                if(!is_array($event['allocations']??null)||!is_int($event['amount']??null))
                    throw SifException::conflict('UC004 missing native receipt attribution');
                $split=self::charge($targets,$balances,$paid,$event['amount'],$event['allocations']);
                foreach($split as $target=>$amount){
                    $paid[$target]+=$amount;
                    $roots[$uuid][$target]=['charged'=>$amount,'returned'=>0];
                }
            }elseif($kind==='CORRECTION'){
                if(!is_array($event['final_bases']??null)||!is_string($event['mode']??null))
                    throw SifException::conflict('UC004 missing native correction attribution');
                $last=self::correction($targets,$balances,$paid,$event['final_bases'],$event['mode']);
                if(($event['total']??null)!==$last['total'])throw SifException::conflict('UC004 correction total mismatch');
                foreach($last['after'] as $target=>$b)$released[$uuid][$target]=$balances[$target]['total']-$b['total'];
                $balances=$last['after'];
            }elseif(in_array($kind,['REFUND','CREDIT_CREATE'],true)){
                if(!is_array($event['refunds']??null)||!array_is_list($event['refunds'])||$event['refunds']===[])
                    throw SifException::conflict('UC004 missing original receipt refund attribution');
                $sum=0; $parts=[];
                foreach($event['refunds'] as $r){
                    if(!is_string($r['target']??null)||!is_string($r['charge_uuid']??null)||!is_int($r['amount']??null))
                        throw SifException::conflict('UC004 invalid return root');
                    $target=$r['target'];$charge=$r['charge_uuid'];$amount=$r['amount'];$key=$charge.'|'.$target;
                    if($kind==='CREDIT_CREATE'){
                        $correction=$event['rectification_uuid']??'';
                        if(!is_string($correction)||!str_starts_with($target,'M:')||$amount>($released[$correction][$target]??0))
                            throw SifException::conflict('UC004 credit exceeds attributed member correction');
                        $released[$correction][$target]-=$amount;$creditCreated+=$amount;
                    }
                    if(isset($parts[$key]))throw SifException::conflict('UC004 duplicate receipt return slice');
                    $parts[$key]=true;
                    self::refund($targets,$balances,$paid,$roots,$target,$charge,$amount);
                    $roots[$charge][$target]['returned']+=$amount;$paid[$target]-=$amount;$sum+=$amount;
                }
                if(($event['amount']??null)!==$sum)throw SifException::conflict('UC004 refund does not conserve receipt');
            }else throw SifException::conflict('UC004 unknown economic event');
        }
        $pending=[];$excess=[];
        foreach($balances as $key=>$b){
            $pending[$key]=max(0,$b['total']-$paid[$key]);
            $excess[$key]=max(0,$paid[$key]-$b['total']);
        }
        return ['balances'=>$balances,'paid'=>$paid,'roots'=>$roots,'pending'=>$pending,'excess'=>$excess,'last_correction'=>$last,'credit_created'=>$creditCreated];
    }

    private static function assertPaid(array $targets,array $paid):void
    {
        if(array_keys($targets)!==array_keys($paid))throw SifException::conflict('UC004 receipt topology changed');
        foreach($targets as $key=>$t)if(!is_int($paid[$key])||$paid[$key]<0||$paid[$key]>$t['total'])
            throw SifException::conflict('UC004 paid target exceeds original net capacity');
    }

    public static function vat(int $base,int $rate):int
    {
        if($base<0||$base>Uc004MultilineModel::MAX_CENTS||!in_array($rate,[0,4,10,21],true))
            throw SifException::validation('Invalid UC004 VAT basis');
        return intdiv($base*$rate+50,100);
    }

    public static function cents(mixed $value):int {return Uc004MultilineModel::cents($value);}
}
