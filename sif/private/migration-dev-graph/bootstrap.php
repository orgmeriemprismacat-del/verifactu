<?php
declare(strict_types=1);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');umask(0077);
$pay=dirname(__DIR__,2);$private=$pay.'/private';$old=$private.'/migration';
require_once $old.'/lots/analysis-db.php';require_once $old.'/lots/initial-source.php';
require_once $private.'/migration-coverage/audit-support.php';
require_once $private.'/migration-coverage/coverage.php';
require_once $private.'/migration-economics/economic.php';
require_once $private.'/migration-economic-final/batch.php';require_once $private.'/migration-economic-final/private-files.php';
require_once __DIR__.'/graph.php';
require_once __DIR__.'/transport.php';
function devGraphConfig(string $file,string $env):array{
    MigrationLiveAnalysis::sourceConfigPrivate($file);$c=require $file;
    DevHistoricalGraph::need(is_array($c)&&($c['environment']??null)===$env&&MigrationLiveAnalysis::validRun($c['run']??null)&&is_int($c['budget_seconds']??null)&&$c['budget_seconds']>=3&&$c['budget_seconds']<=20,'GRAPH_CONFIG');return $c;
}
function devGraphLock(string $private,string $base,string $run):array{
    $dir=$private.'/'.$base;EconomicFinalFiles::dir($dir,true);
    $root=$dir.'/'.$run;EconomicFinalFiles::dir($root,true);
    DevHistoricalGraph::need(!is_link($dir.'/lock'),'GRAPH_LOCK');$l=fopen($dir.'/lock','c');
    DevHistoricalGraph::need(is_resource($l)&&flock($l,LOCK_EX|LOCK_NB),'GRAPH_BUSY');return [$root,$l];
}
function devGraphCode():string{
    $a=[];foreach(['bootstrap.php','graph.php','export.php','target.php','export-cron.php','cron.php','transport.php'] as $p)$a[$p]=hash_file('sha256',__DIR__.'/'.$p);return DevHistoricalGraph::hash($a);
}
function devGraphError(Throwable $e):string{
    $c=$e->getMessage();return $e instanceof DomainException&&preg_match('/^[A-Za-z0-9_]{2,100}$/D',$c)?strtoupper($c):'GRAPH_RUNTIME';
}
