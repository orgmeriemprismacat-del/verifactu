<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class PackPaymentAccessTokenBoundaryTest
{
    public function testPackEnrollmentGeneratesVersionedPaymentAccessTokenInFragment(): void
    {
        $root = dirname(__DIR__, 3);
        $source = file_get_contents(
            $root . '/codi-drive/web-actual/ajax/enviarInscripcioPack.php'
        );
        if (!is_string($source)) {
            Assert::fail('Could not read PACK enrollment endpoint');
        }

        Assert::stringContainsString(
            "require_once __DIR__ . '/../inc/PackPaymentAccessToken.php'",
            $source
        );
        Assert::stringContainsString(
            'PackPaymentAccessToken::encode($idPag, $keyEncr)',
            $source
        );
        Assert::stringContainsString(
            '"https://www.prisma.cat/pagaments/#".$hashIdPag',
            $source
        );
        Assert::same(false, str_contains($source, 'openssl_encrypt($idPag'));
        Assert::same(false, str_contains($source, 'base64_encode( $iv.$hmac.$ciphertext_raw )'));
    }

    public function testPaymentPageExchangesFragmentForScopedHttpOnlyCookieBeforeAnalytics(): void
    {
        $root = dirname(__DIR__, 3);
        $page = file_get_contents(
            $root . '/codi-drive/web-actual/pagina_pagament_grup_automatic.php'
        );
        if (!is_string($page)) {
            Assert::fail('Could not read PACK payment page');
        }

        Assert::stringContainsString("$_POST['paymentToken']", $page);
        Assert::stringContainsString("'uc015_pack_payment_access'", $page);
        Assert::stringContainsString(
            "'/ajax/mostrar_pagina_pagament_grup_automatic.php'",
            $page
        );
        Assert::stringContainsString("'secure' => true", $page);
        Assert::stringContainsString("'httponly' => true", $page);
        Assert::stringContainsString("'samesite' => 'Strict'", $page);
        Assert::stringContainsString('uc015PaymentFragmentMigration', $page);
        Assert::stringContainsString(
            "header('Location: https://www.prisma.cat/pagaments/', true, 303)",
            $page
        );
        Assert::stringContainsString('Cache-Control: private, no-store', $page);
        Assert::stringContainsString('Referrer-Policy: no-referrer', $page);
        Assert::stringContainsString('X-Robots-Tag: noindex', $page);
        Assert::stringContainsString("'send_page_view': false", $page);
        Assert::stringContainsString(
            'mostrarPagamentGrupAutomatic.min.js?ver=6.1',
            $page
        );

        $migration = strpos($page, 'uc015PaymentFragmentMigration');
        $google = strpos($page, 'www.googletagmanager.com');
        $jquery = strpos($page, 'cdnjs.cloudflare.com/ajax/libs/jquery');
        Assert::same(true, $migration !== false);
        Assert::same(true, $google !== false);
        Assert::same(true, $jquery !== false);
        Assert::same(true, $migration < $google);
        Assert::same(true, $migration < $jquery);
    }

    public function testPaymentConsumerPrefersSecureCookieAndLegacyFallbackIsOptIn(): void
    {
        $root = dirname(__DIR__, 3);
        $source = file_get_contents(
            $root . '/codi-drive/web-actual/ajax/mostrar_pagina_pagament_grup_automatic.php'
        );
        if (!is_string($source)) {
            Assert::fail('Could not read PACK payment consumer');
        }

        Assert::stringContainsString(
            "$_COOKIE['uc015_pack_payment_access']",
            $source
        );
        Assert::stringContainsString(
            'PackPaymentAccessToken::decode($secureToken, $keyEncr)',
            $source
        );
        Assert::stringContainsString(
            "getenv('PACK_PAYMENT_LEGACY_TOKEN_COMPAT') ?: '0'",
            $source
        );
        Assert::same(false, str_contains($source, 'REQUEST_URI'));
        Assert::stringContainsString("base64_decode($legacyToken, true)", $source);

        $legacyStart = strpos($source, '$legacyToken =');
        Assert::same(true, $legacyStart !== false);
        $legacySource = substr($source, (int) $legacyStart);
        $verify = strpos($legacySource, 'hash_equals($mac, $calculatedMac)');
        $decrypt = strpos($legacySource, 'openssl_decrypt(');
        Assert::same(true, $verify !== false);
        Assert::same(true, $decrypt !== false);
        Assert::same(true, $verify < $decrypt);
    }

    public function testCleanPaymentRouteAndAjaxCookieFlowArePresent(): void
    {
        $root = dirname(__DIR__, 3);
        $htaccess = file_get_contents($root . '/codi-drive/web-actual/.htaccess');
        $js = file_get_contents(
            $root . '/codi-drive/web-actual/js1619773569/mostrarPagamentGrupAutomatic.min.js'
        );
        if (!is_string($htaccess) || !is_string($js)) {
            Assert::fail('Could not read PACK payment routing boundary');
        }

        Assert::stringContainsString(
            'RewriteRule ^pagaments/?$ /pagina_pagament_grup_automatic.php [L,QSA]',
            $htaccess
        );
        Assert::stringContainsString(
            'var paymentAjaxUrl = path + "ajax/mostrar_pagina_pagament_grup_automatic.php"',
            $js
        );
        Assert::stringContainsString(
            'if (keyEncr !== '')',
            $js
        );
        Assert::stringContainsString(
            'paymentAjaxUrl += "?keyEncr=" + encodeURIComponent(keyEncr)',
            $js
        );
    }

    public function testTokenHelperAuthenticatesIvAndCiphertextBeforeDecrypting(): void
    {
        $root = dirname(__DIR__, 3);
        $source = file_get_contents(
            $root . '/codi-drive/web-actual/inc/PackPaymentAccessToken.php'
        );
        if (!is_string($source)) {
            Assert::fail('Could not read PACK payment access token helper');
        }

        Assert::stringContainsString("const PREFIX = 'pv2.'", $source);
        Assert::stringContainsString("const CIPHER = 'AES-256-CBC'", $source);
        Assert::stringContainsString(
            'self::DOMAIN . $iv . $ciphertext',
            $source
        );
        Assert::stringContainsString(
            'UC015_PACK_PAYMENT_ACCESS_V2_ENCRYPTION',
            $source
        );
        Assert::stringContainsString(
            'UC015_PACK_PAYMENT_ACCESS_V2_MAC',
            $source
        );

        $decode = strpos($source, 'public static function decode');
        Assert::same(true, $decode !== false);
        $decodeSource = substr($source, (int) $decode);
        $verify = strpos($decodeSource, 'hash_equals($mac, $calculatedMac)');
        $decrypt = strpos($decodeSource, 'openssl_decrypt(');
        Assert::same(true, $verify !== false);
        Assert::same(true, $decrypt !== false);
        Assert::same(true, $verify < $decrypt);
    }
}
