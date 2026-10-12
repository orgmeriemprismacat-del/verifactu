<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/**
 * UC-014: one signed Redsys DS_ORDER is one economic receipt.
 *
 * An already-issued invoice is collected through PaymentService; a receipt
 * received before an invoice exists is invoiced for the amount actually
 * received. Advance invoices are explicitly marked so a later payment does
 * not silently overwrite/overpay them or invoice the same advance again.
 *
 * This handler intentionally supports only single-enrolment course invoices.
 * Multi-enrolment/fiscal-family scenarios fail closed for reconciliation.
 */
final class RedsysCourseSettlementHandler implements RedsysIntentHandler
{
    public function __construct(
        private RedsysIntentHandler $invoiceHandler,
        private PaymentService $payments,
        private CourseEnrollmentFundAllocationService $funds,
        private RedsysNotificationRepository $notifications
    ) {
        if ($invoiceHandler->sourceType() !== 'CURS') {
            throw new \InvalidArgumentException('A CURS invoice handler is required');
        }
    }

    public function sourceType(): string
    {
        return 'CURS';
    }

    public function issueFromIntentSnapshot(\PDO $db, string $dsOrder, array $snapshot): array
    {
        $dsOrder = trim($dsOrder);
        if ($dsOrder === '' || strlen($dsOrder) > 40) {
            throw SifException::validation('Invalid Redsys course DS_ORDER');
        }

        $inscription = $snapshot['inscription'] ?? null;
        $payment = $snapshot['payment'] ?? null;
        if (!is_array($inscription) || !is_array($payment)) {
            throw SifException::validation('Course settlement requires inscription and payment snapshots');
        }

        $idInsc = $this->positiveId($inscription['ID'] ?? null, 'inscription ID');
        $idpag = $this->positiveId($payment['idpag'] ?? null, 'IDPAG');
        $amountCents = $this->cents($payment['amount'] ?? null);
        $contractCents = $this->cents($payment['contract_total'] ?? $inscription['A_PAGAR'] ?? null);
        if ($amountCents <= 0 || $contractCents <= 0 || $amountCents > $contractCents) {
            throw SifException::validation('Invalid course payment or contract amount');
        }

        // Signed callback processing alone is not sufficient if a queued
        // snapshot was corrupted: verify the original immutable intention.
        $intent = (new RedsysPaymentIntentRepository())->findByDsOrder($db, $dsOrder);
        if ($intent === null
            || (string) ($intent['SOURCE_TYPE'] ?? '') !== 'CURS'
            || (string) ($intent['SOURCE_ID'] ?? '') !== (string) $idInsc
            || (int) ($intent['IDPAG'] ?? 0) !== $idpag
            || (string) ($intent['CURRENCY'] ?? '') !== 'EUR'
            || $this->cents($intent['EXPECTED_AMOUNT'] ?? null) !== $amountCents
        ) {
            throw SifException::conflict('Redsys course settlement differs from the original intention');
        }

        $frozen = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
        if (!is_array($frozen)) {
            throw SifException::conflict('Missing immutable Redsys course intention snapshot');
        }
        $identity = new PayloadIdempotencyValidator();
        $identity->assertMatches($snapshot, $identity->calculateHash($frozen));

        $notification = $this->notifications->findByDsOrder($db, $dsOrder);
        if ($notification === null || (string) ($notification['STATUS'] ?? '') !== 'VALIDATED'
            || (int) ($notification['IDPAG'] ?? 0) !== $idpag
            || (int) ($notification['SIGNATURE_VALID'] ?? 0) !== 1
            || $this->cents($notification['IMPORT'] ?? null) !== $amountCents
        ) {
            throw SifException::conflict('Redsys settlement does not match validated receipt');
        }

        // Advisory lock covers multiple DS_ORDER callbacks for the same enrollment.
        // Each payment/invoice service also takes its own database row locks.
        $lockName = 'SIF.CURS.' . substr(hash('sha256', (string) $idInsc), 0, 40);
        $lock = $db->prepare('SELECT GET_LOCK(?, 10)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw SifException::conflict('Course settlement lock could not be acquired');
        }

        try {
            return $this->settleLocked($db, $dsOrder, $snapshot, $notification, $idInsc, $idpag, $amountCents, $contractCents);
        } finally {
            $unlock = $db->prepare('SELECT RELEASE_LOCK(?)');
            $unlock->execute([$lockName]);
        }
    }

