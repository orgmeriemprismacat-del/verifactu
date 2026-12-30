<?php
declare(strict_types=1);
// No live DB/transport. Exercise the same selected-document projector and scope boundary.
require_once dirname(__DIR__).'/app/IntranetPayerFiscalContext.php';
require_once dirname(__DIR__).'/app/SifInternalApiClient.php';
function check(bool $value,string $message):void { if (!$value) throw new LogicException($message); }
function denied(Closure $f):void {
    try { $f(); } catch (RuntimeException $e) { return; }
    throw new LogicException('Expected denial');
}
$uuid='10000000-0000-4000-8000-000000000001';
$rect='10000000-0000-4000-8000-000000000002';
$foreign='10000000-0000-4000-8000-000000000003';
$make=static function(string $uuid,int $id,bool $r,bool $old):array {
    return ['ok'=>true,'invoice'=>['uuid_factura'=>$uuid,'num_visible'=>$r?'R-1':'F-1',
        'data_emissio'=>'2026-12-27','estat_factura'=>$old?'RECTIFIED':'ISSUED','estat_cobrament'=>'PENDING',
        'is_rectificative'=>$r,'is_rectified_original'=>$old,'is_historical'=>false,
        'billing'=>['nif'=>'PRIVATE-DO-NOT-EXPOSE']],
        'relations'=>[['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>$id]],
        'lines'=>[],'resolved_relations'=>[],'documents'=>[]];
};
$response=['ok'=>true,'read_only'=>true,'projection'=>'FULL','coverage'=>'SELECTED_DOCUMENTS',
    'person'=>['anchor_enrollment_id'=>8,'enrollment_ids'=>[8]],
    'enrollments'=>[['ID'=>8,'DNI'=>'FIXTURE']],
    'invoices'=>[$make($uuid,8,false,true),$make($rect,8,true,false),$make($foreign,9,false,false)]];
$out=IntranetPayerFiscalContext::project($response,8,'FIXTURE');
check(count($out)===2,'Exact selected enrollment');
check($out[0]['rectified_original']===true&&$out[1]['rectificative']===true,'Fiscal classifications');
check($out[0]['before_payment']===null,'Selected-document response may omit before payment');
check(!isset($out[0]['billing'])&&!isset($out[0]['pdf_ids'])&&$out[0]['pending']===null,'No private data or inferred debt');
denied(fn()=>IntranetPayerFiscalContext::project(['coverage'=>'OTHER']+$response,8,'FIXTURE'));
$missing=$response;
unset($missing['invoices'][0]['invoice']['is_rectificative']);
denied(fn()=>IntranetPayerFiscalContext::project($missing,8,'FIXTURE'));
$wrongType=$response;
$wrongType['invoices'][1]['invoice']['is_historical']='false';
denied(fn()=>IntranetPayerFiscalContext::project($wrongType,8,'FIXTURE'));

denied(fn()=>IntranetPayerFiscalContext::project($response,8,'OTHER'));
denied(fn()=>IntranetPayerFiscalContext::project(['invoices'=>[$response['invoices'][0],$response['invoices'][0]]]+$response,8,'FIXTURE'));

$reflection=new ReflectionClass(SifInternalApiClient::class);
$transport=$reflection->newInstanceWithoutConstructor();
$reflection->getProperty('devScope')->setValue($transport,'PAYER');
$guard=$reflection->getMethod('assertScopedRequest');
$path='/api/payment-access/current-invitation.php';
$guard->invoke($transport,'https://pay-dev.prisma.cat'.$path,$path,['action'=>'READ_LINK']);
denied(fn()=>$guard->invoke($transport,'https://pay-dev.prisma.cat'.$path,$path,['action'=>'SET']));
denied(fn()=>$guard->invoke($transport,'https://pay.example.org'.$path,$path,['action'=>'READ_LINK']));
denied(fn()=>$guard->invoke($transport,'https://pay-dev.prisma.cat/api/factures/query.php','/api/factures/query.php',['action'=>'search']));
// Exercise the real scoped constructor without any network request. Even
// unavailable/unrelated invoice and money configuration must not block PAYER;
// it is never used as a destination for either signed owner.
$fixtureEnvironment=[
    'SIF_ENV'=>'development',
    'SIF_INTERNAL_API_KEY_ID'=>'offline-payer-fixture',
    'SIF_INTERNAL_API_SECRET'=>str_repeat('f',64),
    'SIF_INTERNAL_API_URL'=>'https://unrelated.invalid/api/other.php',
    'SIF_INTERNAL_QUERY_API_URL'=>'https://unrelated.invalid/api/query.php',
    'SIF_INTERNAL_API_SIGNED_PATH'=>'/api/other.php',
    'SIF_PAYMENT_API_URL'=>'not-configured',
    'SIF_STUDENT_ECONOMIC_API_URL'=>'https://unrelated.invalid/api/economics.php'
];
$previousEnvironment=[];
foreach ($fixtureEnvironment as $key=>$value) {
    $previousEnvironment[$key]=getenv($key);
    putenv($key.'='.$value);
}
try {
    $scoped=SifInternalApiClient::forStudentConsultation('PAYER');
    $contact='/api/payment-access/contact.php';
    $invitation='/api/payment-access/current-invitation.php';
    $origin='https://pay-dev.prisma.cat';
    $baseUrl=$reflection->getProperty('url')->getValue($scoped);
    $basePath=$reflection->getProperty('signedPath')->getValue($scoped);
    check($baseUrl===$origin.$contact&&$basePath===$contact,'Canonical PAYER owner independent of invoice configuration');
    $derive=$reflection->getMethod('urlWithPath');
    check($derive->invoke($scoped,$baseUrl,$contact,$basePath)===$origin.$contact,'Contact path');
    check($derive->invoke($scoped,$baseUrl,$invitation,$basePath)===$origin.$invitation,'Invitation path');
    foreach (['READ','SET','REVOKE','READ_RECEIPT','WITHDRAW_ACCESS'] as $action)
        $guard->invoke($scoped,$origin.$contact,$contact,['action'=>$action]);
    $guard->invoke($scoped,$origin.$invitation,$invitation,['action'=>'READ_LINK']);
    denied(fn()=>$guard->invoke($scoped,'https://unrelated.invalid'.$contact,$contact,['action'=>'READ']));
    denied(fn()=>$guard->invoke($scoped,$origin.$contact,$contact,['action'=>'REGISTER_PAYMENT']));
    denied(fn()=>$guard->invoke($scoped,$origin.$invitation,$invitation,['action'=>'SET']));
    denied(fn()=>$guard->invoke($scoped,$origin.'/api/payments/register.php','/api/payments/register.php',['action'=>'SET']));
    denied(fn()=>SifInternalApiClient::forStudentConsultation('STUDENT_READ'));
    putenv('SIF_INTERNAL_API_KEY_ID');
    denied(fn()=>SifInternalApiClient::forStudentConsultation('PAYER'));
    putenv('SIF_INTERNAL_API_KEY_ID=offline-payer-fixture');
    putenv('SIF_INTERNAL_API_SECRET');
    denied(fn()=>SifInternalApiClient::forStudentConsultation('PAYER'));
    putenv('SIF_ENV=preproduction');
    denied(fn()=>new SifInternalApiClient(devScope:'PAYER'));
} finally {
    foreach ($previousEnvironment as $key=>$value) putenv($value===false?$key:$key.'='.$value);
}
// New canonical UC007 page: MINIMAL flags are not negative evidence.
$ucRow=['reference'=>'R-1','state'=>'RECTIFIED','rectificative'=>true,'rectified_original'=>false,
    'historical'=>false,'pdf_ids'=>[5],'billing'=>['nif'=>'PRIVATE'],'pending'=>99];
$ucPage=['ok'=>true,'id'=>8,'coverage'=>'SELECTED_DOCUMENTS','documents'=>[$ucRow],
    'offset'=>20,'has_more'=>false,'next_offset'=>21];
$result=IntranetPayerFiscalContext::projectUc007($ucPage,8,20);
check($result['source']==='UC007'&&$result['offset']===20&&$result['next_offset']===21,'UC007 page scope');
check($result['items'][0]['rectificative']===true&&$result['items'][0]['classification_known']===false,'Positive classification only');
check(!isset($result['items'][0]['pdf_ids'])&&!isset($result['items'][0]['billing'])&&$result['items'][0]['pending']===null,'No private data or debt');
$ordinary=$ucPage;
$ordinary['documents'][0]['rectificative']=false;
check(IntranetPayerFiscalContext::projectUc007($ordinary,8,20)['items'][0]['classification_known']===false,'Do not infer ordinary from negatives');
denied(fn()=>IntranetPayerFiscalContext::projectUc007($ucPage,9,20));
denied(fn()=>IntranetPayerFiscalContext::projectUc007($ucPage,8,0));
denied(fn()=>IntranetPayerFiscalContext::projectUc007(['has_more'=>true]+$ucPage,8,20));
denied(fn()=>IntranetPayerFiscalContext::projectUc007(['next_offset'=>20]+$ucPage,8,20));
$invalid=$ucPage;unset($invalid['documents'][0]['historical']);
denied(fn()=>IntranetPayerFiscalContext::projectUc007($invalid,8,20));
echo "PASS selected fiscal context and strict PAYER transport\n";
