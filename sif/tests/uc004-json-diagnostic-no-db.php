<?php
declare(strict_types=1);
require __DIR__.'/../src/Service/InvoiceBeforePaymentIssueReadiness.php';
use Prisma\Sif\Service\InvoiceBeforePaymentIssueReadiness as Readiness;
function check(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
try { json_decode('{"private":"secret",}',true,32,JSON_THROW_ON_ERROR); }
catch(JsonException $e){
    $d=Readiness::jsonDiagnostic($e);
    check($d['json_error']==='SYNTAX'&&$d['json_op']==='DECODE','syntax identified on read');
    check($d['source']===basename(__FILE__).':'.$e->getLine(),'source basename and exact line');
    check(!str_contains(json_encode($d),'secret')&&!str_contains(json_encode($d),__DIR__),'no arguments or paths');
    check(Readiness::jsonDiagnostic(new RuntimeException('private sql',503,$e))===$d,'wrapped cause preserved');
}
try { json_encode(['private'=>"\xff"],JSON_THROW_ON_ERROR); }
catch(JsonException $e){
    $d=Readiness::jsonDiagnostic($e);
    check($d['json_error']==='UTF8'&&$d['json_op']==='ENCODE','invalid UTF8 identified on write');
}
try { json_encode([INF],JSON_THROW_ON_ERROR); }
catch(JsonException $e){
    check(Readiness::jsonDiagnostic($e)['json_error']==='NON_FINITE_NUMBER','invalid number identified');
}
$d=Readiness::jsonDiagnostic(new RuntimeException('private path or data'));
check($d['json_error']==='NONE'&&$d['json_op']==='NONE'&&!str_contains(json_encode($d),'private'),'non-JSON source and no raw text');
$d=Readiness::jsonDiagnostic(new JsonException('private value',999));
check($d['json_error']==='UNKNOWN'&&$d['json_op']==='UNKNOWN','unknown codes remain safe');
