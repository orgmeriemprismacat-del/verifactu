<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Explicit local/development opt-in; never activates a hosting environment. */
final class RecipientScopedPaymentRuntimePolicy
{
    public function enabled(): bool
    {
        return getenv('SIF_UC088_RECIPIENT_PAYMENTS_ENABLED') === '1'
            && in_array(strtoupper(trim((string) getenv('SIF_ENV'))),
                ['DEV', 'DEVELOPMENT', 'TEST', 'TESTING'], true);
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
        $name = $db->query('SELECT DATABASE()')->fetchColumn();
        if (!is_string($name) || preg_match('/^sif_(?:dev|test)(?:_[a-z0-9_]+)?$/D', $name) !== 1) {
            throw SifException::conflict('Recipient-scoped checkout requires a development/test SIF database');
        }
    }
}
