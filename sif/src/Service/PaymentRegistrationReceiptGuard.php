<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Endpoint-level receipt identity rule for manual and transfer charges.
 * A changed idempotency key must not make the same bank/PSP receipt appear
 * to be a separate economic movement.
 */
final class PaymentRegistrationReceiptGuard
{
    public function assertPresent(array $payload): void
    {
        $method = strtoupper(trim((string) ($payload['method'] ?? '')));
        if (!in_array($method, ['TRANSFERENCIA', 'MANUAL'], true)) {
            return;
        }

        foreach (['reference', 'provider_ref', 'ds_order'] as $field) {
            $value = $payload[$field] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return;
            }
        }

        throw SifException::validation(
            'Payment registration requires a stable external receipt identity'
        );
    }
}
