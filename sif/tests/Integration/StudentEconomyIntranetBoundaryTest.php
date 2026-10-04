<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class StudentEconomyIntranetBoundaryTest
{
    public function testStudentPageLoadsCanonicalEconomyUiOnlyBehindExplicitFlag(): void
    {
        $root = dirname(__DIR__, 3);
        $page = (string) file_get_contents(
            $root . '/codi-drive/intranet-actual/alumnes-mostrar-alumne.php'
        );

        Assert::stringContainsString('SIF_UC042_ECONOMY_UI_ENABLED', $page);
        Assert::stringContainsString('alumnes-mostrar-alumne-economia-sif.js', $page);
    }

    public function testEconomyUiQueriesSifAndBlocksLegacyEconomicEditing(): void
    {
        $root = dirname(__DIR__, 3);
        $javascript = (string) file_get_contents(
            $root . '/codi-drive/intranet-actual/js/alumnes-mostrar-alumne-economia-sif.js'
        );

        Assert::stringContainsString('/ajax/alumnes/sifEconomiaAlumne.php', $javascript);
        Assert::stringContainsString('#dades-pagament .editar-apartat', $javascript);
        Assert::stringContainsString('#dades-pagament .save-result', $javascript);
        Assert::stringContainsString('#dades-pagament .send-result', $javascript);
        Assert::stringContainsString('.cns-factura', $javascript);
        Assert::stringContainsString('CANÒNIC SIF', $javascript);
        Assert::stringContainsString(
            'No es fa fallback a A_PAGAR/PAGAMENT/IDPAG com a veritat econòmica.',
            $javascript
        );

        foreach ([
            'guardarDadesPagament_ConsultaInformacio.php',
            'guardarEnviarDadesPagament_ConsultaInformacio.php',
            'efectuarPagament.php',
        ] as $legacyMutation) {
            if (str_contains($javascript, $legacyMutation)) {
                Assert::fail(
                    'UC-042 canonical economy UI must not call legacy economic mutation: ' .
                    $legacyMutation
                );
            }
        }
    }

    public function testIntranetProxyUsesAuthenticatedSessionAndSignedSifClient(): void
    {
        $root = dirname(__DIR__, 3);
        $proxy = (string) file_get_contents(
            $root . '/codi-drive/intranet-actual/ajax/alumnes/sifEconomiaAlumne.php'
        );
        $client = (string) file_get_contents(
            $root . '/codi-drive/intranet-actual/SifInternalApiClient.php'
        );

        Assert::stringContainsString("REQUEST_METHOD", $proxy);
        Assert::stringContainsString("!== 'POST'", $proxy);
        Assert::stringContainsString('LegacyInvoiceReadContext::open()', $proxy);
        Assert::stringContainsString(
            'LegacyInvoiceMutationAuthorization::assertSameOrigin()',
            $proxy
        );
        Assert::stringContainsString('SifAuthenticatedActor::fromUser', $proxy);
        Assert::stringContainsString('viewStudentEconomy', $proxy);
        Assert::stringContainsString('SIF_UC042_ECONOMY_UI_ENABLED', $proxy);

        Assert::stringContainsString('SIF_STUDENT_ECONOMY_API_URL', $client);
        Assert::stringContainsString(
            'SIF_INTERNAL_STUDENT_ECONOMY_SIGNED_PATH',
            $client
        );
        Assert::stringContainsString('/api/students/economy.php', $client);
        Assert::stringContainsString('requestTo(', $client);
        Assert::stringContainsString("hash_hmac('sha256'", $client);
    }

    public function testSifEndpointAndServiceAreReadOnlyAndUseCanonicalEconomicTables(): void
    {
        $root = dirname(__DIR__, 3);
        $endpoint = (string) file_get_contents(
            $root . '/sif/public/api/students/economy.php'
        );
        $service = (string) file_get_contents(
            $root . '/sif/src/Service/StudentEconomyQueryService.php'
        );
        $repository = (string) file_get_contents(
            $root . '/sif/src/Repository/StudentEconomyReadRepository.php'
        );

        Assert::stringContainsString('InternalApiAuthenticator', $endpoint);
        Assert::stringContainsString('StudentEconomyQueryService', $endpoint);
        Assert::stringContainsString('StudentEconomyReadRepository', $endpoint);
        Assert::stringContainsString("\$action !== 'view'", $endpoint);

        Assert::stringContainsString('read_only', $service);
        Assert::stringContainsString('UC042-SIF-ECONOMY-V1', $service);
        Assert::stringContainsString('legacy_enrollment_fields_are_not_economic_truth', $service);
        Assert::stringContainsString('payment_transaction', $service);
        Assert::stringContainsString('payment_allocation', $service);
        Assert::stringContainsString('enrollment_fund_movement', $service);
        Assert::stringContainsString('credit_balance', $service);

        foreach ([
            'payment_transaction',
            'payment_allocation',
            'enrollment_fund_movement',
            'credit_balance',
            'factura_rectificacio',
            'factura_documents',
            'errors_verifactu',
        ] as $table) {
            Assert::stringContainsString($table, $repository);
        }

        foreach (['UPDATE ', 'DELETE FROM ', 'INSERT INTO '] as $mutation) {
            if (stripos($service, $mutation) !== false) {
                Assert::fail('Student economy query service must remain read-only');
            }
            if (stripos($repository, $mutation) !== false) {
                Assert::fail('Student economy read repository must remain read-only');
            }
        }
    }
}
