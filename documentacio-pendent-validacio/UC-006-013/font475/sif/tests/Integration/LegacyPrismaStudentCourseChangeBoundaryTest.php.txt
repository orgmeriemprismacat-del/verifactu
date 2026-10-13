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
            'SELECT CURS, A_PAGAR, PAGAMENT, TIPUS_DESC, VALID_DESC,',
            $source
        );
        Assert::stringContainsString(
            'DNI, CORREU, NOM, COGNOMS',
            $source
        );
        Assert::same(false, str_contains($source, "\$_POST['tipusDesc']"));
        Assert::same(false, str_contains($source, "\$_POST['validDesc']"));
        Assert::stringContainsString('resolveLegacyPrismaStudentCourseChangePrice(', $source);
    }

    public function testSifEconomicExecutionOccursBeforeAcademicAndMoodle(): void
    {
        $source = $this->readEndpoint();
        $confirm = strpos($source, 'confirmCourseChange(');
        $reserve = strpos($source, 'realitzarCanviCurs_modalCanviCurs(');
        $economic = strpos($source, 'completeCourseChangeEconomic(');
        $finalize = strpos($source, 'finalitzarCanviCursSif_modalCanviCurs(');
        $complete = strpos($source, 'completeCourseChangeAcademic(');

        Assert::same(true, $confirm !== false);
        Assert::same(true, $reserve !== false);
        Assert::same(true, $economic !== false);
        Assert::same(true, $finalize !== false);
        Assert::same(true, $complete !== false);
        Assert::same(
            true,
            $confirm < $reserve
                && $reserve < $economic
                && $economic < $finalize
                && $finalize < $complete
        );
    }

    public function testTargetReservationIsAuthenticatedAndPrecedesEconomics(): void
    {
        $source = $this->readEndpoint();
        $legacyStage = strpos(
            $source,
            '$targetEnrollmentId = (int) $targetEnrollmentId;'
        );
        $verify = strpos(
            $source,
            'assertLegacyCourseChangeTargetReservation(',
            $legacyStage === false ? 0 : $legacyStage
        );
        $reserve = strpos(
            $source,
            '$client->reserveCourseChangeTarget(',
            $verify === false ? 0 : $verify
        );
        $economic = strpos(
            $source,
            '$client->completeCourseChangeEconomic(',
            $reserve === false ? 0 : $reserve
        );
        $academic = strpos(
            $source,
            '$client->completeCourseChangeAcademic(',
            $reserve === false ? 0 : $reserve
        );

        Assert::same(true, $legacyStage !== false);
        Assert::same(true, $verify !== false);
        Assert::same(true, $reserve !== false);
        Assert::same(true, $economic !== false);
        Assert::same(true, $academic !== false);
        Assert::same(true, $legacyStage < $verify
            && $verify < $reserve
            && $reserve < $economic
            && $reserve < $academic);
        Assert::stringContainsString(
            'SELECT `ANY`, `MES`, CURS, DNI, OBSERVACIONS, `INSC CURS`, A_PAGAR',
            $source
        );
        Assert::stringContainsString(
            "if (!sifCourseChangeResponseOk(\$reservation)",
            $source
        );
        Assert::stringContainsString(
            "'projection_status' => 'INACTIVE'",
            $source
        );
    }

    public function testLegacyProjectionUsesActualEnrollmentColumnsAndExactMarkers(): void
    {
        $source = $this->readEndpoint();
        $queries = file_get_contents(
            dirname(__DIR__, 3) . '/codi-drive/intranet-actual/IntranetProva.php'
        );
        if ($queries === false) {
            Assert::fail('Could not load legacy enrollment SQL definitions');
        }
        Assert::stringContainsString(
            'FACTURA_RELACIONADA, `INSC CURS`, TIPUS_INSC,',
            $queries
        );
        Assert::stringContainsString(
            'OBSERVACIONS, COMENTARIS, pag_observacions,',
            $queries
        );
        Assert::stringContainsString(
            'i.OBSERVACIONS,',
            $queries
        );

        // Locate markers literally: SQL LIKE treats underscores as wildcards.
        Assert::stringContainsString(
            "SELECT ID, OBSERVACIONS FROM inscripcions",
            $source
        );
        Assert::stringContainsString(
            "WHERE LOCATE(?, COALESCE(OBSERVACIONS, '')) > 0",
            $source
        );
        Assert::stringContainsString(
            "SET OBSERVACIONS = CONCAT(COALESCE(OBSERVACIONS, ''), ?)",
            $source
        );
        Assert::stringContainsString(
            "WHERE ID = ? AND LOCATE(?, COALESCE(OBSERVACIONS, '')) = 0",
            $source
        );
        Assert::stringContainsString(
            "\$needle = '[SIF_EVENT:' . \$uuidEvent . ']';",
            $source
        );
        Assert::stringContainsString(
            "\$needle = '[SIF_ACADEMIC_COMPLETE:'",
            $source
        );

        $start = strpos(
            $source,
            'function assertLegacyCourseChangeTargetReservation('
        );
        $end = strpos(
            $source,
            'function markLegacyCourseChangeAcademicComplete(',
            $start === false ? 0 : $start
        );
        Assert::same(true, $start !== false && $end !== false && $start < $end);
        $query = substr($source, (int) $start, (int) $end - (int) $start);
        Assert::stringContainsString(
            'DNI, OBSERVACIONS, `INSC CURS`, A_PAGAR',
            $query
        );
        Assert::same(false, str_contains($query, ' INSCRIT,'));
        Assert::same(false, str_contains($query, ' DNI, OBS,'));
    }

    public function testAcademicCompletionMarkerMustExistBeforeSifAcknowledgement(): void
    {
        $source = $this->readEndpoint();
        $start = strpos(
            $source,
            'function markLegacyCourseChangeAcademicComplete('
        );
        $end = strpos(
            $source,
            'function sifCourseChangeResponseOk(',
            $start === false ? 0 : $start
        );
        Assert::same(true, $start !== false && $end !== false && $start < $end);
        $stamp = substr($source, (int) $start, (int) $end - (int) $start);

        Assert::stringContainsString(
            "SELECT LOCATE(?, COALESCE(OBSERVACIONS, ''))",
            $stamp
        );
        Assert::stringContainsString(
            '$verify->num_rows() !== 1',
            $stamp
        );
        Assert::stringContainsString(
            'if ((int) $markerPosition <= 0)',
            $stamp
        );
        Assert::stringContainsString(
            "if (!\$stmt->execute())",
            $stamp
        );

        $markCall = strrpos(
            $source,
            'markLegacyCourseChangeAcademicComplete('
        );
        $completeCall = strrpos(
            $source,
            '$client->completeCourseChangeAcademic('
        );
        Assert::same(
            true,
            $markCall !== false
                && $completeCall !== false
                && $markCall < $completeCall
        );
    }

    public function testCompletedSifRetryNeedsMatchingLegacyCompletionProof(): void
    {
        $source = $this->readEndpoint();
        $start = strpos($source, "if (\$status === 'COMPLETED')");
        $end = strpos(
            $source,
            "if (\$status === 'FISCAL_PENDING')",
            $start === false ? 0 : $start
        );
        Assert::same(true, $start !== false && $end !== false && $start < $end);
        $reuse = substr($source, (int) $start, (int) $end - (int) $start);

        Assert::stringContainsString(
            "\$confirmedSourceId !== \$idInsc",
            $reuse
        );
        Assert::stringContainsString(
            '$confirmedTargetId <= 0',
            $reuse
        );
        Assert::stringContainsString(
            '$confirmedTargetId === $idInsc',
            $reuse
        );
        Assert::stringContainsString(
            'acquireLegacyCourseChangeProjectionLock(',
            $reuse
        );
        Assert::stringContainsString(
            'findLegacyCourseChangeTargetByEvent(',
            $reuse
        );
        Assert::stringContainsString(
            "\$completedProjection['id'] !== \$confirmedTargetId",
            $reuse
        );
        Assert::stringContainsString(
            "!\$completedProjection['completed']",
            $reuse
        );
        Assert::stringContainsString(
            'releaseLegacyCourseChangeProjectionLock(',
            $reuse
        );
        Assert::stringContainsString(
            '|TARGET_INSC:',
            $reuse
        );
        Assert::same(
            true,
            strpos($reuse, "throw new RuntimeException(")
                < strpos($reuse, '|IDEMPOTENT_REUSE')
        );
    }

    public function testPostCompletedLegacySourceRecoversOriginalEventBeforeNewPreview(): void
    {
        $source = $this->readEndpoint();
        $marker = strpos(
            $source,
            'function findLegacyCompletedCourseChangeEventForSource('
        );
        $lookup = strpos(
            $source,
            'SELECT MOTIU_BAIXA FROM inscripcions WHERE ID = ? LIMIT 1',
            $marker === false ? 0 : $marker
        );
        $recover = strpos(
            $source,
            '$recoveredUuid = findLegacyCompletedCourseChangeEventForSource('
        );
        $fresh = strpos(
            $source,
            '$source = loadLegacyCourseChangeSource($idInsc);'
        );
        $confirm = strpos(
            $source,
            '$client->confirmCourseChange('
        );
        Assert::same(
            true,
            $marker !== false && $lookup !== false && $recover !== false
                && $fresh !== false && $confirm !== false
                && $recover < $fresh && $recover < $confirm
        );
        Assert::stringContainsString(
            '$client->courseChangeStatus(',
            $source
        );
        Assert::stringContainsString(
            '$recoveredStatus !== \'COMPLETED\'',
            $source
        );
        Assert::stringContainsString(
            '$recovered[\'preview_fingerprint\'] ?? \'\'',
            $source
        );
        Assert::stringContainsString(
            '$recovered[\'source_enrollment_id\'] ?? 0',
            $source
        );
        Assert::stringContainsString(
            '$recovered[\'target_course\'] ?? \'\'',
            $source
        );
        Assert::stringContainsString(
            'assertLegacyCompletedCourseChangeDestination(',
            $source
        );
        Assert::stringContainsString(
            '!$recoveryProjection[\'completed\']',
            $source
        );

        // Source and destination are checked only after CSRF and permission
        // guards; the replay cannot open a public unsigned status lookup.
        $auth = strpos(
            $source,
            'LegacyInvoiceMutationAuthorization::assertCanEdit('
        );
        Assert::same(true, $auth !== false && $auth < $recover);
    }

    public function testCompletedSourceMarkerParserMatchesOnlyExactUuidTokens(): void
    {
        $source = $this->readEndpoint();
        $start = strpos(
            $source,
            'function findLegacyCompletedCourseChangeEventForSource('
        );
        $end = strpos(
            $source,
            'function assertLegacyCompletedCourseChangeDestination(',
            $start === false ? 0 : $start
        );
        Assert::same(true, $start !== false && $end !== false && $start < $end);
        $helper = substr($source, (int) $start, (int) $end - (int) $start);
        $match = [];
        Assert::same(
            1,
            preg_match("/preg_match_all\\(\\s*'([^']+)'/s", $helper, $match)
        );
        $pattern = $match[1];
        $uuid = '11111111-2222-4333-8444-555555555555';
        $cases = [
            ["[SIF_COURSE_CHANGE_COMPLETE:$uuid]", 1],
            ["[SIFxCOURSE_CHANGE_COMPLETE:$uuid]", 0],
            ['[SIF_COURSE_CHANGE_COMPLETE:INVALID]', 0],
            ["[SIF_COURSE_CHANGE_COMPLETE:$uuid] [SIF_COURSE_CHANGE_COMPLETE:$uuid]", 2],
        ];
        foreach ($cases as [$value, $expectedCount]) {
            $markers = [];
            preg_match_all($pattern, $value, $markers);
            Assert::same($expectedCount, count($markers[1] ?? []));
        }
        Assert::stringContainsString(
            'if (count($events) > 1)',
            $helper
        );
    }

    public function testFiscalPendingCannotMutateEnrollmentOrMoodle(): void
    {
        $source = $this->readEndpoint();
        $fiscalPending = strpos(
            $source,
            '$status === \'FISCAL_PENDING\''
        );
        $academic = strpos($source, 'realitzarCanviCurs_modalCanviCurs(');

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
                true,
                true", $source);

        $root = dirname(__DIR__, 3);
        $intranet = file_get_contents($root . '/codi-drive/intranet-actual/Intranet.php');
        if ($intranet === false) {
            Assert::fail('Could not read Intranet.php');
        }
        Assert::stringContainsString('$sifManaged = false,', $intranet);
        Assert::stringContainsString('$sifPrepareOnly = false)', $intranet);
        Assert::stringContainsString(
            'if ( !$sifManaged && $noEnviarCoreu == "false" ) $sendCoreu = 1;',
            $intranet
        );
        Assert::stringContainsString(
            'if ( $sifManaged && $sifPrepareOnly )',
            $intranet
        );
        Assert::stringContainsString(
            'finalitzarCanviCursSif_modalCanviCurs(',
            $intranet
        );
    }

    public function testLegacyProjectionUsesOnlyFundsAssignedToTarget(): void
    {
        $source = $this->readEndpoint();

        Assert::stringContainsString(
            "['REALLOCATE_COLLECTED_FUNDS', 'APPLY_CREDIT']",
            $source
        );
        Assert::stringContainsString('$projectedTargetPaid', $source);
        Assert::stringContainsString(
            '- (float) $projectedTargetPaid',
            $source
        );
        $legacyPaidCall = <<<'PHP'
$apagarC,
                $source['paid'],
                $pendentC
PHP;
        Assert::same(false, str_contains($source, $legacyPaidCall));
    }

    public function testProjectionFindOrCreateIsSerializedByMysqlLock(): void
    {
        $source = $this->readEndpoint();

        $getLock = strpos($source, 'SELECT GET_LOCK(?, 10)');
        $acquire = strpos(
            $source,
            'acquireLegacyCourseChangeProjectionLock(',
            $getLock === false ? 0 : $getLock
        );
        $find = strpos(
            $source,
            'findLegacyCourseChangeTargetByEvent(',
            $acquire === false ? 0 : $acquire
        );
        $reserve = strpos(
            $source,
            'realitzarCanviCurs_modalCanviCurs(',
            $find === false ? 0 : $find
        );
        $release = strpos(
            $source,
            'releaseLegacyCourseChangeProjectionLock(',
            $reserve === false ? 0 : $reserve
        );

        Assert::same(true, $getLock !== false);
        Assert::same(true, str_contains($source, "'SIF_CC_PROJ:'"));
        Assert::same(true, $acquire !== false);
        Assert::same(true, $find !== false);
        Assert::same(true, $reserve !== false);
        Assert::same(true, $release !== false);
        Assert::same(
            true,
            $acquire < $find
                && $find < $reserve
                && $reserve < $release
        );
    }

    public function testEconomicRetryAcceptsAlreadyCompletedEvent(): void
    {
        $source = $this->readEndpoint();

        Assert::stringContainsString(
            "['ACADEMIC_PENDING', 'COMPLETED']",
            $source
        );
        Assert::stringContainsString(
            '$economicCourseStatus === \'COMPLETED\'',
            $source
        );
        Assert::stringContainsString(
            '|IDEMPOTENT_REUSE',
            $source
        );
    }

    public function testAcademicFinalizationRechecksProjectionUnderLock(): void
    {
        $source = $this->readEndpoint();

        Assert::same(
            true,
            substr_count(
                $source,
                'acquireLegacyCourseChangeProjectionLock('
            ) >= 3
        );
        Assert::stringContainsString(
            '$freshProjection = findLegacyCourseChangeTargetByEvent(',
            $source
        );
        Assert::stringContainsString(
            "if (!\$freshProjection['completed'])",
            $source
        );

        $fresh = strpos(
            $source,
            '$freshProjection = findLegacyCourseChangeTargetByEvent('
        );
        $finalize = strpos(
            $source,
            'finalitzarCanviCursSif_modalCanviCurs(',
            $fresh === false ? 0 : $fresh
        );
        $academicComplete = strpos(
            $source,
            'completeCourseChangeAcademic(',
            $finalize === false ? 0 : $finalize
        );

        Assert::same(true, $fresh !== false);
        Assert::same(true, $finalize !== false);
        Assert::same(true, $academicComplete !== false);
        Assert::same(
            true,
            $fresh < $finalize && $finalize < $academicComplete
        );
    }

    public function testLegacyEconomicProjectionAndAcademicFinalizationUseActualColumns(): void
    {
        $root = dirname(__DIR__, 3);
        $intranet = file_get_contents(
            $root . '/codi-drive/intranet-actual/Intranet.php'
        );
        if ($intranet === false) {
            Assert::fail('Could not read legacy Intranet.php');
        }

        $economicStart = strpos(
            $intranet,
            'public function projectarEconomiaCanviCursSif_modalCanviCurs('
        );
        $academicStart = strpos(
            $intranet,
            'public function finalitzarCanviCursSif_modalCanviCurs('
        );
        Assert::same(
            true,
            $economicStart !== false
                && $academicStart !== false
                && $economicStart < $academicStart
        );

        $economic = substr(
            $intranet,
            (int) $economicStart,
            (int) $academicStart - (int) $economicStart
        );
        Assert::stringContainsString(
            'SELECT A_PAGAR, PAGAMENT, `INSC CURS`, OBSERVACIONS,',
            $economic
        );
        Assert::same(
            false,
            str_contains($economic, '`INSC CURS`, OBS,')
        );

        $academic = substr($intranet, (int) $academicStart, 9000);
        Assert::stringContainsString(
            'SELECT `ANY`, `MES`, CURS, DNI, OBSERVACIONS, `INSC CURS` FROM inscripcions WHERE ID = ? LIMIT 1',
            $academic
        );
        Assert::stringContainsString(
            "trim((string) \$targetInscrit) !== '0'",
            $academic
        );
        Assert::same(
            false,
            str_contains($academic, 'DNI, OBS, INSCRIT')
        );
    }

    public function testStagedSifTargetDoesNotInheritSourceLegacyInvoiceLink(): void
    {
        $root = dirname(__DIR__, 3);
        $intranet = file_get_contents(
            $root . '/codi-drive/intranet-actual/Intranet.php'
        );
        if ($intranet === false) {
            Assert::fail('Could not read Intranet.php');
        }
        Assert::stringContainsString(
            '$factRelInsert = ($sifManaged && $sifPrepareOnly)',
            $intranet
        );
        Assert::stringContainsString(
            '? null' . "\n" . "\t\t\t: \$factRel;",
            $intranet
        );
        Assert::stringContainsString(
            '$factRelInsert, $inscritNouReg, $tipusInsc',
            $intranet
        );

        // The bound parameter is the legacy enrollment invoice FK,
        // not the FACT_REL column of the unrelated gift table.
        $queries = file_get_contents(
            $root . '/codi-drive/intranet-actual/IntranetProva.php'
        );
        if ($queries === false) {
            Assert::fail('Could not read IntranetProva.php');
        }
        $sql = strpos($queries, '"insertRegInscCanvi"');
        Assert::same(true, $sql !== false);
        Assert::stringContainsString(
            'FACTURA_RELACIONADA, `INSC CURS`, TIPUS_INSC,',
            substr($queries, (int) $sql, 1200)
        );

        $stage = strpos($intranet, '$factRelInsert = ($sifManaged && $sifPrepareOnly)');
        $bind = strpos(
            $intranet,
            '$factRelInsert, $inscritNouReg, $tipusInsc',
            $stage === false ? 0 : $stage
        );
        Assert::same(true, $stage !== false && $bind !== false && $stage < $bind);
    }

    public function testStagedDestinationHasNoMoneyUntilEconomicCommit(): void
    {
        $root = dirname(__DIR__, 3);
        $intranet = file_get_contents(
            $root . '/codi-drive/intranet-actual/Intranet.php'
        );
        if ($intranet === false) {
            Assert::fail('Could not read Intranet.php');
        }

        Assert::stringContainsString(
            '$pagatInsert = ($sifManaged && $sifPrepareOnly)',
            $intranet
        );
        Assert::stringContainsString(
            '$dataPagInsert = ($sifManaged && $sifPrepareOnly)',
            $intranet
        );
        Assert::stringContainsString(
            '$fraccionatInsert = ($sifManaged && $sifPrepareOnly)',
            $intranet
        );
        Assert::stringContainsString(
            'projectarEconomiaCanviCursSif_modalCanviCurs(',
            $intranet
        );
        Assert::stringContainsString(
            '$conWeb->connexio->begin_transaction();',
            $intranet
        );
        Assert::stringContainsString(
            'LIMIT 1' . "\n" . "\t\t\t\t FOR UPDATE",
            $intranet
        );
        Assert::stringContainsString(
            '$conWeb->connexio->commit();',
            $intranet
        );
        Assert::stringContainsString(
            '$conWeb->connexio->rollback();',
            $intranet
        );

        $source = $this->readEndpoint();
        $economic = strpos(
            $source,
            'completeCourseChangeEconomic('
        );
        $projection = strpos(
            $source,
            'projectarEconomiaCanviCursSif_modalCanviCurs(',
            $economic === false ? 0 : $economic
        );
        $finalize = strpos(
            $source,
            'finalitzarCanviCursSif_modalCanviCurs(',
            $projection === false ? 0 : $projection
        );

        Assert::same(true, $economic !== false);
        Assert::same(true, $projection !== false);
        Assert::same(true, $finalize !== false);
        Assert::same(
            true,
            $economic < $projection && $projection < $finalize
        );
    }

    public function testPostEconomicLegacyFailureOpensIdempotentIncident(): void
    {
        $source = $this->readEndpoint();

        Assert::stringContainsString(
            '$economicCommitted = true;',
            $source
        );
        Assert::stringContainsString(
            'UC071|LEGACY_DIVERGENCE|',
            $source
        );
        Assert::stringContainsString(
            'COURSE_CHANGE_LEGACY_DIVERGENCE',
            $source
        );
        Assert::stringContainsString(
            "require_once ('../../SifInternalIncidentClient.php');",
            $source
        );
        Assert::stringContainsString(
            'POST_ECONOMIC_LEGACY_FAILURE',
            $source
        );
        Assert::stringContainsString(
            '(new SifInternalIncidentClient())->request(',
            $source
        );
        Assert::stringContainsString(
            "$confirmed['correlation_id']",
            $source
        );
        Assert::stringContainsString(
            "$economic['correlation_id']",
            $source
        );
        Assert::stringContainsString(
            "$courseChangeCorrelationId !== ''",
            $source
        );
        Assert::stringContainsString(
            '// Incident reporting is fail-soft: preserve the original failure.',
            $source
        );

        $committed = strpos(
            $source,
            '$economicCommitted = true;'
        );
        $incident = strpos(
            $source,
            '$client->openIncident('
        );
        Assert::same(true, $committed !== false);
        Assert::same(true, $incident !== false);
        Assert::same(true, $committed < $incident);
    }

    public function testPrepareOnlyReturnsBeforeLegacyMoodleEffects(): void
    {
        $root = dirname(__DIR__, 3);
        $intranet = file_get_contents(
            $root . '/codi-drive/intranet-actual/Intranet.php'
        );
        if ($intranet === false) {
            Assert::fail('Could not read Intranet.php');
        }

        $prepare = strpos(
            $intranet,
            'if ( $sifManaged && $sifPrepareOnly )'
        );
        $moodle = strpos(
            $intranet,
            '$this->__donarBaixaMoodleNou',
            $prepare === false ? 0 : $prepare
        );

        Assert::same(true, $prepare !== false);
        Assert::same(true, $moodle !== false);
        Assert::same(true, $prepare < $moodle);
    }

    public function testRefundRequiresExplicitExternalEvidenceInUi(): void
    {
        $root = dirname(__DIR__, 3);
        $js = file_get_contents(
            $root . '/codi-drive/intranet-actual/js/alumnes-canvi-curs-sif.js'
        );
        if ($js === false) {
            Assert::fail('Could not read course-change SIF JavaScript');
        }

        Assert::stringContainsString('uc071-refund-confirmed', $js);
        Assert::stringContainsString('uc071-refund-method', $js);
        Assert::stringContainsString('uc071-refund-reference', $js);
        Assert::stringContainsString('uc071-refund-date', $js);
        Assert::stringContainsString(
            "data.excess_resolution === 'REFUND'",
            $js
        );
        Assert::stringContainsString(
            'sif_refund_confirmed',
            $js
        );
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
