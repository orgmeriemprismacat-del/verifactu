<?php
declare(strict_types=1);
// Fixed read-only companion for the sealed WEB phase 2 plan.
// Neither the canonical online executor nor direct apply is invoked.
if(PHP_SAPI!=='cli'||$argc!==1||realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__))exit(1);
$onlineLibrary=__DIR__.'/web-prod-phase2-online-cron.php';
$evidenceLibrary=__DIR__.'/web-prod-phase2-online-apply-cron.php';
foreach([$onlineLibrary=>'3e522e015b8c41afd4e4ca318d9e63dcfebb6f1e41039b9726a4db7a9f44478a',$evidenceLibrary=>'9f7060ba6aafb97ee62025ea86381df08e5e856a12f27091dbf9167a68cd5855'] as $path=>$approved){
    if(!is_file($path)||is_link($path)||!hash_equals($approved,hash_file('sha256',$path))){
        error_log('MIGRATION_WEB2O_CHECK library hash mismatch');
        echo "WEB2O_ERROR ENTRY CHECK_LIBRARY_HASH\n";exit(1);
    }
}
define('PRISMA_WEB2_ONLINE_LIBRARY',true);
define('PRISMA_WEB2O_DIRECT_EVIDENCE_LIBRARY',true);
require_once $onlineLibrary;
require_once $evidenceLibrary;
ini_set('display_errors','0');umask(0077);
$stage='RUNTIME';$work=null;$lock=null;$src=null;$web=null;$s=null;$active=false;$evidence=[];
try{
    $pay=dirname(__DIR__,3);require_once $pay.'/config/load-runtime-secrets.php';
    WebProdPhase2Online::ck(getenv('SIF_ENV')==='production','WEB2_PROD_ONLY');
    $input=dirname(__DIR__,2).'/migration-data/web-prod-phase2/'.WebProdPhase2Execution::RUN;$old=$input.'/execution';$recovery=$old.'/recovery';
    foreach([$input,$old,$recovery] as $path)WebProdPhase2Online::ck(is_dir($path)&&realpath($path)===$path&&(fileperms($path)&0077)===0,'PATH');
    $stage='LOCK';WebProdPhase2Online::ck(is_file($old.'/lock')&&!is_link($old.'/lock'),'PATH');
    $lock=fopen($old.'/lock','r+');WebProdPhase2Online::ck(is_resource($lock),'PATH');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "WEB2O_BUSY\n";exit;}
    $work=$old.'/online';MigrationPreparation::privateDir($work);$active=true;
    $stage='PROOF_PREFIX';
    $prefix=WebProdPhase2DirectEvidence::read($old.'/preview-state.json',65536,WebProdPhase2Recovery::PREFIX,'PREFIX',$evidence);
    $stage='PROOF_DIAGNOSTIC';
    $diag=WebProdPhase2DirectEvidence::read($old.'/last-page-diagnostic.json',1048576,WebProdPhase2Recovery::DIAGNOSTIC,'DIAGNOSTIC',$evidence,['updated_at','2027-01-01T01:19:01+00:00'],true);
    WebProdPhase2Recovery::proof($prefix,$diag);
    $stage='PROOF_PREVIEW';
    $pr=WebProdPhase2DirectEvidence::read($recovery.'/preview.json',65536,WebProdPhase2Online::PREVIEW,'PREVIEW',$evidence,['completed_at','2027-01-01T03:01:01+00:00']);
    $stage='PROOF_PLAN';
    $p=WebProdPhase2DirectEvidence::read($input.'/plan.json',16777216,WebProdPhase2Execution::PLAN,'PLAN',$evidence);$refs=WebProdPhase2Execution::plan($p);
    $stage='PROOF';
    WebProdPhase2Online::ck($refs[237]['sha256']===$diag['last_batch_sha256'],'WEB2O_LAST_PROOF');
    // No original or recovery apply can coexist with this independent online run.
    foreach([$old.'/permit.json',$old.'/apply-state.json',$old.'/preview.json',$recovery.'/permit.json',$recovery.'/apply-state.json'] as $f)
        WebProdPhase2Online::ck(!file_exists($f)&&!is_link($f),'WEB2O_OTHER_APPLY_ARMED');
    $stage='CONFIG';$cfg=__DIR__.'/web-prod-phase2-execute.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;
    WebProdPhase2Online::ck(is_array($c)&&($c['mode']??null)==='preview'&&is_int($c['budget_seconds']??null)&&$c['budget_seconds']>=1&&$c['budget_seconds']<=12,'WEB2O_ORIGINAL_CONFIG');
    $rc=__DIR__.'/web-prod-phase2-recovery.local.php';
    if(file_exists($rc)||is_link($rc)){MigrationLiveAnalysis::sourceConfigPrivate($rc);$r=require $rc;WebProdPhase2Online::ck(is_array($r)&&($r['mode']??null)==='preview','WEB2O_OTHER_APPLY_ARMED');}
    // This entrypoint cannot select apply, even when invoked outside the master.
    $oc=__DIR__.'/web-prod-phase2-online.local.php';
    if(file_exists($oc)||is_link($oc)){MigrationLiveAnalysis::sourceConfigPrivate($oc);$o=require $oc;WebProdPhase2Online::ck(is_array($o)&&($o['mode']??null)==='check','WEB2O_MODE_CHECK_ONLY');}
    $pc=dirname(__DIR__).'/produccio/config.php';MigrationLiveAnalysis::sourceConfigPrivate($pc);$prod=require $pc;
    WebProdPhase2Online::ck(is_array($prod)&&is_array($prod['connections']['gestio']??null)&&is_array($prod['connections']['web']??null)
        &&is_array($prod['pins']['gestio']??null)&&is_array($prod['pins']['web']??null),'WEB2_PRODUCTION_CONFIG');
    $schema=$prod['pins']['web']['schema']??'web';WebProdPhase2Online::ck(in_array($schema,['web','web_prisma'],true),'WEB2_SCOPE');
    $stage='CONNECTIONS';
    $src=MigrationAnalysisDb::connect(WebProdPhase2Execution::bundle($prod['connections']['gestio']),'gestio',(string)($c['source_ca']??''));
    MigrationAnalysisDb::prepareSource($src,'direct-existing-account');$srcIdentity=WebProdPhase2Execution::pin($src,$prod['pins']['gestio'],'gestio');
    $web=MigrationAnalysisDb::connect(WebProdPhase2Execution::bundle($prod['connections']['web']),$schema,(string)($c['web_ca']??''),true);
    $webIdentity=WebProdPhase2Execution::pin($web,$prod['pins']['web'],'web');WebProdPhase2Execution::targetPlanPin($webIdentity,$p,$c['observed_read_identity']??null);
    MigrationInitialSource::prepareSession($web);MigrationAnalysisDb::prepareRead($web,$schema,true);
    $map=array_map(fn($m)=>['pk'=>$m['pk'],'cols'=>$m['cols']],MigrationProductionCheck::map(MigrationLiveAnalysis::map()));$spec=$map['inscripcions'];
    WebProdPhase2Online::ck($spec['pk']===['ID']&&in_array('antibug',$spec['cols'],true)&&in_array('DNI',$spec['cols'],true),'WEB2_MAP');
    $stage='SCHEMA';MigrationAnalysisDb::schema($src,'inscripcions',$spec);schema($web,'inscripcions',$spec);
    schema($web,'prisma_web_origin',['pk'=>['table_name','key_hash'],'cols'=>['table_name','key_hash','row_hash','batch_hash']]);
    $columns=array_column(WebProdPhase2Execution::query($web,'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',['inscripcions']),'COLUMN_NAME');
    WebProdPhase2Online::ck(!array_diff([...$spec['cols'],...WebProdPhase2Execution::EXTRA],$columns)&&!array_diff($columns,[...$spec['cols'],...WebProdPhase2Execution::EXTRA]),'WEB2_SCHEMA');
    WebProdPhase2Online::ck(!WebProdPhase2Execution::query($web,'SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME=? AND REFERENCED_COLUMN_NAME IN (?,?)',['inscripcions',...WebProdPhase2Execution::DOC]),'WEB2O_REFERENCED_DOCUMENT_FIELDS');
    $oldBinding=MigrationInitialSource::hash([WebProdPhase2Execution::PLAN,hash_file('sha256',__DIR__.'/web-prod-phase2-execute-cron.php'),$srcIdentity,$webIdentity,$spec]);
    WebProdPhase2Online::ck(hash_equals($prefix['binding'],$oldBinding),'WEB2O_ORIGINAL_BINDING');
    $recoveryBinding=MigrationInitialSource::hash([WebProdPhase2Recovery::scope(),hash_file('sha256',__DIR__.'/web-prod-phase2-recovery-cron.php'),$oldBinding]);
    WebProdPhase2Online::preview($pr,$recoveryBinding);
    $binding=MigrationInitialSource::hash([WebProdPhase2Online::scope(),hash_file('sha256',$onlineLibrary),$recoveryBinding]);
    $stage='BACKUP';$bp=$work.'/backup-receipt.json';$backupHash=null;
    if(file_exists($bp)||is_link($bp)){
        MigrationLiveAnalysis::sourceConfigPrivate($bp);$backupHash=hash_file('sha256',$bp);$backup=MigrationPreparation::read($bp,65536,$backupHash);
        WebProdPhase2Online::backup($backup,$schema,time());
    }
    $statePath=$work.'/state.json';WebProdPhase2Online::ck(!is_link($statePath),'PATH');$s=is_file($statePath)?MigrationPreparation::read($statePath,65536):WebProdPhase2Online::initial($binding);
    WebProdPhase2Online::state($s,$binding);
    $status=$s['slice']===WebProdPhase2Online::SLICES?'ALREADY_FINISHED_NO_WRITES':($backupHash===null?'BACKUP_REQUIRED':'READY_NO_WRITES');$holdsHash=null;
    $stage='BATCH_FILES';
    $checked=0;
    foreach($refs as $ref){
        $path=$input.'/'.$ref['file'];
        WebProdPhase2Online::ck(is_file($path)&&!is_link($path)&&filesize($path)<16777216&&hash_equals($ref['sha256'],hash_file('sha256',$path)),'WEB2_BATCH_FILE');
        $checked++;
    }
    $stage='REPORT';
    // Match all four observed file hashes again; no normalized bytes written.
    $paths=['PREFIX'=>$old.'/preview-state.json','DIAGNOSTIC'=>$old.'/last-page-diagnostic.json','PREVIEW'=>$recovery.'/preview.json','PLAN'=>$input.'/plan.json'];
    $exact=true;
    foreach($paths as $name=>$path){
        WebProdPhase2Online::ck(is_file($path)&&!is_link($path)&&hash_equals($evidence[$name]['actual_sha256'],hash_file('sha256',$path)),'WEB2O_PROOF_'.$name.'_CHANGED');
        $exact=$exact&&$evidence[$name]['match']==='EXACT';
    }
    $report=['status'=>$status,'mode'=>'check','stage'=>$stage,'run'=>WebProdPhase2Execution::RUN,'environment'=>'production','online_scope_sha256'=>WebProdPhase2Online::scope(),
        'plan_sha256'=>WebProdPhase2Execution::PLAN,'preview_sha256'=>WebProdPhase2Online::PREVIEW,'backup_receipt_sha256'=>$backupHash,'database'=>$schema,
        'total_slices'=>WebProdPhase2Online::SLICES,'total_rows'=>WebProdPhase2Execution::N,'state'=>$s,'confirmed'=>$s['written']+$s['present'],
        'original_quarantine'=>WebProdPhase2Recovery::HOLD,'holds_sha256'=>null,'coverage'=>'PREFLIGHT_ONLY_NO_GLOBAL_LIVE_CENSUS',
        'authorization'=>'NONE','database_writes'=>0,'flags_changed'=>0,'proof_evidence'=>$evidence,
        'proof_compatibility'=>$exact?'EXACT':'DIRECT_ONLY','checked_batches'=>$checked,'total_batches'=>count($refs),'go'=>'NO_GO','updated_at'=>gmdate('c')];
    // The legacy permitted executor still requires exact physical byte hashes.
    // Never issue a permit template it cannot consume.
    if($exact&&$backupHash!==null&&$status==='READY_NO_WRITES')$report['permit_template']=WebProdPhase2Online::permitTemplate($backupHash,$binding,time());
    MigrationLiveAnalysis::atomic($work.'/report.json',$report);echo 'WEB2O_'.$status."\n";
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():MigrationAnalysisDb::error($e);
    foreach([$src,$web] as $db)if($db instanceof PDO)try{if($db->inTransaction())$db->rollBack();}catch(Throwable){}
    if($active&&$work!==null)try{MigrationLiveAnalysis::atomic($work.'/report.json',['status'=>'ERROR','mode'=>'check','stage'=>$stage,'code'=>$code,
        'run'=>WebProdPhase2Execution::RUN,'environment'=>'production','proof_evidence'=>$evidence,'state'=>$s,'database_writes'=>0,'flags_changed'=>0,'go'=>'NO_GO','updated_at'=>gmdate('c')]);}catch(Throwable){}
    error_log('MIGRATION_WEB2O_CHECK stage='.$stage.' code='.$code);echo "WEB2O_ERROR ".$stage.' '.$code."\n";exit(1);
}finally{
    if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}
}
