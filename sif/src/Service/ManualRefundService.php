<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;

final class ManualRefundService
{
    public function __construct(
        private ManualPaymentInvoiceRepository $invoices,
        private ManualRefundPayloadBuilder $manualRefunds,
        private PaymentService $payments,
        private ?EnrollmentFundMovementRepository $funds = null
    ) {
        $this->funds ??= new EnrollmentFundMovementRepository(new UuidGenerator());
    }

    public function registerByUuid(\PDO $sifDb, string $uuidFactura, array $input): array
    {
        $uuidFactura = trim($uuidFactura);
        if ($uuidFactura === '') {
            throw SifException::validation('Missing SIF invoice UUID');
        }

        $invoice = $this->invoices->findByUuid($sifDb, $uuidFactura);
        if ($invoice === null) {
            throw SifException::validation('SIF invoice not found for manual refund');
        }

        return $this->registerForInvoice($sifDb, $invoice, $input);
    }

    public function registerByNumVisible(\PDO $sifDb, string $numVisible, array $input): array
    {
        $numVisible = trim($numVisible);
        if ($numVisible === '') {
            throw SifException::validation('Missing SIF invoice number');
        }

        $invoice = $this->invoices->findByNumVisible($sifDb, $numVisible);
        if ($invoice === null) {
            throw SifException::validation('SIF invoice not found for manual refund');
        }

        return $this->registerForInvoice($sifDb, $invoice, $input);
    }

    private function registerForInvoice(
        \PDO $sifDb,
        array $invoice,
        array $input
    ): array {
        $input['num_visible'] = $input['num_visible'] ?? ($invoice['NUM_VISIBLE'] ?? null);
        $payload = $this->manualRefunds->forExistingInvoice(
            (string) $invoice['UUID_FACTURA'],
            $input
        );

        $idInsc = (int) ($payload['source_enrollment_id'] ?? 0);
        $operation = function (\PDO $db) use ($invoice, $payload, $idInsc): array {
            if(GroupedUc004Coverage::isCandidateKey($invoice['IDEMPOTENCY_KEY']??null)&&GroupedUc004Coverage::isShared($db,(string)$invoice['UUID_FACTURA'],true)){
                $members=GroupedUc004Coverage::readAll($db,(string)$invoice['UUID_FACTURA'],true,true);
                if($idInsc<=0||!isset($members[$idInsc]))
                    throw SifException::conflict('Grouped refund needs its exact origin enrollment');
            }
            // PaymentService encloses this hook in the same savepoint as a
            // new payment or an idempotent/external-receipt replay. A caller
            // may catch a fund/provenance failure and commit unrelated work;
            // it must never keep a REFUND or a partial fund exit from it.
            $afterPersist = $idInsc > 0
                ? function (\PDO $paymentDb, array $registeredPayload, array $payment) use ($invoice, $idInsc): void {
                    $this->recordRefundExit($paymentDb, $invoice, $registeredPayload, $payment, $idInsc);
                    if(GroupedUc004Coverage::isShared($paymentDb,(string)$invoice['UUID_FACTURA'],true)){
                        $members=GroupedUc004Coverage::readAll($paymentDb,(string)$invoice['UUID_FACTURA'],true,true);
                        GroupedUc004Coverage::paidByMember($paymentDb,(string)$invoice['UUID_FACTURA'],$members,true);
                    }
                }
                : null;
            $result = $this->payments->registerPaymentInTransaction($db, $payload, $afterPersist);

            $result['uuid_factura'] = $invoice['UUID_FACTURA'];
            $result['num_visible'] = $invoice['NUM_VISIBLE'];
            $result['payment_idempotency_key'] = $payload['idempotency_key'];

            return $result;
        };

        if ($sifDb->inTransaction()) {
            return $operation($sifDb);
        }

        // Use the caller's connection in both paths. TransactionRunner also
        // rejects an unconfirmed BEGIN/COMMIT instead of reporting success.
        return (new TransactionRunner($sifDb))->run($operation);
    }

    private function recordRefundExit(
        \PDO $db,
        array $invoice,
        array $payload,
        array $payment,
        int $idInsc
    ): void {
        $key = (string) $payload['idempotency_key'];
        $correlationId = trim((string) ($payload['correlation_id'] ?? ''));
        if ($correlationId === '') {
            $correlationId = 'UC006|REFUND|'
                . substr(hash('sha256', $key), 0, 32);
        }

        $this->funds->insertOrReuseRefundExit($db, [
            'idempotency_key' => 'FUND|REFUND_EXIT|'
                . hash('sha256', $key)
                . '|INSC:' . $idInsc,
            'order' => 1,
            'uuid_payment' => (string) $payment['uuid_payment'],
            'uuid_factura' => (string) $invoice['UUID_FACTURA'],
            'id_insc_origin' => $idInsc,
            'amount' => $payload['amount'],
            'currency' => 'EUR',
            'uuid_operation' => $payload['uuid_operation'] ?? null,
            'correlation_id' => $correlationId,
            'notes' => $payload['notes'] ?? 'UC-006 confirmed refund exit',
        ]);
    }
}
