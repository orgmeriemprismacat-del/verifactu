<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetLegacyDatabaseConfig.php';
require_once __DIR__.'/../app/RefundRegistrationClient.php';
require_once __DIR__.'/../app/SifInternalApiClient.php';

function check(bool $ok,string $label):void {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
function blocked(callable $fn,int $code,string $label):void {
    try { $fn(); } catch (RuntimeException $e) { check($e->getCode()===$code,$label); return; }
    throw new RuntimeException('Unexpectedly allowed: '.$label);
}
putenv('SIF_ENV=development');
foreach (['HOST'=>'fixture.invalid','NAME'=>'dbmood','USER'=>'student_fixture','PASSWORD'=>'test_fixture_only','PORT'=>'3306'] as $k=>$v)
    putenv('INTRA_LEGACY_MOODLE_DB_'.$k.'='.$v);
putenv('INTRA_MOODLE_CURRENT_DEV_DATABASE=dbmood');
check(IntranetLegacyDatabaseConfig::read('MOODLE',true)['name']==='dbmood','explicit current Moodle read pin');
require_once __DIR__.'/../app/ConnexioMoodle.php';
$moodle=new ConnexioMoodle(studentRead:true);
blocked(fn()=>$moodle->prepare('UPDATE mdl_user SET deleted=1'),403,'scoped campus reader rejects writes before connection');
blocked(fn()=>$moodle->consultarBD('SET SESSION TRANSACTION READ WRITE'),403,'scoped campus reader rejects changing session mode');
blocked(fn()=>$moodle->prepare('SELECT * FROM mdl_user'),403,'scoped campus reader forbids arbitrary reads');

blocked(fn()=>IntranetLegacyDatabaseConfig::read('MOODLE'),503,'ordinary writer cannot use dbmood DEV pin');
putenv('INTRA_MOODLE_CURRENT_DEV_DATABASE');
blocked(fn()=>IntranetLegacyDatabaseConfig::read('MOODLE',true),503,'missing pin fails closed');
putenv('INTRA_MOODLE_CURRENT_DEV_DATABASE=other_dev');
blocked(fn()=>IntranetLegacyDatabaseConfig::read('MOODLE',true),503,'mismatched pin fails closed');
putenv('INTRA_LEGACY_MOODLE_DB_NAME=arbitrary_prod');
putenv('INTRA_MOODLE_CURRENT_DEV_DATABASE=arbitrary_prod');
blocked(fn()=>IntranetLegacyDatabaseConfig::read('MOODLE',true),503,'other production-looking database rejected');
putenv('INTRA_LEGACY_MOODLE_DB_NAME=moodle_dev');
putenv('INTRA_MOODLE_CURRENT_DEV_DATABASE=moodle_dev');
check(IntranetLegacyDatabaseConfig::read('MOODLE',true)['name']==='moodle_dev','existing DEV campus naming remains valid');
putenv('SIF_ENV=preproduction');
blocked(fn()=>IntranetLegacyDatabaseConfig::read('MOODLE',true),503,'no scoped DEV relaxation in PRE');
putenv('SIF_ENV=development');
putenv('INTRA_PENDING_REFUNDS_DEV=1');
putenv('SIF_INTERNAL_API_KEY_ID=fixture');
putenv('SIF_INTERNAL_API_SECRET='.str_repeat('x',40));
putenv('SIF_INTERNAL_REFUND_REGISTRATION_API_URL=https://writer.invalid/writer');
putenv('SIF_INTERNAL_REFUND_REGISTRATION_SIGNED_PATH=/writer');
$transportCalls=0;
$client=new RefundRegistrationClient(static function($url,$headers,$body)use(&$transportCalls):array{
    $transportCalls++;
    $expected='https://pay-dev.prisma.cat/api/payments/pending-refunds.php';
    check($url===$expected,'canonical wallet URL independent of unrelated writer config');
    $map=[];
    foreach ($headers as $header) { [$k,$v]=explode(': ',$header,2);$map[$k]=$v; }
    $signature=hash_hmac('sha256',implode("\n",['POST','/api/payments/pending-refunds.php',$map['X-SIF-Timestamp'],$map['X-SIF-Request-Id'],
        'fixture-actor','FAC044_READ',hash('sha256',$body)]),str_repeat('x',40));
    check(hash_equals($signature,$map['X-SIF-Signature']),'wallet HMAC binds exact endpoint, actor and body');
    check(json_decode($body,true)===['action'=>'wallet_summary','enrollment_id'=>42,'dni'=>'fixture-dni'],'wallet scope exact');
    return [503,'{"ok":false}'];
},true);
$command=['action'=>'wallet_summary','enrollment_id'=>42,'dni'=>'fixture-dni'];
$r=$client->pendingCases('fixture-actor',['FAC044_READ'],$command);
check($r['_http_status']===503&&preg_match('/^[a-f0-9]{16}$/D',$r['_wallet_read_reference'])===1,'upstream error has safe reference, not fabricated success');
blocked(fn()=>$client->pendingCases('fixture-actor',['FAC044_WRITE'],$command),403,'wallet requires FAC044_READ');
blocked(fn()=>$client->pendingCases('fixture-actor',['FAC044_READ'],$command+['extra'=>1]),403,'wallet rejects extra fields');
blocked(fn()=>$client->pendingCases('fixture-actor',['FAC044_READ'],['action'=>'confirm_refund']),403,'wallet cannot send pending-case writes');
blocked(fn()=>$client->request('fixture-actor',['FAC044_READ'],['action'=>'confirm_refund']),403,'wallet cannot send refund commands');
blocked(fn()=>$client->importStagedEvidence('fixture-actor',['FAC044_READ'],str_repeat('a',64)),403,'wallet cannot import evidence');
check($transportCalls===1,'blocked operations never reached transport');
putenv('INTRA_PENDING_REFUNDS_DEV=0');
blocked(fn()=>new RefundRegistrationClient(null,true),503,'existing gate preserved');
putenv('INTRA_PENDING_REFUNDS_DEV=1');
putenv('SIF_ENV=preproduction');
blocked(fn()=>new RefundRegistrationClient(null,true),503,'wallet scoped to DEV');
putenv('SIF_ENV=development');
$scoped=SifInternalApiClient::forStudentConsultation();
$assert=new ReflectionMethod($scoped,'assertScopedRequest');
$path='/api/students/economics.php';$url='https://pay-dev.prisma.cat'.$path;
$assert->invoke($scoped,$url,$path,['action'=>'student_consultation_family_history','id_insc'=>42]);
check(true,'signed consultation family action in read allowlist');
blocked(fn()=>$assert->invoke($scoped,$url,$path,['action'=>'manual_workspace_family_history','id_insc'=>42]),403,'manual workspace-only action remains unavailable');
blocked(fn()=>$assert->invoke($scoped,'https://pay.prisma.cat'.$path,$path,['action'=>'student_consultation_family_history','id_insc'=>42]),403,'family lookup disallows production PAY transport');
