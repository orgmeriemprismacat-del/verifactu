<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Internal dependency. Production uses the shared fenced WEB baseline reader. */
interface RefundRegistrationBaselineProvider
{
    /** Called under the caller's SIF transaction before the financial effect. */
    public function capture(PDO $sif, array $parts): array;
}
