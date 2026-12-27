<?php
declare(strict_types=1);

use Prisma\Sif\Service\HistoricalTpvRecoveryRunner;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/src/autoload.php';

function out(array $data):void {
    echo json_encode($data,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),PHP_EOL;
}

$apply=null; $maintenance=false; $batch=1519; $list=false;
foreach (array_slice($argv,1) as $arg) {
    if (preg_match('/^--apply=([a-f0-9]{64})$/D',$arg,$m)&&$apply===null) $apply=$m[1];
    elseif ($arg==='--list'&&!$list) $list=true;
    elseif ($arg==='--maintenance-confirmed'&&!$maintenance) $maintenance=true;
    elseif (preg_match('/^--batch=([1-9][0-9]{0,3})$/D',$arg,$m)&&(int)$m[1]<=1519) $batch=(int)$m[1];
    else { fwrite(STDERR,"Unknown/invalid argument. Preview: [--list]. Apply: --apply=SHA256 --maintenance-confirmed [--batch=100]\n");exit(2); }
}
if ($apply!==null&&($list||!$maintenance)) {fwrite(STDERR,"Apply requires a DEV maintenance window.\n");exit(2);}
exit(HistoricalTpvRecoveryRunner::run($apply,$batch,$list,'out'));
