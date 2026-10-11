<?php

namespace Prisma\Sif\Exception;

/**
 * The processing lease has been reclaimed or completed by a different
 * worker/attempt. Never retry or open an incident on behalf of that owner.
 */
final class StaleRedsysJobClaimException extends \RuntimeException
{
}
