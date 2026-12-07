<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** The transport ACK cannot overrule an immutable confirmed CHARGE. */
final class Uc002PostcommitAckGuard
{
    public static function assertCoherent(array $receipt): void
    {
        $reused = $receipt['idempotency_reused'] ?? null;
        if (($receipt['ok'] ?? null) !== true
            || !is_string($receipt['uuid_payment'] ?? null)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $receipt['uuid_payment']) !== 1
            || !is_bool($reused)
            || (array_key_exists('command_confirmed', $receipt) && $receipt['command_confirmed'] !== true)
            || (array_key_exists('recovery_required', $receipt) && $receipt['recovery_required'] !== false)
            || (array_key_exists('mutation_performed', $receipt) && $receipt['mutation_performed'] !== !$reused)
            || (array_key_exists('_http_status', $receipt)
                && (!is_int($receipt['_http_status']) || !in_array($receipt['_http_status'], [200, 201], true)))
            || (array_key_exists('retry_payment', $receipt) && $receipt['retry_payment'] !== false)
        ) {
            throw SifException::conflict('UC002 postcommit receipt ACK requires reconciliation');
        }
    }
}
