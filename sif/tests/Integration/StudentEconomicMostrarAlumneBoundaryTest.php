<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class StudentEconomicMostrarAlumneBoundaryTest
{
    public function testCanonicalUc042EconomicUiFailsClosedAndKeepsUc007Separate(): void
    {
        $root = dirname(__DIR__, 3);
        $page = (string) file_get_contents(
            $root . '/codi-drive/intranet-actual/alumnes-mostrar-alumne.php'
        );
        $ui = (string) file_get_contents(
            $root . '/codi-drive/intranet-actual/js/alumnes-mostrar-alumne-economica-sif.js'
        );
        $mainJs = (string) file_get_contents(
            $root . '/codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js'
        );
        $proxy = (string) file_get_contents(
            $root . '/codi-drive/intranet-actual/ajax/alumnes/sifSituacioEconomica.php'
        );

        Assert::stringContainsString('SIF_UC042_ECONOMIC_UI_ENABLED', $page);
        Assert::stringContainsString('/js/alumnes-mostrar-alumne-economica-sif.js?ver=1.2', $page);
        Assert::same(false, str_contains($page, 'alumnes-mostrar-alumne-economia-sif.js'));

        Assert::stringContainsString('/ajax/alumnes/sifSituacioEconomica.php', $ui);
        Assert::stringContainsString('/ajax/alumnes/sifDocument.php', $ui);
        Assert::stringContainsString("'X-Requested-With': 'XMLHttpRequest'", $ui);
        Assert::stringContainsString('#dades-pagament .editar-apartat', $ui);
        Assert::stringContainsString('#dades-pagament .save-result', $ui);
        Assert::stringContainsString('#dades-pagament .send-result', $ui);
        Assert::stringContainsString("if (!edit)", $ui);
        Assert::same(
            false,
            str_contains($ui, "!edit || !document.getElementById('uc042-sif-economic-panel')"),
            'UC-042 must block before the SIF panel exists, including during loading/errors'
        );
        Assert::stringContainsString("response.resolution === 'FEATURE_DISABLED'", $ui);
        Assert::stringContainsString('fallback no canònic', $ui);

        foreach ([
            '/ajax/alumnes/sifEconomiaAlumne.php',
            '/api/students/economy.php',
            'guardarDadesPagament_ConsultaInformacio.php',
            'guardarEnviarDadesPagament_ConsultaInformacio.php',
            'efectuarPagament.php',
            'routeInvoiceConsultationToSif',
        ] as $obsoleteOrLegacyMutation) {
            if (str_contains($ui, $obsoleteOrLegacyMutation)) {
                Assert::fail('UC-042 UI must stay on the canonical read-only boundary: ' . $obsoleteOrLegacyMutation);
            }
        }

        Assert::stringContainsString('function uc007MostrarFacturaSifAlumne', $mainJs);
        Assert::stringContainsString('SIF_STUDENT_ECONOMIC_READ_ENABLED', $proxy);
        Assert::stringContainsString('viewStudentEconomics', $proxy);
    }
}
