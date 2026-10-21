<?php
declare(strict_types=1);

namespace Prisma\Sif\Contract;

/** Only the UC-082 diagnostic ledger; never fiscal/business writes. */
interface LegacyReconciliationStore
{
    public function open(array $plan, array $actor): array;
    public function append(string $run, array $plan, array $item, array $actor): void;
    public function complete(string $run, array $plan, array $actor): array;
    public function read(string $run, array $actor): array;
    public function page(int $afterId, int $limit, array $actor): array;
    public function linkRevalidation(string $previous, string $current, array $actor): array;
    public function recordFailure(string $run, array $plan, array $actor): void;
}
