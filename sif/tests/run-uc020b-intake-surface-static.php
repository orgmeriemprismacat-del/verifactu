<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {http_response_code(404);exit(1);}
$root=dirname(__DIR__,2);
$paths=[
    'authority'=>'sif/src/Service/SensitiveDiscountCaseIntakeAuthority.php',
    'config'=>'sif/config/uc020b-intake.php',
    'api'=>'sif/public/api/discount-sensitive/intake.php',
    'ddl'=>'sif/database/migrations/2026_10_17_000020_uc020b_operation_request_grant.sql',
    'client'=>'intranet/SifInternalSensitiveDiscountIntakeClient.php',
    'handler'=>'intranet/app/ajax/alumnes/requestSensitiveDiscountCase.php',
    'gate'=>'intranet/UC020bSecretaryEvidenceGate.php',
    'evidence'=>'intranet/app/ajax/alumnes/manageSensitiveDiscountEvidence.php',
    'page'=>'intranet/validar-descomptes-sensibles.php',
];
$source=[];
foreach($paths as $key=>$path){
    $source[$key]=@file_get_contents($root.'/'.$path);
    if(!is_string($source[$key])){fwrite(STDERR,'[FAIL] Missing '.$path.PHP_EOL);exit(1);}
}
$checks=[
    'API DEV-only feature'=>str_contains($source['api'],"SIF_UC020B_INTAKE_DEV_ENABLED"),
    'API HMAC signature'=>str_contains($source['api'],"->authenticate("),
    'API fixed canonical route'=>str_contains($source['api'],"'/api/discount-sensitive/intake.php'"),
    'API allowlisted payload'=>str_contains($source['api'],"['action','discount_type','request_id','subject_party_key','uuid_operation']"),
    'API only creates pending case'=>str_contains($source['api'],"'status'=>'PENDING'"),
    'API never grants payment'=>str_contains($source['api'],"'payment_enabled'=>false"),
    'API generic error'=>str_contains($source['api'],"'UC020B_INTAKE_REJECTED'"),
    'API confirms RFC4122 UUID4 shape'=>str_contains($source['api'],"4[a-f0-9]{3}-[89ab][a-f0-9]{3}"),
    'policy has no default approved rules'=>str_contains($source['config'],"getenv('SIF_UC020B_INTAKE_RULES_JSON')")||str_contains($source['config'],"\$decode('SIF_UC020B_INTAKE_RULES_JSON')"),
    'policy requires explicit actor role'=>str_contains($source['authority'],"request_roles"),
    'policy requires operation grant'=>str_contains($source['authority'],"FROM uc020b_operation_request_grant"),
    'policy checks revocation/expiry'=>str_contains($source['authority'],"REVOKED_AT IS NULL AND EXPIRES_AT>UTC_TIMESTAMP()"),
    'policy locks scope'=>str_contains($source['authority'],"LIMIT 2 FOR UPDATE"),
    'policy requires product code'=>str_contains($source['authority'],"product_codes"),
    'policy returns only request rule'=>str_contains($source['authority'],"'configured'=>true"),
    'DDL no default grants'=>!preg_match('/INSERT\s+INTO\s+uc020b_operation_request_grant/i',$source['ddl']),
    'DDL FK uses operation collation'=>str_contains($source['ddl'],'UUID_OPERATION CHAR(36) NOT NULL'),
    'client strict HTTPS host'=>str_contains($source['client'],"pay-dev.prisma.cat")&&str_contains($source['client'],"'https'"),
    'client HMAC header'=>str_contains($source['client'],"X-SIF-Signature: "),
    'client uses separate business request'=>str_contains($source['client'],"'request_id'"),
    'INTRA endpoint credential recheck'=>str_contains($source['handler'],"inc/comprovarSessio.php"),
    'INTRA endpoint checks CSRF'=>str_contains($source['handler'],"::csrf("),
    'INTRA endpoint uses distinct action role'=>str_contains($source['handler'],"'request-case'"),
    'INTRA endpoint refuses amounts'=>str_contains($source['handler'],"['csrfToken','discount_type','request_id','subject_party_key','uuid_operation']"),
    'evidence endpoint refuses new action'=>str_contains($source['evidence'],"if(\$action==='request-case')"),
    'page opens pending case via POST'=>str_contains($source['page'],"requestSensitiveDiscountCase.php"),
    'page reuses business request id'=>str_contains($source['page'],"if(!intakeRequestId)intakeRequestId=crypto.randomUUID()"),
    'page never sends prices'=>!str_contains($source['page'],"p.append('price'")&&!str_contains($source['page'],"p.append('amount'"),
    'page fills returned validation uuid'=>str_contains($source['page'],"uuid.value=String(reply.result.uuid_validation)"),
];
$pass=0;$fail=0;
foreach($checks as $label=>$ok){
    if($ok){++$pass;echo '[PASS] '.$label.PHP_EOL;}
    else{++$fail;fwrite(STDERR,'[FAIL] '.$label.PHP_EOL);}
}
echo 'UC020b intake wiring: '.$pass.' PASS / '.$fail.' FAIL'.PHP_EOL;
exit($fail?1:0);
