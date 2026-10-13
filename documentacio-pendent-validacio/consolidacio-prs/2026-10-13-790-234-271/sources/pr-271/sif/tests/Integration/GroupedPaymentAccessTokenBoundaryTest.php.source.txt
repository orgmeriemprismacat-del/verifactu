<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class GroupedPaymentAccessTokenBoundaryTest
{
    public function testPackAndGroupProducersUseSharedVersionedToken(): void
    {
        $root = dirname(__DIR__, 3);
        $pack = file_get_contents(
            $root . '/codi-drive/web-actual/ajax/enviarInscripcioPack.php'
        );
        $group = file_get_contents(
            $root . '/codi-drive/web-actual/DescompteGrup.php'
        );
        if (!is_string($pack) || !is_string($group)) {
            Assert::fail('Could not read grouped payment token producers');
        }

        Assert::stringContainsString(
            "require_once __DIR__ . '/../inc/GroupedPaymentAccessToken.php'",
            $pack
        );
        Assert::stringContainsString(
            'GroupedPaymentTokenPolicy::expiryFromEnvironment()',
            $pack
        );
        Assert::stringContainsString(
            '"https://www.prisma.cat/pagaments/#".$hashIdPag',
            $pack
        );
        Assert::same(false, str_contains($pack, 'openssl_encrypt($idPag'));

        Assert::stringContainsString(
            "require_once __DIR__ . '/inc/GroupedPaymentAccessToken.php'",
            $group
        );
        Assert::stringContainsString(
            'GroupedPaymentTokenPolicy::expiryFromEnvironment()',
            $group
        );
        Assert::stringContainsString(
            '"https://www.prisma.cat/pagaments/#".$hashIdPag',
            $group
        );
    }

    public function testGp2ProducersAndLegacyUpgradeRequireExplicitCutoverAndExpiry(): void
    {
        $root = dirname(__DIR__, 3);
        foreach ([
            'codi-drive/web-actual/DescompteGrup.php',
            'codi-drive/web-actual/ajax/enviarInscripcioPack.php',
            'codi-drive/web-actual/ajax/mostrar_pagina_pagament_grup_automatic.php',
        ] as $path) {
            $source = file_get_contents($root . '/' . $path);
            if (!is_string($source)) {
                Assert::fail('Could not inspect gp2 issuer: ' . $path);
            }
            Assert::stringContainsString(
                'GroupedPaymentTokenPolicy::cutoverEnabled()', $source
            );
            Assert::stringContainsString(
                'GroupedPaymentTokenPolicy::expiryFromEnvironment()', $source
            );
            Assert::stringContainsString(
                'GROUPED_TOKEN_CUTOVER_DISABLED', $source
            );
        }
    }

    public function testPersistentPaymentPageExchangesFragmentForHttpOnlyCookieBeforeAnalytics(): void
    {
        $root = dirname(__DIR__, 3);
        $page = file_get_contents(
            $root . '/codi-drive/web-actual/pagina_pagament_grup_automatic.php'
        );
        if (!is_string($page)) {
            Assert::fail('Could not read grouped payment page');
        }

        Assert::stringContainsString("\$_POST['paymentToken']", $page);
        Assert::stringContainsString("'grouped_payment_access'", $page);
        Assert::stringContainsString(
            "\$groupedPaymentCookiePath = '/ajax/mostrar_pagina_pagament_grup_automatic.php'",
            $page
        );
        Assert::stringContainsString("'secure' => true", $page);
        Assert::stringContainsString("'httponly' => true", $page);
        Assert::stringContainsString("'samesite' => 'Strict'", $page);
        Assert::stringContainsString('groupedPaymentFragmentMigration', $page);
        Assert::stringContainsString("preg_match('/^gp2\\.[A-Za-z0-9_-]+$/D'", $page);
        Assert::stringContainsString(
            "header('Location: https://www.prisma.cat/pagaments/', true, 303)",
            $page
        );
        Assert::stringContainsString('Cache-Control: private, no-store', $page);
        Assert::stringContainsString('Referrer-Policy: no-referrer', $page);
        Assert::stringContainsString('X-Robots-Tag: noindex', $page);
        Assert::stringContainsString("'send_page_view': false", $page);
        Assert::stringContainsString(
            'mostrarPagamentGrupAutomatic.min.js?ver=6.3',
            $page
        );
        Assert::stringContainsString(
            "require_once __DIR__ . '/inc/GroupedPaymentLegacyCompatibility.php'",
            $page
        );
        Assert::stringContainsString("'grouped_payment_legacy_access'", $page);
        Assert::stringContainsString(
            "\$groupedLegacyPaymentCookiePath = '/ajax/mostrar_pagina_pagament_grup_automatic.php'",
            $page
        );
        Assert::stringContainsString(
            'GroupedPaymentLegacyCompatibility::isTokenAllowed($legacyToken)',
            $page
        );
        Assert::stringContainsString('rawurldecode(', $page);
        Assert::stringContainsString(
            "\$clearGroupedPaymentCookie = static function ()",
            $page
        );
        Assert::stringContainsString(
            "\$clearGroupedLegacyPaymentCookie = static function ()",
            $page
        );
        Assert::stringContainsString(
            "\$clearGroupedPaymentCookie();",
            $page
        );
        Assert::stringContainsString(
            "\$clearGroupedLegacyPaymentCookie();",
            $page
        );

        $migration = strpos($page, 'groupedPaymentFragmentMigration');
        $google = strpos($page, 'www.googletagmanager.com');
        $jquery = strpos($page, 'cdnjs.cloudflare.com/ajax/libs/jquery');
        Assert::same(true, $migration !== false && $google !== false && $jquery !== false);
        Assert::same(true, $migration < $google);
        Assert::same(true, $migration < $jquery);
    }

    public function testPersistentPaymentConsumerUsesCookiesOnlyAndLegacyIsTimeBounded(): void
    {
        $root = dirname(__DIR__, 3);
        $source = file_get_contents(
            $root . '/codi-drive/web-actual/ajax/mostrar_pagina_pagament_grup_automatic.php'
        );
        if (!is_string($source)) {
            Assert::fail('Could not read grouped payment consumer');
        }

        Assert::stringContainsString(
            "require_once __DIR__ . '/../inc/GroupedPaymentLegacyCompatibility.php'",
            $source
        );
        Assert::stringContainsString(
            "\$_COOKIE['grouped_payment_access']",
            $source
        );
        Assert::stringContainsString(
            'GroupedPaymentAccessToken::decode($secureToken, $keyEncr)',
            $source
        );
        Assert::stringContainsString('GroupedPaymentTokenPolicy::expiryFromEnvironment()', $source);
        Assert::stringContainsString(
            'GroupedPaymentLegacyCompatibility::isTokenAllowed($legacyToken)',
            $source
        );
        Assert::stringContainsString(
            "\$_COOKIE['grouped_payment_legacy_access']",
            $source
        );
        Assert::same(false, str_contains($source, "\$_GET['keyEncr']"));
        Assert::same(false, str_contains($source, 'REQUEST_URI'));
        Assert::stringContainsString('base64_decode($legacyToken, true)', $source);
        Assert::stringContainsString(
            'GroupedPaymentAccessToken::encode(',
            $source
        );
        Assert::stringContainsString(
            "setcookie('grouped_payment_access', \$upgradedToken",
            $source
        );
        Assert::stringContainsString(
            "setcookie('grouped_payment_legacy_access', ''",
            $source
        );

        $allowlist = strpos(
            $source,
            'GroupedPaymentLegacyCompatibility::isTokenAllowed($legacyToken)'
        );
        $legacyStart = strpos($source, '$legacyToken =');
        Assert::same(true, $legacyStart !== false);
        $legacySource = substr($source, (int) $legacyStart);
        $verify = strpos($legacySource, 'hash_equals($mac, $calculatedMac)');
        $decrypt = strpos($legacySource, 'openssl_decrypt(');
        Assert::same(true, $allowlist !== false && $legacyStart !== false);
        Assert::same(true, $allowlist > $legacyStart);
        Assert::same(true, $verify !== false && $decrypt !== false);
        Assert::same(true, $verify < $decrypt);
    }

    public function testTokenExchangePagesAuthorizeOriginBeforeReadingPostedToken(): void
    {
        $root = dirname(__DIR__, 3);
        $pages = [
            'codi-drive/web-actual/pagina_confirmacio_grup_automatic.php' => 'confirmationToken',
            'codi-drive/web-actual/pagina_confirmacio_descompte_grup.php' => 'groupedPaymentToken',
            'codi-drive/web-actual/pagina_pagament_grup_automatic.php' => 'paymentToken',
        ];

        foreach ($pages as $relativePath => $postedField) {
            $source = file_get_contents($root . '/' . $relativePath);
            if (!is_string($source)) {
                Assert::fail('Could not read token exchange page ' . $relativePath);
            }

            Assert::stringContainsString(
                "require_once __DIR__ . '/inc/BrowserTokenExchangeAuthorization.php'",
                $source
            );
            Assert::stringContainsString(
                'BrowserTokenExchangeAuthorization::assertAllowedFormPost()',
                $source
            );

            $guard = strpos(
                $source,
                'BrowserTokenExchangeAuthorization::assertAllowedFormPost()'
            );
            $tokenRead = strpos($source, "\$_POST['" . $postedField . "']");

            Assert::same(true, $guard !== false);
            Assert::same(true, $tokenRead !== false);
            Assert::same(true, $guard < $tokenRead);
        }
    }

    public function testGroupConfirmationPostsTokenAndSharedAjaxAcceptsSecureCookie(): void
    {
        $root = dirname(__DIR__, 3);
        $js = file_get_contents(
            $root . '/codi-drive/web-actual/js1619773569/mostrarDescompteGrup.min.js'
        );
        $page = file_get_contents(
            $root . '/codi-drive/web-actual/pagina_confirmacio_descompte_grup.php'
        );
        $ajax = file_get_contents(
            $root . '/codi-drive/web-actual/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php'
        );
        if (!is_string($js) || !is_string($page) || !is_string($ajax)) {
            Assert::fail('Could not read shared group confirmation boundary');
        }

        Assert::stringContainsString('formConfirmacioGrup.method = "POST"', $js);
        Assert::stringContainsString(
            'formConfirmacioGrup.action = "https://www.prisma.cat/descompte-curs-grup/confirmacio/"',
            $js
        );
        Assert::stringContainsString(
            'inputTokenGrup.name = "groupedPaymentToken"',
            $js
        );

        $groupEntryPage = file_get_contents(
            $root . '/codi-drive/web-actual/pagina_descompte_grup.php'
        );
        if (!is_string($groupEntryPage)) {
            Assert::fail('Could not read group entry page');
        }
        Assert::stringContainsString(
            'mostrarDescompteGrup.min.js?ver=8.4',
            $groupEntryPage
        );

        Assert::stringContainsString("\$_POST['groupedPaymentToken']", $page);
        Assert::stringContainsString("'grouped_confirmation_access'", $page);
        Assert::stringContainsString(
            "\$groupedPaymentCookiePath = '/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php'",
            $page
        );
        Assert::stringContainsString("'secure' => true", $page);
        Assert::stringContainsString("'httponly' => true", $page);
        Assert::stringContainsString("'samesite' => 'Strict'", $page);
        Assert::stringContainsString("'send_page_view': false", $page);
        Assert::stringContainsString(
            'mostrarConfirmacioPagamentGrupAutomatic.min.js?ver=2.4',
            $page
        );
        Assert::stringContainsString(
            "header('Location: https://www.prisma.cat/descompte-curs-grup/confirmacio/', true, 303)",
            $page
        );
        Assert::stringContainsString(
            "setcookie('uc015_pack_confirmation', ''",
            $page
        );

        $packPage = file_get_contents(
            $root . '/codi-drive/web-actual/pagina_confirmacio_grup_automatic.php'
        );
        if (!is_string($packPage)) {
            Assert::fail('Could not read PACK confirmation page');
        }
        Assert::stringContainsString(
            "setcookie('grouped_confirmation_access', ''",
            $packPage
        );

        Assert::stringContainsString(
            "\$_COOKIE['grouped_confirmation_access']",
            $ajax
        );
        Assert::stringContainsString(
            'GroupedPaymentAccessToken::decode($groupedToken, $keyEncr)',
            $ajax
        );
    }

    public function testCleanRoutesAndAjaxCookieFlowArePresent(): void
    {
        $root = dirname(__DIR__, 3);
        $htaccess = file_get_contents($root . '/codi-drive/web-actual/.htaccess');
        $js = file_get_contents(
            $root . '/codi-drive/web-actual/js1619773569/mostrarPagamentGrupAutomatic.min.js'
        );
        if (!is_string($htaccess) || !is_string($js)) {
            Assert::fail('Could not read grouped payment routing boundary');
        }

        Assert::stringContainsString(
            'RewriteRule ^pagaments/?$ /pagina_pagament_grup_automatic.php [L,QSA]',
            $htaccess
        );
        Assert::stringContainsString(
            'RewriteRule ^pagaments/(.+) /pagina_pagament_grup_automatic.php [L]',
            $htaccess
        );
        Assert::same(
            false,
            str_contains($htaccess, 'RewriteRule ^pagaments/(.+) /pagina_pagament_grup_automatic.php?')
        );
        Assert::stringContainsString(
            'RewriteRule ^descompte-curs-grup/confirmacio/?$ /pagina_confirmacio_descompte_grup.php [L,QSA]',
            $htaccess
        );
        Assert::stringContainsString(
            'url: path + "ajax/mostrar_pagina_pagament_grup_automatic.php"',
            $js
        );
        Assert::same(false, str_contains($js, 'keyEncr'));
        Assert::same(false, str_contains($js, 'vectUrlPagina'));
        Assert::same(false, str_contains($js, 'window.location.pathname'));
        Assert::same(false, str_contains($js, 'encodeURIComponent(keyEncr)'));

        $paymentPage = file_get_contents(
            $root . '/codi-drive/web-actual/pagina_pagament_grup_automatic.php'
        );
        $paymentAjax = file_get_contents(
            $root . '/codi-drive/web-actual/ajax/mostrar_pagina_pagament_grup_automatic.php'
        );
        if (!is_string($paymentPage) || !is_string($paymentAjax)) {
            Assert::fail('Could not read persistent payment cookie scope');
        }
        Assert::stringContainsString(
            "\$groupedPaymentCookiePath = '/ajax/mostrar_pagina_pagament_grup_automatic.php'",
            $paymentPage
        );
        Assert::stringContainsString(
            "'path' => '/ajax/mostrar_pagina_pagament_grup_automatic.php'",
            $paymentAjax
        );
        Assert::same(
            false,
            str_contains($paymentPage, "\$groupedPaymentCookiePath = '/ajax/';")
        );
    }

    public function testSharedHelperAuthenticatesIvAndCiphertextBeforeDecrypting(): void
    {
        $root = dirname(__DIR__, 3);
        $source = file_get_contents(
            $root . '/codi-drive/web-actual/inc/GroupedPaymentAccessToken.php'
        );
        if (!is_string($source)) {
            Assert::fail('Could not read grouped payment access token helper');
        }

        Assert::stringContainsString("const PREFIX = 'gp2.'", $source);
        Assert::stringContainsString("const CIPHER = 'AES-256-CBC'", $source);
        Assert::stringContainsString(
            'self::DOMAIN . $iv . $ciphertext',
            $source
        );
        Assert::stringContainsString(
            'GROUPED_PAYMENT_ACCESS_V2_ENCRYPTION',
            $source
        );
        Assert::stringContainsString(
            'GROUPED_PAYMENT_ACCESS_V2_MAC',
            $source
        );

        $decode = strpos($source, 'public static function decode');
        Assert::same(true, $decode !== false);
        $decodeSource = substr($source, (int) $decode);
        $verify = strpos($decodeSource, 'hash_equals($mac, $calculatedMac)');
        $decrypt = strpos($decodeSource, 'openssl_decrypt(');
        Assert::same(true, $verify !== false && $decrypt !== false);
        Assert::same(true, $verify < $decrypt);
    }
}
