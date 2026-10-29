<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * The generic signed API is NOT the commercial checkout authority for
 * dedicated sources. Preserve PACK's guarded route and the separately gated
 * withdrawn-debt route; use channel-specific preflight for all others.
 */
final class RedsysGenericIntentSourceGuard
{
    private const GENERIC_SOURCES = ['PACK', 'WITHDRAWN_COURSE_DEBT'];

    public function assertAllowed(string $sourceType): void
    {
        if (!in_array($sourceType, self::GENERIC_SOURCES, true)) {
            throw SifException::validation(
                'Redsys source must use its dedicated payment intent endpoint'
            );
        }
    }
}
