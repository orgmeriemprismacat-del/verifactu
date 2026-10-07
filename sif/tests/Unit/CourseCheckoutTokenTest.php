<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3) . '/codi-drive/web-actual/inc/CourseCheckoutToken.php';

final class CourseCheckoutTokenTest
{
    private const SECRET = 'uc014-course-checkout-test-secret-32-bytes-minimum';

    public function testIssuedTokenBindsIdpagAndEnrollmentAndExpiresSoon(): void
    {
        putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=' . self::SECRET);

        $before = time();
        $token = \CourseCheckoutToken::issue(12345, 678);
        $identity = \CourseCheckoutToken::verify($token);

        Assert::same(12345, $identity['idpag']);
        Assert::same(678, $identity['enrollment_id']);
        Assert::same(true, $identity['expires_at'] >= $before + 1700);
        Assert::same(true, $identity['expires_at'] <= $before + 1860);
    }

    public function testTamperingIdpagOrEnrollmentIsRejected(): void
    {
        putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=' . self::SECRET);

        $token = \CourseCheckoutToken::issue(12345, 678);
        $parts = explode('.', $token);

        $idpagTampered = $parts;
        $idpagTampered[1] = '12346';
        Assert::throws(\RuntimeException::class, static function () use ($idpagTampered): void {
            \CourseCheckoutToken::verify(implode('.', $idpagTampered));
        });

        $enrollmentTampered = $parts;
        $enrollmentTampered[2] = '679';
        Assert::throws(\RuntimeException::class, static function () use ($enrollmentTampered): void {
            \CourseCheckoutToken::verify(implode('.', $enrollmentTampered));
        });
    }

    public function testExpiredTokenIsRejected(): void
    {
        putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=' . self::SECRET);

        $expiresAt = time() - 1;
        $payload = 'v1.12345.678.' . $expiresAt;
        $signature = $this->signature($payload);
        $token = $payload . '.' . $signature;

        Assert::throws(\RuntimeException::class, static function () use ($token): void {
            \CourseCheckoutToken::verify($token);
        });
    }

    public function testMissingOrWeakSecretFailsClosed(): void
    {
        putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=');

        Assert::throws(\RuntimeException::class, static function (): void {
            \CourseCheckoutToken::issue(12345, 678);
        });
    }

    public function testBridgeAndWebHelpersRemainIdentical(): void
    {
        $root = dirname(__DIR__, 3);
        $web = file_get_contents($root . '/codi-drive/web-actual/inc/CourseCheckoutToken.php');
        $bridge = file_get_contents($root . '/codi-drive/pay-prisma-cat-canvis-verifactu/CourseCheckoutToken.php');

        if ($web === false || $bridge === false) {
            Assert::fail('Could not read course checkout token helpers.');
        }

        Assert::same($web, $bridge);
    }

    private function signature(string $payload): string
    {
        $mac = hash_hmac(
            'sha256',
            'UC014|COURSE_CHECKOUT|' . $payload,
            self::SECRET,
            true
        );

        return rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    }
}
