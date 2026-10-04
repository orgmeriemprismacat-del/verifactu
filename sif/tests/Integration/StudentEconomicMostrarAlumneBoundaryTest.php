<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class StudentEconomicMostrarAlumneBoundaryTest
{
    public function testMostrarAlumneUsesCanonicalStudentEconomicReadBoundary(): void
    {
        $root = dirname(__DIR__, 3);
        $page = (string) file_get_contents($root . '/codi-drive/intranet-actual/alumnes-mostrar-alumne.php');
        $ui = (string) file_get_contents($root . '/codi-drive/intranet-actual/js/alumnes-mostrar-alumne-economia-sif.js');
        $proxy = (string) file_get_contents($root . '/codi-drive/intranet-actual/ajax/alumnes/sifSituacioEconomica.php');
        $client = (string) file_get_contents($root . '/codi-drive/intranet-actual/SifInternalApiClient.php');
        $endpoint = (string) file_get_contents($root . '/sif/public/api/students/economics.php');

        Assert::stringContainsString('SIF_STUDENT_ECONOMIC_READ_ENABLED', $page);
        Assert::stringContainsString('alumnes-mostrar-alumne-economia-sif.js', $page);
        Assert::stringContainsString('/ajax/alumnes/sifSituacioEconomica.php', $ui);
        Assert::stringContainsString('CANÒNIC SIF', $ui);
        Assert::stringContainsString('A_PAGAR, PAGAMENT, IDPAG', $ui);
        Assert::same(false, str_contains($ui, 'routeInvoiceConsultationToSif'));
        Assert::same(false, str_contains($ui, '/alumnes/factura/#/uuid/'));
        Assert::stringContainsString('viewStudentEconomics', $proxy);
        Assert::stringContainsString('viewStudentEconomics', $client);
        Assert::stringContainsString('/api/students/economics.php', $client);
        Assert::stringContainsString('StudentEconomicReadService', $endpoint);
        Assert::stringContainsString('StudentEconomicReadRepository', $endpoint);

        foreach ([
            '/ajax/alumnes/sifEconomiaAlumne.php',
            '/api/students/economy.php',
            'StudentEconomyQueryService',
            'StudentEconomyReadRepository',
            'guardarDadesPagament_ConsultaInformacio.php',
            'guardarEnviarDadesPagament_ConsultaInformacio.php',
            'efectuarPagament.php',
        ] as $obsoleteOrLegacyMutation) {
            if (str_contains($ui, $obsoleteOrLegacyMutation)) {
                Assert::fail('UC-042 UI must not use obsolete or legacy economic mutation: ' . $obsoleteOrLegacyMutation);
            }
        }
    }
}
