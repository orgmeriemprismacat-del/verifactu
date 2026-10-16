<?php
declare(strict_types=1);

/** UC-106: exact owner comparison; no SQL, Moodle connection or secrets. */
require dirname(__DIR__, 2) . '/web/inc/ExistingCoursePaymentAccess.php';

$method = new ReflectionMethod(ExistingCoursePaymentAccess::class, 'ownerMatches');
$cases = [
    [12345678, '12345678', true, 'INT decoded by mysqli and numeric Moodle username'],
    ['12345678', '12345678', true, 'string decoded by mysqli'],
    [12345678, '012345678', false, 'leading zero cannot rebind'],
    ['012345678', '12345678', false, 'leading zero cannot be removed'],
    ['student.one', 'student.one', true, 'exact text identity'],
    ['STUDENT.ONE', 'student.one', false, 'case insensitive SQL is not identity'],
    ['café', 'cafe', false, 'accent insensitive SQL is not identity'],
    [1000, '1e3', false, 'scientific notation is not identity'],
    [12.34, '12.34', false, 'float is not a valid DB owner type'],
    [true, '1', false, 'boolean is not a valid DB owner type'],
    [false, '', false, 'false is not a valid DB owner type'],
    [null, '12345678', false, 'missing owner'],
    [[], '12345678', false, 'array must not be cast'],
    [(object)['username'=>'12345678'], '12345678', false, 'object must not be cast'],
    [PHP_INT_MAX, (string)PHP_INT_MAX, true, 'native max integer compared exactly'],
];
$pass = 0;
foreach ($cases as [$owner, $username, $expected, $label]) {
    $actual = $method->invoke(null, $owner, $username);
    if ($actual !== $expected) {
        throw new RuntimeException('UC106_OWNER_TYPE_FAIL: ' . $label);
    }
    ++$pass;
}
echo "UC106 owner type: $pass PASS / 0 FAIL (pure PHP, no database)\n";
