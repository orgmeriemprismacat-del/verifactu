<?php
declare(strict_types=1);
// Only private CLI, no arguments. This file is outside the active migrator.
if(PHP_SAPI!=='cli'||$argc!==1||realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__))exit(1);
ini_set('display_errors','0');umask(0077);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
$lots=dirname(__DIR__).'/migration/lots';
require_once $lots.'/preparation.php';
require_once $lots.'/final-sif-audit.php';
require_once __DIR__.'/reader.php';

$root=null;$lock=null;$db=[];$state=null;$locked=false;
try{
    $pay=dirname(__DIR__,2);
    require_once $pay.'/config/load-runtime-secrets.php';
    require_once $pay.'/src/autoload.php';
    PackFinalPlan::check(getenv('SIF_ENV')==='production','PROD_ONLY');
    $cfg=__DIR__.'/preview.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;
    PackFinalPlan::check(is_array($c),'CONFIG');$scope=PackFinalPlan::scopeMode($c);
    PackFinalPlan::productionScope($scope,'PREVIEW');$op=$scope===PackFinalPlan::OPERATIONAL;
    PackFinalPlan::check(MigrationLiveAnalysis::validRun($c['run']??null)&&is_array($c['fees']??null)
        &&($op?(($c['audit_run']??'')===''&&($c['audit_report_sha256']??'')===''&&!$c['fees']):(MigrationLiveAnalysis::validRun($c['audit_run']??null)&&MigrationInitialSource::hex($c['audit_report_sha256']??null)))
        &&is_int($c['budget_seconds']??null)&&$c['budget_seconds']>=3&&$c['budget_seconds']<=20,'CONFIG');
    foreach($c['fees'] as $id=>$f)PackFinalPlan::check(is_int($id)&&$id>0&&is_array($f)&&is_int($f['idpag']??null)
        &&$f['idpag']>0&&PackFinalPlan::cents($f['fee']??null)>0&&PackFinalPlan::cents($f['before_a_pagar']??null)>0,'FEE_CONFIG');
    // No implicit claim that a FINISHED audit authorizes any writes.
    $ar=['assessment'=>'PER_CASE_DEPENDENCIES_ONLY'];
    if(!$op){
    $audit=$pay.'/private/migration-data/final-sif-audit/'.$c['audit_run'].'/report.json';
    PackFinalPlan::check(is_file($audit)&&!is_link($audit)&&realpath($audit)===$audit&&(fileperms($audit)&0077)===0&&filesize($audit)<=16777216,'FINAL_AUDIT_PATH');
    $auditBytes=file_get_contents($audit);PackFinalPlan::check(is_string($auditBytes)&&hash_equals($c['audit_report_sha256'],hash('sha256',$auditBytes)),'FINAL_AUDIT_SHA');
    $ar=json_decode($auditBytes,true,512,JSON_THROW_ON_ERROR);
    PackFinalPlan::audit($ar,FinalSifAudit::PLAN_COUNT);
    PackFinalPlan::check(($ar['run']??null)===$c['audit_run'],'FINAL_AUDIT_RUN');
    }
    $prod=dirname($lots).'/produccio/config.php';MigrationLiveAnalysis::sourceConfigPrivate($prod);$engine=require $prod;
    $runtime=require $pay.'/config/sif.php';
    PackFinalPlan::check(is_array($engine)&&($engine['sif_root']??null)===$pay&&($runtime['env']??null)==='production','PROD_CONFIG');
    $parent=$pay.'/private/migration-data';MigrationPreparation::privateDir($parent);
    $base=$parent.'/pack-final-normalization';MigrationPreparation::privateDir($base);
    $root=$base.'/'.$c['run'];MigrationPreparation::privateDir($root);
    PackFinalPlan::check(!is_link($base.'/lock'),'LOCK_PATH');$lock=fopen($base.'/lock','c');PackFinalPlan::check(is_resource($lock),'LOCK');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "PACK_FINAL_BUSY\n";exit;}
    $locked=true;
    $files=[__FILE__,__DIR__.'/plan.php',__DIR__.'/reader.php',$lots.'/final-sif-audit.php',$lots.'/analysis-db.php',$lots.'/analysis-core.php',dirname(__DIR__).'/checkout-release/inc/PackEnrollmentMoneyAllocator.php'];
    $binding=PackFinalPlan::hash([PackFinalPlan::VERSION,$scope,$c['run'],$c['audit_run']??'',$c['audit_report_sha256']??'',$c['fees'],$engine['pins'],array_map(static fn(string $f)=>hash_file('sha256',$f),$files)]);
    $fresh=static fn(int $pass):array=>['pass'=>$pass,'cursor'=>0,'chain'=>str_repeat('0',64),'statuses'=>[],'reasons'=>[],'composition'=>[],'protected_members'=>0,'processed'=>0,'volume'=>null,'totals'=>[],'pages'=>0,'no_idpag'=>null,'finished'=>false];
    $statePath=$root.'/state.json';$state=is_file($statePath)?MigrationPreparation::read($statePath,16777216):['binding'=>$binding,'pins'=>null,'first'=>null,'work'=>$fresh(1)];
    PackFinalPlan::check($state['binding']===$binding,'RESUME_NEW_RUN_REQUIRED');
    $report=static function(array $s,string $status,?string $code=null)use($c,$ar,$scope,$op):array{
        $w=$s['work'];$first=$s['first'];$stable=$status==='FINISHED'&&is_array($first)&&$first['chain']===$w['chain']&&$first['statuses']===$w['statuses']&&$first['totals']===$w['totals']&&$first['no_idpag']===$w['no_idpag'];
        return ['format'=>PackFinalPlan::FORMAT,'version'=>PackFinalPlan::VERSION,'run'=>$c['run'],'status'=>$status,'code'=>$code,'environment'=>'production',
          'assessment'=>$status!=='FINISHED'?'INCOMPLETE':($op?'OPERATIONAL_PREVIEW_COMPLETE':($stable?'PREVIEW_STABLE_REVIEW_REQUIRED':'DRIFT_REVIEW')),
          'scope'=>$scope,'audit_run'=>$c['audit_run']??'','audit_report_sha256'=>$c['audit_report_sha256']??'','audit_assessment'=>$ar['assessment'],
          'stable_two_passes'=>$stable,'single_pass_operational'=>$op,'pass'=>$w['pass'],'last_idpag'=>$w['cursor'],'statuses'=>$w['statuses'],'reasons'=>$w['reasons'],'composition'=>$w['composition'],'protected_members'=>$w['protected_members'],'processed'=>$w['processed'],'total'=>$status==='FINISHED'?$w['processed']:($w['volume']!==null&&$w['volume']>$w['processed']?$w['volume']:null),'candidate_count'=>$w['statuses']['CANDIDATE_COMMERCIAL_ONLY']??0,'totals'=>$w['totals'],
          'no_idpag'=>$w['no_idpag'],'detail_pages'=>$w['pages'],'first_pass'=>$first,'preview_chain_sha256'=>$w['chain'],
          'go'=>'NO_GO','apply_authorized'=>false,'database_writes'=>0,'flags_changed'=>0,'external_writer_freeze_verified'=>false,'updated_utc'=>gmdate('c')];
    };
    $verifyPass=static function(array $v)use($root):void{
        $chain=PackFinalPlan::hash([str_repeat('0',64),$v['no_idpag']]);$last=0;
        for($i=1;$i<=$v['pages'];$i++){
            $file=$root.'/pass-'.$v['pass'].'/page-'.sprintf('%06d',$i).'.json';
            $p=MigrationPreparation::read($file,16777216);
            PackFinalPlan::check(($p['page']??null)===$i&&is_array($p['rows']??null)&&$p['rows']
                &&($p['sha256']??null)===PackFinalPlan::hash($p['rows']),'DETAIL_PAGE_CHANGED');
            foreach($p['rows'] as $r){
                PackFinalPlan::check(is_int($r['idpag']??null)&&$r['idpag']>$last,'DETAIL_PAGE_ORDER');
                $last=$r['idpag'];$chain=PackFinalPlan::hash([$chain,$r]);
            }
            PackFinalPlan::check($last===($p['through_idpag']??null),'DETAIL_PAGE_CURSOR');
        }
        PackFinalPlan::check($last===$v['cursor']&&hash_equals($v['chain'],$chain),'DETAIL_CHAIN_CHANGED');
    };
    if($state['work']['finished']){
        if(!$op)$verifyPass($state['first']);$verifyPass($state['work']);
        // Recreate report deterministically if a previous tick stopped after checkpoint.
        MigrationLiveAnalysis::atomic($root.'/report.json',$report($state,'FINISHED'));echo "PACK_FINAL_FINISHED\n";exit;
    }
    [$db,$pins]=FinalSifAuditCron::connect($engine,$runtime,$c,'LEGACY');
    PackFinalPlan::check($state['pins']===null||$state['pins']===$pins,'PIN_CHANGED');$state['pins']=$pins;
    $w=&$state['work'];$dir=$root.'/pass-'.$w['pass'];MigrationPreparation::privateDir($dir);
    $started=microtime(true);
    if($w['no_idpag']===null){
        $w['no_idpag']=['gestio'=>PackFinalReader::noKey($db['gestio'],$op),'web'=>PackFinalReader::noKey($db['web'],$op)];
        if($op)$w['volume']=PackFinalReader::volume($db);
        $w['chain']=PackFinalPlan::hash([$w['chain'],$w['no_idpag']]);
    }
    $ids=array_values(array_unique(array_merge(PackFinalReader::census($db['gestio'],$w['cursor'],$op),PackFinalReader::census($db['web'],$w['cursor'],$op))));
    sort($ids,SORT_NUMERIC);$ids=array_slice($ids,0,$op?50:PackFinalPlan::PAGE);
    if(!$ids){
        // No empty-page fictitious candidate. First pass sealed in state, second
        // pass starts later from IDPAG 0, under different read transactions.
        $verifyPass($w);
        if($op){$w['finished']=true;}
        elseif($w['pass']===1){$state['first']=$w;unset($w);$state['work']=$fresh(2);}
        else {$verifyPass($state['first']);$w['finished']=true;}
    }else{
        $details=[];
        foreach($ids as $id){
            $r=PackFinalReader::inspect($db,$id,$c['fees'],$op);
            $details[]=$r;$w['cursor']=$id;$w['chain']=PackFinalPlan::hash([$w['chain'],$r]);
            $status=$r['status'];$w['statuses'][$status]=($w['statuses'][$status]??0)+1;$w['processed']++;
            $reason=$r['code']??$status;$w['reasons'][$reason]=($w['reasons'][$reason]??0)+1;
            if(isset($r['composition_evidence'])){
                $method=is_array($r['composition_evidence'])?implode('/',$r['composition_evidence']):$r['composition_evidence'];
                $w['composition'][$method]=($w['composition'][$method]??0)+1;
            }
            $w['protected_members']+=count($r['history_ids']??[]);
            foreach(($r['totals']??[]) as $key=>$v)$w['totals'][$key]=($w['totals'][$key]??0)+$v;
            if(microtime(true)-$started>=$c['budget_seconds'])break;
        }
        // Each detail page is private. A crash before state checkpoint replays
        // the page at the same ordinal; no database write has happened.
        $page=++$w['pages'];MigrationLiveAnalysis::atomic($dir.'/page-'.sprintf('%06d',$page).'.json',
            ['page'=>$page,'through_idpag'=>$w['cursor'],'rows'=>$details,'sha256'=>PackFinalPlan::hash($details)]);
    }
    unset($w);
    MigrationLiveAnalysis::atomic($statePath,$state);
    $finished=$state['work']['finished'];
    MigrationLiveAnalysis::atomic($root.'/report.json',$report($state,$finished?'FINISHED':'IN_PROGRESS'));
    echo $finished?"PACK_FINAL_FINISHED\n":"PACK_FINAL_IN_PROGRESS\n";
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]{2,100}$/D',$e->getMessage())?$e->getMessage():'PACK_FINAL_RUNTIME_ERROR';
    if($locked&&$root)try{MigrationLiveAnalysis::atomic($root.'/report.json',['format'=>PackFinalPlan::FORMAT,'version'=>PackFinalPlan::VERSION,'run'=>$c['run']??null,'environment'=>'production','status'=>'ERROR','code'=>$code,'go'=>'NO_GO','database_writes'=>0,'apply_authorized'=>false,'flags_changed'=>0]);}catch(Throwable){}
    error_log('PACK_FINAL '.$code);echo 'PACK_FINAL_ERROR '.$code."\n";exit(1);
}finally{
    foreach($db as $d)if($d->inTransaction())$d->rollBack();
    if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}
}

