<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit(1);}
require __DIR__.'/bootstrap.php';
require_once __DIR__.'/Unit/ManualRectificationPayloadBuilderTest.php';
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Exception\SifException;
$fixture=new Prisma\Sif\Tests\Unit\ManualRectificationPayloadBuilderTest();
$invoice=(new ReflectionMethod($fixture,'invoice'))->invoke($fixture);
$aeat=(new ReflectionMethod($fixture,'officialOriginal'))->invoke($fixture);
$input=['amount'=>'-20.00','reason'=>'PREAPPROVED_CASE','mode'=>'DIFERENCIES','type'=>'R4'];
$builder=new ManualRectificationPayloadBuilder();$pass=0;$fail=0;
function dateCheck(bool $ok,string $name):void{global $pass,$fail;echo($ok?'[PASS] ':'[FAIL] '),$name,"\n";$ok?++$pass:++$fail;}
function dateReject(callable $f,int $code,string $name):void{try{$f();dateCheck(false,$name);}catch(SifException $e){dateCheck($e->getCode()===$code,$name);}}
dateCheck(($builder->forOriginalInvoice($invoice,$input,$aeat)['operation_date']??null)==='2026-10-01','omitted original operation date uses immutable original issue date');
$separate=$aeat;$separate['record']['FechaOperacion']='15-09-2026';$stored=$invoice;$stored['DATA_OPERACIO']='2026-09-15';
dateCheck(($builder->forOriginalInvoice($stored,$input,$separate)['operation_date']??null)==='2026-09-15','explicit immutable operation date is preserved');
$injected=$input;$injected['operation_date']='2099-12-31';
dateCheck(($builder->forOriginalInvoice($stored,$injected,$separate)['operation_date']??null)==='2026-09-15','caller cannot replace authoritative operation date');
$stored['DATA_OPERACIO']='2026-10-02';dateReject(fn()=>$builder->forOriginalInvoice($stored,$input,$separate),409,'stored drift against immutable date is blocked');
$invalid=$aeat;$invalid['record']['FechaOperacion']='31-02-2026';dateReject(fn()=>$builder->forOriginalInvoice($invoice,$input,$invalid),422,'invalid immutable operation date is rejected');
$invalid['record']['FechaOperacion']=null;dateReject(fn()=>$builder->forOriginalInvoice($invoice,$input,$invalid),422,'explicit null is not silently replaced with issue date');
$local=$invoice;$local['DATA_OPERACIO']='2026-09-15';dateCheck(($builder->forOriginalInvoice($local,$input)['operation_date']??null)==='2026-09-15','existing synthetic CLI path preserves stored operation date');
dateCheck(($builder->forOriginalInvoice($invoice,$input)['operation_date']??null)==='2026-10-01','synthetic path without separate date preserves original issue date');
echo "UC005 original operation date: $pass passed, $fail failed (pure builder; no DB/issue)\n";exit($fail?1:0);
