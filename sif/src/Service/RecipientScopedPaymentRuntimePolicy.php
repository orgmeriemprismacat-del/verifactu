<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** UC088 only. Do not grant the manual shared-receipt runtime. */
final class RecipientScopedPaymentRuntimePolicy
{
    public function enabled(): bool
    {
        if (getenv('SIF_ENV') === 'production') {
            return getenv('SIF_UC088_RECIPIENT_PAYMENTS_ENABLED') === '1'
                && getenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED') === '1'
                && TransitionalCronEnvironment::runtimeTransitional();
        }
        return getenv('SIF_UC088_RECIPIENT_PAYMENTS_ENABLED') === '1'
            && in_array(strtoupper(trim((string) getenv('SIF_ENV'))),
                ['DEV', 'DEVELOPMENT', 'TEST', 'TESTING', 'PREPRODUCTION'], true);
    }

    public function assertEnabled(): void
    {
        if (!$this->enabled()) {
            throw SifException::conflict('Recipient-scoped checkout is not enabled in this environment');
        }
    }

    public function assertDatabase(\PDO $db): void
    {
        $this->assertEnabled();
        if (getenv('SIF_ENV') === 'production') {
            TransitionalBusinessRuntime::assertDatabase($db, 'sif');
            return;
        }
        $name = $db->query('SELECT DATABASE()')->fetchColumn();
        if (!is_string($name) || !SharedReceiptRuntimePolicy::matchesDatabase($name)) {
            throw SifException::conflict('Recipient-scoped checkout requires the matching SIF database');
        }
    }
}
