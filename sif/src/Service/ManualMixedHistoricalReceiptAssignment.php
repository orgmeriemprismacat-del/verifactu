<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository as Links;
use Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository as LotScopes;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Repository\ManualLinkedSettlementReader;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository;

/** One original bank CHARGE, several independently owned ordinary purchases.
 * Discover the whole physical receipt, never the portion selected in a form.
 * No new cash, invoice, WEB payment, or split fiscal recipient is inferred. */
final class ManualMixedHistoricalReceiptAssignment
{
    private static function rows(PDO $db,string $sql,array $args,int $limit=500):array
    { return ManualHistoricalFiscalEvidence::rows($db,$sql,$args,$limit); }

    /** Return null only for a receipt outside this particular owner. */
    public static function candidate(PDO $db,int $anchor,string $reference):?array
    {
        $reference=ManualLinkedSettlementPolicy::request(['mode'=>'EXISTING','reference'=>$reference])['reference'];
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        $matches=[];
        foreach(['reference','ds_order','provider_ref'] as $field){
            $p=$repo->findByExternalReceipt($db,[$field=>$reference],$db->inTransaction());
            if($p!==null)$matches[$p['UUID_PAYMENT']]=$p;
        }
        if(Links::uuid($reference))foreach(self::rows($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=?',[$reference],1) as $p)$matches[$p['UUID_PAYMENT']]=$p;
        if(count($matches)>1)throw SifException::conflict('Original receipt reference ambiguous');
        $p=reset($matches);
        if(!$p||$p['IDPAG']!==null||$p['METODE']!=='TRANSFERENCIA'||$p['DS_ORDER']!==null||$p['TIPUS_MOVIMENT']!=='CHARGE')return null;
        $ids=array_map('intval',array_column(self::rows($db,'SELECT DISTINCT ID_INSC_DESTI FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY ID_INSC_DESTI LIMIT 201',[$p['UUID_PAYMENT']],200),'ID_INSC_DESTI'));
        if(count($ids)<2)return null;
        if($ids[0]<1||!in_array($anchor,$ids,true))throw SifException::conflict('Mixed receipt does not identify selected member');
        return ['payment'=>$p,'ids'=>$ids];
    }

    /** Pure planner shared by preview and the locked writer. Other receipts
     * occupy capacity but only the selected original receipt can be amended. */
    public static function plan(string $uuid,array $payments,array $lots,array $allocations,array $paid,array $lines,array $invoices):array
    {
        if(!isset($payments[$uuid])||($payments[$uuid]['IDPAG']??null)!==null)
            throw SifException::conflict('Mixed original charge missing');
        // Existing fiscal allocations may themselves precede the immutable
        // physical pointer. First derive the complete physical plan without
        // counting the selected allocation twice, then prove the stored
        // allocation is a subset of that exact plan. Never remove a row.
        $otherAllocations=$allocations;unset($otherAllocations[$uuid]);
        $family=ManualHistoricalReceiptFamily::reconcile($payments,$lots,$otherAllocations,$paid,$lines,$invoices);
        foreach($payments as $p=>$receipt){
            if($p===$uuid)continue;
            if(!empty($family['unlinked'][$p]))throw SifException::conflict('Prior receipt requires its own fiscal attribution');
            $local=array_values(array_filter($lots,static fn($l)=>$l['UUID_PAYMENT']===$p));
            ManualWorkspaceHistoricalReceiptCommand::fullyAssignedSibling($receipt['IMPORT'],$allocations[$p]??[],$local);
        }
        $target=array_values(array_filter($lots,static fn($l)=>$l['UUID_PAYMENT']===$uuid));
        if(count(array_unique(array_column($target,'ID_INSC_DESTI')))<2)throw SifException::conflict('Mixed purchase scope not proven');
        $allocated=$allocations[$uuid]??[];
        $already=array_sum(array_map(static fn($a)=>ManualLinkedSettlementPolicy::cents($a['IMPORT_ASSIGNAT']),$allocated));
        // If assignments already cover the receipt, their exact residuals
        // are stronger evidence than the allocation-date FIFO policy. Solve
        // the complete transport matrix and append only a unique partition.
        $bindings=$already===ManualLinkedSettlementPolicy::cents($payments[$uuid]['IMPORT'])
            ?HistoricalReceiptExactPartition::bindings($uuid,$family,$lines,$allocated)
            :ManualHistoricalReceiptFamily::assignExisting($uuid,$family,$lines);
        $target=Links::project($target,$bindings);
        $projected=Links::project($lots,$bindings);
        ManualHistoricalReceiptFamily::reconcile($payments,$projected,$allocations,$paid,$lines,$invoices);
        if($already===ManualLinkedSettlementPolicy::cents($payments[$uuid]['IMPORT'])){
            if($bindings===[])throw SifException::conflict('Original mixed receipt already fully attributed');
            $plan=ManualWorkspaceHistoricalReceiptCommand::fullyAssignedSibling($payments[$uuid]['IMPORT'],$allocated,$target);
        }else $plan=ManualWorkspaceHistoricalReceiptCommand::plan($payments[$uuid]['IMPORT'],$allocated,$target,true);
        $recipient=null;
        foreach($plan['after'] as $a){
            $identity=$invoices[$a['uuid_factura']]['recipient']??null;
            if($identity===null||($recipient!==null&&$identity!==$recipient))throw SifException::conflict('Mixed receipt crosses fiscal recipients');
            $recipient=$identity;
        }
        return ['bindings'=>$bindings,'plan'=>$plan];
    }

    public static function prepare(PDO $db,PDO $web,int $anchor,string $reference,?array $lockedIds):?array
    {
        $candidate=self::candidate($db,$anchor,$reference);
        if($candidate===null)return null;
        $ids=$candidate['ids'];$p=$candidate['payment'];$uuid=$p['UUID_PAYMENT'];
        $locked=$lockedIds!==null;
        if($locked&&(!$db->inTransaction()||$lockedIds!==$ids))throw SifException::conflict('Mixed receipt member scope changed');
        if($p['ESTAT']!=='CONFIRMED'||!preg_match('/^[a-f0-9]{64}$/D',(string)$p['PAYLOAD_HASH']))throw SifException::conflict('Original mixed bank receipt not confirmed');
        $suffix=$locked?' FOR UPDATE':'';
        $q=static fn(string $sql,array $args,int $limit=500)=>self::rows($db,$sql.$suffix,$args,$limit);
        $reader=new ManualLinkedSettlementReader();
        $scopes=[];$webRows=[];$paid=[];$invoiceOwners=[];$editions=[];$idpags=[];$intents=[];
        foreach($ids as $id){
            $o=$locked?$reader->readLockedCourse($web,$db,$id,['mode'=>'NONE']):$reader->read($web,$db,$id,['mode'=>'NONE'],true);
            $s=$o['scope'];$idpag=$s['idpag'];
            if($s['kind']!=='CURS'||$s['member_ids']!==[$id]||isset($idpags[$idpag]))throw SifException::conflict('Mixed receipt requires independent ordinary purchases');
            $idpags[$idpag]=$id;$scopes[$id]=$s;
            $w=self::rows($web,"SELECT ID,IDPAG,CAST(PAGAMENT AS CHAR) AS PAID,FACTURA_RELACIONADA,`ANY`,MES,CURS,TIPUS_DESC,USOC_PAYMENT_MODEL,DATA_BAIXA FROM inscripcions WHERE ID=?",[$id],1)[0]??null;
            if(!$w||(int)$w['IDPAG']!==$idpag||$s['paid']!==$w['PAID']||!in_array((string)$w['DATA_BAIXA'],['','0000-00-00','0000-00-00 00:00:00'],true)
                ||(int)$w['TIPUS_DESC']===4||trim((string)$w['USOC_PAYMENT_MODEL'])!=='')throw SifException::conflict('Mixed WEB purchase changed or requires specialized owner');
            $webRows[]=$w;$paid[$id]=$w['PAID'];$editions[]=$w['ANY'].':'.$w['MES'].':'.$w['CURS'];
            foreach($o['related_invoice_ids'] as $f){
                if(isset($invoiceOwners[$f]))throw SifException::conflict('Mixed grouped document requires native grouped owner');
                $invoiceOwners[$f]=$id;
            }
            // Other card receipts are capacity evidence only after their
            // original terminal has been proven; never retire a live order.
            foreach($q("SELECT * FROM redsys_payment_intent WHERE (IDPAG=? OR (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=?)
                OR (SOURCE_TYPE='INVOICE_COLLECTION' AND JSON_CONTAINS(JSON_EXTRACT(SNAPSHOT_JSON,'$.invoice_collection.members'), JSON_OBJECT('idpag',CAST(? AS UNSIGNED)))=1))
                ORDER BY UUID_INTENT LIMIT 501",[$idpag,(string)$id,$idpag]) as $intent){
                if(isset($intents[$intent['UUID_INTENT']]))throw SifException::conflict('Mixed purchase has a wider TPV authorization');
                $intents[$intent['UUID_INTENT']]=['id'=>$id,'intent'=>$intent];
            }
        }
        if($invoiceOwners===[])throw SifException::conflict('Mixed receipt has no existing fiscal coverage');
        ksort($invoiceOwners,SORT_STRING);
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $raw=$q("SELECT * FROM enrollment_fund_movement WHERE ID_INSC_DESTI IN ($marks) OR ID_INSC_ORIGEN IN ($marks) ORDER BY UUID_MOVEMENT LIMIT 501",[...$ids,...$ids]);
        // A selected, already fully assigned mixed receipt may have an old
        // physical CONSUMES edge with a missing slice identity. This is a
        // metadata-only terminal, never the ordinary assignment writer.
        if(LotScopes::installed($db)&&$q("SELECT p.ID FROM enrollment_fund_movement_provenance p
            JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=p.UUID_SOURCE_MOVEMENT
            WHERE m.UUID_PAYMENT=? AND p.RELATION_TYPE='CONSUMES' AND p.SOURCE_FISCAL_LINE_ID IS NULL
            AND EXISTS (SELECT 1 FROM historical_fund_fiscal_slice s WHERE s.UUID_MOVEMENT=m.UUID_MOVEMENT) LIMIT 1",[$uuid],1)!==[]){
            $lots=self::rows($db,"SELECT * FROM ".Links::fiscalSource($db)." WHERE ID_INSC_DESTI IN ($marks)
                OR ID_INSC_ORIGEN IN ($marks) ORDER BY UUID_MOVEMENT,ID_FACTURA_LINIA LIMIT 501",[...$ids,...$ids]);
            $history=ManualHistoricalConsumptionGraph::observe($db,$lots,$ids,$locked);
            $pending=LotScopes::pendingConsumptionScopes($db,$history['graph'],$uuid,$ids);
            if($pending!==[]){
                $own=!$db->inTransaction();
                if($own&&!$db->beginTransaction())throw SifException::unavailable('Mixed historical consumption observation unavailable');
                try{
                    $proof=RefundRegistrationMonetaryLineage::inspectExternalHistoricalCashReceipt($db,$uuid);
                    if($proof['receipt']!==$p)throw SifException::conflict('Mixed original consumption receipt changed');
                    $ref=trim((string)$p['REFERENCIA_BANCARIA']);
                    $claims=$q('SELECT RECEIPT_KEY,UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY IN (?,?) ORDER BY RECEIPT_KEY',
                        ['BANK_REFERENCE|'.$ref,'BANK_REF|'.$ref],2);
                    if($ref===''||$claims===[]||array_unique(array_column($claims,'UUID_PAYMENT'))!==[$uuid])
                        throw SifException::conflict('Mixed original consumption receipt lacks its bank claim');
                    $target=array_values(array_filter($history['lots'],static fn($l)=>$l['UUID_PAYMENT']===$uuid));
                    $plan=ManualWorkspaceHistoricalReceiptCommand::plan($p['IMPORT'],$proof['allocations'],$target,false,true);
                    if($plan['append']!==[]||$plan['before']!==$plan['after'])
                        throw SifException::conflict('Mixed consumption must already be fully assigned');
                    $covered=[];
                    foreach($target as $l){
                        $f=$l['UUID_FACTURA'];$id=(int)$l['ID_INSC_DESTI'];
                        if(($invoiceOwners[$f]??null)!==$id)throw SifException::conflict('Mixed original consumption fiscal owner differs');
                        $covered[$f]=true;
                    }
                    $frozen=[];
                    foreach(array_keys($covered) as $f){
                        $doc=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$f);
                        $frozen[$f]=$doc['record']['hash'];
                        if(!CourseReceiptOwnershipJournal::sha($frozen[$f]))throw SifException::conflict('Mixed original fiscal snapshot missing');
                    }
                    // Verify current WEB totals against the real closed graph;
                    // a pending credit or unexplained consumption is not a debit permit.
                    $originalPaid=ManualHistoricalConsumptionGraph::originalPaid($history['graph'],$paid);
                    $scope=['kind'=>'MIXED_ORDINARY','member_ids'=>$ids,'idpags'=>array_keys($idpags),'editions'=>$editions,'purchases'=>array_values($scopes),
                        'net'=>ManualLinkedSettlementPolicy::money(array_sum(array_map(static fn($s)=>ManualLinkedSettlementPolicy::cents($s['net']),$scopes))),
                        'paid'=>ManualLinkedSettlementPolicy::money(array_sum(array_map([ManualLinkedSettlementPolicy::class,'cents'],$paid)))];
                    $hash=new PayloadIdempotencyValidator();
                    $fingerprint=$hash->calculateHash([$scope,$webRows,$raw,$history,$proof,$claims,$frozen,$originalPaid,$plan,$pending]);
                    return ['scope'=>$scope,'uuid_payment'=>$uuid,'payment_hash'=>$p['PAYLOAD_HASH'],'amount'=>$p['IMPORT'],
                        'plan'=>$plan,'bindings'=>[],'fingerprint'=>$fingerprint,'web_paid'=>$webRows,
                        'consumption_graph_sha256'=>$hash->calculateHash($history['graph']),'tpv_handoff'=>null,
                        'consumption_scopes'=>$pending,'scope_only'=>true];
                }finally{if($own&&$db->inTransaction()&&!$db->rollBack())throw SifException::unavailable('Mixed historical consumption observation not closed');}
            }
        }
        $payments=[];$all=[];$allocation=[];$rawByUuid=[];$cardReceipts=[];
        foreach($raw as $lot){
            $u=$lot['UUID_MOVEMENT'];$pay=$lot['UUID_PAYMENT'];$id=(int)$lot['ID_INSC_DESTI'];
            if(!Links::uuid($u)||!Links::uuid($pay)||isset($rawByUuid[$u])||!isset($scopes[$id])||$lot['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'
                ||$lot['ID_INSC_ORIGEN']!==null||$lot['UUID_CREDIT']!==null||$lot['REVERSES_UUID_MOVEMENT']!==null||$lot['SOURCE_UUID_FACTURA']!==null||$lot['DESTINATION_UUID_FACTURA']!==null
                ||$q('SELECT UUID_MOVEMENT FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=? OR UUID_MOVEMENT=? LIMIT 1',[$u,$u],1)!==[]
                ||$q('SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1',[$u],1)!==[])
                throw SifException::conflict('Mixed receipt has consumed or nonoriginal funds');
            if($locked&&$pay===$uuid){
                if(LateDiscountFamilyReservedLotFence::isReserved($db,$u))throw SifException::conflict('Mixed original lot is reserved');
                $meta=$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='pending_refund_lot'");
                if(!$meta)throw SifException::unavailable('Mixed original reservation authority unavailable');
                if((int)$meta->fetchColumn()===1&&$q('SELECT case_id FROM pending_refund_lot WHERE lot_uuid=? AND reserved_cents>0 LIMIT 1',[$u],1)!==[])
                    throw SifException::conflict('Mixed original lot has refund reservation');
            }
            $rawByUuid[$u]=$lot;$all[$pay]=true;
        }
        // Every payment in the affected ordinary families must be visible,
        // including a receipt with no physical roots (which is not attributable).
        $marksPag=implode(',',array_fill(0,count($idpags),'?'));
        foreach($q("SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG IN ($marksPag) ORDER BY UUID_PAYMENT LIMIT 501",array_keys($idpags)) as $r)$all[$r['UUID_PAYMENT']]=true;
        ksort($all,SORT_STRING);
        foreach($all as $pay=>$unused){
            $r=$q('SELECT * FROM payment_transaction WHERE UUID_PAYMENT=?',[$pay],1)[0]??null;
            if(!$r||$r['ESTAT']!=='CONFIRMED'||$r['TIPUS_MOVIMENT']!=='CHARGE'||!in_array($r['METODE'],['TRANSFERENCIA','REDSYS'],true)
                ||($r['METODE']==='TRANSFERENCIA'&&$r['DS_ORDER']!==null)
                ||!preg_match('/^[a-f0-9]{64}$/D',(string)$r['PAYLOAD_HASH'])
                ||($r['IDPAG']!==null&&!isset($idpags[(int)$r['IDPAG']]))
                ||$q('SELECT UUID_CREDIT FROM credit_balance WHERE SOURCE_ID=? LIMIT 1',[$pay],1)!==[])
                throw SifException::conflict('Mixed family contains a receipt requiring its native owner');
            if($r['METODE']==='TRANSFERENCIA'){
                $ref=trim((string)$r['REFERENCIA_BANCARIA']);
                $claims=$q('SELECT RECEIPT_KEY,UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY IN (?,?) ORDER BY RECEIPT_KEY',['BANK_REFERENCE|'.$ref,'BANK_REF|'.$ref],2);
                if($ref===''||$claims===[]||array_unique(array_column($claims,'UUID_PAYMENT'))!==[$pay])throw SifException::conflict('Mixed receipt bank identity not proven');
            }else{
                $order=$r['DS_ORDER'];
                if(!is_string($order)||$order===''||isset($cardReceipts[$order])||
                    $q('SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY=?',['DS_ORDER|'.$order],1)!==[['UUID_PAYMENT'=>$pay]])
                    throw SifException::conflict('Previous TPV receipt lacks its original claim');
                $cardReceipts[$order]=$pay;
            }
            foreach($q('SELECT UUID_MOVEMENT,ID_INSC_DESTI FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY UUID_MOVEMENT LIMIT 501',[$pay]) as $lot){
                if(!isset($rawByUuid[$lot['UUID_MOVEMENT']])||($r['IDPAG']!==null&&$idpags[(int)$r['IDPAG']]!==(int)$lot['ID_INSC_DESTI']))
                    throw SifException::conflict('Mixed family has funds outside the locked purchase scope');
            }
            $payments[$pay]=$r;
            $allocation[$pay]=$q('SELECT UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA,ID LIMIT 501',[$pay]);
        }
        if(($payments[$uuid]??null)!==$p)throw SifException::conflict('Mixed original receipt changed');
        $lots=self::rows($db,"SELECT * FROM ".Links::fiscalSource($db)." WHERE ID_INSC_DESTI IN ($marks) OR ID_INSC_ORIGEN IN ($marks) ORDER BY UUID_MOVEMENT,ID_FACTURA_LINIA LIMIT 501",[...$ids,...$ids]);
        $lines=[];$invoices=[];$net=array_fill_keys($ids,0);
        foreach($invoiceOwners as $f=>$id){
            $invoice=$q("SELECT UUID_FACTURA,TOTAL,ESTAT_FACTURA,TIPUS_FACTURA,TIPUS_SERIE FROM factura WHERE UUID_FACTURA=?",[$f],1)[0]??null;
            $r=$q('SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,IDPAG FROM fact_rels WHERE UUID_FACTURA=? ORDER BY SOURCE_TYPE,SOURCE_ID LIMIT 501',[$f]);
            $l=$q('SELECT ID,SOURCE_TYPE,SOURCE_ID,TOTAL,DESC_IMPORT FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 501',[$f]);
            $alta=$q("SELECT FISCAL_ORDER FROM factura_registres WHERE UUID_FACTURA=? AND TIPUS_REGISTRE='ALTA' LIMIT 2",[$f],1);
            if(!$invoice||$invoice['TIPUS_FACTURA']!=='F1'||$invoice['TIPUS_SERIE']!=='A'||$invoice['ESTAT_FACTURA']!=='ISSUED'||count($alta)!==1||(int)$alta[0]['FISCAL_ORDER']<1
                ||!ManualLinkedSettlementReader::invoiceGraphMatches($scopes[$id],null,$r,$l,$invoice['TOTAL'])
                ||$q('SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? OR UUID_FACTURA_RECTIFICATIVA=? LIMIT 1',[$f,$f],1)!==[]
                ||$q('SELECT UUID_CREDIT FROM credit_balance WHERE UUID_FACTURA_ORIGEN=? OR UUID_FACTURA_RECTIFICATIVA=? LIMIT 1',[$f,$f],1)!==[])
                throw SifException::conflict('Mixed receipt fiscal document requires specialist reconciliation');
            $products=array_values(array_filter($l,static fn($x)=>in_array($x['SOURCE_TYPE'],['INSCRIPCIO','ENROLLMENT'],true)));
            if(count($products)!==1)throw SifException::conflict('Mixed receipt fiscal line ambiguous');
            $frozen=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$f);
            $cents=ManualLinkedSettlementPolicy::cents($invoice['TOTAL']);$net[$id]+=$cents;
            $invoices[$f]=['net_cents'=>$cents,'issue_order'=>(int)$alta[0]['FISCAL_ORDER'],'recipient'=>SharedInstallmentCommercialCoverageRepository::billingIdentity($frozen['payload']['billing'])];
            $lines[(int)$products[0]['ID']]=['uuid_factura'=>$f,'id_insc'=>$id,'net_cents'=>$cents];
            foreach($q('SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA=? ORDER BY UUID_PAYMENT LIMIT 501',[$f]) as $a)
                if(!isset($payments[$a['UUID_PAYMENT']]))throw SifException::conflict('Foreign invoice allocation outside mixed scope');
            foreach($q('SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_FACTURA=? ORDER BY UUID_MOVEMENT LIMIT 501',[$f]) as $m)
                if(!isset($rawByUuid[$m['UUID_MOVEMENT']]))throw SifException::conflict('Foreign invoice movement outside mixed scope');
            foreach(self::rows($db,'SELECT UUID_MOVEMENT,ID_INSC_DESTI FROM '.Links::fiscalSource($db).' WHERE UUID_FACTURA=? ORDER BY UUID_MOVEMENT LIMIT 501',[$f]) as $m)
                if(!isset($rawByUuid[$m['UUID_MOVEMENT']])||(int)$m['ID_INSC_DESTI']!==$id)
                    throw SifException::conflict('Foreign fiscal attribution outside mixed scope');
        }
        foreach($net as $id=>$n)if($n>ManualLinkedSettlementPolicy::cents($scopes[$id]['net']))throw SifException::conflict('Mixed fiscal coverage exceeds original purchase');
        foreach($webRows as $w){
            $ref=trim((string)$w['FACTURA_RELACIONADA']);
            if(!in_array($ref,['','0'],true)){
                $r=$q("SELECT DISTINCT UUID_FACTURA FROM fact_rels WHERE SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND SOURCE_ID=? AND FACTURA_RELACIONADA=? LIMIT 2",[(string)$w['ID'],$ref],2);
                if(count($r)!==1||($invoiceOwners[$r[0]['UUID_FACTURA']]??null)!==(int)$w['ID'])throw SifException::conflict('Mixed original WEB fiscal reference unresolved');
            }
        }
        $proven=[];
        foreach($intents as $i){
            $intent=$i['intent'];$order=$intent['DS_ORDER'];$id=$i['id'];$scope=$scopes[$id];
            if($intent['SOURCE_TYPE']===InvoicePaymentLinkService::SOURCE){
                $localInvoices=array_intersect_key($invoices,array_filter($invoiceOwners,static fn($owner)=>$owner===$id));
                $proof=HistoricalSharedInvoiceLinkEvidence::terminal($db,$scope,$intent,$localInvoices,$payments,$lots,$allocation);
                if($proof['retired'])continue;
                $pay=$proof['uuid_payment'];
            }else{
                if($intent['SOURCE_TYPE']!=='CURS')throw SifException::conflict('Previous specialized TPV requires its own owner');
                $jobs=$q('SELECT * FROM redsys_callback_queue WHERE UUID_INTENT=? LIMIT 2',[$intent['UUID_INTENT']],1);
                ManualHistoricalReceiptFamily::validateTerminalIntent($intent,$jobs,$payments,$invoices);
                $job=$jobs[0];$pay=$job['UUID_PAYMENT'];
                if(($invoiceOwners[$job['UUID_FACTURA']]??null)!==$id)throw SifException::conflict('Previous TPV invoice belongs to another purchase');
                $note=$q('SELECT * FROM redsys_notifications WHERE ID=?',[$job['NOTIFICATION_ID']],1)[0]??null;
                $signed=$q('SELECT DS_ORDER,PAYLOAD_HASH,IMPORT,RESPONSE_CODE,STATUS FROM redsys_signed_callback_evidence WHERE BINARY DS_ORDER=BINARY ? LIMIT 2',[$order],1)[0]??null;
                if(!$note||!$signed)throw SifException::conflict('Previous TPV lacks signed proof');
                (new \Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db,$order);
                ManualWorkspaceTpvRecovery::evidence($scope,$intent,$note,$signed,$order);
            }
            if(($cardReceipts[$order]??null)!==$pay||isset($proven[$order]))
                throw SifException::conflict('Previous TPV receipt terminal differs');
            $proven[$order]=$pay;
        }
        if(array_diff_key($cardReceipts,$proven)!==[])throw SifException::conflict('Previous TPV receipt lacks native terminal');
        $result=self::plan($uuid,$payments,$lots,$allocation,$paid,$lines,$invoices);
        $scope=['kind'=>'MIXED_ORDINARY','member_ids'=>$ids,'idpags'=>array_keys($idpags),'editions'=>$editions,'purchases'=>array_values($scopes),
            'net'=>ManualLinkedSettlementPolicy::money(array_sum(array_map(static fn($s)=>ManualLinkedSettlementPolicy::cents($s['net']),$scopes))),
            'paid'=>ManualLinkedSettlementPolicy::money(array_sum(array_map([ManualLinkedSettlementPolicy::class,'cents'],$paid)))];
        $fingerprint=(new PayloadIdempotencyValidator())->calculateHash([$scope,$webRows,$payments,$raw,$lots,$allocation,$lines,$invoices,$intents,$proven,$result]);
        return ['scope'=>$scope,'uuid_payment'=>$uuid,'payment_hash'=>$p['PAYLOAD_HASH'],'amount'=>$p['IMPORT'],
            'plan'=>$result['plan'],'bindings'=>$result['bindings'],'fingerprint'=>$fingerprint,'web_paid'=>$webRows,'consumption_graph_sha256'=>null,'tpv_handoff'=>null];
    }
}
