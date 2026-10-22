<?php
declare(strict_types=1);
namespace Prisma\Sif\Repository;

interface LegacyDivergenceStore
{
    public function locked(string $identity, callable $callback): mixed;
    public function atomic(callable $callback): mixed;
    public function item(string $uuid): ?array;
    public function receipt(string $uuid): ?array;
    public function requested(array $event): void;
    public function finish(array $item, array $event): void;
}
