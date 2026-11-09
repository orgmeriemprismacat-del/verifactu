<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/SifInternalDiscountEvidenceQueueClient.php';
$pass=0;
function ok(bool $v,string $msg):void{global $pass;if(!$v)throw new RuntimeException('FAIL '.$msg);$pass++;}
function denied(callable $fn,string $msg):void{try{$fn();}catch(Throwable){ok(true,$msg);return;}throw new RuntimeException('Invalid allowed '.$msg);}
$key=str_repeat('k',32);
$c=new SifInternalDiscountEvidenceQueueClient('development','key-1',$key);
$a=$c->prepare('secretariat',['SECRETARY'],null);
$b=$c->prepare('secretariat',['SECRETARY'],null);
ok($a['url']==='https://pay-dev.prisma.cat/api/discount-evidence/queue.php','pinned host');
ok($a['body']==='{"action":"list","after":null}','body canonical');
ok($a['headers']!==$b['headers'],'nonce changes');
$map=[];foreach($a['headers'] as $header){[$name,$value]=explode(': ',$header,2);$map[$name]=$value;}
$canonical=implode("\n",['POST','/api/discount-evidence/queue.php',$map['X-SIF-Timestamp'],
    $map['X-SIF-Request-Id'],'secretariat','SECRETARY',hash('sha256',$a['body'])]);
ok(hash_equals($map['X-SIF-Signature'],hash_hmac('sha256',$canonical,$key)),'signed canonical');
ok(preg_match('/^[a-f0-9]{8}-[a-f0-9-]{27}$/D',$map['X-SIF-Request-Id'])===1,'nonce uuid');
foreach(['production','local','test',''] as $env){denied(fn()=>new SifInternalDiscountEvidenceQueueClient($env,'key-1',$key),'environment '.$env);}
denied(fn()=>$c->prepare('not allowed',['SECRETARY'],null),'invalid actor');
denied(fn()=>$c->prepare('secretariat',[],null),'empty roles');
denied(fn()=>$c->prepare('secretariat',['test role'],null),'invalid role');
denied(fn()=>$c->prepare('secretariat',['SECRETARY'],'xx'),'invalid cursor');
echo "UC116 queue client signatures: $pass PASS / 0 FAIL\n";
