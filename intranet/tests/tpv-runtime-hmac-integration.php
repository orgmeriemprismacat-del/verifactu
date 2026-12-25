<?php
declare(strict_types=1);
// No hosting or real credentials: exercise the exact runtime resolver,
// signed request envelope and PAY authenticator against a SQLite replay journal.
require __DIR__.'/../app/SifInternalApiClient.php';
require __DIR__.'/../../sif/src/Exception/SifException.php';
require __DIR__.'/../../sif/src/Repository/InternalApiRequestRepository.php';
require __DIR__.'/../../sif/src/Service/InternalApiAuthenticator.php';
require __DIR__.'/../../sif/src/Service/TpvMovementInspection.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\TpvMovementInspection;

function check(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
}
$resolver=new ReflectionMethod(SifInternalApiClient::class,'tpvRuntimeConfiguration');
$resolve=static fn()=> $resolver->invoke(null);
$path='/api/payments/inspect-tpv.php';
$payload=['action'=>'inspect_tpv_file','rows'=>[['source_line'=>2,'ds_order'=>'00001234','movement_type'=>'CHARGE','amount'=>'80.00','movement_date'=>'2022-04-21']]];
putenv('SIF_ENV=development');
putenv('SIF_INTERNAL_API_URL');
putenv('SIF_INTERNAL_QUERY_API_URL');
putenv('SIF_INTERNAL_API_KEY_ID=fixture-key');
putenv('SIF_INTERNAL_API_SECRET=fixture-secret');
putenv('SIF_COURSE_CHANGE_API_URL=http://unrelated.invalid/preview.php');
$genericUnavailable=false;
try {new SifInternalApiClient();} catch (RuntimeException $e) {$genericUnavailable=true;}
check($genericUnavailable,'the general client cannot initialize without its generic query URL');
$config=$resolve();
check($config===['url'=>'https://pay-dev.prisma.cat','key_id'=>'fixture-key','secret'=>'fixture-secret'],'TPV origin and HMAC do not require unrelated channel URLs');
putenv('SIF_INTERNAL_QUERY_API_URL=https://pay-dev.prisma.cat/api/factures/query.php');
check(!isset($resolve()['_tpv_failure']),'valid query URL accepted');
putenv('SIF_INTERNAL_API_URL=https://pay-dev.prisma.cat:443/legacy/api/factures/query.php');
$genericUnavailable=false;
try {new SifInternalApiClient();} catch (RuntimeException $e) {$genericUnavailable=true;}
check($genericUnavailable,'the general client also rejects an unrelated malformed optional URL with a valid query origin');
check(!isset($resolve()['_tpv_failure']),'valid explicit same origin accepted');
foreach (['https://pay.prisma.cat','https://pay-pre.prisma.cat','http://pay-dev.prisma.cat','https://pay-dev.prisma.cat:444','https://test@pay-dev.prisma.cat','https://pay-dev.prisma.cat?x=1','https://pay-dev.prisma.cat#x'] as $url) {
    putenv('SIF_INTERNAL_API_URL='.$url);
    check(SifInternalApiClient::inspectTpvFileFromRuntime('fixture',[78],$payload)['_tpv_failure']==='CLIENT_ENVIRONMENT','wrong origin rejected before HTTP');
}
putenv('SIF_INTERNAL_API_URL');
putenv('SIF_INTERNAL_QUERY_API_URL=https://pay-pre.prisma.cat/api/factures/query.php');
check(SifInternalApiClient::inspectTpvFileFromRuntime('fixture',[78],$payload)['_tpv_failure']==='CLIENT_ENVIRONMENT','wrong fallback origin rejected');
putenv('SIF_INTERNAL_QUERY_API_URL');
putenv('SIF_ENV=preproduction');
check(SifInternalApiClient::inspectTpvFileFromRuntime('fixture',[78],$payload)['_tpv_failure']==='CLIENT_ENVIRONMENT','no cross-environment fallback');
putenv('SIF_ENV=development');
putenv('SIF_INTERNAL_API_SECRET');
check(SifInternalApiClient::inspectTpvFileFromRuntime('fixture',[78],$payload)['_tpv_failure']==='CLIENT_CONFIG','missing credentials rejected');
putenv('SIF_INTERNAL_API_SECRET=fixture-secret');
$config=$resolve();
$envelope=new ReflectionMethod(SifInternalApiClient::class,'signedEnvelope');
[$headers,$body]=$envelope->invoke(null,$path,'fixture',[78,'78','admin'],$payload,$config['key_id'],$config['secret']);
$server=[];
foreach ($headers as $header) {
    [$name,$value]=explode(': ',$header,2);
    $server['HTTP_'.strtoupper(str_replace('-','_',$name))]=$value;
}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE internal_api_request (REQUEST_ID TEXT PRIMARY KEY, KEY_ID TEXT, ACTOR_ID TEXT, ACTOR_ROLES TEXT, HTTP_METHOD TEXT, REQUEST_PATH TEXT, BODY_HASH TEXT, REQUESTED_AT TEXT)');
$auth=new InternalApiAuthenticator($db,new InternalApiRequestRepository(),'fixture-key','fixture-secret');
$actor=$auth->authenticate($server,$body,'POST',$path);
check($actor['roles']===['78','ADMIN'] && $actor['actor_id']==='fixture','numeric role 78 and same signature accepted by real authenticator');
check(count(TpvMovementInspection::validate(json_decode($body,true)))===1,'same signed data accepted by PAY validator');
check((int)$db->query('SELECT COUNT(*) FROM internal_api_request')->fetchColumn()===1,'one technical claim');
foreach ([[$body,$path,409],[$body.' ',$path,401],[$body,'/api/payments/reconcile.php',401]] as [$raw,$route,$status]) {
    try {$auth->authenticate($server,$raw,'POST',$route); throw new RuntimeException('Invalid signature/replay accepted');}
    catch(SifException $e) {check($e->getCode()===$status,'expected authentication rejection');}
}
check((int)$db->query('SELECT COUNT(*) FROM internal_api_request')->fetchColumn()===1,'replay/tampering did not add claims');
$httpStatus=new ReflectionMethod(SifInternalApiClient::class,'httpStatus');
check($httpStatus->invoke(null,['HTTP/1.1 100 Continue','HTTP/1.1 503 Service Unavailable'])===503,'final status after informational response');
echo "PASS FAC001 runtime isolation, canonical DEV origin, real HMAC and replay claim, final HTTP status\n";
