<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;

final class ManualPaymentService
{
    public function __construct(
        private ManualPaymentInvoiceRepository $invoices,
        private ManualPaymentPayloadBuilder $manualPayments,
        private PaymentService $payments
    ) {
    }

    public function registerByUuid(\PDO $sifDb, string $uuidFactura, array $input): array
    {
        $uuidFactura = trim($uuidFactura);
        if ($uuidFactura === '') {
            throw SifException::validation('Missing SIF invoice UUID');
        }

        $invoice = $this->invoices->findByUuid($sifDb, $uuidFactura);
        if ($invoice === null) {
            throw SifException::validation('SIF invoice not found for manual payment');
        }

        (new SharedManualPaymentAttributionGuard())->assertGenericRouteAllowed(
            $sifDb, (string) $invoice['UUID_FACTURA']
        );
        return $this->registerForInvoice($invoice, $input);
    }

    public function registerByNumVisible(\PDO $sifDb, string $numVisible, array $input): array
    {
        $numVisible = trim($numVisible);
        if ($numVisible === '') {
            throw SifException::validation('Missing SIF invoice number');
        }

        $invoice = $this->invoices->findByNumVisible($sifDb, $numVisible);
        if ($invoice === null) {
            throw SifException::validation('SIF invoice not found for manual payment');
        }

        (new SharedManualPaymentAttributionGuard())->assertGenericRouteAllowed(
            $sifDb, (string) $invoice['UUID_FACTURA']
        );
        return $this->registerForInvoice($invoice, $input);
    }

    public function registerByUuidInTransaction(\PDO $sifDb, string $uuidFactura, array $input): array
    {
        if (!$sifDb->inTransaction()) {
            throw new \LogicException('Manual payment requires an active transaction');
        }

        $uuidFactura = trim($uuidFactura);
        if ($uuidFactura === '') {
            throw SifException::validation('Missing SIF invoice UUID');
        }
        $invoice = $this->invoices->findByUuid($sifDb, $uuidFactura, true);
        if ($invoice === null) {
            throw SifException::validation('SIF invoice not found for manual payment');
        }

        (new SharedManualPaymentAttributionGuard())->assertGenericRouteAllowed(
            $sifDb, (string) $invoice['UUID_FACTURA']
        );
        return $this->registerForInvoice($invoice, $input, $sifDb);
    }

    public function registerByNumVisibleInTransaction(\PDO $sifDb, string $numVisible, array $input): array
    {
        if (!$sifDb->inTransaction()) {
            throw new \LogicException('Manual payment requires an active transaction');
        }

        $numVisible = trim($numVisible);
        if ($numVisible === '') {
            throw SifException::validation('Missing SIF invoice number');
        }
        $invoice = $this->invoices->findByNumVisible($sifDb, $numVisible, true);
        if ($invoice === null) {
            throw SifException::validation('SIF invoice not found for manual payment');
        }

        (new SharedManualPaymentAttributionGuard())->assertGenericRouteAllowed(
            $sifDb, (string) $invoice['UUID_FACTURA']
        );
        return $this->registerForInvoice($invoice, $input, $sifDb);
    }

    private function registerForInvoice(array $invoice, array $input, ?\PDO $transactionDb = null): array
    {
        $input['num_visible'] = $input['num_visible'] ?? ($invoice['NUM_VISIBLE'] ?? null);
        $payload = $this->manualPayments->forExistingInvoice((string) $invoice['UUID_FACTURA'], $input);
        $result = $transactionDb !== null
            ? $this->payments->registerPaymentInTransaction($transactionDb, $payload)
            : $this->payments->registerPayment($payload);
        $result['uuid_factura'] = $invoice['UUID_FACTURA'];
        $result['num_visible'] = $invoice['NUM_VISIBLE'];

        return $result;
    }
}
