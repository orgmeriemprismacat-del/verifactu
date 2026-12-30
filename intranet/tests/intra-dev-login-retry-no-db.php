<?php
declare(strict_types=1);
// No database, no network, no runtime credentials.
require_once dirname(__DIR__) . '/app/IntranetDevAccess.php';

function check(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
}
$checks = 0;
$now = 2000;
$normalize = new ReflectionMethod(IntranetDevAccess::class, 'loginAttempt');
$retry = new ReflectionMethod(IntranetDevAccess::class, 'loginRetryAfter');
$deny = new ReflectionMethod(IntranetDevAccess::class, 'recordLoginDenial');
$attempt = $normalize->invoke(null, null, $now);
check($attempt === ['count'=>0,'start'=>$now], 'new session');
$_SESSION = [];
for ($i=0; $i<5; ++$i) {
    check($retry->invoke(null, $attempt, $now) === 0, 'permitted attempt ' . $i);
    $deny->invoke(null, $attempt, 'CREDENTIAL_MISMATCH');
    $attempt = $normalize->invoke(null, $_SESSION['dev_login_attempt'], $now);
    check($attempt['count'] === $i+1, 'one completed denial');
}
check($retry->invoke(null, $attempt, $now) === 900, 'sixth attempt blocked');
check($retry->invoke(null, $attempt, $now+899) === 1, 'remaining seconds');
check($normalize->invoke(null, $attempt, $now+900) === ['count'=>0,'start'=>$now+900], 'expiry');
check($_SESSION['dev_login_attempt'] === $attempt, 'checking expiry does not mutate stored state');
foreach ([['count'=>'5','start'=>$now], ['count'=>5,'start'=>$now+1], ['count'=>-1,'start'=>$now]] as $bad) {
    try { $normalize->invoke(null, $bad, $now); check(false, 'invalid counter'); }
    catch (RuntimeException $e) { check($e->getMessage()==='DEV_ACCESS_LOGIN_ATTEMPT_STATE_INVALID', 'invalid counter fail closed'); }
}
$src = file_get_contents(dirname(__DIR__) . '/app/IntranetDevAccess.php');
$login = substr($src, strpos($src, 'private static function login(array'), strpos($src, 'public static function serve(bool')-strpos($src, 'private static function login(array'));
check(strpos($login, 'self::loginRetryAfter(') < strpos($login, 'self::intra($scope)'), 'throttle before credential lookup');
check(strpos($login, 'self::recordLoginDenial(') > strpos($login, '} finally { $reader->desconectarBD(); }'), 'denial after completed lookup/cleanup');
check(substr_count($login, 'self::recordLoginDenial(')===1, 'single denial path');
check(str_contains($login, "header('Retry-After: '"), '429 retry hint');
check(strpos($login, "if ($"."status === 503)") < strrpos($login, "unset($"."_SESSION['usuari']"), '503 does not invalidate existing principal');
check(str_contains($login, "if ($"."attempt !== null) $"."_SESSION['dev_login_attempt'] = $"."attempt;"), 'logout preserves throttle');
check(substr_count($login, 'session_write_close()')===2, 'persist login/logout before redirect');
check(str_contains($src, 'DEV_ACCESS_CSRF_REQUIRED') && str_contains($src, 'DEV_ACCESS_DATABASE_IDENTITY_MISMATCH'), 'security checks retained');
$page = file_get_contents(dirname(__DIR__) . '/app/pages/alumnes-mostrar-alumne.php');
$access = file_get_contents(dirname(__DIR__) . '/app/IntranetStudentConsultationAccess.php');
check(str_contains($page, "$"."stage = $"."intraSessionStage"), 'page reports real bootstrap stage');
check(str_contains($access, "($"."intraSessionFailureStatus ?? 503) === 401 ? 401 : 503"), 'AJAX distinguishes 401 and 503');
// A stale, expired or malformed browser form must fail before credential lookup,
// preserve the throttle/principal and only link to a fresh GET.
$csrfFailure = new ReflectionMethod(IntranetDevAccess::class, 'csrfFailure');
$interactive = new ReflectionMethod(IntranetDevAccess::class, 'interactiveLoginPost');
$valid = str_repeat('a',64);
$other = str_repeat('b',64);
check($csrfFailure->invoke(null,$valid,$valid,true)===null,'existing session and exact token');
foreach ([null,[],1,'','abc',str_repeat('A',64)] as $invalid) {
    check($csrfFailure->invoke(null,$invalid,$valid,true)==='FORM_TOKEN_MISSING_OR_INVALID','invalid submitted token');
}
check($csrfFailure->invoke(null,$valid,$valid,false)==='SESSION_TOKEN_MISSING','new session cannot authorize submitted form');
check($csrfFailure->invoke(null,$valid,'invalid',true)==='SESSION_TOKEN_MISSING','invalid current session token');
check($csrfFailure->invoke(null,$other,$valid,true)==='TOKEN_MISMATCH','mismatched token');
check($interactive->invoke(null,false,'/',null,'text/html,application/xhtml+xml,*/*;q=0.8'),'ordinary browser login');
check($interactive->invoke(null,false,'/index.php?from=login',null,'text/html;q=0.8'),'index browser login');
foreach ([
    [true,'/',null,'text/html'],[false,'/','logout','text/html'],
    [false,'/home',null,'text/html'],[false,'/',null,'application/json'],
    [false,'/',null,'*/*'],[false,'/',null,'text/html;q=0'],
] as $request) check(!$interactive->invoke(null,...$request),'non-login HTML recovery excluded');
$denied = substr($src,strpos($src,'private static function csrfDenied'),strpos($src,'private static function sessionActorName')-strpos($src,'private static function csrfDenied'));
check(str_contains($denied,"http_response_code(403)") && str_contains($denied,'href="/"'),'403 with fresh login link');
check(str_contains($denied,"self::fail('DEV_ACCESS_CSRF_REQUIRED', 403)"),'existing JSON denial for API');
check(!str_contains($denied,'self::login(') && !str_contains($denied,'self::intra(')
    && !str_contains($denied,'session_regenerate_id') && !str_contains($denied,'$_SESSION')
    && !str_contains($denied,'recordLoginDenial'),'rejection cannot authenticate or change principal/throttle');
$serve = substr($src,strpos($src,'public static function serve(bool'),strpos($src,'public static function serveAvatar')-strpos($src,'public static function serve(bool'));
check(strpos($serve,'DEV_ACCESS_ORIGIN_REJECTED')<strpos($serve,'self::csrfFailure('),'origin check precedes CSRF');
check(strpos($serve,'self::csrfDenied(')<strpos($serve,'self::setup($scope)')
    && strpos($serve,'self::csrfDenied(')<strpos($serve,'self::login($scope)'),'reject before setup or login');
echo "PASS $checks checks\n";
