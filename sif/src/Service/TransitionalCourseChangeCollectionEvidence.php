<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CourseChangeRepository;

/**
 * Read-only evidence owned by UC071 for collecting only a destination
 * course's outstanding price. An incoming transfer is never a new receipt,
 * compensation, credit or opening LEGACY payment. Only a committed,
 * invoice-scoped ordinary change with monetary and academic ACK qualifies.
 * No general payment or fiscal writer is invoked here.
 */
final class TransitionalCourseChangeCollectionEvidence
{
    /** Only the existing DEV gate enables this consumer. No flags are added. */
    public static function enabled():bool
    {
        return getenv('SIF_ENV')==='development'
            &&getenv('SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV')==='1';
    }

    /** At checkout/atomic issuance the caller already owns the SIF tx.
     * Callback preflight owns the existing named settlement mutex, but not
     * yet the actual write tx; use a short read transaction for its proof.
     * Never commit or roll back a caller-owned transaction.
     */
    public static function forCollection(PDO $db,int $destination,int $idpag,?string $pendingFeePayment=null):?array
    {
        if (!self::enabled()) {
            // DEV may disable the consumer after issuing a link; a known
            // UC071 obligation must not silently get an ordinary checkout.
            // Other environments retain the original no-query path.
            if (getenv('SIF_ENV')==='development'&&self::hasCollectionCandidate($db,$destination))
                throw new \DomainException('REVIEW: course collection gate disabled');
            return null;
        }
        if ($db->inTransaction()) return self::locked($db,$destination,$idpag,$pendingFeePayment);
        if($pendingFeePayment!==null)throw new \LogicException('Owning receipt transaction required');
        if (!$db->beginTransaction()) throw new \RuntimeException('Course collection read transaction unavailable');
        try {
            $proof=self::locked($db,$destination,$idpag);
            if (!$db->commit()) throw new \RuntimeException('Course collection read commit unavailable');
            return $proof;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /** Invoke only in DEV during post-commit WEB sync. When the flag has
     * been disabled after a bank order, do not overwrite a UC071 destination
     * from the new IDPAG's receipts alone. Other courses stay on old path.
     */
    public static function forProjection(PDO $db,int $destination,int $idpag):?array
    {
        if (getenv('SIF_ENV')!=='development') return null;
        if (!self::hasCollectionCandidate($db,$destination)) return null;
        if (!self::enabled()) throw new \DomainException('REVIEW: course collection projection gate disabled');
        $proof=self::forCollection($db,$destination,$idpag);
        if ($proof===null) throw new \DomainException('REVIEW: course collection projection evidence disappeared');
        return $proof;
    }

    /** Callback checks exactly the same direct payment attribution as
     * checkout, with a durable frozen obligation and no opening money.
     * The caller still owns the original settlement mutex. This read may
     * start a short transaction, but can never alter an existing one.
     */
    public static function assertConfirmed(PDO $db,array $proof,int $confirmed,int $contract):void
    {
        $owned=!$db->inTransaction();
        if ($owned&&!$db->beginTransaction()) throw new \RuntimeException('Course callback read unavailable');
        try {
            $checked=(new RedsysCourseSifBalanceGuard())->reconcile(
                $db,$proof['destination'],$proof['idpag'],$confirmed,$contract,null,false);
            if (($checked['paid_cents']??null)!==$confirmed||($checked['historical_opening_unmigrated']??null)!==false)
                throw new \DomainException('REVIEW: callback receipt evidence differs');
            if ($owned&&!$db->commit()) throw new \RuntimeException('Course callback read commit unavailable');
        } catch (\Throwable $e) {
            if ($owned&&$db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /** Post-commit projection uses the same canonical checkout validation,
     * not the old IDPAG-only sum (which would erase the transferred money).
     * Caller holds the settlement mutex and a locked WEB destination row.
     * No write to the ledger or fiscal coverage; the existing sync owns WEB.
     */
    public static function projectedPaid(PDO $db,int $destination,int $idpag,mixed $contract,
        mixed $webPaid,?string $uc130Order):?int
    {
        if (getenv('SIF_ENV')!=='development') return null;
        if ($db->inTransaction()) throw new \LogicException('Fresh course collection projection required');
        if (!$db->beginTransaction()) throw new \RuntimeException('Course projection read unavailable');
        try {
            $proof=self::forProjection($db,$destination,$idpag);
            $total=null;
            if ($proof!==null) {
                if ($uc130Order!==null) throw new \DomainException('REVIEW: incompatible UC130 and UC071 projection');
                $contractCents=self::cents($contract);$webCents=self::cents($webPaid);
                $q=$db->prepare("SELECT COALESCE(SUM(IMPORT),0) FROM payment_transaction
                    WHERE IDPAG=? AND ESTAT='CONFIRMED' AND TIPUS_MOVIMENT='CHARGE'");
                if (!$q||!$q->execute([$idpag])) throw new \RuntimeException('Course direct receipt total unavailable');
                $total=$proof['already_paid_cents']+self::cents($q->fetchColumn());
                // Existing guard checks actual allocations, confirmed orders,
                // immutable course lock and zero unreconciled opening amount.
                $checked=(new RedsysCourseSifBalanceGuard())->reconcile(
                    $db,$destination,$idpag,$total,$contractCents,null,false);
                if (($checked['paid_cents']??null)!==$total||($checked['historical_opening_unmigrated']??null)!==false
                    ||$webCents<$proof['already_paid_cents']||$webCents>$total)
                    throw new \DomainException('REVIEW: changed course destination payment projection');
            }
            if (!$db->commit()) throw new \RuntimeException('Course projection read commit unavailable');
            return $total;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /** Only an already committed UC071 transfer to exactly one claimed
     * destination F1 may use ordinary invoice collection for an approved AP
     * discount. This does not grant AP status, change the recipient, create
     * a fiscal scope, or permit a second F1. The real UC004 and billing
     * guards must still validate the invoice total, lines and allocations.
     */
    public static function preissuedStudentClaim(?array $proof,array $claims,int $destination,
        int $idpag,int $paid,int $contract):string
    {
        $uuid=count($claims)===1?($claims[0]['UUID_FACTURA']??null):null;
        $transferred=$proof['already_paid_cents']??null;
        if ($proof===null||!self::uuid($uuid)
            ||($proof['destination']??null)!==$destination||($proof['idpag']??null)!==$idpag
            ||($proof['invoice_uuid']??null)!==$uuid
            ||!is_int($transferred)||$transferred<0
            ||($transferred===0&&(($proof['zero_fiscal']??null)!==true
                ||(!isset($proof['fee_collection'])&&!isset($proof['course_only_collection']))))
            ||$paid<$transferred||$paid>=$contract
            ||(isset($proof['fee_collection'])&&($proof['fee_collection']['total']??null)!==$contract)
            ||(isset($proof['course_only_collection'])&&($proof['course_only_collection']['total']??null)!==$contract))
            throw new \DomainException('REVIEW: Alumne PrisMa invoice collection lacks exact UC071 scope');
        return $uuid;
    }

    /** Before redirecting to Redsys, mirror the atomic UC023 historical
     * coverage requirement for a new fraction. Only the precisely proven,
     * already-issued receipt invoice can supplement the append-only ledger.
     * All other rows must have their existing real claim.
     */
    public static function assertFractionHistory(PDO $db,array $proof,array $invoices):void
    {
        $claims=self::rows($db,"SELECT UUID_FACTURA,COVERED_AMOUNT,BILLING_NIF_CIF
            FROM commercial_course_invoice_coverage WHERE SOURCE_TYPE='CURS' AND SOURCE_ID=?",
            [(string)$proof['destination']]);
        $map=[];
        foreach ($claims as $row) {
            $uuid=$row['UUID_FACTURA']??null;
            if (!self::uuid($uuid)||isset($map[$uuid])||!isset($invoices[$uuid])
                ||self::cents($row['COVERED_AMOUNT']??null)!==self::cents($invoices[$uuid]['TOTAL']??null)
                ||trim((string)($row['BILLING_NIF_CIF']??''))===''
                ||trim((string)$row['BILLING_NIF_CIF'])!==trim((string)($invoices[$uuid]['BILLING_NIF_CIF']??'')))
                throw new \DomainException('REVIEW: course invoice coverage history differs');
            $map[$uuid]=true;
        }
        foreach ($invoices as $uuid=>$invoice) {
            if (!isset($map[$uuid])&&!self::receiptOnlyExistingCoverage($proof,$invoice))
                throw new \DomainException('REVIEW: missing historic course invoice coverage');
        }
        $operations=self::rows($db,"SELECT UUID_FACTURA,CURRENCY FROM commercial_operation
            WHERE (SOURCE_TYPE='CURS' AND SOURCE_ID=?)
              OR (SOURCE_TYPE='CURS_PAYMENT' AND SOURCE_ID LIKE ?)",
            [(string)$proof['destination'],'ID_INSC:'.$proof['destination'].'|IDPAG:%']);
        foreach ($operations as $operation) {
            $invoice=trim((string)($operation['UUID_FACTURA']??''));
            if (($operation['CURRENCY']??null)!=='EUR'||($invoice!==''&&!isset($invoices[$invoice])))
                throw new \DomainException('REVIEW: course commercial invoice history differs');
        }
    }

    /** Input rows are the usual locked checkout/callback movement query.
     * Remove only the exact independently proven children; the existing
     * charge/compensation guards still inspect every remaining row.
     * With no proof the old rejection of transfers remains unchanged.
     */
    public static function partitionMovements(array $rows,?array $proof):array
    {
        if ($proof===null) return ['direct'=>$rows,'transferred_cents'=>0];
        $direct=[];$seen=[];$cents=0;
        foreach ($rows as $row) {
            if (($row['MOVEMENT_TYPE']??null)!=='INTERNAL_TRANSFER') {
                $direct[]=$row;continue;
            }
            $uuid=$row['UUID_MOVEMENT']??null;
            if (!self::uuid($uuid)||isset($seen[$uuid])||!in_array($uuid,$proof['movement_uuids'],true)
                ||(string)($row['ID_INSC_DESTI']??'')!==(string)$proof['destination'])
                throw new \DomainException('REVIEW: collection transfer differs from locked proof');
            $seen[$uuid]=true;$cents+=self::cents($row['IMPORT']??null);
        }
        $ids=array_keys($seen);sort($ids,SORT_STRING);
        if ($ids!==$proof['movement_uuids']||$cents!==$proof['already_paid_cents'])
            throw new \DomainException('REVIEW: incomplete collection transfer');
        return ['direct'=>$direct,'transferred_cents'=>$cents];
    }

    /** The transfer already paid this exact existing invoice, never a new
     * payment_allocation. Retain the direct receipt total from the owner.
     */
    public static function invoicePaid(?array $proof,string $invoice,int $direct,int $coverage):int
    {
        if (isset($proof['native_invoice_coverage'])) {
            $scope=$proof['native_invoice_coverage'];$transferred=$proof['native_transferred_by_invoice'];
            if (!isset($scope[$invoice],$transferred[$invoice])||$scope[$invoice]!==$coverage
                ||$direct<0||$transferred[$invoice]<=0||$direct>$coverage-$transferred[$invoice])
                throw new \DomainException('REVIEW: native invoice collection exceeds sealed coverage');
            return $direct+$transferred[$invoice];
        }
        if ($proof===null||$invoice!==$proof['invoice_uuid']) {
            if (isset($proof['fee_collection'])||isset($proof['course_only_collection'])) throw new \DomainException('REVIEW: additional course-change invoice coverage');
            return $direct;
        }
        $total=$direct+$proof['already_paid_cents'];
        if ((isset($proof['fee_collection'])&&$coverage!==$proof['fee_collection']['total'])
            ||(isset($proof['course_only_collection'])&&$coverage!==$proof['course_only_collection']['total']))
            throw new \DomainException('REVIEW: fee-bearing invoice coverage changed');
        if ($direct<0||$total>$coverage)
            throw new \DomainException('REVIEW: course change invoice paid amount exceeds coverage');
        return $total;
    }

    /** Exact fiscal portfolio for the existing receipt routing policy.
     * No partial/reclassified coverage, no fresh invoice for native UC071. */
    public static function assertNativePortfolio(array $proof,array $invoices,int $contract):void
    {
        $scope=$proof['native_invoice_coverage']??null;
        if ($scope===null) return;
        $actual=[];
        foreach ($invoices as $uuid=>$invoice) $actual[$uuid]=self::cents($invoice['TOTAL']??null);
        ksort($actual,SORT_STRING);ksort($scope,SORT_STRING);
        if ($actual!==$scope||array_sum($scope)!==$contract)
            throw new \DomainException('REVIEW: native invoice portfolio no longer covers the contract');
    }

    /** Detect only native fiscal UC071, without treating any FAC044 or
     * unrelated transfer as the authority for a new payment. */
    public static function hasNativeDestination(PDO $db,int $destination):bool
    {
        if (getenv('SIF_ENV')!=='development') return false;
        return self::rows($db,"SELECT UUID_EVENT FROM course_change_event WHERE TARGET_ENROLLMENT_ID=?
            AND ECONOMIC_ACTION='TRANSITIONAL_FUNDS' AND FISCAL_ACTION='RECTIFY_AND_REISSUE'
            AND JSON_UNQUOTE(JSON_EXTRACT(DECISION_JSON,'$.invoice_scope'))='UC071_EXISTING_INVOICE_SCOPE_V1'
            LIMIT 1",[$destination])!==[];
    }

    /** Atomic repository preflight for the existing fiscal handoffs.
     * The old method name is kept for compatibility with the native caller.
     * Direct allocations alone are not remaining capacity for either route.
     * Only the serialized CURS Redsys owner can collect the existing F1. */
    public static function nativeAtomicPaid(PDO $db,string $invoice,array $payload,int $direct,int $coverage):int
    {
        if (getenv('SIF_ENV')!=='development') return $direct;
        if (!self::uuid($invoice)) return $direct;
        // Identify ALL known fiscal course-change candidates together.
        // A linked document outside the sealed native portfolio is a
        // conflict, not an ordinary invoice. The exact immutable UUID also
        // finds a native/zero event before any fiscal link or transfer exists.
        // Relations, lines and movements identify candidates only; they do
        // not by themselves authorize a receipt.
        $rows=self::rows($db,"SELECT e.TARGET_ENROLLMENT_ID,e.STATUS,e.ECONOMIC_ACTION,e.FISCAL_ACTION FROM course_change_event e
            WHERE e.IDEMPOTENCY_KEY LIKE 'cc2007:%'
              AND ((e.ECONOMIC_ACTION='TRANSITIONAL_FUNDS'
                    AND (e.FISCAL_ACTION='RECTIFY_AND_REISSUE'
                        OR (e.FISCAL_ACTION='NONE'
                            AND JSON_CONTAINS_PATH(e.DECISION_JSON,'one','$.manual_fiscal_resolution'))))
                OR (e.ECONOMIC_ACTION='COLLECT_DIFFERENCE' AND e.FISCAL_ACTION='NONE'
                    AND JSON_UNQUOTE(JSON_EXTRACT(e.DECISION_JSON,'$.subtype'))='UNPAID_FISCAL_V1'))
              AND (EXISTS(SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=? AND r.SOURCE_TYPE='INSCRIPCIO'
                    AND r.SOURCE_ID=CAST(e.TARGET_ENROLLMENT_ID AS CHAR) AND (r.RELATION_TYPE='ORIGIN' OR r.RELATION_TYPE IS NULL))
                OR EXISTS(SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=? AND l.SOURCE_TYPE='INSCRIPCIO'
                    AND l.SOURCE_ID=CAST(e.TARGET_ENROLLMENT_ID AS CHAR))
                OR EXISTS(SELECT 1 FROM enrollment_fund_movement m WHERE m.DESTINATION_UUID_FACTURA=?
                    AND m.ID_INSC_DESTI=e.TARGET_ENROLLMENT_ID AND m.MOVEMENT_TYPE='INTERNAL_TRANSFER')
                OR (e.FISCAL_ACTION='RECTIFY_AND_REISSUE'
                    AND (JSON_UNQUOTE(JSON_EXTRACT(e.DECISION_JSON,'$.fiscal_documents.replacement_invoice_uuid'))=?
                        OR JSON_CONTAINS_PATH(e.DECISION_JSON,'one',?)))
                OR (e.ECONOMIC_ACTION='COLLECT_DIFFERENCE'
                    AND JSON_UNQUOTE(JSON_EXTRACT(e.DECISION_JSON,'$.commercial.fiscal.invoice_uuid'))=?))
            LIMIT 2",[$invoice,$invoice,$invoice,$invoice,'$.fiscal_documents.replacements."'.$invoice.'"',$invoice]);
        if ($rows===[]) return $direct;
        $destination=(int)$rows[0]['TARGET_ENROLLMENT_ID'];$idpag=(int)($payload['idpag']??0);
        if (count($rows)!==1||!self::enabled()||$destination<1||$idpag<1||($rows[0]['STATUS']??null)!=='COMPLETED')
            throw new \DomainException('REVIEW: course replacement is not complete or collection is disabled');
        self::assertAtomicOwner($payload,$destination);
        $proof=self::locked($db,$destination,$idpag);
        if (($rows[0]['FISCAL_ACTION']??null)==='RECTIFY_AND_REISSUE') {
            if ($proof===null) throw new \DomainException('REVIEW: native replacement scope unavailable');
            return self::nativeAtomicPaidFromProof($proof,$invoice,$payload,$direct,$coverage);
        }
        if (($rows[0]['FISCAL_ACTION']??null)!=='NONE')
            throw new \DomainException('REVIEW: unknown course replacement fiscal action');
        if (($rows[0]['ECONOMIC_ACTION']??null)==='COLLECT_DIFFERENCE'){
            // No transfer exists here. Still require the real zero fiscal
            // obligation and terminal ACK before any positive allocation.
            if ($proof===null) throw new \DomainException('REVIEW: zero-paid replacement unavailable');
            if(isset($proof['fee_collection']))self::assertFeeExistingReceipts($db,$proof);
            return self::zeroAtomicPaidFromProof($proof,$invoice,$payload,$direct,$coverage);
        }
        if (($rows[0]['ECONOMIC_ACTION']??null)!=='TRANSITIONAL_FUNDS'||$proof===null||isset($proof['native_invoice_coverage'])||($proof['destination']??null)!==$destination
            ||($proof['idpag']??null)!==$idpag||!self::uuid($proof['invoice_uuid']??null))
            throw new \DomainException('REVIEW: manual replacement scope unavailable');
        if (isset($proof['fee_collection']))
            self::assertFeeExistingReceipts($db,$proof);
        $prior=null;
        if ($invoice!==$proof['invoice_uuid']) {
            // A later confirmed fraction may need a new F1 ONLY when the
            // original replacement actually covered receipts, not the
            // whole obligation. Check the real immutable fiscal shape.
            $old=self::rows($db,"SELECT f.UUID_FACTURA,f.TIPUS_SERIE,f.TIPUS_FACTURA,f.ESTAT_FACTURA,
                f.EMESA_ABANS_COBRAMENT,f.TOTAL,
                (SELECT MIN(fr.FISCAL_ORDER) FROM factura_registres fr WHERE fr.UUID_FACTURA=f.UUID_FACTURA) AS ISSUE_ORDER,
                EXISTS(SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA AND
                    (r.SOURCE_TYPE IS NULL OR r.SOURCE_TYPE<>'INSCRIPCIO' OR r.SOURCE_ID IS NULL
                    OR r.SOURCE_ID<>? OR r.RELATION_TYPE IS NULL OR r.RELATION_TYPE<>'ORIGIN')) AS HAS_OTHER_RELATIONS,
                EXISTS(SELECT 1 FROM factura_rectificacio c WHERE c.UUID_FACTURA_RECTIFICADA=f.UUID_FACTURA
                    OR c.UUID_FACTURA_RECTIFICATIVA=f.UUID_FACTURA) AS HAS_RECTIFICATION
                FROM factura f WHERE f.UUID_FACTURA=? FOR UPDATE",[(string)$destination,$proof['invoice_uuid']]);
            if (count($old)!==1) throw new \DomainException('REVIEW: original receipt-only F1 unavailable');
            $prior=$old[0];
        }
        return self::manualAtomicPaidFromProof($proof,$invoice,$payload,$direct,$coverage,$prior);
    }

    /** The owner, not payload claims, supplies the destination. The actual
     * locked evidence/settlement mutex is checked after this route test. */
    public static function assertAtomicOwner(array $payload,int $destination):void
    {
        if ($destination<1||(int)($payload['inscription_id']??0)!==$destination
            ||($payload['movement_type']??null)!=='CHARGE'||($payload['method']??null)!=='REDSYS'
            ||($payload['source_channel']??null)!=='REDSYS'||!is_string($payload['ds_order']??null)
            ||trim($payload['ds_order'])==='')
            throw new \DomainException('REVIEW: course replacement requires the serialized CURS receipt owner');
    }

    private static function assertAtomicInstallments(array $payload):void
    {
        $items=$payload['allocations']??null;
        if (!is_array($items)||!array_is_list($items)||$items===[]) throw new \DomainException('REVIEW: missing existing invoice allocation');
        foreach($items as $a) if (($a['allocation_type']??null)!=='INSTALLMENT_PAYMENT')
            throw new \DomainException('REVIEW: replacement requires an existing invoice collection');
    }

    /** Exact sealed portfolio. A native partial-fee event can only collect
     * the existing F1; a native multi-invoice receipt cannot introduce a
     * new document or duplicate its allocation through a second entry. */
    public static function nativeAtomicPaidFromProof(array $proof,string $invoice,array $payload,int $direct,int $coverage):int
    {
        self::assertAtomicOwner($payload,$proof['destination']??0);
        self::assertAtomicInstallments($payload);
        $scope=$proof['native_invoice_coverage']??null;
        if ((int)($payload['idpag']??0)!==($proof['idpag']??null)
            ||!is_array($scope)||!self::uuid($invoice)||($scope[$invoice]??null)!==$coverage||$coverage<=0)
            throw new \DomainException('REVIEW: native replacement scope unavailable');
        $seen=[];
        foreach($payload['allocations'] as $a){
            $id=$a['uuid_factura']??null;
            if(!self::uuid($id)||!isset($scope[$id])||isset($seen[$id]))
                throw new \DomainException('REVIEW: allocation outside native replacement portfolio');
            $seen[$id]=true;
        }
        if(!isset($seen[$invoice])||(($proof['partial_multi_fee']??false)===true
            &&(count($seen)!==1||($proof['invoice_uuid']??null)!==$invoice)))
            throw new \DomainException('REVIEW: native replacement allocation differs');
        return self::invoicePaid($proof,$invoice,$direct,$coverage);
    }

    /** The zero-money change already has an entire prior-issued F1.
     * Its first collection uses that same obligation; cannot allocate
     * against a second F1 or a synthetic transfer. */
    public static function zeroAtomicPaidFromProof(array $proof,string $invoice,array $payload,int $direct,int $coverage):int
    {
        self::assertAtomicOwner($payload,$proof['destination']??0);
        self::assertAtomicInstallments($payload);
        if (($proof['zero_fiscal']??null)!==true||($proof['already_paid_cents']??null)!==0
            ||!self::uuid($invoice)||($proof['invoice_uuid']??null)!==$invoice
            ||(int)($payload['idpag']??0)!==($proof['idpag']??null)
            ||isset($proof['fee_collection'])===isset($proof['course_only_collection'])
            ||count($payload['allocations'])!==1||($payload['allocations'][0]['uuid_factura']??null)!==$invoice
            ||$direct<0||$coverage<=0||$direct>$coverage)
            throw new \DomainException('REVIEW: zero-paid replacement payment identity differs');
        return self::invoicePaid($proof,$invoice,$direct,$coverage);
    }

    /** Pure counterpart for the previously validated manual scope.
     * New F1 for a later receipt remains on the original UC023 path;
     * never treat a prior full-obligation F1 like a receipt-only invoice.
     * No invented allocation or change to the original payment identity. */
    public static function manualAtomicPaidFromProof(array $proof,string $invoice,array $payload,int $direct,int $coverage,?array $prior=null):int
    {
        self::assertAtomicOwner($payload,$proof['destination']??0);
        if ((int)($payload['idpag']??0)!==($proof['idpag']??null)
            ||!self::uuid($invoice)||!self::uuid($proof['invoice_uuid']??null)
            ||!is_int($proof['already_paid_cents']??null)||$proof['already_paid_cents']<=0
            ||$direct<0||$coverage<=0||$direct>$coverage)
            throw new \DomainException('REVIEW: manual replacement payment identity differs');
        if($invoice===$proof['invoice_uuid']){
            self::assertAtomicInstallments($payload);
            if(count($payload['allocations'])!==1||($payload['allocations'][0]['uuid_factura']??null)!==$invoice)
                throw new \DomainException('REVIEW: manual replacement requires one existing invoice allocation');
            return self::invoicePaid($proof,$invoice,$direct,$coverage);
        }
        if ($prior===null||isset($proof['fee_collection'])||isset($proof['course_only_collection'])
            ||!self::receiptOnlyExistingCoverage($proof,$prior))
            throw new \DomainException('REVIEW: additional manual replacement invoice coverage');
        return $direct;
    }

    /** One independently approved pre-existing, receipt-only F1 may not
     * have a UC023 claim. Recognize it as existing coverage, never insert a
     * historic claim. No other invoice is exempted from UC023's ledger.
     * This is ONLY relevant when a later confirmed receipt needs a new F1.
     */
    public static function receiptOnlyExistingCoverage(?array $proof,array $invoice):bool
    {
        return $proof!==null&&($invoice['UUID_FACTURA']??null)===$proof['invoice_uuid']
            &&($invoice['TIPUS_SERIE']??null)==='A'&&($invoice['TIPUS_FACTURA']??null)==='F1'
            &&($invoice['ESTAT_FACTURA']??null)==='ISSUED'
            &&in_array($invoice['EMESA_ABANS_COBRAMENT']??null,[0,'0'],true)
            &&(int)($invoice['ISSUE_ORDER']??0)>0
            &&(int)($invoice['HAS_OTHER_RELATIONS']??1)===0
            &&(int)($invoice['HAS_RECTIFICATION']??1)===0
            &&self::cents($invoice['TOTAL']??null)===$proof['already_paid_cents'];
    }

    private static function hasZeroEvent(PDO $db,int $destination):bool
    {
        $rows=self::rows($db,"SELECT DECISION_JSON FROM course_change_event WHERE TARGET_ENROLLMENT_ID=?
            AND IDEMPOTENCY_KEY LIKE 'cc2007:%' AND ECONOMIC_ACTION='COLLECT_DIFFERENCE' LIMIT 2",[$destination]);
        foreach ($rows as $row) if (TransitionalCourseChangeUnpaidFiscalEvent::isUnpaid($row)) return true;
        return false;
    }

    /** A fiscal transfer decision can be present without its scoped child.
     * Both native and manual paths must stop checkout in that interval.
     * An incomplete/ambiguous native decision also fails closed. */
    private static function hasPaidFiscalEvent(PDO $db,int $destination):bool
    {
        return self::rows($db,"SELECT UUID_EVENT FROM course_change_event WHERE TARGET_ENROLLMENT_ID=?
            AND IDEMPOTENCY_KEY LIKE 'cc2007:%' AND ECONOMIC_ACTION='TRANSITIONAL_FUNDS'
            AND (FISCAL_ACTION='RECTIFY_AND_REISSUE' OR (FISCAL_ACTION='NONE'
                AND JSON_CONTAINS_PATH(DECISION_JSON,'one','$.manual_fiscal_resolution'))) LIMIT 1",[$destination])!==[];
    }

    /** Candidate detection is not approval. Shared by disabled checkout and
     * WEB projection; ordinary enrollments never acquire UC071 evidence. */
    private static function hasCollectionCandidate(PDO $db,int $destination):bool
    {
        $rows=self::rows($db,"SELECT m.UUID_MOVEMENT FROM enrollment_fund_movement m
            WHERE m.ID_INSC_DESTI=? AND m.MOVEMENT_TYPE='INTERNAL_TRANSFER'
              AND (m.IDEMPOTENCY_KEY LIKE 'cc2007:%' OR EXISTS (
                SELECT 1 FROM course_change_event e
                WHERE e.TARGET_ENROLLMENT_ID=m.ID_INSC_DESTI AND e.IDEMPOTENCY_KEY LIKE 'cc2007:%'))
            LIMIT 1",[$destination]);
        return $rows!==[]||self::hasZeroEvent($db,$destination)||self::hasPaidFiscalEvent($db,$destination);
    }

    /** Null only for an enrollment with no incoming TRANSFER or zero-paid UC071 invoice. An ambiguous,
     * unscoped, reversed or incompletely acknowledged transfer is REVIEW.
     * The caller owns the DEV CURS checkout/settlement lock and transaction.
     */
    public static function locked(PDO $db,int $destination,?int $idpag=null,?string $pendingFeePayment=null):?array
    {
        if (!$db->inTransaction()||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||$destination<1||($idpag!==null&&$idpag<1))
            throw new \LogicException('Locked course collection evidence required');
        $incoming=self::rows($db,"SELECT UUID_MOVEMENT FROM enrollment_fund_movement
            WHERE ID_INSC_DESTI=? AND MOVEMENT_TYPE='INTERNAL_TRANSFER' ORDER BY UUID_MOVEMENT LIMIT 257",
            [$destination]);
        if ($incoming===[]&&!self::hasZeroEvent($db,$destination)) {
            if(self::hasPaidFiscalEvent($db,$destination))
                throw new \DomainException('REVIEW: fiscal replacement transfer not complete');
            return null;
        }
        if (getenv('SIF_ENV')!=='development'||getenv('SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV')!=='1'
            ||$db->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev')
            throw new \DomainException('REVIEW: transitional course collection not enabled');
        $locks=self::rows($db,'SELECT (IS_USED_LOCK(?)=CONNECTION_ID()) AS checkout,
            (IS_USED_LOCK(?)=CONNECTION_ID()) AS settlement',
            ['sif:uc014:course:'.$destination,'SIF.CURS.'.substr(hash('sha256',(string)$destination),0,40)]);
        if (count($locks)!==1||((int)$locks[0]['checkout']!==1&&(int)$locks[0]['settlement']!==1))
            throw new \DomainException('REVIEW: collection requires the existing enrollment mutex');
        [$proof,$rows,$status]=self::readProvenanceLocked($db,$destination,$idpag,$pendingFeePayment);
        // Link generation may prepare the notice before closure, but an
        // actual checkout/callback cannot collect until the event is final.
        if ($status!=='COMPLETED') throw new \DomainException('REVIEW: course change not complete for collection');
        if (isset($proof['fee_collection'])) {
            $f=$proof['fee_collection'];
            $anchor=TransitionalCourseChangeFiscalResolution::assertCollectibleFeeInvoice($db,$proof['invoice_uuid'],
                $destination,$f['price'],$f['fee'],$f['fee_line_id']);
            if ((($proof['zero_fiscal']??false)===true||($proof['partial_multi_fee']??false)===true)&&$anchor!==$f['course_line_id'])
                throw new \DomainException('REVIEW: course invoice anchor changed');
            $proof['fee_collection']['course_line_id']=$anchor;
            $proof['fee_collection']['direct_by_payment']=self::feeDirectMovements($proof,$rows);
        } elseif (isset($proof['course_only_collection'])) {
            $f=$proof['course_only_collection'];
            if (($proof['zero_fiscal']??null)!==true||$f['price']!==$f['total']
                ||TransitionalCourseChangeFiscalResolution::assertCollectibleUnpaidInvoice(
                    $db,$proof['invoice_uuid'],$destination,$f['price'],0,null)!==$f['course_line_id'])
                throw new \DomainException('REVIEW: original course-only invoice anchor changed');
            // The ordinary callback may already have registered its
            // payment_allocation before its movement. Reuse its original
            // exact coverage checks, not the special fee allocation path.
            self::feeDirectMovements($proof,$rows);
        }
        return $proof;
    }

    /** Common read of the original committed event, scoped money movement
     * and ACK. PAY always calls through locked() with its existing mutex.
     * The NEW fiscal owner may call through assertCarriedFeeHistory() only
     * to verify a recorded, closed predecessor under the existing FLOW
     * locks; it cannot use this private read as a collection authorization.
     */
    private static function readProvenanceLocked(PDO $db,int $destination,?int $idpag,?string $pendingFeePayment=null):array
    {
        $events=self::rows($db,'SELECT * FROM course_change_event WHERE TARGET_ENROLLMENT_ID=? LIMIT 2',
            [$destination]);
        if (count($events)!==1) throw new \DomainException('REVIEW: original course change unavailable');
        $candidate=$events[0];$key=$candidate['IDEMPOTENCY_KEY']??null;$origin=(int)($candidate['SOURCE_ENROLLMENT_ID']??0);
        if (!is_string($key)||!preg_match('/^cc2007:[a-f0-9]{48}$/D',$key)||$origin<1||$origin===$destination
            ||!CourseChangeRepository::isTransitional($candidate))
            throw new \DomainException('REVIEW: input transfer is not an ordinary transitional course change');
        if (TransitionalCourseChangeUnpaidFiscalEvent::isUnpaid($candidate)) {
            $repo=new CourseChangeRepository(new UuidGenerator());
            $event=$repo->findByUuid($db,$candidate['UUID_EVENT'],true);
            if ($event===null||$repo->movements($db,$candidate['UUID_EVENT'])!==[]||$repo->fiscalEffect($db,$candidate['UUID_EVENT'])!==null)
                throw new \DomainException('REVIEW: zero-paid course event changed');
            // A destination can already have an invitation in an accepted
            // or retryable notice batch. Do not admit real collection before
            // the immutable zero obligation has completed SIF. Otherwise a
            // payment during a partially sent batch would invalidate the
            // zero-paid recovery proof and strand the change.
            if ($event['STATUS']!=='COMPLETED')
                throw new \DomainException('REVIEW: zero-paid course change not complete');
            $decision=TransitionalCourseChangeUnpaidFiscalEvent::validate($event,$repo->phases($db,$event['UUID_EVENT']),$destination,$idpag);
            $proof=TransitionalCourseChangeUnpaidFiscalEvent::collectionProof($decision,$event['UUID_EVENT']);
            $rows=self::rows($db,'SELECT UUID_MOVEMENT,MOVEMENT_TYPE,ID_INSC_ORIGEN,ID_INSC_DESTI,IMPORT,
                UUID_FACTURA,ID_FACTURA_LINIA,UUID_PAYMENT,SOURCE_UUID_FACTURA,DESTINATION_UUID_FACTURA FROM enrollment_fund_movement
                WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? ORDER BY UUID_MOVEMENT LIMIT 1001 FOR UPDATE',[$destination,$destination]);
            if (count($rows)>1000) throw new \DomainException('REVIEW: excessive zero-paid collection history');
            foreach ($rows as $r) if (($r['MOVEMENT_TYPE']??null)!=='EXTERNAL_ALLOCATION'
                ||($r['ID_INSC_ORIGEN']??null)!==null||(string)($r['ID_INSC_DESTI']??'')!==(string)$destination)
                throw new \DomainException('REVIEW: unexpected movement on zero-paid course');
            return [$proof,$rows,(string)$event['STATUS']];
        }
        $decision=json_decode((string)($candidate['DECISION_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        if (($decision['invoice_scope']??null)==='UC071_EXISTING_INVOICE_SCOPE_V1'
            &&($candidate['FISCAL_ACTION']??null)==='RECTIFY_AND_REISSUE') {
            return self::readNativeFiscalLocked($db,$candidate,$destination,$idpag,$pendingFeePayment);
        }
        // The canonical scope verifier takes the existing ordered FLOW
        // locks and checks every child, CONSUMES edge, reversal and seal.
        $batch=TransitionalEnrollmentFundTransferGuard::verifyDurableScopedBatchInTransaction($db,$key);
        $seal=TransitionalEnrollmentInvoiceScopeJournal::load($db,$key,true);
        // The original root payments remain assigned to their original
        // invoice. Do not count them again from a direct allocation on the
        // target invoice if an independent fiscal action also moved one.
        $manifest=$seal['manifest']['proposal']['manifest']??null;
        $payments=[];
        foreach (($manifest['lots']??[]) as $lot) {
            $payment=$lot['uuid_payment']??null;
            if (!self::uuid($payment)) throw new \DomainException('REVIEW: missing original receipt identity');
            $payments[$payment]=true;
        }
        if ($payments===[]||count($payments)>100||!self::uuid($manifest['destination_invoice']??null))
            throw new \DomainException('REVIEW: missing original receipt scope');
        $duplicate=self::rows($db,'SELECT UUID_PAYMENT FROM payment_allocation
            WHERE UUID_FACTURA=? AND UUID_PAYMENT IN ('.implode(',',array_fill(0,count($payments),'?')).')
            LIMIT 1 FOR UPDATE',[$manifest['destination_invoice'],...array_keys($payments)]);
        if ($duplicate!==[]) throw new \DomainException('REVIEW: original receipt also directly allocated to destination');
        $repo=new CourseChangeRepository(new UuidGenerator());
        $event=$repo->findByUuid($db,$candidate['UUID_EVENT'],true);
        if ($event===null||$seal===null||$event['IDEMPOTENCY_KEY']!==$key)
            throw new \DomainException('REVIEW: original collection evidence changed');
        $phases=$repo->phases($db,$event['UUID_EVENT']);
        $economic=json_decode((string)($phases[2]['DETAILS_JSON']??''),true,16,JSON_THROW_ON_ERROR);
        $operation=$economic['projection_operation']??null;
        if (!self::sha($operation)) throw new \DomainException('REVIEW: missing original economic ACK');
        $journal=(new TransitionalEnrollmentPaymentProjection())->load($db,$operation);
        if ($journal===null||$repo->movements($db,$event['UUID_EVENT'])!==[]
            ||$repo->fiscalEffect($db,$event['UUID_EVENT'])!==null)
            throw new \DomainException('REVIEW: original transitional journal unavailable');
        // Re-read ALL current destination movements under FLOW after scope
        // verification. A reversal, onward transfer, refund or compensation
        // is not a collectible ordinary course under this deliberately narrow
        // handoff. New independent CHARGE receipts retain their own payment.
        $rows=self::rows($db,'SELECT UUID_MOVEMENT,MOVEMENT_TYPE,ID_INSC_ORIGEN,ID_INSC_DESTI,IMPORT,
            UUID_FACTURA,ID_FACTURA_LINIA,UUID_PAYMENT,SOURCE_UUID_FACTURA,DESTINATION_UUID_FACTURA FROM enrollment_fund_movement
            WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? ORDER BY UUID_MOVEMENT LIMIT 1001 FOR UPDATE',
            [$destination,$destination]);
        $proof=self::validate($destination,$idpag,$event,$phases,$seal,$batch,$journal,$rows);
        return [$proof,$rows,(string)$event['STATUS']];
    }

    /** Native fiscal handoff is a different seal from the manual V1
     * journal. Use the existing multi-scope verifier and bind EVERY child
     * and replacement to the same committed economic and academic ACK. */
    private static function readNativeFiscalLocked(PDO $db,array $candidate,int $destination,?int $idpag,?string $pendingFeePayment=null):array
    {
        // Acquire the same ordered FLOW locks before reading event and
        // invoice rows; the existing verifier will re-enter those locks.
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,[(int)$candidate['SOURCE_ENROLLMENT_ID'],$destination]);
        $repo=new CourseChangeRepository(new UuidGenerator());
        $event=$repo->findByUuid($db,$candidate['UUID_EVENT'],true);
        if ($event===null||$event['IDEMPOTENCY_KEY']!==$candidate['IDEMPOTENCY_KEY']
            ||$repo->movements($db,$event['UUID_EVENT'])!==[])
            throw new \DomainException('REVIEW: native course event changed');
        $decision=json_decode((string)$event['DECISION_JSON'],true,32,JSON_THROW_ON_ERROR);
        $phases=$repo->phases($db,$event['UUID_EVENT']);
        $economic=json_decode((string)($phases[2]['DETAILS_JSON']??''),true,16,JSON_THROW_ON_ERROR);
        $operation=$economic['projection_operation']??null;
        if (!self::sha($operation)||!self::uuid($decision['uuid_operation']??null))
            throw new \DomainException('REVIEW: native economic ACK unavailable');
        $journal=(new TransitionalEnrollmentPaymentProjection())->load($db,$operation);
        if ($journal===null) throw new \DomainException('REVIEW: native projection journal unavailable');
        $plan=TransitionalEnrollmentPaymentProjection::normalizeStored($journal['plan']??[]);
        $batch=TransitionalCourseChangeScopedTransfer::verifiedBatch($db,$decision['uuid_operation'],$plan['movements']);
        if ($batch===null) throw new \DomainException('REVIEW: native scope seal unavailable');
        $rows=self::rows($db,'SELECT UUID_MOVEMENT,MOVEMENT_TYPE,ID_INSC_ORIGEN,ID_INSC_DESTI,IMPORT,
            UUID_FACTURA,ID_FACTURA_LINIA,UUID_PAYMENT,SOURCE_UUID_FACTURA,DESTINATION_UUID_FACTURA FROM enrollment_fund_movement
            WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? ORDER BY UUID_MOVEMENT LIMIT 1001 FOR UPDATE',[$destination,$destination]);
        $proof=self::validateNativeFiscal($destination,$idpag,$event,$phases,$batch,$journal,$rows);
        $documents=$decision['fiscal_documents'];$origin=(int)$event['SOURCE_ENROLLMENT_ID'];
        $multi=TransitionalCourseChangeMultiFiscalHandoff::isMulti($documents);
        $originals=$multi?array_keys($documents['corrections']):[$documents['original_invoice_uuid']];
        TransitionalCourseChangeMultiFiscalHandoff::assertSourceSet($db,$origin,$originals);
        TransitionalCourseChangeMultiFiscalHandoff::assertSourceSet($db,$destination,array_keys($proof['native_invoice_coverage']));
        // Multi verify already checked all child document claims and its
        // anchor. The single handoff also needs the actual durable effect.
        if (!$multi) TransitionalCourseChangeFiscalHandoff::verifyAnchor($db,$event['UUID_EVENT'],$documents);
        // Original payments must remain with their historical allocation.
        // Match ALL new direct receipts by invoice and payment, not just
        // gross totals (a swapped fraction otherwise passes the balance guard).
        $invoices=array_keys($proof['native_invoice_coverage']);
        $allocations=self::rows($db,'SELECT a.UUID_FACTURA,a.UUID_PAYMENT,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,
            p.IDPAG,p.ESTAT,p.TIPUS_MOVIMENT FROM payment_allocation a JOIN payment_transaction p
            ON p.UUID_PAYMENT=a.UUID_PAYMENT WHERE a.UUID_FACTURA IN ('.implode(',',array_fill(0,count($invoices),'?')).')
            ORDER BY a.UUID_FACTURA,a.UUID_PAYMENT LIMIT 1001 FOR UPDATE',$invoices);
        if(($proof['partial_multi_fee']??false)===true&&$pendingFeePayment!==null){
            // Only the owning allocation callback may observe the one
            // just-inserted allocation before its physical movement.
            $allocations=self::priorFeeAllocations($proof,$rows,$allocations,$pendingFeePayment);
        }
        self::assertNativeDirectReceipts($proof,$rows,$allocations);
        // The ordinary allocation owner has exactly one positive enrollment
        // line per collectible F1. Recheck the historic direct lot anchor;
        // identical payment and invoice amounts alone do not prove the line.
        $lineIds=[];
        foreach ($rows as $r) {
            if ($r['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION') continue;
            $invoice=$r['UUID_FACTURA'];
            if (!isset($lineIds[$invoice])) {
                $lines=self::rows($db,"SELECT ID FROM factura_linia WHERE UUID_FACTURA=? AND SOURCE_TYPE='INSCRIPCIO'
                    AND SOURCE_ID=? AND TOTAL>0 LIMIT 2 FOR UPDATE",[$invoice,(string)$destination]);
                if (count($lines)!==1||(int)$lines[0]['ID']<1)
                    throw new \DomainException('REVIEW: native direct receipt line unavailable');
                $lineIds[$invoice]=(int)$lines[0]['ID'];
            }
            if ((int)($r['ID_FACTURA_LINIA']??0)!==$lineIds[$invoice])
                throw new \DomainException('REVIEW: native direct receipt line changed');
        }
        return [$proof,$rows,(string)$event['STATUS']];
    }

    /** Pure validation of a batch already read by verifiedBatch(). The
     * native writer never creates new cash receipts for a scoped transfer. */
    public static function validateNativeFiscal(int $destination,?int $idpag,array $event,array $phases,
        array $batch,array $journal,array $rows):array
    {
        $d=json_decode((string)($event['DECISION_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        $origin=(int)($event['SOURCE_ENROLLMENT_ID']??0);$eventId=$event['UUID_EVENT']??null;
        $digest=$d['approval_sha256']??null;$key=$event['IDEMPOTENCY_KEY']??null;
        $p=$batch['manifest']['payload']??null;$children=$batch['children']??null;
        $documents=$d['fiscal_documents']??null;$price=$d['fiscal_target_cents']??null;
        if (!is_array($d)||($d['mode']??null)!=='TRANSITIONAL_2007'
            ||($d['invoice_scope']??null)!=='UC071_EXISTING_INVOICE_SCOPE_V1'
            ||($d['fiscal_action']??null)!=='RECTIFY_AND_REISSUE'
            ||($event['FISCAL_ACTION']??null)!=='RECTIFY_AND_REISSUE'
            ||($event['ECONOMIC_ACTION']??null)!=='TRANSITIONAL_FUNDS'
            ||array_key_exists('manual_fiscal_resolution',$d)
            ||($event['STATUS']??null)!=='COMPLETED'||!self::uuid($eventId)||!self::sha($digest)
            ||($event['PREVIEW_FINGERPRINT']??null)!==$digest||($batch['course_event']??null)!==$eventId
            ||($batch['approval_sha256']??null)!==$digest||!self::uuid($d['uuid_operation']??null)
            ||!is_string($key)||!preg_match('/^cc2007:[a-f0-9]{48}$/D',$key)
            ||$origin<1||$destination<1||$origin===$destination||(int)($event['TARGET_ENROLLMENT_ID']??0)!==$destination
            ||($d['target_enrollment_id']??null)!==$destination||!is_string($event['ACTOR_ID']??null)||trim($event['ACTOR_ID'])===''
            ||!is_array($p)||($p['uuid_operation']??null)!==$d['uuid_operation']||($p['idempotency_key']??null)!==$key
            ||($p['id_insc_origin']??null)!==$origin||($p['id_insc_destination']??null)!==$destination
            ||!is_array($children)||$children===[]||count($children)>256||count($rows)>1000
            ||!is_array($documents)||!is_int($price)||$price<=0)
            throw new \DomainException('REVIEW: native collection scope changed');
        $nativeFee=TransitionalCourseChangeMultiFiscalHandoff::isFeeSchema($documents['schema']??null);
        $partial=TransitionalCourseChangeMultiFiscalHandoff::isPartialFeeSchema($documents['schema']??null);
        $mixed=($documents['schema']??null)===TransitionalCourseChangeMultiFiscalHandoff::PARTIAL_MIXED_SCHEMA;
        if($nativeFee){
            $fees=$d['management_fee_breakdown']??null;
            if(!is_array($fees)||count($fees)!==4||!TransitionalCourseChangeMultiFiscalHandoff::feeScopeMatches($documents,$price)
                ||($fees['prior']??null)!==0||($fees['increment']??null)!==$documents['fee_scope']['fee_cents']
                ||($fees['price']??null)!==$documents['fee_scope']['course_cents']||($fees['total']??null)!==$price
                ||!is_int($documents['fee_line_id']??null)||$documents['fee_line_id']<=0||!self::sha($documents['fee_lines_sha256']??null))
                throw new \DomainException('REVIEW: native fee coverage differs');
            if($partial&&(!is_int($documents['course_line_id']??null)||$documents['course_line_id']<=0
                ||$documents['course_line_id']===$documents['fee_line_id']
                ||array_key_exists('reserve_by_lot',$documents)||!is_array($documents['corrections']??null)
                ||count($documents['corrections'])<2||count($documents['corrections'])>16
                ||!is_array($documents['pairs']??null)))
                throw new \DomainException('REVIEW: partial multi-fee coverage differs');
            if($mixed||($documents['schema']??null)===TransitionalCourseChangeMultiFiscalHandoff::FEE_UNFUNDED_SCHEMA){
                $unfunded=$documents['unfunded_originals']??null;
                $corrections=$documents['corrections']??null;$pairs=$documents['pairs']??null;$reserve=$mixed?[]:($documents['reserve_by_lot']??null);
                if(!is_array($unfunded)||!array_is_list($unfunded)||$unfunded===[]||count($unfunded)>=64
                    ||count(array_unique($unfunded,SORT_REGULAR))!==count($unfunded)
                    ||!self::sha($documents['unfunded_sha256']??null)||!is_array($corrections)
                    ||!is_array($pairs)||!is_array($reserve)||($mixed&&count($unfunded)>=count($corrections)))
                    throw new \DomainException('REVIEW: native unpaid fee source differs');
                $sorted=$unfunded;sort($sorted,SORT_STRING);
                if($sorted!==$unfunded) throw new \DomainException('REVIEW: unordered native unpaid fee scope');
                foreach($unfunded as $invoice)
                    if(!self::uuid($invoice)||!isset($corrections[$invoice])||isset($pairs[$invoice])||in_array($invoice,$reserve,true))
                        throw new \DomainException('REVIEW: native unpaid fee source differs');
            }elseif(array_key_exists('unfunded_originals',$documents)||array_key_exists('unfunded_sha256',$documents))
                throw new \DomainException('REVIEW: unexpected native unpaid fee source');
        }elseif(array_key_exists('management_fee_breakdown',$d)) throw new \DomainException('REVIEW: unexpected native fee coverage');
        $coverage=TransitionalCourseChangeMultiFiscalHandoff::isMulti($documents)?($documents['replacements']??[]):
            [($documents['replacement_invoice_uuid']??'')=>$price];
        if (!is_array($coverage)||$coverage===[]||count($coverage)>64||array_sum($coverage)!==$price)
            throw new \DomainException('REVIEW: native replacement coverage differs');
        $transferred=[];$seen=[];$total=0;
        foreach ($coverage as $invoice=>$cents) {
            if (!self::uuid($invoice)||!is_int($cents)||$cents<=0)
                throw new \DomainException('REVIEW: invalid native replacement coverage');
            $transferred[$invoice]=0;
        }
        foreach ($rows as $r) {
            $uuid=$r['UUID_MOVEMENT']??null;
            if (!self::uuid($uuid)||isset($seen[$uuid])||(string)($r['ID_INSC_DESTI']??'')!==(string)$destination)
                throw new \DomainException('REVIEW: native destination movement differs');
            $seen[$uuid]=true;
            if (($r['MOVEMENT_TYPE']??null)==='EXTERNAL_ALLOCATION') {
                if (isset($children[$uuid])||($r['ID_INSC_ORIGEN']??null)!==null||!isset($coverage[$r['UUID_FACTURA']??'']))
                    throw new \DomainException('REVIEW: unrelated native destination receipt');
                continue;
            }
            $c=$children[$uuid]['input']??null;$invoice=$r['DESTINATION_UUID_FACTURA']??null;
            $n=self::cents($r['IMPORT']??null);
            if (($r['MOVEMENT_TYPE']??null)!=='INTERNAL_TRANSFER'||!is_array($c)||!isset($coverage[$invoice])
                ||(string)($r['ID_INSC_ORIGEN']??'')!==(string)$origin
                ||($c['source_invoice']??null)!==($r['SOURCE_UUID_FACTURA']??null)
                ||($c['destination_invoice']??null)!==$invoice||self::cents($c['amount']??null)!==$n
                ||($r['UUID_PAYMENT']??null)!==null||($r['UUID_FACTURA']??null)!==null
                ||($r['ID_FACTURA_LINIA']??null)!==null||$n<=0||$n>$coverage[$invoice]-$transferred[$invoice])
                throw new \DomainException('REVIEW: changed native transfer child');
            $transferred[$invoice]+=$n;$total+=$n;
        }
        $moves=array_keys($children);sort($moves,SORT_STRING);
        if($partial||($documents['schema']??null)===TransitionalCourseChangeMultiFiscalHandoff::FEE_UNFUNDED_SCHEMA){
            $unfunded=$unfunded??[];
            // The independently proven unpaid invoice is never an economic
            // source, even if a corrupted event/child claims the contrary.
            $actualPairs=[];
            foreach($rows as $r){
                if(($r['MOVEMENT_TYPE']??null)!=='INTERNAL_TRANSFER')continue;
                $source=$r['SOURCE_UUID_FACTURA'];$target=$r['DESTINATION_UUID_FACTURA'];
                if(!self::uuid($source)||!isset($documents['corrections'][$source])||in_array($source,$unfunded,true))
                    throw new \DomainException('REVIEW: unpaid fee invoice cannot fund transfer');
                $actualPairs[$source]=[$target];
            }
            if(($partial&&array_diff_key($documents['corrections'],$actualPairs,array_fill_keys($unfunded,true))!==[])||$actualPairs===[]||TransitionalCourseChangeEventBinding::digest($actualPairs)
                !==TransitionalCourseChangeEventBinding::digest($documents['pairs']))
                throw new \DomainException('REVIEW: V5 fee transfer pairs differ');
        }
        if (array_diff($moves,array_keys($seen))!==[]||$total!==self::cents($p['amount']??null)
            ||in_array(0,$transferred,true)||$total>$price||($nativeFee&&$total!==($partial?$documents['fee_scope']['transferred_cents']:$price)))
            throw new \DomainException('REVIEW: incomplete native invoice transfer');
        $indexed=self::assertTransferAck($destination,$idpag,$event,$phases,$journal,$moves,$total);
        if($partial&&$indexed[$destination]['idpag']!==$documents['fee_scope']['destination_idpag'])
            throw new \DomainException('REVIEW: partial multi-fee IDPAG changed');
        ksort($coverage,SORT_STRING);ksort($transferred,SORT_STRING);
        $payments=[];
        foreach ($batch['manifest']['groups']??[] as $g) foreach ($g['proposal']['manifest']['lots']??[] as $lot) {
            if (!self::uuid($lot['uuid_payment']??null))
                throw new \DomainException('REVIEW: missing original native receipt');
            $payments[$lot['uuid_payment']]=true;
        }
        if ($payments===[]||count($payments)>100) throw new \DomainException('REVIEW: missing native payment roots');
        return ['event'=>$eventId,'idpag'=>$indexed[$destination]['idpag'],'destination'=>$destination,
            'already_paid_cents'=>$total,'invoice_uuid'=>count($coverage)===1?array_key_first($coverage):null,
            'movement_uuids'=>$moves,'native_invoice_coverage'=>$coverage,'native_transferred_by_invoice'=>$transferred,
            'native_original_payments'=>array_keys($payments)]
            +($partial?['partial_multi_fee'=>true,'fee_collection'=>[
                'price'=>$documents['fee_scope']['course_cents'],'fee'=>$documents['fee_scope']['fee_cents'],'total'=>$price,
                'course_line_id'=>$documents['course_line_id'],'fee_line_id'=>$documents['fee_line_id'],'course_first'=>true]]:[]);
    }

    /** One exact direct receipt may have a separate allocation on multiple
     * existing F1s. Do not equate any original payment with a fresh charge. */
    public static function priorFeeAllocations(array $proof,array $moves,array $allocations,string $payment):array
    {
        if(($proof['partial_multi_fee']??false)!==true||!self::uuid($payment)||in_array($payment,$proof['native_original_payments'],true)
            ||count($allocations)>1000)throw new \DomainException('REVIEW: unrelated pending fee receipt');
        foreach($moves as $row)if(($row['UUID_PAYMENT']??null)===$payment)return $allocations; // exact replay
        $matches=0;$out=[];
        foreach($allocations as $row){
            if(($row['UUID_PAYMENT']??null)!==$payment){$out[]=$row;continue;}
            if(++$matches!==1||($row['UUID_FACTURA']??null)!==$proof['invoice_uuid']||self::cents($row['IMPORT_ASSIGNAT']??null)<=0
                ||($row['TIPUS_ASSIGNACIO']??null)!=='INSTALLMENT_PAYMENT'||($row['TIPUS_MOVIMENT']??null)!=='CHARGE'
                ||($row['ESTAT']??null)!=='CONFIRMED'||(string)($row['IDPAG']??'')!==(string)$proof['idpag'])
                throw new \DomainException('REVIEW: invalid pending fee allocation');
        }
        if($matches!==1)throw new \DomainException('REVIEW: pending fee allocation missing');
        return $out;
    }

    public static function assertNativeDirectReceipts(array $proof,array $moves,array $allocations):void
    {
        $expected=[];$actual=[];$totals=array_fill_keys(array_keys($proof['native_invoice_coverage']),0);
        foreach ($moves as $r) {
            if (($r['MOVEMENT_TYPE']??null)!=='EXTERNAL_ALLOCATION') continue;
            $p=$r['UUID_PAYMENT']??null;$invoice=$r['UUID_FACTURA']??null;
            $n=self::cents($r['IMPORT']??null);
            if (!self::uuid($p)||in_array($p,$proof['native_original_payments'],true)||!isset($totals[$invoice])
                ||isset($expected[$invoice.'|'.$p])||$n<=0
                ||(string)($r['ID_INSC_DESTI']??'')!==(string)$proof['destination']||($r['ID_INSC_ORIGEN']??null)!==null)
                throw new \DomainException('REVIEW: invalid direct native course movement');
            $expected[$invoice.'|'.$p]=$n;$totals[$invoice]+=$n;
        }
        if (count($allocations)>1000) throw new \DomainException('REVIEW: excessive native receipt history');
        foreach ($allocations as $r) {
            $p=$r['UUID_PAYMENT']??null;$invoice=$r['UUID_FACTURA']??null;$key=$invoice.'|'.$p;
            $n=self::cents($r['IMPORT_ASSIGNAT']??null);
            if (!self::uuid($p)||in_array($p,$proof['native_original_payments'],true)||!isset($totals[$invoice])
                ||isset($actual[$key])||$n<=0||($r['TIPUS_MOVIMENT']??null)!=='CHARGE'
                ||($r['ESTAT']??null)!=='CONFIRMED'||(string)($r['IDPAG']??'')!==(string)$proof['idpag']
                ||!in_array($r['TIPUS_ASSIGNACIO']??null,['INSTALLMENT_PAYMENT','INVOICE_PAYMENT'],true)
                ||(($proof['partial_multi_fee']??false)===true&&($r['TIPUS_ASSIGNACIO']??null)!=='INSTALLMENT_PAYMENT'))
                throw new \DomainException('REVIEW: invalid direct native invoice allocation');
            $actual[$key]=$n;
        }
        ksort($expected,SORT_STRING);ksort($actual,SORT_STRING);
        if ($expected!==$actual) throw new \DomainException('REVIEW: native receipts do not match fiscal allocations');
        foreach ($totals as $invoice=>$direct)
            self::invoicePaid($proof,$invoice,$direct,$proof['native_invoice_coverage'][$invoice]);
    }

    /** UC071 NEW only: a previously partially paid destination may be the
     * source of a successive change. Its prior F1 is now being rectified by
     * the NEW independently resolved fiscal plan, so it is intentionally
     * no longer collectible. Reuse its original seal and ACK, not PAY's
     * unrectified-document gate. No fiscal effect, receipt or debit here.
     * The caller has already verified the new source F1/rectification
     * scope and will repeat all checks inside the existing owner locks.
     */
    public static function assertCarriedFeeHistory(PDO $db,array $approval,int $originalPrice,array $sourceLines):void
    {
        if (!self::enabled()||!$db->inTransaction()
            ||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||$db->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev')
            throw new \LogicException('Locked DEV predecessor evidence required');
        $fees=TransitionalCourseChangeFiscalResolution::feePlan($approval);
        $manual=TransitionalCourseChangeFiscalResolution::envelope($approval);
        $origin=$approval['origin']??null;$paid=$approval['amounts']['paid']??null;
        $m=$approval['invoice_scope_proposal']['manifest']??null;
        $idpag=$approval['baseline'][$origin]['idpag']??null;
        if ($fees===null||$manual===null||$fees['prior']<=0
            ||!is_int($origin)||$origin<=0||!is_int($idpag)||$idpag<=0
            ||!is_int($paid)||$paid<=0||$paid>=$originalPrice
            ||($m['source_enrollment_id']??null)!==$origin||!self::uuid($m['source_invoice']??null))
            throw new \DomainException('REVIEW: missing successor fee scope');
        [$prior,$rows,$status]=self::readProvenanceLocked($db,$origin,$idpag);
        $verified=self::carriedFeeProof($prior,$status,$origin,$idpag,$m['source_invoice'],
            $originalPrice,$fees['prior'],$manual['source_fee_line_id'],$paid,$sourceLines,$rows);
        self::assertFeeExistingReceipts($db,$verified);
    }

    /** Pure cross-check: match the predecessor's exact signed fee coverage,
     * invoice, IDPAG and remaining paid amount to the new source. A changed
     * fee or incomplete predecessor cannot count as paid or be added again. */
    public static function carriedFeeProof(array $prior,string $status,int $origin,int $idpag,string $invoice,
        int $originalPrice,int $carriedFee,int $feeLine,int $paid,array $lines,array $rows):array
    {
        $f=$prior['fee_collection']??null;
        if ($status!=='COMPLETED'||!is_array($f)||($prior['destination']??null)!==$origin
            ||($prior['idpag']??null)!==$idpag||($prior['invoice_uuid']??null)!==$invoice
            ||($f['total']??null)!==$originalPrice||($f['fee']??null)!==$carriedFee
            ||($f['fee_line_id']??null)!==$feeLine||$carriedFee<=0||$paid>=$originalPrice
            ||$originalPrice<=$carriedFee||($f['price']??null)!==$originalPrice-$carriedFee
            ||!is_int($prior['already_paid_cents']??null)||$prior['already_paid_cents']<0
            ||($prior['already_paid_cents']===0&&($prior['zero_fiscal']??null)!==true)
            ||$prior['already_paid_cents']>$paid)
            throw new \DomainException('REVIEW: carried management fees lack original coverage');
        // Original F1's two actual lines are checked even if the new
        // fiscal operation has rectified it. Do NOT re-open its UC004 claim.
        $anchor=TransitionalCourseChangeFiscalResolution::assertFeeLines($lines,$origin,
            $f['price'],$f['fee'],$feeLine,true);
        $prior['fee_collection']['course_line_id']=$anchor;
        $partition=self::partitionMovements($rows,$prior);
        foreach ($partition['direct'] as $row) {
            if (($row['MOVEMENT_TYPE']??null)!=='EXTERNAL_ALLOCATION'
                ||($row['ID_INSC_ORIGEN']??null)!==null
                ||(string)($row['ID_INSC_DESTI']??'')!==(string)$origin)
                throw new \DomainException('REVIEW: unsupported predecessor receipt or exit');
        }
        $map=self::feeDirectMovements($prior,$partition['direct']);
        if ($prior['already_paid_cents']+array_sum($map)!==$paid)
            throw new \DomainException('REVIEW: successive change paid amount differs');
        $prior['fee_collection']['direct_by_payment']=$map;
        return $prior;
    }

    /** Shared paid ACK postcondition; both scope formats bind the same
     * immutable projection and academic/communications checkpoints. */
    private static function assertTransferAck(int $destination,?int $idpag,array $event,array $phases,
        array $journal,array $moves,int $amount):array
    {
        $origin=(int)$event['SOURCE_ENROLLMENT_ID'];$actor=$event['ACTOR_ID'];
        $digest=$event['PREVIEW_FINGERPRINT'];$terminal=$event['STATUS']==='COMPLETED';
        if (count($phases)!==($terminal?5:4)||$amount<=0)
            throw new \DomainException('REVIEW: missing transfer ACK phases');
        $plan=TransitionalEnrollmentPaymentProjection::normalizeStored($journal['plan']??[]);
        if ($plan['kind']!=='TRANSFER'||$plan['movements']!==$moves||count($plan['rows'])!==2
            ||($journal['acknowledged']??null)!==true||!is_array($journal['ack_events']??null))
            throw new \DomainException('REVIEW: missing exact original projection ACK');
        $indexed=array_column($plan['rows'],null,'enrollment_id');
        if (!isset($indexed[$origin],$indexed[$destination])
            ||$indexed[$destination]['before_cents']!==0
            ||$indexed[$destination]['after_cents']!==$amount
            ||($idpag!==null&&$indexed[$destination]['idpag']!==$idpag)
            ||$indexed[$origin]['before_cents']-$indexed[$origin]['after_cents']!==$amount)
            throw new \DomainException('REVIEW: destination receipt baseline differs');
        $expect=[['CONFIRMATION','SUCCEEDED'],['EVENT','COMMITTED'],['ECONOMIC','ACKNOWLEDGED'],['ACADEMIC','COMPLETED']];
        if ($terminal) $expect[]=['COMMUNICATIONS','COMPLETED'];
        $details=[];
        foreach ($expect as $i=>[$phase,$result]) {
            $r=$phases[$i];
            if (($r['PHASE']??null)!==$phase||($r['RESULT']??null)!==$result||($r['ACTOR_ID']??null)!==$actor)
                throw new \DomainException('REVIEW: original course change phase differs');
            $details[]=json_decode((string)($r['DETAILS_JSON']??''),true,16,JSON_THROW_ON_ERROR);
        }
        $economic=$details[2];$academic=$details[3];
        $acks=$journal['ack_events'];ksort($acks,SORT_NUMERIC);
        $savedAcks=$economic['ack_events']??null;
        if (!is_array($savedAcks)) throw new \DomainException('REVIEW: missing economic ACK identities');
        ksort($savedAcks,SORT_NUMERIC);
        if (($details[0]['approval_sha256']??null)!==$digest||($details[1]['target_enrollment_id']??null)!==$destination
            ||($economic['approval_sha256']??null)!==$digest||($economic['projection_operation']??null)!==$plan['operation']
            ||($economic['projection_sha256']??null)!==$plan['sha256']||$savedAcks!==$acks
            ||array_keys($acks)!==array_keys($indexed)
            ||($academic['approval_sha256']??null)!==$digest||($academic['target_enrollment_id']??null)!==$destination
            ||($academic['economic_checkpoint_sha256']??null)!==TransitionalCourseChangeAcademicClosure::digest($economic)
            ||!self::sha($academic['web_closure_sha256']??null)||!self::sha($academic['moodle_ack_sha256']??null)
            ||($terminal&&($details[4]['academic_ack_sha256']??null)!==TransitionalCourseChangeAcademicClosure::digest($academic)))
            throw new \DomainException('REVIEW: original academic or economic ACK differs');
        return $indexed;
    }

    /** Pure validation of canonical locked rows. The caller must obtain
     * batch/seal/journal with the existing readers, never from HTTP input.
     */
    public static function validate(int $destination,?int $idpag,array $event,array $phases,array $seal,
        array $batch,array $journal,array $rows):array
    {
        $decision=json_decode((string)($event['DECISION_JSON']??''),true,16,JSON_THROW_ON_ERROR);
        $origin=(int)($event['SOURCE_ENROLLMENT_ID']??0);$actor=$event['ACTOR_ID']??null;
        $eventId=$event['UUID_EVENT']??null;$key=$event['IDEMPOTENCY_KEY']??null;
        $digest=$decision['approval_sha256']??null;
        $terminal=($event['STATUS']??null)==='COMPLETED';
        $body=$seal['manifest']??null;$p=$body['proposal']['manifest']??null;
        if (!is_array($decision)||($decision['mode']??null)!=='TRANSITIONAL_2007'
            ||($decision['fiscal_action']??null)!=='NONE'||($decision['target_enrollment_id']??null)!==$destination
            ||!self::sha($digest)||!self::uuid($decision['uuid_operation']??null)
            ||($event['PREVIEW_FINGERPRINT']??null)!==$digest||!self::uuid($eventId)
            ||!is_string($actor)||trim($actor)===''||!is_string($key)||!preg_match('/^cc2007:[a-f0-9]{48}$/D',$key)
            ||($event['ECONOMIC_ACTION']??null)!=='TRANSITIONAL_FUNDS'||($event['FISCAL_ACTION']??null)!=='NONE'
            ||!in_array($event['STATUS']??null,['COMMUNICATION_PENDING','COMPLETED'],true)
            ||$origin<1||$origin===$destination||(int)($event['TARGET_ENROLLMENT_ID']??0)!==$destination
            ||!is_array($body)||($body['decision_event_uuid']??null)!==$eventId
            ||($body['decision_sha256']??null)!==$digest
            ||($body['payload']['uuid_operation']??null)!==$decision['uuid_operation']
            ||($body['payload']['idempotency_key']??null)!==$key
            ||($p['source_enrollment_id']??null)!==$origin||($p['target_enrollment_id']??null)!==$destination
            ||($p['operation_key']??null)!==$key||!self::uuid($p['source_invoice']??null)
            ||!self::uuid($p['destination_invoice']??null)||$p['source_invoice']===$p['destination_invoice']
            ||!is_int($p['amount_cents']??null)||$p['amount_cents']<=0
            ||!self::sha($seal['sha256']??null)||($batch['manifest_sha256']??null)!==$seal['sha256']
            ||!self::uuid($seal['event_uuid']??null)||($batch['audit_event_uuid']??null)!==$seal['event_uuid']
            ||($batch['movement_uuids']??null)!==($body['movement_uuids']??null)
            ||count($phases)!==($terminal?5:4)||count($rows)>1000)
            throw new \DomainException('REVIEW: collection transfer scope differs');
        $moves=$body['movement_uuids'];sort($moves,SORT_STRING);
        $indexed=self::assertTransferAck($destination,$idpag,$event,$phases,$journal,$moves,$p['amount_cents']);
        $seen=[];$total=0;
        foreach ($rows as $r) {
            $uuid=$r['UUID_MOVEMENT']??null;
            if (!self::uuid($uuid)||isset($seen[$uuid])||(string)($r['ID_INSC_DESTI']??'')!==(string)$destination)
                throw new \DomainException('REVIEW: destination movement differs');
            $seen[$uuid]=true;
            if (($r['MOVEMENT_TYPE']??null)==='EXTERNAL_ALLOCATION') {
                if ($r['ID_INSC_ORIGEN']!==null) throw new \DomainException('REVIEW: unknown receipt origin');
                continue;
            }
            if (($r['MOVEMENT_TYPE']??null)!=='INTERNAL_TRANSFER'||!in_array($uuid,$moves,true)
                ||(string)($r['ID_INSC_ORIGEN']??'')!==(string)$origin
                ||($r['SOURCE_UUID_FACTURA']??null)!==$p['source_invoice']
                ||($r['DESTINATION_UUID_FACTURA']??null)!==$p['destination_invoice'])
                throw new \DomainException('REVIEW: foreign or outgoing destination movement');
            $total+=self::cents($r['IMPORT']??null);
        }
        if (array_diff($moves,array_keys($seen))!==[]||$total!==$p['amount_cents'])
            throw new \DomainException('REVIEW: incomplete original transfer');
        $proof=['event'=>$eventId,'idpag'=>$indexed[$destination]['idpag'],'destination'=>$destination,
            'already_paid_cents'=>$total,'invoice_uuid'=>$p['destination_invoice'],'movement_uuids'=>$moves];
        $fees=$decision['management_fee_breakdown']??null;
        $manual=$decision['manual_fiscal_resolution']??null;
        if ($fees!==null) {
            if (!is_array($fees)||count($fees)!==4||!is_int($fees['price']??null)||$fees['price']<=0
                ||!is_int($fees['prior']??null)||$fees['prior']<0||!is_int($fees['increment']??null)||$fees['increment']<0
                ||$fees['prior']+$fees['increment']<=0||($fees['total']??null)!==$fees['price']+$fees['prior']+$fees['increment']
                ||$fees['total']>9999999999||!is_array($manual)
                ||!in_array($manual['schema']??null,['UC071_MANUAL_FISCAL_RESOLUTION_V1','UC071_MANUAL_FISCAL_RESOLUTION_V2'],true))
                throw new \DomainException('REVIEW: invalid durable fee breakdown');
            if ($total<$fees['total']) {
                $fee=$fees['prior']+$fees['increment'];
                if (!TransitionalCourseChangeFiscalResolution::feeTransferMatches($manual,$fees['price'],$fee,$total)
                    ||!is_int($manual['destination_fee_line_id']??null)||$manual['destination_fee_line_id']<=0)
                    throw new \DomainException('REVIEW: missing signed coverage of management fees');
                $proof['fee_collection']=['price'=>$fees['price'],'fee'=>$fee,'total'=>$fees['total'],
                    'fee_line_id'=>$manual['destination_fee_line_id']];
                if ($manual['schema']==='UC071_MANUAL_FISCAL_RESOLUTION_V2')
                    $proof['fee_collection']['course_first']=true;
            } elseif (array_key_exists('fee_transfer_cents',$manual)||$manual['schema']!=='UC071_MANUAL_FISCAL_RESOLUTION_V1') {
                throw new \DomainException('REVIEW: unexpected fee collection attestation');
            }
        } elseif (is_array($manual)&&array_key_exists('fee_transfer_cents',$manual)) {
            throw new \DomainException('REVIEW: fee collection has no commercial breakdown');
        }
        return $proof;
    }

    /** Shared *read-only* exception used only by the existing CURS PAY
     * preflight, routing planner and allocation validation. Never change
     * normal invoice-line or discount rules. Only a locked UC071 proof
     * with one linked enrollment anchor and one separate fee line qualifies.
     */
    public static function collectibleFeeLine(?array $proof,string $invoice,int $destination,int $total,array $lines):?int
    {
        if (!isset($proof['fee_collection'])) return null;
        $f=$proof['fee_collection'];
        if ($proof['destination']!==$destination||$proof['invoice_uuid']!==$invoice||$f['total']!==$total)
            throw new \DomainException('REVIEW: fee invoice differs from original course change');
        $anchor=TransitionalCourseChangeFiscalResolution::assertFeeLines($lines,$destination,
            $f['price'],$f['fee'],$f['fee_line_id'],true);
        if (($f['course_line_id']??null)!==$anchor)
            throw new \DomainException('REVIEW: course allocation anchor changed');
        return $anchor;
    }

    /** The invoice allocation is the payment amount; the linked course
     * line is the stable enrollment anchor, NOT a second fiscal allocation.
     * V2 may collect the remaining course plus unpaid fees on that invoice.
     * Preserve one root lot per payment so shared lifecycle readers continue
     * to reconcile the exact confirmed receipt. No new line in the ledger. */
    public static function feeReceiptCapacity(array $proof,int $courseLineCents,?array $lines=null):int
    {
        $f=$proof['fee_collection']??null;
        if (!is_array($f)||!is_int($f['price']??null)||$f['price']<=0)
            throw new \DomainException('REVIEW: missing fee collection anchor');
        if ($lines!==null) {
            $anchor=self::collectibleFeeLine($proof,$proof['invoice_uuid'],$proof['destination'],$f['total'],$lines);
            $gross=null;
            foreach ($lines as $row) {
                if ((int)($row['ID']??0)===$anchor) $gross=self::cents($row['TOTAL']??null);
            }
            if ($anchor===null||$gross!==$courseLineCents||$gross<$f['price'])
                throw new \DomainException('REVIEW: fee collection product differs from verified net');
        } elseif ($courseLineCents!==$f['price']) {
            // Historical no-discount callers have no evidence of a separate
            // discount. Do not silently interpret a gross anchor as net.
            throw new \DomainException('REVIEW: missing fee collection anchor');
        }
        return ($f['course_first']??false)===true?$f['total']:$f['price'];
    }

    /** The only permissible direct roots belong to the same enrollment's
     * confirmed invoice allocations, regardless of commercial fee coverage. */
    public static function feeDirectMovements(array $proof,array $rows):array
    {
        $map=[];$total=0;$f=$proof['fee_collection']??$proof['course_only_collection'];
        foreach ($rows as $row) {
            if (($row['MOVEMENT_TYPE']??null)!=='EXTERNAL_ALLOCATION') continue;
            $payment=$row['UUID_PAYMENT']??null;
            $cents=self::cents($row['IMPORT']??null);
            if (!self::uuid($payment)||isset($map[$payment])||in_array($payment,$proof['native_original_payments']??[],true)||$cents<=0
                ||($row['UUID_FACTURA']??null)!==$proof['invoice_uuid']
                ||(string)($row['ID_FACTURA_LINIA']??'')!==(string)$f['course_line_id'])
                throw new \DomainException('REVIEW: new receipt has an unrelated fiscal line');
            $map[$payment]=$cents;$total+=$cents;
        }
        self::invoicePaid($proof,$proof['invoice_uuid'],$total,$f['total']);
        ksort($map,SORT_STRING);
        return $map;
    }

    /** The existing PAY owner has already locked this real payment and
     * assigned it to the invoice, inside its original settlement tx. Check
     * the entire direct receipt map against the previous ledger + this one
     * exact payment (or its existing replay). No writer or new allocation.
     */
    public static function assertFeeReceiptLocked(PDO $db,array $proof,string $payment,int $amount):void
    {
        if (!$db->inTransaction()) throw new \LogicException('Owning receipt transaction required');
        self::assertFeeReceipt($proof,$payment,$amount,self::feeInvoiceAllocations($db,$proof));
    }

    public static function assertFeeReceipt(array $proof,string $payment,int $amount,array $rows):void
    {
        $expected=$proof['fee_collection']['direct_by_payment'];
        if (!self::uuid($payment)||$amount<=0||isset($expected[$payment])&&$expected[$payment]!==$amount)
            throw new \DomainException('REVIEW: receipt replay differs from course amount');
        $expected[$payment]=$amount;
        self::assertFeeAllocationMap($proof,$expected,$rows);
    }

    /** At preflight and routing, prove that all PREVIOUS direct receipts
     * match the invoice allocations one-to-one, not just their sum.
     * The settlement callback repeats this after registering the new receipt.
     */
    public static function assertFeeExistingReceipts(PDO $db,array $proof):void
    {
        self::assertFeeAllocationMap($proof,$proof['fee_collection']['direct_by_payment'],self::feeInvoiceAllocations($db,$proof));
    }

    private static function feeInvoiceAllocations(PDO $db,array $proof):array
    {
        return self::rows($db,'SELECT pa.UUID_PAYMENT,pa.IMPORT_ASSIGNAT,p.IDPAG,p.ESTAT,p.TIPUS_MOVIMENT
            FROM payment_allocation pa JOIN payment_transaction p ON p.UUID_PAYMENT=pa.UUID_PAYMENT
            WHERE pa.UUID_FACTURA=? ORDER BY pa.UUID_PAYMENT FOR UPDATE',[$proof['invoice_uuid']]);
    }

    private static function assertFeeAllocationMap(array $proof,array $expected,array $rows):void
    {
        $f=$proof['fee_collection'];$actual=[];
        foreach ($rows as $row) {
            $id=$row['UUID_PAYMENT']??null;
            $cents=self::cents($row['IMPORT_ASSIGNAT']??null);
            if (!self::uuid($id)||$cents<=0||in_array($id,$proof['native_original_payments']??[],true)
                ||(($proof['partial_multi_fee']??false)===true&&isset($actual[$id]))||($row['ESTAT']??null)!=='CONFIRMED'
                ||($row['TIPUS_MOVIMENT']??null)!=='CHARGE'||(string)($row['IDPAG']??'')!==(string)$proof['idpag'])
                throw new \DomainException('REVIEW: fee invoice contains unverified money');
            $actual[$id]=($actual[$id]??0)+$cents;
        }
        ksort($expected,SORT_STRING);ksort($actual,SORT_STRING);
        if ($actual!==$expected) throw new \DomainException('REVIEW: direct course receipts differ from invoice allocations');
        self::invoicePaid($proof,$proof['invoice_uuid'],array_sum($actual),$f['total']);
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if (!$q||!$q->execute($args)) throw new \RuntimeException('Course collection evidence unavailable');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function cents(mixed $v):int
    {
        if ((!is_string($v)&&!is_int($v))||!preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m))
            throw new \DomainException('REVIEW: invalid transfer amount');
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }
    private static function uuid(mixed $v):bool
    { return is_string($v)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$v)===1; }
    private static function sha(mixed $v):bool
    { return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1; }
}
