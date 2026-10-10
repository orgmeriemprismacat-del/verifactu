<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Tests\Support\Assert;

/**
 * Tests actual PaymentRepository SQL routing using a deterministic PDO fake.
 * No MySQL is opened. These tests do NOT validate DB constraints or locking.
 */
final class Uc002LegacyReceiptClaimNoDbTest
{
    public function testHistoricalBankRefReturnsClaimedPaymentWithoutInsert(): void
    {
        $db = new Uc002ReceiptFakePdo();
        $db->claimRows = [[
            'ID' => 7,
            'UUID_PAYMENT' => 'payment-original',
        ]];

        $result = $this->repository()->findByExternalReceipt(
            $db,
            ['reference' => 'LEGACY-BANK-001'],
            true
        );

        Assert::same('payment-original', $result['UUID_PAYMENT']);
        Assert::same(1, count($db->executed));
        Assert::same(
            ['BANK_REFERENCE|LEGACY-BANK-001', 'BANK_REF|LEGACY-BANK-001'],
            $db->executed[0]['params']
        );
        Assert::same(true, str_contains($db->executed[0]['sql'], 'FOR UPDATE'));
        Assert::same(0, $db->writeCount());
    }

    public function testLegacyUnclaimedPaymentIsAttributedOnceWithCanonicalKey(): void
    {
        $db = new Uc002ReceiptFakePdo();
        $db->fallbackRows = [[
            'ID' => 7,
            'UUID_PAYMENT' => 'payment-unclaimed',
        ]];

        $result = $this->repository()->findByExternalReceipt(
            $db,
            ['reference' => 'UNCLAIMED-BANK-001'],
            true
        );

        Assert::same('payment-unclaimed', $result['UUID_PAYMENT']);
        Assert::same(3, count($db->executed));
        Assert::same(1, $db->writeCount());
        Assert::same(
            [
                'BANK_REFERENCE|UNCLAIMED-BANK-001',
                'BANK_REFERENCE',
                'UNCLAIMED-BANK-001',
                'payment-unclaimed',
            ],
            $db->executed[2]['params']
        );
    }

    public function testConflictingClaimAliasesAreRejectedBeforeAnyInsert(): void
    {
        $db = new Uc002ReceiptFakePdo();
        $db->claimRows = [
            ['ID' => 7, 'UUID_PAYMENT' => 'payment-one'],
            ['ID' => 8, 'UUID_PAYMENT' => 'payment-two'],
        ];

        Assert::throws(
            SifException::class,
            fn () => $this->repository()->findByExternalReceipt(
                $db,
                ['reference' => 'DUPLICATED-BANK-001'],
                true
            ),
            409
        );
        Assert::same(0, $db->writeCount());
    }

    private function repository(): PaymentRepository
    {
        return new PaymentRepository(
            new UuidGenerator(),
            new PaymentStatusCalculator()
        );
    }
}

/**
 * A PDO subclass avoids a real connection; only the methods used by
 * PaymentRepository::findByExternalReceipt are implemented.
 */
final class Uc002ReceiptFakePdo extends PDO
{
    public array $claimRows = [];
    public array $fallbackRows = [];
    public array $executed = [];

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new Uc002ReceiptFakeStatement($this, $query);
    }

    public function writeCount(): int
    {
        return count(array_filter(
            $this->executed,
            static fn (array $query): bool => preg_match('/^\s*(INSERT|UPDATE|DELETE)\b/i', $query['sql']) === 1
        ));
    }
}

final class Uc002ReceiptFakeStatement extends PDOStatement
{
    public function __construct(
        private Uc002ReceiptFakePdo $db,
        private string $sql
    ) {
    }

    public function execute(?array $params = null): bool
    {
        $this->db->executed[] = [
            'sql' => $this->sql,
            'params' => $params ?? [],
        ];
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->sql, 'INNER JOIN payment_transaction')) {
            return $this->db->claimRows;
        }
        if (str_contains($this->sql, 'FROM payment_transaction')) {
            return $this->db->fallbackRows;
        }
        return [];
    }
}
