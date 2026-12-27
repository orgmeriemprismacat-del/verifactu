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
    public static function forCollection(PDO $db,int $destination,int $idpag):?array
    {
        if (!self::enabled()) return null;
        if ($db->inTransaction()) return self::locked($db,$destination,$idpag);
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
        $rows=self::rows($db,"SELECT m.UUID_MOVEMENT FROM enrollment_fund_movement m
            WHERE m.ID_INSC_DESTI=? AND m.MOVEMENT_TYPE='INTERNAL_TRANSFER'
              AND (m.IDEMPOTENCY_KEY LIKE 'cc2007:%' OR EXISTS (
                SELECT 1 FROM course_change_event e
                WHERE e.TARGET_ENROLLMENT_ID=m.ID_INSC_DESTI AND e.IDEMPOTENCY_KEY LIKE 'cc2007:%'))
            LIMIT 1",[$destination]);
        if ($rows===[]&&!self::hasZeroEvent($db,$destination)) return null;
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

    /** Null only for an enrollment with no incoming TRANSFER or zero-paid UC071 invoice. An ambiguous,
     * unscoped, reversed or incompletely acknowledged transfer is REVIEW.
     * The caller owns the DEV CURS checkout/settlement lock and transaction.
     */
    public static function locked(PDO $db,int $destination,?int $idpag=null):?array
    {
        if (!$db->inTransaction()||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||$destination<1||($idpag!==null&&$idpag<1))
            throw new \LogicException('Locked course collection evidence required');
        $incoming=self::rows($db,"SELECT UUID_MOVEMENT FROM enrollment_fund_movement
            WHERE ID_INSC_DESTI=? AND MOVEMENT_TYPE='INTERNAL_TRANSFER' ORDER BY UUID_MOVEMENT LIMIT 257",
            [$destination]);
        if ($incoming===[]&&!self::hasZeroEvent($db,$destination)) return null;
        if (getenv('SIF_ENV')!=='development'||getenv('SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV')!=='1'
            ||$db->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev')
            throw new \DomainException('REVIEW: transitional course collection not enabled');
        $locks=self::rows($db,'SELECT (IS_USED_LOCK(?)=CONNECTION_ID()) AS checkout,
            (IS_USED_LOCK(?)=CONNECTION_ID()) AS settlement',
            ['sif:uc014:course:'.$destination,'SIF.CURS.'.substr(hash('sha256',(string)$destination),0,40)]);
        if (count($locks)!==1||((int)$locks[0]['checkout']!==1&&(int)$locks[0]['settlement']!==1))
            throw new \DomainException('REVIEW: collection requires the existing enrollment mutex');
        [$proof,$rows]=self::readProvenanceLocked($db,$destination,$idpag);
        if (isset($proof['fee_collection'])) {
            $f=$proof['fee_collection'];
            $anchor=TransitionalCourseChangeFiscalResolution::assertCollectibleFeeInvoice($db,$proof['invoice_uuid'],
                $destination,$f['price'],$f['fee'],$f['fee_line_id']);
            if (($proof['zero_fiscal']??false)===true&&$anchor!==$f['course_line_id'])
                throw new \DomainException('REVIEW: zero-paid course invoice anchor changed');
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
    private static function readProvenanceLocked(PDO $db,int $destination,?int $idpag):array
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
        $plan=TransitionalEnrollmentPaymentProjection::normalizeStored($journal['plan']??[]);
        if ($plan['kind']!=='TRANSFER'||$plan['movements']!==$moves||count($plan['rows'])!==2
            ||($journal['acknowledged']??null)!==true||!is_array($journal['ack_events']??null))
            throw new \DomainException('REVIEW: missing exact original projection ACK');
        $indexed=array_column($plan['rows'],null,'enrollment_id');
        if (!isset($indexed[$origin],$indexed[$destination])
            ||$indexed[$destination]['before_cents']!==0
            ||$indexed[$destination]['after_cents']!==$p['amount_cents']
            ||($idpag!==null&&$indexed[$destination]['idpag']!==$idpag)
            ||$indexed[$origin]['before_cents']-$indexed[$origin]['after_cents']!==$p['amount_cents'])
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
            if (!self::uuid($payment)||isset($map[$payment])||$cents<=0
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
            if (!self::uuid($id)||$cents<=0||($row['ESTAT']??null)!=='CONFIRMED'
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
