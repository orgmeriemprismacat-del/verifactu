<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\FiscalQueueSchedulingHead;

/** Compatibility adapter; FiscalQueueSchedulingHead owns the only FIFO algorithm. */
final class AeatEffectiveQueueHead
{
    public function __construct(private ?AeatRejectedHeadPolicy $continuationPolicy = null) {}

    public function select(\PDO $db, array $context, bool $forUpdate): ?array
    {
        $row = (new FiscalQueueSchedulingHead($this->continuationPolicy, $context))->next($db, $forUpdate);
        if ($row !== null) $row['DUE'] = $row['IS_DUE'];
        return $row;
    }
}
