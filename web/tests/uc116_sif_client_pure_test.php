<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/Uc116SifDocumentClient.php';
$count = 0;
function prove(bool $ok, string $name): void { global $count; if (!$ok) throw new RuntimeException('FAIL '.$name); $count++; }
$client = new Uc116SifDocumentClient('development','kid-1',str_repeat('K',32),'WEB_UC116_BRIDGE','WEB_SUBMIT');
$payload = ['action'=>'create_pending','id_insc'=>42,'idpag'=>7];
$a = $client->prepare('enrollment', $payload);
$b = $client->prepare('enrollment', $payload);
prove($a['url'] === 'https://pay-dev.prisma.cat/api/discount-evidence/enrollment.php','host');
prove($a['body'] === json_encode($payload),'json');
prove($a['headers'] !== $b['headers'],'fresh transport nonce');
$map=[]; foreach($a['headers'] as $h){[$k,$v]=explode(': ', $h,2);$map[$k]=$v;}
prove($map['X-SIF-Actor-Id']==='WEB_UC116_BRIDGE','actor');
prove($map['X-SIF-Actor-Roles']==='WEB_SUBMIT','role');
prove(preg_match('/^[a-f0-9-]{36}$/',$map['X-SIF-Request-Id'])===1,'transport uuid');
$canonical=implode("\n", ['POST','/api/discount-evidence/enrollment.php',$map['X-SIF-Timestamp'],
    $map['X-SIF-Request-Id'],$map['X-SIF-Actor-Id'],$map['X-SIF-Actor-Roles'],hash('sha256',$a['body'])]);
prove(hash_equals($map['X-SIF-Signature'],hash_hmac('sha256',$canonical,str_repeat('K',32))),'hmac');
$c=$client->prepare('evidence',['action'=>'submit','uuid_validation'=>'case-id']);
prove(str_ends_with($c['url'],'/api/discount-evidence/manage.php'),'manage path');
foreach(['local','test','broken'] as $env){try{new Uc116SifDocumentClient($env,'kid-1',str_repeat('K',32),'WEB_UC116_BRIDGE','WEB_SUBMIT');throw new RuntimeException('invalid env admitted');}catch(RuntimeException $e){prove($e->getMessage()==='UC116_WEB_SIF_CONFIGURATION_INVALID','reject env '.$env);}}
foreach(['','short'] as $key){try{new Uc116SifDocumentClient('development','kid-1',$key,'WEB_UC116_BRIDGE','WEB_SUBMIT');throw new RuntimeException('short secret admitted');}catch(RuntimeException $e){prove($e->getMessage()==='UC116_WEB_SIF_CONFIGURATION_INVALID','reject key');}}
try{$client->prepare('../other',[]);throw new RuntimeException('noncanonical route admitted');}catch(InvalidArgumentException $e){prove(true,'canonical path only');}
echo "UC116 WEB client: $count PASS / 0 FAIL\n";
