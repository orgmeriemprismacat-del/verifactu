<?php
namespace Prisma\Sif\Tests\Integration;
use Prisma\Sif\Tests\Support\{Assert,UsocCanonicalSource as Source};

final class UsocCourseChangePreviewBoundaryTest
{
    public function testIntranetPreviewIsPostCsrfAuthorizedAndServerPriced(): void
    {
        Source::contains('intranet/app/ajax/alumnes/sifUsoc.php',[
            "REQUEST_METHOD", "!== 'POST'", 'assertSameOrigin()', 'assertCanEdit(', 'csrf_alumnes_lifecycle',
            'HTTP_X_CSRF_TOKEN','UsocInput::courseChangeTarget(', '->courseChangePreview(',
        ]);
        Source::contains('sif/public/api/usoc/manage.php', ['UsocCourseChangePricingReader::targetRequest(', '$commands->preview(', 'expected_pricing_fingerprint']);
        $pricing=Source::contains('sif/src/Repository/UsocCourseChangePricingReader.php',[
            'd.TIPUS = 0', "d.USOC_PAYMENT_MODEL = 'ENTITY_FINANCING'", 'FROM descomptes d INNER JOIN preu p',
            "PARAM = 'despeses-gestio'", 'LIMIT 2', 'APPROVAL_FROM', 'APPROVAL_UNTIL',
        ]);
        Assert::same(false,str_contains($pricing,'d.TIPUS = 4'));
        Source::contains('intranet/app/SifInternalUsocClient.php', ['public function courseChangePreview', "'action' => 'course_change_preview'"]);
        Source::contains('intranet/public/js/alumnes-usoc-canvi-curs.js', ["action: 'course_change_preview'", "action: 'prepare_course_change'", 'expected_pricing_fingerprint', 'draft.context !== contextKey()']);
    }
}
