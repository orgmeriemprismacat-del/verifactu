<?php
declare(strict_types=1);
// Pure offline UC118 transport regressions; no session, DB, HTTP or SMTP.
require __DIR__ . '/../app/inc/Uc118GroupFormTransport.php';

$fields = ['codi', 'tipusInsc'];
$token = str_repeat('a', 64);
$session = ['group_enrollment_csrf' => $token];
$correct = ['codi' => 'CURS', 'tipusInsc' => 'grup', 'csrf_token' => $token];
$cases = [
    'valid-same-session-post-fields' =>
        Uc118GroupFormTransport::validPayload($correct, [], $session, $fields),
    'reject-get-pii' =>
        !Uc118GroupFormTransport::validPayload($correct, ['dni'=>'12345678Z'], $session, $fields),
    'reject-wrong-csrf' =>
        !Uc118GroupFormTransport::validPayload($correct, [], ['group_enrollment_csrf'=>str_repeat('b',64)], $fields),
    'reject-empty-csrf' =>
        !Uc118GroupFormTransport::validPayload($correct, [], [], $fields),
    'reject-extra-fields' =>
        !Uc118GroupFormTransport::validPayload($correct+['email'=>'a@example.test'], [], $session, $fields),
    'reject-missing-fields' =>
        !Uc118GroupFormTransport::validPayload(['codi'=>'CURS', 'csrf_token'=>$token], [], $session, $fields),
    'reject-array-pii' =>
        !Uc118GroupFormTransport::validPayload(['codi'=>['CURS'], 'tipusInsc'=>'grup', 'csrf_token'=>$token], [], $session, $fields),
    'reject-oversize' =>
        !Uc118GroupFormTransport::validPayload(['codi'=>str_repeat('x',2049), 'tipusInsc'=>'grup','csrf_token'=>$token], [], $session, $fields),
    'reject-duplicate-contract' =>
        !Uc118GroupFormTransport::validPayload($correct, [], $session, ['codi', 'codi', 'tipusInsc']),
];
$cases['canonical-code-lowercase'] =
    Uc118GroupFormTransport::canonicalCourseCode('tel') === 'TEL';
$cases['canonical-code-uppercase'] =
    Uc118GroupFormTransport::canonicalCourseCode('TEL') === 'TEL';
$cases['canonical-code-hyphen'] =
    Uc118GroupFormTransport::canonicalCourseCode('abc-2') === 'ABC-2';
$cases['canonical-code-numeric-hours'] =
    Uc118GroupFormTransport::canonicalCourseCode('40') === '40';
foreach (['', 'a b', 'mà', 'abc/', str_repeat('a', 11)] as $invalid) {
    $cases['reject-invalid-course-'.bin2hex($invalid)] = (static function () use ($invalid): bool {
        try {
            Uc118GroupFormTransport::canonicalCourseCode($invalid);
        } catch (InvalidArgumentException $e) {
            return $e->getMessage() === 'UC118_GROUP_COURSE_CODE_INVALID';
        }
        return false;
    })();
}
$bad = array_keys(array_filter($cases, static fn(bool $pass): bool => !$pass));
echo json_encode([
    'scope'=>'UC118_GROUP_PREVIEW_PURE_NO_DB',
    'passed'=>count($cases)-count($bad),
    'total'=>count($cases),
    'failed'=>$bad,
    'ok'=>$bad===[],
    'readyToActivate'=>false
], JSON_THROW_ON_ERROR) . PHP_EOL;
exit($bad === [] ? 0 : 1);
