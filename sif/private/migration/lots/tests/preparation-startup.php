<?php
declare(strict_types=1);
// Isolated fixture: no MySQL, HTTP, real credentials or writes outside temp dir.
define('PRISMA_MIGRATION_ANALYSIS',true);
require dirname(__DIR__).'/preparation.php';
function checked(bool $v):void{if(!$v)throw new RuntimeException('check failed');}
function child(string $path):array{
    $p=proc_open([PHP_BINARY,$path],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    checked(is_resource($p));fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    return [proc_close($p),$out,$err];
}
function rmTree(string $p):void{
    foreach(scandir($p)?:[] as $name){if(in_array($name,['.','..'],true))continue;$f=$p.'/'.$name;if(is_dir($f)&&!is_link($f))rmTree($f);else unlink($f);}rmdir($p);
}
$tmp=sys_get_temp_dir().'/mig-prep-start-'.bin2hex(random_bytes(6));$root=$tmp.'/private/migration/lots';
$base=$tmp.'/private/migration-data/preparation-live';$adir=$tmp.'/private/migration-data/analysis-live';
checked(mkdir($root,0700,true)&&mkdir($adir,0700,true)&&mkdir(dirname($root).'/incremental-dev/panell',0700,true));
try{
    $src=dirname(__DIR__);
    foreach(['analysis-core.php','analysis-db.php','analysis-cron.php','preparation.php','preparation-cron.php','analysis-view.php'] as $name)checked(copy($src.'/'.$name,$root.'/'.$name));
    checked(copy(dirname($src).'/incremental-dev/panell/mapa.json',dirname($root).'/incremental-dev/panell/mapa.json'));
    [$exit,$out]=child($root.'/preparation-cron.php');
    checked($exit===1&&str_contains($out,'PREPARATION_ERROR SOURCE_CONFIG CONFIGURATION'));
    $status=MigrationPreparation::read($base.'/status.json');
    checked($status['status']==='ERROR'&&$status['stage']==='CONFIGURATION'&&$status['code']==='SOURCE_CONFIG');
    checked(rename($base,$base.'-fixture')&&file_put_contents($base,'blocked')!==false);
    [$exit,$out]=child($root.'/preparation-cron.php');
    checked($exit===1&&str_contains($out,'PREPARATION_ERROR PATH PRIVATE_DIRECTORY'));
    $fallback=MigrationPreparation::read($adir.'/preparation-status.json');
    checked($fallback['status']==='ERROR'&&$fallback['stage']==='PRIVATE_DIRECTORY'&&$fallback['code']==='PATH');
    checked(unlink($base)&&rename($base.'-fixture',$base));
    // A previous completed read-only run with a fully prepared fixture can
    // be resumed without connecting to any server. Only its heartbeat is generated.
    $c=['run'=>'test-20261230-start','source_mode'=>'direct-existing-account',
        'source'=>['dsn'=>'mysql:host=localhost;dbname=gestio;charset=utf8mb4','user'=>'fixture','password'=>'fixture-not-real'],
        'batch_rows'=>500,'budget_seconds'=>15,'reserve_minutes'=>239,'margin_percent'=>25,'fixed_minutes'=>null,'measured_rates'=>[]];
    $cf=$root.'/analysis.local.php';file_put_contents($cf,'<?php return '.var_export($c,true).';');chmod($cf,0600);
    $m=MigrationLiveAnalysis::map();$pins=['gestio'=>str_repeat('a',64)];
    $s=MigrationAnalysisDb::initial($c['run'],$m,[],$pins);$s['phase']='finished';$s['source_mode']=$c['source_mode'];
    foreach($s['tables'] as &$t)$t['status']='COMPLET';unset($t);
    MigrationLiveAnalysis::atomic($adir.'/state.json',$s);
    MigrationLiveAnalysis::atomic($adir.'/report.json',MigrationLiveAnalysis::report($s,$c));touch($adir.'/analysis.lock');
    $p=MigrationPreparation::init($c,$m,$pins,array_fill_keys(MigrationPreparation::STRUCTURES,false));$p['phase']='finished';
    $dir=$base.'/'.$c['run'];MigrationPreparation::privateDir($dir);MigrationLiveAnalysis::atomic($dir.'/state.json',$p);
    [$exit,$out]=child($root.'/analysis-cron.php');
    checked($exit===0&&str_contains($out,'PREPARATION_FINISHED'));
    $status=MigrationPreparation::read($base.'/status.json');$report=MigrationPreparation::read($base.'/report.json');
    checked($status['status']==='FINISHED'&&$status['go']==='NO_GO'&&$report['phase']==='finished'&&$report['go']==='NO_GO');
    checked(!is_file($base.'/error.json'));
    echo "MIG PREPARATION STARTUP PASS\n";
}finally{rmTree($tmp);}
