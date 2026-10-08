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
            'codi-drive/web-actual/pagina_efectuar_pagament_automatic.php',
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

        $actual = $this->read('codi-drive/web-actual/pagina_efectuar_pagament_automatic.php');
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
            'codi-drive/web-actual/pagina_efectuar_pagament_automatic.php'
        );

        Assert::stringContainsString('SIF_REDSYS_COURSE_CUTOVER_ENABLED', $source);
        Assert::stringContainsString('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED', $source);
        Assert::stringContainsString('http_response_code(503)', $source);
        Assert::stringContainsString('http_response_code(410)', $source);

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

    public function testInvalidCutoverPhaseFailsClosedBeforeDependencies(): void
    {
        foreach ([
            'codi-drive/web-actual/pagina_efectuar_pagament_automatic.php',
            'codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php',
            'codi-drive/web-actual/realitzaPagamentAutomatic.php',
            'codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentAutomatic.php',
            'codi-drive/pay-prisma-cat-canvis-verifactu/doit.php',
        ] as $relativePath) {
            $source = $this->read($relativePath);
            Assert::stringContainsString('if (!$courseCutoverEnabled && $legacyDrainConfirmed)', $source);

            $invalidGuard = strpos($source, 'if (!$courseCutoverEnabled && $legacyDrainConfirmed)');
            $firstInclude = strpos($source, 'include(');
            $firstRequire = strpos($source, 'require_once');

            $firstDependency = $firstInclude;
            if ($firstDependency === false || ($firstRequire !== false && $firstRequire < $firstDependency)) {
                $firstDependency = $firstRequire;
            }

            Assert::same(true, $invalidGuard !== false);
            Assert::same(true, $firstDependency === false || $invalidGuard < $firstDependency);
        }
    }

    public function testCourseCheckoutRequiresSignedIdpagAndEnrollmentIdentity(): void
    {
        foreach ([
            'codi-drive/web-actual/pagina_efectuar_pagament_automatic.php',
            'codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php',
        ] as $relativePath) {
            $source = $this->read($relativePath);
            Assert::stringContainsString('CourseCheckoutToken::verify', $source);
            Assert::stringContainsString("\$_POST['checkout_token']", $source);
            Assert::stringContainsString("\$checkoutIdentity['idpag']", $source);
            Assert::stringContainsString("\$checkoutIdentity['enrollment_id']", $source);

            $tokenGuard = strpos($source, 'CourseCheckoutToken::verify');
            $gate = strpos($source, 'JasomNovicePaymentGate::assertCanPrepare');
            Assert::same(true, $tokenGuard !== false && $gate !== false && $tokenGuard < $gate);
        }

        foreach ([
            'codi-drive/web-actual/PagamentCursAutomatic.php',
            'codi-drive/pay-prisma-cat-canvis-verifactu/PagamentCursAutomatic.php',
        ] as $relativePath) {
            $source = $this->read($relativePath);
            Assert::stringContainsString('CourseCheckoutToken::issue', $source);
            Assert::stringContainsString("name='checkout_token'", $source);
            Assert::stringContainsString("getenv('UC014_COURSE_CHECKOUT_URL')", $source);
            Assert::stringContainsString("getenv('SIF_REDSYS_EXPECTED_PAY_HOST')", $source);
        }
    }

    public function testCandidateGatewayHostMustMatchEnvironmentConfiguration(): void
    {
        $source = $this->read(
            'codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php'
        );

        Assert::stringContainsString("getenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST')", $source);
        Assert::stringContainsString('SIF_REDSYS_EXPECTED_GATEWAY_HOST_NOT_CONFIGURED', $source);
        Assert::stringContainsString('REDSYS_GATEWAY_URL_HOST_MISMATCH', $source);
        Assert::stringContainsString('hash_equals($expectedGatewayHost, $gatewayHost)', $source);
    }

    public function testCandidateCourseViewInitializesNoviceFlagInsteadOfComparingIt(): void
    {
        $source = $this->read(
            'codi-drive/pay-prisma-cat-canvis-verifactu/PagamentCursAutomatic.php'
        );

        Assert::stringContainsString('$recentTitulat = 0;', $source);
        Assert::same(false, str_contains($source, '$recentTitulat == 0;'));
    }

    public function testCourseDescriptionUsesServerValidatedTitleInsteadOfBrowserPost(): void
    {
        foreach ([
            'codi-drive/web-actual/pagina_efectuar_pagament_automatic.php',
            'codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_automatic.php',
        ] as $relativePath) {
            $source = $this->read($relativePath);
            Assert::stringContainsString("\$validatedCheckout['course_title']", $source);
            Assert::same(false, str_contains($source, "\$_POST['titol']"));
        }

        foreach ([
            'codi-drive/web-actual/inc/JasomNovicePaymentGate.php',
            'codi-drive/pay-prisma-cat-canvis-verifactu/inc/JasomNovicePaymentGate.php',
        ] as $relativePath) {
            $source = $this->read($relativePath);
            Assert::stringContainsString('c.NOM_CURS', $source);
            Assert::stringContainsString("'course_title' => \$courseTitle", $source);
        }
    }

    public function testLegacyAuthorizedCallbacksSerializeDeduplicateAndDeferMailUntilAfterCommit(): void
    {
        foreach ([
            'codi-drive/web-actual/realitzaPagamentAutomatic.php',
            'codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentAutomatic.php',
            'codi-drive/pay-prisma-cat-canvis-verifactu/doit.php',
        ] as $relativePath) {
            $source = $this->read($relativePath);

            Assert::stringContainsString(
                "'uc014_redsys_legacy_course_callback'",
                $source
            );
            Assert::stringContainsString('reserveNamedLock($legacyCallbackLockName, 30)', $source);
            Assert::stringContainsString(
                'SELECT num_comanda FROM factures WHERE num_comanda=? LIMIT 1',
                $source
            );
            Assert::stringContainsString('beginTransaction()', $source);
            Assert::stringContainsString('commitTransaction()', $source);
            Assert::stringContainsString('rollbackTransaction()', $source);
            Assert::stringContainsString('releaseNamedLock($legacyCallbackLockName)', $source);
            Assert::stringContainsString('$legacyPostCommitActions[] = static function', $source);
            Assert::stringContainsString('foreach ($legacyPostCommitActions as $legacyPostCommitAction)', $source);

            $lock = strpos($source, 'reserveNamedLock($legacyCallbackLockName, 30)');
            $dedupe = strpos($source, 'SELECT num_comanda FROM factures WHERE num_comanda=? LIMIT 1');
            $begin = strpos($source, 'beginTransaction()');
            $invoice = strpos($source, 'INSERT INTO factures');
            $commit = strpos($source, 'commitTransaction()');
            $release = strpos($source, 'releaseNamedLock($legacyCallbackLockName)', $commit === false ? 0 : $commit);
            $postCommitMail = strpos($source, 'foreach ($legacyPostCommitActions as $legacyPostCommitAction)');

            Assert::same(true, $lock !== false && $dedupe !== false && $lock < $dedupe);
            Assert::same(true, $begin !== false && $dedupe < $begin);
            Assert::same(true, $invoice !== false && $begin < $invoice);
            Assert::same(true, $commit !== false && $invoice < $commit);
            Assert::same(true, $release !== false && $commit < $release);
            Assert::same(true, $postCommitMail !== false && $release < $postCommitMail);
        }

        $candidateConnection = $this->read(
            'codi-drive/pay-prisma-cat-canvis-verifactu/ConnexioBBDD_PreparedStatment.php'
        );
        Assert::stringContainsString('begin_transaction()', $candidateConnection);
        Assert::stringContainsString('commit()', $candidateConnection);
        Assert::stringContainsString('rollback()', $candidateConnection);
        Assert::stringContainsString('SELECT GET_LOCK(?, ?)', $candidateConnection);
        Assert::stringContainsString('SELECT RELEASE_LOCK(?)', $candidateConnection);
    }

    public function testLegacyCallbacksOnlyIssueHardenedRetryLinks(): void
    {
        foreach ([
            'codi-drive/web-actual/realitzaPagamentAutomatic.php',
            'codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentAutomatic.php',
            'codi-drive/pay-prisma-cat-canvis-verifactu/doit.php',
        ] as $relativePath) {
            $source = $this->read($relativePath);
            Assert::stringContainsString('LegacyPaymentToken::issue', $source);
            Assert::same(false, str_contains($source, '$cipher = "AES-128-CBC";'));
            Assert::same(false, str_contains($source, 'openssl_encrypt($idPag'));
        }

        $webHelper = $this->read('codi-drive/web-actual/inc/LegacyPaymentToken.php');
        $bridgeHelper = $this->read(
            'codi-drive/pay-prisma-cat-canvis-verifactu/inc/LegacyPaymentToken.php'
        );
        Assert::same($webHelper, $bridgeHelper);
    }

    public function testCourseProcessorsWireInvoiceBeforePaymentCoverageAndPaymentService(): void
    {
        foreach ([
            'sif/scripts/process-redsys-callback-queue.php',
            'sif/scripts/process-redsys-course.php',
        ] as $relativePath) {
            $source = $this->read($relativePath);
            Assert::stringContainsString('InvoiceBeforePaymentCoverageRepository', $source);
            Assert::stringContainsString('PaymentService', $source);
            Assert::stringContainsString('$beforePaymentCoverage', $source);
            Assert::stringContainsString('$paymentService', $source);
            Assert::stringContainsString('new RedsysCourseInvoiceService(', $source);

            $handler = strpos($source, 'new RedsysCourseInvoiceService(');
            $coverage = strpos($source, '$beforePaymentCoverage', $handler === false ? 0 : $handler);
            $payments = strpos($source, '$paymentService', $handler === false ? 0 : $handler);
            Assert::same(true, $handler !== false && $coverage !== false && $payments !== false);
        }

        $service = $this->read('sif/src/Service/RedsysCourseInvoiceService.php');
        Assert::stringContainsString('findCoveredInvoice(', $service);
        Assert::stringContainsString('registerPayment($payment)', $service);
        Assert::stringContainsString("'invoice_before_payment_reused' => true", $service);
    }

    private function read(string $relativePath): string
    {
        $path = dirname(__DIR__, 3) . '/' . $relativePath;
        $content = file_get_contents($path);
        if ($content === false) {
            Assert::fail('Could not read ' . $relativePath);
        }

        return $content;
    }
}
