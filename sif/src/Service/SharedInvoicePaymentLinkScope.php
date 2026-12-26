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
        if($scope['kind']!==$identity['kind']||$scope['idpag']!==$idpag||$scope['paid']!=='0.00'||$observed['related_invoice_ids']!==[$invoice])
            throw SifException::conflict('Shared WEB scope requires reconciliation');
        $f=(new SharedInstallmentCommercialCoverageRepository())->lockForNewInvoice($db,$op,$idpag);
        $fiscal=$f['fiscal'];$issued=$fiscal['issued_coverage'];
        if($fiscal['contract_total']!==$scope['net']||$fiscal['paid_before']!=='0.00'||count($issued)!==1
            ||$issued[0]['uuid_factura']!==$invoice||$issued[0]['covered_amount']!==$scope['net']||$issued[0]['allocated_before']!=='0.00')
            throw SifException::conflict('Shared link requires complete unpaid original coverage');
        $head=InvoicePaymentLinkService::one($db,'SELECT EMESA_ABANS_COBRAMENT,TOTAL FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        if(!$head||(int)$head['EMESA_ABANS_COBRAMENT']!==1||$head['TOTAL']!==$scope['net'])
            throw SifException::conflict('Shared invoice is not before-payment coverage');
        $marks=implode(',',array_fill(0,count($ids),'?'));
        if(InvoicePaymentLinkService::rows($db,"SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_OPERATION=? OR ID_INSC_DESTI IN ($marks) OR ID_INSC_ORIGEN IN ($marks) LIMIT 1 FOR UPDATE",array_merge([$op],$ids,$ids))
            ||InvoicePaymentLinkService::rows($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? LIMIT 1 FOR UPDATE',[$idpag]))
            throw SifException::conflict('Previous shared receipts require specialized reconciliation');
        $review=InvoicePaymentLinkService::rows($db,'SELECT UUID_INTENT FROM redsys_payment_intent WHERE IDPAG=? LIMIT 1 FOR UPDATE',[$idpag])!==[];
        $coverage=(new SharedReceiptFundCoverageRepository())->lockForSettlement($db,$op,[['uuid_factura'=>$invoice,'amount'=>$scope['net']]],[$invoice=>'0.00']);
        $rows=[];foreach($coverage['rows'] as $r){
            $id=$r['id_insc'];
            $w=InvoicePaymentLinkService::one($web,'SELECT IDPAG,TIPUS_DESC,USOC_PAYMENT_MODEL,DATA_BAIXA,CAST(A_PAGAR AS CHAR) AS A_PAGAR,CAST(PAGAMENT AS CHAR) AS PAGAMENT FROM inscripcions WHERE ID=?',[$id]);
            if(!$w||(int)$w['IDPAG']!==$idpag||(int)$w['TIPUS_DESC']===4||trim((string)$w['USOC_PAYMENT_MODEL'])!==''
                ||!in_array($w['DATA_BAIXA'],[null,'','0000-00-00','0000-00-00 00:00:00'],true)
                ||ManualLinkedSettlementPolicy::cents($w['A_PAGAR'])!==ManualLinkedSettlementPolicy::cents($r['total'])
                ||ManualLinkedSettlementPolicy::cents($w['PAGAMENT'])!==0||$r['paid_before']!=='0.00'||isset($rows[$id]))
                throw SifException::conflict('Shared member contract or quota differs');
            $rows[$id]=['id_insc'=>$id,'idpag'=>$idpag,'line_id'=>$r['invoice_line_id'],'pending_cents'=>ManualLinkedSettlementPolicy::cents($r['total']),'bank_review_required'=>$review];
        }
        ksort($rows,SORT_NUMERIC);
        if(array_keys($rows)!==$ids)throw SifException::conflict('Shared fiscal members differ');
        unset($identity['ids']);
        return InvoicePaymentLinkScope::summarize($invoice,array_values($rows))+$identity+['recipient_key'=>$f['recipient_key'],'issue_order'=>$issued[0]['issue_order']];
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
        $amount=InvoicePaymentLinkService::money($scope['pending_cents']);$invoice=$scope['uuid_factura'];$recipient=$scope['recipient_key'];
        $participants=[];$coverage=[];$attributions=[];
        foreach($scope['members'] as $m){
            $money=InvoicePaymentLinkService::money($m['pending_cents']);
            $participants[]=['id_insc'=>$m['id_insc'],'recipient_key'=>$recipient];
            $row=['uuid_factura'=>$invoice,'invoice_line_id'=>$m['line_id'],'id_insc'=>$m['id_insc']];
            $coverage[]=$row+['total'=>$money,'line_total'=>$money,'paid_before'=>'0.00'];
            $attributions[]=$row+['amount'=>$money,'owner_type'=>$payer['type'],'owner_ref'=>$payer['ref'],'ownership_basis'=>'DIRECT',
                'evidence_ref'=>'PAY_CHECKOUT_DECLARED|SHA256:'.hash('sha256',$order.'|'.$payer['ref'])];
        }
        $route=(new SharedReceiptDistributionCoordinator())->route($scope['kind'],$scope['shared_idpag'],$order,$amount,'0.00',$amount,$participants,
            [['uuid_factura'=>$invoice,'issue_order'=>$scope['issue_order'],'covered_amount'=>$amount,'allocated_before'=>'0.00','recipient_key'=>$recipient]],'PREINVOICE_REQUIRED');
        if(($route['new_invoice_amount']??null)!==null)throw SifException::conflict('Shared payment cannot create a new F1');
        return ['route'=>$route,'coverage'=>$coverage,'attributions'=>$attributions,'payer'=>$payer];
    }
}
