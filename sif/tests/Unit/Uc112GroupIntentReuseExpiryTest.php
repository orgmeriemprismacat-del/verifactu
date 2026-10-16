<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysGroupPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;

/**
 * UC-112 specialised GRUP reuse: enforce exact UTC deadline and immutable PAY
 * terms through a narrow reflection-based unit boundary. This test is now
 * expected GREEN against the selective owner-derived UTC integration.
 * No real database, bank or end-to-end checkout is exercised.
 */
final class Uc112GroupIntentReuseExpiryTest
{
    public function testInvalidCalendarDateMustNotBeReused(): void
    {
        Assert::throws(SifException::class, fn () => $this->reuse('2099-02-31 10:00:00'), 409);
    }

    public function testUtcDeadlineMustNotDependOnHostTimezone(): void
    {
        $previous = date_default_timezone_get();
        try {
            date_default_timezone_set('Asia/Tokyo');
            $futureUtc = gmdate('Y-m-d H:i:s', time() + 3600);
            $result = $this->reuse($futureUtc);
            Assert::same(true, $result['idempotency_reused']);
        } finally {
            date_default_timezone_set($previous);
        }
    }

    public function testFutureExpiryReturnsFrozenTerms(): void
    {
        $previous = date_default_timezone_get();
        try {
            date_default_timezone_set('UTC');
            $result = $this->reuse('2099-12-31 23:59:59');
            Assert::same('existing-uc112-group', $result['uuid_intent']);
            Assert::same('2026UC112G1', $result['ds_order']);
            Assert::same(true, $result['idempotency_reused']);
            Assert::same(42, $result['idpag']);
            Assert::same('GRUP', $result['source_type']);
            Assert::same('IDPAG:42|PAID_BEFORE:0', $result['source_id']);
            Assert::same('12.30', $result['expected_amount']);
            Assert::same('EUR', $result['currency']);
            Assert::same('1', $result['terminal']);
        } finally {
            date_default_timezone_set($previous);
        }
    }

    public function testPastDeadlineCannotReopenPayment(): void
    {
        Assert::throws(SifException::class, fn () => $this->reuse('2000-01-01 00:00:00'), 409);
    }

    public function testNullHistoricalDeadlineRemainsAccepted(): void
    {
        Assert::same(true, $this->reuse(null)['idempotency_reused']);
    }

    public function testExplicitBlankOrWhitespaceExpiryNeverMeansLegacyNull(): void
    {
        foreach (['', ' ', '2099-12-31 23:59:59 ', ' 2099-12-31 23:59:59', '2099-12-31T23:59:59Z'] as $expiry) {
            Assert::throws(SifException::class, fn () => $this->reuse($expiry), 409);
        }
    }

    public function testMissingExpiryColumnCannotMasqueradeAsHistoricalNull(): void
    {
        Assert::throws(SifException::class,
            fn () => $this->reuse(null, 'PENDING', null, true),
            409
        );
    }

    public function testMalformedFrozenBankOrderNeverReopensGroup(): void
    {
        foreach (['', ' ', ' 2026UC112G1', '2026UC112G1 ', 'ABCD5678', '2026-112G1', '2026UC112G12345'] as $order) {
            Assert::throws(SifException::class,
                fn () => $this->reuse(null, 'PENDING', null, false, $order), 409);
        }
    }

    public function testReviewIntentCannotBeReused(): void
    {
        Assert::throws(SifException::class, fn () => $this->reuse('2099-12-31 23:59:59', 'REVIEW'), 409);
    }

    public function testSnapshotMismatchMustNotBeReused(): void
    {
        Assert::throws(
            SifException::class,
            fn () => $this->reuse('2099-12-31 23:59:59', 'PENDING', ['reference' => 'changed']),
            409
        );
    }

    private function reuse(?string $expiry, string $status = 'PENDING', ?array $snapshotOverride = null, bool $omitExpiry = false, ?string $overrideOrder = null): array
    {
        $source = 'IDPAG:42|PAID_BEFORE:0';
        $frozen = ['reference' => 'uc112-group'];
        $record = [
            'UUID_INTENT' => 'existing-uc112-group',
            'DS_ORDER' => $overrideOrder ?? '2026UC112G1',
            'STATUS' => $status,
            'IDPAG' => 42,
            'SOURCE_TYPE' => 'GRUP',
            'SOURCE_ID' => $source,
            'EXPECTED_AMOUNT' => '12.30',
            'CURRENCY' => 'EUR',
            'TERMINAL' => '1',
            'SNAPSHOT_JSON' => json_encode($frozen, JSON_THROW_ON_ERROR),
            'EXPIRES_AT' => $expiry,
        ];
        if ($omitExpiry) unset($record['EXPIRES_AT']);
        // Pure branch of the private method; dependencies are not invoked.
        $instance = (new \ReflectionClass(RedsysGroupPaymentIntentService::class))
            ->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(RedsysGroupPaymentIntentService::class, 'reuseIntent');
        return $method->invoke($instance, $record, 42, $source, '12.30', '1', $snapshotOverride ?? $frozen);
    }
}
