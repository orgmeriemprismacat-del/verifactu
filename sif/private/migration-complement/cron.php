<?php
declare(strict_types=1);
// No HTTP, no commands accepted from requests. Manual/private CLI only.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');
umask(0077);

/** Private own directories only; never change migration-data or the active run. */
function complementDir(string $path): void {
    if(is_link($path))throw new DomainException('COVERAGE_PRIVATE_DIR');
    if(!is_dir($path)&&!mkdir($path,0700))throw new DomainException('COVERAGE_PRIVATE_DIR');
    if(realpath($path)!==$path||(fileperms($path)&0077)!==0)throw new DomainException('COVERAGE_PRIVATE_DIR');
}
function complementWrite(string $path,array $data): void {
    if(is_link($path))throw new DomainException('COVERAGE_FILE');
    $tmp=$path.'.tmp.'.bin2hex(random_bytes(6));
    try{
        $json=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if(file_put_contents($tmp,$json,LOCK_EX)!==strlen($json)||!chmod($tmp,0600)||!rename($tmp,$path))
            throw new DomainException('COVERAGE_FILE');
    }finally{if(is_file($tmp))unlink($tmp);}
}
function complementRead(string $path,int $limit=33554432): array {
    if(!is_file($path)||is_link($path)||filesize($path)>$limit)throw new DomainException('COVERAGE_FILE');
    $v=json_decode(file_get_contents($path),true,64,JSON_THROW_ON_ERROR);
    if(!is_array($v))throw new DomainException('COVERAGE_FILE');
    return $v;
}
function complementCode(Throwable $e): string {
    if($e instanceof DomainException&&preg_match('/^[A-Z0-9_]{2,100}$/D',$e->getMessage()))return $e->getMessage();
    if($e instanceof PDOException)return 'PDO_'.(int)($e->errorInfo[1]??0);
    return 'COVERAGE_UNEXPECTED_ERROR';
}
/** Existing native read-only observers. Keep production and DEV connections separate. */
function complementConnections(string $pay,array $cfg): array {
    $old=$pay.'/private/migration';
    require_once $pay.'/config/load-runtime-secrets.php';
    require_once $pay.'/src/autoload.php';
    MigrationCoverage::check(getenv('SIF_ENV')===$cfg['environment'],'COVERAGE_ENV_MISMATCH');
    if($cfg['environment']==='production'){
        $file=$old.'/produccio/config.php';
        MigrationLiveAnalysis::sourceConfigPrivate($file);$engine=require $file;
        $runtime=require $pay.'/config/sif.php';
        MigrationCoverage::check(is_array($engine)&&($engine['sif_root']??null)===$pay
            &&($engine['pins']['web']['schema']??'web')==='web','COVERAGE_PROD_PINS');
        [$raw,$pins]=MigrationCoverageSupport::connect($engine,$runtime,$cfg,'UTC');
        $db=['GESTIO'=>$raw['gestio'],'WEB'=>$raw['web'],'SIF'=>$raw['factures']];
        return [$db,$pins,$raw];
    }
    $file=$old.'/lots/analysis.local.php';
    MigrationLiveAnalysis::sourceConfigPrivate($file);$analysis=require $file;
    MigrationLiveAnalysis::validate($analysis);
    MigrationCoverage::check(in_array(MigrationLiveAnalysis::sourceMode($analysis),['direct','direct-existing-account'],true),
        'COVERAGE_DEV_DIRECT_SOURCE_REQUIRED');
    // Already qualified DEV-only scope, including the guard against production/AEAT modes.
    [$raw,$pins]=MigrationAnalysisDb::open($analysis);
    foreach(['gestio','web_dev','sif_dev'] as $schema){
        $d=$raw[$schema];MigrationCoverage::check($d->exec("SET SESSION time_zone='+00:00'")!==false,'COVERAGE_CLOCK');
        if(!$d->inTransaction())MigrationCoverage::check($d->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY')!==false
            &&$d->inTransaction(),'COVERAGE_TRANSACTION');
        $seen=$d->query('SELECT DATABASE() AS db,@@session.time_zone AS clock')->fetch(PDO::FETCH_ASSOC);
        MigrationCoverage::check($seen['db']===$schema&&$seen['clock']==='+00:00'&&$d->inTransaction(),'COVERAGE_DEV_PINS');
    }
    return [['GESTIO'=>$raw['gestio'],'WEB'=>$raw['web_dev'],'SIF'=>$raw['sif_dev']],$pins,$raw];
}

