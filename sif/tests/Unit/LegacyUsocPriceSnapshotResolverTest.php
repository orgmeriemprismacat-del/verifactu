<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\LegacyUsocPriceSnapshotResolver;
use Prisma\Sif\Tests\Support\Assert;

final class LegacyUsocPriceSnapshotResolverTest
{
    public function testResolvesDiscountedFundedCourseWithVerifiedContractTerms(): void
    {
        $db = new LegacyUsocPriceSpyPdo([[
            'BASE_AMOUNT' => '100.00',
        ]]);

        $result = (new LegacyUsocPriceSnapshotResolver())->resolve(
            $db,
            $this->context('10.00')
        );

        Assert::same(10, $result['price_id']);
        Assert::same('100.00', $result['base_amount']);
        Assert::same('10.00', $result['student_amount']);
        Assert::same('70.00', $result['entity_amount']);
        Assert::same('20.00', $result['discount_amount']);
        Assert::same('80.00', $result['contract_amount']);
        Assert::same('CONVENI-TEST-2026', $result['contract_ref']);
        Assert::same('ENTITY_SHARE', $result['financing_mode']);
        Assert::same(4, $result['discount_type']);
        Assert::same([10], $db->executedParams[0]);
        Assert::stringContainsString('p.IMPORT AS BASE_AMOUNT', $db->preparedSql[0]);
        Assert::same(false, str_contains($db->preparedSql[0], 'descomptes'));
    }

    public function testRejectsStudentAdvanceNotMatchingApprovedFundedTerms(): void
    {
        $db = new LegacyUsocPriceSpyPdo([[
            'BASE_AMOUNT' => '100.00',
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

    public function testRejectsMissingOrAmbiguousActiveCourseBasePrice(): void
    {
        foreach ([[], [
            ['BASE_AMOUNT' => '100.00', 'STUDENT_AMOUNT' => '10.00'],
            ['BASE_AMOUNT' => '100.00', 'STUDENT_AMOUNT' => '80.00'],
        ]] as $rows) {
            $db = new LegacyUsocPriceSpyPdo($rows);

            Assert::throws(
                SifException::class,
                fn () => (new LegacyUsocPriceSnapshotResolver())->resolve(
                    $db,
                    $this->context('10.00')
                ),
                409
            );
        }
    }

    public function testRefusesToInferEntityDebtWithoutApprovedTerms(): void
    {
        $db = new LegacyUsocPriceSpyPdo([[
            'BASE_AMOUNT' => '100.00',
        ]]);
        $context = $this->context('10.00');
        unset($context['usoc_approved_terms']);

        Assert::throws(SifException::class,
            fn () => (new LegacyUsocPriceSnapshotResolver())->resolve($db, $context), 409);
        Assert::same([], $db->preparedSql);
    }

    public function testRejectsForeignOrInconsistentContractTerms(): void
    {
        foreach ([
            ['source' => 'BROWSER'],
            ['price_id' => 999],
            ['discount_amount' => '0.00', 'contract_amount' => '100.00'],
            ['discount_amount' => '19.00'],
            ['contract_amount' => '90.00'],
            ['student_amount' => '11.00'],
        ] as $altered) {
            $db = new LegacyUsocPriceSpyPdo([[
                'BASE_AMOUNT' => '100.00',
                ]]);
            $context = $this->context('10.00');
            $context['usoc_approved_terms'] = array_replace($context['usoc_approved_terms'], $altered);
            Assert::throws(SifException::class,
                fn () => (new LegacyUsocPriceSnapshotResolver())->resolve($db, $context), 409);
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
            'usoc_approved_terms' => [
                'source' => 'WEB_USOC_CONTRACT',
                'contract_ref' => 'CONVENI-TEST-2026',
                'approval_ref' => 'APROVACIO-TEST-2026',
                'price_id' => 10,
                'base_amount' => '100.00',
                'entity_amount' => '70.00',
                'discount_amount' => '20.00',
                'contract_amount' => '80.00',
                'student_amount' => '10.00',
            ],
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

