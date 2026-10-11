<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Tests\Support\Assert;

/**
 * Exercise PaymentRepository::claimVerifiedExternalReceipts with a PDO double.
 * The simulated savepoints test control flow, NOT InnoDB locking/concurrency.
 */
final class PaymentExternalReceiptClaimTransactionTest
{
    public function testRejectsClaimOutsideTransaction(): void
    {
        $db = new Uc002ReceiptClaimFakePdo();
        $db->active = false;

        Assert::throws(
            \RuntimeException::class,
            fn () => $this->repository()->claimVerifiedExternalReceipts(
                $db,
                ['provider_ref' => 'PSP-01'],
                'payment-A'
            )
        );
        Assert::same([], $db->claims);
        Assert::same([], $db->commands);
    }

    public function testMultipleIdentifiersPersistWithOnePayment(): void
    {
        $db = new Uc002ReceiptClaimFakePdo();
        $this->repository()->claimVerifiedExternalReceipts($db, [
            'ds_order' => '123456789012',
            'provider_ref' => 'PSP-123',
            'reference' => 'BANK-123',
        ], 'payment-A');

        Assert::same([
            'DS_ORDER|123456789012' => 'payment-A',
            'PROVIDER_REF|PSP-123' => 'payment-A',
            'BANK_REFERENCE|BANK-123' => 'payment-A',
        ], $db->claims);
        $name = substr($db->commands[0], strlen('SAVEPOINT '));
        Assert::same(true, str_starts_with($name, 'sif_verified_receipt_claims_'));
        Assert::same(['SAVEPOINT ' . $name, 'RELEASE SAVEPOINT ' . $name], $db->commands);
    }

    public function testHistoricalBankAliasDoesNotCreateSecondClaim(): void
    {
        $db = new Uc002ReceiptClaimFakePdo();
        $db->claims = ['BANK_REF|LEGACY-123' => 'payment-A'];

        $this->repository()->claimVerifiedExternalReceipts(
            $db,
            ['reference' => 'LEGACY-123'],
            'payment-A'
        );

        Assert::same(['BANK_REF|LEGACY-123' => 'payment-A'], $db->claims);
        Assert::same(0, $db->insertions);
    }

    public function testConflictAfterFirstIdentifierRollsBackEntireAliasSet(): void
    {
        $db = new Uc002ReceiptClaimFakePdo();
        $db->claims = ['PROVIDER_REF|PSP-CONFLICT' => 'payment-B'];

        Assert::throws(
            SifException::class,
            fn () => $this->repository()->claimVerifiedExternalReceipts($db, [
                'ds_order' => '123456789012',
                'provider_ref' => 'PSP-CONFLICT',
            ], 'payment-A'),
            409
        );

        Assert::same(['PROVIDER_REF|PSP-CONFLICT' => 'payment-B'], $db->claims);
        Assert::same(1, $db->insertions);
        $name = substr($db->commands[0], strlen('SAVEPOINT '));
        Assert::same(['SAVEPOINT ' . $name, 'ROLLBACK TO SAVEPOINT ' . $name,
            'RELEASE SAVEPOINT ' . $name], $db->commands);
    }

    private function repository(): PaymentRepository
    {
        return new PaymentRepository(
            new UuidGenerator(),
            new PaymentStatusCalculator()
        );
    }
}

/** Simulates only the SQL commands used by verified external receipt claims. */
final class Uc002ReceiptClaimFakePdo extends \PDO
{
    public bool $active = true;
    public array $claims = [];
    public array $commands = [];
    public int $insertions = 0;
    private array $savepoints = [];

    public function __construct()
    {
    }

    public function inTransaction(): bool
    {
        return $this->active;
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new Uc002ReceiptClaimFakeStatement($this, $query);
    }

    public function exec(string $statement): int|false
    {
        $this->commands[] = $statement;
        if (str_starts_with($statement, 'ROLLBACK TO SAVEPOINT ')) {
            $name = substr($statement, strlen('ROLLBACK TO SAVEPOINT '));
            $this->claims = $this->savepoints[$name];
        } elseif (str_starts_with($statement, 'RELEASE SAVEPOINT ')) {
            $name = substr($statement, strlen('RELEASE SAVEPOINT '));
            unset($this->savepoints[$name]);
        } elseif (str_starts_with($statement, 'SAVEPOINT ')) {
            $name = substr($statement, strlen('SAVEPOINT '));
            $this->savepoints[$name] = $this->claims;
        } else {
            throw new \RuntimeException('Unexpected fake PDO statement');
        }
        return 0;
    }
}

final class Uc002ReceiptClaimFakeStatement extends \PDOStatement
{
    private array $result = [];

    public function __construct(
        private Uc002ReceiptClaimFakePdo $db,
        private string $sql
    ) {
    }

    public function execute(?array $params = null): bool
    {
        $params ??= [];
        if (str_contains($this->sql, 'SELECT UUID_PAYMENT')) {
            $this->result = [];
            foreach ($params as $key) {
                if (isset($this->db->claims[$key])) {
                    $this->result[] = $this->db->claims[$key];
                }
            }
            return true;
        }
        if (str_contains($this->sql, 'INSERT INTO payment_external_receipt_claim')) {
            [$key, $type, $value, $payment] = $params;
            if (isset($this->db->claims[$key])) {
                throw new \RuntimeException('Unexpected duplicate insert');
            }
            $this->db->claims[$key] = $payment;
            ++$this->db->insertions;
            return true;
        }
        throw new \RuntimeException('Unexpected fake prepared statement');
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->result;
    }
}