function complementText(string $path,string $content):void{
    if(is_link($path))throw new DomainException('COMPLEMENT_FILE');
    $tmp=$path.'.tmp.'.bin2hex(random_bytes(6));
    try{
        if(file_put_contents($tmp,$content,LOCK_EX)!==strlen($content)||!chmod($tmp,0600)||!rename($tmp,$path))
            throw new DomainException('COMPLEMENT_FILE');
    }finally{if(is_file($tmp))unlink($tmp);}
}
function complementRun():int{
    $pay=dirname(__DIR__,2);$base=$pay.'/private/migration-complement-data';$old=$pay.'/private/migration';
    $cov=$pay.'/private/migration-coverage';$lock=null;$raw=[];$root=null;$s=null;$stage='BOOT';$active=false;$done=false;
    register_shutdown_function(static function()use(&$done,&$active,&$stage,$base):void{
        if($active&&!$done)try{complementWrite($base.'/boot-report.json',['status'=>'ERROR','stage'=>$stage,'code'=>'COMPLEMENT_EARLY_EXIT','updated_at'=>gmdate('c')]);}catch(Throwable){}
    });
    try{
        complementDir($base);
        if(is_link($base.'/lock'))throw new DomainException('COMPLEMENT_LOCK');
        $lock=fopen($base.'/lock','c');
        if(!is_resource($lock))throw new DomainException('COMPLEMENT_LOCK');
        if(!flock($lock,LOCK_EX|LOCK_NB)){echo "COMPLEMENT_BUSY\n";return 0;}
        $active=true;
        complementWrite($base.'/boot-report.json',['status'=>'RUNNING','stage'=>$stage,'updated_at'=>gmdate('c')]);
        $stage='DEPENDENCIES';
        require_once $old.'/lots/analysis-db.php';
        require_once $old.'/lots/initial-source.php';
        require_once $cov.'/audit-support.php';
        require_once $cov.'/coverage.php';
        require_once __DIR__.'/complement.php';
        $stage='CONFIG';
        $file=__DIR__.'/complement.local.php';MigrationLiveAnalysis::sourceConfigPrivate($file);$cfg=require $file;
        MigrationCoverage::check(is_array($cfg),'COMPLEMENT_CONFIG');MigrationCoverage::cfg($cfg);
        MigrationCoverage::check($cfg['passes']===1,'COMPLEMENT_PASSES');
        $root=$base.'/'.$cfg['run'];complementDir($root);
        $mapPath=$old.'/incremental-dev/panell/mapa.json';
        $bytes=file_get_contents($mapPath);MigrationCoverageSupport::map($bytes);$map=json_decode($bytes,true,64,JSON_THROW_ON_ERROR);
        $hashes=[];
        foreach([__FILE__,__DIR__.'/complement.php',$cov.'/coverage.php',$cov.'/audit-support.php',$old.'/lots/analysis-core.php',
            $old.'/lots/analysis-db.php',$old.'/lots/initial-source.php',$mapPath] as $path){
            MigrationCoverage::check(is_file($path)&&!is_link($path),'COMPLEMENT_DEPENDENCY');
            $hashes[basename($path)]=hash_file('sha256',$path);
        }
        $binding=MigrationComplement::hash([$cfg['run'],$cfg['environment'],$hashes,MigrationComplement::tasks()]);
        $statePath=$root.'/state.json';
        $s=is_file($statePath)?complementRead($statePath):MigrationComplement::fresh($binding,$cfg['run'],$cfg['environment']);
        MigrationCoverage::check($s['binding']===$binding&&$s['run']===$cfg['run']&&$s['environment']===$cfg['environment'],'COMPLEMENT_NEW_RUN_REQUIRED');
        $total=count(MigrationComplement::tasks());
        if($s['task']<$total){
            $stage='CONNECTIONS';[$db,$pins,$raw]=complementConnections($pay,$cfg);
            MigrationCoverage::check($s['pins']===null||$s['pins']===$pins,'COMPLEMENT_PIN_CHANGED');$s['pins']=$pins;
            $stage='STRUCTURE';$meta=MigrationCoverage::observeStructure($db);$sha=MigrationComplement::schemaPin($meta);
            MigrationCoverage::check($s['schema']===null||$s['schema']===$sha,'COMPLEMENT_SCHEMA_DRIFT');
            if($s['schema']===null){
                $s['schema']=$sha;
                $s['credit_balance_observed_count']=MigrationCoverage::base($meta,'SIF','credit_balance')?
                    (int)MigrationComplement::read($db['SIF'],'SELECT COUNT(*) AS n FROM credit_balance')[0]['n']:null;
            }
            $stage='OBSERVE';$start=microtime(true);$steps=0;
            while($s['task']<$total&&$steps<$cfg['max_steps']&&microtime(true)-$start<$cfg['budget_seconds']){
                MigrationComplement::step($db,$map,$meta,$s);$steps++;
            }
            complementWrite($statePath,$s);
        }
        $stage='REPORT';$finished=$s['task']===$total;$status=$finished?'FINISHED':'IN_PROGRESS';
        if($s['task']>=2*count(MigrationComplement::MANUAL)){
            complementText($root.'/missing-web-selects.sql',MigrationComplement::sql($s));
            complementWrite($root.'/web-manual-review.json',['run'=>$s['run'],'environment'=>$s['environment'],'go'=>'NO_GO','apply_authorized'=>false,
                'counts'=>array_intersect_key($s['counts'],array_flip(MigrationComplement::MANUAL)),
                'differences'=>array_intersect_key($s['details']['different']??[],array_flip(MigrationComplement::MANUAL)),
                'target_only'=>array_intersect_key($s['details']['target_only']??[],array_flip(MigrationComplement::MANUAL)),
                'note'=>'No automatic overwrite or deletion; recheck current destination before manual import.']);
        }
        if($finished){
            complementWrite($root.'/private-residual-review.json',['run'=>$s['run'],'environment'=>$s['environment'],'go'=>'NO_GO',
                'plan_membership_verified'=>false,'fiscal_payment_proof_verified'=>false,'gift_review'=>$s['details']['gift_review']??[],
                'web_field_review'=>$s['details']['field_review']??[],'web_missing_inscripcions'=>$s['details']['missing']['inscripcions']??[],
                'fiscal_review'=>$s['details']['fiscal_review']??[]]);
            $queries="-- NOMÉS LECTURA A GESTIO. Entorn: ".$s['environment'].". No és un pla executable ni prova fiscal.\n";
            $fiscal=array_map(fn($v)=>[$v['id']],$s['details']['fiscal_review']['factures']??[]);
            foreach(array_chunk($fiscal,MigrationComplement::PAGE) as $ids)$queries.=MigrationComplement::selectSql('factures',['id'],['int'],$ids);
            $ins=array_map(fn($v)=>$v['key'],$s['details']['field_review']['inscripcions']??[]);
            foreach(array_chunk($ins,MigrationComplement::PAGE) as $ids)$queries.=MigrationComplement::selectSql('inscripcions',['ID'],['int'],$ids);
            complementText($root.'/residual-review-selects.sql',$queries);
        }
        $report=MigrationComplement::report($s,$status);$report['credit_balance_observed_count']=$s['credit_balance_observed_count']??null;
        complementWrite($root.'/report.json',$report);
        complementWrite($base.'/boot-report.json',['status'=>$status,'stage'=>$stage,'run'=>$cfg['run'],'updated_at'=>gmdate('c')]);
        echo $finished?"COMPLEMENT_FINISHED\n":"COMPLEMENT_IN_PROGRESS\n";return 0;
    }catch(Throwable $e){
        $code=complementCode($e);
        if($active)try{
            complementWrite($base.'/boot-report.json',['status'=>'ERROR','stage'=>$stage,'code'=>$code,'updated_at'=>gmdate('c')]);
            if($root)complementWrite($root.'/report.json',$s&&class_exists('MigrationComplement')?MigrationComplement::report($s,'ERROR',$code):
                ['format'=>'PRISMA_MIGRATION_COMPLEMENT_V1','status'=>'ERROR','code'=>$code,'go'=>'NO_GO','database_writes'=>0]);
        }catch(Throwable){}
        error_log('MIGRATION_COMPLEMENT '.$stage.' '.$code);echo 'COMPLEMENT_ERROR '.$code."\n";return 1;
    }finally{
        $done=true;
        foreach($raw as $d)if($d instanceof PDO&&$d->inTransaction())$d->rollBack();
        if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}
    }
}
exit(complementRun());
