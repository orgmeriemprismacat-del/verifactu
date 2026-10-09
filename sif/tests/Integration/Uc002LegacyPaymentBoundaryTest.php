<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class Uc002LegacyPaymentBoundaryTest
{
    public function testPaymentScreenUsesJsonPostAndSifMutationBoundary(): void
    {
        $root = dirname(__DIR__, 3);
        $js = file_get_contents($root . '/codi-drive/intranet-actual/js/alumnes-pagaments.js');
        $endpoint = file_get_contents(
            $root . '/codi-drive/intranet-actual/ajax/alumnes/efectuarPagament.php'
        );

        if (!is_string($js) || !is_string($endpoint)) {
            Assert::fail('Could not load UC-002 payment boundary');
        }

        Assert::stringContainsString(
            'sifAjaxJson(path + "alumnes/efectuarPagament.php", payload)',
            $js
        );
        Assert::stringContainsString(
            'contentType: "application/json; charset=utf-8"',
            $js
        );
        Assert::stringContainsString('function sifTodayLocal()', $js);
        Assert::stringContainsString('const today = sifTodayLocal();', $js);
        Assert::same(false, str_contains($js, 'toISOString().slice(0, 10)'));

        $workspace = file_get_contents(
            $root . '/codi-drive/intranet-actual/SifPaymentWorkspace.php'
        );
        Assert::stringContainsString("getenv('SIF_BUSINESS_TIMEZONE')", $workspace);
        Assert::stringContainsString("'Europe/Madrid'", $workspace);
        Assert::stringContainsString(
            'Factura SIF existent: SÍ',
            $js
        );
        Assert::stringContainsString(
            'Emesa abans del cobrament:',
            $js
        );
        Assert::stringContainsString(
            'SifPaymentWorkspace::projectInvoiceView',
            $endpoint
        );
        Assert::stringContainsString(
            "'source_type' => 'REGAL'",
            file_get_contents($root . '/codi-drive/intranet-actual/ajax/alumnes/buscarInfomacioPagament.php')
        );
        Assert::stringContainsString(
            'registerPayment(',
            $endpoint
        );
        Assert::stringContainsString(
            'issueInvoiceWithPayment(',
            $endpoint
        );
        Assert::stringContainsString(
            'applyCredit(',
            $endpoint
        );
        Assert::same(false, str_contains($endpoint, '$intranetObject->efectuarPagament'));
        Assert::same(false, str_contains($endpoint, '$_GET'));
        Assert::same(false, str_contains($js, 'efactPagament'));
    }

    public function testPaymentWorkspaceRequiresSessionCsrfForEveryJsonRequest(): void
    {
        $root = dirname(__DIR__, 3);
        $page = file_get_contents(
            $root . '/codi-drive/intranet-actual/alumnes-pagaments.php'
        );
        $js = file_get_contents(
            $root . '/codi-drive/intranet-actual/js/alumnes-pagaments.js'
        );
        $endpoint = file_get_contents(
            $root . '/codi-drive/intranet-actual/ajax/alumnes/efectuarPagament.php'
        );

        if (!is_string($page) || !is_string($js) || !is_string($endpoint)) {
            Assert::fail('Could not load UC-002 CSRF payment boundary');
        }

        Assert::stringContainsString('csrf_alumnes_pagaments', $page);
        Assert::stringContainsString('random_bytes(32)', $page);
        Assert::stringContainsString('csrf-token-alumnes-pagaments', $page);

        Assert::stringContainsString('function sifCsrfToken()', $js);
        Assert::stringContainsString('"X-Requested-With": "XMLHttpRequest"', $js);
        Assert::stringContainsString('"X-CSRF-Token": csrfToken', $js);

        Assert::stringContainsString("HTTP_X_CSRF_TOKEN", $endpoint);
        Assert::stringContainsString("csrf_alumnes_pagaments", $endpoint);
        Assert::stringContainsString('hash_equals($csrfSession, $csrfReceived)', $endpoint);

        $authorization = strpos($endpoint, 'LegacyInvoiceMutationAuthorization::assertCanEdit');
        $csrf = strpos($endpoint, 'HTTP_X_CSRF_TOKEN');
        $register = strpos($endpoint, 'registerPayment(');
        Assert::same(
            true,
            $authorization !== false && $csrf !== false && $register !== false
                && $authorization < $csrf && $csrf < $register
        );
    }

    public function testTpvReconciliationRequiresWorkspaceCsrfBeforeSifAction(): void
    {
        $root = dirname(__DIR__, 3);
        $js = file_get_contents($root . '/codi-drive/intranet-actual/js/alumnes-pagaments.js');
        $endpoint = file_get_contents(
            $root . '/codi-drive/intranet-actual/ajax/alumnes/analitzarFitxerTPV.php'
        );

        if (!is_string($js) || !is_string($endpoint)) {
            Assert::fail('Could not load TPV reconciliation CSRF boundary');
        }

        Assert::stringContainsString('alumnes/analitzarFitxerTPV.php', $js);
        Assert::stringContainsString('const csrfToken = sifCsrfToken();', $js);
        Assert::stringContainsString('"X-Requested-With": "XMLHttpRequest"', $js);
        Assert::stringContainsString('"X-CSRF-Token": csrfToken', $js);

        Assert::stringContainsString('HTTP_X_CSRF_TOKEN', $endpoint);
        Assert::stringContainsString('csrf_alumnes_pagaments', $endpoint);
        Assert::stringContainsString('hash_equals($csrfSession, $csrfReceived)', $endpoint);
        Assert::stringContainsString('reconcileTpvFile(', $endpoint);

        $authorization = strpos($endpoint, 'LegacyInvoiceMutationAuthorization::assertCanEdit');
        $csrf = strpos($endpoint, 'HTTP_X_CSRF_TOKEN');
        $reconcile = strpos($endpoint, 'reconcileTpvFile(');
        Assert::same(
            true,
            $authorization !== false && $csrf !== false && $reconcile !== false
                && $authorization < $csrf && $csrf < $reconcile
        );
    }

    public function testLegacyGetPaymentMutationEndpointsAreRetiredBeforeDependencies(): void
    {
        $root = dirname(__DIR__, 3);

        foreach ([
            'guardarDadesPagament_ConsultaInformacio.php',
            'guardarEnviarDadesPagament_ConsultaInformacio.php',
        ] as $file) {
            $source = file_get_contents(
                $root . '/codi-drive/intranet-actual/ajax/alumnes/' . $file
            );
            if (!is_string($source)) {
                Assert::fail('Could not load retired legacy payment endpoint ' . $file);
            }

            Assert::stringContainsString('http_response_code(410)', $source);
            Assert::stringContainsString('mutation_performed', $source);
            Assert::stringContainsString('/alumnes/pagaments/', $source);
            Assert::same(false, str_contains($source, '$_GET'));
            Assert::same(false, str_contains($source, 'guardarDadesPagament_modalsresultatCerca'));
            Assert::same(false, str_contains($source, 'enviarNotificacioObsPagament_modalsresultatCerca'));
            Assert::same(false, str_contains($source, 'ConnexioWeb.php'));
            Assert::same(false, str_contains($source, 'session_start'));
        }
    }

    public function testPaymentReadContextAuthorizesThePaymentsPage(): void
    {
        $root = dirname(__DIR__, 3);
        $context = file_get_contents(
            $root . '/codi-drive/intranet-actual/LegacyInvoiceReadContext.php'
        );
        $search = file_get_contents(
            $root . '/codi-drive/intranet-actual/ajax/alumnes/buscarInfomacioPagament.php'
        );
        $detail = file_get_contents(
            $root . '/codi-drive/intranet-actual/ajax/alumnes/mostrarModalInfoPag.php'
        );

        if (!is_string($context) || !is_string($search) || !is_string($detail)) {
            Assert::fail('Could not load UC-002 payment read authorization contract');
        }

        Assert::stringContainsString(
            "public static function open(string \$page = '/alumnes/factura/')",
            $context
        );
        Assert::stringContainsString(
            'LegacyInvoiceReadAuthorization::assertCanView($user, $page)',
            $context
        );
        Assert::stringContainsString(
            "LegacyInvoiceReadContext::open('/alumnes/pagaments/')",
            $search
        );
        Assert::stringContainsString(
            "LegacyInvoiceReadContext::open('/alumnes/pagaments/')",
            $detail
        );
    }

    public function testExistingInvoiceIsReloadedBeforeEveryPaymentMutation(): void
    {
        $root = dirname(__DIR__, 3);
        $endpoint = file_get_contents(
            $root . '/codi-drive/intranet-actual/ajax/alumnes/efectuarPagament.php'
        );

        if (!is_string($endpoint)) {
            Assert::fail('Could not load UC-002 payment endpoint');
        }

        Assert::stringContainsString(
            "LegacyInvoiceReadContext::open('/alumnes/pagaments/')",
            $endpoint
        );
        Assert::stringContainsString(
            'LegacyInvoiceMutationAuthorization::assertSameOrigin()',
            $endpoint
        );
        Assert::stringContainsString(
            "LegacyInvoiceMutationAuthorization::assertCanEdit",
            $endpoint
        );
        Assert::stringContainsString(
            '$view = $client->viewInvoice',
            $endpoint
        );
        Assert::stringContainsString(
            "ROUTE_UC104",
            file_get_contents($root . '/codi-drive/intranet-actual/SifPaymentWorkspace.php')
        );
        Assert::stringContainsString(
            "ROUTE_UC105",
            file_get_contents($root . '/codi-drive/intranet-actual/SifPaymentWorkspace.php')
        );
        Assert::stringContainsString(
            "RECONCILIATION_REQUIRED",
            file_get_contents($root . '/codi-drive/intranet-actual/SifPaymentWorkspace.php')
        );
    }

    public function testInvoiceBeforePaymentCannotCreateAnotherInvoice(): void
    {
        $root = dirname(__DIR__, 3);
        $workspace = file_get_contents(
            $root . '/codi-drive/intranet-actual/SifPaymentWorkspace.php'
        );
        $endpoint = file_get_contents(
            $root . '/codi-drive/intranet-actual/ajax/alumnes/efectuarPagament.php'
        );

        if (!is_string($workspace) || !is_string($endpoint)) {
            Assert::fail('Could not load payment workspace');
        }

        Assert::stringContainsString(
            "'invoice_before_payment'",
            $workspace
        );
        Assert::stringContainsString(
            "if (\$action === 'ISSUE_AND_PAY')",
            $endpoint
        );
        Assert::stringContainsString(
            "'no_sif_invoice_confirmed'",
            $endpoint
        );
        Assert::stringContainsString(
            "'resolution' => 'INVOICE_ISSUED_WITH_INITIAL_PAYMENT'",
            $endpoint
        );
    }

    public function testTpvAnalysisOnlyReconcilesAndNeverCreatesMoneyMovements(): void
    {
        $root = dirname(__DIR__, 3);
        $endpoint = file_get_contents(
            $root . '/codi-drive/intranet-actual/ajax/alumnes/analitzarFitxerTPV.php'
        );

        if (!is_string($endpoint)) {
            Assert::fail('Could not load TPV reconciliation endpoint');
        }

        Assert::stringContainsString('reconcileTpvFile(', $endpoint);
        Assert::stringContainsString("'creates_payments' => false", $endpoint);
        Assert::stringContainsString("'creates_invoices' => false", $endpoint);
        Assert::same(false, str_contains($endpoint, 'analisis-fitxer.txt'));
        Assert::same(false, str_contains($endpoint, 'INSERT INTO factures'));
        Assert::same(false, str_contains($endpoint, 'efectuarPagament'));
    }

    public function testCurrentAndVerifactuCopiesKeepTheSamePaymentMutationBoundary(): void
    {
        $root = dirname(__DIR__, 3);
        $current = file_get_contents(
            $root . '/codi-drive/intranet-actual/ajax/alumnes/efectuarPagament.php'
        );
        $verifactu = file_get_contents(
            $root . '/codi-drive/intranet-nova-canvis-verifactu/ajax/alumnes/efectuarPagament.php'
        );

        if (!is_string($current) || !is_string($verifactu)) {
            Assert::fail('Could not load both UC-002 endpoint copies');
        }

        Assert::same($current, $verifactu);
    }
}
