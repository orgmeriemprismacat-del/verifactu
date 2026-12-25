<?php
declare(strict_types=1);
require __DIR__.'/../app/IntranetTpvInspection.php';
require __DIR__.'/../app/SifInternalApiClient.php';
$cases=[
    [['_http_status'=>404,'_tpv_failure'=>'NON_JSON'],'TPV_ENDPOINT'],
    [['_http_status'=>401],'TPV_AUTH'],
    [['_http_status'=>403],'TPV_ROLE_OR_ENVIRONMENT'],
    [['_http_status'=>302],'TPV_REDIRECT'],
    [['_http_status'=>500,'error'=>'hidden'],'TPV_UPSTREAM'],
    [['_http_status'=>200,'_tpv_failure'=>'NON_JSON'],'TPV_NON_JSON'],
    [['_tpv_failure'=>'TRANSPORT'],'TPV_TRANSPORT'],
    [['_tpv_failure'=>'CLIENT_CONFIG'],'TPV_CLIENT_CONFIG'],
    [['_tpv_failure'=>'CLIENT_ENVIRONMENT'],'TPV_CLIENT_ENVIRONMENT'],
    [['_http_status'=>503,'diagnostic_code'=>'TPV_PAY_QUERY','diagnostic_ref'=>'0123456789abcdef','error'=>'private-secret'], 'TPV_PAY_QUERY'],
    [['_http_status'=>503,'diagnostic_code'=>'TPV_PAY_AUTH_CONFIG'],'TPV_PAY_AUTH_CONFIG'],
    [['_http_status'=>503,'diagnostic_code'=>'TPV_PAY_AUTH_JOURNAL'],'TPV_PAY_AUTH_JOURNAL'],
    [['_http_status'=>409,'diagnostic_code'=>'TPV_PAY_AUTH_REPLAY'],'TPV_PAY_AUTH_REPLAY'],
    [['_http_status'=>503,'diagnostic_code'=>'TPV_PAY_SCHEMA'],'TPV_PAY_SCHEMA'],
    [['_http_status'=>503,'diagnostic_code'=>'UNTRUSTED_BODY','diagnostic_ref'=>'private-secret'],'TPV_UPSTREAM'],
];
foreach($cases as [$reply,$expected]){
    $d=IntranetTpvInspection::diagnostic($reply);
    if($d['code']!==$expected||!preg_match('/^[a-f0-9]{16}$/D',$d['reference'])||str_contains(json_encode($d),'private-secret'))
        throw new RuntimeException('Unexpected diagnostic: '.json_encode($d));
    if($expected==='TPV_PAY_QUERY'&&$d['pay_reference']!=='0123456789abcdef')throw new RuntimeException('Remote reference missing');
}
$d=IntranetTpvInspection::diagnostic(['_http_status'=>200,'ok'=>true],true);
if($d['code']!=='TPV_CONTRACT')throw new RuntimeException('Contract mismatch hidden');
putenv('SIF_ENV=development');
$client=new SifInternalApiClient(url:'https://pay.prisma.cat/api/factures/query.php',keyId:'fixture',secret:'fixture');
if($client->inspectTpvFile('actor',['78'],[])['_tpv_failure']!=='CLIENT_ENVIRONMENT') throw new RuntimeException('Wrong environment accepted');
echo "PASS FAC001 diagnostic codes, safe references, no raw body, origin fail-closed\n";
