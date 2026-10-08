<?php

namespace Prisma\Sif\Exception;

/**
 * Raised when a worker tries to finalize a Redsys callback job after
 * the processing claim has already been recovered/reassigned.
 */
final class StaleRedsysJobClaimException extends \RuntimeException
{
}
