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
 * not a WEB balance. This reader proposes missing assignments only from exact
 * native fiscal pointers; it never changes a movement or authorizes spending.
 * All original lots must fit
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
    public static function uniquePartition(array $caps,array $missing,array $candidates,?array $lineCapacity=null):array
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
                if($lineCapacity!==null)self::need(isset($lineCapacity[$line])&&is_int($lineCapacity[$line])&&$lineCapacity[$line]>=0);
                if($caps[$f]>=$n&&($lineCapacity===null||$lineCapacity[$line]>=$n))$options[$f]=$line;
            }
            self::need($options!==[]);ksort($options,SORT_STRING);
            $todo[]=['uuid'=>$u,'cents'=>$n,'options'=>$options];
        }
        self::need(array_sum($missing)===array_sum($caps));
        usort($todo,static fn(array $a,array $b):int=>count($a['options'])<=>count($b['options'])
            ?: $b['cents']<=>$a['cents'] ?: strcmp($a['uuid'],$b['uuid']));
        $solutions=[];$visits=0;
        $walk=static function(int $i,array $left,?array $lineLeft,array $chosen)use(&$walk,&$solutions,&$visits,$todo):void{
            if(++$visits>20000)throw SifException::conflict('Historical compensation attribution exceeds bounded reconciliation');
            if(count($solutions)>1)return;
            if($i===count($todo)){
                if(array_sum($left)===0)$solutions[]=$chosen;
                return;
            }
            $m=$todo[$i];
            foreach($m['options'] as $f=>$line){
                if($left[$f]<$m['cents']||($lineLeft!==null&&$lineLeft[$line]<$m['cents']))continue;
                $next=$left;$next[$f]-=$m['cents'];$out=$chosen;$nextLines=$lineLeft;
                if($nextLines!==null)$nextLines[$line]-=$m['cents'];
                $out[$m['uuid']]=['UUID_FACTURA'=>$f,'ID_FACTURA_LINIA'=>$line];
                $walk($i+1,$next,$nextLines,$out);
                if(count($solutions)>1)return;
            }
        };
        $walk(0,$caps,$lineCapacity,[]);
        self::need(count($solutions)===1);
        $out=$solutions[0];ksort($out,SORT_STRING);return $out;
    }

    /** A recorded consumer can constrain the original fiscal pointer. A
     * historical unscoped transfer supplies no such evidence. This helper
     * never creates a fiscal relationship or changes a raw movement. */
    public static function consumerInvoice(array $consumer):?string
    {
        $type=$consumer['MOVEMENT_TYPE']??null;
        if($type==='INTERNAL_TRANSFER'){
            $from=$consumer['SOURCE_UUID_FACTURA']??null;$to=$consumer['DESTINATION_UUID_FACTURA']??null;
            self::need(($from===null&&$to===null)||(Links::uuid($from)&&Links::uuid($to)));
            return $from;
        }
        self::need(in_array($type,['REFUND_EXIT','CREDIT_CREATE'],true)&&Links::uuid($consumer['UUID_FACTURA']??null));
        return $consumer['UUID_FACTURA'];
    }

    /** Existing downstream CONSUMES rows are independent constraints on a
     * whole compensation lot, not new applications of the credit. Retain all
     * edges, including reversed transfers, as historical fiscal evidence. */
    public static function consumedScope(array $root,array $consumers):?string
    {
        self::need(count($consumers)<=500);$invoice=null;$seen=[];
        foreach($consumers as $c){
            $u=$c['UUID_MOVEMENT']??null;
            self::need(Links::uuid($u)&&!isset($seen[$u])&&($c['RELATION_TYPE']??null)==='CONSUMES'
                &&($c['SOURCE_FISCAL_LINE_ID']??null)===null
                &&(int)$c['ID']>(int)$root['ID']&&(int)$c['ID_INSC_ORIGEN']===(int)$root['ID_INSC_DESTI']
                &&$c['CURRENCY']==='EUR'&&Money::cents($c['CONSUMED_AMOUNT'])>0
                &&Money::cents($c['CONSUMED_AMOUNT'])<=Money::cents($root['IMPORT'])
                &&Money::cents($c['CONSUMED_AMOUNT'])<=Money::cents($c['IMPORT']));
            $seen[$u]=true;$f=self::consumerInvoice($c);
            if($f===null) continue;
            self::need($invoice===null||$invoice===$f);$invoice=$f;
        }
        return $invoice;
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
        $caps=[];$credits=[];$known=[];$missing=[];$options=[];$seen=[];$lineGross=[];$lineUsed=[];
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
            $row=RefundRegistrationSql::rows($db,'SELECT UUID_FACTURA,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE ID=? FOR UPDATE',[$line]);
            self::need(count($row)===1&&$row[0]['UUID_FACTURA']===$f&&in_array($row[0]['SOURCE_TYPE'],['INSCRIPCIO','ENROLLMENT'],true)
                &&(string)$row[0]['SOURCE_ID']===(string)$id);
            $line=(int)$line;$lineGross[$line]=Money::cents((string)$row[0]['TOTAL']);
            $lineUsed[$line]=($lineUsed[$line]??0)+$n;
            self::need($lineUsed[$line]<=$lineGross[$line]);
            $caps[$f]-=$n;
        }
        self::need(count($credits)===1&&$gross===Money::cents($payment['IMPORT']));
        foreach($known as $u=>$m){
            $id=(int)$m['ID_INSC_DESTI'];$options[$u]=[];
            $edges=RefundRegistrationSql::rows($db,'SELECT * FROM enrollment_fund_movement_provenance
                WHERE UUID_SOURCE_MOVEMENT=? ORDER BY ID LIMIT 501 FOR UPDATE',[$u]);
            self::need(count($edges)<=500);$consumers=[];
            foreach($edges as $edge){
                $rows=RefundRegistrationSql::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE',[$edge['UUID_MOVEMENT']]);
                self::need(count($rows)===1);
                $consumers[]=$rows[0]+['RELATION_TYPE'=>$edge['RELATION_TYPE'],'SOURCE_FISCAL_LINE_ID'=>$edge['SOURCE_FISCAL_LINE_ID']??null,
                    'CONSUMED_AMOUNT'=>$edge['IMPORT']];
            }
            $consumerInvoice=self::consumedScope($m,$consumers);
            foreach($caps as $f=>$left){
                if($left<$missing[$u]||($consumerInvoice!==null&&$consumerInvoice!==$f))continue;
                // Existing native F1, original relation, issued ALTA and a
                // single enrollment line; no derivation from fiscal names.
                $lines=RefundRegistrationSql::rows($db,"SELECT l.ID,l.TOTAL FROM factura_linia l JOIN factura f ON f.UUID_FACTURA=l.UUID_FACTURA
                    WHERE l.UUID_FACTURA=? AND l.SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND l.SOURCE_ID=? AND l.TOTAL>0
                    AND f.TIPUS_FACTURA='F1' AND f.ESTAT_FACTURA IN ('ISSUED','RECTIFIED')
                    AND EXISTS (SELECT 1 FROM factura_registres a WHERE a.UUID_FACTURA=f.UUID_FACTURA AND a.TIPUS_REGISTRE='ALTA')
                    AND EXISTS (SELECT 1 FROM fact_rels rel WHERE rel.UUID_FACTURA=f.UUID_FACTURA
                         AND rel.SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND rel.SOURCE_ID=l.SOURCE_ID AND rel.RELATION_TYPE='ORIGIN')
                    ORDER BY l.ID LIMIT 2 FOR UPDATE",[$f,(string)$id]);
                if(count($lines)===1){
                    $line=(int)$lines[0]['ID'];$lineGross[$line]=Money::cents((string)$lines[0]['TOTAL']);
                    $options[$u][$f]=$line;
                }
                elseif(count($lines)>1)throw SifException::conflict('Historical compensation has ambiguous invoice lines');
            }
        }
        $lineCapacity=[];foreach($lineGross as $line=>$gross){
            $lineCapacity[$line]=$gross-($lineUsed[$line]??0);self::need($lineCapacity[$line]>=0);
        }
        $bindings=self::uniquePartition($caps,$missing,$options,$lineCapacity);
        $rows=array_map(static fn(array $m):array=>isset($bindings[$m['UUID_MOVEMENT']])
            ?array_replace($m,$bindings[$m['UUID_MOVEMENT']]):$m,$raw);
        // Existing allocation rows alone cannot retrospectively attribute a
        // new lot to a rectified F1. Require the exact native consumer and
        // chronology even if there is no missing allocation to append.
        $affected=array_unique(array_column($bindings,'UUID_FACTURA'));sort($affected,SORT_STRING);
        foreach($affected as $f){
            $doc=RefundRegistrationSql::rows($db,"SELECT f.ESTAT_FACTURA,
                (SELECT COUNT(*) FROM factura_rectificacio r WHERE r.UUID_FACTURA_RECTIFICADA=f.UUID_FACTURA) AS CORRECTIONS
                FROM factura f WHERE f.UUID_FACTURA=? FOR UPDATE",[$f]);
            self::need(count($doc)===1);
            if($doc[0]['ESTAT_FACTURA']!=='RECTIFIED'&&(int)$doc[0]['CORRECTIONS']===0)continue;
            $actual=RefundRegistrationSql::rows($db,'SELECT IMPORT_ASSIGNAT FROM payment_allocation WHERE UUID_PAYMENT=? AND UUID_FACTURA=? FOR UPDATE',[$pay,$f]);
            $assigned=array_sum(array_map(static fn($v)=>Money::cents($v['IMPORT_ASSIGNAT']),$actual));
            $bound=0;foreach($rows as $m)if($m['UUID_FACTURA']===$f)$bound+=Money::cents($m['IMPORT']);
            ManualHistoricalRectifiedContext::assertOriginalAllocation($db,$f,$pay,$bound-$assigned,true,'COMPENSATION');
        }
        return ['movements'=>$rows,'bindings'=>$bindings];
    }

    /** Recover missing allocation rows only from immutable application
     * pointers. No invoice or amount is chosen from a person's WEB balance.
     * The historical graph independently proves credit backing, chronology,
     * every other application and the current WEB/member totals. */
    public static function exactAllocationPlan(array $payment,array $raw,array $alloc):array
    {
        $pay=$payment['UUID_PAYMENT']??null;
        self::need(Links::uuid($pay)&&($payment['TIPUS_MOVIMENT']??null)==='COMPENSATION'
            &&($payment['ESTAT']??null)==='CONFIRMED'&&($payment['METODE']??null)==='COMPENSACIO'
            &&preg_match('/^[a-f0-9]{64}$/D',(string)($payment['PAYLOAD_HASH']??''))===1
            &&$raw!==[]&&count($raw)<=100&&count($alloc)<=100&&!self::needsProjection($raw));
        $by=[];$seen=[];$credit=null;
        foreach($raw as $m){
            $u=$m['UUID_MOVEMENT']??null;$f=$m['UUID_FACTURA']??null;$c=$m['UUID_CREDIT']??null;
            $n=Money::cents($m['IMPORT']);
            self::need(Links::uuid($u)&&!isset($seen[$u])&&Links::uuid($f)&&Links::uuid($c)
                &&($credit===null||$credit===$c)&&CreditCompensationReceiptIdentity::matches($payment,$c)
                &&($m['UUID_PAYMENT']??null)===$pay&&($m['MOVEMENT_TYPE']??null)==='COMPENSATION_ALLOCATION'
                &&($m['CURRENCY']??null)==='EUR'&&$n>0&&(int)$m['ID_FACTURA_LINIA']>0&&(int)$m['ID_INSC_DESTI']>0
                &&$m['ID_INSC_ORIGEN']===null&&$m['REVERSES_UUID_MOVEMENT']===null
                &&$m['SOURCE_UUID_FACTURA']===null&&$m['DESTINATION_UUID_FACTURA']===null);
            $credit=$c;$seen[$u]=true;$by[$f]=($by[$f]??0)+$n;
        }
        self::need(array_sum($by)===Money::cents($payment['IMPORT']));
        $existing=[];
        foreach($alloc as $a){
            $f=$a['UUID_FACTURA']??null;$n=Money::cents($a['IMPORT_ASSIGNAT']);
            self::need(isset($by[$f])&&($a['UUID_PAYMENT']??null)===$pay&&($a['TIPUS_ASSIGNACIO']??null)==='CREDIT_COMPENSATION'&&$n>0);
            $existing[$f]=($existing[$f]??0)+$n;self::need($existing[$f]<=$by[$f]);
        }
        ksort($by,SORT_STRING);$append=[];$after=[];
        foreach($by as $f=>$n){
            $a=['uuid_factura'=>$f,'amount_cents'=>$n,'allocation_type'=>'CREDIT_COMPENSATION'];$after[]=$a;
            $delta=$n-($existing[$f]??0);
            if($delta>0)$append[]=array_replace($a,['amount_cents'=>$delta]);
        }
        return ['before'=>ManualWorkspaceHistoricalReceiptCommand::allocations($alloc),'after'=>$after,'append'=>$append];
    }

    /** Explicit historical-only projection of missing allocation rows.
     * Never invoked by the normal compensation/refund authorization. */
    public static function allocationRecovery(PDO $db,array $payment,array $raw,array $alloc,?string $selected):array
    {
        if($selected===null||($payment['UUID_PAYMENT']??null)!==$selected)
            return ['rows'=>$alloc,'plan'=>null];
        self::need($db->inTransaction());
        $gross=Money::cents($payment['IMPORT']);
        $assigned=array_sum(array_map(static fn($v)=>Money::cents($v['IMPORT_ASSIGNAT']),$alloc));
        if($assigned===$gross)return ['rows'=>$alloc,'plan'=>null];
        self::need($assigned<$gross&&$raw!==[]&&count($raw)<=100&&count($alloc)<=100);
        $resolved=[];$used=[];$closed=[];
        foreach($raw as $m){
            $f=$m['UUID_FACTURA'];$line=$m['ID_FACTURA_LINIA'];
            self::need(($f===null)===($line===null));
            if($f===null){
                // If both fiscal pointers AND allocation rows are missing,
                // only a native downstream consumer with explicit source F1
                // can establish the original candidate. Not a current price,
                // similar name, invoice number or unused fiscal capacity.
                $edges=RefundRegistrationSql::rows($db,'SELECT * FROM enrollment_fund_movement_provenance
                    WHERE UUID_SOURCE_MOVEMENT=? ORDER BY ID LIMIT 501 FOR UPDATE',[$m['UUID_MOVEMENT']]);
                self::need(count($edges)<=500);$consumers=[];
                foreach($edges as $edge){
                    $rows=RefundRegistrationSql::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE',[$edge['UUID_MOVEMENT']]);
                    self::need(count($rows)===1);
                    $consumers[]=$rows[0]+['RELATION_TYPE'=>$edge['RELATION_TYPE'],'SOURCE_FISCAL_LINE_ID'=>$edge['SOURCE_FISCAL_LINE_ID']??null,
                        'CONSUMED_AMOUNT'=>$edge['IMPORT']];
                }
                $f=self::consumedScope($m,$consumers);self::need(Links::uuid($f));
            }
            $rows=RefundRegistrationSql::rows($db,"SELECT l.ID,l.TOTAL,f.ESTAT_FACTURA,
                (SELECT COUNT(*) FROM factura_rectificacio r WHERE r.UUID_FACTURA_RECTIFICADA=f.UUID_FACTURA) AS CORRECTIONS
                FROM factura_linia l JOIN factura f ON f.UUID_FACTURA=l.UUID_FACTURA
                WHERE l.UUID_FACTURA=? AND l.SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND l.SOURCE_ID=? AND l.TOTAL>0
                AND f.TIPUS_FACTURA='F1' AND f.ESTAT_FACTURA IN ('ISSUED','RECTIFIED')
                AND EXISTS (SELECT 1 FROM factura_registres a WHERE a.UUID_FACTURA=f.UUID_FACTURA AND a.TIPUS_REGISTRE='ALTA')
                AND EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA AND r.SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT')
                    AND r.SOURCE_ID=l.SOURCE_ID AND r.RELATION_TYPE='ORIGIN')
                AND NOT EXISTS (SELECT 1 FROM factura_rectificacio r WHERE r.UUID_FACTURA_RECTIFICATIVA=f.UUID_FACTURA)
                ".($line===null?'':' AND l.ID=?')." ORDER BY l.ID LIMIT 2 FOR UPDATE",
                array_merge([$f,(string)$m['ID_INSC_DESTI']],$line===null?[]:[$line]));
            self::need(count($rows)===1&&($line===null||(int)$line===(int)$rows[0]['ID']));
            if((int)$rows[0]['CORRECTIONS']>0||$rows[0]['ESTAT_FACTURA']==='RECTIFIED'){
                // A missing physical pointer on a closed document can only
                // be reconstructed from a native consumer predating the first
                // correction. The independent chronology guard checks it.
                self::need((int)$rows[0]['CORRECTIONS']>0);
                $closed[$f]=true;
            }
            $line=(int)$rows[0]['ID'];$used[$line]=($used[$line]??0)+Money::cents($m['IMPORT']);
            self::need($used[$line]<=Money::cents($rows[0]['TOTAL']));
            $resolved[]=array_replace($m,['UUID_FACTURA'=>$f,'ID_FACTURA_LINIA'=>$line]);
        }
        $plan=self::exactAllocationPlan($payment,$resolved,$alloc);
        self::need($plan['append']!==[]);
        foreach($plan['append'] as $a)if(isset($closed[$a['uuid_factura']]))
            ManualHistoricalRectifiedContext::assertOriginalAllocation($db,$a['uuid_factura'],$selected,$a['amount_cents'],true,'COMPENSATION');
        foreach($plan['append'] as $a)$alloc[]=['UUID_PAYMENT'=>$selected,'UUID_FACTURA'=>$a['uuid_factura'],
            'IMPORT_ASSIGNAT'=>Money::money($a['amount_cents']),'TIPUS_ASSIGNACIO'=>'CREDIT_COMPENSATION'];
        usort($alloc,static fn($a,$b)=>strcmp($a['UUID_FACTURA'],$b['UUID_FACTURA'])?:((int)($a['ID']??PHP_INT_MAX)<=>(int)($b['ID']??PHP_INT_MAX)));
        return ['rows'=>$alloc,'plan'=>$plan];
    }

    public static function recoveryForPayment(PDO $db,string $pay):?array
    {
        $own=!$db->inTransaction();if($own)self::need($db->beginTransaction());
        try{
            $p=RefundRegistrationSql::rows($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$pay]);
            $raw=RefundRegistrationSql::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY ID LIMIT 101 FOR UPDATE',[$pay]);
            $alloc=RefundRegistrationSql::rows($db,'SELECT * FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID LIMIT 101 FOR UPDATE',[$pay]);
            self::need(count($p)===1);
            return self::allocationRecovery($db,$p[0],$raw,$alloc,$pay)['plan'];
        }finally{if($own&&$db->inTransaction())self::need($db->rollBack());}
    }

    /** Called only by read-only historical owners, not payment or wallet
     * allocation writers. Query complete raw receipt, not selected lots. */
    public static function forPayment(PDO $db,string $pay,?string $recoverCompensation=null):array
    {
        self::need($db->inTransaction()&&Links::uuid($pay));
        $p=RefundRegistrationSql::rows($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$pay]);
        $raw=RefundRegistrationSql::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY ID LIMIT 101 FOR UPDATE',[$pay]);
        $alloc=RefundRegistrationSql::rows($db,'SELECT * FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID LIMIT 101 FOR UPDATE',[$pay]);
        self::need(count($p)===1);
        if($recoverCompensation!==null)$alloc=self::allocationRecovery($db,$p[0],$raw,$alloc,$recoverCompensation)['rows'];
        $proof=self::read($db,$p[0],$raw,$alloc);
        if(self::installed($db))foreach($proof['movements'] as $m){
            $rows=RefundRegistrationSql::rows($db,'SELECT UUID_FACTURA,ID_FACTURA_LINIA FROM historical_compensation_fiscal_binding WHERE UUID_MOVEMENT=? FOR UPDATE',[$m['UUID_MOVEMENT']]);
            if($rows!==[])self::need(count($rows)===1&&isset($proof['bindings'][$m['UUID_MOVEMENT']])
                &&$rows[0]['UUID_FACTURA']===$m['UUID_FACTURA']&&(int)$rows[0]['ID_FACTURA_LINIA']===(int)$m['ID_FACTURA_LINIA']);
        }
        return $proof;
    }

    public static function installed(PDO $db):bool
    {
        $q=$db->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME='historical_compensation_fiscal_binding'");
        return $q!==false&&$q->fetchColumn()==='historical_compensation_fiscal_binding';
    }

    /** Seal only the full, already closed application of the selected credit.
     * Sibling applications and external funding roots are evidence, not writes. */
    public static function candidates(PDO $db,array $ev,?string $recoverCompensation=null):array
    {
        $pay=$ev['payment']['UUID_PAYMENT'];$members=$ev['scope']['member_ids'];
        $own=!$db->inTransaction();
        if($own)self::need($db->beginTransaction());
        try {
            $native=self::forPayment($db,$pay,$recoverCompensation);$out=[];$local=[];$installed=self::installed($db);
            foreach($ev['lots'] as $m)$local[$m['UUID_MOVEMENT']]=$m;
            self::need(count($native['movements'])===count($local));
            foreach($native['movements'] as $m){
                $u=$m['UUID_MOVEMENT'];$credit=$m['UUID_CREDIT'];
                self::need(isset($local[$u])&&$local[$u]===$m&&in_array((int)$m['ID_INSC_DESTI'],$members,true)
                    &&($ev['consumption_graph']['incoming_compensations'][$u]??null)===$m
                    &&ManualHistoricalConsumptionGraph::isProvenCompensation($u,$m,$ev['consumption_graph']['credit_proof'][$credit]??[]));
                if(!isset($native['bindings'][$u]))continue;
                $b=['uuid_movement'=>$u,'uuid_payment'=>$pay,'uuid_credit'=>$credit,'id_insc'=>(int)$m['ID_INSC_DESTI'],
                    'uuid_factura'=>$m['UUID_FACTURA'],'invoice_line_id'=>(int)$m['ID_FACTURA_LINIA'],'amount_cents'=>Money::cents($m['IMPORT'])];
                $b['evidence_sha256']=(new PayloadIdempotencyValidator())->calculateHash($b);
                if($installed){
                    $old=RefundRegistrationSql::rows($db,'SELECT UUID_FACTURA,ID_FACTURA_LINIA,EVIDENCE_SHA256 FROM historical_compensation_fiscal_binding WHERE UUID_MOVEMENT=? FOR UPDATE',[$u]);
                    if($old!==[]){
                        self::need(count($old)===1&&$old[0]['UUID_FACTURA']===$b['uuid_factura']
                            &&(int)$old[0]['ID_FACTURA_LINIA']===$b['invoice_line_id']&&$old[0]['EVIDENCE_SHA256']===$b['evidence_sha256']);
                        continue;
                    }
                }
                $out[]=$b;
            }
            usort($out,static fn($a,$b)=>strcmp($a['uuid_movement'],$b['uuid_movement']));
            return $out;
        } finally {if($own&&$db->inTransaction())self::need($db->rollBack());}
    }

    public static function append(PDO $db,string $command,array $ev,array $bindings):void
    {
        self::need($db->inTransaction()&&getenv('SIF_ENV')==='development'&&self::installed($db)
            &&Links::uuid($command)&&$bindings!==[]&&self::candidates($db,$ev)===$bindings);
        foreach($bindings as $b)RefundRegistrationSql::execute($db,'INSERT INTO historical_compensation_fiscal_binding
            (UUID_MOVEMENT,UUID_FACTURA,ID_FACTURA_LINIA,COMMAND_ID,EVIDENCE_SHA256) VALUES (?,?,?,?,?)',
            [$b['uuid_movement'],$b['uuid_factura'],$b['invoice_line_id'],$command,$b['evidence_sha256']]);
        self::need(self::committed($db,$command,$bindings));
    }

    public static function committed(PDO $db,string $command,array $bindings):bool
    {
        if($bindings===[])return true;
        if(!self::installed($db))return false;
        foreach($bindings as $b){
            $rows=RefundRegistrationSql::rows($db,'SELECT h.UUID_FACTURA,h.ID_FACTURA_LINIA,h.EVIDENCE_SHA256,
                m.UUID_FACTURA AS RAW_F,m.ID_FACTURA_LINIA AS RAW_L,m.UUID_PAYMENT,m.UUID_CREDIT,m.IMPORT,m.ID_INSC_DESTI,
                v.UUID_FACTURA AS EFFECTIVE_F,v.ID_FACTURA_LINIA AS EFFECTIVE_L
                FROM historical_compensation_fiscal_binding h JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=h.UUID_MOVEMENT
                JOIN enrollment_fund_movement_fiscal v ON v.UUID_MOVEMENT=m.UUID_MOVEMENT
                WHERE h.UUID_MOVEMENT=? AND h.COMMAND_ID=?',[$b['uuid_movement'],$command]);
            if(count($rows)!==1)return false;
            $r=$rows[0];$expected=$b;unset($expected['evidence_sha256']);
            if($r['UUID_FACTURA']!==$b['uuid_factura']||(int)$r['ID_FACTURA_LINIA']!==$b['invoice_line_id']
                ||$r['EFFECTIVE_F']!==$b['uuid_factura']||(int)$r['EFFECTIVE_L']!==$b['invoice_line_id']
                ||$r['RAW_F']!==null||$r['RAW_L']!==null||$r['UUID_PAYMENT']!==$b['uuid_payment']||$r['UUID_CREDIT']!==$b['uuid_credit']
                ||(int)$r['ID_INSC_DESTI']!==$b['id_insc']||Money::cents($r['IMPORT'])!==$b['amount_cents']
                ||$r['EVIDENCE_SHA256']!==$b['evidence_sha256']||$b['evidence_sha256']!==(new PayloadIdempotencyValidator())->calculateHash($expected))return false;
        }
        return count(RefundRegistrationSql::rows($db,'SELECT UUID_MOVEMENT FROM historical_compensation_fiscal_binding WHERE COMMAND_ID=?',[$command]))===count($bindings);
    }

    public static function contextual(PDO $db,array $node,?string $recoverCompensation=null):array
    {
        if(($node['MOVEMENT_TYPE']??null)!=='COMPENSATION_ALLOCATION'||!self::needsProjection([$node]))return $node;
        $proof=self::forPayment($db,$node['UUID_PAYMENT'],$recoverCompensation);$matched=array_values(array_filter($proof['movements'],
            static fn(array $m):bool=>$m['UUID_MOVEMENT']===$node['UUID_MOVEMENT']));
        self::need(count($matched)===1);
        $actual=$matched[0];
        self::need(array_replace($actual,['UUID_FACTURA'=>null,'ID_FACTURA_LINIA'=>null])===$node);
        return $actual;
    }
}
