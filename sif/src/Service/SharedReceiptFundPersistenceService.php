<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

/**
 * Atomically append fund ownership evidence for ONE existing confirmed
 * PACK/GRUP CHARGE, after fiscal invoice coverage has been issued/validated.
 *
 * IMPORTANT: invoked INSIDE the transaction that created/reused the CHARGE,
 * preferably PaymentService::registerPaymentInTransaction(..., afterPersist).
 * Does not issue an invoice, create a payment, or commit a transaction.
 * The caller must load every fiscal scope/discount/paid_before row from SIF
 * under the appropriate locks and reject corrections/invalid fiscal timing.
 */
final class SharedReceiptFundPersistenceService
{
    private EnrollmentFundMovementRepository $movements;
    private SharedReceiptDistributionCoordinator $coordinator;

    public function __construct(
        ?EnrollmentFundMovementRepository $movements = null,
        ?SharedReceiptDistributionCoordinator $coordinator = null
    ) {
        $this->movements = $movements
            ?? new EnrollmentFundMovementRepository(new UuidGenerator());
        $this->coordinator = $coordinator ?? new SharedReceiptDistributionCoordinator();
    }

    /**
     * @param array<string,mixed> $route Frozen route from the SIF policy
     * @param list<array<string,mixed>> $frozenCoverage Net SIF invoice line partitions
     * @param list<array<string,mixed>> $requestedAttributions Explicit SIF-owned fund partitions
     * @param array{type:string,ref:string} $verifiedPayer SIF-frozen channel payer; PAY declaration is not bank verification
     * @return array{uuid_payment:string,amount:string,count:int,movements:list<array<string,mixed>>}
     */
    public function persist(
        \PDO $db,
        string $uuidPayment,
        string $dsOrder,
        array $route,
        array $frozenCoverage,
        array $requestedAttributions,
        array $verifiedPayer,
        ?string $newInvoiceUuid = null,
        ?string $uuidOperation = null
    ): array {
        if (!$db->inTransaction()) {
            throw new \RuntimeException(
                'Shared receipt fund evidence requires the caller payment transaction'
            );
        }
        if (preg_match('/^[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}$/D', $uuidPayment) !== 1
            || trim($dsOrder) === '' || strlen($dsOrder) > 40
            || !in_array(($route['source_type'] ?? null), ['PACK', 'GRUP'], true)
            || !is_int($route['idpag'] ?? null) || $route['idpag'] <= 0
            || (string) ($route['receipt_reference'] ?? '') !== $dsOrder
        ) {
            throw SifException::validation('Missing immutable shared receipt identity');
        }
        if ($uuidOperation !== null
            && preg_match('/^[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}$/D', $uuidOperation) !== 1) {
            throw SifException::validation('Invalid shared commercial operation UUID');
        }

        $cross=ManualExternalTpvInvoiceReceipt::activeCrossFamily($db,$uuidPayment,(string)$uuidOperation,$route,$frozenCoverage,$requestedAttributions,$verifiedPayer);
        $payment = $this->lockVerifiedPayment($db, $uuidPayment, $dsOrder, $route, $frozenCoverage, $requestedAttributions, $verifiedPayer, $uuidOperation);
        $plan = $this->coordinator->verifyDistribution(
            $route,
            $frozenCoverage,
            $requestedAttributions,
            $verifiedPayer,
            $newInvoiceUuid
        );
        if (!$cross && $this->cents($payment['IMPORT']) !== $this->cents($plan['payment_amount'])) {
            throw SifException::conflict('Shared fund attribution differs from confirmed charge');
        }

        $this->assertExistingInvoiceAllocations($db, $uuidPayment, $plan['invoice_allocations'],$cross);

        $results = [];
        $ordinal = 0;
        if($cross){$q=$db->prepare('SELECT COALESCE(MAX(ORDRE),0) FROM enrollment_fund_movement WHERE UUID_PAYMENT=?');$q->execute([$uuidPayment]);$ordinal=(int)$q->fetchColumn();}
        $initialOrdinal=$ordinal;
        foreach ($plan['attributions'] as $attribution) {
            $invoice = (string) $attribution['uuid_factura'];
            $lineId = (int) $attribution['invoice_line_id'];
            $idInsc = $attribution['id_insc'] ?? null;
            if (!is_int($idInsc) || $idInsc < 1) {
                throw SifException::conflict('Pack/group funds cannot be attributed to an unknown enrollment');
            }

            // Lock the original fiscal source; a net discount projection may
            // be below the gross product line, but never above it.
            $fiscalLine = $this->movements->findInvoiceLineForInscription(
                $db,
                $invoice,
                $idInsc
            );
            if ((int) $fiscalLine['ID'] !== $lineId) {
                throw SifException::conflict('Shared fund attribution mismatches frozen fiscal line');
            }

            ++$ordinal;
            $key = sprintf(
                'FUND|SHARED|PAYMENT:%s|LINE:%d|INSC:%d',
                strtolower($uuidPayment),
                $lineId,
                $idInsc
            );
            $existingFund = $this->movements->findByIdempotencyKey($db, $key, true);
            // If the repository reuses a pre-existing economic movement,
            // missing ownership audit evidence cannot be fabricated later.
            $result = $this->movements->insertOrReuseExternalAllocation(
                $db,
                [
                    'idempotency_key' => $key,
                    'order' => $ordinal,
                    'uuid_payment' => $uuidPayment,
                    'uuid_factura' => $invoice,
                    'invoice_line_id' => $lineId,
                    'id_insc' => $idInsc,
                    'amount' => (string) $attribution['amount'],
                    'currency' => 'EUR',
                    'uuid_operation' => $uuidOperation,
                    'correlation_id' => 'REDSYS|' . $dsOrder,
                    'notes' => 'Shared ' . $route['source_type'] . ' confirmed receipt',
                ]
            );
            if ($existingFund === null && ($result['idempotency_reused'] ?? false)) {
                // A previously linked legacy/alternate-key movement must be
                // reviewed before claiming fresh fund ownership retroactively.
                throw SifException::conflict(
                    'Existing shared fund movement has no canonical ownership origin'
                );
            }
            $this->persistOwnership(
                $db,
                (string) $result['uuid_movement'],
                $uuidPayment,
                (string) $route['source_type'],
                $attribution,
                $existingFund !== null
            );
            $results[] = $result;
        }
        if ($ordinal === $initialOrdinal) {
            throw SifException::conflict('Shared receipt has no enrollment money attribution');
        }

        // Re-read every linked invoice, participant and fund lot before
        // returning to the caller's enclosing payment transaction. The caller
        // owns the COMMIT; an inconsistency propagates and must roll it back.
        if(!$cross){
            Uc004MultilinePaymentOwner::appendSharedCharge($db,$uuidPayment);
            (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$uuidPayment);
        }

        return [
            'uuid_payment' => $uuidPayment,
            'amount' => (string) $plan['payment_amount'],
            'count' => $ordinal-$initialOrdinal,
            'movements' => $results,
        ];
    }

