<?php
namespace Prisma\Sif\Tests\Integration;
use Prisma\Sif\Tests\Support\UsocCanonicalSource as Source;

final class UsocCourseChangeLegacyHandoffContractTest
{
    public function testCurrentLegacyAdapterIsWrappedByDurableUsocHandoff(): void
    {
        Source::contains('intranet/app/ajax/alumnes/sifUsoc.php',[
            "'complete_course_change_academic'", 'UsocCourseChangeAcademicRuntime::assertAllowed(', 'UsocCourseChangeAcademicRuntime::create($client)->complete(',
        ]);
        $academic=Source::contains('intranet/app/UsocCourseChangeAcademicService.php',[
            'courseChangeExecutionStatus(', 'bindCourseChangeDestination(', 'confirmCourseChangeLegacyHandoff(',
            'SIF_USOC_CC_ACADEMIC_COMPLETE:', 'PAGAMENT', 'reserveIdpag',
        ]);
        Source::ordered($academic,['courseChangeExecutionStatus(', 'bindCourseChangeDestination(', 'confirmCourseChangeLegacyHandoff(']);
        Source::contains('intranet/app/UsocMoodleCourseWithdrawal.php',['manual','role_assignments','user_enrolments']);
        Source::contains('sif/src/Service/UsocCourseChangeLegacyHandoffService.php',[
            'LEGACY_ACADEMIC_COMPLETION_NOT_CONFIRMED','LEGACY_DESTINATION_CONTRACT_QUOTE_MISMATCH',
            'LEGACY_USOC_PAYER_IDENTITY_MISMATCH', "'LEGACY_COMPLETED'", "'legacy_handoff_completed'",
        ]);
        Source::contains('intranet/public/js/alumnes-usoc-canvi-curs.js',["action: 'complete_course_change_academic'",'canConfirmAcademic()']);
    }
    public function testExecutorRequiresDurableLegacyCompletionBeforeFiscalEffects(): void
    {
        $executor=Source::read('sif/src/Service/UsocCourseChangeExecutionService.php');
        Source::ordered($executor,[
            'USOC course change legacy handoff must be durably confirmed before execution',
            '$studentPayload = $validator->validate(', '$this->fiscal->prepare(',
        ]);
        Source::contains('sif/src/Service/UsocCourseChangeExecutionService.php',[
            "'FISCAL_EXECUTING'", 'LEGACY_COMPLETED', 'legacy_handoff_completed',
        ]);
    }
}
