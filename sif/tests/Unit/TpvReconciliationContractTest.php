<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\TpvReconciliationService;
use Prisma\Sif\Tests\Support\Assert;

final class TpvReconciliationContractTest
{
    public function testAllocationCoverageCannotProduceFalseMatched(): void
    {
        foreach ([['9.99'], ['10.01'], ['0.00'], ['-10.00'], ['bad']] as $amounts) {
            $item = $this->reconcileWithAllocations($amounts);
            Assert::same('CONFLICT', $item['result']);
            Assert::same('SIF_ALLOCATION_AMOUNT_MISMATCH', $item['difference_code']);
            Assert::same('PENDING', $item['resolution_status']);
        }
        foreach ([['10.00'], ['3.33', '6.67']] as $amounts) {
            $item = $this->reconcileWithAllocations($amounts);
            Assert::same('MATCHED', $item['result']);
            Assert::same('RESOLVED', $item['resolution_status']);
        }
    }

    private function reconcileWithAllocations(array $amounts): array
    {
        $db = new class($amounts) extends \PDO {
            public function __construct(private array $amounts) {}
            public function prepare(string $query, array $options = []): \PDOStatement|false
            {
                if (str_contains($query, 'FROM redsys_notifications')) {
                    $rows = [['SIGNATURE_VALID' => 1, 'STATUS' => 'VALIDATED', 'IMPORT' => '10.00']];
                } elseif (str_contains($query, 'FROM redsys_signed_callback_evidence')) {
                    $rows = [];
                } elseif (str_contains($query, 'FROM payment_transaction')) {
                    $rows = [['UUID_PAYMENT' => 'payment-025', 'TIPUS_MOVIMENT' => 'CHARGE',
                        'ESTAT' => 'CONFIRMED', 'IMPORT' => '10.00']];
                } elseif (str_contains($query, 'FROM payment_allocation')) {
                    $rows = array_map(static fn ($amount) => [
                        'UUID_FACTURA' => 'invoice-025', 'NUM_VISIBLE' => 'TEST/025',
                        'IMPORT_ASSIGNAT' => $amount, 'TIPUS_ASSIGNACIO' => 'PAYMENT',
                        'EMESA_ABANS_COBRAMENT' => 0, 'ESTAT_COBRAMENT' => 'PAID',
                    ], $this->amounts);
                } else {
                    throw new \RuntimeException('Unexpected SQL in UC025 read fixture: ' . $query);
                }
                return new class($rows) extends \PDOStatement {
                    public function __construct(private array $rows) {}
                    public function execute(?array $params = null): bool { return true; }
                    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $orientation = \PDO::FETCH_ORI_NEXT, int $offset = 0): mixed
                    { return $this->rows[0] ?? false; }
                    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
                    { return $this->rows; }
                };
            }
        };
        $service = new TpvReconciliationService(
            new \Prisma\Sif\Database\TransactionRunner($db),
            new \Prisma\Sif\Repository\TpvReconciliationRepository(new \Prisma\Sif\Domain\UuidGenerator())
        );
        return (new \ReflectionMethod($service, 'reconcileRow'))->invoke($service, $db, [
            'source_line' => 1, 'ds_order' => 'TEST025', 'movement_type' => 'CHARGE',
            'amount' => '10.00', 'movement_date' => '',
        ]);
    }

    public function testSourceLineCannotBeSilentlyTruncated(): void
    {
        $row = ['ds_order' => 'TEST025', 'movement_type' => 'CHARGE', 'amount' => '1.00'];
        foreach ([1.5, '1.5', true, [], '1e2', '1foo', 0, -1] as $bad) {
            Assert::throws(SifException::class,
                fn () => $this->invoke('normalizeRow', $row + ['source_line' => $bad], 0), 422);
        }
        Assert::same(1, $this->invoke('normalizeRow', $row, 0)['source_line']);
        Assert::same(8, $this->invoke('normalizeRow', $row + ['source_line' => '8'], 0)['source_line']);
    }

    private function invoke(string $method, mixed ...$args): mixed
    {
        $service = (new \ReflectionClass(TpvReconciliationService::class))
            ->newInstanceWithoutConstructor();
        return (new \ReflectionMethod(TpvReconciliationService::class, $method))
            ->invoke($service, ...$args);
    }

    public function testNormalizesExactCentsWithoutFloatRounding(): void
    {
        Assert::same('0.29', $this->invoke('money', '0.29'));
        Assert::same('23.40', $this->invoke('money', '23.4'));
        Assert::same('23.40', $this->invoke('money', 23.4));
        Assert::same('9999999999.99', $this->invoke('money', '9999999999.99'));

        foreach (['1.001', '1e2', '-0.01', '0', '0.00', '10000000000.00'] as $bad) {
            Assert::throws(
                SifException::class,
                fn () => $this->invoke('money', $bad),
                422
            );
        }
    }

    public function testComparesExactCentsAndRejectsMalformedStoredMoney(): void
    {
        Assert::same(true, $this->invoke('sameMoney', '19.9', '19.90'));
        Assert::same(false, $this->invoke('sameMoney', '19.90', '19.91'));
        Assert::same(false, $this->invoke('sameMoney', '9999999999.98', '9999999999.99'));
        Assert::throws(
            SifException::class,
            fn () => $this->invoke('sameMoney', '19.901', '19.90'),
            409
        );
    }

    public function testReusedRunMustMatchPersistedRowFields(): void
    {
        $row = $this->invoke('normalizeRow', [
            'ds_order' => '1234TPV025',
            'movement_type' => 'charge',
            'amount' => '23.4',
            'source_line' => 8,
            'movement_date' => '2026-10-16',
        ], 0);
        $stored = [
            'SOURCE_REFERENCE' => '1234TPV025',
            'difference' => [
                'source_line' => 8,
                'movement_type' => 'CHARGE',
                'amount' => '23.40',
                'movement_date' => '2026-10-16',
            ],
        ];

        Assert::same(null, $this->invoke('assertReplayMatches', [$row], [$stored]));
        Assert::throws(
            SifException::class,
            fn () => $this->invoke('assertReplayMatches', [$row], []),
            409
        );

        foreach ([
            ['source_line', 9],
            ['movement_type', 'REFUND'],
            ['amount', '23.41'],
            ['movement_date', '2026-10-17'],
        ] as [$field, $changed]) {
            $tampered = $stored;
            $tampered['difference'][$field] = $changed;
            Assert::throws(
                SifException::class,
                fn () => $this->invoke('assertReplayMatches', [$row], [$tampered]),
                409
            );
        }

        $tampered = $stored;
        $tampered['SOURCE_REFERENCE'] = 'OTHER-ORDER';
        Assert::throws(
            SifException::class,
            fn () => $this->invoke('assertReplayMatches', [$row], [$tampered]),
            409
        );
        unset($stored['difference']);
        Assert::throws(
            SifException::class,
            fn () => $this->invoke('assertReplayMatches', [$row], [$stored]),
            409
        );
    }

    public function testInvalidBatchFailsBeforeOpeningTransaction(): void
    {
        $input = [str_repeat('a', 64), 'uc025-invalid-row', 'operator', 'corr'];
        Assert::throws(
            SifException::class,
            fn () => $this->invoke('reconcile', ...[...$input, ['invalid' => []]]),
            422
        );
        Assert::throws(
            SifException::class,
            fn () => $this->invoke('reconcile', ...[...$input, ['bad-row']]),
            422
        );
    }
}

