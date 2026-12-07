<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use Prisma\Sif\Service\GroupSchoolDebtReadService;
use Prisma\Sif\Service\GroupSchoolTakeoverLockedSnapshotReader;
use Prisma\Sif\Tests\Support\Assert;
use ReflectionClass;

final class GroupSchoolDebtReadServiceBoundaryTest
{
    public function testRejectsNestedTransactionBeforeAnyDatabaseRead(): void
    {
        $db = new SchoolDebtNestedTransactionFakePdo();
        Assert::throws(\LogicException::class, static fn (): array =>
            (new GroupSchoolDebtReadService())->inspect(
                $db, '11111111-1111-4111-8111-111111111111', 940
            )
        );
        Assert::same(0, $db->beginCount);
        Assert::same(0, $db->rollbackCount);
        Assert::same(0, $db->queryCount);
    }

    public function testReadServiceCanUseCanonicalReaderWithoutAtomicRevocation(): void
    {
        $reader = new ReflectionClass(GroupSchoolTakeoverLockedSnapshotReader::class);
        $method = $reader->getMethod('read');
        Assert::same(3, $method->getNumberOfRequiredParameters());
        $parameters = $method->getParameters();
        Assert::same(4, count($parameters));
        Assert::same('allowAtomicRevocation', $parameters[3]->getName());
        Assert::same('bool', (string) $parameters[3]->getType());
        Assert::same(false, $parameters[3]->getDefaultValue());
        $service = new ReflectionClass(GroupSchoolDebtReadService::class);
        Assert::same(['inspect'], array_map(
            static fn (\ReflectionMethod $m): string => $m->getName(),
            $service->getMethods(\ReflectionMethod::IS_PUBLIC)
        ));
    }

    public function testReadServiceHasNoMutationOrPaymentMethods(): void
    {
        $service = new ReflectionClass(GroupSchoolDebtReadService::class);
        foreach (['commit', 'issue', 'registerPayment', 'createPaymentLink'] as $method) {
            Assert::same(false, $service->hasMethod($method));
        }
    }
}

final class SchoolDebtNestedTransactionFakePdo extends PDO
{
    public int $beginCount = 0;
    public int $rollbackCount = 0;
    public int $queryCount = 0;

    public function __construct() {}
    public function inTransaction(): bool { return true; }
    public function beginTransaction(): bool { ++$this->beginCount; return true; }
    public function rollBack(): bool { ++$this->rollbackCount; return true; }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
    {
        ++$this->queryCount;
        throw new \LogicException('Unexpected database query');
    }
}
