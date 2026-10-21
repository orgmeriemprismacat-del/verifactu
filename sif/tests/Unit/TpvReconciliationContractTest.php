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

    public function testPaymentIdpagMustMatchValidatedNotification(): void
    {
        foreach ([
            [15, 16], [null, 15], [15, null], ['015', '15'],
            ['18446744073709551614', '18446744073709551615'],
        ] as [$paymentIdpag, $notificationIdpag]) {
            $item = $this->reconcileWithAllocations(
                ['10.00'], $paymentIdpag, $notificationIdpag
            );
            Assert::same('CONFLICT', $item['result']);
            Assert::same('SIF_PAYMENT_IDPAG_MISMATCH', $item['difference_code']);
            Assert::same('PENDING', $item['resolution_status']);
        }
        Assert::same('MATCHED', $this->reconcileWithAllocations(
            ['10.00'], 15, '15'
        )['result']);
    }

    public function testNonRedsysPaymentCannotBecomeMatchedByOrderAmountAndIdpag(): void
    {
        foreach ([
            ['TRANSFERENCIA', 'INTRANET'], ['REDSYS', 'INTRANET'],
            ['TRANSFERENCIA', 'REDSYS'], ['', 'REDSYS'],
            ['REDSYS', ''], [null, 'REDSYS'], ['REDSYS', null],
        ] as [$method, $channel]) {
            $item = $this->reconcileWithAllocations(
                ['10.00'], 15, 15, $method, $channel
            );
            Assert::same('CONFLICT', $item['result']);
            Assert::same('SIF_PAYMENT_ORIGIN_NOT_REDSYS', $item['difference_code']);
            Assert::same('PENDING', $item['resolution_status']);
        }
        Assert::same('MATCHED', $this->reconcileWithAllocations(
            ['10.00'], 15, 15, 'REDSYS', 'REDSYS'
        )['result']);
    }

    private function reconcileWithAllocations(
        array $amounts,
        int|string|null $paymentIdpag = 15,
        int|string|null $notificationIdpag = 15,
        ?string $method = 'REDSYS',
        ?string $channel = 'REDSYS'
    ): array
    {
        $db = new class($amounts, $paymentIdpag, $notificationIdpag, $method, $channel) extends \PDO {
            public function __construct(
                private array $amounts,
                private int|string|null $paymentIdpag,
                private int|string|null $notificationIdpag,
                private ?string $method,
                private ?string $channel
            ) {}
            public function prepare(string $query, array $options = []): \PDOStatement|false
            {
                if (str_contains($query, 'FROM redsys_notifications')) {
                    $rows = [['SIGNATURE_VALID' => 1, 'STATUS' => 'VALIDATED',
                        'IMPORT' => '10.00', 'IDPAG' => $this->notificationIdpag]];
                } elseif (str_contains($query, 'FROM redsys_signed_callback_evidence')) {
                    $rows = [];
                } elseif (str_contains($query, 'FROM payment_transaction')) {
                    $rows = [['UUID_PAYMENT' => 'payment-025', 'TIPUS_MOVIMENT' => 'CHARGE',
                        'ESTAT' => 'CONFIRMED', 'IMPORT' => '10.00',
                        'IDPAG' => $this->paymentIdpag,
                        'METODE' => $this->method, 'SOURCE_CHANNEL' => $this->channel]];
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
        $row = ['ds_order' => 'TEST025', 'movement_type' => 'CHARGE', 'amount' => '1.00',
            'movement_date' => '2026-10-16'];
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

    public function testSignedTpvRowsRejectMalformedOrdersAndDates(): void
    {
        $base = ['ds_order' => '000123AB', 'movement_type' => 'charge', 'amount' => '23.4',
            'source_line' => 2, 'movement_date' => '2024-02-29'];
        $row = $this->invoke('normalizeRow', $base, 0);
        Assert::same('000123AB', $row['ds_order']);
        Assert::same('CHARGE', $row['movement_type']);
        Assert::same('23.40', $row['amount']);
        Assert::same('2024-02-29', $row['movement_date']);

        foreach (['', ' ', 'AB-123', 'AB 123', '<script>', str_repeat('A', 41),
            [], 1234, 1.5, null, true, 'É123'] as $bad) {
            $changed = $base;
            $changed['ds_order'] = $bad;
            Assert::throws(SifException::class,
                fn () => $this->invoke('normalizeRow', $changed, 0), 422);
        }
        foreach (['', '2026-02-29', '2026-13-01', '2026-10-32', '16/10/2026',
            '2026-10-16T12:00:00', '2026-10-16 ', [], false, null] as $bad) {
            $changed = $base;
            $changed['movement_date'] = $bad;
            Assert::throws(SifException::class,
                fn () => $this->invoke('normalizeRow', $changed, 0), 422);
        }
        $missingDate = $base;
        unset($missingDate['movement_date']);
        Assert::throws(SifException::class,
            fn () => $this->invoke('normalizeRow', $missingDate, 0), 422);
        foreach (['CHARGED', [], 1, null] as $bad) {
            $changed = $base;
            $changed['movement_type'] = $bad;
            Assert::throws(SifException::class,
                fn () => $this->invoke('normalizeRow', $changed, 0), 422);
        }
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

    public function testSourceLineSequenceRejectsForgedOrReorderedFileRecords(): void
    {
        $ok = static fn (int $line): array => ['source_line' => $line];
        Assert::same(null, $this->invoke('assertSourceLineSequence',
            [$ok(1), $ok(3), $ok(5001)]));
        foreach ([
            [$ok(2), $ok(2)], [$ok(4), $ok(3)], [$ok(5002)],
            [$ok(1), $ok(5002)], [['source_line' => '2']], [$ok(0)]
        ] as $bad) {
            Assert::throws(SifException::class, fn () =>
                $this->invoke('assertSourceLineSequence', $bad), 422);
        }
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

