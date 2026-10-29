<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Tests\Support\Assert;

/**
 * Runs the entire public PaymentRepository lookup method against a read-only
 * PDO test double. This is NOT a substitute for MySQL/concurrency tests.
 */
final class PaymentExternalReceiptLookupTest
{
    public function testCreditCompensationProvenanceIsNotAnExternalReceipt(): void
    {
        $db = new Uc002ReceiptLookupFakePdo();
        Assert::same(null, $this->repository()->findByExternalReceipt($db, [
            'movement_type' => 'COMPENSATION', 'method' => 'COMPENSACIO',
            'provider_ref' => 'credit-with-many-orders',
        ], true));
        Assert::same([], $db->queries);
    }

    public function testHistoricalBankAliasReturnsExistingPaymentWithoutWriting(): void
    {
        $db = new Uc002ReceiptLookupFakePdo();
        $db->claimedRows = [[
            'ID' => 12,
            'UUID_PAYMENT' => 'payment-old',
            'REFERENCIA_BANCARIA' => 'LEGACY-2026-01',
        ]];

        $row = $this->repository()->findByExternalReceipt(
            $db,
            ['reference' => 'LEGACY-2026-01'],
            true
        );
        Assert::same('payment-old', $row['UUID_PAYMENT']);
        Assert::same(2, count($db->queries));
        Assert::same(
            ['BANK_REFERENCE|LEGACY-2026-01', 'BANK_REF|LEGACY-2026-01'],
            $db->queries[0]['params']
        );
        Assert::same(true, str_contains($db->queries[0]['sql'], 'FOR UPDATE'));
        Assert::same(0, $db->mutationCount());
    }

    public function testProviderReferenceFallbackUsesActualProviderColumn(): void
    {
        $db = new Uc002ReceiptLookupFakePdo();
        $db->fallbackRows = [[
            'ID' => 12,
            'UUID_PAYMENT' => 'payment-provider',
            'PROVIDER_REF' => 'PSP-2026-01',
        ]];

        $row = $this->repository()->findByExternalReceipt(
            $db,
            ['provider_ref' => 'PSP-2026-01'],
            true
        );
        Assert::same('payment-provider', $row['UUID_PAYMENT']);
        Assert::same(2, count($db->queries));
        Assert::same(['PROVIDER_REF|PSP-2026-01'], $db->queries[0]['params']);
        Assert::same(['PSP-2026-01'], $db->queries[1]['params']);
        Assert::same(true, str_contains($db->queries[1]['sql'], 'WHERE PROVIDER_REF = ?'));
        Assert::same(0, $db->mutationCount());
    }

    public function testDifferentPaymentsClaimingBankAliasesAreRejected(): void
    {
        $db = new Uc002ReceiptLookupFakePdo();
        $db->claimedRows = [
            ['ID' => 12, 'UUID_PAYMENT' => 'payment-one'],
            ['ID' => 13, 'UUID_PAYMENT' => 'payment-two'],
        ];

        Assert::throws(
            SifException::class,
            fn () => $this->repository()->findByExternalReceipt(
                $db,
                ['reference' => 'CONFLICT-01'],
                true
            ),
            409
        );
        Assert::same(1, count($db->queries));
        Assert::same(0, $db->mutationCount());
    }

    public function testContradictoryProviderMetadataIsRejectedWithoutWrite(): void
    {
        $db = new Uc002ReceiptLookupFakePdo();
        $db->claimedRows = [[
            'ID' => 12,
            'UUID_PAYMENT' => 'payment-one',
            'PROVIDER_REF' => 'PSP-OTHER',
        ]];

        Assert::throws(
            SifException::class,
            fn () => $this->repository()->findByExternalReceipt(
                $db,
                ['provider_ref' => 'PSP-RETRY'],
                true
            ),
            409
        );
        Assert::same(0, $db->mutationCount());
    }

    public function testClaimCannotHideAnotherPaymentWithSameStoredReference(): void
    {
        $db = new Uc002ReceiptLookupFakePdo();
        $db->claimedRows = [['UUID_PAYMENT' => 'payment-one', 'PROVIDER_REF' => 'PSP-01']];
        $db->fallbackRows = [['UUID_PAYMENT' => 'payment-two', 'PROVIDER_REF' => 'PSP-01']];
        Assert::throws(SifException::class,
            fn () => $this->repository()->findByExternalReceipt($db, ['provider_ref' => 'PSP-01'], true), 409);
        Assert::same(0, $db->mutationCount());
    }

    public function testClaimCannotHideDuplicateHistoricalReferences(): void
    {
        $db = new Uc002ReceiptLookupFakePdo();
        $db->claimedRows = [['UUID_PAYMENT' => 'payment-one']];
        $db->fallbackRows = [['UUID_PAYMENT' => 'payment-one'], ['UUID_PAYMENT' => 'payment-two']];
        Assert::throws(SifException::class,
            fn () => $this->repository()->findByExternalReceipt($db, ['reference' => 'BANK-01'], true), 409);
        Assert::same(0, $db->mutationCount());
    }

    private function repository(): PaymentRepository
    {
        return new PaymentRepository(
            new UuidGenerator(),
            new PaymentStatusCalculator()
        );
    }
}

final class Uc002ReceiptLookupFakePdo extends \PDO
{
    public array $claimedRows = [];
    public array $fallbackRows = [];
    public array $queries = [];

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new Uc002ReceiptLookupFakeStatement($this, $query);
    }

    public function mutationCount(): int
    {
        return count(array_filter(
            $this->queries,
            static fn (array $query): bool =>
                preg_match('/^\s*(INSERT|UPDATE|DELETE)\b/i', $query['sql']) === 1
        ));
    }
}

final class Uc002ReceiptLookupFakeStatement extends \PDOStatement
{
    public function __construct(
        private Uc002ReceiptLookupFakePdo $db,
        private string $sql
    ) {
    }

    public function execute(?array $params = null): bool
    {
        $this->db->queries[] = [
            'sql' => $this->sql,
            'params' => $params ?? [],
        ];
        return true;
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->sql, 'INNER JOIN payment_transaction')) {
            return $this->db->claimedRows;
        }
        if (str_contains($this->sql, 'FROM payment_transaction')) {
            return $this->db->fallbackRows;
        }
        return [];
    }
}

