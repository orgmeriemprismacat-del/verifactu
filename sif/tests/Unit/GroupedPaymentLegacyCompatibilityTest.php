<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3)
    . '/codi-drive/web-actual/inc/GroupedPaymentLegacyCompatibility.php';

final class GroupedPaymentLegacyCompatibilityTest
{
    public function testCompatibilityIsDisabledByDefault(): void
    {
        $this->withEnvironment(null, null, null, function (): void {
            Assert::same(false, \GroupedPaymentLegacyCompatibility::isAllowed(
                new \DateTimeImmutable('2026-10-08 12:00:00', new \DateTimeZone('Europe/Madrid'))
            ));
            Assert::same(false, \GroupedPaymentLegacyCompatibility::isTokenAllowed(
                'legacy-token',
                new \DateTimeImmutable('2026-10-08 12:00:00', new \DateTimeZone('Europe/Madrid'))
            ));
        });
    }

    public function testCompatibilityRequiresExplicitValidExpiry(): void
    {
        $hash = hash('sha256', 'legacy-token');

        $this->withEnvironment('1', null, $hash, function (): void {
            Assert::same(false, \GroupedPaymentLegacyCompatibility::isAllowed(
                new \DateTimeImmutable('2026-10-08 12:00:00', new \DateTimeZone('Europe/Madrid'))
            ));
        });

        $this->withEnvironment('1', '2026-99-99', $hash, function (): void {
            Assert::same(false, \GroupedPaymentLegacyCompatibility::isAllowed(
                new \DateTimeImmutable('2026-10-08 12:00:00', new \DateTimeZone('Europe/Madrid'))
            ));
        });
    }

    public function testExactAllowlistedTokenIsAcceptedOnlyThroughExpiryDate(): void
    {
        $token = 'QWxsb3dsaXN0ZWQvK2xlZ2FjeT0=';
        $hash = hash('sha256', $token);

        $this->withEnvironment('true', '2026-10-10', $hash, function () use ($token): void {
            $onCutoff = new \DateTimeImmutable(
                '2026-10-10 23:59:59',
                new \DateTimeZone('Europe/Madrid')
            );
            Assert::same(true, \GroupedPaymentLegacyCompatibility::isAllowed($onCutoff));
            Assert::same(true, \GroupedPaymentLegacyCompatibility::isTokenAllowed(
                $token,
                $onCutoff
            ));
            Assert::same(false, \GroupedPaymentLegacyCompatibility::isTokenAllowed(
                $token . 'A',
                $onCutoff
            ));
            Assert::same(false, \GroupedPaymentLegacyCompatibility::isTokenAllowed(
                $token,
                new \DateTimeImmutable(
                    '2026-10-11 00:00:00',
                    new \DateTimeZone('Europe/Madrid')
                )
            ));
        });
    }

    public function testAllowlistCanContainMultipleHashesAndIgnoresMalformedEntries(): void
    {
        $first = 'legacy-one';
        $second = 'legacy-two';
        $allowlist = 'not-a-hash;'
            . hash('sha256', $first)
            . ', '
            . strtoupper(hash('sha256', $second));

        $this->withEnvironment('1', '2026-10-31', $allowlist, function () use ($second): void {
            Assert::same(true, \GroupedPaymentLegacyCompatibility::isTokenAllowed(
                $second,
                new \DateTimeImmutable(
                    '2026-10-08 12:00:00',
                    new \DateTimeZone('Europe/Madrid')
                )
            ));
        });
    }

    public function testCompatibilityFailsClosedWithoutExactTokenAllowlist(): void
    {
        $this->withEnvironment('1', '2026-10-31', null, function (): void {
            Assert::same(false, \GroupedPaymentLegacyCompatibility::isTokenAllowed(
                'legacy-token',
                new \DateTimeImmutable(
                    '2026-10-08 12:00:00',
                    new \DateTimeZone('Europe/Madrid')
                )
            ));
        });
    }

    private function withEnvironment(
        ?string $enabled,
        ?string $until,
        ?string $allowlist,
        callable $callback
    ): void {
        $previousEnabled = getenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT');
        $previousUntil = getenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL');
        $previousAllowlist = getenv('GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST');

        try {
            $enabled === null
                ? putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT')
                : putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT=' . $enabled);
            $until === null
                ? putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL')
                : putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL=' . $until);
            $allowlist === null
                ? putenv('GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST')
                : putenv('GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST=' . $allowlist);

            $callback();
        } finally {
            $previousEnabled === false
                ? putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT')
                : putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT=' . $previousEnabled);
            $previousUntil === false
                ? putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL')
                : putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL=' . $previousUntil);
            $previousAllowlist === false
                ? putenv('GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST')
                : putenv('GROUPED_PAYMENT_LEGACY_TOKEN_SHA256_ALLOWLIST=' . $previousAllowlist);
        }
    }
}
