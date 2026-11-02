<?php
declare(strict_types=1);

$web = dirname(__DIR__,2) . '/web';
require $web . '/app/PrismaWebLayout.php';
require PrismaWebLayout::path('inc/Uc111PortalEvidenceSignedProtocol.php');
require PrismaWebLayout::path('inc/Uc111PortalEvidencePrivateClient.php');
require PrismaWebLayout::path('inc/Uc111PortalEvidenceAdmission.php');
$pass=0;
function ok(bool $cond):void {global $pass;if(!$cond)throw new RuntimeException('UC111 offline contract failed');$pass++;}
function deny(callable $fn):void {global $pass;try{$fn();}catch(RuntimeException|InvalidArgumentException $e){$pass++;return;}throw new RuntimeException('Expected UC111 refusal');}

$valid=['id_insc'=>'12','moodle_origin'=>'https://campus.example.test','moodle_user_id'=>'741',
    'moodle_username'=>'student.one','mime_type'=>'application/pdf','evidence_base64'=>base64_encode('%PDF-1.7 synthetic')];
$body=json_encode($valid,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
$secret=str_repeat('q',48);
$ts=1770000000;
$headers=Uc111PortalEvidenceSignedProtocol::sign($body,$secret,$ts,str_repeat('a',32));
$server=['REQUEST_METHOD'=>'POST','CONTENT_TYPE'=>'application/json'];
foreach($headers as $key=>$v){if(str_starts_with($key,'X-'))$server['HTTP_'.strtoupper(str_replace('-','_',$key))]=$v;}
putenv('UC111_PORTAL_EVIDENCE_HMAC_SECRET='.$secret);
$data=Uc111PortalEvidenceSignedProtocol::verify($server,$body,$ts);
ok($data['id_insc']==='12' && $data['moodle_user_id']==='741');
ok($data['evidence_bytes']==='%PDF-1.7 synthetic');
ok(!isset($data['evidence_base64']));
deny(static fn()=>Uc111PortalEvidenceSignedProtocol::verify($server,$body.' ',$ts));
deny(static fn()=>Uc111PortalEvidenceSignedProtocol::verify($server,$body,$ts+91));
deny(static fn()=>Uc111PortalEvidenceSignedProtocol::verify(array_replace($server,['REQUEST_METHOD'=>'GET']),$body,$ts));
deny(static fn()=>Uc111PortalEvidenceSignedProtocol::verify(array_replace($server,['HTTP_X_UC111_EVIDENCE_SIGNATURE'=>str_repeat('0',64)]),$body,$ts));
putenv('SIF_INTERNAL_API_SECRET='.$secret);
deny(static fn()=>Uc111PortalEvidenceSignedProtocol::verify($server,$body,$ts));
putenv('SIF_INTERNAL_API_SECRET');
putenv('UC107_RECOVERY_PORTAL_HMAC_SECRET='.$secret);
deny(static fn()=>Uc111PortalEvidenceSignedProtocol::verify($server,$body,$ts));
putenv('UC107_RECOVERY_PORTAL_HMAC_SECRET');

foreach([
    ['id_insc'=>'0'],['id_insc'=>'01'],['id_insc'=>1],['id_insc'=>'1e2'],
    ['moodle_user_id'=>'0'],['moodle_user_id'=>null],['moodle_username'=>' bad'],
    ['moodle_origin'=>'http://campus.example.test'],['moodle_origin'=>'https://campus.example.test/path'],
    ['moodle_origin'=>'https://user@campus.example.test'],['mime_type'=>'image/svg+xml'],
    ['evidence_base64'=>'AAAA-'],['evidence_base64'=>''],
    ['evidence_base64'=>base64_encode('hello').'!!']
] as $change){deny(static fn()=>Uc111PortalEvidenceSignedProtocol::validate(array_replace($valid,$change)));}
deny(static fn()=>Uc111PortalEvidenceSignedProtocol::validate($valid+['dni'=>'12345678Z']));
deny(static fn()=>Uc111PortalEvidenceSignedProtocol::validate([]));
deny(static fn()=>Uc111PortalEvidenceSignedProtocol::sign($body,'weak',$ts,str_repeat('a',32)));

foreach(['development'=>'https://web-dev.prisma.cat','preproduction'=>'https://web-pre.prisma.cat','production'=>'https://www.prisma.cat'] as $env=>$url){
    Uc111PortalEvidenceSignedProtocol::webOrigin($url,$env);$pass++;
}
foreach([
    ['development','https://www.prisma.cat'],['development','http://web-dev.prisma.cat'],
    ['development','https://web-dev.prisma.cat:443'],['development','https://user@web-dev.prisma.cat'],
    ['development','https://web-dev.prisma.cat/extra'],['development','https://web-dev.prisma.cat?token=1'],
    ['test','https://web-dev.prisma.cat'],['local','https://web-dev.prisma.cat'],
] as [$env,$url])deny(static fn()=>Uc111PortalEvidenceSignedProtocol::webOrigin($url,$env));
putenv('UC111_PORTAL_EVIDENCE_ENABLED=0');
deny(static fn()=>(new Uc111PortalEvidencePrivateClient())->send([], '12', []));

function isOff(string $path,string $method,int $expect):void {
    global $pass;
    $_SERVER['REQUEST_METHOD']=$method; $_POST=[]; $_FILES=[];
    http_response_code(200);ob_start();include $path;$raw=(string)ob_get_clean();
    ok(http_response_code()===$expect && $raw!=='' && !str_contains($raw,'stack trace'));
}
isOff(dirname(__DIR__).'/ajax/cursos/enviarTitulacioNovell.php','POST',503);
isOff(dirname(__DIR__).'/titulacio-docent-novell.php','GET',404);
isOff($web.'/public/ajax/uc111PortalEvidenceInternal.php','POST',503);
putenv('UC111_PORTAL_EVIDENCE_ENABLED');putenv('UC111_PORTAL_EVIDENCE_HMAC_SECRET');
echo "UC111 student portal evidence offline: {$pass} PASS / 0 FAIL; no DB/HTTP/SMTP.\n";
