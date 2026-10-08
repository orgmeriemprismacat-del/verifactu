<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3)
    . '/codi-drive/web-actual/inc/GroupedPaymentLegacyCompatibility.php';

final class GroupedPaymentLegacyCompatibilityTest
{
    public function testCompatibilityIsDisabledByDefault(): void
    {
        $this->withEnvironment(null, null, function (): void {
            Assert::same(false, \GroupedPaymentLegacyCompatibility::isAllowed(
                new \DateTimeImmutable('2026-10-08 12:00:00', new \DateTimeZone('Europe/Madrid'))
            ));
        });
    }

    public function testCompatibilityRequiresExplicitValidExpiry(): void
    {
        $this->withEnvironment('1', null, function (): void {
            Assert::same(false, \GroupedPaymentLegacyCompatibility::isAllowed(
                new \DateTimeImmutable('2026-10-08 12:00:00', new \DateTimeZone('Europe/Madrid'))
            ));
        });

        $this->withEnvironment('1', '2026-99-99', function (): void {
            Assert::same(false, \GroupedPaymentLegacyCompatibility::isAllowed(
                new \DateTimeImmutable('2026-10-08 12:00:00', new \DateTimeZone('Europe/Madrid'))
            ));
        });
    }

    public function testCompatibilityIsAllowedThroughExpiryDateAndThenFailsClosed(): void
    {
        $this->withEnvironment('true', '2026-10-10', function (): void {
            Assert::same(true, \GroupedPaymentLegacyCompatibility::isAllowed(
                new \DateTimeImmutable('2026-10-10 23:59:59', new \DateTimeZone('Europe/Madrid'))
            ));
            Assert::same(false, \GroupedPaymentLegacyCompatibility::isAllowed(
                new \DateTimeImmutable('2026-10-11 00:00:00', new \DateTimeZone('Europe/Madrid'))
            ));
        });
    }

    private function withEnvironment(
        ?string $enabled,
        ?string $until,
        callable $callback
    ): void {
        $previousEnabled = getenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT');
        $previousUntil = getenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL');

        try {
            $enabled === null
                ? putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT')
                : putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT=' . $enabled);
            $until === null
                ? putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL')
                : putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL=' . $until);

            $callback();
        } finally {
            $previousEnabled === false
                ? putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT')
                : putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT=' . $previousEnabled);
            $previousUntil === false
                ? putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL')
                : putenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL=' . $previousUntil);
        }
    }
}
