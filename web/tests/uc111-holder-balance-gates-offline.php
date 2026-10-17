<?php
declare(strict_types=1);
require dirname(__DIR__).'/inc/Uc111PortalBalanceSignedProtocol.php';
require dirname(__DIR__).'/inc/Uc111PortalBalancePrivateClient.php';
require dirname(__DIR__).'/inc/SifNoviceHolderBalanceClient.php';
$p=0;
function ok(bool $v):void{global $p;if(!$v)throw new RuntimeException('Failed balance pure contract');$p++;}
function reject(callable $fn):void{global $p;try{$fn();}catch(RuntimeException|InvalidArgumentException $e){$p++;return;}throw new RuntimeException('Invalid balance accepted');}
$valid=[
 'id_insc'=>'56','moodle_origin'=>'https://campus.example.org','moodle_user_id'=>'12','moodle_username'=>'account.name',
];
$secret=str_repeat('K',40);
ok(Uc111PortalBalanceSignedProtocol::validate($valid)===$valid);
$raw=json_encode($valid,JSON_THROW_ON_ERROR);
$now=1771372800; // synthetic epoch, no relation to actual server.
$headers=Uc111PortalBalanceSignedProtocol::sign($raw,$secret,$now,str_repeat('a',32));
$server=['REQUEST_METHOD'=>'POST','CONTENT_TYPE'=>'application/json'];
foreach($headers as $k=>$v){if(str_starts_with($k,'X-'))$server['HTTP_'.strtoupper(str_replace('-','_',$k))]=$v;}
putenv('UC111_PORTAL_BALANCE_HMAC_SECRET='.$secret);
ok(Uc111PortalBalanceSignedProtocol::verify($server,$raw,$now)===$valid);
foreach(['HTTP_X_UC111_BALANCE_SIGNATURE','HTTP_X_UC111_BALANCE_NONCE','HTTP_X_UC111_BALANCE_TIMESTAMP'] as $k){
 $bad=$server;$bad[$k]='0';reject(static fn()=>Uc111PortalBalanceSignedProtocol::verify($bad,$raw,$now));
}
reject(static fn()=>Uc111PortalBalanceSignedProtocol::verify($server,$raw.' ', $now));
reject(static fn()=>Uc111PortalBalanceSignedProtocol::verify($server,$raw,$now+91));
reject(static fn()=>Uc111PortalBalanceSignedProtocol::verify(array_replace($server,['REQUEST_METHOD'=>'GET']),$raw,$now));
foreach([
 ['id_insc'=>'01'],['id_insc'=>'0'],['id_insc'=>'1e4'],['moodle_origin'=>'http://campus.example.org'],
 ['moodle_origin'=>'https://campus.example.org/path'],['moodle_username'=>'bad name'],['moodle_user_id'=>'0']
] as $mut){
 reject(static fn()=>Uc111PortalBalanceSignedProtocol::validate(array_replace($valid,$mut)));
}
foreach([
 ['https://web-dev.prisma.cat','development'],['https://web-pre.prisma.cat','preproduction'],
 ['https://www.prisma.cat','production']
] as [$u,$e]){Uc111PortalBalanceSignedProtocol::webOrigin($u,$e);$p++;}
foreach([['https://web-dev.prisma.cat','production'],['http://web-dev.prisma.cat','development'],
 ['https://web-dev.prisma.cat:443','development'],['https://web-dev.prisma.cat/test','development'],
 ['https://web-dev.prisma.cat?a=1','development'],['https://user:pass@web-dev.prisma.cat','development'],
 ['https://web-dev.prisma.cat','test']] as [$u,$e]){
 reject(static fn()=>Uc111PortalBalanceSignedProtocol::webOrigin($u,$e));
}
foreach([
 ['https://pay-dev.prisma.cat','development'],['https://pay-pre.prisma.cat','preproduction'],
 ['https://pay.prisma.cat','production']
] as [$u,$e]){SifNoviceHolderBalanceClient::assertOrigin($u,$e);$p++;}
foreach([['https://pay.prisma.cat','development'],['https://evil.test','development'],
 ['https://pay-dev.prisma.cat:443','development'],['https://pay-dev.prisma.cat/a','development'],
 ['https://pay-dev.prisma.cat','test']] as [$u,$e]){
 reject(static fn()=>SifNoviceHolderBalanceClient::assertOrigin($u,$e));
}
putenv('UC111_PORTAL_BALANCE_ENABLED=0');
reject(static fn()=>(new Uc111PortalBalancePrivateClient())->request($valid,'56'));
putenv('SIF_NOVICE_HOLDER_BALANCE_ENABLED=0');
reject(static fn()=>(new SifNoviceHolderBalanceClient())->read(56));
putenv('UC111_PORTAL_BALANCE_HMAC_SECRET');
echo "UC111 portal holder balance gates: {$p} PASS / 0 FAIL; no DB/network.\n";
