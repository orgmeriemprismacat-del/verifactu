<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-069: a real before-payment invoice must be linked to an authorized
 * confirmation in the invoice transaction.
 *
 * The no-callback path remains available only in isolated TEST CLI runs for
 * synthetic legacy compatibility tests. Even pay-test HTTP must fail closed.
 * This guard does not itself authorize
 * an operator, invoice or payment.
 */
final class InvoiceBeforePaymentFiscalConsentGate
{
    public static function assertCanIssue(?callable $confirmationWriter, string $environment): void
    {
        $env = strtolower(trim($environment));
        if ($confirmationWriter !== null || self::isSyntheticCliContext($env, PHP_SAPI)) {
            return;
        }

        throw SifException::forbidden(
            'UC069 fiscal confirmation writer is required before invoice-before-payment issuance'
        );
    }

    /** No HTTP SAPI, including the built-in PHP server, may skip fiscal consent. */
    private static function isSyntheticCliContext(string $environment, string $sapi): bool
    {
        return $sapi === 'cli' && in_array($environment, ['test', 'testing'], true);
    }

    /** Central UC-004 issuer guard, including direct callers and replays. */
    public static function wrapForIssuer(
        array $payload,
        ?callable $confirmationWriter,
        string $environment
    ): ?callable {
        self::assertCanIssue($confirmationWriter, $environment);
        if ($confirmationWriter === null) {
            return null; // Explicit synthetic TEST CLI compatibility only.
        }
        $expectedHash = (new PayloadIdempotencyValidator())->calculateHash($payload);
        return static function (\PDO $db, array $invoice) use ($confirmationWriter, $expectedHash): void {
            $confirmationWriter($db, $invoice);
            (new \Prisma\Sif\Repository\InvoiceBeforePaymentFiscalConfirmationRepository())
                ->assertRecorded($db, $invoice, $expectedHash);
        };
    }

}
