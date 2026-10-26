<?php
declare(strict_types=1);

namespace Prisma\Sif\Contract;

interface FiscalCorrectionCaseStoreInterface
{
    public function lock(string $key, callable $work): mixed;
    public function findByRequest(string $actor, string $requestId, string $environment): ?array;
    public function load(string $caseUuid): ?array;
    /** Append a complete immutable case snapshot; never update an audit row. */
    public function save(array $case, string $action, array $actor): void;
}
