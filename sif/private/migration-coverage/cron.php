<?php
declare(strict_types=1);
// No HTTP, no commands accepted from requests. Manual/private CLI only.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');
umask(0077);

/** Private own directories only; never change migration-data or the active run. */
function coverageDir(string $path): void {
    if(is_link($path))throw new DomainException('COVERAGE_PRIVATE_DIR');
    if(!is_dir($path)&&!mkdir($path,0700))throw new DomainException('COVERAGE_PRIVATE_DIR');
    if(realpath($path)!==$path||(fileperms($path)&0077)!==0)throw new DomainException('COVERAGE_PRIVATE_DIR');
}
function coverageWrite(string $path,array $data): void {
    if(is_link($path))throw new DomainException('COVERAGE_FILE');
    $tmp=$path.'.tmp.'.bin2hex(random_bytes(6));
    try{
        $json=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if(file_put_contents($tmp,$json,LOCK_EX)!==strlen($json)||!chmod($tmp,0600)||!rename($tmp,$path))
            throw new DomainException('COVERAGE_FILE');
    }finally{if(is_file($tmp))unlink($tmp);}
}
function coverageRead(string $path,int $limit=33554432): array {
    if(!is_file($path)||is_link($path)||filesize($path)>$limit)throw new DomainException('COVERAGE_FILE');
    $v=json_decode(file_get_contents($path),true,64,JSON_THROW_ON_ERROR);
    if(!is_array($v))throw new DomainException('COVERAGE_FILE');
    return $v;
}
function coverageCode(Throwable $e): string {
    if($e instanceof DomainException&&preg_match('/^[A-Z0-9_]{2,100}$/D',$e->getMessage()))return $e->getMessage();
    if($e instanceof PDOException)return 'PDO_'.(int)($e->errorInfo[1]??0);
    return 'COVERAGE_UNEXPECTED_ERROR';
}
/** Existing native read-only observers. Keep production and DEV connections separate. */
function coverageConnections(string $pay,array $cfg): array {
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
function coverageRun(): int {
    $pay=dirname(__DIR__,2);$base=$pay.'/private/migration-coverage-data';
    $root=null;$lock=null;$raw=[];$state=null;$active=false;$stage='BOOT';$code=null;$bootComplete=false;
    register_shutdown_function(static function()use(&$active,&$bootComplete,&$stage,$base):void{
        if($active&&!$bootComplete)try{
            coverageWrite($base.'/boot-report.json',['status'=>'ERROR','stage'=>$stage,'code'=>'COVERAGE_UNEXPECTED_EARLY_EXIT','updated_at'=>gmdate('c')]);
        }catch(Throwable){}
    });
    try{
        coverageDir($base);
        if(is_link($base.'/lock'))throw new DomainException('COVERAGE_LOCK');
        $lock=fopen($base.'/lock','c');
        if(!is_resource($lock))throw new DomainException('COVERAGE_LOCK');
        if(!flock($lock,LOCK_EX|LOCK_NB)){echo "COVERAGE_BUSY\n";return 0;}
        $active=true;
        coverageWrite($base.'/boot-report.json',['status'=>'RUNNING','stage'=>$stage,'updated_at'=>gmdate('c')]);
        $stage='DEPENDENCIES';
        $old=$pay.'/private/migration';
        require_once $old.'/lots/analysis-db.php';
        require_once $old.'/lots/initial-source.php';
        require_once __DIR__.'/audit-support.php';
        require_once __DIR__.'/coverage.php';
        $stage='CONFIG';
        $cfgFile=__DIR__.'/coverage.local.php';
        MigrationLiveAnalysis::sourceConfigPrivate($cfgFile);$cfg=require $cfgFile;
        MigrationCoverage::check(is_array($cfg),'COVERAGE_CONFIG');MigrationCoverage::cfg($cfg);
        $root=$base.'/'.$cfg['run'];coverageDir($root);
        $stage='CATALOG';
        $catalog=coverageRead(__DIR__.'/catalog.json',1048576);
        $mapPath=$old.'/incremental-dev/panell/mapa.json';
        $mapBytes=file_get_contents($mapPath);
        // Same complete map seal as the independent final audit.
        $spec=MigrationCoverageSupport::map($mapBytes);
        $map=json_decode($mapBytes,true,64,JSON_THROW_ON_ERROR);
        $policies=MigrationCoverage::catalog($catalog,$map);
        $dependencies=[__FILE__,__DIR__.'/coverage.php',__DIR__.'/catalog.json',
            __DIR__.'/audit-support.php',$old.'/lots/analysis-core.php',$old.'/lots/analysis-db.php',
            $old.'/lots/initial-source.php'];
        $hashes=[];foreach($dependencies as $path){
            MigrationCoverage::check(is_file($path)&&!is_link($path),'COVERAGE_DEPENDENCY');
            $hashes[basename($path)]=hash_file('sha256',$path);
        }
        // Only non-secret config is fingerprinted. A changed policy/code/map requires a NEW run.
        $binding=MigrationCoverage::hash([$cfg['run'],$cfg['environment'],$cfg['passes'],$hashes,MigrationCoverageSupport::MAP_SHA]);
        $statePath=$root.'/state.json';
        $state=is_file($statePath)?coverageRead($statePath):['binding'=>$binding,'run'=>$cfg['run'],
            'environment'=>$cfg['environment'],'passes'=>$cfg['passes'],'pins'=>null,'first'=>null,'work'=>null,'finished'=>false];
        MigrationCoverage::check($state['binding']===$binding&&$state['run']===$cfg['run'],'COVERAGE_NEW_RUN_REQUIRED');
        // Finished state is immutable; recover reports from the completed checkpoint without querying DB.
        if(!$state['finished']){
            $stage='CONNECTIONS';[$db,$pins,$raw]=coverageConnections($pay,$cfg);
            MigrationCoverage::check($state['pins']===null||$state['pins']===$pins,'COVERAGE_PIN_CHANGED');
            $state['pins']=$pins;
            $stage='STRUCTURE';
            $meta=MigrationCoverage::observeStructure($db);
            if($state['work']===null)$state['work']=MigrationCoverage::fresh(1,$meta,$policies);
            else MigrationCoverage::check($state['work']['schema_sha']===MigrationCoverage::hash($meta),'COVERAGE_SCHEMA_DRIFT');
            coverageWrite($statePath,$state);
            $stage='OBSERVE';
            $start=microtime(true);$steps=0;
            while($state['work']['phase']!=='END'&&$steps<$cfg['max_steps']&&microtime(true)-$start<$cfg['budget_seconds']){
                MigrationCoverage::step($db,$state['work'],$policies,$spec,$cfg['environment']);$steps++;
            }
            if($state['work']['phase']==='END'){
                if($state['work']['pass']===1&&$cfg['passes']===2){
                    $state['first']=MigrationCoverage::summary($state['work']);
                    $state['work']=MigrationCoverage::fresh(2,$meta,$policies);
                }else $state['finished']=true;
            }
            coverageWrite($statePath,$state);
        }
        $stage='REPORT';
        $report=MigrationCoverage::status($state,$state['finished']?'FINISHED':'IN_PROGRESS');
        if($state['finished']){
            $backlog=MigrationCoverage::backlog($report['observations']);
            $header=['format'=>MigrationCoverage::FORMAT,'run'=>$state['run'],'environment'=>$state['environment'],
                'assessment'=>$report['assessment'],'go'=>'NO_GO','apply_authorized'=>false,'database_writes'=>0,
                'not_executable'=>true,'direct_coverage'=>$report['observations']['counts'],
                'scan_count_consistency'=>$report['observations']['scan_count_consistency'],
                'skipped'=>$report['observations']['skipped'],'web_column_type_review'=>$report['observations']['web_column_type_review'],'plan_membership_and_fiscal_proof_verified'=>false,
                'observation_sha'=>MigrationCoverage::hash($report['observations'])];
            coverageWrite($root.'/migration-report.json',$header+['tables'=>$backlog['migration'],
                'unclassified'=>$backlog['unclassified'],'source_tables'=>$backlog['source_tables']]);
            coverageWrite($root.'/reconstruction-backlog.json',$header+[
                'state'=>'WAITING_FOR_MIGRATION_COVERAGE_REVIEW','tables'=>$backlog['reconstruction'],
                'unclassified'=>$backlog['unclassified'],
                'web_original_fields'=>[
                    'inscripcions.TIPUS_DOCUMENT'=>'Checksum DNI/NIE vàlid i decisió existent; no inferir domicili.',
                    'inscripcions.PAIS_EMISSOR_DOCUMENT'=>'Només prova original o checksum vàlid per ES, segons decisió existent.',
                    'inscripcions.PAIS_DOMICILI'=>'Sense backfill inferit; font original acreditada.',
                    'inscripcions.USOC_PAYMENT_MODEL'=>'Contrast de model original/afiliació/entitat; no deduir-lo de TIPUS_DESC.',
                    'inscripcions.A_PAGAR/PAGAMENT'=>'PACK actius: normalització final separada, només amb conciliació fiscal i decisió pròpia.'
                ],
                'next'=>'Review direct coverage and original evidence; then use canonical owners to compile disjoint plans. No row, request, journal, payment or fiscal event created.'
            ]);
        }
        coverageWrite($root.'/report.json',$report);
        coverageWrite($base.'/boot-report.json',['status'=>$report['status'],'stage'=>$stage,'run'=>$cfg['run'],'updated_at'=>gmdate('c')]);
        echo $state['finished']?"COVERAGE_FINISHED\n":"COVERAGE_IN_PROGRESS\n";return 0;
    }catch(Throwable $e){
        $code=coverageCode($e);
        if($active)try{
            coverageWrite($base.'/boot-report.json',['status'=>'ERROR','stage'=>$stage,'code'=>$code,'updated_at'=>gmdate('c')]);
            if($root){
                $oldState=is_file($root.'/state.json')?coverageRead($root.'/state.json'):null;
                $report=$oldState&&class_exists('MigrationCoverage')?MigrationCoverage::status($oldState,'ERROR',$code):
                    ['format'=>'PRISMA_WEB_SIF_MIGRATION_COVERAGE_V1','status'=>'ERROR','go'=>'NO_GO','database_writes'=>0,'code'=>$code];
                $report['attempted_stage']=$stage;
                coverageWrite($root.'/report.json',$report);
            }
        }catch(Throwable){}
        error_log('MIGRATION_COVERAGE '.$stage.' '.$code);echo 'COVERAGE_ERROR '.$code."\n";return 1;
    }finally{
        $bootComplete=true;
        foreach($raw as $d)if($d instanceof PDO&&$d->inTransaction())$d->rollBack();
        if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}
    }
}
exit(coverageRun());
