<?php
declare(strict_types=1);
// Private CLI only. No HTTP, migration authorization, DDL, DML or worker.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');umask(0077);
require_once __DIR__.'/preparation.php';
require_once __DIR__.'/final-sif-audit.php';

$root=null;$lock=null;$state=null;$plans=[];$manifestList=[];$db=[];$active=false;
try{
    $pay=dirname(__DIR__,3);
    require_once $pay.'/config/load-runtime-secrets.php';
    require_once $pay.'/src/autoload.php';
    FinalSifAudit::check(getenv('SIF_ENV')==='production','AUDIT_PROD_ONLY');
    $cfg=__DIR__.'/final-sif-audit.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;
    FinalSifAuditCron::config($c);
    $prod=dirname(__DIR__).'/produccio/config.php';MigrationLiveAnalysis::sourceConfigPrivate($prod);$engine=require $prod;
    $runtime=require $pay.'/config/sif.php';
    FinalSifAudit::check(is_array($engine)&&($engine['sif_root']??null)===$pay&&($runtime['env']??null)==='production','AUDIT_CONFIG');
    $dir=$engine['private']??null;
    FinalSifAudit::check(is_string($dir)&&realpath($dir)===$dir&&!is_link($dir)&&(fileperms($dir)&0077)===0&&str_starts_with($dir,$pay.'/private/'),'AUDIT_PRIVATE_DIR');
    $vault=$engine['vault']??null;
    FinalSifAudit::check(is_string($vault)&&str_starts_with($vault,$pay.'/private/')&&!str_contains($vault,'..')&&!is_link($vault),'AUDIT_VAULT');
    if(is_dir($vault))FinalSifAudit::check(realpath($vault)===$vault,'AUDIT_VAULT');
    $parent=$pay.'/private/migration-data';MigrationPreparation::privateDir($parent);
    $base=$parent.'/final-sif-audit';MigrationPreparation::privateDir($base);
    $root=$base.'/'.$c['run'];MigrationPreparation::privateDir($root);
    FinalSifAudit::check(!is_link($base.'/lock'),'AUDIT_LOCK');$lock=fopen($base.'/lock','c');FinalSifAudit::check(is_resource($lock),'AUDIT_LOCK');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "FINAL_SIF_AUDIT_BUSY\n";exit;}
    $active=true;
    $server=$engine['pins']['gestio']['server']??'';
    [$plans,$manifestList]=FinalSifAudit::plans($dir,$c['plans'],$c['document_snapshot'],$server);
    $spec=FinalSifAudit::map(file_get_contents(dirname(__DIR__).'/incremental-dev/panell/mapa.json'));
    $binding=FinalSifAudit::hash([FinalSifAudit::VERSION,$c['run'],$c['document_snapshot'],$c['plans'],$c['sequence_years'],$engine['pins'],
        hash_file('sha256',__FILE__),hash_file('sha256',__DIR__.'/final-sif-audit.php'),hash_file('sha256',__DIR__.'/document-plan.php'),
        hash_file('sha256',__DIR__.'/pending-issue.php'),hash_file('sha256',dirname(__DIR__).'/produccio/jobs.php')]);
    $statePath=$root.'/state.json';
    $state=is_file($statePath)?MigrationPreparation::read($statePath,134217728):[
        'binding'=>$binding,'run'=>$c['run'],'pins'=>null,'first'=>null,'work'=>FinalSifAuditCron::fresh(1,count($plans)),'finished'=>false];
    FinalSifAudit::check($state['binding']===$binding&&$state['run']===$c['run'],'AUDIT_RESUME_NEW_RUN_REQUIRED');
    if($state['finished']){
        MigrationLiveAnalysis::atomic($root.'/report.json',FinalSifAuditCron::report($state,$plans,'FINISHED'));
        echo "FINAL_SIF_AUDIT_FINISHED\n";exit;
    }
    $s=&$state['work'];$phase=$s['phase'];
    $m=$phase==='PLAN'&&isset($manifestList[$s['manifest']])?FinalSifAuditCron::manifest($dir,$manifestList[$s['manifest']],$c['document_snapshot'],$server):null;
    $clock=FinalSifAuditCron::clock($s,$m);
    [$db,$pins]=FinalSifAuditCron::connect($engine,$runtime,$c,$clock);
    FinalSifAudit::check($state['pins']===null||$state['pins']===$pins,'AUDIT_PIN_CHANGED');$state['pins']=$pins;
    $gest=$db['gestio'];$web=$db['web'];$sif=$db['factures'];
    $pending=FinalSifAudit::table($sif,'historical_pending_issue');
    // Presence is part of pass digest, not a DDL request. No fallback if a
    // requested pending record is absent: the manifest job check reports it.
    if(!isset($s['pending_table']))$s['pending_table']=$pending;
    FinalSifAudit::check($s['pending_table']===$pending,'AUDIT_STRUCTURE_CHANGED');
    $passDir=$root.'/pass-'.$s['pass'];MigrationPreparation::privateDir($passDir);
    $start=microtime(true);
    while(microtime(true)-$start<$c['budget_seconds']&&$s['phase']===$phase){
        $advance=false;
        if($phase==='PLAN'){
            if($s['manifest']===count($manifestList)){
                foreach($plans as $i=>$p)FinalSifAudit::check($s['plan_counts'][$i]===$p['counts'],'AUDIT_PLAN_COUNT_MISMATCH');
                FinalSifAuditCron::movement($s,$phase);break;
            }
            $descriptor=$manifestList[$s['manifest']];
            $m??=FinalSifAuditCron::manifest($dir,$descriptor,$c['document_snapshot'],$server);
            if(FinalSifAuditCron::clock($s,$m)!==$clock)break;
            [$f,$counts,$digest]=FinalSifAudit::manifest($gest,$web,$sif,$m,$spec,$dir,$vault,$s,$descriptor['plan'],$pending);
            $digest=FinalSifAudit::hash([$descriptor['hash'],$digest]);$s['manifest']++;$m=null;
        }elseif($phase==='SOURCE')[$f,$counts,$digest,$advance]=FinalSifAudit::sourcePage($gest,$sif,$s,$pending);
        elseif($phase==='INVOICE')[$f,$counts,$digest,$advance]=FinalSifAudit::invoicePage($sif,$s);
        elseif($phase==='PENDING')[$f,$counts,$digest,$advance]=FinalSifAudit::pendingPage($sif,$s,$pending);
        elseif($phase==='WEB_SOURCE'||$phase==='WEB_TARGET')[$f,$counts,$digest,$advance]=FinalSifAudit::webPage($gest,$web,$spec,$s,$phase==='WEB_TARGET');
        elseif($phase==='WEB_BRIDGE')[$f,$counts,$digest,$advance]=FinalSifAudit::webBridgePage($web,$sif,$s);
        elseif($phase==='SIF_RELATION')[$f,$counts,$digest,$advance]=FinalSifAudit::relationPage($gest,$web,$sif,$s);
        elseif(in_array($phase,['PAYMENT','FUND','CREDIT'],true))[$f,$counts,$digest,$advance]=FinalSifAudit::economicPage($sif,$s,match($phase){'PAYMENT'=>'payment_transaction','FUND'=>'enrollment_fund_movement','CREDIT'=>'credit_balance'});
        elseif($phase==='JOURNAL_SIF'||$phase==='JOURNAL_WEB')[$f,$counts,$digest,$advance]=FinalSifAudit::journalPage($phase==='JOURNAL_SIF'?$sif:$web,$phase==='JOURNAL_SIF'?'factures':'web',$s);
        elseif($phase==='CHECKS'){
            $checks=FinalSifAudit::checks($pending);$names=array_keys($checks);
            if($s['check']===count($names)){FinalSifAuditCron::movement($s,$phase);break;}
            $name=$names[$s['check']];[$role,$sql,$review]=$checks[$name];
            $row=FinalSifAudit::read($db[$role],$sql)[0];$n=(int)$row['n'];$s['checks'][$name]=$n;
            $f=$n&&$review?[['code'=>$name,'ref'=>'aggregate','count'=>$n]]:[];$counts=['queries'=>1];$digest=FinalSifAudit::hash([$name,$n]);$s['check']++;
        }elseif($phase==='SEQUENCE'){
            [$f,$s['sequences'],$s['fiscal_chain'],$digest]=FinalSifAudit::sequence($sif,$s,$c['sequence_years']);
            array_push($f,...FinalSifAuditCron::countsReview($s));$counts=['series'=>count($s['sequences'])];$advance=true;
        }elseif($phase==='END'){
            foreach($s['details'] as $p)FinalSifAudit::check(hash_equals($p['sha256'],hash_file('sha256',$passDir.'/'.$p['file'])),'AUDIT_DETAIL_CHANGED');
            if($s['pass']===1){$state['first']=FinalSifAuditCron::summary($s);$state['work']=FinalSifAuditCron::fresh(2,count($plans));}
            else $state['finished']=true;
            break;
        }else throw new DomainException('AUDIT_PHASE');
        FinalSifAuditCron::record($s,$phase,$f,$counts,$digest,$passDir);
        if($advance){FinalSifAuditCron::movement($s,$phase);break;}
    }
    // A checkpoint is committed only after all read units of this tick
    // succeeded. A crash leaves at most replayable private issue pages.
    unset($s);MigrationLiveAnalysis::atomic($statePath,$state);
    $report=FinalSifAuditCron::report($state,$plans,$state['finished']?'FINISHED':'IN_PROGRESS');
    MigrationLiveAnalysis::atomic($root.'/report.json',$report);
    echo $state['finished']?"FINAL_SIF_AUDIT_FINISHED\n":"FINAL_SIF_AUDIT_IN_PROGRESS\n";
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]{2,100}$/D',$e->getMessage())?$e->getMessage():MigrationAnalysisDb::error($e);
    if($active&&$root)try{
        $old=is_file($root.'/state.json')?MigrationPreparation::read($root.'/state.json',134217728):null;
        $report=$old?FinalSifAuditCron::report($old,$plans,'ERROR',$code):['format'=>FinalSifAudit::FORMAT,'status'=>'ERROR','assessment'=>'INCOMPLETE','code'=>$code,'go'=>'NO_GO','database_writes'=>0,'flags_changed'=>0];
        $report['attempted_phase']=$state['work']['phase']??null;
        MigrationLiveAnalysis::atomic($root.'/report.json',$report);
    }catch(Throwable){}
    error_log('FINAL_SIF_AUDIT '.$code);echo 'FINAL_SIF_AUDIT_ERROR '.$code."\n";exit(1);
}finally{
    foreach($db as $d)if($d->inTransaction())$d->rollBack();
    if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}
}
