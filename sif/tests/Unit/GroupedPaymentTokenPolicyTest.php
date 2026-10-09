<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3) . '/codi-drive/web-actual/inc/GroupedPaymentTokenPolicy.php';

final class GroupedPaymentTokenPolicyTest
{
    public function testLinkExpiryUsesExplicitConfiguredLifetime(): void
    {
        $now = new \DateTimeImmutable('2026-10-09T08:00:00+02:00');
        Assert::same(
            $now->getTimestamp() + 86400,
            \GroupedPaymentTokenPolicy::expiryForSeconds('86400', $now)->getTimestamp()
        );
        Assert::same(
            $now->getTimestamp() + 30 * 86400,
            \GroupedPaymentTokenPolicy::expiryForSeconds('2592000', $now)->getTimestamp()
        );
    }

    public function testMissingOrUnsafeTtlFailsClosed(): void
    {
        foreach (['', '0', '299', '-1', '30 days', '2592001', '999999999', '1e6'] as $invalid) {
            Assert::throws(
                \RuntimeException::class,
                static fn (): \DateTimeImmutable =>
                    \GroupedPaymentTokenPolicy::expiryForSeconds($invalid)
            );
        }
    }

    public function testConfiguredExpiryCanRoundTripThroughGp2AndExpires(): void
    {
        require_once dirname(__DIR__, 3)
            . '/codi-drive/web-actual/inc/GroupedPaymentAccessToken.php';
        $now = new \DateTimeImmutable('2026-10-09T08:00:00+02:00');
        $expiry = \GroupedPaymentTokenPolicy::expiryForSeconds('3600', $now);
        $token = \GroupedPaymentAccessToken::encode(915, 'grouped-test-key', $expiry, $now);
        Assert::same(
            915,
            \GroupedPaymentAccessToken::decode(
                $token, 'grouped-test-key', $now->modify('+3599 seconds')
            )
        );
        Assert::throws(
            \RuntimeException::class,
            static fn (): int => \GroupedPaymentAccessToken::decode(
                $token, 'grouped-test-key', $expiry
            )
        );
    }
}
