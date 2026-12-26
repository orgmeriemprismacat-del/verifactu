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

/** One fully covered native PACK/GRUP before-payment F1. Never choose a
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

    public static function readLocked(PDO $db,PDO $web,string $invoice,array $identity):array
    {
        if(!$db->inTransaction())throw SifException::conflict('Shared invoice requires owning transaction');
        $ids=$identity['ids'];$op=$identity['uuid_operation'];$idpag=$identity['shared_idpag'];
        foreach($ids as $id)(new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$id);
        if(self::discover($db,$invoice)!==$identity)throw SifException::conflict('Shared invoice scope changed');
        $global=(new ManualSharedGlobalInvoiceScopeRepository())->discover($db,$op);
        if($global['invoices']!==[$invoice]||$global['enrollment_ids']!==$ids||$global['commercial_enrollment_ids']!==$ids)
            throw SifException::conflict('Shared link requires one complete fiscal family');
        try{$observed=(new ManualLinkedSettlementReader())->readLockedShared($web,$db,$ids[0],['mode'=>'NONE'],$ids);}
        catch(\DomainException $e){throw SifException::conflict('Shared WEB scope requires reconciliation');}
        $scope=$observed['scope'];
        if($scope['kind']!==$identity['kind']||$scope['idpag']!==$idpag||$observed['related_invoice_ids']!==[$invoice])
            throw SifException::conflict('Shared WEB scope requires reconciliation');
        $f=(new SharedInstallmentCommercialCoverageRepository())->lockForNewInvoice($db,$op,$idpag);
        $fiscal=$f['fiscal'];$issued=$fiscal['issued_coverage'];
        if($fiscal['contract_total']!==$scope['net']||$fiscal['paid_before']!==$scope['paid']||count($issued)!==1
            ||$issued[0]['uuid_factura']!==$invoice||$issued[0]['covered_amount']!==$scope['net']||$issued[0]['allocated_before']!==$scope['paid'])
            throw SifException::conflict('Shared link requires complete original coverage');
        $head=InvoicePaymentLinkService::one($db,'SELECT EMESA_ABANS_COBRAMENT,TOTAL FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        if(!$head||(int)$head['EMESA_ABANS_COBRAMENT']!==1||$head['TOTAL']!==$scope['net'])
            throw SifException::conflict('Shared invoice is not before-payment coverage');
        $previous=self::priorReceipts($db,$invoice,$identity,$scope);
        $review=$previous['review'];
        $coverage=(new SharedReceiptFundCoverageRepository())->lockForSettlement($db,$op,[['uuid_factura'=>$invoice,'amount'=>$scope['net']]],[$invoice=>$scope['paid']]);
        $rows=[];foreach($coverage['rows'] as $r){
            $id=$r['id_insc'];
            $w=InvoicePaymentLinkService::one($web,'SELECT IDPAG,TIPUS_DESC,USOC_PAYMENT_MODEL,DATA_BAIXA,CAST(A_PAGAR AS CHAR) AS A_PAGAR,CAST(PAGAMENT AS CHAR) AS PAGAMENT FROM inscripcions WHERE ID=?',[$id]);
            if(!$w||(int)$w['IDPAG']!==$idpag||(int)$w['TIPUS_DESC']===4||trim((string)$w['USOC_PAYMENT_MODEL'])!==''
                ||!in_array($w['DATA_BAIXA'],[null,'','0000-00-00','0000-00-00 00:00:00'],true)
                ||ManualLinkedSettlementPolicy::cents($w['A_PAGAR'])!==ManualLinkedSettlementPolicy::cents($r['total'])
                ||ManualLinkedSettlementPolicy::cents($w['PAGAMENT'])!==ManualLinkedSettlementPolicy::cents($r['paid_before'])||isset($rows[$id]))
                throw SifException::conflict('Shared member contract or quota differs');
            $paid=ManualLinkedSettlementPolicy::cents($r['paid_before']);
            $rows[$id]=['id_insc'=>$id,'idpag'=>$idpag,'line_id'=>$r['invoice_line_id'],'pending_cents'=>ManualLinkedSettlementPolicy::cents($r['total'])-$paid,'bank_review_required'=>$review];
            if($paid>0)$rows[$id]['shared_paid_before_cents']=$paid;
        }
        ksort($rows,SORT_NUMERIC);
        if(array_keys($rows)!==$ids)throw SifException::conflict('Shared fiscal members differ');
        unset($identity['ids']);
        if($previous['ids']!==[])$identity['shared_prior_receipts']=$previous['ids'];
        return InvoicePaymentLinkScope::summarize($invoice,array_values($rows))+$identity+['recipient_key'=>$f['recipient_key'],'issue_order'=>$issued[0]['issue_order']];
    }

    /** Verify every existing native receipt and its original immutable owner.
     * A pending, retired or contradictory bank order is never inferred unpaid. */
    private static function priorReceipts(PDO $db,string $invoice,array $identity,array $scope):array
    {
        $op=$identity['uuid_operation'];$idpag=$identity['shared_idpag'];$ids=$identity['ids'];
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $receipts=InvoicePaymentLinkService::rows($db,"SELECT p.* FROM payment_transaction p
            WHERE p.IDPAG=? OR EXISTS(SELECT 1 FROM payment_allocation a WHERE a.UUID_PAYMENT=p.UUID_PAYMENT AND a.UUID_FACTURA=?)
            ORDER BY p.UUID_PAYMENT LIMIT 201 FOR UPDATE",[$idpag,$invoice]);
        if(count($receipts)>200)throw SifException::conflict('Shared receipt family exceeds supported scope');
        $payments=[];$sum=0;$orders=[];
        foreach($receipts as $p){
            $uuid=$p['UUID_PAYMENT'];
            if((int)$p['IDPAG']!==$idpag||$p['ESTAT']!=='CONFIRMED'||$p['TIPUS_MOVIMENT']!=='CHARGE'
                ||!in_array($p['METODE'],['REDSYS','TRANSFERENCIA'],true))throw SifException::conflict('Shared receipt requires original owner reconciliation');
            $alloc=InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$uuid]);
            if(count($alloc)!==1||$alloc[0]['UUID_FACTURA']!==$invoice||$alloc[0]['IMPORT_ASSIGNAT']!==$p['IMPORT']
                ||!in_array($alloc[0]['TIPUS_ASSIGNACIO'],['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true))
                throw SifException::conflict('Shared prior receipt is not fully assigned to the original F1');
            (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$uuid);
            $payments[$uuid]=$p;$sum+=ManualLinkedSettlementPolicy::cents($p['IMPORT']);
            if($p['METODE']==='REDSYS'){
                $order=$p['DS_ORDER'];
                if(!is_string($order)||$order===''||isset($orders[$order]))throw SifException::conflict('Shared prior bank receipt is ambiguous');
                $orders[$order]=$uuid;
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
            if(!isset($payments[$lot['UUID_PAYMENT']])||$lot['UUID_OPERATION']!==$op||$lot['UUID_FACTURA']!==$invoice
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
            if($uuid===null){$review=true;continue;}
            $job=InvoicePaymentLinkService::one($db,'SELECT * FROM redsys_callback_queue WHERE UUID_INTENT=? FOR UPDATE',[$i['UUID_INTENT']]);
            if(!$job||$job['UUID_PAYMENT']!==$uuid||$job['UUID_FACTURA']!==$invoice)
                throw SifException::conflict('Shared bank receipt is not terminal');
            ManualHistoricalReceiptFamily::validateTerminalIntent($i,[$job],$payments,[$invoice=>true]);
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

    public static function blockOriginal(PDO $db,array $scope,bool $existing,string $actor):void
    {
        $id=$scope['shared_idpag'];$kind=$scope['kind'];
        $blocks=InvoicePaymentLinkService::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,REASON_CODE FROM payment_link_source_block WHERE IDPAG=? FOR UPDATE',[$id]);
        if($blocks!==[]){
            if(!$existing||$blocks!==[['SOURCE_TYPE'=>$kind,'SOURCE_ID'=>(string)$id,'REASON_CODE'=>'INVOICE_COVERAGE']])
                throw SifException::conflict('Shared original link has another cancellation owner');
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

    /** Rebuild native route and direct payer-owned money partitions from frozen
     * evidence; replay never infers a new owner or modifies original lots. */
    public static function settlement(array $scope,mixed $payer,string $order):array
    {
        if(!self::isShared($scope)||!is_array($payer)||!in_array($payer['type']??null,['PERSON','ENTITY'],true)
            ||!preg_match('/^DOC-SHA256:[a-f0-9]{64}$/D',(string)($payer['ref']??'')))
            throw SifException::conflict('Missing frozen shared receipt payer');
        RedsysInvoiceCollectionHandler::plan($scope);
        $amount=InvoicePaymentLinkService::money($scope['pending_cents']);$paid=0;$invoice=$scope['uuid_factura'];$recipient=$scope['recipient_key'];
        $participants=[];$coverage=[];$attributions=[];
        foreach($scope['members'] as $m){
            $money=InvoicePaymentLinkService::money($m['pending_cents']);$before=$m['shared_paid_before_cents']??0;$paid+=$before;$net=InvoicePaymentLinkService::money($before+$m['pending_cents']);
            $participants[]=['id_insc'=>$m['id_insc'],'recipient_key'=>$recipient];
            $row=['uuid_factura'=>$invoice,'invoice_line_id'=>$m['line_id'],'id_insc'=>$m['id_insc']];
            $coverage[]=$row+['total'=>$net,'line_total'=>$net,'paid_before'=>InvoicePaymentLinkService::money($before)];
            if($m['pending_cents']===0)continue;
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
