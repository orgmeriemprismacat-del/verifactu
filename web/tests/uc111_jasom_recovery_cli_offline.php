<?php

declare(strict_types=1);
/** Run the exact inspect CLI. No DB/cURL extension is available to the child. */
if(extension_loaded('mysqli')||extension_loaded('curl')){fwrite(STDERR,"Requires php -n\n");exit(2);}
$script=dirname(__DIR__).'/app/scripts/inspect-uc111-jasom-recovery.php';
$missingClient=!is_file(dirname(__DIR__).'/app/inc/SifNoviceEnrollmentStageClient.php');
$dependencyError=$missingClient?'UC111_RECOVERY_CLI_DEPENDENCIES_UNAVAILABLE':'UC111_RECOVERY_CLI_UNAVAILABLE';
$cases=[
    [[],[],3,'UC111_RECOVERY_CLI_DISABLED'],
    [['--inspect','--id=77'],[],3,'UC111_RECOVERY_CLI_DISABLED'],
    [['--inspect','--id=77'],['SIF_ENV'=>'production','SIF_NOVICE_STAGE_RECOVERY_ENABLED'=>'1'],3,'UC111_RECOVERY_CLI_DISABLED'],
    [['--inspect','--id=77'],['SIF_ENV'=>'preproduction','SIF_NOVICE_STAGE_RECOVERY_ENABLED'=>'1'],3,'UC111_RECOVERY_CLI_DISABLED'],
    [['--inspect','--id=77'],['SIF_ENV'=>'development','SIF_NOVICE_STAGE_RECOVERY_ENABLED'=>'1'],3,$dependencyError],
    [['--id=77','--inspect'],['SIF_ENV'=>'test','SIF_NOVICE_STAGE_RECOVERY_ENABLED'=>'1'],3,$dependencyError],
    [['--inspect','--id=77'],['SIF_ENV'=>'test','UC111_STAGE_OUTBOX_DISPATCH_ENABLED'=>'1','SIF_NOVICE_ENROLLMENT_STAGE_ENABLED'=>'1'],3,'UC111_RECOVERY_CLI_DISABLED'],
];
foreach([['--inspect'],['--execute','--id=77'],['--inspect','--inspect','--id=77'],
    ['--inspect','--id=77','--id=77'],['--inspect','--id=0'],['--inspect','--id=01'],
    ['--inspect','--id=-1'],['--inspect','--id=1.0'],['--inspect','--id=1e2'],
    ['--inspect','--id=9223372036854775808'],['--inspect','--id=77','--retry']] as $args) {
    $cases[]=[$args,[],2,'UC111_RECOVERY_CLI_INVALID_ARGUMENTS'];
}
$pass=0;
foreach($cases as [$args,$overrides,$expectedExit,$expectedError]) {
    $env=array_replace(['PATH'=>getenv('PATH')?:'/usr/bin:/bin','SIF_ENV'=>'unset',
        'SIF_NOVICE_STAGE_RECOVERY_ENABLED'=>'0','WEB_DB_NAME'=>'','WEB_DB_HOST'=>'',
        'WEB_DB_USER'=>'','WEB_DB_PASSWORD'=>'','SIF_INTERNAL_API_SECRET'=>''],$overrides);
    $process=proc_open([PHP_BINARY,'-n',$script,...$args],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
    if(!is_resource($process))throw new RuntimeException('No CLI child');
    fclose($pipes[0]);$stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
    if($code!==$expectedExit||$stdout!==''||trim($stderr)!==$expectedError)
        throw new RuntimeException('FAIL recovery CLI arguments/gates');
    ++$pass;
}
echo "UC111 recovery inspect CLI: {$pass} PASS / 0 FAIL; no DB/HTTP.\n";