    private function settleLocked(
        \PDO $db,
        string $dsOrder,
        array $snapshot,
        array $notification,
        int $idInsc,
        int $idpag,
        int $amountCents,
        int $contractCents
    ): array {
        // First reconcile a callback already committed but retried after a
        // notification, fund-ledger, or fiscal-link failure.
        $receipt = $this->receiptForOrder($db, $dsOrder, $idInsc);
        if ($receipt !== null) {
            if ((int) ($receipt['IDPAG'] ?? 0) !== $idpag
                || $this->cents($receipt['IMPORT']) !== $amountCents
                || (string) $receipt['TIPUS_MOVIMENT'] !== 'CHARGE'
                || (string) $receipt['METODE'] !== 'REDSYS'
                || (string) $receipt['ESTAT'] !== 'CONFIRMED'
                || $this->cents($receipt['IMPORT_ASSIGNAT']) !== $amountCents
            ) {
                throw SifException::conflict('Redsys order already claimed by a different economic receipt');
            }
            $classification = $this->knownClassification($db, $dsOrder)
                ?? $this->classifyInvoice($db, $snapshot, $dsOrder, $idpag, $receipt, $amountCents, $contractCents);
            $result = [
                'ok' => true,
                'idempotency_reused' => true,
                'uuid_factura' => $receipt['UUID_FACTURA'],
                'num_visible' => $receipt['NUM_VISIBLE'],
                'uuid_payment' => $receipt['UUID_PAYMENT'],
                'fiscal_payment_type' => $classification,
                'invoice_allocations' => $receipt['invoice_allocations'],
            ];
            $result=$this->complete($db,$dsOrder,$snapshot,$idInsc,$idpag,$amountCents,$contractCents,$result);
            return $this->invoiceHandler instanceof RedsysCourseReceiptIssuer
                ? $this->invoiceHandler->resumeReceiptSettlement($db,$dsOrder,$snapshot,$result) : $result;
        }

        $confirmedCents = $this->confirmedForEnrollment($db, $idInsc);
        $legacyPaidCents = $this->cents($snapshot['payment']['paid_before'] ?? '0.00');
        if ($legacyPaidCents > $confirmedCents) {
            throw SifException::conflict('Legacy payment balance exceeds reconciled SIF receipts');
        }
        if ($confirmedCents + $amountCents > $contractCents) {
            throw SifException::conflict('Redsys course payment exceeds the real SIF contract balance');
        }

        $collectionGuard = new CourseBeforePaymentCollectionGuard();
        $claimedPriorInvoice = $collectionGuard->resolve(
            $db,
            $idInsc,
            $contractCents,
            $confirmedCents,
            $amountCents,
            is_array($snapshot['confirmed_billing'] ?? null) ? $snapshot['confirmed_billing'] : []
        );
        $frozenPriorInvoice = $snapshot['payment']['before_payment_invoice_uuid'] ?? null;
        if ($frozenPriorInvoice !== null && !is_string($frozenPriorInvoice)) {
            throw SifException::conflict('Corrupted frozen course prior-invoice UUID');
        }

        $priorAdvance = $this->hasPriorAdvance($db, $idInsc);
        $plan = $this->selectReceiptPlan($db, $idInsc, $idpag, $dsOrder, $amountCents, $contractCents, $confirmedCents);
        $collectionGuard->assertFrozenRoute($claimedPriorInvoice, $frozenPriorInvoice, $plan, $amountCents);
        $allocations = $plan['invoice_allocations'];
        $newAmount = $plan['new_invoice_amount'];
        $classification = $newAmount === null ? 'INVOICE_COLLECTION'
            : ($this->receivedBeforeCourseStart($snapshot, $notification) ? 'ADVANCE'
                : (($amountCents === $contractCents && !$priorAdvance && $allocations === [])
                    ? 'FULL_PAYMENT_INVOICE' : 'INSTALLMENT_INVOICE'));
        $completed = null;
        $finish = function (\PDO $transaction, array $created) use (
            $dsOrder, $snapshot, $idInsc, $idpag, $amountCents, $contractCents,
            $classification, $allocations, $newAmount, &$completed
        ): void {
            $assigned = $allocations;
            foreach ($assigned as &$row) { $row['fiscal_type'] = 'INVOICE_COLLECTION'; }
            unset($row);
            if ($newAmount !== null) {
                $assigned[] = ['uuid_factura'=>$created['uuid_factura'],
                    'amount'=>$newAmount, 'fiscal_type'=>$classification];
            }
            $created['fiscal_payment_type'] = $classification;
            $created['invoice_allocations'] = $assigned;
            $completed = $this->complete($transaction, $dsOrder, $snapshot,
                $idInsc, $idpag, $amountCents, $contractCents, $created);
        };
        if ($newAmount === null) {
            $representative = $plan['invoice_rows'][$allocations[0]['uuid_factura']];
            $payload = [
                'idempotency_key'=>'PAYMENT|REDSYS|ORDER:' . $dsOrder,
                'movement_type'=>'CHARGE', 'method'=>'REDSYS', 'source_channel'=>'REDSYS',
                'amount'=>$this->money($amountCents), 'movement_date'=>(new ConfirmedRedsysReceiptDate())->fromNotification($notification)
                    ?? (string) $notification['CREATED_AT'],
                'provider_ref'=>$dsOrder, 'ds_order'=>$dsOrder, 'idpag'=>$idpag,
                'inscription_id'=>$idInsc,
                'allocations'=>array_map(static fn(array $row): array => $row +
                    ['allocation_type'=>'INSTALLMENT_PAYMENT'], $allocations),
            ];
            $this->payments->registerPayment($payload, function (\PDO $transaction, array $command, array $created)
                use ($finish, $representative): void {
                $finish($transaction, $created + ['uuid_factura'=>$representative['UUID_FACTURA'],
                    'num_visible'=>$representative['NUM_VISIBLE']]);
            });
        } else {
            $invoiceSnapshot = $snapshot;
            $invoiceSnapshot['payment']['paid_before'] = $this->money($confirmedCents);
            $invoiceSnapshot['payment']['covered_before'] = $plan['existing_coverage_total'];
            $invoiceSnapshot['payment']['fiscal_treatment'] = $classification;
            if ($this->invoiceHandler instanceof RedsysCourseReceiptIssuer) {
                $issued = $this->invoiceHandler->issueReceiptSettlement($db, $dsOrder,
                    $invoiceSnapshot, $newAmount, $allocations, $finish);
                if ($completed !== null) { $completed += $issued; }
            } else {
                if ($allocations !== []) {
                    throw SifException::conflict('Course issuer cannot atomically settle a mixed receipt');
                }
                // Compatibility for older custom issuers; production uses the
                // receipt issuer above and commits all settlement records together.
                $issued = $this->invoiceHandler->issueFromIntentSnapshot($db, $dsOrder, $invoiceSnapshot);
                $finish($db, $issued);
            }
        }
        if ($completed === null) {
            throw SifException::conflict('Course settlement callback was not executed');
        }
        return $completed;
    }


