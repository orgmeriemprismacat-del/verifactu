<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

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

    public function readLocked(PDO $sif, PDO $web, string $invoice): array
    {
        if (!$sif->inTransaction() || $sif === $web || $web->inTransaction()
            || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $invoice)) {
            throw SifException::conflict('Invoice collection needs a separate WEB reader and owning SIF transaction');
        }
        $case=UsocEntityInvoiceLinkScope::discover($sif,$invoice);
        if($case!==null)return UsocEntityInvoiceLinkScope::readLocked($sif,$web,$invoice,$case);
        // Discover immutable origins before taking locks. Revalidate exact
        // membership on the current (locking) SIF read; never trust a form.
        $initial = GroupedUc004Coverage::readAll($sif, $invoice, false, false, true);
        foreach (array_keys($initial) as $id) $this->locks->lockInscription($sif, $id);
        $members = GroupedUc004Coverage::readAll($sif, $invoice, true, false, true);
        if ($members !== $initial) throw SifException::conflict('Invoice member scope changed');
        $paid = GroupedUc004Coverage::paidByMember($sif, $invoice, $members, true);
        $rows = [];
        $seenIdpags = [];
        foreach ($members as $id => $member) {
            $row = self::rows($web, 'SELECT ID, IDPAG, TIPUS_INSC, TIPUS_DESC, VALID_DESC, USOC_PAYMENT_MODEL, DATA_BAIXA, A_PAGAR, PAGAMENT, `INSC CURS` FROM inscripcions WHERE ID=?', [$id], 1)[0] ?? null;
            if (!$row||!in_array($row['INSC CURS']??null,['0','1','M'],true)) throw SifException::conflict('Missing WEB origin for invoice collection');
            if (($member['FISCAL_DOCUMENT']??$invoice)!==$invoice) throw SifException::conflict('Replacement fiscal document requires its own collection route');
            $scope = self::memberScope($id, $member, $paid[$id], $row);
            if (isset($seenIdpags[$scope['idpag']])) throw SifException::conflict('Shared IDPAG requires a specialized payment scope');
            $seenIdpags[$scope['idpag']] = true;
            // Detect any foreign receipt/lot and do not infer ownership by
            // amount. Historical refunds and transfers need their own owner.
            $foreign = self::rows($sif, "SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE
                (ID_INSC_ORIGEN=? OR ID_INSC_DESTI=?) AND
                (MOVEMENT_TYPE<>'EXTERNAL_ALLOCATION' OR UUID_FACTURA IS NULL OR UUID_FACTURA<>?) LIMIT 1 FOR UPDATE", [$id,$id,$invoice], 1);
            $foreignReceipt = self::rows($sif, "SELECT p.UUID_PAYMENT FROM payment_transaction p WHERE p.IDPAG=?
                AND (p.ESTAT<>'CONFIRMED' OR p.TIPUS_MOVIMENT<>'CHARGE' OR NOT EXISTS
                (SELECT 1 FROM payment_allocation a WHERE a.UUID_PAYMENT=p.UUID_PAYMENT AND a.UUID_FACTURA=?)) LIMIT 1 FOR UPDATE", [$scope['idpag'],$invoice], 1);
            if ($foreign || $foreignReceipt) throw SifException::conflict('Invoice member money requires lifecycle reconciliation');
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
        $prior=self::rows($sif,"SELECT a.TIPUS_ASSIGNACIO,a.IMPORT_ASSIGNAT,p.IMPORT AS PAYMENT_TOTAL,p.ESTAT,p.TIPUS_MOVIMENT,
            (SELECT COUNT(*) FROM payment_allocation b WHERE b.UUID_PAYMENT=p.UUID_PAYMENT) AS PAYMENT_ALLOCATION_COUNT
            FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT
            WHERE a.UUID_FACTURA=? FOR UPDATE",[$invoice],10000);
        foreach($prior as $receipt){
            if($receipt['ESTAT']!=='CONFIRMED'||$receipt['TIPUS_MOVIMENT']!=='CHARGE')throw SifException::conflict('Previous money requires specialist reconciliation');
            self::assertPriorCharge($receipt,$scope['partial_coverage']||isset(reset($members)['ORIGINAL_TOTAL']));
        }
        return $scope;
    }

    /** Exact single-original-link scope. ENTITY_FINANCING is never inferred
     * as ordinary coverage, even when WEB and invoice totals happen to match. */
    public static function memberScope(int $id, array $member, int $paid, array $web): array
    {
        if ($id < 1 || (string)($web['ID']??'') !== (string)$id
            || !array_key_exists('TIPUS_INSC',$web) || !array_key_exists('DATA_BAIXA',$web)
            || !in_array($web['TIPUS_INSC']??null,[null,''],true)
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
