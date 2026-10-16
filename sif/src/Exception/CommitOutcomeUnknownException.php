<?php

declare(strict_types=1);

namespace Prisma\Sif\Exception;

/** Commit was attempted, but the client cannot certify the physical outcome. */
final class CommitOutcomeUnknownException extends \RuntimeException
{
}
