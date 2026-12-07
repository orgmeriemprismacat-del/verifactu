<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Runs inside the fiscal writer's transaction; failure rolls back the graph. */
interface FiscalRecordExecutionObserver
{
    public function recorded(\PDO $db, array $result, string $approvalUuid): void;
}
