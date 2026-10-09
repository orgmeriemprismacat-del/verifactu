<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3)
    . '/codi-drive/web-actual/inc/GroupedPaymentAccessToken.php';

final class GroupedPaymentAccessTokenTest
{
    private const KEY = 'grouped-payment-test-key-32-bytes-01';

    private function expiry(): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('now'))->modify('+1 day');
    }

    public function testRoundTripUsesVersionedUrlSafeToken(): void
    {
        $token = \GroupedPaymentAccessToken::encode(12345, self::KEY, $this->expiry());

        Assert::matchesRegularExpression('/^gp2\.[A-Za-z0-9_-]+$/D', $token);
        Assert::same(false, str_contains($token, '+'));
        Assert::same(false, str_contains($token, '/'));
        Assert::same(false, str_contains($token, '='));
        Assert::same(12345, \GroupedPaymentAccessToken::decode($token, self::KEY));
    }

    public function testTamperedIvIsRejectedBeforeDecrypt(): void
    {
        $token = \GroupedPaymentAccessToken::encode(43210, self::KEY, $this->expiry());
        $raw = $this->raw($token);
        $raw[0] = chr(ord($raw[0]) ^ 0x01);

        Assert::throws(
            \RuntimeException::class,
            fn (): int => \GroupedPaymentAccessToken::decode(
                $this->token($raw),
                self::KEY
            )
        );
    }

    public function testTamperedCiphertextIsRejected(): void
    {
        $token = \GroupedPaymentAccessToken::encode(98765, self::KEY, $this->expiry());
        $raw = $this->raw($token);
        $last = strlen($raw) - 1;
        $raw[$last] = chr(ord($raw[$last]) ^ 0x01);

        Assert::throws(
            \RuntimeException::class,
            fn (): int => \GroupedPaymentAccessToken::decode(
                $this->token($raw),
                self::KEY
            )
        );
    }

    public function testWrongKeyIsRejected(): void
    {
        $token = \GroupedPaymentAccessToken::encode(24680, self::KEY, $this->expiry());

        Assert::throws(
            \RuntimeException::class,
            fn (): int => \GroupedPaymentAccessToken::decode(
                $token,
                'different-grouped-payment-key'
            )
        );
    }

    public function testLegacyUnversionedTokenIsRejectedFailClosed(): void
    {
        $legacy = base64_encode(random_bytes(64));

        Assert::throws(
            \RuntimeException::class,
            fn (): int => \GroupedPaymentAccessToken::decode(
                $legacy,
                self::KEY
            )
        );
    }

    public function testTokenExpirationIsCryptographicallyEnforcedEvenAfterCookieRenewal(): void
    {
        $issued = new \DateTimeImmutable('2026-10-08T10:00:00+02:00');
        $expires = $issued->modify('+1 hour');
        $token = \GroupedPaymentAccessToken::encode(12345, self::KEY, $expires, $issued);

        Assert::same(12345, \GroupedPaymentAccessToken::decode(
            $token, self::KEY, $issued->modify('+59 minutes')
        ));
        Assert::throws(
            \RuntimeException::class,
            fn (): int => \GroupedPaymentAccessToken::decode(
                $token, self::KEY, $expires
            )
        );
    }

    public function testTokenCreationRequiresValidBoundedExpiration(): void
    {
        $issued = new \DateTimeImmutable('2026-10-08T10:00:00+02:00');
        foreach ([$issued, $issued->modify('-1 minute'), $issued->modify('+31 days')] as $expiry) {
            Assert::throws(
                \RuntimeException::class,
                fn (): string => \GroupedPaymentAccessToken::encode(
                    12345, self::KEY, $expiry, $issued
                )
            );
        }
    }

    public function testFutureIssuedTokenIsRejectedBeyondClockSkew(): void
    {
        $issued = new \DateTimeImmutable('2026-10-08T10:00:00+02:00');
        $token = \GroupedPaymentAccessToken::encode(
            12345, self::KEY, $issued->modify('+1 hour'), $issued
        );
        Assert::throws(
            \RuntimeException::class,
            fn (): int => \GroupedPaymentAccessToken::decode(
                $token, self::KEY, $issued->modify('-5 minutes')
            )
        );
    }

    private function raw(string $token): string
    {
        $encoded = substr($token, 4);
        $remainder = strlen($encoded) % 4;
        if ($remainder !== 0) {
            $encoded .= str_repeat('=', 4 - $remainder);
        }

        $raw = base64_decode(strtr($encoded, '-_', '+/'), true);
        if (!is_string($raw)) {
            Assert::fail('Could not decode grouped payment access token');
        }

        return $raw;
    }

    private function token(string $raw): string
    {
        return 'gp2.' . rtrim(
            strtr(base64_encode($raw), '+/', '-_'),
            '='
        );
    }
}
