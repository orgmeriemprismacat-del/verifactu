<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3) . '/web/app/Uc108ConfirmationToken.php';

final class TastetConfirmationTokenTest
{
    private function legacy(string $id, bool $withIv): string
    {
        $iv = random_bytes(16);
        $ciphertext = openssl_encrypt($id, 'AES-128-CBC', 'test-only-key', OPENSSL_RAW_DATA, $iv);
        $hmac = hash_hmac('sha256', ($withIv ? $iv : '') . $ciphertext, 'test-only-key', true);
        return base64_encode($iv . $hmac . $ciphertext);
    }

    public function testExistingLegacyLinksSurviveTheDomainMove(): void
    {
        foreach ([false, true] as $withIv) {
            Assert::same(123, \Uc108ConfirmationToken::verifyLegacy($this->legacy('123', $withIv), 'test-only-key'));
        }
    }

    public function testMalformedForgedAndNonIntegerLegacyTokensAreRejected(): void
    {
        foreach (['', 'garbage', base64_encode('too short'), $this->legacy('1.5', false), $this->legacy('0', true)] as $token) {
            Assert::same(null, \Uc108ConfirmationToken::verifyLegacy($token, 'test-only-key'));
        }
        $token = $this->legacy('123', true);
        Assert::same(null, \Uc108ConfirmationToken::verifyLegacy($token, 'different-key'));
        $raw = base64_decode($token);
        $raw[16] = chr(ord($raw[16]) ^ 1);
        Assert::same(null, \Uc108ConfirmationToken::verifyLegacy(base64_encode($raw), 'test-only-key'));
    }

    public function testV2RouteBindingAndSignatureRemainEnforced(): void
    {
        $token = \Uc108ConfirmationToken::issue(123, '/tastets/example', 'test-only-key');
        Assert::same(123, \Uc108ConfirmationToken::verify($token, '/tastets/example', 'test-only-key')['id']);
        Assert::same(null, \Uc108ConfirmationToken::verify($token, '/tastets/another', 'test-only-key'));
        Assert::same(null, \Uc108ConfirmationToken::verify($token, '/tastets/example', 'different-key'));
    }
}
