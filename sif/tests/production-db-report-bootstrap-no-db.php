<?php
declare(strict_types=1);
// Only filesystem/bootstrap tests; credentials and SQL are never accessed.
define('PRISMA_PRODUCTION_DB_CHECK_TEST_IMPORT',true);
require_once dirname(__DIR__).'/scripts/comvive-production-db-connections.php';
function verify(bool $ok,string $label):void {if(!$ok)throw new LogicException($label);}
$repo=dirname(__DIR__,2);
$source=file_get_contents($repo.'/sif/scripts/comvive-production-db-connections.php');
foreach(['web'=>'WEB','intranet'=>'INTRANET'] as $dir=>$portal){
    $mirror=file_get_contents($repo.'/'.$dir.'/scripts/comvive-production-db-connections.php');
    verify($mirror===str_replace("public const PORTAL = 'PAY_SIF';","public const PORTAL = '".$portal."';",$source),'Only portal constant differs: '.$portal);
}
$dir=sys_get_temp_dir().'/prod-db-report-'.bin2hex(random_bytes(6));
mkdir($dir,0700);
try{
    mkdir($dir.'/private',0700);
    $report=ProductionDbConnectionsCheck::baseReport($dir);
    verify($report['portal']==='PAY_SIF'&&$report['diagnostic_version']==='PROD_CONNECTIONS_20261231_V2','fixed portal even without marker files');
    verify($report['required_files']['src/autoload.php']===false&&$report['layout']['public_canonical']===false,'exact missing prerequisite');
    $bad=ProductionDbConnectionsCheck::run($dir);
    verify($bad['portal']==='PAY_SIF'&&$bad['error_code']==='PRODUCTION_DB_CHECK_LAYOUT_INVALID'&&$bad['connections']===[],'incorrect layout denies all connections');
    verify(ProductionDbConnectionsCheck::save($dir,$bad)==='PRIVATE_LOGS','new private logs directory');
    $path=$dir.'/private/logs/production-db-connections-last.json';
    $saved=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    verify($saved['report_written_to']==='PRIVATE_LOGS'&&$saved['portal']==='PAY_SIF','saved report identifies location');
    unlink($path);
    rmdir($dir.'/private/logs');
    // Simulate the logs path being unavailable without requiring a writable
    // host or elevated permissions. No report may be written outside private.
    file_put_contents($dir.'/private/logs','not a directory');
    verify(ProductionDbConnectionsCheck::save($dir,$bad)==='PRIVATE_ROOT','fallback when logs unavailable');
    $path=$dir.'/private/production-db-connections-last.json';
    $saved=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    verify($saved['report_written_to']==='PRIVATE_ROOT','fallback location in JSON');
    unlink($path);
    unlink($dir.'/private/logs');
    rmdir($dir.'/private');
    verify(ProductionDbConnectionsCheck::save($dir,$bad)==='NONE','no public fallback if private directory unavailable');
    verify(!is_file($dir.'/production-db-connections-last.json'),'no artifact at root');
}finally{
    foreach(['/private/logs/production-db-connections-last.json','/private/production-db-connections-last.json','/private/logs'] as $path){
        if(is_file($dir.$path))unlink($dir.$path);
    }
    foreach(['/private/logs','/private',''] as $path){if(is_dir($dir.$path))rmdir($dir.$path);}
}
echo "PROD report fixed portal, redacted prerequisites and private fallback PASS (no DB)\n";
