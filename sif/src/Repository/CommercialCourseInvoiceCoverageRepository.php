<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseCommercialReceiptScope;
use Prisma\Sif\Service\CourseReceiptFiscalRecipientGuard;
use Prisma\Sif\Service\ConfirmedReceiptInvoiceRoutingPolicy;
use Prisma\Sif\Service\TransitionalCourseChangeCollectionEvidence;
use Prisma\Sif\Service\RedsysCourseSifBalanceGuard;

/**
 * UC-023: guarded opt-in course fractional invoice coverage, not a payment ledger.
 *
 * All methods MUST run in InvoiceService's same InnoDB transaction. The
 * commercial source range is locked before fiscal numbering, and no historic
 * invoice may silently disappear from the baseline. For now only one course
 * enrollment per issued invoice is supported; shared pack/group lines require
 * explicit per-enrollment coverage and cannot take this route.
 */
final class CommercialCourseInvoiceCoverageRepository
{
    private CommercialOperationRepository $operations;

    public function __construct(?CommercialOperationRepository $operations = null)
    {
        $this->operations = $operations ?? new CommercialOperationRepository();
    }

    /** @return array{uuid_operation:string,source_type:string,source_id:string,amount:string,billing_nif:string,issue_key:string} */
    public function lockAndAssertCanIssue(\PDO $db, array $payload): array
    {
        if (!$db->inTransaction()) {
            throw SifException::conflict('Partial invoice coverage requires the SIF fiscal transaction');
        }

        $uuidOperation = strtolower(trim((string) ($payload['uuid_operation'] ?? '')));
        $type = strtoupper(trim((string) ($payload['type'] ?? '')));
        $issued = $this->cents($payload['totals']['total'] ?? null);
        $billing = trim((string) ($payload['billing']['nif'] ?? ''));
        $issueKey = trim((string) ($payload['idempotency_key'] ?? ''));

        if ($uuidOperation === '' || $type !== 'F1' || $issued <= 0 || $billing === '' || $issueKey === '') {
            throw SifException::validation('Course installment must be a positive, attributed F1 with frozen fiscal receiver');
        }
        if (strlen($billing) > 20 || strlen($issueKey) > 100
            || (int) ($payload['uc004_invoice_before_payment'] ?? 0) === 1) {
            throw SifException::conflict('Course installment cannot replace invoice-before-payment or invalid billing');
        }

        $operation = $this->operations->findByUuid($db, $uuidOperation, false);
        if ($operation === null) {
            throw SifException::notFound('Course commercial operation not found');
        }

        $relations = $payload['relations'] ?? [];
        $payment = $payload['payment'] ?? [];
        $enrollmentId = (int) ($relations[0]['source_id'] ?? 0);
        $scope = (new CourseCommercialReceiptScope())->resolve(
            $operation, $enrollmentId, (int) ($payment['idpag'] ?? 0),
            (string) ($payment['amount'] ?? '')
        );
        $sourceType = $scope['source_type'];
        $sourceId = $scope['source_id'];
        $contractTotal = $this->cents($scope['contract_total']);
        $relations = $payload['relations'] ?? [];
        if (!is_array($relations) || count($relations) !== 1
            || !is_array($relations[0])
            || strtoupper(trim((string) ($relations[0]['source_type'] ?? ''))) !== 'INSCRIPCIO'
            || (string) ($relations[0]['source_id'] ?? '') !== $sourceId) {
            throw SifException::conflict('Course invoice must cover exactly its canonical enrollment');
        }

        // The only enabled source of a "confirmed" receipt in this opt-in
        // path is a previously signature-verified, approved Redsys callback.
        // Manual/transfer orders need their own authenticated receipt attestation.
        $payment = $payload['payment'] ?? null;
        if (!is_array($payment)
            || strtoupper(trim((string) ($payment['method'] ?? ''))) !== 'REDSYS'
            || strtoupper(trim((string) ($payment['source_channel'] ?? ''))) !== 'REDSYS'
            || strtoupper(trim((string) ($payload['source_channel'] ?? ''))) !== 'REDSYS') {
            throw SifException::conflict('Course partial issuance requires a verified Redsys receipt');
        }
        $dsOrder = trim((string) ($payment['ds_order'] ?? ''));
        $idpag = $payment['idpag'] ?? null;
        if ($dsOrder === '' || strlen($dsOrder) > 40
            || !is_numeric($idpag) || (int) $idpag <= 0) {
            throw SifException::validation('Course receipt is missing its immutable DS_ORDER/IDPAG identity');
        }

        $notification = (new RedsysNotificationRepository())->findByDsOrder($db, $dsOrder, true);
        $response = trim((string) ($notification['RESPONSE_CODE'] ?? ''));
        if ($notification === null
            || (string) ($notification['STATUS'] ?? '') !== 'VALIDATED'
            || (int) ($notification['SIGNATURE_VALID'] ?? 0) !== 1
            || !preg_match('/^[0-9]{1,4}$/D', $response) || (int) $response >= 100
            || (int) ($notification['IDPAG'] ?? 0) !== (int) $idpag
            || $this->cents($notification['IMPORT'] ?? null) !== $this->cents($payment['amount'] ?? null)
            || (int) ($relations[0]['idpag'] ?? 0) !== (int) $idpag
            || trim((string) ($relations[0]['ds_order'] ?? '')) !== $dsOrder) {
            throw SifException::conflict('Redsys callback is not a verified matching approved receipt');
        }

        $courseChange = TransitionalCourseChangeCollectionEvidence::forCollection($db, $enrollmentId, (int) $idpag);

        $lines = $payload['lines'] ?? [];
        if (!is_array($lines) || $lines === [] || count($lines) > 21) {
            throw SifException::validation('Course installment requires bounded fiscal lines');
        }
        // InvoiceDiscountLineSplitter represents a discount as a negative
        // un-attributed line. It is part of the SAME fiscal course invoice,
        // not a second enrollment or a second commercial operation.
        $productCount = 0;
        $sumNet = 0;
        foreach ($lines as $line) {
            if (!is_array($line)) {
                throw SifException::validation('Invalid course installment fiscal line');
            }
            $lineTotal = $this->signedCents($line['total'] ?? null);
            $lineSourceType = strtoupper(trim((string) ($line['source_type'] ?? '')));
            $lineSourceId = trim((string) ($line['source_id'] ?? ''));
            if ($lineSourceType === 'INSCRIPCIO' && $lineSourceId === $sourceId) {
                if ($lineTotal <= 0 || ++$productCount !== 1) {
                    throw SifException::conflict('Course installment has ambiguous positive origin line');
                }
            } else {
                if ($lineSourceType !== '' || $lineSourceId !== ''
                    || $lineTotal >= 0
                    || $this->cents($line['discount_amount'] ?? null) !== -$lineTotal) {
                    throw SifException::conflict(
                        'Course discount line must be negative and cannot claim another enrollment'
                    );
                }
            }
            $sumNet += $lineTotal;
        }
        if ($productCount !== 1 || $sumNet !== $issued) {
            throw SifException::conflict(
                'Course gross and discount lines do not reconcile with the confirmed receipt'
            );
        }

        // Shared row lock serializes CURS and legacy CURS_PAYMENT operations
        // for this enrollment before fiscal numbering, even with different IDPAG.
        $db->prepare('INSERT IGNORE INTO redsys_course_balance_lock
            (ID_INSC, IDPAG, CONTRACT_TOTAL) VALUES (?, ?, ?)')->execute([
                $enrollmentId, $idpag, $scope['contract_total'],
            ]);
        $guard = $db->prepare('SELECT CONTRACT_TOTAL FROM redsys_course_balance_lock
            WHERE ID_INSC = ? FOR UPDATE');
        $guard->execute([$enrollmentId]);
        if ($this->cents((string) $guard->fetchColumn()) !== $contractTotal) {
            throw SifException::conflict('Course contract changed; fiscal reconciliation required');
        }
        $sourceStmt = $db->prepare("SELECT * FROM commercial_operation
            WHERE (SOURCE_TYPE = 'CURS' AND SOURCE_ID = ?)
               OR (SOURCE_TYPE = 'CURS_PAYMENT' AND SOURCE_ID LIKE ?)
            ORDER BY UUID_OPERATION FOR UPDATE");
        $sourceStmt->execute([$sourceId, 'ID_INSC:' . $sourceId . '|IDPAG:%']);
        $sourceOperations = $sourceStmt->fetchAll(\PDO::FETCH_ASSOC);
        $found = false;
        foreach ($sourceOperations as $op) {
            if ((string) $op['UUID_OPERATION'] === $uuidOperation) {
                $found = true;
            }
            if (($op['CURRENCY'] ?? '') !== 'EUR') {
                throw SifException::conflict('Commercial source currency is not reconciled');
            }
        }
        if (!$found) {
            throw SifException::conflict('Course operation changed before fiscal issuance');
        }
        $priorStmt = $db->prepare(
            'SELECT UUID_FACTURA, COVERED_AMOUNT, BILLING_NIF_CIF
             FROM commercial_course_invoice_coverage
             WHERE SOURCE_TYPE = ? AND SOURCE_ID = ?
             ORDER BY UUID_FACTURA FOR UPDATE'
        );
        $priorStmt->execute([$sourceType, $sourceId]);
        $prior = $priorStmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($prior)) {
            throw SifException::conflict('Cannot read course invoice coverage ledger');
        }

        $covered = [];
        $coveredBilling = [];
        $totalCovered = 0;
        foreach ($prior as $row) {
            $uuid = strtolower(trim((string) $row['UUID_FACTURA']));
            if (isset($covered[$uuid]) || $uuid === '') {
                throw SifException::conflict('Duplicate course fiscal coverage');
            }
            $amount = $this->cents($row['COVERED_AMOUNT']);
            $historicBilling = trim((string) ($row['BILLING_NIF_CIF'] ?? ''));
            if ($amount <= 0 || $historicBilling === '') {
                throw SifException::conflict('Historic course invoice has invalid frozen coverage or recipient');
            }
            // A PREVIOUS F1 belongs to its own immutable recipient, not
            // automatically to the recipient of this new bank receipt.
            $coveredBilling[$uuid] = $historicBilling;
            $covered[$uuid] = $amount;
            $totalCovered += $amount;
        }

        // A collected UC004 partial F1 remains in its immutable acceptance
        // ledger; it is not retroactively inserted as a native fiscal fraction.
        // Its independently proven amount participates in the same cap.
        $residual=\Prisma\Sif\Service\PartialInvoiceLinkRemainder::forIssue($db,$payload);
        if ($residual!==null&&$courseChange!==null) throw SifException::conflict('Mixed UC071 and partial invoice link coverage');
        if($residual!==null){
            $root=$residual['invoice'];
            if(isset($covered[$root]))throw SifException::conflict('Duplicate prior partial invoice authority');
            $old=$db->prepare('SELECT BILLING_NIF_CIF FROM factura WHERE UUID_FACTURA=? FOR UPDATE');
            $old->execute([$residual['effective_document']]);
            $coveredBilling[$root]=(string)$old->fetchColumn();
            $covered[$root]=$residual['covered'];
            $totalCovered+=$residual['covered'];
        }
        // All historical course invoice relations must be represented exactly in
        // the append-only coverage ledger. This deliberately blocks unbackfilled
        // full/manual company invoices, rectified invoices and unknown history.
        $actualStmt = $db->prepare(
            'SELECT r.UUID_FACTURA, f.TIPUS_FACTURA, f.TOTAL,
                    f.BILLING_NIF_CIF, f.ESTAT_FACTURA, f.TIPUS_SERIE, f.EMESA_ABANS_COBRAMENT,
                    (SELECT MIN(FISCAL_ORDER) FROM factura_registres fr
                     WHERE fr.UUID_FACTURA = f.UUID_FACTURA) AS ISSUE_ORDER,
                    x.UUID_FACTURA_RECTIFICATIVA,
                    EXISTS(SELECT 1 FROM factura_rectificacio y
                           WHERE y.UUID_FACTURA_RECTIFICADA=f.UUID_FACTURA
                              OR y.UUID_FACTURA_RECTIFICATIVA=f.UUID_FACTURA) AS HAS_RECTIFICATION,
                    EXISTS(SELECT 1 FROM fact_rels other_rel
                           WHERE other_rel.UUID_FACTURA=f.UUID_FACTURA
                             AND (other_rel.SOURCE_TYPE<>\'INSCRIPCIO\'
                               OR other_rel.SOURCE_ID<>r.SOURCE_ID
                               OR other_rel.RELATION_TYPE<>\'ORIGIN\')) AS HAS_OTHER_RELATIONS
             FROM fact_rels r
             INNER JOIN factura f ON f.UUID_FACTURA = r.UUID_FACTURA
             LEFT JOIN factura_rectificacio x
                ON x.UUID_FACTURA_RECTIFICADA = f.UUID_FACTURA
             WHERE r.SOURCE_TYPE = ? AND r.SOURCE_ID = ?
             ORDER BY r.UUID_FACTURA FOR UPDATE'
        );
        $actualStmt->execute(['INSCRIPCIO', $sourceId]);
        $actual = $actualStmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($actual)) {
            throw SifException::conflict('Cannot read existing course invoice relations');
        }
        $seenActual = [];
        $routingCoverage = [];
        $paidBefore = 0;
        $closedHistoricalCents = 0;
        $closedHistoricalCount = 0;
        $closedHistorical = [];
        foreach ($actual as $row) {
            $uuid = strtolower(trim((string) ($row['UUID_FACTURA'] ?? '')));
            if (isset($seenActual[$uuid])) {
                continue; // Same invoice can have more than one relationship row.
            }
            if($residual!==null&&in_array($uuid,$residual['corrections'],true))continue;
            $seenActual[$uuid] = true;
            if (($row['ESTAT_FACTURA'] ?? null) === 'HISTORICAL'
                && $courseChange === null && $residual === null
                && \Prisma\Sif\Service\HistoricalClosedCourseCoverage::enabled()) {
                if (isset($covered[$uuid])) throw SifException::conflict('Historical invoice already has native coverage');
                $old = \Prisma\Sif\Service\HistoricalClosedCourseCoverage::read($db,$uuid,$enrollmentId,(int)$idpag);
                // DEC-WEB-PAY-BILLING-PER-RECEIPT: a fully paid prior F1 is
                // coverage only; this DS_ORDER does not allocate money to it.
                $closedHistoricalCents += $old['total'];
                $totalCovered += $old['total'];
                $paidBefore += $old['total'];
                ++$closedHistoricalCount;
                $closedHistorical[$uuid] = true;
                continue;
            }
            if($residual!==null&&$uuid===$residual['invoice']){
                // The root may be a grouped fiscal document. Its global
                // TOTAL and allocation sum are not this member's capacity.
                if($row['TIPUS_FACTURA']!=='F1'||!in_array($row['ESTAT_FACTURA'],['ISSUED','RECTIFIED'],true)
                    ||(int)$row['ISSUE_ORDER']<1)throw SifException::conflict('Invalid residual fiscal root');
                $paidBefore+=$residual['covered'];
                $routingCoverage[]=['uuid_factura'=>$uuid,'issue_order'=>(int)$row['ISSUE_ORDER'],
                    'covered_amount'=>$this->money($residual['covered']),'allocated_before'=>$this->money($residual['covered'])];
                continue;
            }
            // Do not backfill or write a synthetic claim. Only the exact
            // existing receipt-only invoice read from UC071's durable scope
            // can contribute its already-issued coverage on this read.
            if (!isset($covered[$uuid])
                && TransitionalCourseChangeCollectionEvidence::receiptOnlyExistingCoverage($courseChange, $row)
                && empty($row['UUID_FACTURA_RECTIFICATIVA'])
                && trim((string)$row['BILLING_NIF_CIF']) !== '') {
                $covered[$uuid] = $this->cents($row['TOTAL']);
                $coveredBilling[$uuid] = trim((string)$row['BILLING_NIF_CIF']);
                $totalCovered += $covered[$uuid];
            }
            if (($row['TIPUS_FACTURA'] ?? null) !== 'F1'
                || ($row['ESTAT_FACTURA'] ?? null) !== 'ISSUED'
                || !empty($row['UUID_FACTURA_RECTIFICATIVA'])
                || !array_key_exists($uuid, $covered)
                || $covered[$uuid] !== $this->cents($row['TOTAL'])
                || trim((string) $row['BILLING_NIF_CIF']) !== ($coveredBilling[$uuid] ?? null)) {
                throw SifException::conflict('Historic course invoice needs manual fiscal reconciliation before another fraction');
            }
            $paidStmt = $db->prepare("SELECT COALESCE(SUM(pa.IMPORT_ASSIGNAT),0)
                FROM payment_allocation pa JOIN payment_transaction p ON p.UUID_PAYMENT=pa.UUID_PAYMENT
                WHERE pa.UUID_FACTURA=? AND p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT IN ('CHARGE','COMPENSATION')");
            $paidStmt->execute([$uuid]);
            $paid = TransitionalCourseChangeCollectionEvidence::invoicePaid(
                $courseChange, $uuid, $this->cents((string) $paidStmt->fetchColumn()),
                $this->cents($row['TOTAL'])
            );
            $paidBefore += $paid;
            $routingCoverage[] = [
                'uuid_factura'=>$uuid, 'issue_order'=>(int) $row['ISSUE_ORDER'],
                'covered_amount'=>(string) $row['TOTAL'], 'allocated_before'=>$this->money($paid),
            ];

        }
        if ($courseChange === null && $residual === null) {
            // Same detached historical proof as preflight; revalidate under
            // the atomic fiscal transaction, count it only as closed coverage.
            foreach (\Prisma\Sif\Service\HistoricalClosedCourseCoverage::readDetachedForEnrollment($db,$enrollmentId,(int)$idpag) as $uuid=>$old) {
                if (isset($covered[$uuid]) || isset($seenActual[$uuid])) {
                    throw SifException::conflict('Duplicate historical origin coverage');
                }
                $seenActual[$uuid] = true;
                $closedHistorical[$uuid] = true;
                $closedHistoricalCents += $old['total'];
                $totalCovered += $old['total'];
                $paidBefore += $old['total'];
                ++$closedHistoricalCount;
            }
        }
        if (count($seenActual) !== count($covered) + $closedHistoricalCount) {
            throw SifException::conflict('Coverage ledger contains invoices without canonical enrollment relation');
        }

        if ($courseChange !== null) {
            if (!isset($seenActual[$courseChange['invoice_uuid']])) {
                throw SifException::conflict('UC071 destination invoice missing at atomic issuance');
            }
            // Revalidate the actual direct receipts and exact verified
            // transfer under the same fiscal write transaction. No historic
            // receipt can count twice or be represented as legacy opening.
            $verified = (new RedsysCourseSifBalanceGuard())->reconcile(
                $db, $enrollmentId, (int)$idpag, $paidBefore, $contractTotal, null, false);
            if ($verified['paid_cents'] !== $paidBefore || $verified['historical_opening_unmigrated']) {
                throw SifException::conflict('UC071 atomic receipt coverage differs');
            }
        }

        foreach ($sourceOperations as $operationRow) {
            $legacyUuid = strtolower(trim((string) ($operationRow['UUID_FACTURA'] ?? '')));
            if ($legacyUuid !== '' && !isset($covered[$legacyUuid]) && !isset($closedHistorical[$legacyUuid])) {
                throw SifException::conflict('Legacy operation invoice has no reconciled partial fiscal coverage');
            }
        }
        if ($totalCovered + $issued > $contractTotal) {
            throw SifException::conflict('New course installment would over-invoice the commercial obligation');
        }

        // Recompute under the source/invoice locks before numbering. A plan
        // built before this transaction cannot silently survive another writer.
        $plan = (new ConfirmedReceiptInvoiceRoutingPolicy())->plan(
            $scope['contract_total'], $this->money($paidBefore),
            (string) $payment['amount'], $routingCoverage, (int) $idpag, $dsOrder, 'ON_RECEIPT', $closedHistoricalCents
        );
        if ($plan['new_invoice_amount'] !== $this->money($issued)
            || $plan['invoice_allocations'] !== ($payload['course_receipt_existing_allocations'] ?? [])) {
            throw SifException::conflict('Course receipt coverage changed before atomic issuance');
        }
        // Different recipients are allowed in DISTINCT fully covered past
        // fractions, never among the invoices paid by the CURRENT DS_ORDER.
        (new CourseReceiptFiscalRecipientGuard())->assertAllocationsMatch(
            $db, $plan['invoice_allocations'], $payload['billing']
        );

        return [
            'uuid_operation' => $uuidOperation,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'amount' => $this->money($issued),
            'billing_nif' => $billing,
            'issue_key' => $issueKey,
        ];
    }

    /** Insert within the SAME transaction that minted the immutable fiscal invoice. */
    public function claim(\PDO $db, array $lockedScope, string $uuidFactura): void
    {
        if (!$db->inTransaction()) {
            throw SifException::conflict('Course invoice coverage must be written atomically');
        }
        $stmt = $db->prepare(
            'INSERT INTO commercial_course_invoice_coverage (
                UUID_FACTURA, UUID_OPERATION, SOURCE_TYPE, SOURCE_ID,
                COVERED_AMOUNT, ISSUANCE_KEY, BILLING_NIF_CIF
             ) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $uuidFactura, $lockedScope['uuid_operation'], $lockedScope['source_type'],
            $lockedScope['source_id'], $lockedScope['amount'],
            $lockedScope['issue_key'], $lockedScope['billing_nif'],
        ]);
    }

