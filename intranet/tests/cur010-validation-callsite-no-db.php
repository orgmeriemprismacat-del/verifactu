<?php
declare(strict_types=1);
// Technical regression only: no database, business operation or transport.
require_once __DIR__.'/../app/IntranetCancellationCommand.php';
require_once __DIR__.'/../app/Cur010CommandDiagnostics.php';
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
Cur010CommandDiagnostics::actor('meriem_developer');
try {
    IntranetCancellationCommand::normalize([],0);
    throw new RuntimeException('Expected validation');
} catch (IntranetCancellationValidation $e) {
    $frame=$e->getTrace()[0];
    $expected='IntranetCancellationCommand.php:'.$frame['line'];
    $d=Cur010CommandDiagnostics::developerDiagnostic($e,'test')['developer_diagnostic'];
    check($d['source']===$expected&&$frame['line']!==$e->getLine(),'Reports actual ensure call site rather than shared throw line');
    check(!array_key_exists('message',$d)&&!array_key_exists('trace',$d),'No raw exception or trace in developer response');
    $log=tempnam(sys_get_temp_dir(),'cur010');
    try {
        ini_set('error_log',$log);
        Cur010CommandDiagnostics::log($e,str_repeat('a',32),'OWNER_STEP',409);
        $contents=file_get_contents($log);
        check(str_contains($contents,'source='.$expected.' '),'Server log reports same call site');
        check(!str_contains($contents,$e->getMessage()),'Server log omits raw validation message');
    } finally {unlink($log);}
}
Cur010CommandDiagnostics::actor('other');
check(Cur010CommandDiagnostics::developerDiagnostic(new RuntimeException('private'), 'test')===[],'Diagnostic remains developer-only');
