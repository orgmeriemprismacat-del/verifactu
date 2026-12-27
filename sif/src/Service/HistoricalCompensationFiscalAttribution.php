<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\CreditCompensationReceiptIdentity;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository as Links;
use Prisma\Sif\Service\ManualLinkedSettlementPolicy as Money;

/**
 * Contextual reconciliation of historic compensation. Existing confirmed
 * COMPENSATION payment and CREDIT_COMPENSATION allocations are the evidence,
 * not a WEB balance. Never inserts assignments, changes a monetary movement
 * or authorizes spending the original credit. All original lots must fit
 * exactly one complete, unambiguous fiscal attribution.
 */
final class HistoricalCompensationFiscalAttribution
{
    private static function need(bool $ok):void
    {if(!$ok)throw SifException::conflict('Historical compensation fiscal attribution requires reconciliation');}

    public static function needsProjection(array $lots):bool
    {
        foreach($lots as $m)if(($m['UUID_FACTURA']??null)===null||($m['ID_FACTURA_LINIA']??null)===null)return true;
        return false;
    }

    /** Solve the whole receipt, not each ambiguous lot in isolation. Only
     * an exact unique whole-lot solution is accepted. A split without a
     * durable provenance record or two alternative assignments is REVIEW. */
    public static function uniquePartition(array $caps,array $missing,array $candidates):array
    {
        self::need($caps!==[]&&$missing!==[]&&count($missing)<=64&&count($caps)<=100
            &&array_diff_key($missing,$candidates)===[]&&array_diff_key($candidates,$missing)===[]);
        foreach($caps as $f=>$n)self::need(Links::uuid($f)&&is_int($n)&&$n>=0&&$n<=999999999999);
        $todo=[];
        foreach($missing as $u=>$n){
            self::need(Links::uuid($u)&&is_int($n)&&$n>0&&$n<=999999999999&&is_array($candidates[$u]));
            $options=[];
            foreach($candidates[$u] as $f=>$line){
                self::need(isset($caps[$f])&&is_int($line)&&$line>0);
                if($caps[$f]>=$n)$options[$f]=$line;
            }
            self::need($options!==[]);ksort($options,SORT_STRING);
            $todo[]=['uuid'=>$u,'cents'=>$n,'options'=>$options];
        }
        self::need(array_sum($missing)===array_sum($caps));
        usort($todo,static fn(array $a,array $b):int=>count($a['options'])<=>count($b['options'])
            ?: $b['cents']<=>$a['cents'] ?: strcmp($a['uuid'],$b['uuid']));
        $solutions=[];$visits=0;
        $walk=static function(int $i,array $left,array $chosen)use(&$walk,&$solutions,&$visits,$todo):void{
            if(++$visits>20000)throw SifException::conflict('Historical compensation attribution exceeds bounded reconciliation');
            if(count($solutions)>1)return;
            if($i===count($todo)){
                if(array_sum($left)===0)$solutions[]=$chosen;
                return;
            }
            $m=$todo[$i];
            foreach($m['options'] as $f=>$line){
                if($left[$f]<$m['cents'])continue;
                $next=$left;$next[$f]-=$m['cents'];$out=$chosen;
                $out[$m['uuid']]=['UUID_FACTURA'=>$f,'ID_FACTURA_LINIA'=>$line];
                $walk($i+1,$next,$out);
                if(count($solutions)>1)return;
            }
        };
        $walk(0,$caps,[]);
        self::need(count($solutions)===1);
        $out=$solutions[0];ksort($out,SORT_STRING);return $out;
    }

