<?php
declare(strict_types=1);

namespace Prisma\Sif\Contract;

interface FiscalCorrectionCaseExecutorInterface
{
    /** Approval permission does not imply permission to invoke every executor. */
    public function assertCanExecute(array $actor, array $case): void;
    public function execute(array $actor, array $case): array;
    /** Recover an existing canonical result; must not invoke an executor. */
    public function reconcile(array $actor, array $case): ?array;
}
