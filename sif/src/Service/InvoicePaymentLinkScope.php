<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository;

/**
 * Server-side UC004 collection preflight: immutable fiscal origins, exact
 * paid lots, WEB identity and competing bank orders. No authorization,
 * publishing, revocation or payment is performed by this reader.
 *
 * A future replacement owner must re-run this inside the same transaction
 * that creates the order and applies source blocks, with the shared WEB
 * writer fence held. A successful read alone is not that fence.
 */
final class InvoicePaymentLinkScope
{
    public function __construct(private EnrollmentPaymentFlowLockRepository $locks = new EnrollmentPaymentFlowLockRepository()) {}

    public function readLocked(PDO $sif, PDO $web, string $invoice,?RedsysOrdinaryInvoiceReceiptAssignment $original=null): array
    {
        if (!$sif->inTransaction() || $sif === $web || $web->inTransaction()
            || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $invoice)) {
            throw SifException::conflict('Invoice collection needs a separate WEB reader and owning SIF transaction');
        }
        Fac044UsocStudentTransfer::assertNoDirectCollection($sif,$invoice);
        $multiline=\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($sif,$invoice);
        if($multiline!==null){
            if($original!==null)throw SifException::conflict('UC004 mixed receipts require independent reconciliation');
            $shared=SharedInvoicePaymentLinkScope::discover($sif,$invoice);
            if($shared!==null)return SharedInvoicePaymentLinkScope::readLocked($sif,$web,$invoice,$shared);
            return Uc004MultilineInvoiceLinkScope::readLocked($sif,$web,$invoice,$multiline);
        }
        $gift=GiftInvoiceLinkScope::discover($sif,$invoice);
        if($gift!==null&&$original!==null)throw SifException::conflict('Original mixed ordinary owner cannot settle gift');
        if($gift!==null)return GiftInvoiceLinkScope::readLocked($sif,$web,$invoice,$gift);
        $case=UsocEntityInvoiceLinkScope::discover($sif,$invoice);
        if($case!==null&&$original!==null)throw SifException::conflict('Original mixed ordinary owner cannot settle entity');
        if($case!==null)return UsocEntityInvoiceLinkScope::readLocked($sif,$web,$invoice,$case);
        $shared=SharedInvoicePaymentLinkScope::discover($sif,$invoice);
        if($shared!==null&&$original!==null)throw SifException::conflict('Original mixed ordinary owner cannot settle shared checkout');
        if($shared!==null)return SharedInvoicePaymentLinkScope::readLocked($sif,$web,$invoice,$shared);
        // Discover immutable origins before taking locks. Revalidate exact
        // membership on the current (locking) SIF read; never trust a form.
        $initial = GroupedUc004Coverage::readAll($sif, $invoice, false, false, true);
        foreach (array_keys($initial) as $id) $this->locks->lockInscription($sif, $id);
        $members = GroupedUc004Coverage::readAll($sif, $invoice, true, false, true);
        if ($members !== $initial) throw SifException::conflict('Invoice member scope changed');
        $document=reset($members)['FISCAL_DOCUMENT']??$invoice;
        if($document!==$invoice&&!GroupedUc004Coverage::isShared($sif,$invoice,true))throw SifException::conflict('Replacement requires grouped fiscal proof');
        $paid = GroupedUc004Coverage::paidByMember($sif, $invoice, $members, true,$original);
        $rows = [];
        $seenIdpags = [];
        $history=[];
        foreach ($members as $id => $member) {
            $row = self::rows($web, 'SELECT ID, IDPAG, TIPUS_INSC, TIPUS_DESC, VALID_DESC, USOC_PAYMENT_MODEL, DATA_BAIXA, A_PAGAR, PAGAMENT, `INSC CURS` FROM inscripcions WHERE ID=?', [$id], 1)[0] ?? null;
            if (!$row||!in_array($row['INSC CURS']??null,['0','1','M'],true)) throw SifException::conflict('Missing WEB origin for invoice collection');
            if (($member['FISCAL_DOCUMENT']??$invoice)!==$document) throw SifException::conflict('Replacement fiscal member document changed');
            if($original!==null)$row=$original->baseline($sif,$id,$paid[$id],$row);
            $scope = self::memberScope($id, $member, $paid[$id], $row);
            if (isset($seenIdpags[$scope['idpag']])) throw SifException::conflict('Shared IDPAG requires a specialized payment scope');
            $seenIdpags[$scope['idpag']] = true;
            // Detect any foreign receipt/lot and do not infer ownership by
            // amount. Historical refunds and transfers need their own owner.
            // The original immutable movement stays untouched. A historical
            // pointer may only be supplied by the existing append-only fiscal
            // attribution owner, for the entire same member lot.
            $history=array_merge($history,self::memberHistoricalLots($sif,$invoice,$id,(int)$member['ID'],$original));
            $foreignReceipt = self::rows($sif, "SELECT p.UUID_PAYMENT FROM payment_transaction p WHERE p.IDPAG=?
                AND (p.ESTAT<>'CONFIRMED' OR p.TIPUS_MOVIMENT<>'CHARGE' OR NOT EXISTS
                (SELECT 1 FROM payment_allocation a WHERE a.UUID_PAYMENT=p.UUID_PAYMENT AND a.UUID_FACTURA=?)) LIMIT 1 FOR UPDATE", [$scope['idpag'],$invoice], 1);
            if ($foreignReceipt) throw SifException::conflict('Invoice member money requires lifecycle reconciliation');
            // Deliberately conservative: even a denied or cancelled order
            // without a matched confirmed receipt needs bank reconciliation.
            // Neither expiry nor the mere presence of a notification proves
            // that an order cannot later be approved.
            $unresolved = self::rows($sif, "SELECT i.UUID_INTENT FROM redsys_payment_intent i WHERE
                (i.IDPAG=? OR (i.SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND i.SOURCE_ID=?))
                AND NOT EXISTS (SELECT 1 FROM payment_transaction p JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT
                    JOIN redsys_notifications n ON n.DS_ORDER=i.DS_ORDER
                    JOIN redsys_callback_queue q ON q.UUID_INTENT=i.UUID_INTENT AND q.NOTIFICATION_ID=n.ID AND q.UUID_PAYMENT=p.UUID_PAYMENT AND q.UUID_FACTURA=a.UUID_FACTURA
                    WHERE BINARY p.DS_ORDER=BINARY i.DS_ORDER AND p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT='CHARGE'
                    AND p.IMPORT=i.EXPECTED_AMOUNT AND a.UUID_FACTURA=? AND a.IMPORT_ASSIGNAT=p.IMPORT
                    AND n.STATUS='VALIDATED' AND n.SIGNATURE_VALID=1 AND n.IMPORT=p.IMPORT
                    AND q.STATUS='PROCESSED' AND i.STATUS='PENDING') LIMIT 1 FOR UPDATE", [$scope['idpag'],(string)$id,$invoice],1)!==[];
            $rows[] = $scope + ['bank_review_required'=>$unresolved];
        }
        $scope=self::summarize($invoice,$rows);
        if($document!==$invoice)$scope['fiscal_document']=$document;
        if($history!==[]){ksort($history,SORT_STRING);$scope['historical_lots']=$history;}
        $prior=self::rows($sif,"SELECT a.ID AS ALLOCATION_ID,a.UUID_PAYMENT,a.TIPUS_ASSIGNACIO,a.IMPORT_ASSIGNAT,p.IMPORT AS PAYMENT_TOTAL,p.ESTAT,p.TIPUS_MOVIMENT,
            (SELECT COUNT(*) FROM payment_allocation b WHERE b.UUID_PAYMENT=p.UUID_PAYMENT) AS PAYMENT_ALLOCATION_COUNT
            FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT
            WHERE a.UUID_FACTURA=? FOR UPDATE",[$invoice],10000);
        if($original!==null)$prior=array_values(array_filter($prior,static fn($r)=>$r['UUID_PAYMENT']!==$original->uuid($sif)));
        foreach(RedsysOrdinaryInvoiceReceiptAssignment::canonicalAllocations($sif,$invoice,$prior) as $receipt){
            if($receipt['ESTAT']!=='CONFIRMED'||$receipt['TIPUS_MOVIMENT']!=='CHARGE')throw SifException::conflict('Previous money requires specialist reconciliation');
            self::assertPriorCharge($receipt,$scope['partial_coverage']||$history!==[]||isset(reset($members)['ORIGINAL_TOTAL']));
        }
        return $scope;
    }

    /** Locked immutable funds and append-only FULL fiscal bindings. No
     * historical money is assigned from an amount or a browser selection. */
    public static function memberHistoricalLots(PDO $db,string $invoice,int $id,int $line,?RedsysOrdinaryInvoiceReceiptAssignment $original=null):array
    {
        $raw=self::rows($db,"SELECT UUID_MOVEMENT,UUID_PAYMENT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_DESTI,ID_INSC_ORIGEN,
            MOVEMENT_TYPE,IMPORT,CURRENCY,UUID_CREDIT,REVERSES_UUID_MOVEMENT FROM enrollment_fund_movement
            WHERE (ID_INSC_ORIGEN=? OR ID_INSC_DESTI=?) ORDER BY UUID_MOVEMENT FOR UPDATE",[$id,$id],20000);
        $source=HistoricalFundFiscalLinkRepository::source($db);$history=[];
        foreach($raw as $lot){
            if($original!==null&&$lot['UUID_PAYMENT']===$original->uuid($db))continue;
            $movement=$lot['UUID_MOVEMENT'];
            if($lot['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||(int)$lot['ID_INSC_DESTI']!==$id
                ||$lot['ID_INSC_ORIGEN']!==null||$lot['CURRENCY']!=='EUR'||$lot['UUID_CREDIT']!==null
                ||$lot['REVERSES_UUID_MOVEMENT']!==null)
                throw SifException::conflict('Invoice member money requires lifecycle reconciliation');
            if($lot['UUID_FACTURA']===$invoice&&(int)$lot['ID_FACTURA_LINIA']===$line)continue;
            if($lot['UUID_FACTURA']!==null||$lot['ID_FACTURA_LINIA']!==null||$source==='enrollment_fund_movement')
                throw SifException::conflict('Historical receipt requires fiscal attribution');
            $resolved=self::rows($db,"SELECT UUID_MOVEMENT,UUID_PAYMENT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_DESTI,IMPORT
                FROM ".$source." WHERE UUID_MOVEMENT=?",[$movement],1);
            $binding=$resolved[0]??null;
            self::assertHistoricalLot($lot,$binding,$invoice,$id,$line);
            // Do not admit a consumed or reversed lot, even if its fiscal link
            // remains present in the append-only view.
            if(self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=? OR UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$movement,$movement],1)
                ||self::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$movement],1))
                throw SifException::conflict('Historical lot already consumed');
            $history[$movement]=['payment'=>$lot['UUID_PAYMENT'],'id_insc'=>$id,'line_id'=>$line,'amount'=>$lot['IMPORT']];
        }
        return $history;
    }
    public static function assertHistoricalLot(array $raw,?array $bound,string $invoice,int $id,int $line):void
    {
        if(!$bound||$raw['UUID_FACTURA']!==null||$raw['ID_FACTURA_LINIA']!==null
            ||$bound['UUID_MOVEMENT']!==$raw['UUID_MOVEMENT']||$bound['UUID_PAYMENT']!==$raw['UUID_PAYMENT']
            ||$bound['UUID_FACTURA']!==$invoice||(int)$bound['ID_FACTURA_LINIA']!==$line
            ||(int)$bound['ID_INSC_DESTI']!==$id||(int)$raw['ID_INSC_DESTI']!==$id
            ||$bound['IMPORT']!==$raw['IMPORT']||self::cents($raw['IMPORT'])<=0)
            throw SifException::conflict('Historical receipt requires exact full fiscal attribution');
    }
    /** The historical owner's view is used only for a settled invoice link
     * that froze prior attributed money. No change to unrelated projectors. */
    public static function projectionFundSource(PDO $db,string $invoice):string
    {
        if(getenv('SIF_ENV')!=='development')return 'enrollment_fund_movement';
        if(!InvoicePaymentLinkService::one($db,"SELECT UUID_INTENT FROM redsys_payment_intent WHERE SOURCE_TYPE='INVOICE_COLLECTION' AND SOURCE_ID=? LIMIT 1",[$invoice]))
            return 'enrollment_fund_movement';
        $row=InvoicePaymentLinkService::one($db,"SELECT SCOPE_JSON FROM invoice_payment_link WHERE UUID_FACTURA=? AND STATE='SETTLED'",[$invoice]);
        if(!$row)return 'enrollment_fund_movement';
        $scope=json_decode($row['SCOPE_JSON'],true,32,JSON_THROW_ON_ERROR);
        return empty($scope['historical_lots'])?'enrollment_fund_movement':HistoricalFundFiscalLinkRepository::source($db);
    }

    /** Exact single-original-link scope. ENTITY_FINANCING is never inferred
     * as ordinary coverage, even when WEB and invoice totals happen to match. */
    public static function memberScope(int $id, array $member, int $paid, array $web): array
    {
        if ($id < 1 || (string)($web['ID']??'') !== (string)$id
            || !array_key_exists('TIPUS_INSC',$web) || !array_key_exists('DATA_BAIXA',$web)
            || !in_array($web['TIPUS_INSC']??null,[null,'','I'],true)
            || !in_array($web['DATA_BAIXA']??null,[null,'','0000-00-00','0000-00-00 00:00:00'],true)
            || !array_key_exists('TIPUS_DESC',$web) || !array_key_exists('USOC_PAYMENT_MODEL',$web)) {
            throw SifException::conflict('Original link requires specialist enrollment scope');
        }
        $idpag=(string)($web['IDPAG']??'');
        if (!preg_match('/^[1-9][0-9]{0,9}$/D',$idpag) || (int)$idpag>2147483647
            || (string)($member['IDPAG']??'')!==$idpag) throw SifException::conflict('Invoice original link identity changed');
        $model = strtoupper(trim((string)$web['USOC_PAYMENT_MODEL']));
        $discount = $web['TIPUS_DESC'];
        if (!is_null($discount) && !preg_match('/^[0-9]{1,2}$/D',(string)$discount)) throw SifException::conflict('Unknown WEB discount type');
        if ((int)$discount===4 || $model!=='') {
            // Do not assume that an entity quota is the student quota.
            // Only ordinary affiliate discount is covered in this reader;
            // entity-funded and unknown models are explicitly unsupported.
            if ((int)$discount!==4 || (string)($web['VALID_DESC']??'')!=='1' || $model!==UsocCheckoutModelPolicy::AFFILIATE_DISCOUNT)
                throw SifException::conflict('USOC quota needs independent authoritative coverage');
        }
        $net=self::cents($web['A_PAGAR']??null);
        $covered=self::cents($member['TOTAL']??null);
        if ((int)($member['ID']??0)<1 || $net<=0 || $covered<=0 || $covered>$net || $paid<0 || $paid>$covered
            || $paid!==self::cents($web['PAGAMENT']??null)) throw SifException::conflict('WEB and fiscal member balances differ');
        $scope=['id_insc'=>$id,'idpag'=>(int)$idpag,'line_id'=>(int)($member['ID']??0),'pending_cents'=>$covered-$paid];
        if(isset($member['ORIGINAL_TOTAL'])){
            $original=self::cents($member['ORIGINAL_TOTAL']);
            if($original!==$covered&&$net!==$covered)throw SifException::conflict('Corrected member needs reconciled WEB contract');
            $scope['corrected_net_cents']=$covered;
            $scope['original_net_cents']=$original;
        }
        if($net!==$covered){
            $scope['original_pending_cents']=$net-$paid;
            // Previous money was reconciled against the member's exact
            // immutable fund lots by readLocked, never inferred from WEB.
            $scope['paid_before_cents']=$paid;
            $scope['residual_supported']=(int)$discount!==1
                &&($model===''||$model===UsocCheckoutModelPolicy::AFFILIATE_DISCOUNT)
                &&(!isset($member['ORIGINAL_TOTAL'])||$member['ORIGINAL_TOTAL']===$member['TOTAL']);
        }
        return $scope;
    }

    public static function summarize(string $invoice, array $rows): array
    {
        $total=0;$review=false;$seen=[];$result=[];$partial=false;$uncovered=0;$supported=true;
        foreach ($rows as $row) {
            $id=$row['id_insc'];$pending=$row['pending_cents'];
            if (!is_int($id)||$id<1||isset($seen[$id])||!is_int($pending)||$pending<0
                ||$pending>999999999999-$total||!is_bool($row['bank_review_required']))
                throw SifException::conflict('Invalid invoice collection member plan');
            $seen[$id]=true;$total+=$pending;$review=$review||$row['bank_review_required'];
            $original=$row['original_pending_cents']??$pending;
            if(!is_int($original)||$original<$pending||$original-$pending>999999999999-$uncovered)throw SifException::conflict('Invalid residual original scope');
            $supported=$supported&&($original===$pending||($row['residual_supported']??false)===true);
            $partial=$partial||$original>$pending;$uncovered+=$original-$pending;
            // Preflight itself is never authorization; publication revalidates the scope.
            $result[]=$row+['current_action'=>InvoicePaymentLinkCoveragePolicy::decide($original,$pending,false,$row['bank_review_required'])['action']];
        }
        if (!$rows) throw SifException::conflict('Missing invoice collection scope');
        return ['uuid_factura'=>$invoice,'pending_cents'=>$total,'members'=>$result,
            'bank_review_required'=>$review,'replacement_preflight_ready'=>$total>0&&!$review&&$supported,'replacement_authorized'=>false,'partial_coverage'=>$partial,'uncovered_cents'=>$uncovered];
    }

    /** The only extra legacy shape admitted after exact attribution proof:
     * a complete native installment assigned exclusively to this fiscal root. */
    public static function assertPriorCharge(array $receipt,bool $allowInstallment):void
    {
        if($allowInstallment&&($receipt['TIPUS_ASSIGNACIO']??null)==='INSTALLMENT_PAYMENT')$receipt['TIPUS_ASSIGNACIO']='INVOICE_PAYMENT';
        Uc002OrdinaryInvoiceChargeScope::assert($receipt,self::cents($receipt['IMPORT_ASSIGNAT']??null),self::cents($receipt['PAYMENT_TOTAL']??null));
    }

    private static function cents(mixed $v): int
    {
        if (!is_string($v) && !is_int($v)) throw SifException::conflict('Invalid exact link amount');
        if (!preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m)) throw SifException::conflict('Invalid exact link amount');
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }

    private static function rows(PDO $db,string $sql,array $args,int $limit): array
    {
        $stmt=$db->prepare($sql);
        if (!$stmt||!$stmt->execute($args)) throw SifException::unavailable('Invoice payment scope unavailable');
        try {
            $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
            if ($stmt->errorCode()!=='00000'||count($rows)>$limit) throw SifException::conflict('Invoice payment scope ambiguous');
            return $rows;
        } finally { $stmt->closeCursor(); }
    }
}

