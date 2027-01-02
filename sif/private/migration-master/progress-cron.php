<?php
declare(strict_types=1);
// Fixed child of the master, best-effort only. No owner calls or state changes.
if(PHP_SAPI!=='cli'||$argc!==1||realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__))exit(1);
define('PRISMA_BATCH_PRIVATE',true);define('PRISMA_MIGRATION_ANALYSIS',true);
umask(0077);ini_set('display_errors','0');
$private=dirname(__DIR__);$pay=dirname($private);
require_once __DIR__.'/workflow.php';require_once __DIR__.'/progress.php';
function progressWrite(string $path,array $data):void{
    if(is_link($path)||(file_exists($path)&&!MigrationMasterWorkflow::privateFile($path)))throw new DomainException('PROGRESS_FILE');
    $tmp=tempnam(dirname($path),'obs-');if(!is_string($tmp))throw new DomainException('PROGRESS_FILE');
    try{$b=json_encode($data,JSON_THROW_ON_ERROR);
        if(!chmod($tmp,0600)||file_put_contents($tmp,$b,LOCK_EX)!==strlen($b)||!rename($tmp,$path))throw new DomainException('PROGRESS_FILE');
    }finally{if(is_file($tmp))unlink($tmp);}
}
$db=[];
try{
    $j=MigrationMasterWorkflow::state($private)['job'];
    if(!is_array($j)||!in_array($j['status'],['QUEUED','FINISHED','REVIEW'],true)||$j['ticks']<1)exit;
    $t=MigrationMasterWorkflow::descriptor($j['task'],$j['environment'],$j['run']);
    $r=MigrationMasterWorkflow::report($private,$t,$j['run']);
    if(!$r||($j['report_sha']??null)!==$r['sha']||isset($r['value']['environment'])&&$r['value']['environment']!==$j['environment'])exit;
    if(MigrationMasterWorkflow::configPins($private,$t)!==$j['pins'])exit;
    $v=$r['value'];
    if(!MigrationMasterProgress::matches($j['task'],$t,$v))exit;
    $dir=MigrationMasterWorkflow::safe($private,'migration-master-progress-data');
    if(!is_dir($dir)&&!mkdir($dir,0700))exit;
    if(realpath($dir)!==$dir||(fileperms($dir)&0077)!==0)exit;
    $path=MigrationMasterWorkflow::safe($private,MigrationMasterProgress::relative($j['environment'],$j['task'],$j['run']));
    $old=MigrationMasterWorkflow::json($path)['value']??null;
    $pin=hash('sha256',serialize($j['pins']));
    if(($old['format']??null)!==MigrationMasterProgress::FORMAT||($old['pin']??null)!==$pin)$old=null;
    $p=MigrationMasterProgress::metric($j['task'],$v,$t['done']);
    $o=['format'=>MigrationMasterProgress::FORMAT,'environment'=>$j['environment'],'task'=>$j['task'],'run'=>$j['run'],'pin'=>$pin,
        'sample'=>MigrationMasterProgress::sample($p,$old,time(),hash('sha256',json_encode($v,JSON_THROW_ON_ERROR))),'volume'=>$old['volume']??null];
    // In case the optional DB estimation times out, preserve the native sample first.
    progressWrite($path,$o);
    if($j['task']!=='priority-check'||$j['environment']!=='production'||$j['status']!=='QUEUED'||($v['status']??null)!=='IN_PROGRESS')exit;
    $sp=MigrationMasterWorkflow::safe($private,'migration-priority-data/'.$j['run'].'/state.json');
    $s=MigrationMasterWorkflow::json($sp)['value']??null;
    if(!is_array($s)||($s['run']??null)!==$j['run']||($s['finished']??true)!==false||($s['counts']['families']??null)!==$p['done']
        ||!is_int($s['cursor']??null)||$s['cursor']<0||!is_string($s['binding']??null)||!is_array($s['pins']??null))exit;
    $vol=$o['volume'];
    if(($vol['binding']??null)!==$s['binding']||($vol['identity']??null)!==hash('sha256',serialize($s['pins'])))
        $vol=['binding'=>$s['binding'],'identity'=>hash('sha256',serialize($s['pins'])),'cursor'=>$s['cursor'],'total'=>$p['done'],'finished'=>false];
    if($vol['finished']===true&&$vol['total']>$p['done']&&time()-($vol['observed_at']??0)<=3600)exit;
    if($vol['cursor']<$s['cursor']||$vol['finished']===true||$vol['total']<$p['done']){
        // The owner overtook the auxiliary census: restart only the estimator at the certified cursor.
        $vol['cursor']=$s['cursor'];$vol['total']=$p['done'];$vol['finished']=false;
    }
    $mig=$private.'/migration';require_once $mig.'/lots/analysis-db.php';require_once $mig.'/lots/initial-source.php';
    require_once $private.'/migration-coverage/audit-support.php';require_once $private.'/migration-coverage/coverage.php';
    require_once $private.'/migration-priority/priority.php';
    $cfgFile=$private.'/migration-priority/priority.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfgFile);
    $cfg=require $cfgFile;MigrationPriority::cfg($cfg);if($cfg['run']!==$j['run'])exit;
    require_once $pay.'/config/load-runtime-secrets.php';require_once $pay.'/src/autoload.php';
    $file=$mig.'/produccio/config.php';MigrationLiveAnalysis::sourceConfigPrivate($file);$engine=require $file;$runtime=require $pay.'/config/sif.php';
    if(($engine['sif_root']??null)!==$pay||($engine['pins']['web']['schema']??'web')!=='web')exit;
    [$db,$pins]=MigrationCoverageSupport::connect($engine,$runtime,$cfg,'UTC');
    if(($s['pins'][0]??null)!==$pins)exit;
    // Session-local runtime cap, no DML or DDL. Do not query if the cap cannot be installed.
    foreach($db as $d)if($d->exec('SET SESSION max_execution_time=500')===false)exit;
    // Use the identical selection predicates. DISTINCT across each source, then
    // merge across hosts; no ID ranges or sum of duplicate counts as denominator.
    $limit=1000;$queries=[
        ['gestio','inscripcions',MigrationPriority::FILTER],['web','inscripcions',MigrationPriority::FILTER],
        ['factures','redsys_payment_intent',MigrationPriority::INTENTS],
        ['factures','payment_transaction',"(ESTAT IS NULL OR ESTAT<>'CONFIRMED')"]
    ];$pages=[];
    foreach($queries as [$role,$table,$filter]){
        $sql='SELECT DISTINCT IDPAG FROM '.$table.' WHERE IDPAG>? AND '.$filter.' ORDER BY IDPAG LIMIT '.$limit;
        $rows=MigrationPriority::read($db[$role],$sql,[$vol['cursor']]);
        $pages[]=array_map(static fn($r)=>MigrationPriority::id($r['IDPAG']),$rows);
    }
    $m=MigrationMasterProgress::mergePages($pages,$vol['cursor'],$limit);
    $vol['cursor']=$m['cursor'];$vol['total']+=$m['count'];$vol['finished']=$m['finished'];$vol['observed_at']=time();
    $o['volume']=$vol;progressWrite($path,$o);
}catch(Throwable){/* Never interfere with the owner's outcome. */}
finally{foreach($db as $d)try{if($d->inTransaction())$d->rollBack();}catch(Throwable){}}
