<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3) . '/codi-drive/web-actual/inc/LegacyPaymentToken.php';

final class LegacyPaymentTokenTest
{
    public function testValidV2PaymentTokenIsAuthenticatedBeforeReturningPositiveIdentifier(): void
    {
        putenv('UC014_COURSE_LINK_TTL_SECONDS=3600');
        $key = 'uc014-test-key';
        $token = \LegacyPaymentToken::issue(12345, $key, 'payment');

        Assert::same(12345, \LegacyPaymentToken::decode($token, $key, 'payment'));
    }

    public function testV2IvTamperingIsRejected(): void
    {
        putenv('UC014_COURSE_LINK_TTL_SECONDS=3600');
        $key = 'uc014-test-key';
        $token = \LegacyPaymentToken::issue(12345, $key, 'payment');
        $encoded = substr($token, strlen('v2.'));
        $raw = $this->base64UrlDecode($encoded);

        $raw[0] = chr(ord($raw[0]) ^ 1);
        $tampered = 'v2.' . $this->base64UrlEncode($raw);

        Assert::throws(\RuntimeException::class, static function () use ($tampered, $key): void {
            \LegacyPaymentToken::decode($tampered, $key, 'payment');
        }, 400);
    }

    public function testV2TokenCannotBeReusedAcrossPurposes(): void
    {
        putenv('UC014_COURSE_LINK_TTL_SECONDS=3600');
        $key = 'uc014-test-key';
        $token = \LegacyPaymentToken::issue(12345, $key, 'confirmation');

        Assert::same(12345, \LegacyPaymentToken::decode($token, $key, 'confirmation'));
        Assert::throws(\RuntimeException::class, static function () use ($token, $key): void {
            \LegacyPaymentToken::decode($token, $key, 'payment');
        }, 400);
    }

    public function testExpiredV2TokenIsRejected(): void
    {
        putenv('UC014_COURSE_LINK_TTL_SECONDS=3600');
        $key = 'uc014-test-key';
        $token = $this->encodeV2Raw('12345.' . (time() - 1), $key, 'payment');

        Assert::throws(\RuntimeException::class, static function () use ($token, $key): void {
            \LegacyPaymentToken::decode($token, $key, 'payment');
        }, 400);
    }

    public function testV2IssuerRequiresConfiguredTtl(): void
    {
        putenv('UC014_COURSE_LINK_TTL_SECONDS=');

        Assert::throws(\RuntimeException::class, static function (): void {
            \LegacyPaymentToken::issue(12345, 'uc014-test-key', 'payment');
        }, 500);
    }

    public function testLegacyV1IsRejectedByDefault(): void
    {
        putenv('UC014_LEGACY_LINK_V1_COMPAT_UNTIL=');
        $key = 'uc014-test-key';
        $token = $this->encodeLegacyV1('12345', $key);

        Assert::throws(\RuntimeException::class, static function () use ($token, $key): void {
            \LegacyPaymentToken::decode($token, $key, 'payment');
        }, 400);
    }

    public function testAlreadyIssuedLegacyV1TokenRemainsReadableOnlyInsideExplicitCompatibilityWindow(): void
    {
        putenv('UC014_LEGACY_LINK_V1_COMPAT_UNTIL=2099-12-31T23:59:59+00:00');
        $key = 'uc014-test-key';
        $token = $this->encodeLegacyV1('12345', $key);

        try {
            Assert::same(12345, \LegacyPaymentToken::decode($token, $key, 'payment'));
        } finally {
            putenv('UC014_LEGACY_LINK_V1_COMPAT_UNTIL=');
        }
    }

    public function testExpiredLegacyCompatibilityWindowIsRejected(): void
    {
        putenv('UC014_LEGACY_LINK_V1_COMPAT_UNTIL=2020-01-01T00:00:00+00:00');
        $key = 'uc014-test-key';
        $token = $this->encodeLegacyV1('12345', $key);

        try {
            Assert::throws(\RuntimeException::class, static function () use ($token, $key): void {
                \LegacyPaymentToken::decode($token, $key, 'payment');
            }, 400);
        } finally {
            putenv('UC014_LEGACY_LINK_V1_COMPAT_UNTIL=');
        }
    }

    public function testTamperedLegacyV1CiphertextIsRejected(): void
    {
        putenv('UC014_LEGACY_LINK_V1_COMPAT_UNTIL=2099-12-31T23:59:59+00:00');
        $key = 'uc014-test-key';
        $token = $this->encodeLegacyV1('12345', $key);
        $raw = base64_decode($token, true);
        if ($raw === false) {
            Assert::fail('Could not decode fixture token.');
        }

        $last = strlen($raw) - 1;
        $raw[$last] = chr(ord($raw[$last]) ^ 1);
        $tampered = base64_encode($raw);

        try {
            Assert::throws(\RuntimeException::class, static function () use ($tampered, $key): void {
                \LegacyPaymentToken::decode($tampered, $key, 'payment');
            }, 400);
        } finally {
            putenv('UC014_LEGACY_LINK_V1_COMPAT_UNTIL=');
        }
    }

