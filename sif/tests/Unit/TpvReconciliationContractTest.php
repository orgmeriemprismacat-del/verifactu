<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\TpvReconciliationService;
use Prisma\Sif\Tests\Support\Assert;

final class TpvReconciliationContractTest
{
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
