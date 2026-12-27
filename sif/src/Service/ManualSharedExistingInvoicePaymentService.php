<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\ManualSharedGlobalInvoiceScopeRepository;
use Prisma\Sif\Repository\SharedReceiptFundCoverageRepository;

/**
 * Opt-in, fail-closed back-office receipt on EXISTING PACK/GRUP F1 invoices.
 *
 * Ordered receipts use the existing authenticated receipt payer source.
 * Explicit exceptional distributions still require trusted backend context.
 * Browser fields alone must never override a recorded receipt identity.
 * This service never issues a new fiscal invoice or performs a backfill.
 */
final class ManualSharedExistingInvoicePaymentService
{
    private SharedReceiptFundCoverageRepository $coverage;
    private EconomicPaymentDistributionPlanner $distribution;
    private EnrollmentFundMovementRepository $funds;

    public function __construct(
        private PaymentService $payments,
        ?SharedReceiptFundCoverageRepository $coverage = null,
        ?EconomicPaymentDistributionPlanner $distribution = null,
        ?EnrollmentFundMovementRepository $funds = null
    ) {
        $this->coverage = $coverage ?? new SharedReceiptFundCoverageRepository();
        $this->distribution = $distribution ?? new EconomicPaymentDistributionPlanner();
        $this->funds = $funds ?? new EnrollmentFundMovementRepository(new UuidGenerator());
    }


    /**
     * Existing transfer/manual source resolves its recorded payer, without a
     * separate accounting approval or browser-provided fund-owner partition.
     * Resolver returns type/ref and the SAME external receipt type/id.
     */
    public function registerInEnrollmentOrder(
        \PDO $db, array $receipt, callable $receiptPayerSource
    ): array {
        return $this->register(
            $db, $receipt,
            function (\PDO $tx, array $lockedReceipt, array $coverage) use ($receiptPayerSource): array {
                $payer = $receiptPayerSource($tx, $lockedReceipt);
                if (!is_array($payer)
                    || ($payer['external_receipt_type'] ?? null) !== $lockedReceipt['external_receipt_type']
                    || ($payer['external_receipt_id'] ?? null) !== $lockedReceipt['external_receipt_id']
                    || !in_array(($payer['type'] ?? null), ['PERSON', 'ENTITY'], true)
                    || !is_string($payer['ref'] ?? null)
                    || trim($payer['ref']) === '' || strlen($payer['ref']) > 120
                ) {
                    throw SifException::conflict('Recorded payer does not match the manual receipt source');
                }
                $payer = ['type' => $payer['type'], 'ref' => trim($payer['ref'])];
                // Trace to the actual receipt, not a fictitious bank/accounting
                // ownership certificate or an independent approval record.
                $reference = 'RECEIPT|' . hash('sha256',
                    $lockedReceipt['external_receipt_type'] . '|' . $lockedReceipt['external_receipt_id']
                );
                return [
                    'payer' => $payer,
                    'attributions' => $this->orderedAttributions(
                        $coverage, $lockedReceipt['amount'], $payer, $reference
                    ),
                ];
            },
            true
        );
    }

