<?php
declare(strict_types=1);
// No arguments; no application, write engine, authorization or flags.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');umask(0077);
require_once __DIR__.'/production-check.php';
$parent=dirname(__DIR__,2).'/migration-data/preparation-live';
$base=$parent.'/production-check';$stage='PRIVATE_DIRECTORY';$run=null;$lock=null;$active=false;$connectionPins=[];$mapDiagnostic=[];$diagnostic=[];$generation=null;
$status=static function(string $state,?string $code=null,array $progress=[])use($base,&$stage,&$run,&$connectionPins,&$mapDiagnostic,&$diagnostic,&$generation):void{
    MigrationLiveAnalysis::atomic($base.'/status.json',['format'=>MigrationProductionCheck::FORMAT,'run'=>$run,'stage'=>$stage,'status'=>$state,'code'=>$code,'progress'=>$progress,'connections'=>$connectionPins,'map'=>$mapDiagnostic,'diagnostic'=>$diagnostic,'generation'=>$generation,'updated'=>gmdate('c'),'go'=>'NO_GO']);
};
$progress=static fn(array $s):array=>['tables'=>$s['table_index'],'pages'=>$s['page_index'],'groups'=>$s['group_index'],'sealed_lots'=>$s['seal_index'],'phase'=>$s['phase']];
try{
    MigrationProductionCheck::check(is_dir($parent)&&!is_link($parent)&&realpath($parent)===$parent&&(fileperms($parent)&0077)===0,'PATH');
    MigrationPreparation::privateDir($base);
    MigrationProductionCheck::check(!is_link($base.'/lock'),'PATH');$lock=fopen($base.'/lock','c');
    MigrationProductionCheck::check(is_resource($lock),'PATH');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "PRODUCTION_CHECK_BUSY\n";exit;}
    $active=true;$stage='CONFIGURATION';$status('RUNNING');
    $cfg=__DIR__.'/production-check.local.php';MigrationProductionCheck::check(is_file($cfg)&&!is_link($cfg),'PRODUCTION_CONFIG_MISSING');MigrationLiveAnalysis::sourceConfigPrivate($cfg);$pc=require $cfg;MigrationProductionCheck::config($pc);$run=$pc['run'];
    $cfg=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;MigrationLiveAnalysis::validate($c);
    MigrationProductionCheck::check(in_array(MigrationLiveAnalysis::sourceMode($c),['direct','direct-existing-account'],true),'SOURCE_CONFIG');
    $stage='SEALED_PREPARATION';$status('RUNNING');$prepReport=MigrationPreparation::read($parent.'/report.json');
    MigrationProductionCheck::check(($prepReport['format']??null)===MigrationPreparation::FORMAT&&($prepReport['phase']??null)==='finished'&&$prepReport['run']===$c['run']&&$prepReport['go']==='NO_GO','ANALYSIS_REQUIRED');
    $sourceDir=$parent.'/'.$c['run'];MigrationPreparation::privateDir($sourceDir);
    $prep=MigrationPreparation::read($sourceDir.'/state.json',33554432);$map=MigrationLiveAnalysis::map();
    $manifest=MigrationPreparation::hash([$prep['map_hash'],$prep['pins'],$prep['pages'],$prep['group_files'],$prep['as_of']]);
    MigrationProductionCheck::check($prep['phase']==='finished'&&$prep['run']===$c['run']&&$prep['map_hash']===MigrationPreparation::hash($map)&&hash_equals($prepReport['manifest_sha256'],$manifest),'PREPARATION_HASH');
    $dir=$base.'/'.$run;MigrationPreparation::privateDir($dir);
    $statePath=$dir.'/state.json';MigrationProductionCheck::check(!is_link($statePath),'PATH');
    $s=is_file($statePath)?MigrationPreparation::read($statePath,33554432):null;
    if($s!==null)MigrationProductionCheck::check($s['format']===MigrationProductionCheck::FORMAT
        &&in_array($s['version'],[MigrationProductionCheck::VERSION,MigrationProductionCheck::PREVIOUS_VERSION],true)
        &&$s['run']===$run&&$s['preparation_manifest']===$manifest,'PREPARATION_CHANGED');
    $generation=$s['generation']??($s!==null?'legacy':null);
    $stage='CONNECT_GESTIO_AND_DEV';$status('RUNNING');
    [$db,$devPins]=MigrationAnalysisDb::open($c);
    MigrationProductionCheck::check($devPins===$prep['pins'],'SOURCE_DEV_IDENTITY_CHANGED');
    foreach(['web','factures'] as $name){
        $stage='CONNECT_'.strtoupper($name);$status('RUNNING');
        try{
            $schema=MigrationProductionCheck::schema($pc,$name);
            [$db[$name],$pin]=MigrationAnalysisDb::productionRead($pc[$name],$schema,$pc[$name]['ca']);
            $connectionPins[$name]=['schema'=>$schema,'read_only'=>true,'fingerprint'=>$pin,'configured_pin_matches'=>$pc[$name]['pin']!==''&&hash_equals($pc[$name]['pin'],$pin)];
            MigrationProductionCheck::check($pc[$name]['pin']===''||$connectionPins[$name]['configured_pin_matches'],'PROD_PIN_MISMATCH');
        }catch(Throwable $e){
            unset($db[$name]);$connectionPins[$name]=['schema'=>MigrationProductionCheck::schema($pc,$name),'read_only'=>false,'code'=>$e instanceof DomainException&&$e->getMessage()==='PROD_PIN_MISMATCH'?'PROD_PIN_MISMATCH':MigrationAnalysisDb::error($e)];
        }
    }
    $stage='PRODUCTION_CONNECTIONS';MigrationProductionCheck::check(isset($db['web'],$db['factures']),'PROD_CONNECTION_REVIEW');
    $stage='MAP_INTEGRITY';$mapDiagnostic=MigrationProductionCheck::mapDiagnostic();$status('RUNNING');
    MigrationProductionCheck::map($map);
    $stage='SCHEMA_INVENTORY';$status('RUNNING');
    $inventory=MigrationAnalysisDb::inventory(['web'=>$db['web'],'factures'=>$db['factures']]);
    $structures=['web'=>MigrationProductionCheck::controls($inventory['web'],MigrationProductionCheck::WEB_CONTROLS),
        'sif'=>MigrationProductionCheck::controls($inventory['factures'],MigrationProductionCheck::SIF_CONTROLS),
        'prices'=>MigrationPreparation::structures($db['web'])];
    $devStructures=MigrationPreparation::structures($db['web_dev']);
    if($devStructures!==$prep['structures']){
        $diagnostic=['dev_structure_changes'=>MigrationProductionCheck::inventoryDelta(['web_dev'=>$prep['structures']],['web_dev'=>$devStructures])];
        // Never reinterpret the sealed DEV preparation after its schema changes.
        throw new DomainException('DEV_SCHEMA_CHANGED');
    }
    $fiscalReadable=MigrationProductionCheck::fiscalReadable($db,$inventory);
    $schemaFingerprints=MigrationProductionCheck::schemaFingerprints($db);
    $diagnostic=['control_engines'=>MigrationProductionCheck::controlEngines($inventory),'fiscal_readable'=>$fiscalReadable];
    $restart=null;
    if($s!==null){
        $reason=MigrationProductionCheck::resumeReason($s,$connectionPins,$inventory,$structures);
        if($reason===null&&(($s['fiscal_readable']??null)!==$fiscalReadable||($s['schema_fingerprints']??null)!==$schemaFingerprints))$reason='PROD_SCHEMA_CHANGED';
        if($reason!==null){
            $restart=['reason'=>$reason,'changes'=>MigrationProductionCheck::inventoryDelta(MigrationProductionCheck::inventoryShape($s['inventory']),MigrationProductionCheck::inventoryShape($inventory))];
            $restart['archive']=MigrationProductionCheck::archive($dir,$base,$s,$reason);
            $diagnostic['restart']=$restart;$s=null;
        }
    }
    if($s===null){
        $s=MigrationProductionCheck::init($prep,$connectionPins,$inventory,$structures,$run,$manifest,$map);
        $s['restart']=$restart;
        $s['fiscal_readable']=$fiscalReadable;$s['schema_fingerprints']=$schemaFingerprints;
    }
    $s['pins']=$connectionPins;$generation=$s['generation'];
    MigrationLiveAnalysis::atomic($statePath,$s);
    if($s['phase']==='finished'){
        MigrationLiveAnalysis::atomic($base.'/report.json',MigrationProductionCheck::report($s,$c,$prepReport));
        $stage='COMPLETE';$status('FINISHED',null,$progress($s));echo "PRODUCTION_CHECK_FINISHED\n";exit;
    }
    $started=microtime(true);$lastStage='';
    do{
        $stage=strtoupper($s['phase']);
        if($lastStage!==$stage){$status('RUNNING',null,$progress($s));$lastStage=$stage;}
        switch($s['phase']){
            case 'tables':MigrationProductionCheck::table($s,$db,$map,$prep);break;
            case 'pages':MigrationProductionCheck::advancePage($s,$db,$map,$prep,$sourceDir,$dir);break;
            case 'groups':MigrationProductionCheck::advanceGroup($s,$db,$map,$prep,$sourceDir,$dir);break;
            case 'seal':
                MigrationProductionCheck::check(array_sum(array_column($s['lanes'],'members'))===$prep['tables']['inscripcions']['source']
                    &&array_sum($s['fiscal'])===$prep['tables']['factures']['source']&&array_sum($s['fiscal_observed'])===$prep['tables']['factures']['source']&&array_sum($s['fiscal_dev'])===$prep['tables']['factures']['source'],'PRODUCTION_CENSUS_INVALID');
                foreach($s['web'] as $r)MigrationProductionCheck::check(array_sum($r['counts'])===$r['source'],'PRODUCTION_CENSUS_INVALID');
                foreach(array_slice($s['files'],$s['seal_index'],20) as $file){MigrationPreparation::read($dir.'/'.$file['file'],16777216,$file['sha256']);$s['seal_index']++;}
                if($s['seal_index']===count($s['files'])){$s['phase']='finished';$s['finished_at']=gmdate('c');}break;
            default:throw new DomainException('PRODUCTION_CENSUS_INVALID');
        }
        MigrationLiveAnalysis::atomic($statePath,$s);
    }while($s['phase']!=='finished'&&microtime(true)-$started<$c['budget_seconds']);
    $stage=$s['phase']==='finished'?'COMPLETE':strtoupper($s['phase']);
    MigrationLiveAnalysis::atomic($base.'/report.json',MigrationProductionCheck::report($s,$c,$prepReport));
    $status($s['phase']==='finished'?'FINISHED':'IN_PROGRESS',null,$progress($s));
    echo $s['phase']==='finished'?"PRODUCTION_CHECK_FINISHED\n":"PRODUCTION_CHECK_IN_PROGRESS\n";
}catch(Throwable $e){
    $allowed=['PRODUCTION_CONFIG','PRODUCTION_CONFIG_MISSING','PROD_CONNECTION_REVIEW','PRODUCTION_CENSUS_INVALID','ANALYSIS_REQUIRED','PREPARATION_HASH','PREPARATION_FILE','MAP_VERSION','MAP_FILE','MAP_CONTENT_MISMATCH','MAP_SOURCE_DRIFT','MAP_ROUTE_COUNT','PROD_PIN_MISMATCH','PROD_LIVE_DRIFT','MONEY','PATH','PIN_CHANGED','PREPARATION_CHANGED','SOURCE_DEV_IDENTITY_CHANGED','PROD_IDENTITY_CHANGED','DEV_SCHEMA_CHANGED','SOURCE_DRIFT'];
    $code=$e instanceof DomainException&&in_array($e->getMessage(),$allowed,true)?$e->getMessage():MigrationAnalysisDb::error($e);
    try{
        if($active)$status('ERROR',$code);
        elseif(is_dir($parent)&&!is_link($parent)&&realpath($parent)===$parent&&(fileperms($parent)&0077)===0)
            MigrationLiveAnalysis::atomic($parent.'/production-check-status.json',['format'=>MigrationProductionCheck::FORMAT,'run'=>$run,'stage'=>$stage,'status'=>'ERROR','code'=>$code,'updated'=>gmdate('c'),'go'=>'NO_GO']);
    }catch(Throwable){}
    error_log('MIGRATION_PRODUCTION_CHECK_ERROR code='.$code.' stage='.$stage);
    echo 'PRODUCTION_CHECK_ERROR '.$code.' '.$stage."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
