<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocFinancingCaseRepository;

final class UsocEntityPaymentService
{
    public function __construct(
        private UsocFinancingCaseRepository $cases,
        private ManualPaymentService $manualPayments,
        private UsocCaseReconciler $reconciler
    ) {
    }

    public function registerByEntityInvoiceUuid(
        \PDO $sifDb,
        string $uuidEntityInvoice,
        array $input
    ): array {
        $uuidEntityInvoice = trim($uuidEntityInvoice);
        if ($uuidEntityInvoice === '') {
            throw SifException::validation('Missing USOC entity invoice UUID');
        }

        // Enforce the same exact-money contract for CLI/internal callers as
        // for the intranet proxy, before looking up or registering a payment.
        $amount = $input['amount'] ?? $input['import'] ?? $input['pagament'] ?? null;
        if (!is_string($amount) && !is_int($amount)) {
            throw SifException::validation('Invalid USOC entity payment amount: exact cents required');
        }
        try {
            $cents = DecimalAmount::cents($amount);
        } catch (\InvalidArgumentException) {
            throw SifException::validation('Invalid USOC entity payment amount: exact cents required');
        }
        if ($cents <= 0) {
            throw SifException::validation('Invalid USOC entity payment amount');
        }
        $input['amount'] = DecimalAmount::format($cents);

        $case = $this->cases->findByEntityInvoice($sifDb, $uuidEntityInvoice, true);
        if ($case === null) {
            throw SifException::conflict('Invoice is not linked to a USOC financing case');
        }

        $payment = $this->manualPayments->registerByUuid($sifDb, $uuidEntityInvoice, $input);

        try {
            $reconciled = $this->reconciler->reconcile(
                $sifDb,
                (int) $case['ID_INSC'],
                (int) $case['IDPAG']
            );
        } catch (\Throwable $exception) {
            $payment['reconciliation_pending'] = true;
            $payment['reconciliation_error'] = $exception->getMessage();

            return $payment;
        }

        $payment['reconciliation_pending'] = false;
        $payment['usoc_case'] = $reconciled;

        return $payment;
    }
}