    /**
     * Ascending fiscal enrollment ID, then stable fiscal line ID/UUID.
     * Existing confirmed allocations remain immutable; consume only pending.
     */
    private function orderedAttributions(
        array $coverage, string $amount, array $payer, string $receiptReference
    ): array {
        $remaining = $this->cents($amount);
        if ($remaining <= 0 || $coverage === []) {
            throw SifException::validation('Ordered manual receipt requires positive amount and fiscal coverage');
        }
        $seen = [];
        foreach ($coverage as $row) {
            if (!is_array($row) || !is_int($row['id_insc'] ?? null) || $row['id_insc'] <= 0
                || !is_int($row['invoice_line_id'] ?? null) || $row['invoice_line_id'] <= 0
                || !is_string($row['uuid_factura'] ?? null)
                || !preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $row['uuid_factura'])
                || !is_string($row['total'] ?? null) || !is_string($row['paid_before'] ?? null)
                || $this->cents($row['paid_before']) > $this->cents($row['total'])
            ) {
                throw SifException::conflict('Invalid immutable enrollment coverage for manual receipt');
            }
            $key = $row['uuid_factura'] . '|' . $row['invoice_line_id'] . '|' . $row['id_insc'];
            if (isset($seen[$key])) {
                throw SifException::conflict('Duplicate enrollment coverage in ordered manual receipt');
            }
            $seen[$key] = true;
        }
        usort($coverage, static fn (array $a, array $b): int =>
            ($a['id_insc'] <=> $b['id_insc'])
            ?: ($a['invoice_line_id'] <=> $b['invoice_line_id'])
            ?: strcmp($a['uuid_factura'], $b['uuid_factura'])
        );
        $result = [];
        foreach ($coverage as $row) {
            $pending = $this->cents($row['total']) - $this->cents($row['paid_before']);
            $allocated = min($pending, $remaining);
            if ($allocated > 0) {
                $result[] = [
                    'uuid_factura' => $row['uuid_factura'],
                    'invoice_line_id' => $row['invoice_line_id'],
                    'id_insc' => $row['id_insc'], 'amount' => $this->money($allocated),
                    'owner_type' => $payer['type'], 'owner_ref' => $payer['ref'],
                    'ownership_basis' => 'DIRECT', 'evidence_ref' => $receiptReference,
                ];
                $remaining -= $allocated;
            }
        }
        if ($remaining !== 0) {
            throw SifException::conflict('Ordered manual receipt exceeds pending fiscal coverage');
        }
        return $result;
    }

    /**
     * @param array<string,mixed> $receipt Trusted bank/accounting receipt
     * @param callable(\PDO,array,array):array $approved Server-verified distribution
     */
    public function register(
        \PDO $db,
        array $receipt,
        callable $approved,
        bool $enforceGlobalOrder = false
    ): array {
        $this->assertDevelopmentOnly($db);
        // Allow the signed intranet audit gateway to own the transaction,
        // keeping source snapshot, payment, fund lots and terminal audit atomic.
        $ownsTransaction = !$db->inTransaction();
        $source = strtoupper(trim((string) ($receipt['source_type'] ?? '')));
        $operation = strtolower(trim((string) ($receipt['uuid_operation'] ?? '')));
        $idpag = $receipt['idpag'] ?? null;
        $type = strtoupper(trim((string) ($receipt['external_receipt_type'] ?? '')));
        $externalId = trim((string) ($receipt['external_receipt_id'] ?? ''));
        $amount = $receipt['amount'] ?? null;
        $date = trim((string) ($receipt['movement_date'] ?? ''));
        $invoices = $receipt['invoice_uuids'] ?? null;
        $bank=$receipt['bank']??null;
        $createdBy=$receipt['created_by']??null;
        if($bank!==null&&($type!=='BANK_REFERENCE'||!in_array($bank,['BBVA','CAIXA'],true)
            ||!is_string($createdBy)||trim($createdBy)===''||strlen($createdBy)>80))
            throw SifException::validation('Invalid shared transfer provenance');

        if (!in_array($source, ['PACK', 'GRUP'], true)
            || !preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $operation)
            || !is_int($idpag) || $idpag <= 0
            || !in_array($type, ['BANK_REFERENCE', 'PROVIDER_REF'], true)
            || $externalId === ''
            || strlen($externalId) > ($type === 'PROVIDER_REF' ? 80 : 120)
            || !$this->validMovementDate($date)
            || !is_string($amount) || $this->cents($amount) <= 0
            || !is_array($invoices) || $invoices === []
        ) {
            throw SifException::validation('Incomplete verified manual shared receipt');
        }
        $target = [];
        foreach ($invoices as $uuid) {
            if (!is_string($uuid)
                || !preg_match('/^[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}$/D', $uuid)) {
                throw SifException::validation('Manual shared receipt has an invalid invoice UUID');
            }
            $uuid = strtolower($uuid);
            if (isset($target[$uuid])) {
                throw SifException::conflict('Repeated invoice in manual shared receipt');
            }
            $target[$uuid] = true;
        }
        ksort($target, SORT_STRING);

        // One globally stable economic identity. Changing the key must never
        // make the same receipt a second CHARGE: PaymentService also checks
        // bank/PSP aliases under its transaction and validates replay payload.
        $key = 'MANUAL_SHARED|' . hash('sha256', $type . '|' . $externalId);
        if ($ownsTransaction) {
            $db->beginTransaction();
        }
        try {
            $existingStmt = $db->prepare(
                'SELECT UUID_PAYMENT, IMPORT, TIPUS_MOVIMENT, ESTAT, METODE,
                        IDPAG, PROVIDER_REF, REFERENCIA_BANCARIA, DATA_MOVIMENT, BANK_NAME
                 FROM payment_transaction WHERE IDEMPOTENCY_KEY = ? FOR UPDATE'
            );
            $existingStmt->execute([$key]);
            $existing = $existingStmt->fetch(\PDO::FETCH_ASSOC);
            if (is_array($existing)) {
                if($bank!==null&&($existing['BANK_NAME']??null)!==$bank)
                    throw SifException::conflict('Original shared receipt has different bank metadata');
                $result = $this->assertImmutableReplay(
                    $db, $existing, $type, $externalId, $amount, $idpag, $source, $operation, $target, $date
                );
                if ($ownsTransaction) {
                    $db->commit();
                }
                return $result;
            }

            // Serialize this manual channel against UC-021 and Redsys using
            // the same per-inscription coordination locks already in main.
            // Discover candidate origins without locking fiscal rows first;
            // then acquire locks in numeric order, and revalidate coverage.
            $globalScope = null;
            $globalRepo = null;
            if ($enforceGlobalOrder) {
                $globalRepo = new ManualSharedGlobalInvoiceScopeRepository();
                $globalScope = $globalRepo->discover($db, $operation);
                foreach (array_keys($target) as $uuid) {
                    if (!in_array($uuid, $globalScope['invoices'], true)) {
                        throw SifException::conflict('Selected invoice does not belong to complete PACK/GRUP operation');
                    }
                }
            }
            $originStmt = $db->prepare(
                "SELECT DISTINCT SOURCE_ID FROM fact_rels
                 WHERE UUID_FACTURA = ? AND SOURCE_TYPE = 'INSCRIPCIO'
                   AND RELATION_TYPE = 'ORIGIN'
                 ORDER BY SOURCE_ID"
            );
            $lockRelations = [];
            foreach (array_keys($target) as $uuid) {
                $originStmt->execute([$uuid]);
                foreach ($originStmt->fetchAll(\PDO::FETCH_COLUMN) as $raw) {
                    $id = (int) $raw;
                    if ($id <= 0) {
                        throw SifException::conflict('Invalid shared fiscal enrollment origin');
                    }
                    $lockRelations[$id] = [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => $id,
                        'relation_type' => 'ORIGIN',
                    ];
                }
            }
            if ($enforceGlobalOrder) {
                $selectedOrigins = array_keys($lockRelations);
                foreach ($selectedOrigins as $id) {
                    if (!in_array((int) $id, $globalScope['commercial_enrollment_ids'], true)) {
                        throw SifException::conflict('Selected invoice has foreign enrollment origin');
                    }
                }
                // All origin enrollments, including unselected invoices, lock
                // in numeric order before any fiscal/payment row is locked.
                foreach ($globalScope['commercial_enrollment_ids'] as $id) {
                    $lockRelations[$id] = [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => $id,
                        'relation_type' => 'ORIGIN',
                    ];
                }
            }
            if ($lockRelations === []) {
                throw SifException::conflict('Manual shared receipt has no fiscal origin enrollments');
            }
            (new \Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository())
                ->lockRelations($db, array_values($lockRelations));
            if ($enforceGlobalOrder
                && $globalRepo->discover($db, $operation) !== $globalScope) {
                throw SifException::conflict('PACK/GRUP fiscal operation scope changed while locking enrollments');
            }

            $operationStmt = $db->prepare(
                'SELECT SOURCE_TYPE, SOURCE_ID, PRODUCT_TYPE, CURRENCY
                 FROM commercial_operation WHERE UUID_OPERATION = ? FOR UPDATE'
            );
            $operationStmt->execute([$operation]);
            $commercial = $operationStmt->fetch(\PDO::FETCH_ASSOC);
            $commercialSource = $source === 'GRUP' ? 'GRUP_INVOICE' : 'PACK_PAYMENT';
            $sourceId = (string) ($commercial['SOURCE_ID'] ?? '');
            $expectedPrefix = 'IDPAG:' . $idpag;
            if (!is_array($commercial)
                || (string) $commercial['SOURCE_TYPE'] !== $commercialSource
                || (string) $commercial['PRODUCT_TYPE'] !== $source
                || (string) $commercial['CURRENCY'] !== 'EUR'
                || ($source === 'GRUP'
                    ? $sourceId !== $expectedPrefix
                    : !str_starts_with($sourceId, $expectedPrefix . '|PACK:'))) {
                throw SifException::conflict(
                    'Manual shared receipt operation does not match approved IDPAG and product'
                );
            }

            // Original manual GRUP receipts cannot bypass an atomic school takeover.
            if ($source === 'GRUP') {
                (new GroupSchoolPayerTakeoverGuard())
                    ->assertOriginalGroupCheckoutAllowed($db, $idpag);
            }

            $paidBefore = [];
            $requests = [];
            $invoiceScope = $enforceGlobalOrder
                ? $globalScope['invoices'] : array_keys($target);
            foreach ($invoiceScope as $uuid) {
                $head = $db->prepare(
                    'SELECT ESTAT_FACTURA, TIPUS_SERIE, TIPUS_FACTURA
                     FROM factura WHERE UUID_FACTURA = ? FOR UPDATE'
                );
                $head->execute([$uuid]);
                $invoice = $head->fetch(\PDO::FETCH_ASSOC);
                if (!is_array($invoice)
                    || (string) $invoice['ESTAT_FACTURA'] !== 'ISSUED'
                    || (string) $invoice['TIPUS_SERIE'] === 'R'
                    || (string) $invoice['TIPUS_FACTURA'] !== 'F1'
                ) {
                    throw SifException::conflict('Manual shared receipt requires a valid issued original invoice');
                }

                // Reject credit, refund or unconfirmed historical money; they
                // need the complete fiscal-family/beneficiary review first.
                $stmt = $db->prepare(
                    'SELECT pt.ESTAT, pt.TIPUS_MOVIMENT, pa.IMPORT_ASSIGNAT
                     FROM payment_allocation pa
                     JOIN payment_transaction pt ON pt.UUID_PAYMENT = pa.UUID_PAYMENT
                     WHERE pa.UUID_FACTURA = ? ORDER BY pa.ID FOR UPDATE'
                );
                $stmt->execute([$uuid]);
                $paid = 0;
                foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                    if ((string) $row['ESTAT'] !== 'CONFIRMED'
                        || (string) $row['TIPUS_MOVIMENT'] !== 'CHARGE') {
                        throw SifException::conflict('Non-standard prior receipt requires manual review');
                    }
                    $paid += $this->cents((string) $row['IMPORT_ASSIGNAT']);
                }
                $paidBefore[$uuid] = $this->money($paid);
                $requests[] = ['uuid_factura' => $uuid, 'amount' => '0.00'];
            }

            // Net line coverage and historic ownership are read from locked
            // SIF rows; neither invoice header nor browser supplies shares.
            $locked = $this->coverage->lockForSettlement(
                $db, $operation, $requests, $paidBefore
            );
            $frozenIds = [];
            foreach ($locked['rows'] as $row) {
                $frozenIds[(int) ($row['id_insc'] ?? 0)] = true;
            }
            ksort($frozenIds, SORT_NUMERIC);
            ksort($lockRelations, SORT_NUMERIC);
            if (array_keys($frozenIds) !== ($enforceGlobalOrder ? $globalScope['enrollment_ids'] : array_keys($lockRelations))
                || ($enforceGlobalOrder && array_keys($lockRelations)!==$globalScope['commercial_enrollment_ids'])) {
                throw SifException::conflict('Fiscal scope changed after acquiring enrollment flow locks');
            }
            $selectedCoverage = $enforceGlobalOrder
                ? array_values(array_filter(
                    $locked['rows'],
                    static fn (array $row): bool => isset($target[$row['uuid_factura']])
                ))
                : $locked['rows'];
            $verification = $approved($db, $receipt, $selectedCoverage);
            if (!is_array($verification)
                || !is_array($verification['payer'] ?? null)
                || !is_array($verification['attributions'] ?? null)) {
                throw SifException::conflict('Missing authenticated accounting approval');
            }
            $plan = $this->distribution->plan(
                $selectedCoverage, $verification['attributions'],
                $amount, $verification['payer']
            );
            if ($enforceGlobalOrder) {
                // Never let a signed internal client skip an earlier pending
                // enrollment simply by omitting that invoice from its POST.
                // The expected partition is computed over every operation
                // invoice under the common enrollment coordination locks.
                $globalExpected = $this->orderedAttributions(
                    $locked['rows'], $amount, $verification['payer'],
                    'RECEIPT|' . hash('sha256', $type . '|' . $externalId)
                );
                $this->assertSameOrderedPartitions(
                    $globalExpected, $plan['attributions']
                );
                $commercialCoverage=(new \Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository())
                    ->lockForNewInvoice($db,$operation,$idpag);
                (new SharedOrderedReceiptCommercialGuard())->assertConsistent(
                    $commercialCoverage['lines'],$locked['rows'],$plan['attributions'],$amount);
            }
            $plannedInvoices = [];
            foreach ($plan['invoice_allocations'] as $allocation) {
                $plannedInvoices[(string) $allocation['uuid_factura']] = true;
            }
            ksort($plannedInvoices, SORT_STRING);
            if ($plannedInvoices !== $target) {
                throw SifException::conflict('Approved amounts do not match selected fiscal invoices');
            }
            foreach ($plan['attributions'] as $row) {
                if (!is_int($row['id_insc'] ?? null)
                    || (int) $row['id_insc'] <= 0
                    || trim((string) ($row['ownership_evidence_ref'] ?? '')) === '') {
                    throw SifException::conflict('Manual shared money needs approved enrollment ownership evidence');
                }
            }

            $payload = [
                'idempotency_key' => $key,
                'movement_type' => 'CHARGE',
                'method' => $type === 'BANK_REFERENCE' ? 'TRANSFERENCIA' : 'MANUAL',
                'source_channel' => 'INTRANET',
                'amount' => $amount,
                'movement_date' => $date,
                'idpag' => $idpag,
                'allocations' => array_map(
                    static fn (array $row): array => $row + ['allocation_type' => 'INVOICE_PAYMENT'],
                    $plan['invoice_allocations']
                ),
            ];
            $payload[$type === 'BANK_REFERENCE' ? 'reference' : 'provider_ref'] = $externalId;
            if($bank!==null){$payload['bank']=$bank;$payload['created_by']=$createdBy;}

            $fundResult = null;
            $payment = Uc004MultilinePaymentOwner::registerSharedCharge(
                $db,$this->payments,$payload,$plan['attributions'],$source,$operation,
                function (\PDO $tx, array $_payload, array $registered) use (
                    $plan, $source, $operation, $externalId, &$fundResult
                ): void {
                    $paymentUuid = (string) ($registered['uuid_payment'] ?? '');
                    if ($paymentUuid === '') {
                        throw SifException::conflict('Manual shared payment lacks payment UUID');
                    }
                    $fundResult = $this->persist(
                        $tx, $paymentUuid, $source, $operation, $externalId, $plan
                    );
                }
            );
            if ($ownsTransaction) {
                $db->commit();
            }
            $payment['invoice_allocations'] = $plan['invoice_allocations'];
            $payment['fund_allocations'] = $fundResult;
            return $payment;
        } catch (\Throwable $error) {
            if ($ownsTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    /**
     * Compare exact invoice/line/enrollment amounts; numeric order was
     * established on the full locked operation scope, not on browser choices.
     * Ownership is validated independently by the distribution planner.
     */
    private function assertSameOrderedPartitions(array $expected, array $actual): void
    {
        $normalize = function (array $items): array {
            $parts = [];
            foreach ($items as $row) {
                $uuid = (string) ($row['uuid_factura'] ?? '');
                $line = $row['invoice_line_id'] ?? null;
                $insc = $row['id_insc'] ?? null;
                $amount = $row['amount'] ?? null;
                if (!is_int($line) || $line <= 0 || !is_int($insc) || $insc <= 0
                    || !is_string($amount) || $this->cents($amount) <= 0) {
                    throw SifException::conflict('Incomplete ordered shared receipt partition');
                }
                $key = $uuid . '|' . $line . '|' . $insc;
                if (isset($parts[$key])) {
                    throw SifException::conflict('Duplicate ordered shared receipt partition');
                }
                $parts[$key] = $this->cents($amount);
            }
            ksort($parts, SORT_STRING);
            return $parts;
        };
        if ($normalize($expected) !== $normalize($actual)) {
            throw SifException::conflict(
                'Shared manual receipt skips or changes the globally earliest pending enrollment'
            );
        }
    }

    private function persist(
        \PDO $db, string $paymentUuid, string $source,
        string $operation, string $externalId, array $plan
    ): array {
        $results = [];
        foreach ($plan['attributions'] as $index => $row) {
            $idInsc = (int) $row['id_insc'];
            $line = $this->funds->findInvoiceLineForInscription(
                $db, (string) $row['uuid_factura'], $idInsc
            );
            if ((int) $line['ID'] !== (int) $row['invoice_line_id']) {
                throw SifException::conflict('Manual fund line changed after frozen coverage');
            }
            $key = sprintf(
                'FUND|SHARED|PAYMENT:%s|LINE:%d|INSC:%d',
                strtolower($paymentUuid), (int) $line['ID'], $idInsc
            );
            $prior = $this->funds->findByIdempotencyKey($db, $key, true);
            $lot = $this->funds->insertOrReuseExternalAllocation($db, [
                'idempotency_key' => $key,
                'order' => $index + 1,
                'uuid_payment' => $paymentUuid,
                'uuid_factura' => $row['uuid_factura'],
                'invoice_line_id' => (int) $line['ID'],
                'id_insc' => $idInsc,
                'amount' => $row['amount'],
                'currency' => 'EUR',
                'uuid_operation' => $operation,
                'correlation_id' => 'MANUAL|' . hash('sha256', $externalId),
                'notes' => 'Verified manual shared receipt',
            ]);
            $ownership = [
                $lot['uuid_movement'], $paymentUuid, $source,
                $row['payer_type'], $row['payer_ref'],
                $row['fund_owner_type'], $row['fund_owner_ref'],
                $row['ownership_basis'], $row['ownership_evidence_ref'],
            ];
            $check = $db->prepare(
                'SELECT UUID_MOVEMENT, UUID_PAYMENT, SOURCE_TYPE,
                        PAYER_TYPE, PAYER_REF, FUND_OWNER_TYPE,
                        FUND_OWNER_REF, OWNERSHIP_BASIS, EVIDENCE_REF
                 FROM shared_receipt_fund_ownership
                 WHERE UUID_MOVEMENT = ? FOR UPDATE'
            );
            $check->execute([$lot['uuid_movement']]);
            $existing = $check->fetch(\PDO::FETCH_ASSOC);
            if (is_array($existing)) {
                if (array_values($existing) !== $ownership) {
                    throw SifException::conflict('Immutable manual fund ownership changed');
                }
            } elseif ($prior !== null || ($lot['idempotency_reused'] ?? false)) {
                throw SifException::conflict('Reused fund lot lacks original ownership evidence');
            } else {
                $insert = $db->prepare(
                    'INSERT INTO shared_receipt_fund_ownership (
                        UUID_MOVEMENT, UUID_PAYMENT, SOURCE_TYPE,
                        PAYER_TYPE, PAYER_REF, FUND_OWNER_TYPE, FUND_OWNER_REF,
                        OWNERSHIP_BASIS, EVIDENCE_REF
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $insert->execute($ownership);
            }
            $results[] = $lot;
        }
        Uc004MultilinePaymentOwner::appendSharedCharge($db,$paymentUuid);
        (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db, $paymentUuid);
        return $results;
    }

    private function assertImmutableReplay(
        \PDO $db, array $payment, string $type, string $reference,
        string $amount, int $idpag, string $source, string $operation, array $target, string $date
    ): array {
        $uuid = (string) $payment['UUID_PAYMENT'];
        if ((string) $payment['TIPUS_MOVIMENT'] !== 'CHARGE'
            || (string) $payment['ESTAT'] !== 'CONFIRMED'
            || $this->cents((string) $payment['IMPORT']) !== $this->cents($amount)
            || (string) ($payment['DATA_MOVIMENT'] ?? '') !== $date
            || (int) $payment['IDPAG'] !== $idpag
            || (string) $payment['METODE'] !== ($type === 'BANK_REFERENCE' ? 'TRANSFERENCIA' : 'MANUAL')
            || (string) $payment[$type === 'BANK_REFERENCE' ? 'REFERENCIA_BANCARIA' : 'PROVIDER_REF'] !== $reference
        ) {
            throw SifException::conflict('Manual shared receipt replay changes immutable payment identity');
        }
        $stmt = $db->prepare(
            'SELECT UUID_FACTURA FROM payment_allocation WHERE UUID_PAYMENT = ?
             ORDER BY UUID_FACTURA FOR UPDATE'
        );
        $stmt->execute([$uuid]);
        $actual = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $invoice) {
            if (isset($actual[(string) $invoice])) {
                throw SifException::conflict('Duplicate original invoice allocation on replay');
            }
            $actual[(string) $invoice] = true;
        }
        ksort($actual, SORT_STRING);
        if ($actual !== $target) {
            throw SifException::conflict('Manual shared receipt replay changed invoice partition');
        }
        $proof = (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db, $uuid);
        // Replay reads original external lots, never today's enrollment
        // balance or derived transfer/refund/compensation movements.
        $stmt = $db->prepare(
            "SELECT m.UUID_MOVEMENT, m.UUID_OPERATION,
                    o.UUID_MOVEMENT AS OWNERSHIP_MOVEMENT, o.SOURCE_TYPE,
                    o.PAYER_TYPE, o.PAYER_REF, o.FUND_OWNER_TYPE,
                    o.FUND_OWNER_REF, o.OWNERSHIP_BASIS, o.EVIDENCE_REF
             FROM enrollment_fund_movement m
             LEFT JOIN shared_receipt_fund_ownership o
               ON o.UUID_MOVEMENT = m.UUID_MOVEMENT AND o.UUID_PAYMENT = m.UUID_PAYMENT
             WHERE m.UUID_PAYMENT = ? AND m.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
             ORDER BY m.ID FOR UPDATE"
        );
        $stmt->execute([$uuid]);
        $this->assertOriginalOwnership(
            $stmt->fetchAll(\PDO::FETCH_ASSOC), $source, $operation, (int) $proof['lot_count']
        );
        return ['ok' => true, 'idempotency_reused' => true, 'uuid_payment' => $uuid];
    }


    /**
     * Original ownership must remain complete after any lifecycle action.
     * This validates stored evidence; it never creates accounting approval.
     */
    private function assertOriginalOwnership(
        array $rows, string $source, string $operation, int $lotCount
    ): void {
        if ($lotCount <= 0 || count($rows) !== $lotCount) {
            throw SifException::conflict('Original shared receipt has incomplete ownership coverage');
        }
        $seen = [];
        foreach ($rows as $row) {
            $movement = (string) ($row['UUID_MOVEMENT'] ?? '');
            $payerType = (string) ($row['PAYER_TYPE'] ?? '');
            $ownerType = (string) ($row['FUND_OWNER_TYPE'] ?? '');
            $payer = (string) ($row['PAYER_REF'] ?? '');
            $owner = (string) ($row['FUND_OWNER_REF'] ?? '');
            $evidence = (string) ($row['EVIDENCE_REF'] ?? '');
            $basis = (string) ($row['OWNERSHIP_BASIS'] ?? '');
            $sameOwner = $payerType === $ownerType && $payer === $owner;
            if ($movement === '' || isset($seen[$movement])
                || (string) ($row['OWNERSHIP_MOVEMENT'] ?? '') !== $movement
                || (string) ($row['UUID_OPERATION'] ?? '') !== $operation
                || (string) ($row['SOURCE_TYPE'] ?? '') !== $source
                || !in_array($payerType, ['PERSON', 'ENTITY'], true)
                || !in_array($ownerType, ['PERSON', 'ENTITY'], true)
                || trim($payer) === '' || strlen($payer) > 120
                || trim($owner) === '' || strlen($owner) > 120
                || trim($evidence) === '' || strlen($evidence) > 120
                || ($sameOwner ? $basis !== 'DIRECT'
                    : !in_array($basis, ['THIRD_PARTY', 'ASSIGNMENT'], true))
            ) {
                throw SifException::conflict('Original shared receipt has unaudited fund ownership');
            }
            $seen[$movement] = true;
        }
    }

    private function assertDevelopmentOnly(\PDO $db): void
    {
        $env = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
        if (getenv('SIF_MANUAL_SHARED_RECEIPT_ENABLED') !== '1'
            || (!in_array($env, ['dev', 'development', 'test', 'testing', 'preproduction'], true)&&!ManualLinkedRuntime::active())) {
            throw SifException::conflict('Manual shared settlement is not enabled outside DEV/TEST');
        }
        $database = (string) $db->query('SELECT DATABASE()')->fetchColumn();
        if ($database !== (getenv('SIF_ENV') === 'production'&&ManualLinkedRuntime::active()?'factures':(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev'))
            && preg_match('/^sif_test(?:_[a-z0-9_]+)?$/D', $database) !== 1) {
            throw SifException::conflict('Manual shared settlement refuses non-development SIF database');
        }
    }

    private function validMovementDate(string $date): bool
    {
        if (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $date) !== 1) {
            return false;
        }
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date);
        return $parsed !== false && $parsed->format('Y-m-d H:i:s') === $date;
    }

    private function cents(string $amount): int
    {
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $amount) !== 1) {
            throw SifException::validation('Manual shared receipt requires exact cents');
        }
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
