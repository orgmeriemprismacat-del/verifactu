<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;

final class ManualInstallmentPaymentService
{
    public function __construct(
        private ManualPaymentInvoiceRepository $invoices,
        private ManualInstallmentPaymentPayloadBuilder $installments,
        private PaymentService $payments
    ) {
    }

    public function registerByUuid(\PDO $sifDb, string $uuidFactura, array $input, ?callable $afterPersist = null): array
    {
        $uuidFactura = trim($uuidFactura);
        if ($uuidFactura === '') {
            throw SifException::validation('Missing SIF invoice UUID');
        }

        $invoice = $this->invoices->findByUuid($sifDb, $uuidFactura);
        if ($invoice === null) {
            throw SifException::validation('SIF invoice not found for manual installment');
        }

        return $this->registerForInvoice($sifDb, $invoice, $input, $afterPersist);
    }

    public function registerByNumVisible(\PDO $sifDb, string $numVisible, array $input, ?callable $afterPersist = null): array
    {
        $numVisible = trim($numVisible);
        if ($numVisible === '') {
            throw SifException::validation('Missing SIF invoice number');
        }

        $invoice = $this->invoices->findByNumVisible($sifDb, $numVisible);
        if ($invoice === null) {
            throw SifException::validation('SIF invoice not found for manual installment');
        }

        return $this->registerForInvoice($sifDb, $invoice, $input, $afterPersist);
    }

    public function registerWorkspaceByUuid(\PDO $sifDb, string $uuidFactura, array $input, ?callable $afterPersist = null): array
    {
        $payload = $this->installments->forWorkspacePayment($uuidFactura, $input);
        $invoice = $this->invoices->findByUuid($sifDb, $uuidFactura);
        if ($invoice === null) {
            throw SifException::validation('SIF invoice not found for workspace installment');
        }
        (new SharedManualPaymentAttributionGuard())->assertGenericRouteAllowed($sifDb, $uuidFactura);
        return $this->persistForInvoice($invoice, $payload, $afterPersist, true);
    }

    private function registerForInvoice(
        \PDO $sifDb,
        array $invoice,
        array $input,
        ?callable $afterPersist
    ): array {
        (new SharedManualPaymentAttributionGuard())->assertGenericRouteAllowed(
            $sifDb, (string) $invoice['UUID_FACTURA']
        );
        $payload = $this->installments->forExistingInvoice(
            (string) $invoice['UUID_FACTURA'],
            $input
        );

        // Preserve the exact provider reference of a previously persisted
        // idempotency key. PaymentService still checks the complete payload
        // hash and allocations; this only retains the historical identity.
        $existing=$sifDb->prepare('SELECT PROVIDER_REF FROM payment_transaction WHERE IDEMPOTENCY_KEY=?');
        $existing->execute([$payload['idempotency_key']]);
        $stored=$existing->fetch(\PDO::FETCH_ASSOC);
        // Preserve the historical key ONLY when an identical receipt was
        // already persisted. Distinct same-day new receipts need event identity.
        (new ManualInstallmentReceiptIdentityPolicy())->assertNewReceiptIdentity(
            (string) $payload['idempotency_key'],
            $stored !== false
        );
        if($stored!==false) {
            if($stored['PROVIDER_REF']===null) {unset($payload['provider_ref']);}
            else {
                unset($payload['provider_ref']);
                $legacy=[];
                foreach($payload as $key=>$value) {
                    $legacy[$key]=$value;
                    if($key==='movement_date') {$legacy['provider_ref']=$stored['PROVIDER_REF'];}
                }
                $payload=$legacy;
            }
        }

        return $this->persistForInvoice($invoice, $payload, $afterPersist);
    }

    private function persistForInvoice(array $invoice, array $payload, ?callable $afterPersist, bool $workspace = false): array
    {
        $fundResult = null;
        $historicalReview = false;
        // Every NEW direct or workspace installment uses the same canonical
        // enrollment-fund writer in the payment transaction. Historical
        // MANUAL|FRACCIO replays must never create missing funds as a backfill.
        $wrappedAfterPersist = function (
            \PDO $db,
            array $paymentPayload,
            array $paymentResult
        ) use ($afterPersist, $invoice, $workspace, &$fundResult, &$historicalReview): void {
            $reused = ($paymentResult['idempotency_reused'] ?? false) === true;
            if (!$workspace && !$reused) {
                // PaymentService has already established that this is a NEW
                // CHARGE, not an immutable idempotent/cross-channel replay.
                // A synthetic provider_ref must never become proof of receipt.
                // Throwing here rolls the new CHARGE back to its SAVEPOINT.
                (new ManualInstallmentReceiptIdentityPolicy())
                    ->assertNewDirectChargeHasReceiptReference($paymentPayload);
            }
            if (!$workspace && $reused) {
                // Historical MANUAL|FRACCIO rows may predate the fund ledger.
                // Report the mismatch without inventing movements on replay.
                $prior = (new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(
                    new \Prisma\Sif\Domain\UuidGenerator()
                ))->findExternalAllocationsForPayment(
                    $db,
                    (string) ($paymentResult['uuid_payment'] ?? ''),
                    true
                );
                $historicalReview = count($prior) !== 1
                    || (string) ($prior[0]['UUID_FACTURA'] ?? '') !== (string) $invoice['UUID_FACTURA']
                    || (int) ($prior[0]['ID_INSC_DESTI'] ?? 0) !== (int) ($paymentPayload['inscription_id'] ?? 0)
                    || (string) ($prior[0]['IMPORT'] ?? '') !== (string) ($paymentPayload['amount'] ?? '');
            }
            if ($workspace || !$reused) {
                $movements = new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(
                    new \Prisma\Sif\Domain\UuidGenerator()
                );
                if ($workspace && $reused
                    && $movements->findExternalAllocationsForPayment(
                        $db,
                        (string) ($paymentResult['uuid_payment'] ?? ''),
                        true
                    ) === []
                ) {
                    // Never let a route change silently manufacture an
                    // attribution for a historical confirmed receipt.
                    throw SifException::conflict(
                        'Confirmed installment has no enrollment fund lot; reconcile before replay'
                    );
                }
                $fundResult = (new InstallmentEnrollmentFundAllocationService(
                    $movements
                ))->allocate($db, $paymentPayload, $paymentResult);
            }

            $enriched = $paymentResult;
            $enriched['uuid_factura'] = $invoice['UUID_FACTURA'];
            $enriched['num_visible'] = $invoice['NUM_VISIBLE'];
            if ($fundResult !== null) {
                $enriched['enrollment_fund_allocation'] = $fundResult;
            }
            if ($historicalReview) {
                $enriched['fund_attribution_status'] = 'REVIEW_REQUIRED';
            }
            if ($afterPersist !== null) {
                $afterPersist($db, $paymentPayload, $enriched);
            }
        };

        $result = $this->payments->registerPayment($payload, $wrappedAfterPersist);
        $result['uuid_factura'] = $invoice['UUID_FACTURA'];
        $result['num_visible'] = $invoice['NUM_VISIBLE'];
        if ($fundResult !== null) {
            $result['enrollment_fund_allocation'] = $fundResult;
        }
        if ($historicalReview) {
            $result['fund_attribution_status'] = 'REVIEW_REQUIRED';
        }

        return $result;
    }
}