    /** Existing invoice replays must resolve the same recorded exact claim. */
    public function assertReplay(\PDO $db, array $payload, string $uuidFactura): void
    {
        if (!$db->inTransaction()) {
            throw SifException::conflict('Course installment replay requires a transaction');
        }
        $stmt = $db->prepare(
            'SELECT UUID_OPERATION, COVERED_AMOUNT, ISSUANCE_KEY, BILLING_NIF_CIF
             FROM commercial_course_invoice_coverage WHERE UUID_FACTURA = ? FOR UPDATE'
        );
        $stmt->execute([$uuidFactura]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)
            || strtolower(trim((string) $row['UUID_OPERATION']))
                !== strtolower(trim((string) ($payload['uuid_operation'] ?? '')))
            || $this->cents($row['COVERED_AMOUNT']) !== $this->cents($payload['totals']['total'] ?? null)
            || (string) $row['ISSUANCE_KEY'] !== (string) ($payload['idempotency_key'] ?? '')
            || (string) $row['BILLING_NIF_CIF'] !== (string) ($payload['billing']['nif'] ?? '')) {
            throw SifException::conflict('Retry does not match original course invoice coverage');
        }
    }

    private function signedCents(mixed $amount): int
    {
        if (!is_string($amount)) {
            throw SifException::validation('Course fiscal line must be an exact string amount');
        }
        $raw = trim($amount);
        if (str_starts_with($raw, '-')) {
            return -$this->cents(substr($raw, 1));
        }
        return $this->cents($raw);
    }

    private function cents(mixed $amount): int
    {
        if (!is_string($amount) ||
            preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $amount) !== 1) {
            throw SifException::validation('Course fiscal coverage requires exact string amounts');
        }
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

