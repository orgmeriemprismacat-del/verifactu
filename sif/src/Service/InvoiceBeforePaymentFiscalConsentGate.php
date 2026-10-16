<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-069: a real before-payment invoice must be linked to an authorized
 * confirmation in the invoice transaction.
 *
 * The no-callback path remains available only in isolated TEST runtime for
 * synthetic legacy compatibility tests. This guard does not itself authorize
 * an operator, invoice or payment.
 */
final class InvoiceBeforePaymentFiscalConsentGate
{
    public static function assertCanIssue(?callable $confirmationWriter, string $environment): void
    {
        $env = strtolower(trim($environment));
        if ($confirmationWriter !== null || in_array($env, ['test', 'testing'], true)) {
            return;
        }

        throw SifException::forbidden(
            'UC069 fiscal confirmation writer is required before invoice-before-payment issuance'
        );
    }
}
