<?php
namespace Prisma\Sif\Tests\Integration;
use Prisma\Sif\Tests\Support\{Assert,UsocCanonicalSource as Source};
use Prisma\Sif\Service\UsocFundedCourseAmounts;

final class UsocCourseChangeContractTest
{
    public function testValidatedUsocUsesServerSidePricingAndExactFrozenTarget(): void
    {
        Source::contains('sif/src/Repository/UsocCourseChangePricingReader.php',[
            'd.TIPUS = 0', "d.USOC_PAYMENT_MODEL = 'ENTITY_FINANCING'", 'UsocFundedCourseAmounts::split(',
            "'target_student_course_amount' => \$amounts['student_amount']", "'contract_quote' => \$amounts",
        ]);
        Source::contains('sif/src/Service/UsocCourseChangeCommandService.php',[
            'expectedPricingFingerprint','pricing_fingerprint','hash_equals($fingerprint, $expectedPricingFingerprint)',
            'UsocCourseChangePricingReader::canonical($resolved)',
        ]);
        $source=Source::read('sif/src/Repository/UsocCourseChangePricingReader.php');
        Assert::same(false,str_contains($source,'number_format((float)'));
    }
    public function testLegacyProjectionDoesNotCopyRealPaidFunds(): void
    {
        Source::contains('intranet/app/UsocCourseChangeAcademicService.php',[
            'PAGAMENT=0', 'reserveIdpag()', 'confirmCourseChangeLegacyHandoff(',
        ]);
        Source::contains('intranet/public/js/alumnes-usoc-canvi-curs.js',[
            "action: 'complete_course_change_academic'", 'academicRequest', 'reason',
        ]);
    }
    public function testDestinationInvoicesAreValidatedBeforeSourceRectification(): void
    {
        $source=Source::read('sif/src/Service/UsocCourseChangeExecutionService.php');
        Source::ordered($source,[
            '$studentPayload = $validator->validate(', '$entityPayload = $validator->validate(',
            '$mapper->map($factory->freeze(', '$studentRectification = $this->fiscal->confirm(',
        ]);
        Source::contains('sif/src/Service/UsocCourseChangeExecutionService.php', ['FiscalSnapshotFactory','FiscalMapper','InvoicePayloadValidator']);
    }
    public function testCompensationUsesExactAuditableFunds(): void
    {
        Source::contains('sif/src/Service/UsocCourseChangeFundTransferService.php',[
            'DecimalAmount::cents(', 'DecimalAmount::normalize(', "'source_invoice'=>\$sourceInvoice", "'destination_invoice'=>\$targetInvoice",
        ]);
        Source::contains('sif/src/Repository/EnrollmentFundMovementRepository.php',[
            'insertOrReuseCompensationAllocation(', 'SOURCE_UUID_FACTURA', 'DESTINATION_UUID_FACTURA',
            'Compensation allocation requires a confirmed origin charge',
        ]);
    }
    public function testSifManagedCourseChangeQueuesCommunicationAfterLegacyHandoff(): void
    {
        $source=Source::read('sif/src/Service/UsocCourseChangeExecutionService.php');
        Source::ordered($source,[
            'USOC course change legacy handoff must be durably confirmed before execution',
            '$result[\'notifications\'] = $this->enqueueNotifications(', '$this->executions->complete(',
        ]);
        Source::contains('sif/src/Service/UsocCourseChangeExecutionService.php',[
            "'template_code' => 'COURSE_CHANGE_CONFIRMED'", "'template_version' => 'UC071-V1'", "\$type !== 'STUDENT'",
            'recipient_hash', 'target_enrollment_id',
        ]);
    }
    public function testSifModelsEntityPartAsIndependentUsocAmount(): void
    {
        $amounts=UsocFundedCourseAmounts::split('120.00','20.00','10.00');
        Assert::same('100.00',$amounts['contract_amount']); Assert::same('90.00',$amounts['entity_amount']);
        Assert::throws(\InvalidArgumentException::class,fn()=>UsocFundedCourseAmounts::split('120.00','20.001','10.00'));
        Source::contains('sif/src/Service/LegacyUsocInvoicePayloadBuilder.php',[
            "'import_base' => \$studentAmount", "'discount_amount' => '0.00'",
            'USOC original price minus commercial discount must equal student plus entity obligations',
        ]);
    }
}
