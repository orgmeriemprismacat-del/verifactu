<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository as Links;
use Prisma\Sif\Service\ManualLinkedSettlementPolicy as Money;

/**
 * An existing fiscal receipt can have a subsequent internal monetary history.
 * This owner proves a closed provenance graph; it never reassigns those funds.
 * Only missing payment_allocation rows on existing immutable fiscal pointers
 * may be recovered when this graph is present.
 */
final class ManualHistoricalConsumptionGraph
{
    /** Return the original direct receipts and immutable transfer evidence. */
    public static function observe(PDO $db,array $lots,array $ids,bool $locked):array
    {
        $suffix=$locked?' FOR UPDATE':'';
        $q=static fn(string $sql,array $args)=>ManualHistoricalFiscalEvidence::rows($db,$sql,$args,500);
        $direct=[];$transfers=[];$edges=[];$reversals=[];$seen=[];
        for($index=0;$index<count($lots);$index++){
            $lot=$lots[$index];
            $u=$lot['UUID_MOVEMENT'];
            if(isset($seen[$u])) {
                // A fiscal slice is supported only in the original direct-only path.
                if($lot['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION')throw SifException::conflict('Duplicate historical transfer');
                $direct[]=$lot;continue;
            }
            $seen[$u]=true;
            if($lot['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION')$direct[]=$lot;
            elseif($lot['MOVEMENT_TYPE']==='INTERNAL_TRANSFER'){
                $raw=$q('SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=?'.$suffix,[$u]);
                if(count($raw)!==1||$raw[0]['MOVEMENT_TYPE']!=='INTERNAL_TRANSFER')
                    throw SifException::conflict('Original historical transfer missing');
                $transfers[$u]=$raw[0];
            }
            else throw SifException::conflict('Historical monetary exit requires its specialist owner');
            $rows=$q('SELECT * FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=? OR UUID_MOVEMENT=? ORDER BY ID LIMIT 501'.$suffix,[$u,$u]);
            foreach($rows as $edge){
                $key=(string)$edge['ID'];
                if(isset($edges[$key])&&$edges[$key]!==$edge)throw SifException::conflict('Historical consumption evidence changed');
                $edges[$key]=$edge;
                // Follow consumers beyond the original purchase; never import
                // a foreign receipt root. The same row/edge/reversal checks
                // apply to a downstream transfer outside the original IDPAG.
                $consumer=$edge['UUID_MOVEMENT'];
                if(!isset($seen[$consumer])&&$consumer!==$u){
                    $raw=$q('SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=?'.$suffix,[$consumer]);
                    if(count($raw)!==1||$raw[0]['MOVEMENT_TYPE']!=='INTERNAL_TRANSFER')
                        throw SifException::conflict('Historical monetary exit requires its specialist owner');
                    // A row already in the initial observation must not be
                    // queued twice (multiple incoming provenance edges).
                    $queued=false;
                    foreach($lots as $candidate)if($candidate['UUID_MOVEMENT']===$consumer){$queued=true;break;}
                    if(!$queued){$lots[]=$raw[0];if(count($lots)>500)throw SifException::conflict('Historical transfer graph is too large');}
                }
                if(count($edges)>2000)throw SifException::conflict('Historical transfer graph is too large');
            }
            $rows=$q('SELECT * FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 501'.$suffix,[$u]);
            if($rows!==[]){
                if(count($rows)!==1||$lot['MOVEMENT_TYPE']!=='INTERNAL_TRANSFER')throw SifException::conflict('Historical receipt reversal requires its specialist owner');
                $r=$rows[0];
                if($q('SELECT ID FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=? OR UUID_MOVEMENT=? LIMIT 501'.$suffix,[$r['UUID_MOVEMENT'],$r['UUID_MOVEMENT']])!==[]
                    ||$q('SELECT ID FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 501'.$suffix,[$r['UUID_MOVEMENT']])!==[])
                    throw SifException::conflict('Historical reversal has a further lifecycle');
                $reversals[$u]=$r;
            }
        }
        if($transfers===[]&&$edges===[]&&$reversals===[])return ['lots'=>$direct,'graph'=>null];
        // Inspect raw original pointers rather than accepting a derived fiscal
        // slice as the identity of a consumer. The ledger may contain slices
        // in other cases, but those require their own provenance terminal.
        $roots=[];
        foreach($direct as $lot){
            $u=$lot['UUID_MOVEMENT'];
            if(isset($roots[$u])||($lot['FISCAL_SLICE_ID']??null)!==null)
                throw SifException::conflict('Consumed historical fiscal slices require their own owner');
            $raw=$q('SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=?'.$suffix,[$u]);
            if(count($raw)!==1||$raw[0]['UUID_FACTURA']!==$lot['UUID_FACTURA']||$raw[0]['ID_FACTURA_LINIA']!==$lot['ID_FACTURA_LINIA'])
                throw SifException::conflict('Consumed historical receipt needs immutable original fiscal pointers');
            $roots[$u]=$raw[0];
        }
        ksort($roots);ksort($transfers);ksort($edges,SORT_NUMERIC);ksort($reversals);
        $graph=['roots'=>$roots,'transfers'=>$transfers,'edges'=>array_values($edges),'reversals'=>$reversals];
        self::originalPaid($graph,array_fill_keys($ids,'0.00'),false);
        return ['lots'=>$direct,'graph'=>$graph];
    }

    /** Validate each exact provenance edge in chronological order. Active
     * transfers only change the observed member balance, not the receipt cap.
     * With no fiscal references on the transfer itself, no new fiscal target
     * can be inferred. Outbound chains may cross membership, but every source must be
     * descended exclusively from an original receipt. No new fiscal target,
     * incoming foreign funds, credits, exits or ambiguity. */
    public static function originalPaid(array $graph,array $paid,bool $compare=true):array
    {
        $credits=[];$actual=array_fill_keys(array_keys($paid),0);$original=$actual;
        $transfers=$graph['transfers'];$reversals=$graph['reversals'];$roots=$graph['roots'];
        if($transfers===[]||array_diff_key($reversals,$transfers)!==[])throw SifException::conflict('Incomplete historical transfer graph');
        foreach($roots as $u=>$r){
            $id=(int)$r['ID_INSC_DESTI'];$n=Money::cents($r['IMPORT']);
            if(!Links::uuid($u)||$u!==$r['UUID_MOVEMENT']||!Links::uuid($r['UUID_PAYMENT']??null)
                ||$r['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||!Links::uuid($r['UUID_FACTURA']??null)||(int)$r['ID_FACTURA_LINIA']<1
                ||$r['ID_INSC_ORIGEN']!==null||$r['UUID_CREDIT']!==null||$r['REVERSES_UUID_MOVEMENT']!==null
                ||$r['CURRENCY']!=='EUR'||!isset($actual[$id])||$n<=0||(int)$r['ID']<1)
                throw SifException::conflict('Invalid historical transfer receipt root');
            $actual[$id]+=$n;$original[$id]+=$n;$credits[$u]=['amount'=>$n,'id'=>$id,'order'=>(int)$r['ID']];
        }
        foreach($transfers as $u=>$t){
            $src=(int)$t['ID_INSC_ORIGEN'];$dest=(int)$t['ID_INSC_DESTI'];$n=Money::cents($t['IMPORT']);
            if(!Links::uuid($u)||$u!==$t['UUID_MOVEMENT']||isset($credits[$u])||$t['MOVEMENT_TYPE']!=='INTERNAL_TRANSFER'
                ||$src<1||$dest<1||$src===$dest||$n<=0||(int)$t['ID']<1||$t['CURRENCY']!=='EUR')
                throw SifException::conflict('Invalid or foreign historical transfer');
            foreach(['UUID_PAYMENT','UUID_CREDIT','UUID_FACTURA','ID_FACTURA_LINIA','SOURCE_UUID_FACTURA','DESTINATION_UUID_FACTURA','REVERSES_UUID_MOVEMENT'] as $field)
                if(!array_key_exists($field,$t)||$t[$field]!==null)throw SifException::conflict('Historical transfer has specialist fiscal or monetary scope');
            $credits[$u]=['amount'=>$n,'id'=>$dest,'order'=>(int)$t['ID']];
            if(isset($reversals[$u])){
                $r=$reversals[$u];
                if(!Links::uuid($r['UUID_MOVEMENT']??null)||$r['MOVEMENT_TYPE']!=='REVERSAL'||$r['REVERSES_UUID_MOVEMENT']!==$u
                    ||(int)$r['ID']<=(int)$t['ID']||$r['CURRENCY']!=='EUR'||Money::cents($r['IMPORT'])!==$n)
                    throw SifException::conflict('Historical transfer reversal differs');
                foreach(['UUID_PAYMENT','UUID_CREDIT','UUID_FACTURA','ID_FACTURA_LINIA','ID_INSC_ORIGEN','ID_INSC_DESTI','SOURCE_UUID_FACTURA','DESTINATION_UUID_FACTURA'] as $field)
                    if(!array_key_exists($field,$r)||$r[$field]!==null)throw SifException::conflict('Historical reversal has foreign scope');
            }else{
                if(array_key_exists($src,$actual))$actual[$src]-=$n;
                if(array_key_exists($dest,$actual))$actual[$dest]+=$n;
            }
        }
        $parts=[];$active=[];$seen=[];$edgesByTransfer=[];
        foreach($graph['edges'] as $e){
            $u=$e['UUID_MOVEMENT'];$s=$e['UUID_SOURCE_MOVEMENT'];$n=Money::cents($e['IMPORT']);
            $source=$credits[$s]??null;$t=$transfers[$u]??null;$key=$u.'|'.$s;
            if(!$source||!$t||isset($seen[$key])||$e['RELATION_TYPE']!=='CONSUMES'||$n<=0
                ||$source['id']!==(int)$t['ID_INSC_ORIGEN']||$source['order']>=(int)$t['ID']
                ||isset($reversals[$s]))
                throw SifException::conflict('Invalid historical transfer provenance');
            $seen[$key]=true;$edgesByTransfer[$u][]=$e;$parts[$u]=($parts[$u]??0)+$n;
            if(!isset($reversals[$u]))$active[$s]=($active[$s]??0)+$n;
        }
        foreach($transfers as $u=>$t)if(($parts[$u]??0)!==Money::cents($t['IMPORT']))
            throw SifException::conflict('Incomplete original transfer provenance');
        foreach($active as $s=>$n)if($n>$credits[$s]['amount'])throw SifException::conflict('Historical source overconsumed');
        // Validate historical capacity at each event, including transfers
        // subsequently reversed; a reversal cannot legitimize an overdraw.
        $events=[];
        foreach($transfers as $u=>$t){$events[]=[(int)$t['ID'],$u,false];if(isset($reversals[$u]))$events[]=[(int)$reversals[$u]['ID'],$u,true];}
        usort($events,static fn($a,$b)=>$a[0]<=>$b[0]);$used=[];$orders=[];
        foreach($events as [$order,$u,$reverse]){
            if(isset($orders[$order]))throw SifException::conflict('Ambiguous historical movement order');
            $orders[$order]=true;
            foreach($edgesByTransfer[$u] as $e){
                $s=$e['UUID_SOURCE_MOVEMENT'];$n=Money::cents($e['IMPORT']);
                $used[$s]=($used[$s]??0)+($reverse?-$n:$n);
                if($used[$s]<0||$used[$s]>$credits[$s]['amount'])throw SifException::conflict('Historical transfer exceeded original lot capacity');
            }
        }
        if($compare)foreach($actual as $id=>$n)if($n<0||$n!==Money::cents($paid[$id]))
            throw SifException::conflict('Historical transfer graph does not reconcile current WEB per member');
        return array_map(static fn($n)=>Money::money($n),$original);
    }
}
