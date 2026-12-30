<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\ManualLinkedSettlementReader;
use Prisma\Sif\Repository\ManualSharedGlobalInvoiceScopeRepository;
use Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository;
use Prisma\Sif\Repository\SharedReceiptFundCoverageRepository;

/** Fully covered native PACK/GRUP original fiscal family. Never choose a
 * fiscal owner from the browser, share a quota with USOC, or infer historic
 * funds from the WEB balance. */
final class SharedInvoicePaymentLinkScope
{
    public static function isShared(array $scope):bool{return in_array($scope['kind']??null,['PACK','GRUP'],true);}

    public static function discover(PDO $db,string $invoice):?array
    {
        $owners=InvoicePaymentLinkService::rows($db,"SELECT DISTINCT co.UUID_OPERATION,co.SOURCE_TYPE,co.SOURCE_ID
            FROM commercial_operation co JOIN commercial_operation_line col ON col.UUID_OPERATION=co.UUID_OPERATION
            JOIN operation_line_invoice_link oil ON oil.UUID_LINE=col.UUID_LINE
            JOIN factura_linia fl ON fl.ID=oil.FACTURA_LINE_ID
            WHERE fl.UUID_FACTURA=?",[$invoice]);
        $shared=array_values(array_filter($owners,static fn($r)=>in_array($r['SOURCE_TYPE'],['PACK_PAYMENT','GRUP_INVOICE'],true)));
        if($shared===[])return null;
        if(count($owners)!==1)throw SifException::conflict('Ambiguous shared invoice operation');
        $owner=$shared[0];$kind=$owner['SOURCE_TYPE']==='PACK_PAYMENT'?'PACK':'GRUP';
        $pattern=$kind==='PACK'?'/^IDPAG:([1-9][0-9]{0,9})\\|PACK:[1-9][0-9]*$/D':'/^IDPAG:([1-9][0-9]{0,9})$/D';
        if(!preg_match($pattern,$owner['SOURCE_ID'],$m)||(int)$m[1]>2147483647)
            throw SifException::conflict('Invalid shared commercial origin');
        $operation=$owner['UUID_OPERATION'];$idpag=(int)$m[1];
        $rows=InvoicePaymentLinkService::rows($db,'SELECT SNAPSHOT_JSON FROM commercial_operation_line WHERE UUID_OPERATION=? ORDER BY ORDRE LIMIT 101',[$operation]);
        $ids=[];
        foreach($rows as $r){
            $s=json_decode($r['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            $id=(string)($s['source_id']??'');
            if(($s['source_type']??null)!=='INSCRIPCIO'||!preg_match('/^[1-9][0-9]{0,9}$/D',$id)||(int)$id>2147483647||isset($ids[(int)$id]))
                throw SifException::conflict('Invalid shared commercial member');
            $ids[(int)$id]=true;
        }
        if(count($ids)<2||count($ids)>100)throw SifException::conflict('Invalid shared member count');
        $ids=array_keys($ids);sort($ids,SORT_NUMERIC);
        return ['kind'=>$kind,'uuid_operation'=>$operation,'shared_idpag'=>$idpag,'ids'=>$ids];
    }

    public static function root(PDO $db,string $invoice,array $identity):string
    {
        $op=InvoicePaymentLinkService::one($db,'SELECT UUID_FACTURA FROM commercial_operation WHERE UUID_OPERATION=?'.($db->inTransaction()?' FOR UPDATE':''),[$identity['uuid_operation']]);
        $root=$op['UUID_FACTURA']??null;
        if(!is_string($root)||self::discover($db,$root)!==$identity)
            throw SifException::conflict('Shared primary invoice missing or foreign');
        return $root;
    }

    /** Original receipt fully belongs to the same fiscal family. */
    public static function assertReceiptAllocations(array $alloc,array $invoices,string $amount):void
    {
        $sum=0;$seen=[];
        foreach($alloc as $a){
            $f=$a['UUID_FACTURA']??null;$cents=ManualLinkedSettlementPolicy::cents($a['IMPORT_ASSIGNAT']??null);
            if(!in_array($f,$invoices,true)||isset($seen[$f])||$cents<=0
                ||!in_array($a['TIPUS_ASSIGNACIO']??null,['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true))
                throw SifException::conflict('Shared prior receipt needs original fiscal allocation');
            $seen[$f]=true;$sum+=$cents;
        }
        if($seen===[]||$sum!==ManualLinkedSettlementPolicy::cents($amount))throw SifException::conflict('Shared prior receipt not fully assigned');
    }

    public static function readLocked(PDO $db,PDO $web,string $invoice,array $identity):array
    {
        if(!$db->inTransaction())throw SifException::conflict('Shared invoice requires owning transaction');
        $ids=$identity['ids'];$op=$identity['uuid_operation'];$idpag=$identity['shared_idpag'];
        foreach($ids as $id)(new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$id);
        if(self::discover($db,$invoice)!==$identity)throw SifException::conflict('Shared invoice scope changed');
        $global=(new ManualSharedGlobalInvoiceScopeRepository())->discover($db,$op);
        if(!in_array($invoice,$global['invoices'],true)||$global['enrollment_ids']!==$ids||$global['commercial_enrollment_ids']!==$ids)
            throw SifException::conflict('Shared link requires one complete fiscal family');
        try{$observed=(new ManualLinkedSettlementReader())->readLockedShared($web,$db,$ids[0],['mode'=>'NONE'],$ids,$invoice);}
        catch(\DomainException|\JsonException $e){throw new SifException('Shared WEB scope requires reconciliation',409,$e);}
        $scope=$observed['scope'];
        $corrections=[];
        foreach($global['invoices'] as $root)if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$root)!==null){
            $a=(new \Prisma\Sif\Repository\Uc004MultilineEconomicJournal())->account($db,$root);
            foreach($a['events'] as $event)if($event['kind']==='CORRECTION')$corrections[$event['uuid']]=true;
        }
        $related=array_values(array_filter($observed['related_invoice_ids'],static fn($id)=>!isset($corrections[$id])));
        if($scope['kind']!==$identity['kind']||$scope['idpag']!==$idpag||$related!==$global['invoices'])
            throw SifException::conflict('Shared WEB scope requires reconciliation');
        $f=(new SharedInstallmentCommercialCoverageRepository())->lockForNewInvoice($db,$op,$idpag);
        $fiscal=$f['fiscal'];$issued=$fiscal['issued_coverage'];
        if($fiscal['contract_total']!==$scope['net']||$fiscal['paid_before']!==$scope['paid']||count($issued)<1)
            throw SifException::conflict('Shared link requires complete original coverage');
        $issuedIds=array_column($issued,'uuid_factura');sort($issuedIds,SORT_STRING);
        if($issuedIds!==$global['invoices'])throw SifException::conflict('Shared original fiscal graph changed');
        $multi=count($issued)>1;
        if($multi&&self::root($db,$invoice,$identity)!==$invoice)throw SifException::conflict('Shared link requires canonical original invoice');
        $covered=0;$targets=[];$paidByInvoice=[];
        foreach($issued as $entry){
            $uuid=$entry['uuid_factura'];$covered+=ManualLinkedSettlementPolicy::cents($entry['covered_amount']);
            $head=InvoicePaymentLinkService::one($db,'SELECT EMESA_ABANS_COBRAMENT,TOTAL FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]);
            $native=\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$uuid)!==null;
            if(!$head||(!$native&&$head['TOTAL']!==$entry['covered_amount'])
                ||((!$multi||$entry['covered_amount']!==$entry['allocated_before'])&&(int)$head['EMESA_ABANS_COBRAMENT']!==1))
                throw SifException::conflict('Shared unpaid invoice is not before-payment coverage');
            $targets[]=['uuid_factura'=>$uuid,'amount'=>$entry['covered_amount']];$paidByInvoice[$uuid]=$entry['allocated_before'];
        }
        if($covered!==ManualLinkedSettlementPolicy::cents($scope['net']))throw SifException::conflict('Shared contract has uncovered fiscal amounts');
        if($multi){
            (new PaymentSingleRecipientGuard())->assertLocked($db,['movement_type'=>'CHARGE','allocations'=>$targets]);
            $marks=implode(',',array_fill(0,count($issuedIds),'?'));
            $links=InvoicePaymentLinkService::rows($db,"SELECT UUID_FACTURA FROM invoice_payment_link WHERE UUID_FACTURA IN ($marks) FOR UPDATE",$issuedIds);
            foreach($links as $link)if($link['UUID_FACTURA']!==$invoice)throw SifException::conflict('Shared family has another invoice-link owner');
        }
        $previous=self::priorReceipts($db,$issuedIds,$identity,$scope,($f['recipient_scoped_direct']??false)===true);
        $review=$previous['review'];
        $coverage=(new SharedReceiptFundCoverageRepository())->lockForSettlement($db,$op,$targets,$paidByInvoice);
        // The newly admitted UC088 group may materialize all participants
        // on the same physical fiscal line. Stable member order is required
        // for its signed token scope. Legacy existing token shapes are intact.
        if(($f['recipient_scoped_direct']??false)===true)
            usort($coverage['rows'],static fn(array $a,array $b):int=>$a['id_insc']<=>$b['id_insc']);
        $rows=[];$aggregate=[];
        foreach($coverage['rows'] as $r){
            $id=$r['id_insc'];$paid=ManualLinkedSettlementPolicy::cents($r['paid_before']);
            $net=ManualLinkedSettlementPolicy::cents($r['total']);
            if(!isset($aggregate[$id]))$aggregate[$id]=['net'=>0,'paid'=>0,'line_id'=>$r['invoice_line_id']];
            $aggregate[$id]['net']+=$net;$aggregate[$id]['paid']+=$paid;
            $aggregate[$id]['line_id']=min($aggregate[$id]['line_id'],$r['invoice_line_id']);
        }
        foreach($aggregate as $id=>$a){
            $w=InvoicePaymentLinkService::one($web,'SELECT IDPAG,TIPUS_DESC,USOC_PAYMENT_MODEL,DATA_BAIXA,FACTURA_RELACIONADA,CAST(A_PAGAR AS CHAR) AS A_PAGAR,CAST(PAGAMENT AS CHAR) AS PAGAMENT FROM inscripcions WHERE ID=?',[$id]);
            if(!$w||(int)$w['IDPAG']!==$idpag||(int)$w['TIPUS_DESC']===4||trim((string)$w['USOC_PAYMENT_MODEL'])!==''
                ||!in_array($w['DATA_BAIXA'],[null,'','0000-00-00','0000-00-00 00:00:00'],true)
                ||ManualLinkedSettlementPolicy::cents($w['A_PAGAR'])!==$a['net']
                ||ManualLinkedSettlementPolicy::cents($w['PAGAMENT'])!==$a['paid']||isset($rows[$id]))
                throw SifException::conflict('Shared member contract or quota differs');
            if($multi){
                $ref=trim((string)$w['FACTURA_RELACIONADA']);
                if(!in_array($ref,['','0'],true)){
                    if(!preg_match('/^[1-9][0-9]{0,9}$/D',$ref))throw SifException::conflict('Invalid shared WEB invoice reference');
                    $matched=InvoicePaymentLinkService::rows($db,"SELECT DISTINCT UUID_FACTURA FROM fact_rels WHERE SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') AND SOURCE_ID=? AND FACTURA_RELACIONADA=? LIMIT 2",[(string)$id,$ref]);
                    if(count($matched)!==1||!in_array($matched[0]['UUID_FACTURA'],$issuedIds,true))
                        throw SifException::conflict('Shared WEB original invoice reference differs');
                }
            }
            $paid=$a['paid'];
            $rows[$id]=['id_insc'=>$id,'idpag'=>$idpag,'line_id'=>$a['line_id'],'pending_cents'=>$a['net']-$paid,'bank_review_required'=>$review];
            if($paid>0)$rows[$id]['shared_paid_before_cents']=$paid;
        }
        ksort($rows,SORT_NUMERIC);
        if(array_keys($rows)!==$ids)throw SifException::conflict('Shared fiscal members differ');
        unset($identity['ids']);
        if($previous['ids']!==[])$identity['shared_prior_receipts']=$previous['ids'];
        $allNative=true;foreach($issuedIds as $uuid)if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$uuid)===null)$allNative=false;
        if($allNative)$identity['shared_native']=true;
        if($multi||$allNative){$identity['shared_invoices']=$issued;$identity['shared_lines']=$coverage['rows'];}
        return InvoicePaymentLinkScope::summarize($invoice,array_values($rows))+$identity+['installment_excluded'=>$corrections!==[],'recipient_key'=>$f['recipient_key'],'issue_order'=>$issued[0]['issue_order']];
    }

    /** Verify every existing native receipt and its original immutable owner.
     * A pending, retired or contradictory bank order is never inferred unpaid. */
    private static function priorReceipts(PDO $db,array $invoices,array $identity,array $scope,bool $scoped=false):array
    {
        $op=$identity['uuid_operation'];$idpag=$identity['shared_idpag'];$ids=$identity['ids'];
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $invoiceMarks=implode(',',array_fill(0,count($invoices),'?'));
        $receipts=InvoicePaymentLinkService::rows($db,"SELECT p.* FROM payment_transaction p
            WHERE p.IDPAG=? OR EXISTS(SELECT 1 FROM payment_allocation a WHERE a.UUID_PAYMENT=p.UUID_PAYMENT AND a.UUID_FACTURA IN ($invoiceMarks))
            ORDER BY p.UUID_PAYMENT LIMIT 201 FOR UPDATE",array_merge([$idpag],$invoices));
        if(count($receipts)>200)throw SifException::conflict('Shared receipt family exceeds supported scope');
        $payments=[];$sum=0;$orders=[];$allocatedInvoices=[];$returns=[];
        foreach($receipts as $p){
            $uuid=$p['UUID_PAYMENT'];
            if($p['TIPUS_MOVIMENT']==='REFUND'&&$p['ESTAT']==='CONFIRMED'){
                $alloc=InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$uuid]);
                $returned=0;$memberReturn=0;$seen=[];
                foreach($alloc as $a){
                    $f=$a['UUID_FACTURA'];$amount=ManualLinkedSettlementPolicy::cents($a['IMPORT_ASSIGNAT']);
                    if(!in_array($f,$invoices,true)||isset($seen[$f])||\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$f)===null)
                        throw SifException::conflict('Shared return requires native original attribution');
                    $account=(new \Prisma\Sif\Repository\Uc004MultilineEconomicJournal())->account($db,$f);$event=null;
                    foreach($account['events'] as $candidate)if($candidate['uuid']===$uuid)$event=$candidate;
                    if(($event['kind']??null)!=='REFUND'||$event['amount']!==$amount)
                        throw SifException::conflict('Shared return journal differs from receipt');
                    $seen[$f]=true;$returned+=$amount;
                    foreach($event['refunds'] as $slice)if(str_starts_with($slice['target'],'M:'))$memberReturn+=$slice['amount'];
                }
                if($returned<=0||$returned!==ManualLinkedSettlementPolicy::cents($p['IMPORT']))
                    throw SifException::conflict('Shared return receipt not fully allocated');
                $returns[$uuid]=true;$sum-=$memberReturn;continue;
            }
            if($p['ESTAT']!=='CONFIRMED'||$p['TIPUS_MOVIMENT']!=='CHARGE'
                ||!in_array($p['METODE'],['REDSYS','TRANSFERENCIA'],true))throw SifException::conflict('Shared receipt requires original owner reconciliation');
            $alloc=InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$uuid]);
            self::assertReceiptAllocations($alloc,$invoices,$p['IMPORT']);
            $allocatedInvoices[$uuid]=array_column($alloc,'UUID_FACTURA');
            $memberAmount=0;$allNative=true;
            foreach($alloc as $part){
                $f=$part['UUID_FACTURA'];$amount=ManualLinkedSettlementPolicy::cents($part['IMPORT_ASSIGNAT']);
                if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$f)===null){
                    $allNative=false;$memberAmount+=$amount;continue;
                }
                $a=(new \Prisma\Sif\Repository\Uc004MultilineEconomicJournal())->account($db,$f);$event=null;
                foreach($a['events'] as $candidate)if($candidate['uuid']===$uuid)$event=$candidate;
                if(($event['kind']??null)!=='CHARGE'||$event['amount']!==$amount)
                    throw SifException::conflict('Shared native CHARGE evidence changed');
                foreach($event['allocations'] as $target=>$cents)if(str_starts_with($target,'M:'))$memberAmount+=$cents;
            }
            if(!$allNative)(new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$uuid);
            if($memberAmount===0){
                if(!empty($p['IDPAG']))throw SifException::conflict('Shared entity-only receipt has commercial IDPAG');
                continue;
            }
            if((int)$p['IDPAG']!==$idpag)throw SifException::conflict('Shared receipt requires commercial IDPAG');
            $payments[$uuid]=$p;$sum+=$memberAmount;
            if($p['METODE']==='REDSYS'){
                $order=$p['DS_ORDER'];
                if(!is_string($order)||$order===''||isset($orders[$order]))throw SifException::conflict('Shared prior bank receipt is ambiguous');
                if($p['SOURCE_CHANNEL']==='RECONCILIATION'){
                    $external=ManualExternalTpvInvoiceReceipt::verified($db,$uuid);
                    self::assertExternalPrior($external,$identity,$order);
                }else{
                    $intent=InvoicePaymentLinkService::one($db,'SELECT * FROM redsys_payment_intent WHERE BINARY DS_ORDER=BINARY ? FOR UPDATE',[$order]);
                    if($intent&&$intent['SOURCE_TYPE']===InvoicePaymentLinkService::SOURCE&&InvoiceCollectionSettledVersion::hasMarker($intent)){
                        $proof=InvoiceCollectionSettledVersion::proof($db,$intent,true);
                        $frozen=$proof['snapshot']['invoice_collection']??[];
                        if(!$proof||$proof['uuid_payment']!==$uuid||($frozen['kind']??null)!==$identity['kind']
                            ||($frozen['uuid_operation']??null)!==$op||($frozen['shared_idpag']??null)!==$idpag
                            ||array_column($frozen['members'],'id_insc')!==$ids||$allocatedInvoices[$uuid]!==[$frozen['uuid_factura']])
                            throw SifException::conflict('Shared invoice installment requires reconciled native evidence');
                    }else $orders[$order]=$uuid;
                }
            }elseif($p['SOURCE_CHANNEL']!=='INTRANET'||$p['DS_ORDER']!==null)
                throw SifException::conflict('Shared original transfer requires native evidence');
        }
        if($sum!==ManualLinkedSettlementPolicy::cents($scope['paid']))throw SifException::conflict('Shared previous receipt total differs');
        // Raw movements must belong to this exact operation/receipt/member.
        // Old slices, transfers, reversals or custody require their own owner.
        $lots=InvoicePaymentLinkService::rows($db,"SELECT m.UUID_MOVEMENT,m.UUID_PAYMENT,m.UUID_OPERATION,m.UUID_FACTURA,m.ID_INSC_DESTI,m.ID_INSC_ORIGEN,
            m.MOVEMENT_TYPE,m.UUID_CREDIT,m.REVERSES_UUID_MOVEMENT,o.SOURCE_TYPE,o.PAYER_TYPE,o.PAYER_REF,o.FUND_OWNER_TYPE,o.FUND_OWNER_REF,o.OWNERSHIP_BASIS
            FROM enrollment_fund_movement m LEFT JOIN shared_receipt_fund_ownership o ON o.UUID_MOVEMENT=m.UUID_MOVEMENT AND o.UUID_PAYMENT=m.UUID_PAYMENT
            WHERE m.UUID_OPERATION=? OR m.ID_INSC_DESTI IN ($marks) OR m.ID_INSC_ORIGEN IN ($marks)
            LIMIT 2001 FOR UPDATE",array_merge([$op],$ids,$ids));
        if(count($lots)>2000)throw SifException::conflict('Shared fund scope exceeds supported size');
        foreach($lots as $lot){
            if($lot['MOVEMENT_TYPE']==='REFUND_EXIT'&&isset($returns[$lot['UUID_PAYMENT']]))continue;
            if(!isset($payments[$lot['UUID_PAYMENT']])||$lot['UUID_OPERATION']!==$op||!in_array($lot['UUID_FACTURA'],$invoices,true)
                ||!in_array((int)$lot['ID_INSC_DESTI'],$ids,true)||$lot['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'
                ||$lot['ID_INSC_ORIGEN']!==null||$lot['UUID_CREDIT']!==null||$lot['REVERSES_UUID_MOVEMENT']!==null||$lot['SOURCE_TYPE']!==$identity['kind']
                ||!in_array($lot['PAYER_TYPE'],['PERSON','ENTITY'],true)||!is_string($lot['PAYER_REF'])||$lot['PAYER_REF']===''
                ||$lot['FUND_OWNER_TYPE']!==$lot['PAYER_TYPE']||$lot['FUND_OWNER_REF']!==$lot['PAYER_REF']||$lot['OWNERSHIP_BASIS']!=='DIRECT')
                throw SifException::conflict('Shared prior funds require original lineage reconciliation');
        }
        if($payments!==[]){
            $targets=(new SharedReceiptLegacyProjectionService())->readDebtFamily($db,$op,array_key_first($payments),$identity['kind'],$idpag);
            if(array_sum(array_column($targets,'paid'))!==$sum)throw SifException::conflict('Shared native ledger differs from original payments');
        }
        $review=false;
        $intents=InvoicePaymentLinkService::rows($db,'SELECT * FROM redsys_payment_intent WHERE IDPAG=? ORDER BY UUID_INTENT LIMIT 201 FOR UPDATE',[$idpag]);
        if(count($intents)>200)throw SifException::conflict('Shared bank attempt scope exceeds supported size');
        foreach($intents as $i){
            $order=$i['DS_ORDER'];$uuid=$orders[$order]??null;
            if($uuid===null){
                // The exact scoped GRUP reader has already proved its original
                // members; repeat the bank proof under this custody read. A
                // signed final refusal is NOT a previous receipt/allocation.
                if($scoped&&$identity['kind']==='GRUP'&&(new \Prisma\Sif\Repository\SharedRecipientScopeRepository())->isFinalScopedDeclineForInvoice($db,$op,$idpag,$i))continue;
                $review=true;continue;
            }
            $job=InvoicePaymentLinkService::one($db,'SELECT * FROM redsys_callback_queue WHERE UUID_INTENT=? FOR UPDATE',[$i['UUID_INTENT']]);
            if(!$job||$job['UUID_PAYMENT']!==$uuid||!in_array($job['UUID_FACTURA'],$allocatedInvoices[$uuid],true))
                throw SifException::conflict('Shared bank receipt is not terminal');
            ManualHistoricalReceiptFamily::validateTerminalIntent($i,[$job],$payments,array_fill_keys($allocatedInvoices[$uuid],true));
            $n=InvoicePaymentLinkService::one($db,'SELECT * FROM redsys_notifications WHERE ID=? FOR UPDATE',[$job['NOTIFICATION_ID']]);
            $signed=InvoicePaymentLinkService::one($db,'SELECT DS_ORDER,PAYLOAD_HASH,IMPORT,RESPONSE_CODE,STATUS FROM redsys_signed_callback_evidence WHERE DS_ORDER=? FOR UPDATE',[$order]);
            if(!$n||!$signed)throw SifException::conflict('Shared original signed evidence missing');
            ManualWorkspaceTpvRecovery::evidence(['kind'=>$identity['kind'],'idpag'=>$idpag,'member_ids'=>$ids],$i,$n,$signed,$order);
            $frozen=json_decode($i['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);
            if(($frozen['operation']['uuid']??null)!==$op)throw SifException::conflict('Shared receipt commercial owner changed');
            (new \Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db,$order);
            unset($orders[$order]);
        }
        if($orders!==[])throw SifException::conflict('Shared confirmed card receipt has no original bank terminal');
        $receiptIds=array_keys($payments);sort($receiptIds,SORT_STRING);
        return ['ids'=>$receiptIds,'review'=>$review];
    }

    private static function assertExternalPrior(array $external,array $identity,string $order):void
    {
        $s=$external['plan']['scope'];
        if($external['row']['PROJECTED_AT']===null||$external['proof']['ds_order']!==$order||($s['kind']??null)!==$identity['kind']
            ||($s['uuid_operation']??null)!==$identity['uuid_operation']||($s['shared_idpag']??null)!==$identity['shared_idpag'])
            throw SifException::conflict('External shared receipt has no reconciled original owner');
    }

    public static function blockOriginal(PDO $db,array $scope,bool $existing,string $actor):void
    {
        $id=$scope['shared_idpag'];$kind=$scope['kind'];
        $blocks=InvoicePaymentLinkService::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,REASON_CODE FROM payment_link_source_block WHERE IDPAG=? FOR UPDATE',[$id]);
        if($blocks!==[]){
            if($blocks!==[['SOURCE_TYPE'=>$kind,'SOURCE_ID'=>(string)$id,'REASON_CODE'=>'INVOICE_COVERAGE']])
                throw SifException::conflict('Shared original link has another cancellation owner');
            if(!$existing)Uc004InvoiceLinkExclusionRecovery::assertReusable($db,$scope);
            return;
        }
        InvoicePaymentLinkService::execute($db,"INSERT INTO payment_link_source_block (SOURCE_TYPE,SOURCE_ID,IDPAG,REASON_CODE,ACTOR_ID) VALUES (?,?,?,'INVOICE_COVERAGE',?)",[$kind,(string)$id,$id,$actor],1);
    }

    public static function assertBlocked(PDO $db,array $scope):void
    {
        $id=$scope['shared_idpag'];
        $blocks=InvoicePaymentLinkService::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,REASON_CODE FROM payment_link_source_block WHERE IDPAG=? FOR UPDATE',[$id]);
        if($blocks!==[['SOURCE_TYPE'=>$scope['kind'],'SOURCE_ID'=>(string)$id,'REASON_CODE'=>'INVOICE_COVERAGE']])
            throw SifException::conflict('Shared original link exclusion changed');
    }

    /** Validate the frozen multi-document graph independently of the
     * per-enrollment aggregates. A line belongs to one member and one F1;
     * both totals must reproduce the real receipt exactly. */
    public static function multiPlan(array $scope):array
    {
        $invoices=$scope['shared_invoices']??null;$lines=$scope['shared_lines']??null;
        $native=($scope['shared_native']??false)===true;
        if(!is_array($invoices)||!array_is_list($invoices)||count($invoices)<($native?1:2)||count($invoices)>50
            ||!is_array($lines)||!array_is_list($lines)||count($lines)<2||count($lines)>100)
            throw SifException::conflict('Invalid multi-document shared coverage');
        $byInvoice=[];$order=0;$paid=$total=0;
        foreach($invoices as $i){
            $uuid=$i['uuid_factura']??null;$issue=$i['issue_order']??null;
            $net=ManualLinkedSettlementPolicy::cents($i['covered_amount']??null);
            $before=ManualLinkedSettlementPolicy::cents($i['allocated_before']??null);
            if(!is_string($uuid)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$uuid)||isset($byInvoice[$uuid])
                ||!is_int($issue)||$issue<=$order||$i['recipient_key']!==$scope['recipient_key']||$net<=0||$before>$net)
                throw SifException::conflict('Invalid ordered shared fiscal document');
            $order=$issue;$byInvoice[$uuid]=['net'=>$net,'paid'=>$before,'actual_net'=>0,'actual_paid'=>0];
            $total+=$net;$paid+=$before;
        }
        if(!isset($byInvoice[$scope['uuid_factura']])||($invoices[0]['issue_order']??null)!==$scope['issue_order'])
            throw SifException::conflict('Invalid primary shared fiscal document');
        $members=[];foreach($scope['members'] as $m)$members[$m['id_insc']]=['net'=>0,'paid'=>0,'line_id'=>PHP_INT_MAX];
        $lineIds=[];$plan=[];$physical=[];
        foreach($lines as $l){
            $uuid=$l['uuid_factura']??null;$id=$l['id_insc']??null;$line=$l['invoice_line_id']??null;
            $net=ManualLinkedSettlementPolicy::cents($l['total']??null);$before=ManualLinkedSettlementPolicy::cents($l['paid_before']??null);
            if(!is_string($uuid)||!isset($byInvoice[$uuid])||!is_int($id)||!isset($members[$id])||!is_int($line)||$line<=0||isset($lineIds[$native?$line.':'.$id:$line])
                ||($net<=0&&(!$native||($l['native_closed']??false)!==true))||$before>$net||(!$native&&($l['line_total']??null)!==$l['total']))
                throw SifException::conflict('Invalid frozen shared fiscal line');
            $lineIds[$native?$line.':'.$id:$line]=true;
            if($native){
                $lineTotal=ManualLinkedSettlementPolicy::cents($l['line_total']??null);
                if(isset($physical[$line])&&($physical[$line]['uuid']!==$uuid||$physical[$line]['total']!==$lineTotal))
                    throw SifException::conflict('Grouped fiscal line identity changed');
                $physical[$line]??=['uuid'=>$uuid,'total'=>$lineTotal,'sum'=>0];$physical[$line]['sum']+=$net;
            }
            $members[$id]['net']+=$net;$members[$id]['paid']+=$before;
            $members[$id]['line_id']=min($members[$id]['line_id'],$line);
            $byInvoice[$uuid]['actual_net']+=$net;$byInvoice[$uuid]['actual_paid']+=$before;
            if($net>$before)$plan[]=['uuid_factura'=>$uuid,'id_insc'=>$id,'amount'=>InvoicePaymentLinkService::money($net-$before)];
        }
        foreach($physical as $f)if($f['sum']!==$f['total'])throw SifException::conflict('Grouped fiscal line does not conserve all members');
        foreach($byInvoice as $i)if($i['actual_net']!==$i['net']||$i['actual_paid']!==$i['paid'])
            throw SifException::conflict('Shared line totals differ from invoice coverage');
        foreach($scope['members'] as $m){
            $a=$members[$m['id_insc']];
            if($a['paid']!==($m['shared_paid_before_cents']??0)||$a['net']-$a['paid']!==$m['pending_cents']||$a['line_id']!==$m['line_id'])
                throw SifException::conflict('Shared line totals differ from member balance');
        }
        if($total-$paid!==$scope['pending_cents']||$total>999999999999||$plan===[])
            throw SifException::conflict('Shared multi-document amount not conserved');
        return $plan;
    }

    /** Rebuild native route and direct payer-owned money partitions from frozen
     * evidence; replay never infers a new owner or modifies original lots. */
    public static function settlement(array $scope,mixed $payer,string $order,?int $charge=null):array
    {
        if(!self::isShared($scope)||!is_array($payer)||!in_array($payer['type']??null,['PERSON','ENTITY'],true)
            ||!preg_match('/^DOC-SHA256:[a-f0-9]{64}$/D',(string)($payer['ref']??'')))
            throw SifException::conflict('Missing frozen shared receipt payer');
        RedsysInvoiceCollectionHandler::plan($scope);
        $parts=$charge===null?null:InvoiceCollectionInstallmentPolicy::members(['invoice_collection'=>$scope,InvoiceCollectionInstallmentPolicy::KEY=>$charge]);
        $amount=InvoicePaymentLinkService::money($charge??$scope['pending_cents']);$paid=0;$invoice=$scope['uuid_factura'];$recipient=$scope['recipient_key'];
        if(isset($scope['shared_invoices'])){
            $participants=[];$attributions=[];$total=0;$paid=0;
            foreach($scope['members'] as $m)$participants[]=['id_insc'=>$m['id_insc'],'recipient_key'=>$recipient];
            foreach($scope['shared_invoices'] as $i){$total+=ManualLinkedSettlementPolicy::cents($i['covered_amount']);$paid+=ManualLinkedSettlementPolicy::cents($i['allocated_before']);}
            foreach($scope['shared_lines'] as $r){
                $remaining=ManualLinkedSettlementPolicy::cents($r['total'])-ManualLinkedSettlementPolicy::cents($r['paid_before']);
                if($parts!==null){$remaining=min($remaining,$parts[$r['id_insc']]??0);if($remaining>0)$parts[$r['id_insc']]-=$remaining;}
                if($remaining===0)continue;
                $attributions[]=['uuid_factura'=>$r['uuid_factura'],'invoice_line_id'=>$r['invoice_line_id'],'id_insc'=>$r['id_insc'],
                    'amount'=>InvoicePaymentLinkService::money($remaining),'owner_type'=>$payer['type'],'owner_ref'=>$payer['ref'],'ownership_basis'=>'DIRECT',
                    'evidence_ref'=>'PAY_CHECKOUT_DECLARED|SHA256:'.hash('sha256',$order.'|'.$payer['ref'])];
            }
            if($parts!==null&&array_sum($parts)!==0)throw SifException::conflict('Shared installment does not conserve member allocation');
            $route=(new SharedReceiptDistributionCoordinator())->route($scope['kind'],$scope['shared_idpag'],$order,InvoicePaymentLinkService::money($total),InvoicePaymentLinkService::money($paid),$amount,$participants,$scope['shared_invoices'],'PREINVOICE_REQUIRED');
            if(($route['new_invoice_amount']??null)!==null)throw SifException::conflict('Shared payment cannot create a new F1');
            return ['route'=>$route,'coverage'=>$scope['shared_lines'],'attributions'=>$attributions,'payer'=>$payer];
        }
        $participants=[];$coverage=[];$attributions=[];
        foreach($scope['members'] as $m){
            $money=InvoicePaymentLinkService::money($parts===null?$m['pending_cents']:($parts[$m['id_insc']]??0));$before=$m['shared_paid_before_cents']??0;$paid+=$before;$net=InvoicePaymentLinkService::money($before+$m['pending_cents']);
            $participants[]=['id_insc'=>$m['id_insc'],'recipient_key'=>$recipient];
            $row=['uuid_factura'=>$invoice,'invoice_line_id'=>$m['line_id'],'id_insc'=>$m['id_insc']];
            $coverage[]=$row+['total'=>$net,'line_total'=>$net,'paid_before'=>InvoicePaymentLinkService::money($before)];
            if($money==='0.00')continue;
            $attributions[]=$row+['amount'=>$money,'owner_type'=>$payer['type'],'owner_ref'=>$payer['ref'],'ownership_basis'=>'DIRECT',
                'evidence_ref'=>'PAY_CHECKOUT_DECLARED|SHA256:'.hash('sha256',$order.'|'.$payer['ref'])];
        }
        $contract=InvoicePaymentLinkService::money($scope['pending_cents']+$paid);$paidMoney=InvoicePaymentLinkService::money($paid);
        $route=(new SharedReceiptDistributionCoordinator())->route($scope['kind'],$scope['shared_idpag'],$order,$contract,$paidMoney,$amount,$participants,
            [['uuid_factura'=>$invoice,'issue_order'=>$scope['issue_order'],'covered_amount'=>$contract,'allocated_before'=>$paidMoney,'recipient_key'=>$recipient]],'PREINVOICE_REQUIRED');
        if(($route['new_invoice_amount']??null)!==null)throw SifException::conflict('Shared payment cannot create a new F1');
        return ['route'=>$route,'coverage'=>$coverage,'attributions'=>$attributions,'payer'=>$payer];
    }
}
