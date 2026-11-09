<?php
declare(strict_types=1);
require __DIR__.'/../app/SifInternalDiscountEvidenceClient.php';
$secret=str_repeat('synthetic-test-key-',3);$pass=0;$fail=0;
$test=static function(string $n,callable $f)use(&$pass,&$fail){try{$f();$pass++;echo "PASS $n\n";}catch(Throwable $e){$fail++;echo "FAIL $n\n";}};
$assert=static function(bool $v){if(!$v)throw new LogicException('assertion failed');};
$reject=static function(callable $f)use($assert){try{$f();}catch(RuntimeException|InvalidArgumentException $e){return;}$assert(false);};
$url='https://pay-dev.prisma.cat/api/discount-evidence/manage.php';
$c=new SifInternalDiscountEvidenceClient($url,'synthetic-key',$secret,'development');
foreach(['https://pay.prisma.cat/api/discount-evidence/manage.php','http://pay-dev.prisma.cat/api/discount-evidence/manage.php','https://pay-dev.prisma.cat/api/usoc/manage.php','https://user@pay-dev.prisma.cat/api/discount-evidence/manage.php','https://pay-dev.prisma.cat/api/discount-evidence/manage.php?x=1'] as $bad)
    $test('reject unsafe target '.parse_url($bad,PHP_URL_SCHEME),fn()=>$reject(fn()=>new SifInternalDiscountEvidenceClient($bad,'key',$secret,'development')));
$p=['action'=>'preview','uuid_validation'=>'22345678-1234-4234-8234-123456789abc'];
$test('signature matches exact server canonical path actor roles and body',static function()use($c,$p,$secret,$assert){$r=$c->prepare('secretary:1',['7'],$p);$h=[];foreach($r['headers'] as $v){[$k,$value]=explode(': ',$v,2);$h[$k]=$value;}$canonical=implode("\n",['POST','/api/discount-evidence/manage.php',$h['X-SIF-Timestamp'],$h['X-SIF-Request-Id'],$h['X-SIF-Actor-Id'],$h['X-SIF-Actor-Roles'],hash('sha256',$r['body'])]);$assert(hash_equals(hash_hmac('sha256',$canonical,$secret),$h['X-SIF-Signature']));});
$test('retry uses fresh transport nonce',static function()use($c,$p,$assert){$a=$c->prepare('secretary:1',['7'],$p);$b=$c->prepare('secretary:1',['7'],$p);$assert($a['body']===$b['body']&&$a['headers']!==$b['headers']);});
$test('header injection actor rejected',fn()=>$reject(fn()=>$c->prepare("actor\r\nInjected: yes",['7'],$p)));
$test('unconfigured actor roles rejected',fn()=>$reject(fn()=>$c->prepare('secretary:1',[],$p)));
$test('no purge through HTTP client',fn()=>$reject(fn()=>$c->prepare('secretary:1',['7'],['action'=>'purge'])));
echo "UC116 internal client: $pass PASS / $fail FAIL (no HTTP)\n";exit($fail===0?0:1);
