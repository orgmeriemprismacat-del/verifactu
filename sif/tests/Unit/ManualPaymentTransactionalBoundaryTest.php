<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Service\ManualPaymentPayloadBuilder;
use Prisma\Sif\Service\ManualPaymentService;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Tests\Support\Assert;

final class ManualPaymentTransactionalBoundaryTest
{
    private function service(): ManualPaymentService
    {
        return new ManualPaymentService(
            new ManualPaymentInvoiceRepository(),
            (new \ReflectionClass(ManualPaymentPayloadBuilder::class))->newInstanceWithoutConstructor(),
            (new \ReflectionClass(PaymentService::class))->newInstanceWithoutConstructor()
        );
    }

    public function testRequiresActiveTransactionBeforeAnySql(): void
    {
        $db = new ManualTxnFakePdo();
        $db->active = false;
        $service = (new \ReflectionClass(ManualPaymentService::class))->newInstanceWithoutConstructor();
        Assert::throws(\LogicException::class, fn () => $service->registerByUuidInTransaction($db, 'invoice-1', []));
        Assert::throws(\LogicException::class, fn () => $service->registerByNumVisibleInTransaction($db, '2026/1', []));
        Assert::same([], $db->queries);
    }

    public function testBlankSelectorsFailBeforeAnySql(): void
    {
        $db = new ManualTxnFakePdo();
        $service = (new \ReflectionClass(ManualPaymentService::class))->newInstanceWithoutConstructor();
        Assert::throws(SifException::class, fn () => $service->registerByUuidInTransaction($db, ' ', []), 422);
        Assert::throws(SifException::class, fn () => $service->registerByNumVisibleInTransaction($db, ' ', []), 422);
        Assert::same([], $db->queries);
    }

    public function testUuidLookupUsesInvoiceRowLock(): void
    {
        $db = new ManualTxnFakePdo();
        Assert::throws(SifException::class, fn () => $this->service()->registerByUuidInTransaction($db, 'invoice-1', []), 422);
        Assert::same(1, count($db->queries));
        Assert::same(true, str_contains($db->queries[0], 'WHERE UUID_FACTURA = ? FOR UPDATE'));
    }

    public function testVisibleInvoiceLookupUsesRowLock(): void
    {
        $db = new ManualTxnFakePdo();
        Assert::throws(SifException::class, fn () => $this->service()->registerByNumVisibleInTransaction($db, '2026/1', []), 422);
        Assert::same(1, count($db->queries));
        Assert::same(true, str_contains($db->queries[0], 'WHERE NUM_VISIBLE = ? FOR UPDATE'));
    }
}

final class ManualTxnFakePdo extends \PDO
{
    public bool $active = true;
    public array $queries = [];
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->queries[] = $query;
        return new ManualTxnFakeStatement();
    }
}

final class ManualTxnFakeStatement extends \PDOStatement
{
    public function __construct() {}
    public function execute(?array $params = null): bool { return true; }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return false; }
}
