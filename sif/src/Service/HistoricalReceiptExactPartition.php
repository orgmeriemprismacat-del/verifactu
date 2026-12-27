<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository as Links;
use Prisma\Sif\Exception\SifException;

/** Reconstruct a missing physical partition using existing exact allocations.
 * Integer flow, including genuinely split roots. A feasible but non-unique
 * flow is not evidence; no FIFO, proportional rounding or guessed owner. */
final class HistoricalReceiptExactPartition
{
    private static function need(bool $ok):void
    {if(!$ok)throw SifException::conflict('Historical monetary partition is not uniquely accredited');}

    /** @param array $lots UUID => ['id_insc'=>int,'amount'=>decimal]
     * @param array $lines line id => ['uuid_factura'=>UUID,'id_insc'=>int,'net_cents'=>int]
     * @param array $used line id => already physically attributed cents
     * @param array $residual invoice UUID => remaining existing allocation cents */
    public static function solve(array $lots,array $lines,array $used,array $residual):array
    {
        self::need($lots!==[]&&count($lots)<=64&&count($lines)<=200&&$residual!==[]&&count($residual)<=100);
        $edges=[];$adj=[];$balances=[];$targets=[];$total=0;
        $add=static function(string $a,string $b,int $n)use(&$edges,&$adj):void{
            if($n<=0)return;
            self::need(!isset($edges[$a][$b])&&!isset($edges[$b][$a]));
            $edges[$a][$b]=$n;$edges[$b][$a]=0;$adj[$a][]=$b;$adj[$b][]=$a;
        };
        foreach($residual as $f=>$n){self::need(Links::uuid($f)&&is_int($n)&&$n>=0&&$n<=999999999999);
            $add('f:'.$f,'T',$n);}
        foreach($lines as $id=>$l){
            $f=$l['uuid_factura'];$cap=$l['net_cents'];$spent=$used[$id]??0;
            self::need(is_int($id)&&$id>0&&Links::uuid($f)&&is_int($cap)&&is_int($spent)&&$cap>=$spent&&$spent>=0
                &&is_int($l['id_insc'])&&$l['id_insc']>0);
            if(($residual[$f]??0)>0&&$cap>$spent){$targets[$id]=$l;$add('l:'.$id,'f:'.$f,min($cap-$spent,$residual[$f]));}
        }
        foreach($lots as $u=>$l){
            $n=ManualLinkedSettlementPolicy::cents($l['amount']);$member=$l['id_insc'];
            self::need(Links::uuid($u)&&$n>0&&is_int($member)&&$member>0&&$n<=999999999999-$total);
            $total+=$n;$balances[$u]=$n;$add('S','m:'.$u,$n);
            foreach($targets as $id=>$line)if($line['id_insc']===$member)$add('m:'.$u,'l:'.$id,$n);
        }
        self::need($total===array_sum($residual));
        // BFS in residual network. Reverse arcs support constrained line
        // capacities and re-route a previously selected path deterministically.
        $path=static function(string $start,string $end,?array $skip=null)use(&$edges,$adj):?array{
            $queue=[$start];$parent=[$start=>null];$pos=0;
            while($pos<count($queue)){
                $a=$queue[$pos++];
                foreach($adj[$a]??[] as $b){
                    if(array_key_exists($b,$parent)||$edges[$a][$b]<=0||$skip===[$a,$b])continue;
                    $parent[$b]=$a;
                    if($b===$end){$p=[];while($b!==$start){$from=$parent[$b];$p[]=[$from,$b];$b=$from;}return $p;}
                    $queue[]=$b;
                }
            }
            return null;
        };
        $flow=0;$steps=0;
        while($flow<$total&&($p=$path('S','T'))!==null){
            self::need(++$steps<=20000);$n=$total-$flow;
            foreach($p as [$a,$b])$n=min($n,$edges[$a][$b]);
            foreach($p as [$a,$b]){$edges[$a][$b]-=$n;$edges[$b][$a]+=$n;}$flow+=$n;
        }
        self::need($flow===$total);
        // Any distinct integral solution can decrease at least one positive
        // lot->line edge. It exists iff that edge has an alternate residual
        // path from lot to line (then close the cycle on its reverse arc).
        $out=[];
        foreach($lots as $u=>$lot){
            $m='m:'.$u;
            foreach($adj[$m]??[] as $ln){
                if(!str_starts_with($ln,'l:'))continue;
                $n=$edges[$ln][$m];if($n<=0)continue;
                self::need($path($m,$ln,[$m,$ln])===null);
                $line=(int)substr($ln,2);$l=$targets[$line];
                $out[]=['uuid_movement'=>$u,'id_insc'=>$lot['id_insc'],'amount'=>ManualLinkedSettlementPolicy::money($n),
                    'uuid_factura'=>$l['uuid_factura'],'invoice_line_id'=>$line];
            }
        }
        usort($out,static fn($a,$b)=>strcmp($a['uuid_movement'],$b['uuid_movement'])?:$a['invoice_line_id']<=>$b['invoice_line_id']);
        return $out;
    }

    /** Existing mixed-bank owner has already reconciled all other receipts,
     * immutable raw amounts, per-member WEB and all fiscal line capacity. */
    public static function bindings(string $payment,array $family,array $lines,array $allocations):array
    {
        $lotMap=[];$remaining=[];
        foreach($allocations as $a){
            self::need(($a['UUID_PAYMENT']??null)===$payment&&($a['TIPUS_ASSIGNACIO']??null)==='INVOICE_PAYMENT'
                &&Links::uuid($f=$a['UUID_FACTURA']??null));
            $remaining[$f]=($remaining[$f]??0)+ManualLinkedSettlementPolicy::cents($a['IMPORT_ASSIGNAT']);
        }
        foreach($family['linked'][$payment]??[] as $f=>$l){
            self::need(isset($remaining[$f])&&$remaining[$f]>=$l['cents']);
            $remaining[$f]-=$l['cents'];
        }
        foreach($family['unlinked'][$payment]??[] as $l){
            $u=$l['uuid_movement'];self::need(!isset($lotMap[$u]));$lotMap[$u]=$l;
        }
        if($lotMap===[]){self::need(array_sum($remaining)===0);return [];}
        // No novel attribution to a closed/rectified fiscal document.
        foreach($family['coverage'] as $c)if(!empty($c['closed_to_new_lots']))self::need(($remaining[$c['uuid_factura']]??0)===0);
        return self::solve($lotMap,$lines,$family['used'],$remaining);
    }
}
