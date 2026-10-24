<?php

declare(strict_types=1);

// No real DB, HMAC, PHP server, SMTP, bank, AEAT or writing filesystem.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root=dirname(__DIR__);
$endpoint=file_get_contents($root.'/public/api/discount-sensitive/projection.php');
$config=file_get_contents($root.'/config/uc020b-projection.php');
$application=file_get_contents($root.'/src/Service/SensitiveDiscountProjectionApplication.php');
$factory=file_get_contents($root.'/src/Service/SensitiveDiscountProjectionServiceFactory.php');
$reconfirmation=file_get_contents($root.'/src/Service/SensitiveDiscountProjectionReconfirmation.php');
$web=file_get_contents($root.'/src/Service/SensitiveDiscountProjectionWebConnection.php');
if (!is_string($endpoint)||!is_string($config)||!is_string($application)
    ||!is_string($factory)||!is_string($web)||!is_string($reconfirmation)) {
    fwrite(STDERR,"[FAIL] missing projection runtime file\n");exit(1);
}
$checks=[
    'endpoint explicitly DEV-only disabled by default'=>
        str_contains($endpoint,"getenv('SIF_UC020B_PROJECTION_DEV_ENABLED') !== '1'"),
    'HMAC signer before application and WEB account'=>
        strpos($endpoint,'->authenticate(')!==false
        && strpos($endpoint,'->authenticate(')<strpos($endpoint,'SensitiveDiscountProjectionWebConnection::open('),
    'request body bounded before HMAC' =>
        strpos($endpoint,"4097")!==false
        && strpos($endpoint,'4097')<strpos($endpoint,'->authenticate('),
    'exact signed URI; no fallback payment path'=>
        str_contains($endpoint,"'/api/discount-sensitive/projection.php'"),
    'POST-only and JSON-only internal route'=>
        str_contains($endpoint,"'REQUEST_METHOD'")
        && str_contains($endpoint,"application/json"),
    'no request parameter can select factory path'=>
        !str_contains($endpoint,'hooks_path')
        && str_contains($factory,"config/private/uc020b-projection-hooks.php"),
    'no public exception message printed'=>
        !str_contains($endpoint,'$error->getMessage()')
        && str_contains($endpoint,'UC020B_PROJECTION_REJECTED'),
    'signed identity never comes from projection JSON'=>
        str_contains($application, '$signedActor[\'actor_id\'] ?? null'),
    'client-supplied price not accepted'=>
        !str_contains($application, '$request[\'proposed_net\']')
        && str_contains($application,'$this->preflight->inspect('),
    'never permit payment in response'=>
        str_contains($endpoint,"'payment_enabled'=>false")
        && str_contains($application,"'payment_enabled' => false"),
    'WEB writer has physically verified schema name'=>
        str_contains($web, '($rows[0][\'schema_name\'] ?? null) !== \'web_dev\''),
    'WEB writer requires autocommit'=>
        str_contains($web, '(string)($rows[0][\'autocommit_enabled\'] ?? \'\') !== \'1\''),
    'private hooks are seven closures'=>
        str_contains($factory,"'no_economic_effects','resolve_quote'")
        && str_contains($factory,"'verify_consent','payment_fence'"),
    'write/finalize fences not deduced from client'=>
        str_contains($factory, '$hooks[\'payment_fence\']') && !str_contains($factory,'return true; // payment'),
    'business request passed to approved consent provider'=>
        str_contains($factory, "['verify_consent'])(".'$actor, $requestId, $proposal, $proof)')
        && str_contains($reconfirmation, '($actor, $requestId, $freshProposal, $opaqueConfirmation)'),
];
$pass=0;$fail=0;
foreach($checks as $name=>$ok) {
    if($ok){++$pass;echo "[PASS] {$name}\n";}
    else{++$fail;fwrite(STDERR,"[FAIL] {$name}\n");}
}
// Executable shape check without loading secrets or an actual private provider.
$example=require $root.'/config/uc020b-projection-hooks.example.php';
check(is_array($example)
    && isset($example['verify_consent'])
    && $example['verify_consent'] instanceof \Closure
    && (new \ReflectionFunction($example['verify_consent']))->getNumberOfRequiredParameters()===4,
    'private hook example requires actor, business request ID, proposal and proof');
$vars=[
    'SIF_ENV',
    'SIF_UC020B_PROJECTION_DEV_ENABLED',
    'SIF_UC020B_PROJECTION_ROLES_JSON',
    'SIF_UC020B_PROJECTION_GRANT_CODES_JSON',
    'SIF_UC020B_PROJECTION_PENDING_STATUSES_JSON',
    'SIF_UC020B_PROJECTION_WEB_WRITE_DSN',
    'SIF_UC020B_PROJECTION_WEB_WRITE_USER',
    'SIF_UC020B_PROJECTION_WEB_WRITE_PASSWORD',
];
$prior=[];
foreach($vars as $v){$prior[$v]=getenv($v);putenv($v);}
$disabled=static function(int $code)use($root):bool {
    try{require $root.'/config/uc020b-projection.php';return false;}
    catch(\RuntimeException $error){return $error->getCode()===$code;}
};
try {
    check($disabled(503),'no environment enablement refuses runtime');
    putenv('SIF_ENV=production');putenv('SIF_UC020B_PROJECTION_DEV_ENABLED=1');
    check($disabled(503),'production cannot enable projection route');
    putenv('SIF_ENV=development');
    check($disabled(503),'DEV without explicit grants and policies refuses runtime');
}finally {
    foreach($prior as $name=>$value) {
        if($value===false)putenv($name);
        else putenv($name.'='.$value);
    }
}
function check(bool $condition,string $name):void {
    global $pass,$fail;
    if($condition){++$pass;echo "[PASS] {$name}\n";}
    else{++$fail;fwrite(STDERR,"[FAIL] {$name}\n");}
}
echo "UC020b projection route/config no-DB: {$pass} PASS / {$fail} FAIL\n";
exit($fail ? 1 : 0);