    private function complete(
        \PDO $db, string $dsOrder, array $snapshot, int $idInsc, int $idpag,
        int $amountCents, int $contractCents, array $result
    ): array {
        $owned = !$db->inTransaction();
        if ($owned) { $db->beginTransaction(); }
        try {
            $completed = $this->completeInTransaction($db, $dsOrder, $snapshot,
                $idInsc, $idpag, $amountCents, $contractCents, $result);
            if ($owned) { $db->commit(); }
            return $completed;
        } catch (\Throwable $exception) {
            if ($owned && $db->inTransaction()) { $db->rollBack(); }
            throw $exception;
        }
    }

    private function completeInTransaction(
        \PDO $db,
        string $dsOrder,
        array $snapshot,
        int $idInsc,
        int $idpag,
        int $amountCents,
        int $contractCents,
        array $result
    ): array {
        $uuidFactura = trim((string) ($result['uuid_factura'] ?? ''));
        $uuidPayment = trim((string) ($result['uuid_payment'] ?? ''));
        $classification = (string) ($result['fiscal_payment_type'] ?? '');
        if ($uuidFactura === '' || $uuidPayment === '' || !in_array(
            $classification, ['ADVANCE', 'INSTALLMENT_INVOICE', 'FULL_PAYMENT_INVOICE', 'INVOICE_COLLECTION'], true
        )) {
            throw SifException::conflict('Incomplete Redsys course fiscal/payment result');
        }

        $this->recordFiscalLink($db, $dsOrder, $idInsc, $idpag, $uuidFactura, $uuidPayment,
            $amountCents, $contractCents, $classification);

        $assignments = $result['invoice_allocations'] ?? [[
            'uuid_factura'=>$uuidFactura, 'amount'=>$this->money($amountCents), 'fiscal_type'=>$classification,
        ]];
        usort($assignments, static fn(array $a,array $b): int => $a['uuid_factura'] <=> $b['uuid_factura']);
        $this->recordFiscalAllocations($db, $dsOrder, $assignments, $uuidFactura, $classification, $amountCents);
        $result['invoice_allocations'] = $assignments;
        $result['settlement_type'] = count($assignments)>1 ? 'MULTI_INVOICE_RECEIPT' : $classification;

        // The ledger is idempotent per receipt and invoice assignment, and
        // commits atomically with the payment and fiscal receipt links.
        $result['fund_allocations'] = $this->funds->allocate($db, $dsOrder, $snapshot, $result);
        $this->linkCommercialPaymentEvent($db, $dsOrder, $snapshot, $uuidFactura, $idInsc,
            $classification === 'INVOICE_COLLECTION');
        return $result;
    }


