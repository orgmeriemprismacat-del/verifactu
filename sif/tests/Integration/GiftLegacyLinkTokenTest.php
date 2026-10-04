<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class GiftLegacyLinkTokenTest
{
    public function testV2RoundTripIsPurposeBoundAndRejectsTampering(): void
    {
        require_once dirname(__DIR__, 3) . '/codi-drive/web-actual/GiftLegacyLinkToken.php';

        $secret = str_repeat('s', 32);
        $token = \GiftLegacyLinkToken::issue('REGAL-77', $secret, 'payment');

        Assert::stringContainsString('v2.', $token);
        Assert::same('REGAL-77', \GiftLegacyLinkToken::verify($token, $secret, 'payment'));

        Assert::throws(\RuntimeException::class, static function () use ($token, $secret): void {
            \GiftLegacyLinkToken::verify($token, $secret, 'confirmation');
        });

        $last = substr($token, -1);
        $replacement = $last === 'A' ? 'B' : 'A';
        $tampered = substr($token, 0, -1) . $replacement;
        Assert::throws(\RuntimeException::class, static function () use ($tampered, $secret): void {
            \GiftLegacyLinkToken::verify($tampered, $secret, 'payment');
        });
    }

    public function testLegacyV1AlreadyIssuedLinksRemainReadableDuringDrain(): void
    {
        require_once dirname(__DIR__, 3) . '/codi-drive/web-actual/GiftLegacyLinkToken.php';

        $secret = str_repeat('k', 32);
        $cipher = 'AES-128-CBC';
        $iv = random_bytes(openssl_cipher_iv_length($cipher));
        $ciphertext = openssl_encrypt(
            'REGAL-LEGACY',
            $cipher,
            $secret,
            OPENSSL_RAW_DATA,
            $iv
        );
        if (!is_string($ciphertext)) {
            Assert::fail('Could not build legacy gift link fixture.');
        }

        $mac = hash_hmac('sha256', $ciphertext, $secret, true);
        $legacy = base64_encode($iv . $mac . $ciphertext);

        Assert::same(
            'REGAL-LEGACY',
            \GiftLegacyLinkToken::verify($legacy, $secret, 'payment')
        );
    }

    public function testV2TokenIsUrlSafeAndRejectsWeakSecret(): void
    {
        require_once dirname(__DIR__, 3) . '/codi-drive/web-actual/GiftLegacyLinkToken.php';

        $token = \GiftLegacyLinkToken::issue('77', str_repeat('z', 32), 'confirmation');
        Assert::matchesRegularExpression('/^v2\.[A-Za-z0-9_-]+$/D', $token);

        Assert::throws(\RuntimeException::class, static function (): void {
            \GiftLegacyLinkToken::issue('77', 'short', 'confirmation');
        });
    }
}
