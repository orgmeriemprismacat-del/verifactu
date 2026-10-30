<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class RedsysCourseCutoverBoundaryTest
{
    public function testCheckoutRequiresExplicitCutoverFlagBeforeUsingSifMerchantUrl(): void
    {
        $source = $this->read(
            'codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php'
        );

        Assert::stringContainsString('SIF_REDSYS_COURSE_CUTOVER_ENABLED', $source);
        Assert::stringContainsString('SIF_REDSYS_CALLBACK_URL', $source);
        Assert::stringContainsString('SIF_REDSYS_CALLBACK_URL_REQUIRED_FOR_CUTOVER', $source);
        Assert::stringContainsString('SIF_REDSYS_CALLBACK_URL_MUST_USE_HTTPS', $source);
        Assert::stringContainsString('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED', $source);
        Assert::stringContainsString('if ($courseCutoverEnabled && !$legacyDrainConfirmed)', $source);
        Assert::stringContainsString('if ($courseCutoverEnabled) {', $source);
        Assert::stringContainsString('$merchantUrl = $sifMerchantUrl;', $source);
        Assert::stringContainsString('$merchantUrl = $legacyMerchantUrl;', $source);
        Assert::stringContainsString('$url = $merchantUrl;', $source);

        if (str_contains($source, '$url = $sifMerchantUrl !== \'\' ? $sifMerchantUrl : $legacyMerchantUrl;')) {
            Assert::fail('SIF callback URL alone must not activate the course cutover.');
        }
    }

    public function testCheckoutRequiresConfiguredHttpsRedsysGateway(): void
    {
        $source = $this->read(
            'codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php'
        );

        Assert::stringContainsString("getenv('REDSYS_GATEWAY_URL')", $source);
        Assert::stringContainsString('REDSYS_GATEWAY_URL_NOT_CONFIGURED', $source);
        Assert::stringContainsString('REDSYS_GATEWAY_URL_MUST_USE_HTTPS', $source);
        Assert::stringContainsString("getenv('REDSYS_TERMINAL')", $source);
        Assert::stringContainsString('REDSYS_TERMINAL_NOT_CONFIGURED', $source);
        Assert::stringContainsString('htmlspecialchars($gatewayUrl', $source);

        $gatewayGuard = strpos($source, 'REDSYS_GATEWAY_URL_NOT_CONFIGURED');
        $keyGuard = strpos($source, 'REDSYS_MERCHANT_KEY_NOT_CONFIGURED');
        $intentClient = strpos($source, 'SifRedsysCourseIntentClient.php');
        Assert::same(true, $gatewayGuard !== false && $intentClient !== false && $gatewayGuard < $intentClient);
        Assert::same(true, $keyGuard !== false && $intentClient !== false && $keyGuard < $intentClient);

        if (preg_match('/<form[^>]+action=[\"\']https:\/\/sis(?:-t)?\.redsys\.es/i', $source) === 1) {
            Assert::fail('Redsys gateway must not be hardcoded in the candidate checkout.');
        }
    }

    public function testMerchantUrlCarriesNoUnsignedFunctionalContext(): void
    {
        foreach ([
            'web/pagina_efectuar_pagament_automatic.php',
            'codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php',
        ] as $relativePath) {
            $source = $this->read($relativePath);
            Assert::stringContainsString('DS_MERCHANT_MERCHANTDATA', $source);
            Assert::stringContainsString("'UC014I' . (int) \$idPag", $source);

            if (preg_match('/MERCHANTURL[^\n]*\?(?:idPag|codiCurs|dni|order|frac|import)=/i', $source) === 1
                || str_contains($source, 'doit.php?idPag=')
                || str_contains($source, 'realitzaPagamentAutomatic.php?idPag=')
            ) {
                Assert::fail('MerchantURL must not carry unsigned UC-014 functional context.');
            }
        }

        $actual = $this->read('web/pagina_efectuar_pagament_automatic.php');
        if (str_contains($actual, 'respostaOkPagamentAutomatic.php?email=')
            || str_contains($actual, 'respostaKoPagamentAutomatic.php?email=')
        ) {
            Assert::fail('Browser return URLs must not expose participant email.');
        }

        $candidate = $this->read('codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php');
        if (str_contains($candidate, "'email' => \$email")) {
            Assert::fail('Candidate browser return query must not contain email.');
        }
    }


    public function testCandidateCheckoutStopsBeforeCreatingIntentDuringDrain(): void
    {
        $source = $this->read(
            'codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php'
        );

        Assert::stringContainsString('SIF_REDSYS_COURSE_CUTOVER_ENABLED', $source);
        Assert::stringContainsString('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED', $source);
        Assert::stringContainsString('http_response_code(503)', $source);

        $guard = strpos($source, 'if ($courseCutoverEnabled && !$legacyDrainConfirmed)');
        $client = strpos($source, 'SifRedsysCourseIntentClient.php');
        Assert::same(true, $guard !== false && $client !== false && $guard < $client);
    }

    public function testCandidateCheckoutUsesEnvironmentSpecificCallbackAndReturnUrls(): void
    {
        $source = $this->read(
            'codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php'
        );

        Assert::stringContainsString("getenv('SIF_REDSYS_LEGACY_CALLBACK_URL')", $source);
        Assert::stringContainsString("getenv('SIF_REDSYS_RETURN_BASE_URL')", $source);
        Assert::stringContainsString("getenv('SIF_REDSYS_EXPECTED_PAY_HOST')", $source);
        Assert::stringContainsString('SIF_REDSYS_LEGACY_CALLBACK_URL_NOT_CONFIGURED', $source);
        Assert::stringContainsString('SIF_REDSYS_RETURN_BASE_URL_NOT_CONFIGURED', $source);
        Assert::stringContainsString('SIF_REDSYS_EXPECTED_PAY_HOST_NOT_CONFIGURED', $source);
        Assert::stringContainsString('SIF_REDSYS_RETURN_BASE_URL_HOST_MISMATCH', $source);
        Assert::stringContainsString('SIF_REDSYS_CALLBACK_URL_HOST_MISMATCH', $source);
        Assert::stringContainsString('SIF_REDSYS_LEGACY_CALLBACK_URL_HOST_MISMATCH', $source);

        $configGuard = strpos($source, 'SIF_REDSYS_EXPECTED_PAY_HOST_NOT_CONFIGURED');
        $client = strpos($source, 'SifRedsysCourseIntentClient.php');
        Assert::same(true, $configGuard !== false && $client !== false && $configGuard < $client);

        if (str_contains($source, 'https://pay.prisma.cat/doit.php')
            || str_contains($source, 'https://pay.prisma.cat/respostaOkPagamentAutomatic.php')
            || str_contains($source, 'https://pay.prisma.cat/respostaKoPagamentAutomatic.php')
        ) {
            Assert::fail('Candidate checkout must not hardcode production callback/return URLs.');
        }
    }


    public function testCandidateNormalModeDoesNotCreateSifIntent(): void
    {
        $source = $this->read(
            'codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php'
        );

        $cutoverBranch = strpos($source, 'if ($courseCutoverEnabled) {');
        $client = strpos($source, "SifRedsysCourseIntentClient.php");
        $legacyOrder = strpos($source, 'random_int(100000000000, 999999999999)');

        Assert::same(true, $cutoverBranch !== false);
        Assert::same(true, $client !== false && $cutoverBranch < $client);
        Assert::same(true, $legacyOrder !== false && $client < $legacyOrder);
        Assert::stringContainsString('// NORMAL = legacy pur.', $source);
    }

    public function testInternalSifClientsRequireHttpsAtRuntime(): void
    {
        foreach ([
            'codi-drive/pay-prisma-cat-canvis-verifactu/SifRedsysCourseIntentClient.php',
            'codi-drive/pay-prisma-cat-canvis-verifactu/SifRedsysCourseStatusClient.php',
        ] as $relativePath) {
            $source = $this->read($relativePath);
            Assert::stringContainsString("str_starts_with(\$baseUrl, 'https://')", $source);
            Assert::stringContainsString('CURLOPT_SSL_VERIFYPEER => true', $source);
            Assert::stringContainsString('CURLOPT_SSL_VERIFYHOST => 2', $source);
        }
    }

    public function testLegacyCallbacksFailClosedBeforeAnyDependencyOrSideEffectDuringCutover(): void
    {
        foreach ([
            'codi-drive/pay-prisma-cat-canvis-verifactu/doit.php',
            'codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentAutomatic.php',
        ] as $relativePath) {
            $source = $this->read($relativePath);

            Assert::stringContainsString('SIF_REDSYS_COURSE_CUTOVER_ENABLED', $source);
            Assert::stringContainsString('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED', $source);
            Assert::stringContainsString('if ($courseCutoverEnabled && $legacyDrainConfirmed)', $source);
            Assert::stringContainsString('http_response_code(410)', $source);
            Assert::stringContainsString('Callback legacy de curs retirat', $source);

            $guard = strpos($source, 'SIF_REDSYS_COURSE_CUTOVER_ENABLED');
            $firstInclude = strpos($source, 'include(');
            $firstRequire = strpos($source, 'require');

            Assert::same(true, $guard !== false);
            Assert::same(true, $firstInclude !== false || $firstRequire !== false);

            $firstDependency = $firstInclude;
            if ($firstDependency === false || ($firstRequire !== false && $firstRequire < $firstDependency)) {
                $firstDependency = $firstRequire;
            }

            Assert::same(true, $guard < $firstDependency);
        }
    }

    public function testActualCheckoutStopsCreatingLegacySessionsDuringDrain(): void
    {
        $source = $this->read(
            'web/pagina_efectuar_pagament_automatic.php'
        );

        Assert::stringContainsString('SIF_REDSYS_COURSE_CUTOVER_ENABLED', $source);
        Assert::stringContainsString('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED', $source);
        Assert::stringContainsString('http_response_code(503)', $source);
        Assert::stringContainsString('if ($courseCutoverEnabled && !$legacyDrainConfirmed)', $source);
        Assert::stringContainsString('$useSifCourseCheckout = $courseCutoverEnabled && $legacyDrainConfirmed;', $source);
        Assert::stringContainsString('if (!$courseCutoverEnabled && $legacyDrainConfirmed)', $source);
        Assert::stringContainsString("\$order = (string) \$sifCourseIntent['ds_order'];", $source);
        Assert::stringContainsString("} else {\n         \$order = (string) random_int", str_replace("\r\n", "\n", $source));

        $guard = strpos($source, 'SIF_REDSYS_COURSE_CUTOVER_ENABLED');
        $gate = strpos($source, 'JasomNovicePaymentGate.php');
        Assert::same(true, $guard !== false && $gate !== false && $guard < $gate);
    }

    public function testCutoverCanBeRolledBackByDisablingSingleFlagBeforePermanentLegacyRemoval(): void
    {
        $checkout = $this->read(
            'codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php'
        );

        $cutoverBlock = strstr($checkout, 'if ($courseCutoverEnabled) {');
        if ($cutoverBlock === false) {
            Assert::fail('Course cutover block not found');
        }

        Assert::stringContainsString('} else {', $cutoverBlock);
        Assert::stringContainsString('$merchantUrl = $sifMerchantUrl;', $cutoverBlock);
        Assert::stringContainsString('$merchantUrl = $legacyMerchantUrl;', $cutoverBlock);
        Assert::stringContainsString('$url = $merchantUrl;', $cutoverBlock);
    }

    private function read(string $relativePath): string
    {
        $path = dirname(__DIR__, 3) . '/' . $relativePath;
        if (str_starts_with($relativePath, 'web/')) {
            require_once dirname(__DIR__, 2) . '/src/Service/PayCheckoutIncludeAudit.php';
            $path = \Prisma\Sif\Service\PayCheckoutIncludeAudit::sourcePath(dirname(__DIR__, 3) . '/web', substr($relativePath, 4));
        }
        $content = file_get_contents($path);
        if ($content === false) {
            Assert::fail('Could not read ' . $relativePath);
        }

        return $content;
    }
}
