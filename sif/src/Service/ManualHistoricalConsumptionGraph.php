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
    public static function observe(PDO $db,array $lots,array $ids,bool $locked,?string $recoverCompensation=null):array
    {
        $own=!$db->inTransaction();
        if($own&&!$db->beginTransaction())throw SifException::unavailable('Historical graph observation unavailable');
        try{return self::observeGraph($db,$lots,$ids,$locked,$recoverCompensation);}
        finally{if($own&&$db->inTransaction()&&!$db->rollBack())throw SifException::unavailable('Historical graph observation not closed');}
    }

    private static function observeGraph(PDO $db,array $lots,array $ids,bool $locked,?string $recoverCompensation=null):array
    {
        $suffix=$locked?' FOR UPDATE':'';
        $members=array_fill_keys(array_map('intval',$ids),true);
        $queued=array_fill_keys(array_column($lots,'UUID_MOVEMENT'),true);
        $externalRoots=[];$externalProof=[];
        if(count($lots)>500)throw SifException::conflict('Historical transfer graph is too large');
        $q=static fn(string $sql,array $args)=>ManualHistoricalFiscalEvidence::rows($db,$sql,$args,500);
        $direct=[];$incoming=[];$transfers=[];$refunds=[];$creditExits=[];$edges=[];$reversals=[];$seen=[];
        for($index=0;$index<count($lots);$index++){
            $lot=$lots[$index];
            $u=$lot['UUID_MOVEMENT'];
            if(isset($seen[$u])) {
                // A fiscal slice is supported only in the original direct-only path.
                if($lot['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION')throw SifException::conflict('Duplicate historical transfer');
                $direct[]=$lot;continue;
            }
            $seen[$u]=true;
            if(isset($externalRoots[$u])){
                // Project foreign physical roots only after closing the raw
                // graph, so all descendant edges retain their real identity.
            }
            elseif($lot['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION')$direct[]=$lot;
            elseif($lot['MOVEMENT_TYPE']==='COMPENSATION_ALLOCATION'){
                $raw=$q('SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=?'.$suffix,[$u]);
                if(count($raw)!==1||$raw[0]['MOVEMENT_TYPE']!=='COMPENSATION_ALLOCATION'||count($incoming)>=64)
                    throw SifException::conflict('Original historical compensation missing');
                // Compensation is an already assigned non-cash root of this
                // enrollment, with independent native credit backing below.
                $incoming[$u]=HistoricalCompensationFiscalAttribution::contextual($db,$raw[0],$recoverCompensation);$direct[]=$incoming[$u];
            }
            elseif($lot['MOVEMENT_TYPE']==='INTERNAL_TRANSFER'){
                $raw=$q('SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=?'.$suffix,[$u]);
                if(count($raw)!==1||$raw[0]['MOVEMENT_TYPE']!=='INTERNAL_TRANSFER')
                    throw SifException::conflict('Original historical transfer missing');
                $transfers[$u]=$raw[0];
            }
            elseif($lot['MOVEMENT_TYPE']==='REFUND_EXIT'){
                $raw=$q('SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=?'.$suffix,[$u]);
                if(count($raw)!==1||$raw[0]['MOVEMENT_TYPE']!=='REFUND_EXIT'||$raw[0]['UUID_FACTURA']!==$lot['UUID_FACTURA'])
                    throw SifException::conflict('Original historical refund exit missing');
                if(count($refunds)>=64)throw SifException::conflict('Historical refund graph is too large');
                $refunds[$u]=self::completedRefund($db,$raw[0]);
            }
            elseif($lot['MOVEMENT_TYPE']==='CREDIT_CREATE'){
                $raw=$q('SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=?'.$suffix,[$u]);
                if(count($raw)!==1||$raw[0]['MOVEMENT_TYPE']!=='CREDIT_CREATE'||count($creditExits)>=64)
                    throw SifException::conflict('Original historical credit exit missing or too large');
                $creditExits[$u]=$raw[0];
            }
            else throw SifException::conflict('Historical monetary exit requires its specialist owner');
            $rows=$q('SELECT * FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=? OR UUID_MOVEMENT=? ORDER BY ID LIMIT 501'.$suffix,[$u,$u]);
            foreach($rows as $edge){
                $key=(string)$edge['ID'];
                if(isset($edges[$key])&&$edges[$key]!==$edge)throw SifException::conflict('Historical consumption evidence changed');
                $edges[$key]=$edge;
                // Close both ends of a provenance edge. A foreign receipt
                // is evidence only: it is never added to this IDPAG's lots.
                foreach([$edge['UUID_MOVEMENT'],$edge['UUID_SOURCE_MOVEMENT']] as $candidate){
                    if(isset($queued[$candidate]))continue;
                    $raw=$q('SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=?'.$suffix,[$candidate]);
                    if(count($raw)!==1)throw SifException::conflict('Missing historical provenance movement');
                    $m=$raw[0];$kind=$m['MOVEMENT_TYPE'];
                    if($candidate===$edge['UUID_SOURCE_MOVEMENT']&&in_array($kind,['EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION'],true)){
                        if(isset($members[(int)$m['ID_INSC_DESTI']]))
                            throw SifException::conflict('Missing original member receipt');
                        $externalRoots[$candidate]=$m;
                    }elseif(!in_array($kind,['INTERNAL_TRANSFER','REFUND_EXIT','CREDIT_CREATE'],true)
                        ||($candidate===$edge['UUID_SOURCE_MOVEMENT']&&$kind!=='INTERNAL_TRANSFER'))
                        throw SifException::conflict('Historical monetary exit requires its specialist owner');
                    $queued[$candidate]=true;$lots[]=$m;
                    if(count($lots)>500)throw SifException::conflict('Historical transfer graph is too large');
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
        if($transfers===[]&&$refunds===[]&&$creditExits===[]&&$incoming===[]&&$edges===[]&&$reversals===[])return ['lots'=>$direct,'graph'=>null];
        // Keep real monetary roots separate from logical fiscal slices.
        // Project only append-only original bindings and translate an edge
        // only if its stored SOURCE_FISCAL_LINE_ID identifies an exact slice.
        $roots=[];$groups=[];$split=[];
        foreach($direct as $lot)$groups[$lot['UUID_MOVEMENT']][]=$lot;
        foreach($groups as $u=>$parts){
            $raw=$q('SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=?'.$suffix,[$u]);
            if(count($raw)!==1)throw SifException::conflict('Historical monetary receipt root missing');
            $r=$raw[0];
            foreach($parts as $lot){
                foreach($r as $field=>$value)if(!in_array($field,['UUID_FACTURA','ID_FACTURA_LINIA','IMPORT'],true)
                    &&(!array_key_exists($field,$lot)||$lot[$field]!==$value))
                    throw SifException::conflict('Historical fiscal binding changes original monetary identity');
            }
            if(count($parts)===1&&($parts[0]['FISCAL_SLICE_ID']??null)===null){
                $lot=$parts[0];
                if(Money::cents($lot['IMPORT'])!==Money::cents($r['IMPORT']))throw SifException::conflict('Historical root amount differs');
                if($r['UUID_FACTURA']!==$lot['UUID_FACTURA']||$r['ID_FACTURA_LINIA']!==$lot['ID_FACTURA_LINIA']){
                    if($r['UUID_FACTURA']!==null||$r['ID_FACTURA_LINIA']!==null)throw SifException::conflict('Historical binding replaces original fiscal pointer');
                    if($r['MOVEMENT_TYPE']==='COMPENSATION_ALLOCATION'){
                        if(HistoricalCompensationFiscalAttribution::contextual($db,$r,$recoverCompensation)!==$lot)
                            throw SifException::conflict('Historical compensation fiscal pointer lacks unique native allocation');
                    }else{
                        $binding=$q('SELECT UUID_FACTURA,ID_FACTURA_LINIA FROM historical_fund_fiscal_link WHERE UUID_MOVEMENT=?'.$suffix,[$u]);
                        if(count($binding)!==1||$binding[0]['UUID_FACTURA']!==$lot['UUID_FACTURA']
                            ||(int)$binding[0]['ID_FACTURA_LINIA']!==(int)$lot['ID_FACTURA_LINIA'])
                            throw SifException::conflict('Historical derived fiscal pointer lacks immutable binding');
                    }
                    $r['UUID_FACTURA']=$lot['UUID_FACTURA'];$r['ID_FACTURA_LINIA']=$lot['ID_FACTURA_LINIA'];
                }
                $roots[$u]=$r;continue;
            }
            if($r['UUID_FACTURA']!==null||$r['ID_FACTURA_LINIA']!==null||count($parts)<2)
                throw SifException::conflict('Historical fiscal slice cannot replace original pointer');
            $bindings=$q('SELECT UUID_FACTURA,ID_FACTURA_LINIA,IMPORT,UUID_LOT FROM historical_fund_fiscal_slice WHERE UUID_MOVEMENT=? ORDER BY ID_FACTURA_LINIA'.$suffix,[$u]);
            if(count($bindings)!==count($parts))throw SifException::conflict('Incomplete original historical slice bindings');
            $map=[];foreach($bindings as $b){$line=(int)$b['ID_FACTURA_LINIA'];if(isset($map[$line]))throw SifException::conflict('Duplicate historical slice binding');$map[$line]=$b;}
            $gross=0;
            foreach($parts as $lot){
                $line=(int)$lot['ID_FACTURA_LINIA'];$b=$map[$line]??null;
                $logical=\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::lotUuid($u,$line);
                if(!$b||isset($roots[$logical])||isset($seen[$logical])||$b['UUID_LOT']!==$logical
                    ||$lot['FISCAL_SLICE_ID']!==$u.':'.$line||$lot['UUID_FACTURA']!==$b['UUID_FACTURA']
                    ||Money::cents($lot['IMPORT'])!==Money::cents($b['IMPORT'])
                    ||Money::cents($lot['ORIGINAL_AMOUNT'])!==Money::cents($r['IMPORT']))
                    throw SifException::conflict('Historical logical root binding differs');
                unset($map[$line]);$gross+=Money::cents($b['IMPORT']);$split[$u][$line]=$logical;
                $roots[$logical]=array_replace($r,['UUID_MOVEMENT'=>$logical,'UUID_FACTURA'=>$b['UUID_FACTURA'],
                    'ID_FACTURA_LINIA'=>$line,'IMPORT'=>$b['IMPORT'],'ORIGINAL_UUID_MOVEMENT'=>$u]);
            }
            if($map!==[]||$gross!==Money::cents($r['IMPORT']))throw SifException::conflict('Historical slices do not conserve original receipt');
        }
        // A foreign cash root may have a later immutable link, exact
        // slices or a uniquely reconcilable existing fiscal allocation.
        // Never put these contextual roots into the local receipt family.
        $externalPhysical=$externalRoots;$externalRoots=[];$cashReceipts=[];
        foreach($externalPhysical as $u=>$r){
            if($r['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'){
                $pay=$r['UUID_PAYMENT'];
                if(!Links::uuid($pay))throw SifException::conflict('Foreign cash receipt identity missing');
                // Preserve native proofs/fingerprints for already supported
                // physical roots. The new projection is needed only when a
                // pointer is missing somewhere on the complete receipt.
                if($r['UUID_FACTURA']!==null&&$r['ID_FACTURA_LINIA']!==null&&!isset($cashReceipts[$pay])
                    &&$q('SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? AND (UUID_FACTURA IS NULL OR ID_FACTURA_LINIA IS NULL) LIMIT 1'.$suffix,[$pay])===[]){
                    $externalRoots[$u]=$r;
                    $externalProof[$u]=RefundRegistrationMonetaryLineage::inspectExternalHistoricalRoot($db,$r);
                    continue;
                }
                $proof=$cashReceipts[$pay]??=RefundRegistrationMonetaryLineage::inspectExternalHistoricalCashReceipt($db,$pay);
                $parts=$proof['physical_roots'][$u]??[];
                if($parts===[])throw SifException::conflict('Foreign physical root is missing from its receipt');
                foreach($parts as $logical=>$part){
                    if(isset($roots[$logical])||isset($externalRoots[$logical])||($logical!==$u&&isset($seen[$logical])))
                        throw SifException::conflict('Foreign logical root collides with existing movement');
                    $externalRoots[$logical]=$part;$externalProof[$logical]=['movements'=>[$logical=>$part],'cash_receipt'=>$pay];
                    if($logical!==$u)$split[$u][(int)$part['ID_FACTURA_LINIA']]=$logical;
                }
            }else{
                $externalRoots[$u]=HistoricalCompensationFiscalAttribution::contextual($db,$r);
                $externalProof[$u]=RefundRegistrationMonetaryLineage::inspectExternalHistoricalRoot($db,$r);
            }
        }
        foreach($edges as &$edge){
            $physical=$edge['UUID_SOURCE_MOVEMENT'];$line=$edge['SOURCE_FISCAL_LINE_ID']??null;
            if(isset($split[$physical])){
                if($line===null){
                    $u=$edge['UUID_MOVEMENT'];
                    $consumer=$transfers[$u]??$refunds[$u]['movement']??$creditExits[$u]??null;
                    if($consumer===null)throw SifException::conflict('Consumed historical slice lacks original consumer');
                    $line=self::contextualSourceLine($edge,$consumer,$split[$physical],$roots+$externalRoots);
                    // Record the derivation in the closed evidence graph, not in
                    // the physical ledger. Writers still require durable scope.
                    $edge['CONTEXTUAL_SOURCE_FISCAL_LINE_ID']=$line;
                }
                if(!isset($split[$physical][(int)$line]))throw SifException::conflict('Consumed historical slice lacks exact source line');
                $edge['ORIGINAL_UUID_SOURCE_MOVEMENT']=$physical;$edge['UUID_SOURCE_MOVEMENT']=$split[$physical][(int)$line];
            }elseif($line!==null)throw SifException::conflict('Unexpected historical slice provenance');
        }
        unset($edge);
        // With foreign roots, an unscoped transfer may only use the
        // immutable UC071/cancellation scope. Do not persist derived columns.
        $scopeProof=[];
        foreach($transfers as $u=>$t){
            if($externalRoots!==[]&&($t['SOURCE_UUID_FACTURA']??null)===null){
                $scopeProof[$u]=RefundRegistrationMonetaryLineage::inspectHistoricalTransferBinding($db,$t);
                // The native producer also proves retained-invoice destination
                // bindings, which need not have their own original F1 line.
                continue;
            }
            if(($t['SOURCE_UUID_FACTURA']??null)===null&&($t['DESTINATION_UUID_FACTURA']??null)===null)continue;
            if(!self::validTransferScope($t))throw SifException::conflict('Incomplete historical transfer fiscal scope');
            foreach(['SOURCE_UUID_FACTURA'=>'ID_INSC_ORIGEN','DESTINATION_UUID_FACTURA'=>'ID_INSC_DESTI'] as $f=>$id){
                $rows=$q("SELECT f.UUID_FACTURA FROM factura f WHERE f.UUID_FACTURA=? AND f.TIPUS_FACTURA='F1'
                    AND f.ESTAT_FACTURA IN ('ISSUED','RECTIFIED') AND EXISTS
                    (SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=f.UUID_FACTURA AND l.SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND l.SOURCE_ID=?)".$suffix,
                    [$t[$f],(string)$t[$id]]);
                if(count($rows)!==1)throw SifException::conflict('Historical transfer invoice does not cover its enrollment');
            }
        }
        ksort($roots);ksort($transfers);ksort($edges,SORT_NUMERIC);ksort($reversals);ksort($refunds);
        $graph=['roots'=>$roots,'transfers'=>$transfers,'edges'=>array_values($edges),'reversals'=>$reversals];
        if($externalRoots!==[]){
            ksort($externalRoots);ksort($externalProof);
            $graph['external_roots']=$externalRoots;$graph['external_root_proof']=$externalProof;
            if($cashReceipts!==[]){ksort($cashReceipts);$graph['external_cash_receipts']=$cashReceipts;}
            if($scopeProof!==[]){ksort($scopeProof);$graph['transfer_scope_proof']=$scopeProof;}
        }
        if($refunds!==[])$graph['refunds']=$refunds;
        if($creditExits!==[]||$incoming!==[]){
            ksort($creditExits);
            $graph['credit_exits']=$creditExits;
            $graph['credit_proof']=ManualHistoricalCreditExit::observe($db,$creditExits,array_filter($roots+$externalRoots,static fn($r)=>Links::uuid($r['UUID_FACTURA']??null)),$ids,$incoming,$externalRoots!==[],$recoverCompensation);
            if($incoming!==[])$graph['incoming_compensations']=$incoming;
        }
        self::originalPaid($graph,array_fill_keys($ids,'0.00'),false);
        return ['lots'=>$direct,'graph'=>$graph];
    }

    /** For a historical edge without a stored line, only an explicit
     * fiscal invoice on its original consumer may identify a unique slice.
     * Same-invoice multiple lines, unscoped transfers and overspending
     * remain REVIEW. The later graph check verifies chronology and capacity
     * at every event, including reversals. No ledger rewrite is implied. */
    public static function contextualSourceLine(array $edge,array $consumer,array $slices,array $roots):int
    {
        $invoice=HistoricalCompensationFiscalAttribution::consumerInvoice($consumer);
        $amount=Money::cents($edge['IMPORT']);$matches=[];
        if($invoice===null||$amount<=0||($edge['RELATION_TYPE']??null)!=='CONSUMES'
            ||($edge['UUID_MOVEMENT']??null)!==($consumer['UUID_MOVEMENT']??null))
            throw SifException::conflict('Consumed historical slice lacks explicit consumer scope');
        foreach($slices as $line=>$uuid){
            $r=$roots[$uuid]??null;
            if(!$r||($r['UUID_FACTURA']??null)!==$invoice)continue;
            if((int)$r['ID_FACTURA_LINIA']!==(int)$line
                ||(int)$r['ID_INSC_DESTI']!==(int)$consumer['ID_INSC_ORIGEN']
                ||(int)$r['ID']>=(int)$consumer['ID']
                ||($r['ORIGINAL_UUID_MOVEMENT']??null)!==$edge['UUID_SOURCE_MOVEMENT'])
                throw SifException::conflict('Historical slice and consumer scope differ');
            $matches[]=(int)$line;
        }
        if(count($matches)!==1||$amount>Money::cents($roots[$slices[$matches[0]]]['IMPORT']))
            throw SifException::conflict('Consumed historical slice lacks unique fiscal evidence');
        return $matches[0];
    }

    /** Prove the existing native UC028 terminal; never invoke its writer.
     * A preview uses a short rolled-back transaction for the owner read locks;
     * execution already holds the original enrollment FLOW and transaction. */
    private static function completedRefund(PDO $db,array $movement):array
    {
        $own=!$db->inTransaction();
        if($own&&!$db->beginTransaction())throw SifException::unavailable('Historical refund evidence unavailable');
        try{
            $u=$movement['UUID_MOVEMENT'];$p=$movement['UUID_PAYMENT'];
            $q=static fn(string $sql,array $args)=>ManualHistoricalFiscalEvidence::rows($db,$sql,$args,500);
            if(!Links::uuid($p))throw SifException::conflict('Historical refund lacks native receipt');
            $scope=RefundRegistrationMonetaryLineage::inspectCompletedHistoricalRefund($db,$movement);
            $m=$q('SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY UUID_MOVEMENT LIMIT 501 FOR UPDATE',[$p]);
            $payment=$q('SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$p]);
            $a=$q('SELECT UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID LIMIT 501 FOR UPDATE',[$p]);
            if(!in_array($movement,$m,true)||count($payment)!==1||$a===[]||count($m)>64||count($a)>64)
                throw SifException::conflict('Historical refund has ambiguous receipt scope');
            $result=['movement'=>$movement,'payment'=>$payment[0],'allocations'=>$a,'receipt_movements'=>$m];
            if(RefundRegistrationMonetaryLineage::needsReceiptPartition($scope))$result['receipt_scope']=$scope;
            self::assertRefund($u,$result);
            return $result;
        }finally{if($own&&$db->inTransaction()&&!$db->rollBack())throw SifException::unavailable('Historical refund observation not closed');}
    }

    private static function assertRefund(string $u,array $entry):void
    {
        $m=$entry['movement'];$p=$entry['payment'];
        $n=Money::cents($m['IMPORT']);
        if(!Links::uuid($u)||$u!==$m['UUID_MOVEMENT']||!Links::uuid($m['UUID_PAYMENT'])
            ||!Links::uuid($m['UUID_FACTURA'])||$m['MOVEMENT_TYPE']!=='REFUND_EXIT'
            ||(int)$m['ID_INSC_ORIGEN']<1||$m['ID_INSC_DESTI']!==null||$m['CURRENCY']!=='EUR'
            ||$n<=0||(int)$m['ID']<1||$m['ID_FACTURA_LINIA']!==null||$m['UUID_CREDIT']!==null
            ||$m['SOURCE_UUID_FACTURA']!==null||$m['DESTINATION_UUID_FACTURA']!==null||$m['REVERSES_UUID_MOVEMENT']!==null
            ||$p['UUID_PAYMENT']!==$m['UUID_PAYMENT']||$p['TIPUS_MOVIMENT']!=='REFUND'||$p['ESTAT']!=='CONFIRMED'
            ||!preg_match('/^[a-f0-9]{64}$/D',(string)$p['PAYLOAD_HASH'])||Money::cents($p['IMPORT'])<$n)
            throw SifException::conflict('Historical refund receipt differs from original exit');
    }

    /** Context only: never allow a returned receipt as a selected CHARGE or
     * fold a negative movement into a new allocation. All native return
     * receipts must be discovered through their exact graph exit or the
     * native cash redemption of an already observed credit. */
    public static function refundPayments(?array $graph,int $idpag,array $memberIds=[],array $invoiceIds=[]):array
    {
        $out=[];$exits=[];$cash=[];
        foreach($graph['refunds']??[] as $u=>$entry){
            self::assertRefund($u,$entry);
            $p=$entry['payment'];$key=$p['UUID_PAYMENT'];
            $evidence=['payment'=>$p,'allocations'=>$entry['allocations'],'receipt_movements'=>$entry['receipt_movements']];
            if(isset($entry['receipt_scope']))$evidence['receipt_scope']=$entry['receipt_scope'];
            if(isset($out[$key])&&$out[$key]!==$evidence)
                throw SifException::conflict('Historical refund belongs to another purchase or changed scope');
            $out[$key]=$evidence;$exits[$key][$u]=$entry['movement'];
        }
        // Only a credit whose creation is present in the closed graph can
        // supply a cash debit to this purchase. Incoming applications alone
        // never import the originating credit's foreign refunds.
        foreach($graph['credit_proof']??[] as $credit=>$proof){
            $backing=$proof['backing']??[];
            if($backing===[])continue;
            $closed=true;foreach($backing as $u=>$m)if(($graph['credit_exits'][$u]??null)!==$m)$closed=false;
            if(!$closed)continue;
            foreach($proof['redemptions']??[] as $key=>$entry){
                $r=$entry['record'];$p=$entry['payment'];$case=$r['case_id']??null;
                $identity=$case.'|'.$credit;
                if(!Links::uuid($key)||!Links::uuid($credit)||!is_string($case)||!preg_match('/^[a-f0-9]{64}$/D',$case)
                    ||!preg_match('/^[a-f0-9]{64}$/D',$entry['evidence_hash']??'')
                    ||$p['UUID_PAYMENT']!==$key||$p['TIPUS_MOVIMENT']!=='REFUND'||$p['ESTAT']!=='CONFIRMED'
                    ||!preg_match('/^[a-f0-9]{64}$/D',(string)($p['PAYLOAD_HASH']??''))
                    ||$r['uuid_credit']!==$credit||$r['uuid_payment']!==$key
                    ||$r['uuid_factura']!==$proof['credit']['UUID_FACTURA_ORIGEN']||!Links::uuid($r['uuid_factura'])
                    ||(int)$r['source_enrollment_id']<1||Money::cents($r['amount'])<=0||isset($cash[$key][$identity]))
                    throw SifException::conflict('Historical cash redemption receipt differs');
                $evidence=['payment'=>$p,'allocations'=>$entry['allocations'],'receipt_movements'=>$entry['receipt_movements']];
                if(isset($entry['receipt_scope'])){
                    if(($entry['receipt_scope']['evidence_hash']??null)!==$entry['evidence_hash']||($entry['receipt_scope']['case_id']??null)!==$case)
                        throw SifException::conflict('Historical cash debit approval differs');
                    $evidence['receipt_scope']=$entry['receipt_scope'];
                }
                if(isset($out[$key])&&$out[$key]!==$evidence)
                    throw SifException::conflict('Historical cash redemption receipt scope changed');
                $out[$key]=$evidence;$cash[$key][$identity]=$r;
            }
        }
        $members=array_fill_keys(array_map('intval',$memberIds),true);$invoices=array_fill_keys($invoiceIds,true);
        foreach($out as $key=>$entry){
            if(isset($entry['receipt_scope'])&&$members!==[]&&$invoices!==[]){
                $partition=self::partitionNativeRefund($key,$entry,$exits[$key]??[],$cash[$key]??[],$idpag,$members,$invoices);
                if($partition===null)unset($out[$key]);else $out[$key]=$partition;
                continue;
            }
            $byInvoice=[];$gross=0;$seen=[];$local=false;$foreign=false;
            foreach($entry['receipt_movements'] as $m){
                $u=$m['UUID_MOVEMENT'];
                if(isset($seen[$u])||($exits[$key][$u]??null)!==$m)
                    throw SifException::conflict('Historical refund includes a foreign or missing exit');
                $seen[$u]=true;$n=Money::cents($m['IMPORT']);$gross+=$n;
                $f=$m['UUID_FACTURA'];$byInvoice[$f]=($byInvoice[$f]??0)+$n;
                self::classifyRefundScope((int)$m['ID_INSC_ORIGEN'],$f,$members,$invoices,$local,$foreign);
            }
            foreach($cash[$key]??[] as $r){
                $n=Money::cents($r['amount']);$gross+=$n;$f=$r['uuid_factura'];
                $byInvoice[$f]=($byInvoice[$f]??0)+$n;
                self::classifyRefundScope((int)$r['source_enrollment_id'],$f,$members,$invoices,$local,$foreign);
            }
            $assigned=[];
            foreach($entry['allocations'] as $a){
                $f=$a['UUID_FACTURA'];$n=Money::cents($a['IMPORT_ASSIGNAT']);
                if($a['UUID_PAYMENT']!==$key||$a['TIPUS_ASSIGNACIO']!=='INVOICE_REFUND'||!Links::uuid($f)||$n<=0)
                    throw SifException::conflict('Historical refund allocation differs from original exit');
                $assigned[$f]=($assigned[$f]??0)+$n;
            }
            ksort($assigned);ksort($byInvoice);
            if(array_diff_key($exits[$key]??[],$seen)!==[]||$assigned!==$byInvoice||$gross!==Money::cents($entry['payment']['IMPORT']))
                throw SifException::conflict('Historical refund does not conserve its original receipt and fiscal assignments');
            $other=$entry['payment']['IDPAG']!==null&&(string)$entry['payment']['IDPAG']!==(string)$idpag;
            if($local&&$foreign)throw SifException::conflict('Historical refund crosses purchase scopes');
            if($foreign&&!$local){
                if(!$other&&$entry['payment']['IDPAG']!==null)throw SifException::conflict('Foreign refund claims current purchase');
                unset($out[$key]);continue;
            }
            if($other)throw SifException::conflict('Historical refund belongs to another purchase');
        }
        ksort($out);
        return $out;
    }

    /** Validate all native committed parts even when only some belong
     * to this graph. Foreign parts remain context; a missing LOCAL part
     * is never hidden by the receipt's total or by another purchase. */
    private static function partitionNativeRefund(string $key,array $entry,array $exits,array $cash,int $idpag,array $members,array $invoices):?array
    {
        $scope=$entry['receipt_scope'];$case=$scope['case_id']??null;$p=$entry['payment'];
        if(!is_string($case)||!preg_match('/^[a-f0-9]{64}$/D',$case)
            ||!preg_match('/^[a-f0-9]{64}$/D',$scope['evidence_hash']??'')
            ||($scope['uuid_payment']??null)!==$key||!is_array($scope['parts']??null)
            ||$scope['parts']===[]||count($scope['parts'])>50)
            throw SifException::conflict('Historical refund receipt has incomplete native scope');
        $all=[];$localAlloc=[];$byInvoice=[];$seen=[];$usedCash=[];$usedLocal=[];$gross=0;$local=false;$foreign=false;
        $localMembers=[];
        foreach($scope['parts'] as $part)if(!isset($part['usoc_entity_account'])&&isset($invoices[$part['uuid_factura']??''])&&is_int($part['source_enrollment_id']??null))
            $localMembers[$part['source_enrollment_id']]=true;
        foreach($scope['parts'] as $part){
            $f=$part['uuid_factura']??null;$member=$part['source_enrollment_id']??null;$credit=$part['uuid_credit']??null;
            $n=Money::cents($part['amount']??null);
            if(($part['usoc_entity_account']??null)===true){
                if(!Links::uuid($f)||!is_int($member)||$member<1||$credit!==null||$n<=0)
                    throw SifException::conflict('Invalid USOC entity refund receipt part');
                $gross+=$n;$byInvoice[$f]=($byInvoice[$f]??0)+$n;
                if(isset($invoices[$f]))$local=true;else $foreign=true;
                continue; // the entity owns no enrollment cash exit
            }
            if(array_key_exists('uc004_entity_line',$part)){
                // Complete UC028 receipt proof was verified by its native
                // owner before reading this scope. Entity pieces belong to
                // the fiscal root, never to an enrollment cash exit.
                $line=$part['uc004_entity_line'];
                if(!Links::uuid($f)||$member!==null||$credit!==null||!is_int($line)||$line<(($part['independent_free']??false)===true?1:2)||$n<=0)
                    throw SifException::conflict('Invalid native entity refund receipt part');
                // Several original receipts may contribute to this target.
                $gross+=$n;$byInvoice[$f]=($byInvoice[$f]??0)+$n;
                if(isset($invoices[$f]))$local=true;else $foreign=true;
                continue;
            }
            if(!Links::uuid($f)||!is_int($member)||$member<1||$n<=0||($credit!==null&&!Links::uuid($credit)))
                throw SifException::conflict('Invalid native refund receipt part');
            $identity=$f.'|'.$member.'|'.($credit??'DIRECT');
            if(isset($all[$identity]))throw SifException::conflict('Duplicate native refund receipt part');
            $all[$identity]=true;$gross+=$n;$byInvoice[$f]=($byInvoice[$f]??0)+$n;
            $partLocal=false;$partForeign=false;
            // An approved receipt can span two fiscal roots of the same
            // enrollment. Only its locally named root is included; an
            // unrelated selected member with no local part remains a conflict.
            if(isset($members[$member],$localMembers[$member])&&!isset($invoices[$f]))$partForeign=true;
            else self::classifyRefundScope($member,$f,$members,$invoices,$partLocal,$partForeign);
            $local=$local||$partLocal;$foreign=$foreign||$partForeign;
            if($credit===null){
                $match=null;
                foreach($entry['receipt_movements'] as $m){
                    if($m['UUID_FACTURA']!==$f||(int)$m['ID_INSC_ORIGEN']!==$member||Money::cents($m['IMPORT'])!==$n)continue;
                    if($match!==null)throw SifException::conflict('Ambiguous native refund receipt exit');
                    $match=$m;
                }
                if($match===null)throw SifException::conflict('Native refund receipt exit missing');
                $u=$match['UUID_MOVEMENT'];
                self::assertRefund($u,['movement'=>$match,'payment'=>$p]);
                if(isset($seen[$u])||($match['CORRELATION_ID']??null)!==$case
                    ||!str_starts_with((string)($match['IDEMPOTENCY_KEY']??''),'UC028|REFUND_EXIT|'))
                    throw SifException::conflict('Native refund receipt exit belongs to another approval');
                $seen[$u]=true;
                if($partLocal&&($exits[$u]??null)!==$match)
                    throw SifException::conflict('Local historical refund exit missing from closed graph');
                if(isset($exits[$u])){
                    if($exits[$u]!==$match)throw SifException::conflict('Historical refund exit changed');
                    $usedLocal[$u]=true;
                }
            }else{
                $identity=$case.'|'.$credit;$record=$cash[$identity]??null;
                if($partLocal&&$record===null)throw SifException::conflict('Local credit cash refund missing from closed graph');
                if($record!==null){
                    if($record['uuid_credit']!==$credit||$record['uuid_payment']!==$key||$record['uuid_factura']!==$f
                        ||(int)$record['source_enrollment_id']!==$member||Money::cents($record['amount'])!==$n)
                        throw SifException::conflict('Credit cash refund differs from its native receipt');
                    $usedCash[$identity]=true;
                }
            }
        }
        // Allocation totals and complete bank receipt are still verified,
        // never replaced by a synthetic partial payment amount.
        $assigned=[];
        foreach($entry['allocations'] as $a){
            $f=$a['UUID_FACTURA'];$n=Money::cents($a['IMPORT_ASSIGNAT']);
            if($a['UUID_PAYMENT']!==$key||$a['TIPUS_ASSIGNACIO']!=='INVOICE_REFUND'||!Links::uuid($f)||$n<=0)
                throw SifException::conflict('Historical refund allocation differs from original exit');
            $assigned[$f]=($assigned[$f]??0)+$n;
            if(isset($invoices[$f]))$localAlloc[]=$a;
        }
        ksort($assigned);ksort($byInvoice);
        if(count($seen)!==count($entry['receipt_movements'])||array_diff_key($exits,$usedLocal)!==[]
            ||array_diff_key($cash,$usedCash)!==[]||$assigned!==$byInvoice||$gross!==Money::cents($p['IMPORT']))
            throw SifException::conflict('Native refund does not conserve all original receipt parts');
        $other=$p['IDPAG']!==null&&(string)$p['IDPAG']!==(string)$idpag;
        if($local&&$foreign&&$p['IDPAG']!==null)
            throw SifException::conflict('Mixed native refund has a conflicting single-purchase receipt identity');
        if(!$local){
            if($p['IDPAG']!==null&&!$other)throw SifException::conflict('Foreign refund claims current purchase');
            return null;
        }
        if($other)throw SifException::conflict('Historical refund belongs to another purchase');
        if($foreign){
            $entry['complete_allocations']=$entry['allocations'];
            $entry['allocations']=$localAlloc;
        }
        return $entry;
    }

    private static function classifyRefundScope(int $member,string $invoice,array $members,array $invoices,bool &$local,bool &$foreign):void
    {
        if($members===[]||$invoices===[])return; // preserve strict legacy caller behavior
        $m=isset($members[$member]);$f=isset($invoices[$invoice]);
        // An outbound legacy transfer can preserve its original invoice;
        // the native terminal proof then belongs to that invoice even if its
        // final enrollment is external. A current member with a foreign
        // invoice is ambiguous, not permission to hide a receipt.
        if($m&&!$f)throw SifException::conflict('Historical refund invoice and member scopes differ');
        if($f)$local=true;else $foreign=true;
    }

    /** Derive a separate net WEB ingress bound only from a closed graph
     * already verified by observe()/originalPaid(). This is not a payment
     * allocation and never increases the remaining capacity of any invoice. */
    public static function externalIngressCents(array $graph,array $paid):int
    {
        if(empty($graph['external_roots']))return 0;
        self::originalPaid($graph,$paid);
        $net=0;
        foreach($graph['transfers'] as $u=>$m){
            if(isset($graph['reversals'][$u]))continue;
            $in=array_key_exists((int)$m['ID_INSC_DESTI'],$paid);
            $out=array_key_exists((int)$m['ID_INSC_ORIGEN'],$paid);
            if($in!==$out)$net+=($in?1:-1)*Money::cents($m['IMPORT']);
        }
        return max(0,$net);
    }

    /** Only independent, untouched original roots can receive new fiscal pointers. */
    public static function assertUnlinkedRootsUntouched(array $graph,array $unlinked):void
    {
        $consumed=array_fill_keys(array_column($graph['edges'],'UUID_SOURCE_MOVEMENT'),true);
        foreach($unlinked as $payment=>$lots)foreach($lots as $lot){
            $u=$lot['uuid_movement'];$root=$graph['roots'][$u]??null;
            if(!$root||isset($consumed[$u])||$root['UUID_PAYMENT']!==$payment
                ||$root['UUID_FACTURA']!==null||$root['ID_FACTURA_LINIA']!==null
                ||(int)$root['ID_INSC_DESTI']!==$lot['id_insc']||Money::cents($root['IMPORT'])!==Money::cents($lot['amount']))
                throw SifException::conflict('Consumed or uncertain historical root requires original fiscal owner');
        }
    }

    public static function validTransferScope(array $t):bool
    {
        return array_key_exists('SOURCE_UUID_FACTURA',$t)&&array_key_exists('DESTINATION_UUID_FACTURA',$t)
            &&(($t['SOURCE_UUID_FACTURA']===null&&$t['DESTINATION_UUID_FACTURA']===null)
                ||(Links::uuid($t['SOURCE_UUID_FACTURA'])&&Links::uuid($t['DESTINATION_UUID_FACTURA'])));
    }

    public static function isProvenCompensation(string $u,array $row,array $proof):bool
    {
        $receipt=$proof['applications'][$row['UUID_PAYMENT']]??null;
        if(!is_array($receipt)||($proof['credit']['UUID_CREDIT']??null)!==$row['UUID_CREDIT']
            ||($receipt['payment']['TIPUS_MOVIMENT']??null)!=='COMPENSATION')return false;
        foreach($receipt['movements']??[] as $m)if($m['UUID_MOVEMENT']===$u)return $m===$row;
        return false;
    }

    /** Validate each exact provenance edge in chronological order. Active
     * transfers only change the observed member balance, not the receipt cap.
     * With no fiscal references on the transfer itself, no new fiscal target
     * can be inferred. Outbound chains may cross membership, but every source must be
     * descended from an original receipt or an independently proved foreign
     * root. No new fiscal target or unproved credit lifecycle is inferred. */
    public static function originalPaid(array $graph,array $paid,bool $compare=true):array
    {
        $credits=[];$actual=array_fill_keys(array_keys($paid),0);$original=$actual;
        $transfers=$graph['transfers'];$reversals=$graph['reversals'];$roots=$graph['roots'];$refunds=$graph['refunds']??[];$creditExits=$graph['credit_exits']??[];$consumers=$transfers;
        if(($transfers===[]&&$refunds===[]&&$creditExits===[]&&empty($graph['incoming_compensations']))||array_diff_key($reversals,$transfers)!==[])throw SifException::conflict('Incomplete historical transfer graph');
        $external=$graph['external_roots']??[];$externalProof=$graph['external_root_proof']??[];
        if(array_intersect_key($roots,$external)!==[]||array_keys($external)!==array_keys($externalProof))
            throw SifException::conflict('Ambiguous historical root classification');
        $roots+=$external;
        foreach($roots as $u=>$r){
            $foreign=isset($external[$u]);
            if($foreign&&(($externalProof[$u]['movements'][$u]??null)!==$r||!Links::uuid($r['UUID_FACTURA']??null)))
                throw SifException::conflict('Foreign historical root lacks native proof');
            if($foreign&&isset($externalProof[$u]['cash_receipt'])){
                $pay=$externalProof[$u]['cash_receipt'];$proof=$graph['external_cash_receipts'][$pay]??null;
                if($r['UUID_PAYMENT']!==$pay||($proof['movements'][$u]??null)!==$r||($proof['receipt']['UUID_PAYMENT']??null)!==$pay)
                    throw SifException::conflict('Foreign root receipt scope differs');
            }
            $id=(int)$r['ID_INSC_DESTI'];$n=Money::cents($r['IMPORT']);
            if(!Links::uuid($u)||$u!==$r['UUID_MOVEMENT']||!Links::uuid($r['UUID_PAYMENT']??null)
                ||!in_array($r['MOVEMENT_TYPE'],['EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION'],true)
                ||!(($r['UUID_FACTURA']===null&&$r['ID_FACTURA_LINIA']===null)||(Links::uuid($r['UUID_FACTURA'])&&(int)$r['ID_FACTURA_LINIA']>0))
                ||$r['ID_INSC_ORIGEN']!==null||
                ($r['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'?$r['UUID_CREDIT']!==null:
                    (!Links::uuid($r['UUID_CREDIT'])||!Links::uuid($r['UUID_FACTURA'])
                    ||(!$foreign&&(($graph['incoming_compensations'][$u]??null)!==$r
                    ||!self::isProvenCompensation($u,$r,$graph['credit_proof'][$r['UUID_CREDIT']]??[])))))
                ||$r['REVERSES_UUID_MOVEMENT']!==null
                ||$r['CURRENCY']!=='EUR'||($foreign===isset($actual[$id]))||$id<1||$n<=0||(int)$r['ID']<1)
                throw SifException::conflict('Invalid historical transfer receipt root');
            if(!$foreign){$actual[$id]+=$n;$original[$id]+=$n;}$credits[$u]=['amount'=>$n,'id'=>$id,'order'=>(int)$r['ID']];
        }
        $bindings=$graph['transfer_scope_proof']??[];$scoped=[];
        if(array_diff_key($bindings,$transfers)!==[])throw SifException::conflict('Historical transfer binding outside graph');
        foreach($transfers as $u=>$t){
            $src=(int)$t['ID_INSC_ORIGEN'];$dest=(int)$t['ID_INSC_DESTI'];$n=Money::cents($t['IMPORT']);
            if(!Links::uuid($u)||$u!==$t['UUID_MOVEMENT']||isset($credits[$u])||$t['MOVEMENT_TYPE']!=='INTERNAL_TRANSFER'
                ||$src<1||$dest<1||$src===$dest||$n<=0||(int)$t['ID']<1||$t['CURRENCY']!=='EUR')
                throw SifException::conflict('Invalid or foreign historical transfer');
            foreach(['UUID_PAYMENT','UUID_CREDIT','UUID_FACTURA','ID_FACTURA_LINIA','REVERSES_UUID_MOVEMENT'] as $field)
                if(!array_key_exists($field,$t)||$t[$field]!==null)throw SifException::conflict('Historical transfer has specialist fiscal or monetary scope');
            if(!self::validTransferScope($t))throw SifException::conflict('Incomplete historical transfer fiscal scope');
            $from=$t['SOURCE_UUID_FACTURA'];$to=$t['DESTINATION_UUID_FACTURA'];
            if(isset($bindings[$u])){
                $b=$bindings[$u];
                if($from!==null||$to!==null||$external===[]||!Links::uuid($b['source_invoice']??null)
                    ||!Links::uuid($b['destination_invoice']??null)||($b['source_enrollment_id']??null)!==$src
                    ||($b['destination_enrollment_id']??null)!==$dest
                    ||!preg_match('/^[a-f0-9]{64}$/D',(string)($b['binding_hash']??'')))
                    throw SifException::conflict('Invalid authoritative historical transfer binding');
                $from=$b['source_invoice'];$to=$b['destination_invoice'];
            }
            if($external!==[]&&$from===null)throw SifException::conflict('Foreign historical transfer requires authoritative fiscal scope');
            $scoped[$u]=[$from,$to];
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
        // Native completed refunds may also consume descendants. Their fiscal
        // scope must be uniquely proven by every ancestor of the consumed lot.
        // An external refund does not reduce the original member balance twice.
        foreach($refunds as $u=>$entry){
            self::assertRefund($u,$entry);$m=$entry['movement'];$src=(int)$m['ID_INSC_ORIGEN'];
            if(isset($credits[$u])||isset($consumers[$u]))
                throw SifException::conflict('Duplicate historical refund movement');
            if(array_key_exists($src,$actual))$actual[$src]-=Money::cents($m['IMPORT']);
            $consumers[$u]=$m;
        }
        foreach($creditExits as $u=>$m){
            ManualHistoricalCreditExit::assertExit($u,$m,$graph['credit_proof'][$m['UUID_CREDIT']]??[]);
            $src=(int)$m['ID_INSC_ORIGEN'];
            if(isset($credits[$u])||isset($consumers[$u]))throw SifException::conflict('Duplicate historical credit exit');
            if(array_key_exists($src,$actual))$actual[$src]-=Money::cents($m['IMPORT']);
            $consumers[$u]=$m;
        }
        $parts=[];$active=[];$seen=[];$edgesByTransfer=[];
        foreach($graph['edges'] as $e){
            $u=$e['UUID_MOVEMENT'];$s=$e['UUID_SOURCE_MOVEMENT'];$n=Money::cents($e['IMPORT']);
            $source=$credits[$s]??null;$t=$consumers[$u]??null;$key=$u.'|'.$s;
            if(isset($e['CONTEXTUAL_SOURCE_FISCAL_LINE_ID'])){
                $physical=$e['ORIGINAL_UUID_SOURCE_MOVEMENT']??null;$slices=[];
                foreach($roots as $logical=>$root)if(($root['ORIGINAL_UUID_MOVEMENT']??null)===$physical&&$physical!==null){
                    $line=(int)$root['ID_FACTURA_LINIA'];
                    if(isset($slices[$line]))throw SifException::conflict('Duplicate contextual historical source line');
                    $slices[$line]=$logical;
                }
                if(!$t||!Links::uuid($physical)||($e['SOURCE_FISCAL_LINE_ID']??null)!==null
                    ||count($slices)<2||!is_int($e['CONTEXTUAL_SOURCE_FISCAL_LINE_ID']))
                    throw SifException::conflict('Incomplete contextual historical source evidence');
                $derived=self::contextualSourceLine(array_replace($e,['UUID_SOURCE_MOVEMENT'=>$physical]),$t,$slices,$roots);
                if($derived!==$e['CONTEXTUAL_SOURCE_FISCAL_LINE_ID']||$slices[$derived]!==$s)
                    throw SifException::conflict('Contextual historical source evidence changed');
            }
            if(!$source||!$t||isset($seen[$key])||$e['RELATION_TYPE']!=='CONSUMES'||$n<=0
                ||$source['id']!==(int)$t['ID_INSC_ORIGEN']||$source['order']>=(int)$t['ID']
                ||isset($reversals[$s])
                ||(isset($roots[$s])&&$roots[$s]['UUID_FACTURA']===null))
                throw SifException::conflict('Invalid historical transfer provenance');
            $seen[$key]=true;$edgesByTransfer[$u][]=$e;$parts[$u]=($parts[$u]??0)+$n;
            if(!isset($reversals[$u]))$active[$s]=($active[$s]??0)+$n;
        }
        foreach($consumers as $u=>$t)if(($parts[$u]??0)!==Money::cents($t['IMPORT']))
            throw SifException::conflict('Incomplete original transfer provenance');
        foreach($active as $s=>$n)if($n>$credits[$s]['amount'])throw SifException::conflict('Historical source overconsumed');
        // Validate historical capacity at each event, including transfers
        // subsequently reversed; a reversal cannot legitimize an overdraw.
        $scope=[];
        foreach($roots as $u=>$root)if($root['UUID_FACTURA']!==null)$scope[$u]=[$root['UUID_FACTURA']=>true];
        $events=[];
        foreach($consumers as $u=>$t){$events[]=[(int)$t['ID'],$u,false];if(isset($reversals[$u]))$events[]=[(int)$reversals[$u]['ID'],$u,true];}
        usort($events,static fn($a,$b)=>$a[0]<=>$b[0]);$used=[];$orders=[];
        foreach($events as [$order,$u,$reverse]){
            if(isset($orders[$order]))throw SifException::conflict('Ambiguous historical movement order');
            $orders[$order]=true;$ancestors=[];
            foreach($edgesByTransfer[$u] as $e){
                $s=$e['UUID_SOURCE_MOVEMENT'];$n=Money::cents($e['IMPORT']);
                if(!isset($scope[$s]))throw SifException::conflict('Historical source has no original invoice');
                $ancestors+=$scope[$s];
                $used[$s]=($used[$s]??0)+($reverse?-$n:$n);
                if($used[$s]<0||$used[$s]>$credits[$s]['amount'])throw SifException::conflict('Historical transfer exceeded original lot capacity');
            }
            if(!$reverse){
                if(isset($refunds[$u])||isset($creditExits[$u])){
                    $invoice=$consumers[$u]['UUID_FACTURA'];
                    if($ancestors!==[$invoice=>true])
                        throw SifException::conflict('Historical terminal has ambiguous or foreign original invoice');
                }else {
                    [$from,$to]=$scoped[$u];
                    if ($from!==null) {
                        if ($ancestors!==[$from=>true])
                            throw SifException::conflict('Scoped historical transfer consumes another invoice');
                        $scope[$u]=[$to=>true];
                    }else $scope[$u]=$ancestors;
                }
            }
        }
        if($compare)foreach($actual as $id=>$n)if($n<0||$n!==Money::cents($paid[$id]))
            throw SifException::conflict('Historical transfer graph does not reconcile current WEB per member');
        return array_map(static fn($n)=>Money::money($n),$original);
    }
}




