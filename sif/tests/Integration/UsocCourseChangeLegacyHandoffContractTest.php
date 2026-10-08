<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class UsocCourseChangeLegacyHandoffContractTest
{
    public function testCurrentLegacyAdapterIsWrappedByDurableUsocHandoff(): void
    {
        $root = dirname(__DIR__, 3);
        $controller = file_get_contents(
            $root . '/codi-drive/intranet-actual/ajax/alumnes/realitzarCanviCurs_CanviCurs.php'
        );
        $prepare = file_get_contents(
            $root . '/codi-drive/intranet-actual/ajax/alumnes/sifUsocCourseChangePrepare.php'
        );
        $ui = file_get_contents(
            $root . '/codi-drive/intranet-actual/js/alumnes-usoc-lifecycle-preview.js'
        );
        $intranet = file_get_contents(
            $root . '/codi-drive/intranet-actual/Intranet.php'
        );
        $handoff = file_get_contents(
            $root . '/sif/src/Service/UsocCourseChangeLegacyHandoffService.php'
        );

        if (
            $controller === false
            || $prepare === false
            || $ui === false
            || $intranet === false
            || $handoff === false
        ) {
            Assert::fail('Could not read UC-013 course-change handoff files');
        }

        Assert::stringContainsString('LegacyUsocCourseChangePricingResolver', $controller);
        Assert::stringContainsString('findLegacyUsocCourseChangeTargetByMarker', $controller);
        Assert::stringContainsString('WHERE OBSERVACIONS LIKE ?', $controller);
        Assert::stringContainsString("'SIF-USOC-CC:'", $controller);
        Assert::stringContainsString('realitzarCanviCurs_modalCanviCurs(', $controller);
        Assert::stringContainsString('bindCourseChangeDestination(', $controller);
        Assert::stringContainsString('confirmCourseChangeLegacyHandoff(', $controller);
        Assert::stringContainsString("'ready_for_legacy'", $controller);
        Assert::stringContainsString('$recoveredTargetId', $controller);
        Assert::stringContainsString('executeCourseChange(', $controller);
        Assert::stringContainsString("'0.00'", $controller);
        Assert::stringContainsString('$targetStudentTotal', $controller);
        Assert::stringContainsString('$obsUsoc', $controller);

        Assert::stringContainsString(
            '$sifSeparateTargetIdPag = false, $sifExistingTargetId = null,',
            $intranet
        );
        Assert::stringContainsString(
            '$sifCourseChangeMarker = null)',
            $intranet
        );
        Assert::stringContainsString(
            'if ( $sifManaged && $sifSeparateTargetIdPag )',
            $intranet
        );
        Assert::stringContainsString(
            '$idPagBD = $conWeb->reserveIdPag();',
            $intranet
        );
        Assert::stringContainsString(
            'if ( $sifManaged && $sifExistingTargetId > 0 )',
            $intranet
        );
        Assert::stringContainsString(
            'SIF_USOC_CC_ACADEMIC_COMPLETE:',
            $intranet
        );
        Assert::stringContainsString(
            "if ( $sifManaged )",
            $intranet
        );
        Assert::stringContainsString(
            "No s’ha pogut confirmar la baixa Moodle del curs origen.",
            $intranet
        );
        Assert::stringContainsString(
            '"updInscCanviCurs"\t\t=> "UPDATE inscripcions SET PAGAMENT = 0',
            $intranet
        );

        $moodle = strpos($intranet, '__donarBaixaMoodleNou($shortname, $usuari)');
        $academicMarker = strpos($intranet, 'SIF_USOC_CC_ACADEMIC_COMPLETE:');
        Assert::same(true, is_int($moodle));
        Assert::same(true, is_int($academicMarker));
        Assert::same(true, $moodle < $academicMarker);

        $academic = strpos($controller, 'realitzarCanviCurs_modalCanviCurs(');
        $binding = strpos($controller, 'bindCourseChangeDestination(', $academic ?: 0);
        $confirm = strpos($controller, 'confirmCourseChangeLegacyHandoff(', $binding ?: 0);
        $execute = strpos($controller, 'executeCourseChange(', $confirm ?: 0);

        Assert::same(true, is_int($academic));
        Assert::same(true, is_int($binding));
        Assert::same(true, is_int($confirm));
        Assert::same(true, is_int($execute));
        Assert::same(true, $academic < $binding && $binding < $confirm && $confirm < $execute);

        Assert::stringContainsString('prepareCourseChange(', $prepare);
        Assert::stringContainsString("'reservation_marker'", $prepare);
        Assert::same(
            false,
            str_contains($prepare, 'LegacyUsocCourseChangeDestinationReservationService')
        );
        Assert::same(false, str_contains($prepare, 'bindCourseChangeDestination('));

        Assert::stringContainsString('SELECT ID, IDPAG, `ANY`, MES, CURS, A_PAGAR, PAGAMENT', $handoff);
        Assert::stringContainsString('`INSC CURS`, OBSERVACIONS', $handoff);
        Assert::stringContainsString("'LEGACY_COMPLETED'", $handoff);
        Assert::stringContainsString("'legacy_handoff_completed'", $handoff);
        Assert::stringContainsString("'source_closed'", $handoff);
        Assert::stringContainsString(
            'LEGACY_ACADEMIC_COMPLETION_NOT_CONFIRMED',
            $handoff
        );
        Assert::stringContainsString("'REVIEW_REQUIRED'", $handoff);

        Assert::stringContainsString('sifUsocCourseChangePrepare.php', $ui);
        Assert::stringContainsString('response.reservation_marker', $ui);
        Assert::same(false, str_contains($ui, 'response.reservation\n'));
        Assert::stringContainsString('allowLegacyCourseChangeConfirmClick', $ui);
    }

    public function testExecutorRequiresDurableLegacyCompletionBeforeFiscalEffects(): void
    {
        $root = dirname(__DIR__, 3);
        $executor = file_get_contents(
            $root . '/sif/src/Service/UsocCourseChangeExecutionService.php'
        );

        if ($executor === false) {
            Assert::fail('Could not read UC-013 course change executor');
        }

        Assert::stringContainsString("'LEGACY_COMPLETED'", $executor);
        Assert::stringContainsString("'destination_idpag'", $executor);
        Assert::stringContainsString("'legacy_handoff_completed'", $executor);
        Assert::stringContainsString("'source_closed'", $executor);
        Assert::stringContainsString(
            'USOC course change legacy handoff must be durably confirmed before execution',
            $executor
        );

        $handoffGate = strpos($executor, 'USOC course change legacy handoff must be durably confirmed');
        $rectification = strpos($executor, '$studentRectification = $this->rectifySource(');
        Assert::same(true, is_int($handoffGate));
        Assert::same(true, is_int($rectification));
        Assert::same(true, $handoffGate < $rectification);
    }
}