    private function lockVerifiedPayment(
        \PDO $db,
        string $uuidPayment,
        string $dsOrder,
        array $route, array $coverage, array $attributions, array $payer, ?string $operation
    ): array {
        $stmt = $db->prepare(
            'SELECT UUID_PAYMENT, IMPORT, TIPUS_MOVIMENT, ESTAT, METODE,
                    SOURCE_CHANNEL, PROVIDER_REF, DS_ORDER, IDPAG
             FROM payment_transaction
             WHERE UUID_PAYMENT = ? FOR UPDATE'
        );
        $stmt->execute([$uuidPayment]);
        $payment = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($payment)
            || (string) $payment['TIPUS_MOVIMENT'] !== 'CHARGE'
            || (string) $payment['ESTAT'] !== 'CONFIRMED'
            || (string) $payment['METODE'] !== 'REDSYS'
            || ((string) $payment['SOURCE_CHANNEL'] !== 'REDSYS'
                && !((string)$payment['SOURCE_CHANNEL']==='RECONCILIATION'&&ManualExternalTpvInvoiceReceipt::activeShared($db,$dsOrder,$route,$coverage,$attributions,$payer,$operation)))
            || (string) $payment['DS_ORDER'] !== $dsOrder
            || (string) $payment['PROVIDER_REF'] !== $dsOrder
            || ((int) $payment['IDPAG'] !== $route['idpag']&&!ManualExternalTpvInvoiceReceipt::activeCrossFamily($db,$uuidPayment,(string)$operation,$route,$coverage,$attributions,$payer))) {
            throw SifException::conflict('Shared payment does not match validated Redsys receipt');
        }
        return $payment;
    }

    /**
     * Re-read the immutable invoice assignments in the same transaction.
     * Do not infer from an invoice header or a generic operation.UUID_FACTURA.
     */
    private function assertExistingInvoiceAllocations(
        \PDO $db,
        string $uuidPayment,
        array $expected,bool $cross=false
    ): void {
        $stmt = $db->prepare(
            'SELECT UUID_FACTURA, IMPORT_ASSIGNAT
             FROM payment_allocation WHERE UUID_PAYMENT = ?
             ORDER BY UUID_FACTURA FOR UPDATE'
        );
        $stmt->execute([$uuidPayment]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $actual = [];
        foreach ($rows as $row) {
            $uuid = strtolower((string) $row['UUID_FACTURA']);
            $actual[$uuid] = ($actual[$uuid] ?? 0)
                + $this->cents($row['IMPORT_ASSIGNAT']);
        }
        $wanted = [];
        foreach ($expected as $row) {
            if (!is_array($row)) {
                throw SifException::validation('Invalid planned fiscal payment assignment');
            }
            $uuid = strtolower((string) ($row['uuid_factura'] ?? ''));
            if (isset($wanted[$uuid])) {
                throw SifException::conflict('Duplicate expected invoice assignment');
            }
            $wanted[$uuid] = $this->cents($row['amount'] ?? null);
        }
        if($cross){ManualExternalTpvInvoiceReceipt::assertActiveJointAllocations($db,$uuidPayment,$actual);return;}
        ksort($actual, SORT_STRING);
        ksort($wanted, SORT_STRING);
        if ($actual !== $wanted) {
            throw SifException::conflict('Persisted payment allocations disagree with locked fiscal route');
        }
    }

    private function persistOwnership(
        \PDO $db,
        string $uuidMovement,
        string $uuidPayment,
        string $sourceType,
        array $attribution,
        bool $replayed
    ): void {
        $data = [
            $uuidMovement,
            $uuidPayment,
            $sourceType,
            $attribution['payer_type'],
            $attribution['payer_ref'],
            $attribution['fund_owner_type'],
            $attribution['fund_owner_ref'],
            $attribution['ownership_basis'],
            $attribution['ownership_evidence_ref'],
        ];
        $stmt = $db->prepare(
            'SELECT UUID_MOVEMENT, UUID_PAYMENT, SOURCE_TYPE,
                    PAYER_TYPE, PAYER_REF, FUND_OWNER_TYPE,
                    FUND_OWNER_REF, OWNERSHIP_BASIS, EVIDENCE_REF
             FROM shared_receipt_fund_ownership
             WHERE UUID_MOVEMENT = ? FOR UPDATE'
        );
        $stmt->execute([$uuidMovement]);
        $existing = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (is_array($existing)) {
            $actual = [
                $existing['UUID_MOVEMENT'],
                $existing['UUID_PAYMENT'],
                $existing['SOURCE_TYPE'],
                $existing['PAYER_TYPE'],
                $existing['PAYER_REF'],
                $existing['FUND_OWNER_TYPE'],
                $existing['FUND_OWNER_REF'],
                $existing['OWNERSHIP_BASIS'],
                $existing['EVIDENCE_REF'],
            ];
            if ($actual !== $data) {
                throw SifException::conflict('Immutable shared fund ownership evidence differs on replay');
            }
            return;
        }
        if ($replayed) {
            throw SifException::conflict('Existing shared fund movement lacks original ownership evidence');
        }
        $db->prepare(
            'INSERT INTO shared_receipt_fund_ownership (
                UUID_MOVEMENT, UUID_PAYMENT, SOURCE_TYPE,
                PAYER_TYPE, PAYER_REF, FUND_OWNER_TYPE,
                FUND_OWNER_REF, OWNERSHIP_BASIS, EVIDENCE_REF
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute($data);
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Expected exact EUR amount');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }
}
