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
