<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * SMTP acceptance is not proof of mailbox delivery. Implementations MUST throw
 * for errors/timeouts; the caller then keeps SENDING for manual reconciliation.
 */
interface NotificationMailTransportInterface
{
    /** @param array<string,mixed> $message */
    public function send(array $message, string $messageKey): string;
}
