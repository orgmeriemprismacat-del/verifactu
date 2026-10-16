<?php
declare(strict_types=1);
namespace Prisma\Sif\Contract;

interface FactRelationMaintenanceStore
{
    public function snapshot(string $uuid): array;
    public function history(string $uuid, ?string $beforeItem = null): array;
    /** Persist immutable intent before contacting the WEB writer. */
    public function prepare(array $intent): array;
    /** Own both local transactions; resume a WEB receipt after an ambiguous commit. */
    public function execute(array $command, callable $decide): array;
}
