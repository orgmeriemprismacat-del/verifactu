<?php
declare(strict_types=1);

/** UC-016: SIF revalidates one responsible per IDPAG before snapshot/checkout. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/bootstrap.php';

$test = new \Prisma\Sif\Tests\Unit\LegacyGroupSnapshotRepositoryTest();
$methods = [
    'testLoadsLegacyGroupSnapshotByIdpag',
    'testRejectsInvalidIdpagBeforeQueryingLegacy',
    'testMixedActiveIdpagNeverSilentlyDropsPackParticipants',
    'testMoreThanTwoThousandActiveMembersFailBeforeFiscalOrBillingRead',
    'testRejectsOverpaidParticipantEvenWhenOtherMembersHaveDebt',
    'testRejectsMalformedParticipantMoneyBeforeFiscalIdentityRead',
    'testGroupCourseGtafMustStillBeAvailableAtSifSnapshot',
    'testAmbiguousCourseEditionIsRejectedBeforeFiscalSnapshot',
    'testMalformedCourseAcademicYearRejectedWithoutCourseSelect',
    'testRejectsDuplicateResponsibleBeforeReadingCourseOrIssuingIntent',
    'testMissingResponsibleStillRejectsWithoutCourseQuery',
];

foreach ($methods as $method) {
    $test->$method();
}
echo 'UC016 SIF group responsible cardinality: '
    . count($methods) . ' cases PASS, 0 FAIL (synthetic PDO, no DB)' . PHP_EOL;
