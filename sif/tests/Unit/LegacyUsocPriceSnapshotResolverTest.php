<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\LegacyUsocPriceSnapshotResolver;
use Prisma\Sif\Tests\Support\Assert;

final class LegacyUsocPriceSnapshotResolverTest
{
    public function testResolvesStudentAndEntityAmountsFromActiveLegacyPriceTables(): void
    {
        $db = new LegacyUsocPriceSpyPdo([[
            'BASE_AMOUNT' => '100.00',
            'STUDENT_AMOUNT' => '75.00',
        ]]);

        $result = (new LegacyUsocPriceSnapshotResolver())->resolve(
            $db,
            $this->context('75.00')
        );

        Assert::same(10, $result['price_id']);
        Assert::same('100.00', $result['base_amount']);
        Assert::same('75.00', $result['student_amount']);
        Assert::same('25.00', $result['entity_amount']);
        Assert::same('0.00', $result['discount_amount']);
        Assert::same('ENTITY_SHARE', $result['financing_mode']);
        Assert::same(4, $result['discount_type']);
        Assert::same([10], $db->executedParams[0]);
        Assert::stringContainsString('d.TIPUS = 4', $db->preparedSql[0]);
    }

    public function testRejectsLegacyPayableAmountThatDiffersFromActiveUsocPrice(): void
    {
        $db = new LegacyUsocPriceSpyPdo([[
            'BASE_AMOUNT' => '100.00',
            'STUDENT_AMOUNT' => '75.00',
        ]]);

        Assert::throws(
            SifException::class,
            fn () => (new LegacyUsocPriceSnapshotResolver())->resolve(
                $db,
                $this->context('70.00')
            ),
            409
        );
    }

    public function testRejectsMissingOrAmbiguousActiveUsocPrice(): void
    {
        foreach ([[], [
            ['BASE_AMOUNT' => '100.00', 'STUDENT_AMOUNT' => '75.00'],
            ['BASE_AMOUNT' => '100.00', 'STUDENT_AMOUNT' => '80.00'],
        ]] as $rows) {
            $db = new LegacyUsocPriceSpyPdo($rows);

            Assert::throws(
                SifException::class,
                fn () => (new LegacyUsocPriceSnapshotResolver())->resolve(
                    $db,
                    $this->context('75.00')
                ),
                409
            );
        }
    }

    private function context(string $payable): array
    {
        return [
            'inscription' => [
                'ID' => 880,
                'IDPAG' => 980,
                'TIPUS_DESC' => 4,
                'VALID_DESC' => 1,
                'A_PAGAR' => $payable,
            ],
            'usoc_checkout_model' => 'ENTITY_FINANCING',
            'course' => [
                'ID_PREU' => 10,
            ],
        ];
    }
}

final class LegacyUsocPriceSpyPdo extends \PDO
{
    public array $preparedSql = [];
    public array $executedParams = [];

    public function __construct(private array $rows)
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->preparedSql[] = $query;

        return new LegacyUsocPriceSpyStatement($this);
    }

    public function rows(): array
    {
        return $this->rows;
    }

    public function recordParams(?array $params): void
    {
        $this->executedParams[] = $params ?? [];
    }
}

final class LegacyUsocPriceSpyStatement extends \PDOStatement
{
    public function __construct(private LegacyUsocPriceSpyPdo $db)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->db->recordParams($params);

        return true;
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->db->rows();
    }
}

