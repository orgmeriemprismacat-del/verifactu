<?php
declare(strict_types=1);
define('PRISMA_MIGRATION_ANALYSIS',true);
require dirname(__DIR__).'/production-check.php';
function pcOk(bool $v):void{if(!$v)throw new RuntimeException('check failed');}
function pcReject(callable $f,string $reason):void{try{$f();throw new LogicException('not refused');}catch(DomainException $e){pcOk($e->getMessage()===$reason);}}
$a=str_repeat('a',64);$b=str_repeat('b',64);
$g=['priority'=>'P0_REVIEW_OR_OPEN','reasons'=>['PENDING_LEGACY_BALANCE','EDITION_REVIEW']];
pcOk(MigrationProductionCheck::lane($g)==='ACTIVE_OR_BALANCE_REVIEW');
pcOk(MigrationProductionCheck::lane(['priority'=>'P0_REVIEW_OR_OPEN','reasons'=>['BALANCE_REVIEW']])==='ACTIVE_OR_BALANCE_REVIEW');
pcOk(MigrationProductionCheck::lane(['priority'=>'P0_REVIEW_OR_OPEN','reasons'=>['FISCAL_FAMILY_REVIEW']])==='HISTORICAL_UNRESOLVED');
pcOk(MigrationProductionCheck::lane(['priority'=>'P2_CLOSED_SETTLED_CANDIDATE','reasons'=>[]])==='CLOSED_SETTLED_DEFERRAL_CANDIDATE');
foreach([
 [$a,$a,$b,$b,true,'SAME_TRACKED_OBSERVED'],[$a,$b,$b,$b,true,'DIFFERENT_TRACKED_REVIEW'],
 [$a,$a,null,null,true,'SAME_UNOWNED_REVIEW'],[$a,$b,null,null,true,'DIFFERENT_UNOWNED_REVIEW'],
 [$a,null,null,null,true,'ABSENT_REVIEW'],[$a,null,$b,null,true,'STALE_CLAIM_REVIEW'],
 [$a,$a,$b,$a,true,'TARGET_DRIFT_REVIEW'],[$a,null,null,null,false,'ABSENT_JOURNAL_PENDING'],
 [$a,$a,null,null,false,'SAME_UNOWNED_REVIEW'],
] as $v){$expected=array_pop($v);pcOk(MigrationProductionCheck::disposition(...$v)===$expected);}
pcOk(MigrationProductionCheck::ownerHash(['ID'=>'1','import'=>'-12.3','name'=>'à/x','empty'=>null],['cols'=>['ID','import','name','empty']])===MigrationProductionCheck::prodHash(['1',-1230,'à/x',null]));
$bundle=fn($schema)=>['dsn'=>'mysql:host=localhost;dbname='.$schema.';charset=utf8mb4','user'=>'u','password'=>'p','ca'=>'','pin'=>''];
MigrationProductionCheck::config(['run'=>'test-20261231','web'=>$bundle('web'),'factures'=>$bundle('factures')]);
MigrationProductionCheck::config(['run'=>'test-20261231','web'=>$bundle('web_prisma')+['schema'=>'web_prisma'],'factures'=>$bundle('factures')]);
pcReject(fn()=>MigrationProductionCheck::config(['run'=>'test-20261231','web'=>$bundle('web_prisma')+['schema'=>'web'],'factures'=>$bundle('factures')]),'DSN_INVALID');
pcReject(fn()=>MigrationProductionCheck::config(['run'=>'test-20261231','web'=>$bundle('web_dev')+['schema'=>'web_dev'],'factures'=>$bundle('factures')]),'PRODUCTION_CONFIG');
pcReject(fn()=>MigrationProductionCheck::config(['run'=>'test-20261231','web'=>$bundle('web_dev'),'factures'=>$bundle('factures')]),'DSN_INVALID');
pcReject(fn()=>MigrationLiveAnalysis::sourceDsn($bundle('web')),'DSN_INVALID');
pcReject(fn()=>MigrationLiveAnalysis::sourceDsn($bundle('gestio_dev'),'gestio_dev'),'DSN_INVALID');
$map=MigrationLiveAnalysis::map();pcOk(count(MigrationProductionCheck::map($map))===62);
$bytes=MigrationProductionCheck::mapFile();$full=MigrationProductionCheck::mapBytes($bytes);
pcOk(MigrationProductionCheck::mapBytes(str_replace("\n","\r\n",$bytes))===$full);
pcOk(MigrationProductionCheck::mapBytes(json_encode($full,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT))===$full);
$changed=$full;$changed['acredit_cdd']['dest']='gestio_dev';
pcReject(fn()=>MigrationProductionCheck::mapBytes(json_encode($changed,JSON_THROW_ON_ERROR)),'MAP_CONTENT_MISMATCH');
pcReject(fn()=>MigrationProductionCheck::mapBytes('{invalid}'),'MAP_CONTENT_MISMATCH');
$badMap=$map;unset($badMap['acredit_cdd']);
pcReject(fn()=>MigrationProductionCheck::map($badMap),'MAP_SOURCE_DRIFT');
$prep=['run'=>'inventari-20261230-01'];$s=MigrationProductionCheck::init($prep,[],[],[],'test-20261231',$a,$map);
$s['phase']='finished';foreach($s['web'] as &$r){$r['status']='READABLE';$r['target']=0;$r['claims']=0;$r['engine']='InnoDB';$r['triggers']=0;}unset($r);
$s['web']['inscripcions']['counts']=['SAME_TRACKED_OBSERVED'=>3,'ABSENT_REVIEW'=>2,'DIFFERENT_TRACKED_REVIEW'=>1,'SAME_UNOWNED_REVIEW'=>5];
$s['dev_rows']=4;$s['fiscal']=['INVOICE_AND_BRIDGE_REVIEW'=>2];$s['fiscal_dev']=['INVOICE_AND_BRIDGE_REVIEW'=>1];
$s['lanes']['ACTIVE_OR_BALANCE_REVIEW']['dev_pending']=6;$s['lanes']['ACTIVE_OR_BALANCE_REVIEW']['prod_pending']=3;
$s['lanes']['HISTORICAL_UNRESOLVED']['prod_pending']=1000;
$c=['fixed_minutes'=>null,'margin_percent'=>25,'reserve_minutes'=>239];
$r=MigrationProductionCheck::report($s,$c,[]);
pcOk($r['go']==='NO_GO'&&$r['approval']===null&&!$r['source_frozen']&&$r['web_counts']['SAME_UNOWNED_REVIEW']===5);
pcOk($r['partial_scenarios_minutes']['rapid']===MigrationLiveAnalysis::deadline(['rows'=>7,'invoices'=>3,'bridges'=>3,'projections'=>9],['rows'=>20,'invoices'=>1,'bridges'=>5,'projections'=>5],$c));
$s['fiscal']['STRUCTURE_REVIEW']=1;pcOk(MigrationProductionCheck::report($s,$c,[])['partial_scenarios_minutes']===[]);
$cron=file_get_contents(dirname(__DIR__).'/production-check-cron.php');$lib=file_get_contents(dirname(__DIR__).'/production-check.php');
pcOk(str_contains($cron,"PHP_SAPI!=='cli'||\$argc!==1")&&!str_contains($cron,'lotEngine(')&&!str_contains($cron,'lotControl('));
pcOk(!preg_match('/\b(?:INSERT INTO|UPDATE [a-z_]+ SET|DELETE FROM|TRUNCATE TABLE|ALTER TABLE|CREATE TABLE|DROP TABLE)\b/i',$lib));
echo "MIG PRODUCTION CHECK CONTRACT PASS\n";
$ids=['web'=>['schema'=>'web','fingerprint'=>$a],'factures'=>['schema'=>'factures','fingerprint'=>$b]];
$inventory=['web'=>['prisma_web_origin'=>['engine'=>'InnoDB','estimate'=>0]],'factures'=>['historical_invoice_legacy_coverage'=>['engine'=>'MyISAM','estimate'=>0]]];
$struct=['web'=>['prisma_web_origin'=>'PRESENT_INNODB'],'sif'=>['historical_invoice_legacy_coverage'=>'ENGINE_REVIEW']];
$state=MigrationProductionCheck::init($prep,$ids,$inventory,$struct,'test-20261231',$a,$map);
pcOk(MigrationProductionCheck::resumeReason($state,$ids,$inventory,$struct)===null);
$old=$state;$old['version']=MigrationProductionCheck::PREVIOUS_VERSION;
pcOk(MigrationProductionCheck::resumeReason($old,$ids,$inventory,$struct)==='CENSUS_VERSION_CHANGED');
$changed=$inventory;$changed['factures']['historical_invoice_legacy_coverage']['engine']='InnoDB';
pcOk(MigrationProductionCheck::resumeReason($state,$ids,$changed,$struct)==='PROD_SCHEMA_CHANGED');
$est=$inventory;$est['web']['prisma_web_origin']['estimate']=100;
pcOk(MigrationProductionCheck::resumeReason($state,$ids,$est,$struct)===null);
$bad=$ids;$bad['web']['fingerprint']=$b;
pcReject(fn()=>MigrationProductionCheck::resumeReason($state,$bad,$changed,$struct),'PROD_IDENTITY_CHANGED');
pcOk(MigrationProductionCheck::controlEngines($inventory)['factures']['historical_invoice_legacy_coverage']==='MyISAM');
pcOk(MigrationProductionCheck::inventoryDelta(MigrationProductionCheck::inventoryShape($inventory),MigrationProductionCheck::inventoryShape($changed))===[['schema'=>'factures','table'=>'historical_invoice_legacy_coverage','before'=>'MyISAM','after'=>'InnoDB']]);
$dir=sys_get_temp_dir().'/prod-census-restart-'.bin2hex(random_bytes(6));mkdir($dir,0700);chmod($dir,0700);
$runDir=$dir.'/'.$state['run'];MigrationPreparation::privateDir($runDir);
MigrationLiveAnalysis::atomic($runDir.'/state.json',$state);
$archive=MigrationProductionCheck::archive($runDir,$dir,$state,'PROD_SCHEMA_CHANGED');
pcOk(is_file($dir.'/'.$archive.'/state.json')&&is_file($dir.'/'.$archive.'/archive-reason.json')&&is_dir($runDir)&&!is_file($runDir.'/state.json'));
foreach(glob($dir.'/'.$archive.'/*') as $f)unlink($f);rmdir($dir.'/'.$archive);rmdir($runDir);rmdir($dir);
echo "PROD census generation contract PASS\n";
$s['fiscal']=['INVOICE_AND_BRIDGE_REVIEW'=>2];$s['structures']=['sif'=>['historical_invoice_legacy_coverage'=>'ENGINE_REVIEW']];
$r=MigrationProductionCheck::report($s,$c,[]);
pcOk($r['partial_scenarios_minutes']===[]&&count($r['write_structure_blockers'])===1);
echo "PROD nontransactional observation guard PASS\n";