    public function testMalformedOrNonPositiveLegacyPayloadIsRejected(): void
    {
        Assert::throws(\RuntimeException::class, static function (): void {
            \LegacyPaymentToken::decode('not-base64-@@', 'key', 'payment');
        }, 400);

        putenv('UC014_LEGACY_LINK_V1_COMPAT_UNTIL=2099-12-31T23:59:59+00:00');
        $token = $this->encodeLegacyV1('0', 'key');
        try {
            Assert::throws(\RuntimeException::class, static function () use ($token): void {
                \LegacyPaymentToken::decode($token, 'key', 'payment');
            }, 400);
        } finally {
            putenv('UC014_LEGACY_LINK_V1_COMPAT_UNTIL=');
        }
    }

    public function testEndpointsBindTokenToExpectedPurposeAndJsEncodesToken(): void
    {
        $root = dirname(__DIR__, 3);
        $endpoints = [
            'ajax/mostrar_confirmacio_inscripcio_automatic.php' => "'confirmation'",
            'ajax/mostrar_pagina_pagament_automatic.php' => "'payment'",
        ];
        foreach ($endpoints as $relative => $purpose) {
            $source = file_get_contents($root . '/codi-drive/web-actual/' . $relative);
            if ($source === false) {
                Assert::fail('Could not read token endpoint ' . $relative);
            }

            Assert::stringContainsString("LegacyPaymentToken::decode", $source);
            Assert::stringContainsString("\$_GET['keyEncr']", $source);
            Assert::stringContainsString($purpose, $source);
            Assert::same(false, str_contains($source, 'REQUEST_URI'));
            Assert::same(false, str_contains($source, 'base64_decode($encr)'));
        }

        foreach ([
            'js1619773569/mostrarConfirmacioInscripcioAutomatic.min.js',
            'js1619773569/mostrarPagamentAutomatic.min.js',
        ] as $relative) {
            $source = file_get_contents($root . '/codi-drive/web-actual/' . $relative);
            if ($source === false) {
                Assert::fail('Could not read token JS ' . $relative);
            }
            Assert::stringContainsString('encodeURIComponent(keyEncr)', $source);
        }
    }

    public function testCurrentCourseIssuerUsesV2HelperInsteadOfManualCbcEnvelope(): void
    {
        $root = dirname(__DIR__, 3);
        foreach ([
            'ajax/enviarInscripcio.php',
            'ajax/enviarInscripcio2.php',
        ] as $relative) {
            $source = file_get_contents($root . '/codi-drive/web-actual/' . $relative);
            if ($source === false) {
                Assert::fail('Could not read course issuer ' . $relative);
            }

            Assert::stringContainsString(
                "LegacyPaymentToken::issue((int) \$idPag, (string) \$keyEncr, 'payment')",
                $source
            );
            Assert::stringContainsString(
                "LegacyPaymentToken::issue((int) \$idInserit, (string) \$keyEncr, 'confirmation')",
                $source
            );
        }
    }

    private function encodeV2Raw(string $payload, string $key, string $purpose): string
    {
        $cipher = 'aes-256-gcm';
        $ivLength = openssl_cipher_iv_length($cipher);
        $iv = str_repeat("\x02", $ivLength);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $payload,
            $cipher,
            hash('sha256', $key, true),
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            'UC014|COURSE_LINK|' . $purpose . '|v2',
            16
        );
        if (!is_string($ciphertext) || strlen($tag) !== 16) {
            Assert::fail('Could not encrypt v2 fixture.');
        }

        return 'v2.' . $this->base64UrlEncode($iv . $tag . $ciphertext);
    }

    private function encodeLegacyV1(string $payload, string $key): string
    {
        $cipher = 'AES-128-CBC';
        $ivLength = openssl_cipher_iv_length($cipher);
        $iv = str_repeat("\x01", $ivLength);
        $ciphertext = openssl_encrypt($payload, $cipher, $key, OPENSSL_RAW_DATA, $iv);
        if ($ciphertext === false) {
            Assert::fail('Could not encrypt legacy fixture.');
        }

        $mac = hash_hmac('sha256', $ciphertext, $key, true);

        return base64_encode($iv . $mac . $ciphertext);
    }

    private function base64UrlEncode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $encoded): string
    {
        $padding = strlen($encoded) % 4;
        if ($padding !== 0) {
            $encoded .= str_repeat('=', 4 - $padding);
        }

        $raw = base64_decode(strtr($encoded, '-_', '+/'), true);
        if (!is_string($raw)) {
            Assert::fail('Could not decode v2 fixture.');
        }

        return $raw;
    }
}