    private function linkCommercialPaymentEvent(
        \PDO $db, string $dsOrder, array $snapshot, string $uuidFactura, int $idInsc,
        bool $collectionOnly
    ): void {
        $uuidOperation = trim((string) ($snapshot['operation']['uuid'] ?? ''));
        if ($uuidOperation === '') {
            return;
        }
        // UUID_INTENT on commercial_operation is only the FIRST/primary
        // checkout pointer. Later legitimate DS_ORDER attempts belong to the
        // same operation through the immutable intent's source + snapshot.
        $stmt = $db->prepare(
            "SELECT i.SOURCE_TYPE, i.SOURCE_ID, i.IDPAG,
                    co.UUID_OPERATION, co.SOURCE_TYPE AS OP_SOURCE_TYPE,
                    co.SOURCE_ID AS OP_SOURCE_ID, co.CURRENCY, co.NET_AMOUNT, co.PRICE_SNAPSHOT_JSON
             FROM redsys_payment_intent i
             JOIN commercial_operation co ON co.UUID_OPERATION = ?
             WHERE i.DS_ORDER = ?"
        );
        $stmt->execute([$uuidOperation, $dsOrder]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1 || (string) $rows[0]['SOURCE_TYPE'] !== 'CURS'
            || (int) $rows[0]['SOURCE_ID'] !== $idInsc
            || (int) $rows[0]['IDPAG'] !== (int) ($snapshot['payment']['idpag'] ?? 0)
            || (string) $rows[0]['UUID_OPERATION'] !== $uuidOperation
        ) {
            throw SifException::conflict('Redsys commercial event does not match the enrolled invoice');
        }

        $commercial = $rows[0];
        $commercial['SOURCE_TYPE'] = $commercial['OP_SOURCE_TYPE'];
        $commercial['SOURCE_ID'] = $commercial['OP_SOURCE_ID'];
        (new CourseCommercialReceiptScope())->resolve(
            $commercial, $idInsc, (int) $snapshot['payment']['idpag'],
            (string) $snapshot['payment']['amount']
        );
        // A payment event collecting a PREEXISTING invoice did not issue its
        // fiscal lines. Do not falsely demand materialization of that invoice
        // by the new receipt operation or overwrite its commercial origin.
        // The immutable intent + fiscal receipt link preserves this event.
        if ($collectionOnly) {
            return;
        }
        $owned = !$db->inTransaction();
        if ($owned) {
            $db->beginTransaction();
        }
        try {
            (new CommercialOperationRepository())->linkOrVerifyFiscalInvoice($db, $uuidOperation, $uuidFactura);
            if ($owned) {
                $db->commit();
            }
        } catch (\Throwable $exception) {
            if ($owned && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    private function selectReceiptPlan(\PDO $db, int $idInsc, int $idpag, string $dsOrder, int $amountCents, int $contractCents, int $confirmedCents): array
    {
        $stmt = $db->prepare(
            "SELECT DISTINCT f.UUID_FACTURA, f.NUM_VISIBLE, f.TOTAL, f.TIPUS_SERIE,
                    f.TIPUS_FACTURA, f.ESTAT_FACTURA,
                    (SELECT MIN(fr.FISCAL_ORDER) FROM factura_registres fr
                     WHERE fr.UUID_FACTURA = f.UUID_FACTURA) AS ISSUE_ORDER,
                    EXISTS(SELECT 1 FROM factura_rectificacio x
                           WHERE x.UUID_FACTURA_RECTIFICADA = f.UUID_FACTURA) AS HAS_RECTIFICATION
             FROM factura f
             JOIN fact_rels rel ON rel.UUID_FACTURA = f.UUID_FACTURA
             WHERE rel.SOURCE_TYPE = 'INSCRIPCIO'
               AND rel.SOURCE_ID = ?
               AND rel.RELATION_TYPE = 'ORIGIN'
             ORDER BY f.UUID_FACTURA"
        );
        $stmt->execute([$idInsc]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $coverage = [];
        $invoiceByUuid = [];

        foreach ($rows as $row) {
            if ((string) $row['TIPUS_SERIE'] !== 'A'
                || (string) $row['TIPUS_FACTURA'] !== 'F1'
                || (string) $row['ESTAT_FACTURA'] !== 'ISSUED'
                || (int) $row['HAS_RECTIFICATION'] !== 0
            ) {
                throw SifException::conflict('Course invoice has a fiscal status requiring manual reconciliation');
            }

            // F1 for one enrolment can contain 1 positive course line and
            // multiple negative discount rows (PR #622). It is NOT a group
            // invoice merely because it has more than one factura_linia.
            $lineStmt = $db->prepare(
                'SELECT TOTAL, DESC_IMPORT, SOURCE_TYPE, SOURCE_ID
                 FROM factura_linia WHERE UUID_FACTURA = ? ORDER BY ORDRE FOR UPDATE'
            );
            $lineStmt->execute([$row['UUID_FACTURA']]);
            $lines = $lineStmt->fetchAll(\PDO::FETCH_ASSOC);
            if ($lines === [] || count($lines) > 21) {
                throw SifException::conflict('Missing or ambiguous course invoice lines');
            }
            $productCount = 0;
            $totalLines = 0;
            foreach ($lines as $invoiceLine) {
                $lineAmount = $this->signedCents($invoiceLine['TOTAL']);
                $sourceType = trim((string) ($invoiceLine['SOURCE_TYPE'] ?? ''));
                $sourceId = trim((string) ($invoiceLine['SOURCE_ID'] ?? ''));
                if ($sourceType === 'INSCRIPCIO' && $sourceId === (string) $idInsc) {
                    if ($lineAmount <= 0 || ++$productCount !== 1) {
                        throw SifException::conflict('Course invoice has multiple enrolment product lines');
                    }
                } else {
                    // Discounts carry no separate commercial source and must
                    // deduct exactly the value of their explicit adjustment.
                    if ($lineAmount >= 0 || $sourceType !== '' || $sourceId !== ''
                        || $this->cents($invoiceLine['DESC_IMPORT'] ?? null) !== -$lineAmount) {
                        throw SifException::conflict('Shared invoice or non-reconciled discount line');
                    }
                }
                $totalLines += $lineAmount;
            }
            if ($productCount !== 1 || $totalLines !== $this->cents($row['TOTAL'])) {
                throw SifException::conflict('Course invoice lines do not match invoice net total');
            }

            $balanceStmt = $db->prepare(
                "SELECT COALESCE(SUM(CASE
                  WHEN pt.TIPUS_MOVIMENT IN ('CHARGE', 'COMPENSATION') THEN pa.IMPORT_ASSIGNAT
                  WHEN pt.TIPUS_MOVIMENT = 'REFUND' THEN -pa.IMPORT_ASSIGNAT
                  ELSE 0 END), 0)
                 FROM payment_allocation pa
                 JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
                 WHERE pa.UUID_FACTURA = ? AND pt.ESTAT = 'CONFIRMED'"
            );
            $balanceStmt->execute([$row['UUID_FACTURA']]);
            $paid = $this->cents($balanceStmt->fetchColumn());
            $coverage[] = [
                'uuid_factura' => (string) $row['UUID_FACTURA'],
                'issue_order' => (int) $row['ISSUE_ORDER'],
                'covered_amount' => (string) $row['TOTAL'],
                'allocated_before' => $this->money($paid),
            ];
            $invoiceByUuid[(string) $row['UUID_FACTURA']] = $row;
        }

        $plan = (new ConfirmedReceiptInvoiceRoutingPolicy())->plan(
            $this->money($contractCents), $this->money($confirmedCents),
            $this->money($amountCents), $coverage, $idpag, $dsOrder
        );
        $plan['invoice_rows'] = $invoiceByUuid;
        return $plan;
    }

    private function receiptForOrder(\PDO $db, string $dsOrder, int $idInsc): ?array
    {
        $stmt = $db->prepare("SELECT pt.*, pa.IMPORT_ASSIGNAT, pa.UUID_FACTURA, f.NUM_VISIBLE,
            EXISTS(SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=pa.UUID_FACTURA
                AND r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=? AND r.RELATION_TYPE='ORIGIN') AS OWNED
            FROM payment_transaction pt JOIN payment_allocation pa ON pa.UUID_PAYMENT=pt.UUID_PAYMENT
            JOIN factura f ON f.UUID_FACTURA=pa.UUID_FACTURA
            WHERE pt.DS_ORDER=? ORDER BY pa.UUID_FACTURA");
        $stmt->execute([$idInsc,$dsOrder]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === []) { return null; }
        $receipt = $rows[0];
        $sum = 0;
        $seen = [];
        $allocations = [];
        foreach ($rows as $row) {
            if ($row['UUID_PAYMENT'] !== $receipt['UUID_PAYMENT'] || !(int) $row['OWNED']
                || isset($seen[$row['UUID_FACTURA']])) {
                throw SifException::conflict('Course receipt contains unrelated or duplicate invoice assignments');
            }
            $seen[$row['UUID_FACTURA']] = true;
            $sum += $this->cents($row['IMPORT_ASSIGNAT']);
            $allocations[] = ['uuid_factura'=>$row['UUID_FACTURA'], 'amount'=>$row['IMPORT_ASSIGNAT']];
        }
        $header = $db->prepare('SELECT UUID_FACTURA FROM course_payment_fiscal_link WHERE DS_ORDER=?');
        $header->execute([$dsOrder]);
        $primary = $header->fetchColumn();
        if ($primary !== false) {
            if (!isset($seen[$primary])) { throw SifException::conflict('Receipt header has a foreign invoice'); }
            foreach ($rows as $row) {
                if ($row['UUID_FACTURA'] === $primary) {
                    $receipt['UUID_FACTURA']=$primary; $receipt['NUM_VISIBLE']=$row['NUM_VISIBLE'];
                }
            }
        }
        $receipt['IMPORT_ASSIGNAT']=$this->money($sum);
        $receipt['invoice_allocations']=$allocations;
        return $receipt;
    }

    private function confirmedForEnrollment(\PDO $db, int $idInsc): int
    {
        $stmt = $db->prepare(
            "SELECT m.MOVEMENT_TYPE, m.IMPORT, p.ESTAT, p.TIPUS_MOVIMENT
             FROM enrollment_fund_movement m
             LEFT JOIN payment_transaction p ON p.UUID_PAYMENT = m.UUID_PAYMENT
             WHERE m.ID_INSC_DESTI = ? OR m.ID_INSC_ORIGEN = ?"
        );
        $stmt->execute([$idInsc, $idInsc]);
        $paid = 0;
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            if (!in_array($row['MOVEMENT_TYPE'], ['EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION'], true)
                || $row['ESTAT'] !== 'CONFIRMED'
                || !in_array($row['TIPUS_MOVIMENT'], ['CHARGE', 'COMPENSATION'], true)) {
                throw SifException::conflict('Course fund reversal or unresolved receipt requires reconciliation');
            }
            $paid += $this->cents($row['IMPORT']);
        }
        return $paid;
    }

    private function hasPriorAdvance(\PDO $db, int $idInsc): bool
    {
        $stmt = $db->prepare(
            "SELECT 1 FROM course_payment_fiscal_link
             WHERE ID_INSC = ? AND FISCAL_TYPE = 'ADVANCE' LIMIT 1"
        );
        $stmt->execute([$idInsc]);
        return $stmt->fetchColumn() !== false;
    }

    private function knownClassification(\PDO $db, string $dsOrder): ?string
    {
        $stmt = $db->prepare('SELECT FISCAL_TYPE FROM course_payment_fiscal_link WHERE DS_ORDER = ?');
        $stmt->execute([$dsOrder]);
        $type = $stmt->fetchColumn();
        return $type === false ? null : (string) $type;
    }

    /**
     * Use only a frozen server-side course start (YYYY-MM-DD) and the confirmed
     * notification receipt day. If the date is not trustworthy/available, do
     * not falsely declare an advance.
     */
    private function receivedBeforeCourseStart(array $snapshot, array $notification): bool
    {
        $rawStart = trim((string) ($snapshot['course']['DATAI'] ?? ''));
        $rawReceipt = (new ConfirmedRedsysReceiptDate())->fromNotification($notification);
        if ($rawReceipt === null) {
            throw SifException::conflict('Signed provider transaction date is required before course invoice issuance');
        }
        if (preg_match('/^(\d{4}-\d{2}-\d{2})(?:\s|$)/D', $rawStart, $match) !== 1
            || preg_match('/^\d{4}-\d{2}-\d{2}(?:\s|$)/D', $rawReceipt) !== 1
        ) {
            throw SifException::conflict('Reliable frozen course start date is required for receipt timing');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $match[1]);
        if ($date === false || $date->format('Y-m-d') !== $match[1]) {
            throw SifException::conflict('Invalid frozen course start date');
        }

        return substr($rawReceipt, 0, 10) < $match[1];
    }

    private function classifyInvoice(
        \PDO $db, array $snapshot, string $dsOrder, int $idpag,
        array $receipt, int $amountCents, int $contractCents
    ): string {
        $stmt = $db->prepare(
            'SELECT IDEMPOTENCY_KEY, TOTAL, ESTAT_FACTURA
             FROM factura WHERE UUID_FACTURA = ?'
        );
        $stmt->execute([$receipt['UUID_FACTURA']]);
        $invoice = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($invoice === false || (string) $invoice['ESTAT_FACTURA'] !== 'ISSUED') {
            throw SifException::conflict('Payment invoice is missing or not issued');
        }

        $actualTotal = $this->cents($invoice['TOTAL']);
        if ($actualTotal < $amountCents) {
            throw SifException::conflict('Receipt exceeds its original invoiced coverage');
        }

        $ownInvoiceKey = 'REDSYS|CURS|IDPAG:' . $idpag . '|ORDER:' . $dsOrder;
        if ((string) $invoice['IDEMPOTENCY_KEY'] === $ownInvoiceKey
            && $actualTotal === $amountCents
        ) {
            // Recover after the fiscal invoice/payment transaction committed
            // but the cross-system fiscal link was not yet recorded.
            $notification = $this->notifications->findByDsOrder($db, $dsOrder);
            if ($notification === null) {
                throw SifException::conflict('Missing notification for invoice replay');
            }
            if ($this->receivedBeforeCourseStart($snapshot, $notification)) {
                return 'ADVANCE';
            }
            return $amountCents === $contractCents
                ? 'FULL_PAYMENT_INVOICE' : 'INSTALLMENT_INVOICE';
        }

        // Invoice created independently (e.g. before collecting the money).
        // The receipt is allocation to that already issued invoice, regardless
        // of whether it happens to equal the whole invoice amount.
        return 'INVOICE_COLLECTION';
    }

    private function recordFiscalLink(
        \PDO $db, string $dsOrder, int $idInsc, int $idpag, string $uuidFactura,
        string $uuidPayment, int $amountCents, int $contractCents, string $classification
    ): void {
        $owned = !$db->inTransaction();
        if ($owned) {
            $db->beginTransaction();
        }
        try {
            $stmt = $db->prepare('SELECT * FROM course_payment_fiscal_link WHERE DS_ORDER = ? FOR UPDATE');
            $stmt->execute([$dsOrder]);
            $existing = $stmt->fetch(\PDO::FETCH_ASSOC);
            if ($existing !== false) {
                if ((int) $existing['ID_INSC'] !== $idInsc || (int) $existing['IDPAG'] !== $idpag
                    || (string) $existing['UUID_FACTURA'] !== $uuidFactura
                    || (string) $existing['UUID_PAYMENT'] !== $uuidPayment
                    || $this->cents($existing['IMPORT']) !== $amountCents
                    || $this->cents($existing['TOTAL_CONTRACTE']) !== $contractCents
                    || (string) $existing['FISCAL_TYPE'] !== $classification
                ) {
                    throw SifException::conflict('Redsys fiscal link replay has different contents');
                }
            } else {
                $insert = $db->prepare(
                    'INSERT INTO course_payment_fiscal_link
                     (DS_ORDER, ID_INSC, IDPAG, UUID_FACTURA, UUID_PAYMENT,
                      IMPORT, TOTAL_CONTRACTE, FISCAL_TYPE)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $insert->execute([
                    $dsOrder, $idInsc, $idpag, $uuidFactura, $uuidPayment,
                    $this->money($amountCents), $this->money($contractCents), $classification,
                ]);
            }
            if ($owned) {
                $db->commit();
            }
        } catch (\Throwable $exception) {
            if ($owned && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    private function recordFiscalAllocations(
        \PDO $db, string $dsOrder, array $rows, string $primary, string $classification, int $total
    ): void {
        $sum = 0;
        $expected = [];
        foreach ($rows as $row) {
            $sum += $this->cents($row['amount']);
            $expected[$row['uuid_factura']] = [$this->money($this->cents($row['amount'])),
                $row['fiscal_type'] ?? ($row['uuid_factura']===$primary ? $classification : 'INVOICE_COLLECTION')];
        }
        if ($sum !== $total || count($expected)!==count($rows)) {
            throw SifException::conflict('Fiscal receipt assignments do not conserve the receipt');
        }
        $stmt = $db->prepare('SELECT UUID_FACTURA,IMPORT_ASSIGNAT,FISCAL_TYPE
            FROM course_payment_fiscal_allocation WHERE DS_ORDER=? ORDER BY UUID_FACTURA FOR UPDATE');
        $stmt->execute([$dsOrder]);
        $existing = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($existing !== []) {
            $actual=[];
            foreach($existing as $row) { $actual[$row['UUID_FACTURA']]=[$row['IMPORT_ASSIGNAT'],$row['FISCAL_TYPE']]; }
            if ($actual !== $expected) { throw SifException::conflict('Fiscal receipt allocation replay differs'); }
            return;
        }
        $insert=$db->prepare('INSERT INTO course_payment_fiscal_allocation
            (DS_ORDER,UUID_FACTURA,IMPORT_ASSIGNAT,FISCAL_TYPE) VALUES (?,?,?,?)');
        foreach($expected as $uuid=>$row) { $insert->execute([$dsOrder,$uuid,$row[0],$row[1]]); }
    }

    private function positiveId(mixed $value, string $label): int
    {
        if (!ctype_digit((string) $value) || (int) $value <= 0) {
            throw SifException::validation('Invalid Redsys course ' . $label);
        }
        return (int) $value;
    }

    private function cents(mixed $value): int
    {
        $raw = trim((string) $value);
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation('Invalid money in Redsys course settlement');
        }
        [$euros, $decimal] = array_pad(explode('.', $raw, 2), 2, '');
        return ((int) $euros * 100) + (int) str_pad($decimal, 2, '0');
    }

    private function signedCents(mixed $value): int
    {
        $raw = trim((string) $value);
        return str_starts_with($raw, '-')
            ? -$this->cents(substr($raw, 1))
            : $this->cents($raw);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

