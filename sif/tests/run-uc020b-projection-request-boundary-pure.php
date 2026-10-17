<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Service/SensitiveDiscountProjectionRequestBoundary.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountProjectionRequestBoundary as Boundary;
$pass=0;$fail=0;
function ok(bool $a,string $s):void{global $pass,$fail;if($a){++$pass;echo "[PASS] $s\n";}else{++$fail;fwrite(STDERR,"[FAIL] $s\n");}}
function rejects(callable $cb,string $label):void{try{$cb();ok(false,$label);}catch(SifException $e){ok($e->getCode()===422,$label);}catch(Throwable $e){ok(false,$label.' unexpected');}}
$id='uc020b:projection:req:1';$uuid='22222222-2222-4222-8222-222222222222';
foreach(['inspect','reconcile','reconcile-notification'] as $action){
 $parsed=Boundary::parse(json_encode(['action'=>$action,'request_id'=>$id,'uuid_validation'=>$uuid],JSON_THROW_ON_ERROR));
 ok($parsed===['action'=>$action,'request_id'=>$id,'uuid_validation'=>$uuid,'args'=>[]],$action.' allowlisted and contains no private fields');
}
foreach([
 '', '{', '[]', '{}','null',
 json_encode(['action'=>'complete','request_id'=>$id,'uuid_validation'=>$uuid]),
 json_encode(['action'=>'prepare','request_id'=>$id,'uuid_validation'=>$uuid]),
 json_encode(['action'=>'inspect','request_id'=>'bad','uuid_validation'=>$uuid]),
 json_encode(['action'=>'inspect','request_id'=>$id,'uuid_validation'=>'bad']),
 json_encode(['action'=>'inspect','request_id'=>$id,'uuid_validation'=>$uuid,'amount'=>'80.00']),
 json_encode(['action'=>'reconcile','request_id'=>$id,'uuid_validation'=>$uuid,'proposal'=>[]]),
 json_encode(['action'=>'inspect','request_id'=>$id,'uuid_validation'=>$uuid,'actor'=>'admin']),
 json_encode(['action'=>'inspect','request_id'=>$id,'uuid_validation'=>$uuid,'roles'=>['SECRETARIA']]),
 json_encode(['action'=>'inspect','request_id'=>$id,'uuid_validation'=>$uuid,'proof'=>'secret']),
 str_repeat('x',4097)
] as $n=>$malformed)rejects(fn()=>Boundary::parse((string)$malformed),'untrusted/malformed payload case '.$n.' refused');
echo "UC020b signed projection request boundary: $pass PASS / $fail FAIL\n";
exit($fail?1:0);