    /** Complete, locked native application. The returned rows only differ
     * in the two absent fiscal pointers; raw rows and their exact proof
     * remain available to the historical observer. */
    public static function read(PDO $db,array $payment,array $raw,array $alloc):array
    {
        self::need($db->inTransaction()&&Links::uuid($pay=$payment['UUID_PAYMENT']??null)
            &&($payment['TIPUS_MOVIMENT']??null)==='COMPENSATION'&&($payment['ESTAT']??null)==='CONFIRMED'
            &&($payment['METODE']??null)==='COMPENSACIO'&&$raw!==[]&&count($raw)<=100
            &&$alloc!==[]&&count($alloc)<=100);
        if(!self::needsProjection($raw))return ['movements'=>$raw,'bindings'=>[]];
        self::need(preg_match('/^[a-f0-9]{64}$/D',(string)($payment['PAYLOAD_HASH']??''))===1);
        $caps=[];$credits=[];$known=[];$missing=[];$options=[];$seen=[];
        foreach($alloc as $a){
            $f=$a['UUID_FACTURA']??null;$n=Money::cents($a['IMPORT_ASSIGNAT']);
            self::need(Links::uuid($f)&&($a['UUID_PAYMENT']??null)===$pay&&($a['TIPUS_ASSIGNACIO']??null)==='CREDIT_COMPENSATION'&&$n>0);
            $caps[$f]=($caps[$f]??0)+$n;
        }
        self::need(array_sum($caps)===Money::cents($payment['IMPORT']));
        $gross=0;
        foreach($raw as $m){
            $u=$m['UUID_MOVEMENT']??null;$n=Money::cents($m['IMPORT']);$id=(int)$m['ID_INSC_DESTI'];
            $f=$m['UUID_FACTURA'];$line=$m['ID_FACTURA_LINIA'];
            self::need(Links::uuid($u)&&!isset($seen[$u])&&$n>0&&$id>0&&(int)$m['ID']>0
                &&$m['UUID_PAYMENT']===$pay&&Links::uuid($m['UUID_CREDIT'])
                &&CreditCompensationReceiptIdentity::matches($payment,$m['UUID_CREDIT'])
                &&$m['MOVEMENT_TYPE']==='COMPENSATION_ALLOCATION'&&$m['CURRENCY']==='EUR'
                &&$m['ID_INSC_ORIGEN']===null&&$m['REVERSES_UUID_MOVEMENT']===null
                &&$m['SOURCE_UUID_FACTURA']===null&&$m['DESTINATION_UUID_FACTURA']===null
                &&($f===null)===($line===null));
            $seen[$u]=true;$credits[$m['UUID_CREDIT']]=true;$gross+=$n;
            self::need(RefundRegistrationSql::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$u])===[]
                &&RefundRegistrationSql::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement_provenance WHERE UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$u])===[]);
            if($f===null){$missing[$u]=$n;$known[$u]=$m;continue;}
            self::need(isset($caps[$f])&&$caps[$f]>=$n&&(int)$line>0);
            $row=RefundRegistrationSql::rows($db,'SELECT UUID_FACTURA,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE ID=? FOR UPDATE',[$line]);
            self::need(count($row)===1&&$row[0]['UUID_FACTURA']===$f&&in_array($row[0]['SOURCE_TYPE'],['INSCRIPCIO','ENROLLMENT'],true)
                &&(string)$row[0]['SOURCE_ID']===(string)$id);
            $caps[$f]-=$n;
        }
        self::need(count($credits)===1&&$gross===Money::cents($payment['IMPORT']));
        foreach($known as $u=>$m){
            $id=(int)$m['ID_INSC_DESTI'];$options[$u]=[];
            foreach($caps as $f=>$left){
                if($left<$missing[$u])continue;
                // Existing native F1, original relation, issued ALTA and a
                // single enrollment line; no derivation from fiscal names.
                $lines=RefundRegistrationSql::rows($db,"SELECT l.ID FROM factura_linia l JOIN factura f ON f.UUID_FACTURA=l.UUID_FACTURA
                    WHERE l.UUID_FACTURA=? AND l.SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND l.SOURCE_ID=? AND l.TOTAL>0
                    AND f.TIPUS_FACTURA='F1' AND f.ESTAT_FACTURA IN ('ISSUED','RECTIFIED')
                    AND EXISTS (SELECT 1 FROM factura_registres a WHERE a.UUID_FACTURA=f.UUID_FACTURA AND a.TIPUS_REGISTRE='ALTA')
                    AND EXISTS (SELECT 1 FROM fact_rels rel WHERE rel.UUID_FACTURA=f.UUID_FACTURA
                         AND rel.SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND rel.SOURCE_ID=l.SOURCE_ID AND rel.RELATION_TYPE='ORIGIN')
                    ORDER BY l.ID LIMIT 2 FOR UPDATE",[$f,(string)$id]);
                if(count($lines)===1)$options[$u][$f]=(int)$lines[0]['ID'];
                elseif(count($lines)>1)throw SifException::conflict('Historical compensation has ambiguous invoice lines');
            }
        }
        $bindings=self::uniquePartition($caps,$missing,$options);
        $rows=array_map(static fn(array $m):array=>isset($bindings[$m['UUID_MOVEMENT']])
            ?array_replace($m,$bindings[$m['UUID_MOVEMENT']]):$m,$raw);
        return ['movements'=>$rows,'bindings'=>$bindings];
    }

    /** Called only by read-only historical owners, not payment or wallet
     * allocation writers. Query complete raw receipt, not selected lots. */
    public static function forPayment(PDO $db,string $pay):array
    {
        self::need($db->inTransaction()&&Links::uuid($pay));
        $p=RefundRegistrationSql::rows($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$pay]);
        $raw=RefundRegistrationSql::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY ID LIMIT 101 FOR UPDATE',[$pay]);
        $alloc=RefundRegistrationSql::rows($db,'SELECT * FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID LIMIT 101 FOR UPDATE',[$pay]);
        self::need(count($p)===1);
        return self::read($db,$p[0],$raw,$alloc);
    }

    public static function contextual(PDO $db,array $node):array
    {
        if(($node['MOVEMENT_TYPE']??null)!=='COMPENSATION_ALLOCATION'||!self::needsProjection([$node]))return $node;
        $proof=self::forPayment($db,$node['UUID_PAYMENT']);$matched=array_values(array_filter($proof['movements'],
            static fn(array $m):bool=>$m['UUID_MOVEMENT']===$node['UUID_MOVEMENT']));
        self::need(count($matched)===1);
        $actual=$matched[0];
        self::need(array_replace($actual,['UUID_FACTURA'=>null,'ID_FACTURA_LINIA'=>null])===$node);
        return $actual;
    }
}
