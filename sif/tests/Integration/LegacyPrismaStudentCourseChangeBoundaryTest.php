<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class LegacyPrismaStudentCourseChangeBoundaryTest
{
    public function testCourseChangeUsesServerSideSourceAndPricing(): void
    {
        $source = $this->readEndpoint();
        Assert::stringContainsString('function loadLegacyCourseChangeSource(', $source);
        Assert::stringContainsString(
            'SELECT CURS, A_PAGAR, PAGAMENT, TIPUS_DESC, VALID_DESC, DNI, CORREU',
            $source
        );
        Assert::same(false, str_contains($source, "\$_POST['tipusDesc']"));
        Assert::same(false, str_contains($source, "\$_POST['validDesc']"));
        Assert::stringContainsString('resolveLegacyPrismaStudentCourseChangePrice(', $source);
    }

    public function testSifConfirmationOccursBeforeAcademicAdapter(): void
    {
        $source = $this->readEndpoint();
        $confirm = strpos($source, 'confirmCourseChange(');
        $statusGate = strpos($source, "$status !== 'ACADEMIC_PENDING'");
        $academic = strpos(
            $source,
            'realitzarCanviCurs_modalCanviCurs(',
            $statusGate !== false ? $statusGate : 0
        );
        $complete = strpos($source, 'completeCourseChangeAcademic(', $academic !== false ? $academic : 0);

        Assert::same(true, $confirm !== false);
        Assert::same(true, $statusGate !== false);
        Assert::same(true, $academic !== false);
        Assert::same(true, $complete !== false);
        Assert::same(true, $confirm < $statusGate && $statusGate < $academic && $academic < $complete);
    }

    public function testFiscalPendingCannotMutateEnrollmentOrMoodle(): void
    {
        $source = $this->readEndpoint();
        $fiscalPending = strpos($source, "$status === 'FISCAL_PENDING'");
        $academic = strpos(
            $source,
            'realitzarCanviCurs_modalCanviCurs(',
            $fiscalPending !== false ? $fiscalPending : 0
        );

        Assert::same(true, $fiscalPending !== false);
        Assert::same(true, $academic !== false);
        Assert::same(true, $fiscalPending < $academic);
        Assert::stringContainsString(
            "No s\\'ha modificat la inscripció ni Moodle",
            $source
        );
    }

    public function testLegacyAdapterRunsWithInlineCommunicationsDisabled(): void
    {
        $source = $this->readEndpoint();
        Assert::stringContainsString("'true',
            $tipusDesc,
            $validDesc,
            true", $source);

        $root = dirname(__DIR__, 3);
        $intranet = file_get_contents($root . '/codi-drive/intranet-actual/Intranet.php');
        if ($intranet === false) {
            Assert::fail('Could not read Intranet.php');
        }
        Assert::stringContainsString('$validDesc, $sifManaged = false,', $intranet);
        Assert::stringContainsString(
            '$sifSeparateTargetIdPag = false, $sifExistingTargetId = null,',
            $intranet
        );
        Assert::stringContainsString(
            '$sifCourseChangeMarker = null)',
            $intranet
        );
        Assert::stringContainsString(
            'if ( !$sifManaged && $noEnviarCoreu == "false" ) $sendCoreu = 1;',
            $intranet
        );
        Assert::stringContainsString(
            "if ( $sifManaged )",
            $intranet
        );
        Assert::stringContainsString(
            'Comportament legacy històric fora del mode SIF.',
            $intranet
        );
        Assert::stringContainsString('return $idInserit;', $intranet);
    }

    private function readEndpoint(): string
    {
        $root = dirname(__DIR__, 3);
        $path = $root . '/codi-drive/intranet-actual/ajax/alumnes/realitzarCanviCurs_CanviCurs.php';
        $content = file_get_contents($path);
        if ($content === false) {
            Assert::fail('Could not read course-change endpoint.');
        }
        return $content;
    }
}
