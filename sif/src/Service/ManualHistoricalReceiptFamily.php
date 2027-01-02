<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\ManualLinkedSettlementReader;
use Prisma\Sif\Repository\ManualInvoiceOriginalPricingReader;
use Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository as Links;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Service\ManualLinkedSettlementPolicy as Money;

/** Exact family evidence. The effective fiscal pointer may be additive;
 * the money, lot identity, receipt and WEB projection are never rewritten. */
final class ManualHistoricalReceiptFamily
{
    private static function allocationIdentity(array $a):array
    {return ['UUID_PAYMENT'=>$a['UUID_PAYMENT'],'UUID_FACTURA'=>$a['UUID_FACTURA'],'IMPORT_ASSIGNAT'=>$a['IMPORT_ASSIGNAT'],'TIPUS_ASSIGNACIO'=>$a['TIPUS_ASSIGNACIO']];}

    /** Pure family validation and capacities. Missing fiscal pointers on
     * independent siblings are not assumed to be available money. */
    public static function reconcile(array $payments,array $lots,array $allocations,array $paid,array $lines,array $invoices,array $mixedCash=[]):array
    {
        $byReceipt=[];$byMember=[];$seen=[];$originals=[];$linked=[];$used=[];$unlinked=[];
        foreach($lots as $lot){
            $u=$lot['UUID_MOVEMENT']??null;$p=$lot['UUID_PAYMENT']??null;$id=(int)($lot['ID_INSC_DESTI']??0);
            $n=Money::cents($lot['IMPORT']??null);
            $slice=$lot['FISCAL_SLICE_ID']??null;$key=$slice??$u;
            if($slice!==null&&($slice!==$u.':'.$lot['ID_FACTURA_LINIA']||$lot['UUID_FACTURA']===null))
                throw SifException::conflict('Invalid historical slice identity');
            $original=Money::cents($lot['ORIGINAL_AMOUNT']??$lot['IMPORT']);
            $signature=[$p,$id,$original,$slice!==null];
            if(isset($originals[$u])&&($originals[$u]['signature']!==$signature||$slice===null))
                throw SifException::conflict('Duplicate or mismatched original lot');
            $originals[$u]['signature']=$signature;$originals[$u]['sum']=($originals[$u]['sum']??0)+$n;
            if(!Links::uuid($u)||isset($seen[$key])||!isset($payments[$p])||!array_key_exists($id,$paid)||$n<=0
                ||!in_array($lot['MOVEMENT_TYPE']??null,['EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION'],true)||($lot['CURRENCY']??null)!=='EUR')
                throw SifException::conflict('Invalid original family lot');
            foreach(['ID_INSC_ORIGEN','REVERSES_UUID_MOVEMENT'] as $field)
                if(!array_key_exists($field,$lot)||$lot[$field]!==null)throw SifException::conflict('Original fund lineage is not direct');
            $comp=$lot['MOVEMENT_TYPE']==='COMPENSATION_ALLOCATION';
            if($comp?(!Links::uuid($lot['UUID_CREDIT']??null)||($payments[$p]['TIPUS_MOVIMENT']??null)!=='COMPENSATION'
                    ||!Links::uuid($lot['UUID_FACTURA'])||$slice!==null):
                (($lot['UUID_CREDIT']??null)!==null||($payments[$p]['TIPUS_MOVIMENT']??'CHARGE')!=='CHARGE'))
                throw SifException::conflict('Invalid historical compensation receipt');
            $seen[$key]=true;$byReceipt[$p]=($byReceipt[$p]??0)+$n;$byMember[$id]=($byMember[$id]??0)+$n;
            $f=$lot['UUID_FACTURA'];$l=$lot['ID_FACTURA_LINIA'];
            if($f===null&&$l===null){
                $unlinked[$p][]=['uuid_movement'=>$u,'id_insc'=>$id,'amount'=>Money::money($n)];
                continue;
            }
            $line=$lines[(int)$l]??null;
            if(!$line||$line['uuid_factura']!==$f||$line['id_insc']!==$id)
                throw SifException::conflict('Historical original fiscal line ambiguous');
            $linked[$p][$f]['line_ids'][(int)$l]=true;
            $linked[$p][$f]['cents']=($linked[$p][$f]['cents']??0)+$n;
            $used[(int)$l]=($used[(int)$l]??0)+$n;
            if($used[(int)$l]>$line['net_cents'])throw SifException::conflict('Original funds exceed fiscal line capacity');
        }
        foreach($originals as $o)if($o['signature'][2]!==$o['sum'])throw SifException::conflict('Fiscal slices do not conserve original lot');
        foreach($paid as $id=>$v)if(Money::cents($v)!==($byMember[$id]??0))
            throw SifException::conflict('Historical family does not match WEB per member');
        $allocated=[];$invoiceAllocated=[];$types=[];
        foreach($payments as $p=>$receipt){
            $mixed=$mixedCash[$p]??null;
            if($mixed!==null){
                $local=array_map(static fn($a)=>self::allocationIdentity($a),$mixed['local_allocations']);
                $observed=$allocations[$p]??[];usort($observed,static fn($a,$b)=>strcmp($a['UUID_FACTURA'],$b['UUID_FACTURA']));
                if($mixed['receipt']!==$receipt||($receipt['IDPAG']??null)!==null||$receipt['TIPUS_MOVIMENT']!=='CHARGE'
                    ||($byReceipt[$p]??0)!==$mixed['local_cents']||$mixed['local_cents']>=Money::cents($receipt['IMPORT'])
                    ||isset($unlinked[$p])||$local!==$observed)
                    throw SifException::conflict('Mixed original receipt lacks complete local attribution');
            }elseif(($byReceipt[$p]??0)!==Money::cents($receipt['IMPORT']))throw SifException::conflict('Historical receipt does not conserve original amount');
            foreach($allocations[$p]??[] as $a){
                $f=$a['UUID_FACTURA']??null;$n=Money::cents($a['IMPORT_ASSIGNAT']??null);
                if(!isset($invoices[$f])||$n<=0
                    ||!in_array($a['TIPUS_ASSIGNACIO']??null,($receipt['TIPUS_MOVIMENT']??null)==='COMPENSATION'?['CREDIT_COMPENSATION']:['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true)
                    ||($types[$p][$f]??$a['TIPUS_ASSIGNACIO'])!==$a['TIPUS_ASSIGNACIO'])
                    throw SifException::conflict('Original allocation differs from original fiscal lots');
                $types[$p][$f]=$a['TIPUS_ASSIGNACIO'];$allocated[$p][$f]=($allocated[$p][$f]??0)+$n;$invoiceAllocated[$f]=($invoiceAllocated[$f]??0)+$n;
            }
        }
        foreach($payments as $p=>$r)if(($r['TIPUS_MOVIMENT']??null)==='COMPENSATION'
            &&array_sum($allocated[$p]??[])!==Money::cents($r['IMPORT']))
            throw SifException::conflict('Compensation must already be fully assigned by its native terminal');
        if(array_diff_key($mixedCash,$payments)!==[])throw SifException::conflict('Unknown mixed receipt context');
        foreach($mixedCash as $p=>$unused){
            if(array_sum($allocated[$p]??[])!==($byReceipt[$p]??0))throw SifException::conflict('Mixed original receipt is not fully assigned locally');
        }
        foreach($allocated as $p=>$rows)foreach($rows as $f=>$n)if(($linked[$p][$f]['cents']??0)<$n)
            throw SifException::conflict('Original allocation differs from original fiscal lots');
        $coverage=[];$total=0;
        foreach($invoices as $f=>$invoice){
            $n=$invoice['net_cents'];$context=($invoice['context_only']??false)===true;
            if(!$context)$total+=$n;$already=$invoiceAllocated[$f]??0;
            $lineNet=0;$fundNet=0;foreach($lines as $lid=>$l)if($l['uuid_factura']===$f){$lineNet+=$l['net_cents'];$fundNet+=$used[$lid]??0;}
            if($lineNet!==$n||$already>$n||$fundNet>$n)throw SifException::conflict('Invoice line or allocation cap mismatch');
            // Partial original coverage is valid context. Missing allocations
            // on a closed document require a separately proven original pointer.
            $closed=$context||!empty($invoice['rectifications']);
            if($closed)foreach($linked as $payment=>$byInvoice)if(isset($byInvoice[$f])){
                $missing=$byInvoice[$f]['cents']-($allocated[$payment][$f]??0);
                if($missing>0&&($context||($invoice['rectified_recovery'][$payment]??0)!==$missing))
                    throw SifException::conflict('Rectified original has unproven missing allocation');
            }
            $c=['uuid_factura'=>$f,'issue_order'=>$invoice['issue_order'],'covered_amount'=>Money::money($n),
                'allocated_before'=>Money::money($already)];
            if($closed)$c['closed_to_new_lots']=true;
            if($context)$c['context_only']=true;
            $coverage[]=$c;
        }
        foreach($unlinked as &$rows)usort($rows,static fn($a,$b)=>$a['id_insc']<=>$b['id_insc']?:strcmp($a['uuid_movement'],$b['uuid_movement']));
        unset($rows);
        return ['unlinked'=>$unlinked,'linked'=>$linked,'used'=>$used,'allocated'=>$allocated,
            'coverage'=>$coverage,'fiscal_total'=>Money::money($total)]+($mixedCash===[]?[]:['mixed_cash_context'=>$mixedCash]);
    }

    /** Fiscal FIFO order is the immutable ALTA order, the same priority as
     * the confirmed-receipt router. A lot never crosses enrollment identity.
     * The plan may describe a split, but the original economic ledger is
     * untouched. The terminal must independently support every disposition. */
    public static function route(string $payment,array $family,array $lines):array
    {
        if(isset($family['mixed_cash_context'][$payment]))throw SifException::conflict('Mixed original cash receipt is context only');
        $used=$family['used'];$linked=$family['linked'][$payment]??[];$existing=$family['allocated'][$payment]??[];
        $order=[];$closed=[];foreach($family['coverage'] as $c){
            if(isset($order[$c['uuid_factura']])||!is_int($c['issue_order'])||$c['issue_order']<1)
                throw SifException::conflict('Invalid historical fiscal order');
            $order[$c['uuid_factura']]=$c['issue_order'];
            if(!empty($c['closed_to_new_lots']))$closed[$c['uuid_factura']]=true;
        }
        $ids=array_keys($lines);usort($ids,static fn($a,$b)=>($order[$lines[$a]['uuid_factura']]??0)<=>($order[$lines[$b]['uuid_factura']]??0)?:$a<=>$b);
        $seen=[];foreach($ids as $id){
            $l=$lines[$id];$f=$l['uuid_factura'];$key=$f.'|'.$l['id_insc'];
            // Several already-bound lines of the same member are safe
            // context on a closed document: exact physical line IDs and
            // caps were checked by reconcile. Do not select among them
            // for a new lot (the closed check below forbids that).
            if(!isset($order[$f])||(!isset($closed[$f])&&isset($seen[$key]))||($used[$id]??0)>$l['net_cents'])
                throw SifException::conflict('Ambiguous historical fiscal line');
            $seen[$key]=true;
        }
        if(count(array_unique($order))!==count($order))throw SifException::conflict('Ambiguous historical fiscal ALTA order');
        $bindings=[];$uncovered=[];$split=false;$enlarge=false;$priorDelta=[];
        foreach($linked as $f=>$l){
            $allocated=$existing[$f]??0;
            if($allocated>$l['cents'])throw SifException::conflict('Original assignment exceeds linked historical funds');
            $missing=$l['cents']-$allocated;
            if($missing>0)$priorDelta[$f]=$missing;
        }
        foreach($family['unlinked'][$payment]??[] as $lot){
            $left=Money::cents($lot['amount']);$count=0;
            foreach($ids as $id){
                $l=$lines[$id];$f=$l['uuid_factura'];
                if($left===0)break;
                if($l['id_insc']!==$lot['id_insc']||isset($closed[$f])||!empty($family['existing_only']))continue;
                $available=$l['net_cents']-($used[$id]??0);
                if($available<=0)continue;
                $n=min($left,$available);$left-=$n;$count++;
                if(isset($existing[$f])||isset($linked[$f]['line_ids'][$id]))$enlarge=true;
                $used[$id]=($used[$id]??0)+$n;$linked[$f]['line_ids'][$id]=true;
                $priorDelta[$f]=($priorDelta[$f]??0)+$n;
                $bindings[]=array_replace($lot,['amount'=>Money::money($n),'uuid_factura'=>$f,'invoice_line_id'=>$id]);
            }
            if($left>0){$count++;$uncovered[]=array_replace($lot,['amount'=>Money::money($left)]);}
            if($count>1)$split=true;
        }
        ksort($priorDelta,SORT_STRING);
        $before=0;$after=0;$priorComplete=true;
        foreach($family['coverage'] as $c){
            $n=Money::cents($c['allocated_before']);$before+=$n;$after+=$n+($priorDelta[$c['uuid_factura']]??0);
            if($n+($priorDelta[$c['uuid_factura']]??0)>Money::cents($c['covered_amount']))
                throw SifException::conflict('Historical plan exceeds fiscal invoice cap');
            if(empty($c['context_only'])&&$n+($priorDelta[$c['uuid_factura']]??0)!==Money::cents($c['covered_amount']))$priorComplete=false;
        }
        return ['existing'=>$bindings,'uncovered'=>$uncovered,'prior_delta'=>$priorDelta,'prior_complete'=>$priorComplete,
            'collection_before'=>Money::money($before),'collection_after_existing'=>Money::money($after),
            'requires_split'=>$split,'requires_enlargement'=>$enlarge];
    }

    /** Existing-only terminal: all original funds must have prior fiscal coverage. */
    public static function assignExisting(string $payment,array $family,array $lines):array
    {
        $route=self::route($payment,$family,$lines);
        if($route['uncovered']!==[])
            throw SifException::conflict('Original lots require fiscal slice reconciliation or new coverage');
        return $route['existing'];
    }

    /** Confirmed callback proof is accepted only for an already materialized
     * exact original receipt and F1. Never acknowledge/retire a live intent. */
    public static function validateTerminalIntent(array $intent,array $jobs,array $payments,array $invoices):void
    {
        if(count($jobs)!==1)throw SifException::conflict('TPV attempt has no unique terminal evidence');
        $j=$jobs[0];$p=$payments[$j['UUID_PAYMENT']??'']??null;
        if(!$p||($j['STATUS']??null)!=='PROCESSED'||!isset($invoices[$j['UUID_FACTURA']??''])
            ||($j['UUID_INTENT']??null)!==($intent['UUID_INTENT']??null)
            ||($p['METODE']??null)!=='REDSYS'||($p['DS_ORDER']??null)!==($intent['DS_ORDER']??null)
            ||($intent['EXPECTED_AMOUNT']??null)!==($p['IMPORT']??null)
            ||($intent['CURRENCY']??null)!=='EUR'
            ||!in_array($intent['STATUS']??null,['CREATED','PENDING','VALIDATED','PAID','PROCESSED','CONFIRMED'],true))
            throw SifException::conflict('TPV attempt remains unresolved');
    }

    /** A cancelled DS_ORDER never becomes proof just because it has expired.
     * Reuse the canonical UC112 retirement ledger and late callback guard. */
    private static function retiredProof(PDO $db,array $scope,array $intent,?int $packId):array
    {
        $sourceId=match($scope['kind']){'CURS'=>$scope['member_ids'][0],'PACK'=>$packId,'GRUP'=>$intent['SOURCE_ID']};
        if($sourceId===null||($intent['SOURCE_TYPE']??null)!==$scope['kind']
            ||(string)$intent['SOURCE_ID']!==(string)$sourceId||(string)$intent['IDPAG']!==(string)$scope['idpag'])
            throw SifException::conflict('Retired TPV requires its original purchase owner');
        $own=!$db->inTransaction();
        if($own&&!$db->beginTransaction())throw SifException::unavailable('Retired TPV proof unavailable');
        try{
            $p=ManualHistoricalFiscalEvidence::rows($db,'SELECT * FROM redsys_verified_intent_retirement WHERE UUID_INTENT=? LIMIT 2 FOR UPDATE',[$intent['UUID_INTENT']],1)[0]??null;
            if(!$p||$p['DS_ORDER']!==$intent['DS_ORDER']||$p['SOURCE_TYPE']!==$scope['kind']
                ||(string)$p['SOURCE_ID']!==(string)$sourceId||(string)$p['IDPAG']!==(string)$scope['idpag']
                ||$p['SNAPSHOT_SHA256']!==hash('sha256',$intent['SNAPSHOT_JSON'])
                ||!Links::uuid($p['UUID_OPERATION']??null))
                throw SifException::conflict('Retired TPV proof does not identify original order');
            $snapshot=json_decode($intent['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);
            if($scope['kind']==='GRUP'&&$sourceId!=='IDPAG:'.$scope['idpag'].'|PAID_BEFORE:'.Money::cents($snapshot['payment']['paid_before']??null))
                throw SifException::conflict('Original group retired receipt event differs');
            if(($snapshot['operation']['uuid']??null)!==$p['UUID_OPERATION']
                ||(string)($snapshot['payment']['idpag']??'')!==(string)$scope['idpag']
                ||($snapshot['payment']['amount']??null)!==$intent['EXPECTED_AMOUNT'])
                throw SifException::conflict('Retired TPV graph differs');
            $bank=new RedsysPaymentIntentService(new \Prisma\Sif\Repository\RedsysPaymentIntentRepository(),new UuidGenerator());
            if($scope['kind']==='CURS'){
                if((string)($snapshot['inscription']['ID']??'')!==(string)$sourceId)throw SifException::conflict('Retired course differs');
                $bank->assertVerifiedIndividualRetirementStillUnpaid($db,['UUID_OPERATION'=>$p['UUID_OPERATION']],$scope['idpag'],$sourceId,'CURS');
            }else{
                $members=[];foreach($snapshot['items']??[] as $item){
                    if((string)($item['inscription']['IDPAG']??'')!==(string)$scope['idpag'])throw SifException::conflict('Retired shared member differs');
                    $members[]=(int)($item['inscription']['ID']??0);
                }
                sort($members,SORT_NUMERIC);
                if($members!==$scope['member_ids'])throw SifException::conflict('Retired shared members differ');
                foreach(['recipient_scoped_protocol','recipient_payment_scope','confirmed_recipient_payment_scope','selected_inscription_ids','recipient_key'] as $field)
                    if(array_key_exists($field,$snapshot)||array_key_exists($field,$snapshot['payment']))throw SifException::conflict('Retired recipient-specific scope requires original owner');
                $bank->assertVerifiedSharedHistoricalRetirement($db,$intent,$p,$scope);
            }
            return ['uuid_intent'=>$intent['UUID_INTENT'],'uuid_operation'=>$p['UUID_OPERATION'],
                'proof_sha256'=>(new PayloadIdempotencyValidator())->calculateHash($p)];
        }finally{if($own&&$db->inTransaction())$db->rollBack();}
    }

    /** Locked immutable correction DAG. Rectifying documents are never
     * independent invoices with collection capacity. A correction that
     * crosses into an undiscovered fiscal family remains with its owner. */
    public static function rectificationContext(PDO $db,array $invoiceIds,bool $locked):array
    {
        $suffix=$locked?' FOR UPDATE':'';
        $q=static fn(string $sql,array $args)=>ManualHistoricalFiscalEvidence::rows($db,$sql.$suffix,$args,500);
        $queue=$invoiceIds;$nodes=[];$edges=[];$documents=[];$roots=[];
        while($queue!==[]){
            $f=array_shift($queue);
            if(isset($nodes[$f]))continue;
            if(count($nodes)>=200||!Links::uuid($f))throw SifException::conflict('Historical correction family exceeds bound');
            $row=$q('SELECT UUID_FACTURA,TIPUS_FACTURA,ESTAT_FACTURA,TOTAL FROM factura WHERE UUID_FACTURA=?',[$f]);
            if(count($row)!==1)throw SifException::conflict('Historical correction document missing');
            $nodes[$f]=$row[0];
            $children=$q('SELECT UUID_FACTURA_RECTIFICADA,UUID_FACTURA_RECTIFICATIVA,MODE_RECTIFICACIO,MOTIU FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? ORDER BY UUID_FACTURA_RECTIFICATIVA',[$f]);
            foreach($children as $edge){
                $r=$edge['UUID_FACTURA_RECTIFICATIVA'];
                if(!Links::uuid($r)||$r===$f||isset($edges[$f][$r]))throw SifException::conflict('Historical correction relationship ambiguous');
                $edges[$f][$r]=$edge;$queue[]=$r;
                if(count($queue)>1000)throw SifException::conflict('Historical correction graph exceeds bound');
            }
        }
        foreach($nodes as $f=>$n){
            if($n['TIPUS_FACTURA']==='F1'){
                if(!in_array($f,$invoiceIds,true))throw SifException::conflict('Historical correction contains foreign F1');
                continue;
            }
            if(!in_array($n['TIPUS_FACTURA'],['R1','R2','R3','R4','R5'],true)
                ||!in_array($n['ESTAT_FACTURA'],['ISSUED','RECTIFIED'],true))
                throw SifException::conflict('Historical correction document is not issued');
            $parents=$q('SELECT UUID_FACTURA_RECTIFICADA,UUID_FACTURA_RECTIFICATIVA,MODE_RECTIFICACIO,MOTIU FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? ORDER BY UUID_FACTURA_RECTIFICADA',[$f]);
            if($parents===[])throw SifException::conflict('Historical correction has no original');
            foreach($parents as $edge)if(($edges[$edge['UUID_FACTURA_RECTIFICADA']][$f]??null)!==$edge)
                throw SifException::conflict('Historical correction crosses an unobserved fiscal family');
            if(count($q("SELECT ID FROM factura_registres WHERE UUID_FACTURA=? AND TIPUS_REGISTRE='ALTA'",[$f]))!==1)
                throw SifException::conflict('Historical correction ALTA ambiguous');
            $frozen=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$f);
            $documents[$f]=['order'=>$frozen['record']['fiscal_order'],'hash'=>$frozen['record']['hash'],'parents'=>$parents,
                'created_at'=>$frozen['record']['created_at'],'total'=>$n['TOTAL'],'frozen'=>$frozen['payload']];
        }
        // Verify chronology and collect descendants without interpreting
        // substitutions or negative differences as new monetary capacity.
        foreach($nodes as $f=>$n)if($n['TIPUS_FACTURA']==='F1'&&isset($edges[$f])){
            $original=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$f);
            $pending=[[$f,$original['record']['fiscal_order']]];$seen=[];
            while($pending!==[]){
                [$parent,$order]=array_shift($pending);
                foreach($edges[$parent]??[] as $r=>$edge){
                    if(!isset($documents[$r])||$documents[$r]['order']<=$order)
                        throw SifException::conflict('Historical correction chronology differs');
                    if(isset($seen[$r]))continue;
                    $seen[$r]=true;$pending[]=[$r,$documents[$r]['order']];
                }
            }
            $ids=array_keys($seen);sort($ids,SORT_STRING);$roots[$f]=$ids;
        }
        $covered=[];foreach($roots as $ids)foreach($ids as $r)$covered[$r]=true;
        if(array_diff_key($documents,$covered)!==[])throw SifException::conflict('Historical correction lacks a proven original F1');
        ksort($roots);ksort($documents);
        return ['roots'=>$roots,'documents'=>$documents];
    }

    public static function read(PDO $db,PDO $web,int $anchor,array $collection,?array $lockedIds=null,bool $ackOnly=false,bool $scopeReconciliation=false):array
    {
        $collection=Money::request($collection);$locked=$lockedIds!==null;$suffix=$locked?' FOR UPDATE':'';
        if($collection['mode']!=='EXISTING'||$db->inTransaction()!==$locked)
            throw SifException::conflict('Historical family requires original receipt observation');
        $reference=$collection['reference'];
        $compSelected=$scopeReconciliation&&!$ackOnly&&Links::uuid($reference)
            &&ManualHistoricalFiscalEvidence::rows($db,"SELECT UUID_PAYMENT FROM payment_transaction WHERE UUID_PAYMENT=? AND TIPUS_MOVIMENT='COMPENSATION'".$suffix,[$reference],1)!==[];
        $reader=new ManualLinkedSettlementReader();
        $readerCollection=$compSelected?['mode'=>'NONE']:$collection;
        $obs=$locked?($lockedIds===[$anchor]?$reader->readLockedCourse($web,$db,$anchor,$readerCollection):
            $reader->readLockedShared($web,$db,$anchor,$readerCollection,$lockedIds)):$reader->read($web,$db,$anchor,$readerCollection,true);
        $scope=$obs['scope'];$ids=$scope['member_ids'];$idpag=$scope['idpag'];
        $r=$obs['plan']['receipt']??null;
        if($ackOnly){
            if(!is_array($r)||($r['method']??null)!=='REDSYS'||($r['attribution_state']??null)!=='RECONCILED_ORIGINAL_LOTS'
                ||($obs['plan']['action']??null)!=='ALREADY_INVOICED'||($r['unreconciled']??null)!=='0.00')
                throw SifException::conflict('Original TPV fiscal and economic coverage is incomplete');
        }elseif($scopeReconciliation&&is_array($r)&&($r['method']??null)==='TRANSFERENCIA'
            &&($r['attribution_state']??null)==='RECONCILED_ORIGINAL_LOTS'
            &&($obs['plan']['action']??null)==='ALREADY_INVOICED'&&($r['unreconciled']??null)==='0.00'){
            // Scope-only recovery: the owner must still prove an existing
            // closed graph and exact original allocation below.
        }elseif(!$compSelected&&(!is_array($r)||!in_array($r['attribution_state'],['LOT_ASSIGNMENT_REVIEW','UNLINKED_ORIGINAL_LOTS'],true)
            ||!in_array($obs['plan']['action'],['EXISTING_UNALLOCATED_REVIEW','EXISTING_PARTIAL_REVIEW'],true)))
            throw SifException::conflict('No missing original fiscal assignment');
        $q=static fn(PDO $d,string $sql,array $args,int $limit=500)=>ManualHistoricalFiscalEvidence::rows($d,$sql,$args,$limit);
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        $matches=[];$reference=$collection['reference'];
        foreach(['reference','ds_order','provider_ref'] as $field){
            $p=$repo->findByExternalReceipt($db,[$field=>$reference],$locked);
            if($p!==null)$matches[$p['UUID_PAYMENT']]=true;
        }
        if(Links::uuid($reference))foreach($q($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE UUID_PAYMENT=?'.$suffix,[$reference],1) as $p)$matches[$p['UUID_PAYMENT']]=true;
        if(count($matches)!==1)throw SifException::conflict('Historical receipt reference ambiguous');
        $uuid=array_key_first($matches);
        $payments=[];$observedReturns=[];
        $contextual=[];
        $criteria='IDPAG=?';$args=[$idpag];
        if($scope['kind']==='CURS'&&count($ids)===1){
            // Native ordinary invoice collection has no legacy IDPAG.
            // Admit candidates only through exact original member lots and
            // prove each signed terminal below before returning a plan.
            $criteria.=' OR (IDPAG IS NULL AND EXISTS (SELECT 1 FROM enrollment_fund_movement m WHERE m.UUID_PAYMENT=payment_transaction.UUID_PAYMENT AND m.ID_INSC_DESTI=?))';
            $args[]=$anchor;
        }
        if($compSelected&&$scope['kind']!=='CURS'){
            // Exact UUID only; complete receipt/member checks below still
            // reject an application that extends outside this purchase.
            $criteria.=" OR (IDPAG IS NULL AND UUID_PAYMENT=? AND TIPUS_MOVIMENT='COMPENSATION')";
            $args[]=$uuid;
        }
        foreach($q($db,'SELECT * FROM payment_transaction WHERE ('.$criteria.') ORDER BY DATA_MOVIMENT,UUID_PAYMENT LIMIT 501'.$suffix,$args) as $p){

            $key=$p['UUID_PAYMENT'];
            if($p['TIPUS_MOVIMENT']==='COMPENSATION'){
                if(!Links::uuid($key)||isset($observedComp[$key])||$p['ESTAT']!=='CONFIRMED'||$p['METODE']!=='COMPENSACIO')
                    throw SifException::conflict('Ambiguous historical compensation');
                $observedComp[$key]=$p;
                continue;
            }
            if($p['TIPUS_MOVIMENT']==='REFUND'){
                if(!Links::uuid($key)||isset($observedReturns[$key]))throw SifException::conflict('Ambiguous historical refund');
                $observedReturns[$key]=$p;
                continue;
            }
            if(!Links::uuid($key)||$p['ESTAT']!=='CONFIRMED'||$p['TIPUS_MOVIMENT']!=='CHARGE'
                ||!in_array($p['METODE'],['TRANSFERENCIA','REDSYS'],true)
                ||!preg_match('/^[a-f0-9]{64}$/D',(string)$p['PAYLOAD_HASH'])
                ||$q($db,'SELECT UUID_CREDIT FROM credit_balance WHERE SOURCE_ID=? LIMIT 1'.$suffix,[$key],1)!==[])
                throw SifException::conflict('Original family receipt has uncertain economic lineage');
            $payments[$key]=$p;
            if($p['IDPAG']===null)$contextual[$key]=$p['DS_ORDER'];
        }
        if(!$compSelected&&(isset($contextual[$uuid])||!isset($payments[$uuid])||$payments[$uuid]['IMPORT']!==$r['total']||$payments[$uuid]['METODE']!==$r['method']))
            throw SifException::conflict('Historical receipt not owned by purchase');
        $marks=implode(',',array_fill(0,count($ids),'?'));
        if($locked)$q($db,"SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT IN
            (SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=?) OR ID_INSC_DESTI IN ($marks) OR ID_INSC_ORIGEN IN ($marks)
            ORDER BY UUID_MOVEMENT LIMIT 501 FOR UPDATE",[$idpag,...$ids,...$ids]);
        $lots=$q($db,"SELECT * FROM ".Links::fiscalSource($db)." WHERE UUID_PAYMENT IN
            (SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=?) OR ID_INSC_DESTI IN ($marks) OR ID_INSC_ORIGEN IN ($marks)
            ORDER BY UUID_MOVEMENT,ID_FACTURA_LINIA LIMIT 501",[$idpag,...$ids,...$ids]);
        $history=ManualHistoricalConsumptionGraph::observe($db,$lots,$ids,$locked,$compSelected?$uuid:null);
        $lots=$history['lots'];$consumption=$history['graph'];
        $invoiceIds=$obs['related_invoice_ids']??[];sort($invoiceIds,SORT_STRING);
        $rectified=self::rectificationContext($db,$invoiceIds,$locked);
        $fiscalIds=array_values(array_unique(array_merge($invoiceIds,array_keys($rectified['documents']))));
        $returnPayments=ManualHistoricalConsumptionGraph::refundPayments($consumption,$idpag,$ids,$fiscalIds);
        $observedComp??=[];$compPayments=[];
        foreach($consumption['incoming_compensations']??[] as $u=>$m){
            $p=$m['UUID_PAYMENT'];$proof=$consumption['credit_proof'][$m['UUID_CREDIT']]??[];
            if(!ManualHistoricalConsumptionGraph::isProvenCompensation($u,$m,$proof))
                throw SifException::conflict('Unproven historical compensation');
            $receipt=$proof['applications'][$p]['payment'];
            if(($receipt['IDPAG']!==null&&(int)$receipt['IDPAG']!==$idpag)||isset($payments[$p])
                ||($observedComp[$p]??null)!==$receipt)
                throw SifException::conflict('Compensation receipt outside historical family');
            $compPayments[$p]=$receipt;
        }
        if(($compSelected&&!isset($compPayments[$uuid]))||array_diff_key($observedComp,$compPayments)!==[])
            throw SifException::conflict('Unproven original compensation receipt');
        foreach($observedReturns as $key=>$p)if(($returnPayments[$key]['payment']??null)!==$p)
            throw SifException::conflict('Historical refund not proven by completed original exit');
        foreach($returnPayments as $key=>$entry)
            if(isset($payments[$key])||($entry['payment']['IDPAG']!==null&&!isset($observedReturns[$key])))
                throw SifException::conflict('Historical refund receipt not owned by purchase');
        $mixedCash=[];
        foreach($contextual as $p=>$order){
            $receipt=$payments[$p];
            // Only already settled bank receipts without a TPV order may
            // substitute their complete native cash evidence for a checkout
            // terminal. Never bypass a Redsys intent or select this receipt.
            if($receipt['METODE']!=='TRANSFERENCIA'||$order!==null)continue;
            $local=array_values(array_filter($lots,static fn($l)=>$l['UUID_PAYMENT']===$p));
            $n=array_sum(array_map(static fn($l)=>Money::cents($l['IMPORT']),$local));
            if($n>=Money::cents($receipt['IMPORT']))continue;
            $own=!$db->inTransaction();
            if($own&&!$db->beginTransaction())throw SifException::unavailable('Mixed historical receipt observation unavailable');
            try{
                $proof=RefundRegistrationMonetaryLineage::inspectExternalHistoricalCashReceipt($db,$p);
                $part=RefundRegistrationMonetaryLineage::partitionHistoricalCashReceipt($proof,$local,$ids,$fiscalIds);
                if($part['receipt']!==$receipt)throw SifException::conflict('Mixed original receipt changed');
                $reference=trim((string)($receipt['REFERENCIA_BANCARIA']??''));
                if($reference==='')throw SifException::conflict('Mixed bank receipt has no original bank reference');
                $claims=$q($db,'SELECT RECEIPT_KEY,UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY IN (?,?) ORDER BY RECEIPT_KEY FOR UPDATE',
                    ['BANK_REFERENCE|'.$reference,'BANK_REF|'.$reference],2);
                if($claims===[])throw SifException::conflict('Mixed bank receipt lacks native receipt claim');
                foreach($claims as $claim)if($claim['UUID_PAYMENT']!==$p)throw SifException::conflict('Mixed bank receipt has another owner');
                $part['bank_claims']=$claims;$mixedCash[$p]=$part;
            }finally{if($own&&$db->inTransaction()&&!$db->rollBack())throw SifException::unavailable('Mixed historical receipt observation not closed');}
        }
        $allPaymentIds=array_keys($payments+$returnPayments+$compPayments);
        $seenReturns=[];
        foreach($lots as $lot){
            $u=$lot['UUID_MOVEMENT'];
            if($scope['kind']!=='CURS'&&$q($db,'SELECT UUID_MOVEMENT FROM shared_receipt_fund_ownership WHERE UUID_MOVEMENT=? AND UUID_PAYMENT=? LIMIT 1'.$suffix,[$u,$lot['UUID_PAYMENT']],1)===[])
                throw SifException::conflict('Historical shared ownership not proven');
        }
        $webRows=$q($web,"SELECT ID,CAST(PAGAMENT AS CHAR) AS PAID,FACTURA_RELACIONADA FROM inscripcions WHERE IDPAG=?".($scope['kind']==='CURS'?" AND (`INSC CURS` IS NULL OR `INSC CURS` NOT IN ('C','X') OR PAGAMENT IS NULL OR PAGAMENT<>0 OR COALESCE(TRIM(FACTURA_RELACIONADA),'') NOT IN ('','0'))":'')." ORDER BY ID LIMIT 501",[$idpag]);
        $paid=[];foreach($webRows as $row)$paid[(int)$row['ID']]=$row['PAID'];
        if(array_keys($paid)!==$ids)throw SifException::conflict('WEB historical member scope changed');
        $packId=null;if($scope['kind']==='PACK'){
            $markers=$q($web,'SELECT OBSERVACIONS FROM inscripcions WHERE ID=?',[$anchor],1);
            $packId=ManualInvoiceOriginalPricingReader::packMarkers($markers[0]['OBSERVACIONS']??null)['pack'];
        }
        $lines=[];$invoices=[];$allocations=[];
        foreach($rectified['documents'] as $r=>$unused){
            $rows=$q($db,'SELECT * FROM credit_balance WHERE UUID_FACTURA_RECTIFICATIVA=? ORDER BY UUID_CREDIT LIMIT 501'.$suffix,[$r]);
            foreach($rows as $credit){
                $origin=$credit['UUID_FACTURA_ORIGEN']??null;$id=$credit['UUID_CREDIT']??null;
                if(!in_array($r,$rectified['roots'][$origin]??[],true)||($consumption['credit_proof'][$id]['credit']??null)!==$credit)
                    throw SifException::conflict('Historical correction has an unproven credit owner');
            }
        }
        foreach($rectified['documents'] as $r=>$document){
            $independent=ManualHistoricalRectifiedContext::observe($db,$r,$document,$rectified,$lots,$consumption,$ids,$locked);
            if($independent['invoice']!==null){
                $invoices[$r]=$independent['invoice'];$lines+=$independent['lines'];
            }
            foreach($independent['allocations'] as $a){
                $key=$a['UUID_PAYMENT'];
                if(isset($returnPayments[$key])){$seenReturns[$key][]=$a;continue;}
                if(!isset($payments[$key])&&!isset($compPayments[$key]))throw SifException::conflict('Foreign correction receipt');
                $allocations[$key][]=$a;
            }
        }
        foreach($invoiceIds as $f){
            if(isset($rectified['documents'][$f]))continue;
            $invoice=$q($db,"SELECT UUID_FACTURA,TOTAL,ESTAT_FACTURA,TIPUS_FACTURA,TIPUS_SERIE,
                (SELECT MIN(FISCAL_ORDER) FROM factura_registres WHERE UUID_FACTURA=factura.UUID_FACTURA AND TIPUS_REGISTRE='ALTA') AS ISSUE_ORDER
                FROM factura WHERE UUID_FACTURA=?".$suffix,[$f],1)[0]??null;
            $rel=$q($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,IDPAG FROM fact_rels WHERE UUID_FACTURA=? ORDER BY SOURCE_TYPE,SOURCE_ID LIMIT 501'.$suffix,[$f]);
            $rows=$q($db,'SELECT ID,SOURCE_TYPE,SOURCE_ID,TOTAL,DESC_IMPORT FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 501'.$suffix,[$f]);
            if(!$invoice||!in_array($invoice['ESTAT_FACTURA'],['ISSUED','RECTIFIED'],true)||$invoice['TIPUS_FACTURA']!=='F1'||$invoice['TIPUS_SERIE']!=='A'||(int)$invoice['ISSUE_ORDER']<1
                ||!ManualLinkedSettlementReader::invoiceGraphMatches($scope,$packId,$rel,$rows,$invoice['TOTAL'])
                ||($invoice['ESTAT_FACTURA']==='RECTIFIED'&&empty($rectified['roots'][$f]))
                )
                throw SifException::conflict('Prior fiscal invoice no longer available for historical assignment');
            $creditRows=$q($db,'SELECT * FROM credit_balance WHERE UUID_FACTURA_ORIGEN=? OR UUID_FACTURA_RECTIFICATIVA=? ORDER BY UUID_CREDIT LIMIT 501'.$suffix,[$f,$f]);
            // CREDIT_CREATE has no UUID_PAYMENT. The proven native credit
            // graph, not the mere existence of a credit, is the exception.
            $foreignMoves=$q($db,'SELECT UUID_MOVEMENT,MOVEMENT_TYPE,UUID_CREDIT,UUID_FACTURA,UUID_PAYMENT FROM '.Links::fiscalSource($db).' WHERE UUID_FACTURA=? AND (UUID_PAYMENT IS NULL OR UUID_PAYMENT NOT IN ('.implode(',',array_fill(0,count($allPaymentIds),'?')).')) ORDER BY UUID_MOVEMENT LIMIT 501',[$f,...$allPaymentIds]);
            ManualHistoricalCreditExit::assertInvoiceContext($f,$creditRows,$foreignMoves,$consumption,$rectified['roots'][$f]??[]);
            $frozen=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$f);
            $invoices[$f]=['net_cents'=>Money::cents($invoice['TOTAL']),'issue_order'=>(int)$invoice['ISSUE_ORDER'],
                'recipient'=>\Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository::billingIdentity($frozen['payload']['billing'])];
            if(isset($rectified['roots'][$f]))$invoices[$f]['rectifications']=$rectified['roots'][$f];
            foreach($rows as $line)if(in_array($line['SOURCE_TYPE'],['INSCRIPCIO','ENROLLMENT'],true)){
                $n=$invoice['TOTAL'];
                if($scope['kind']!=='CURS'){
                    $link=$q($db,'SELECT LINKED_AMOUNT FROM operation_line_invoice_link WHERE FACTURA_LINE_ID=? LIMIT 2'.$suffix,[$line['ID']],1);
                    if(count($link)!==1)throw SifException::conflict('Historical shared net line unavailable');
                    $n=$link[0]['LINKED_AMOUNT'];
                }
                $lines[(int)$line['ID']]=['uuid_factura'=>$f,'id_insc'=>(int)$line['SOURCE_ID'],'net_cents'=>Money::cents($n)];
            }
            foreach($q($db,'SELECT UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_FACTURA=? ORDER BY UUID_PAYMENT,ID LIMIT 501'.$suffix,[$f]) as $a){
                if(isset($returnPayments[$a['UUID_PAYMENT']])){
                    $key=$a['UUID_PAYMENT'];
                    $seenReturns[$key][]=$a;continue;
                }
                if(!isset($payments[$a['UUID_PAYMENT']])&&!isset($compPayments[$a['UUID_PAYMENT']]))throw SifException::conflict('Foreign invoice receipt');
                $allocations[$a['UUID_PAYMENT']][]=$a;
            }
        }
        foreach($returnPayments as $key=>$entry){
            $actual=$seenReturns[$key]??[];usort($actual,static fn($a,$b)=>strcmp($a['UUID_FACTURA'],$b['UUID_FACTURA']));
            if($actual!==$entry['allocations'])throw SifException::conflict('Historical refund invoice outside purchase or assignment changed');
        }
        // No hidden allocation to another fiscal family.
        foreach($payments+$compPayments as $p=>$payment){
            $actual=$q($db,'SELECT UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID LIMIT 501'.$suffix,[$p]);
            $expected=$allocations[$p]??[];usort($expected,static fn($a,$b)=>strcmp($a['UUID_FACTURA'],$b['UUID_FACTURA']));
            if(isset($mixedCash[$p])){
                $complete=array_map(static fn($a)=>self::allocationIdentity($a),$mixedCash[$p]['full_receipt_proof']['allocations']);
                $local=array_map(static fn($a)=>self::allocationIdentity($a),$mixedCash[$p]['local_allocations']);
                if($actual!==$complete||$expected!==$local)throw SifException::conflict('Mixed original receipt assignments changed');
            }elseif($actual!==$expected)throw SifException::conflict('Original payment has foreign fiscal assignment');
        }
        $compRecovery=$compSelected?HistoricalCompensationFiscalAttribution::recoveryForPayment($db,$uuid):null;
        if($compRecovery!==null){
            $raw=$allocations[$uuid]??[];
            if(ManualWorkspaceHistoricalReceiptCommand::allocations($raw)!==$compRecovery['before'])
                throw SifException::conflict('Original compensation allocation changed');
            foreach($compRecovery['append'] as $a){
                if(!isset($invoices[$a['uuid_factura']]))
                    throw SifException::conflict('Historical compensation recovery must stay inside its original fiscal family');
                if(!empty($invoices[$a['uuid_factura']]['rectifications']))
                    ManualHistoricalRectifiedContext::assertOriginalAllocation($db,$a['uuid_factura'],$uuid,$a['amount_cents'],$locked,'COMPENSATION');
                $allocations[$uuid][]=['UUID_PAYMENT'=>$uuid,'UUID_FACTURA'=>$a['uuid_factura'],
                    'IMPORT_ASSIGNAT'=>Money::money($a['amount_cents']),'TIPUS_ASSIGNACIO'=>'CREDIT_COMPENSATION'];
            }
        }
        // Consumed receipts can only recover an already frozen fiscal pointer.
        // Independent, untouched sibling receipts may be assigned normally.
        // Compare original receipt totals separately from current WEB balances.
        $originalPaid=$consumption===null?$paid:ManualHistoricalConsumptionGraph::originalPaid($consumption,$paid);
        foreach($invoices as $f=>&$invoice)if(!empty($invoice['rectifications'])){
            $bound=[];$assigned=[];
            foreach($lots as $lot)if($lot['UUID_FACTURA']===$f)$bound[$lot['UUID_PAYMENT']]=($bound[$lot['UUID_PAYMENT']]??0)+Money::cents($lot['IMPORT']);
            foreach($allocations as $payment=>$rows)foreach($rows as $a)if($a['UUID_FACTURA']===$f)
                $assigned[$payment]=($assigned[$payment]??0)+Money::cents($a['IMPORT_ASSIGNAT']);
            foreach($bound as $payment=>$total)if($total>($assigned[$payment]??0)){
                $missing=$total-($assigned[$payment]??0);
                ManualHistoricalRectifiedContext::assertOriginalAllocation($db,$f,$payment,$missing,$locked);
                $invoice['rectified_recovery'][$payment]=$missing;
            }
        }
        unset($invoice);
        $family=self::reconcile($payments+$compPayments,$lots,$allocations,$originalPaid,$lines,$invoices,$mixedCash);
        if($consumption!==null){
            if($ackOnly)throw SifException::conflict('Historical consumption requires separate callback owner');
            ManualHistoricalConsumptionGraph::assertUnlinkedRootsUntouched($consumption,$family['unlinked']);
        }
        if(Money::cents($family['fiscal_total'])>Money::cents($scope['net'])){
            if($rectified['documents']===[])throw SifException::conflict('Historical fiscal coverage exceeds purchase');
            // A later fiscal reduction may coexist with a lower WEB price.
            // In that case recover only already-linked original movements;
            // allocating a previously free lot would need the net owner.
            $family['existing_only']=true;
        }
        foreach($webRows as $row){
            $ref=trim((string)$row['FACTURA_RELACIONADA']);
            if(!in_array($ref,['','0'],true)){
                $match=$q($db,"SELECT DISTINCT UUID_FACTURA FROM fact_rels WHERE SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND SOURCE_ID=? AND FACTURA_RELACIONADA=? LIMIT 2".$suffix,[(string)$row['ID'],$ref],2);
                if(count($match)!==1||!isset($invoices[$match[0]['UUID_FACTURA']]))throw SifException::conflict('Unresolved legacy invoice reference');
            }
        }
        $intents=$q($db,"SELECT * FROM redsys_payment_intent WHERE IDPAG=? OR (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID IN ($marks))
            OR (SOURCE_TYPE='INVOICE_COLLECTION' AND JSON_CONTAINS(JSON_EXTRACT(SNAPSHOT_JSON,'$.invoice_collection.members'), JSON_OBJECT('idpag',CAST(? AS UNSIGNED)))=1)
            ORDER BY UUID_INTENT LIMIT 501".$suffix,[$idpag,...$ids,$idpag]);
        $boundExternal=[];$externalOwners=[];
        foreach($payments as $paymentId=>$payment){
            $external=ManualExternalTpvReceipt::fiscalEvidence($db,$payment,$scope);
            if($external!==null)$externalOwners[$paymentId]=$external;
            if(isset($external['prior_intent'])){
                $bound=$external['prior_intent'];
                if(isset($boundExternal[$bound['uuid_intent']]))throw SifException::conflict('Duplicate external TPV intent owner');
                $boundExternal[$bound['uuid_intent']]=['payment'=>$paymentId,'order'=>$bound['order']];
            }
        }
        $retirements=[];$handoff=null;$provenContext=array_fill_keys(array_keys($mixedCash),true);foreach($intents as $i){
            // The authorized bank receipt already owns this exact intention;
            // it does not need a fictional callback or a retirement proof.
            if(isset($boundExternal[$i['UUID_INTENT']])){
                $bound=$boundExternal[$i['UUID_INTENT']];
                if($bound['order']!==$i['DS_ORDER'])throw SifException::conflict('External TPV intention changed');
                if(isset($contextual[$bound['payment']]))$provenContext[$bound['payment']]=true;
                continue;
            }
            // An ACK-only recovery does not claim another attempt or mutate
            // any family money. Other orders remain independently fenced.
            if($ackOnly&&(string)$i['DS_ORDER']!==(string)$payments[$uuid]['DS_ORDER']&&!in_array($i['DS_ORDER'],$contextual,true))continue;
            if($i['SOURCE_TYPE']===InvoicePaymentLinkService::SOURCE){
                // This receipt has its own existing terminal; never claim it
                // as the historical worker handoff. Unproved/other payer
                // link authorizations remain fail-closed.
                $proof=HistoricalSharedInvoiceLinkEvidence::terminal($db,$scope,$i,$invoices,$payments,$lots,$allocations);
                if(!$proof['retired']&&$proof['uuid_payment']===$uuid)
                    throw SifException::conflict('Selected payment already has a native invoice collection terminal');
                if(!$proof['retired']&&isset($contextual[$proof['uuid_payment']])){
                    if(isset($provenContext[$proof['uuid_payment']]))throw SifException::conflict('Duplicate contextual terminal');
                    $provenContext[$proof['uuid_payment']]=true;
                }
                if($proof['retired'])$retirements[]=['uuid_intent'=>$proof['uuid_intent'],'uuid_operation'=>$proof['uuid_operation'],
                    'proof_sha256'=>(new PayloadIdempotencyValidator())->calculateHash($i)];
                continue;
            }
            if($i['STATUS']==='CANCELLED'){$retirements[]=self::retiredProof($db,$scope,$i,$packId);continue;}
            $jobs=$q($db,'SELECT * FROM redsys_callback_queue WHERE UUID_INTENT=? LIMIT 2'.$suffix,[$i['UUID_INTENT']],1);
            // A confirmed CHARGE may already have been materialised before the
            // fiscal terminal failed. Only its own idle incident (or absent
            // job) is eligible; live jobs and foreign attempts remain fenced.
            $target=($payments[$uuid]['METODE']??null)==='REDSYS'&&($payments[$uuid]['DS_ORDER']??null)===$i['DS_ORDER'];
            if($target&&($jobs===[]||in_array($jobs[0]['STATUS']??null,$ackOnly?['INCIDENT','QUEUED','RETRY']:['INCIDENT'],true))){
                if($handoff!==null)throw SifException::conflict('Ambiguous original TPV handoff');
                $n=$q($db,'SELECT * FROM redsys_notifications WHERE DS_ORDER=? LIMIT 2'.$suffix,[$i['DS_ORDER']],1);
            }else{
                self::validateTerminalIntent($i,$jobs,$payments,$invoices);
                $n=$q($db,'SELECT * FROM redsys_notifications WHERE ID=?'.$suffix,[$jobs[0]['NOTIFICATION_ID']],1);
            }
            $signed=$q($db,'SELECT DS_ORDER,PAYLOAD_HASH,IMPORT,RESPONSE_CODE,STATUS FROM redsys_signed_callback_evidence WHERE DS_ORDER=? LIMIT 2'.$suffix,[$i['DS_ORDER']],1);
            if(count($n)!==1||count($signed)!==1)throw SifException::conflict('Original signed TPV evidence missing');
            (new \Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db,$i['DS_ORDER']);
            if($target&&($jobs===[]||in_array($jobs[0]['STATUS']??null,$ackOnly?['INCIDENT','QUEUED','RETRY']:['INCIDENT'],true))){
                $handoff=ManualHistoricalTpvHandoff::proof($scope,$i,$n[0],$signed[0],$payments[$uuid],$jobs[0]??null,$allocations[$uuid]??[],$ackOnly);
                $handoff['family_payment_ids']=array_keys($payments);sort($handoff['family_payment_ids'],SORT_STRING);
                $op=$q($db,'SELECT * FROM commercial_operation WHERE UUID_OPERATION=?'.$suffix,[$handoff['uuid_operation']],1)[0]??null;
                if(!$op)throw SifException::conflict('Original TPV owner missing');
                if($ackOnly){
                    // The commercial operation may point to a prior checkout
                    // for the same contract. Prove that pointer using its own
                    // original snapshot; do not overwrite it for this ACK.
                    $handoff['family_operation_intent_ids']=[];
                    foreach($intents as $other){
                        $frozen=json_decode((string)($other['SNAPSHOT_JSON']??''),true);
                        if(($other['SOURCE_TYPE']??null)===$scope['kind']
                            &&(string)$other['IDPAG']===(string)$idpag
                            &&($frozen['operation']['uuid']??null)===$handoff['uuid_operation']
                            &&($scope['kind']!=='CURS'||(string)$other['SOURCE_ID']===(string)$anchor))
                            $handoff['family_operation_intent_ids'][]=$other['UUID_INTENT'];
                    }
                    sort($handoff['family_operation_intent_ids'],SORT_STRING);
                }
                ManualHistoricalTpvHandoff::assertOperation($handoff,$op,$ackOnly);
                if($scope['kind']==='PACK'&&((string)$i['SOURCE_ID']!==(string)$packId||$op['SOURCE_ID']!=='IDPAG:'.$idpag.'|PACK:'.$packId))throw SifException::conflict('Original TPV pack identity differs');
            }else{
                ManualWorkspaceTpvRecovery::evidence($scope,$i,$n[0],$signed[0],$i['DS_ORDER']);
                if(!isset($family['allocated'][$jobs[0]['UUID_PAYMENT']][$jobs[0]['UUID_FACTURA']]))
                    throw SifException::conflict('Processed TPV lacks its original fiscal allocation');
            }
        }
        if($consumption!==null&&$handoff!==null)throw SifException::conflict('Historical consumption requires separate callback reconciliation');
        if(array_diff_key($contextual,$provenContext)!==[])throw SifException::conflict('Original contextual receipt lacks its native terminal');
        // Oldest unlinked receipt first; a later selection cannot consume a
        // pending fiscal/commercial slice belonging to an earlier receipt.
        if($ackOnly&&($handoff===null||!empty($family['unlinked'][$uuid])
            ||array_sum($family['allocated'][$uuid]??[])!==Money::cents($payments[$uuid]['IMPORT'])))
            throw SifException::conflict('Original TPV already has a terminal or incomplete fiscal coverage');
        foreach($payments as $p=>$unused){
            if($compSelected||$ackOnly||$p===$uuid)break;
            if(!empty($family['unlinked'][$p]))throw SifException::conflict('Reconcile earlier original receipt first');
        }
        $externalTpv=null;
        foreach($payments as $paymentId=>$payment){
            $external=$externalOwners[$paymentId]??null;
            if($external===null&&str_starts_with((string)($payment['IDEMPOTENCY_KEY']??''),ManualExternalTpvInvoiceReceipt::PREFIX)){
                $d=ManualExternalTpvInvoiceReceipt::verified($db,$paymentId);$s=$d['plan']['scope'];
                $members=array_column($s['members'],'id_insc');sort($members,SORT_NUMERIC);
                if(($s['kind']??null)!==$scope['kind']||($s['shared_idpag']??null)!==$scope['idpag']||$members!==$scope['member_ids']
                    ||$d['row']['PROJECTED_AT']===null||!empty($family['unlinked'][$paymentId])
                    ||array_sum($family['allocated'][$paymentId]??[])!==Money::cents($payment['IMPORT']))
                    throw SifException::conflict('Original specialist external receipt requires its own fiscal reconciliation');
                $external=['recipient_nif'=>$d['proof']['recipient_nif'],'proof_sha256'=>$d['row']['PROOF_SHA256'],'authorization'=>$d['row']['UUID_AUTHORIZATION']];
            }
            if($external===null)continue;
            foreach($allocations[$paymentId]??[] as $allocation){
                $header=$q($db,'SELECT BILLING_NIF_CIF FROM factura WHERE UUID_FACTURA=?'.$suffix,[$allocation['UUID_FACTURA']],1)[0]??null;
                if(($header['BILLING_NIF_CIF']??null)!==$external['recipient_nif'])
                    throw SifException::conflict('Original external TPV fiscal recipient differs');
            }
            if($paymentId===$uuid){
                foreach(array_keys($invoices) as $invoiceId){
                    $header=$q($db,'SELECT BILLING_NIF_CIF FROM factura WHERE UUID_FACTURA=?'.$suffix,[$invoiceId],1)[0]??null;
                    if(($header['BILLING_NIF_CIF']??null)!==$external['recipient_nif'])
                        throw SifException::conflict('External TPV cannot be assigned to another fiscal recipient');
                }
                $externalTpv=$external;
            }
        }
        $targetLots=array_values(array_filter($lots,static fn($l)=>$l['UUID_PAYMENT']===$uuid));
        return ['observation'=>$obs,'scope'=>$scope,'payment'=>$compSelected?$compPayments[$uuid]:$payments[$uuid],'payments'=>$payments,'lots'=>$targetLots,
            'all_lots'=>$lots,'family'=>$family,'allocations'=>$allocations,'lines'=>$lines,'invoices'=>$invoices,
            'web_rows'=>$webRows,'rectification_context'=>$rectified,'consumption_graph'=>$consumption,'intents'=>$intents,'retirements'=>$retirements,'tpv_handoff'=>$handoff]+($externalTpv===null?[]:['external_tpv'=>$externalTpv])+($compRecovery===null?[]:['compensation_allocation_plan'=>$compRecovery]);
    }
}





