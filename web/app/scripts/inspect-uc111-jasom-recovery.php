<?php

declare(strict_types=1);

/** One explicit recovery lookup. No WEB mutation, ACK, stage or retry. */
if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
$inspect=false;$id=null;
foreach(array_slice($argv,1) as $argument) {
    if ($argument==='--inspect'&&!$inspect) {$inspect=true;continue;}
    if ($id===null&&preg_match('/^--id=([1-9][0-9]*)$/D',$argument,$match)===1) {
        $parsed=filter_var($match[1],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($parsed!==false&&(string)$parsed===$match[1]) {$id=$parsed;continue;}
    }
    fwrite(STDERR,"UC111_RECOVERY_CLI_INVALID_ARGUMENTS\n");exit(2);
}
if ($inspect&&$id===null) {fwrite(STDERR,"UC111_RECOVERY_CLI_INVALID_ARGUMENTS\n");exit(2);}
$env=(string)getenv('SIF_ENV');
if (!$inspect||!in_array($env,['development','test', 'preproduction'],true)
    ||getenv('SIF_NOVICE_STAGE_RECOVERY_ENABLED')!=='1') {
    fwrite(STDERR,"UC111_RECOVERY_CLI_DISABLED\n");exit(3);
}
$root=dirname(__DIR__);
$clientPath=$root.'/inc/SifNoviceEnrollmentStageClient.php';
// The #1018 client must exist at its canonical path. No configurable loader,
// substitute transport or database connection while this dependency is absent.
if (!is_file($clientPath)) {fwrite(STDERR,"UC111_RECOVERY_CLI_DEPENDENCIES_UNAVAILABLE\n");exit(3);}
$db=null;$exitStatus=3;
try {
    require_once $clientPath;
    $client=new SifNoviceEnrollmentStageClient();
    if (!class_exists('SifNoviceEnrollmentStageClient',false)
        ||!is_callable([$client,'lookupCommitted'])
        ||!extension_loaded('mysqli')) throw new RuntimeException('Missing recovery runtime');
    require_once $root.'/inc/WebDatabaseConfig.php';
    require_once $root.'/inc/Uc111JasomStageWebConnection.php';
    require_once $root.'/inc/Uc111JasomStageRecoveryPreview.php';
    $db=Uc111JasomStageWebConnection::open($env,WebDatabaseConfig::read());
    $result=(new Uc111JasomStageRecoveryPreview($client))->preview($db,$id);
    echo json_encode($result,JSON_THROW_ON_ERROR),PHP_EOL;
    $exitStatus=$result['manual_review']?4:0;
} catch(Throwable $ignored) {
    fwrite(STDERR,"UC111_RECOVERY_CLI_UNAVAILABLE\n");
} finally {
    if ($db instanceof mysqli) {
        try {$db->close();} catch(Throwable $ignored) {}
    }
}
exit($exitStatus);
