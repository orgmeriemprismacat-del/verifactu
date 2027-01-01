<?php
declare(strict_types=1);
// Only the two immutably reviewed IDs are quarantined. No original plan,
// preview cursor, engine, SIF state or configuration is changed.
if(PHP_SAPI!=='cli')exit(1);
define('PRISMA_WEB_PROD_PHASE2_EXECUTION_LIBRARY',true);
require_once __DIR__.'/web-prod-phase2-execute-cron.php';

final class WebProdPhase2Recovery
{
    const PREFIX='28373d5b3cd553b19a5ad548157d99a3bc94074ca720b6a957d25af38c6bd957';
    const DIAGNOSTIC='f544376280161639d08c984482b83da3fd51a0ee2c9b7fd457aaf8219659801f';
    const HOLD=['125548','125549'];
    const CANDIDATES=118135;
    const PREFIX_COUNTS=['DOCUMENT_FIELDS_CANDIDATE'=>117810,'DOCUMENT_NOT_INFERABLE'=>676,'DEV_IDENTITY_REVIEW'=>14,'DEV_MISSING'=>0];
    static function ck(bool $b,string $code):void{WebProdPhase2Execution::ck($b,$code);}
    static function scope():string{return MigrationInitialSource::hash(['plan'=>WebProdPhase2Execution::PLAN,'preserved_state'=>self::PREFIX,'diagnostic'=>self::DIAGNOSTIC,'quarantined'=>self::HOLD,'candidates'=>self::CANDIDATES]);}
    static function proof(array $s,array $d):void{
        self::ck(($s['index']??null)===237&&($s['after']??null)===['125094']&&($s['rows']??null)===118500
            &&($s['counts']??null)===self::PREFIX_COUNTS&&($s['candidates']??null)===117810
            &&($s['confirmed']??null)===0&&($s['written']??null)===0&&($s['present']??null)===0
            &&MigrationInitialSource::hex($s['binding']??null),'WEB2R_PREFIX');
        self::ck(($d['status']??null)==='FINISHED'&&($d['go']??null)==='NO_GO'&&($d['authorization']??null)==='NONE'
            &&($d['run']??null)===WebProdPhase2Execution::RUN&&($d['plan_sha256']??null)===WebProdPhase2Execution::PLAN
            &&($d['preserved_preview_state_sha256']??null)===self::PREFIX&&($d['verified_pages']??null)===237
            &&($d['verified_rows']??null)===118500&&($d['source_page_matches']??null)===true&&($d['rows_examined']??null)===486
            &&($d['last_batch']??null)==='doc-000237.json'&&($d['outcome_counts']??null)===['CANDIDATE_BEFORE_MATCH'=>325,'EXCLUDED_MATCH'=>159,'CANDIDATE_HOLD'=>2]
            &&($d['issue_counts']??null)===['TARGET_SEALED_HASH_DRIFT'=>2]&&count($d['issues']??[])===2,'WEB2R_DIAGNOSTIC');
        foreach($d['issues'] as $i=>$r){
            self::ck(($r['key']??null)===[self::HOLD[$i]]&&($r['plan_status']??null)==='DOCUMENT_FIELDS_CANDIDATE'
                &&($r['outcome']??null)==='CANDIDATE_HOLD'&&($r['issues']??null)===['TARGET_SEALED_HASH_DRIFT']
                &&($r['source_plan_matches']??null)===true&&($r['owner_plan_matches']??null)===true
                &&($r['target_plan_matches']??null)===false&&($r['owner_target_matches']??null)===false
                &&($r['document_state']??null)==='BEFORE'
                &&($r['different_original_columns']??null)===($i===0?['IDPAG','antibug']:['INSC CURS','antibug']),'WEB2R_HOLD_PROOF');
        }
    }
    static function decision(array $item,array $src,array $target,string $owner,array $spec,bool $last):string{
        if(in_array($item['key'][0],self::HOLD,true)){
            // Quarantine is not an adoption: never update even if the modern
            // values now agree. Original source and existing owner still must match.
            $h=MigrationInitialSource::digest($src,$spec['cols']);
            self::ck($last&&$item['status']==='DOCUMENT_FIELDS_CANDIDATE'&&$item['key']===MigrationInitialSource::key($src,$spec['pk'])
                &&$item['key']===MigrationInitialSource::key($target,$spec['pk'])&&$h===$item['source_hash']&&$h===$owner,'WEB2R_HOLD_IDENTITY');
            return 'HOLD';
        }
        return WebProdPhase2Execution::decide($item,$src,$target,$owner,$spec);
    }
    static function lastPage(PDO $src,PDO $web,array $spec,array $b,array $p,bool $write):array{
        self::ck($src->inTransaction()&&$web->inTransaction()&&$p['after']===['125094']&&$p['n']===486,'WEB2R_LAST_PAGE');
        [$where,$args]=MigrationLiveAnalysis::after($spec['pk'],$p['after']);$cols=MigrationInitialReconciliation::columns($spec['cols']);
        $sr=WebProdPhase2Execution::query($src,'SELECT '.$cols.' FROM inscripcions'.$where.' ORDER BY ID LIMIT 500',$args);
        self::ck(count($sr)===$p['n']&&MigrationInitialSource::page($sr,$spec)===$p['digest']&&MigrationInitialSource::key(end($sr),$spec['pk'])===$p['end'],'WEB2_SOURCE_DRIFT');
        $keys=array_map(fn($r)=>$r['key'],$b['rows']);[$w,$a]=MigrationInitialReconciliation::filter(['ID'],$keys);
        $select='SELECT '.$cols.','.MigrationInitialReconciliation::columns(WebProdPhase2Execution::EXTRA).' FROM inscripcions WHERE '.$w.' ORDER BY ID';
        $tr=WebProdPhase2Execution::query($web,$select.($write?' FOR UPDATE':''),$a);
        $claimKeys=array_map(fn($k)=>[MigrationInitialSource::hash($k)],$keys);[$f,$ca]=MigrationInitialReconciliation::filter(['key_hash'],$claimKeys);
        $claims=WebProdPhase2Execution::query($web,'SELECT key_hash,row_hash FROM prisma_web_origin WHERE table_name=? AND '.$f.' ORDER BY key_hash'.($write?' FOR UPDATE':''),['inscripcions',...$ca]);
        $owners=array_column($claims,'row_hash','key_hash');self::ck(count($tr)===count($sr)&&count($owners)===count($sr)&&count($claims)===count($sr),'WEB2_TARGET_COUNT');
        $updates=[];$out=['counts'=>array_fill_keys(array_keys(WebProdPhase2Execution::COUNTS),0),'candidates'=>0,'confirmed'=>0,'written'=>0,'present'=>0,'quarantined'=>[]];
        foreach($b['rows'] as $i=>$item){
            self::ck(MigrationInitialSource::key($tr[$i],$spec['pk'])===$item['key'],'WEB2_TARGET_KEY');
            $owner=$owners[MigrationInitialSource::hash($item['key'])]??'';
            $d=self::decision($item,$sr[$i],$tr[$i],$owner,$spec,true);$out['counts'][$item['status']]++;
            if($d==='HOLD'){$out['quarantined'][]=$item['key'][0];continue;}
            if($d==='EXCLUDED')continue;
            $out['candidates']++;
            if($d==='PRESENT'){$out['present']++;$out['confirmed']++;continue;}
            if(!$write)continue;
            $updates[$item['after']['TIPUS_DOCUMENT']][]=$item['key'][0];$out['written']++;$out['confirmed']++;
        }
        self::ck($out['quarantined']===self::HOLD&&$out['candidates']===325,'WEB2R_LAST_SCOPE');
        if($write){
            foreach($updates as $type=>$ids){
                self::ck(!array_intersect($ids,self::HOLD),'WEB2R_HOLD_WRITE');
                $sql='UPDATE inscripcions SET TIPUS_DOCUMENT=?,PAIS_EMISSOR_DOCUMENT=?,antibug=antibug WHERE ID IN ('.implode(',',array_fill(0,count($ids),'?')).')';
                $q=$web->prepare($sql);$q->execute([$type,'ES',...$ids]);$n=$q->rowCount();$q->closeCursor();
                self::ck(migrationLastWriteWarning($web)===false&&$n===count($ids),'WEB2_WRITE_WARNING_OR_COUNT');
            }
            $readback=WebProdPhase2Execution::query($web,$select.' FOR UPDATE',$a);self::ck(count($readback)===count($tr),'WEB2_READBACK');
            foreach($readback as $i=>$r){
                $expect=$tr[$i];$item=$b['rows'][$i];
                if($item['status']==='DOCUMENT_FIELDS_CANDIDATE'&&!in_array($item['key'][0],self::HOLD,true))$expect=array_replace($expect,$item['after']);
                self::ck($r===$expect,'WEB2_READBACK_DRIFT');
            }
        }
        return $out;
    }
    static function finished(array $s):bool{return ($s['index']??null)===238&&($s['rows']??null)===118986&&($s['counts']??null)===WebProdPhase2Execution::COUNTS&&($s['candidates']??null)===self::CANDIDATES&&($s['quarantined']??null)===self::HOLD;}
    static function permit(array $a,string $previewHash):void{
        self::ck(($a['recovery_scope_sha256']??null)===self::scope()&&($a['plan_sha256']??null)===WebProdPhase2Execution::PLAN
            &&($a['preview_sha256']??null)===$previewHash&&($a['confirmation']??null)==='APLICAR WEB DOC_FIELDS RECOVERY '.$previewHash
            &&($a['writers_stopped']??null)===true&&($a['sif_quiesced']??null)===true
            &&MigrationInitialSource::hex($a['backup_receipt_sha256']??null)&&is_int($a['expires_at']??null)&&$a['expires_at']>time()
            &&$a['expires_at']<=time()+86400,'WEB2R_PERMIT');
    }
}

if(defined('PRISMA_WEB2_RECOVERY_LIBRARY')&&PRISMA_WEB2_RECOVERY_LIBRARY===true)return;
if(isset($argc)&&$argc!==1)exit(1);
ini_set('display_errors','0');umask(0077);
$stage='RUNTIME';$work=null;$lock=null;$active=false;$locked=false;$src=null;$web=null;$s=null;
try{
    $pay=dirname(__DIR__,3);require_once $pay.'/config/load-runtime-secrets.php';
    WebProdPhase2Recovery::ck(getenv('SIF_ENV')==='production','WEB2_PROD_ONLY');
    $input=dirname(__DIR__,2).'/migration-data/web-prod-phase2/'.WebProdPhase2Execution::RUN;$old=$input.'/execution';
    foreach([$input,$old] as $path)WebProdPhase2Recovery::ck(is_dir($path)&&realpath($path)===$path&&(fileperms($path)&0077)===0,'PATH');
    $stage='LOCK';WebProdPhase2Recovery::ck(is_file($old.'/lock')&&!is_link($old.'/lock'),'PATH');
    $lock=fopen($old.'/lock','r+');WebProdPhase2Recovery::ck(is_resource($lock),'PATH');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "WEB2R_BUSY\n";exit;}
    $work=$old.'/recovery';MigrationPreparation::privateDir($work);$active=true;
    $stage='PROOF';
    $prefix=MigrationPreparation::read($old.'/preview-state.json',65536,WebProdPhase2Recovery::PREFIX);
    $diag=MigrationPreparation::read($old.'/last-page-diagnostic.json',1048576,WebProdPhase2Recovery::DIAGNOSTIC);
    WebProdPhase2Recovery::proof($prefix,$diag);
    $p=MigrationPreparation::read($input.'/plan.json',16777216,WebProdPhase2Execution::PLAN);$refs=WebProdPhase2Execution::plan($p);
    WebProdPhase2Recovery::ck($refs[237]['sha256']===$diag['last_batch_sha256'],'WEB2R_BATCH_PROOF');
    foreach($refs as $ref){
        $path=$input.'/'.$ref['file'];WebProdPhase2Recovery::ck(is_file($path)&&!is_link($path)&&filesize($path)<16777216&&hash_equals($ref['sha256'],hash_file('sha256',$path)),'WEB2_BATCH_FILE');
    }
    $stage='CONFIG';$cfg=__DIR__.'/web-prod-phase2-execute.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;
    WebProdPhase2Recovery::ck(is_array($c)&&($c['mode']??null)==='preview'&&is_int($c['budget_seconds']??null)&&$c['budget_seconds']>=1&&$c['budget_seconds']<=12,'WEB2R_CONFIG');
    // Default is always preview. Only a separate future private explicit mode
    // plus new permit can enable writes; the original config remains preview.
    $mode='preview';$rc=__DIR__.'/web-prod-phase2-recovery.local.php';
    if(file_exists($rc)||is_link($rc)){MigrationLiveAnalysis::sourceConfigPrivate($rc);$r=require $rc;WebProdPhase2Recovery::ck(is_array($r)&&in_array($r['mode']??null,['preview','apply'],true),'WEB2R_MODE');$mode=$r['mode'];}
    $write=$mode==='apply';
    if($write){
        require_once $pay.'/src/autoload.php';
        WebProdPhase2Recovery::ck(!Prisma\Sif\Service\FiscalRuntimeFlags::aeatEnabled()&&!Prisma\Sif\Service\FiscalRuntimeFlags::qrEnabled()&&getenv('SIF_AEAT_PRODUCTION_ENABLED')!=='1','WEB2_TRANSITIONAL_ONLY');
    }
    // Never coexist with a prior authorized execution of the original plan.
    foreach(['permit.json','apply-state.json','preview.json'] as $name)WebProdPhase2Recovery::ck(!file_exists($old.'/'.$name)&&!is_link($old.'/'.$name),'WEB2R_ORIGINAL_RUN_ALREADY_ARMED');
    $pc=dirname(__DIR__).'/produccio/config.php';MigrationLiveAnalysis::sourceConfigPrivate($pc);$prod=require $pc;
    WebProdPhase2Recovery::ck(is_array($prod)&&is_array($prod['connections']['gestio']??null)&&is_array($prod['connections']['web']??null)
        &&is_array($prod['pins']['gestio']??null)&&is_array($prod['pins']['web']??null),'WEB2_PRODUCTION_CONFIG');
    $schema=$prod['pins']['web']['schema']??'web';WebProdPhase2Recovery::ck(in_array($schema,['web','web_prisma'],true),'WEB2_SCOPE');
    $stage='CONNECTIONS';
    $src=MigrationAnalysisDb::connect(WebProdPhase2Execution::bundle($prod['connections']['gestio']),'gestio',(string)($c['source_ca']??''));
    MigrationAnalysisDb::prepareSource($src,'direct-existing-account');$srcIdentity=WebProdPhase2Execution::pin($src,$prod['pins']['gestio'],'gestio');
    $web=MigrationAnalysisDb::connect(WebProdPhase2Execution::bundle($prod['connections']['web']),$schema,(string)($c['web_ca']??''),true);
    $webIdentity=WebProdPhase2Execution::pin($web,$prod['pins']['web'],'web');WebProdPhase2Execution::targetPlanPin($webIdentity,$p,$c['observed_read_identity']??null);
    MigrationInitialSource::prepareSession($web);if(!$write)MigrationAnalysisDb::prepareRead($web,$schema,true);
    $map=array_map(fn($m)=>['pk'=>$m['pk'],'cols'=>$m['cols']],MigrationProductionCheck::map(MigrationLiveAnalysis::map()));$spec=$map['inscripcions'];
    WebProdPhase2Recovery::ck($spec['pk']===['ID']&&in_array('antibug',$spec['cols'],true),'WEB2_MAP');
    $stage='SCHEMA';MigrationAnalysisDb::schema($src,'inscripcions',$spec);schema($web,'inscripcions',$spec);schema($web,'prisma_web_origin');
    $columns=array_column(WebProdPhase2Execution::query($web,'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',['inscripcions']),'COLUMN_NAME');
    WebProdPhase2Recovery::ck(!array_diff([...$spec['cols'],...WebProdPhase2Execution::EXTRA],$columns)&&!array_diff($columns,[...$spec['cols'],...WebProdPhase2Execution::EXTRA]),'WEB2_SCHEMA');
    $oldBinding=MigrationInitialSource::hash([WebProdPhase2Execution::PLAN,hash_file('sha256',__DIR__.'/web-prod-phase2-execute-cron.php'),$srcIdentity,$webIdentity,$spec]);
    WebProdPhase2Recovery::ck(hash_equals($prefix['binding'],$oldBinding),'WEB2R_ORIGINAL_BINDING');
    $binding=MigrationInitialSource::hash([WebProdPhase2Recovery::scope(),hash_file('sha256',__FILE__),$oldBinding]);
    $receipt=$work.'/preview.json';$previewHash=null;
    if($write){
        $stage='PERMIT';$ap=$work.'/permit.json';MigrationLiveAnalysis::sourceConfigPrivate($ap);
        $permit=MigrationPreparation::read($ap,65536);$pr=MigrationPreparation::read($receipt,65536);$previewHash=hash_file('sha256',$receipt);
        WebProdPhase2Recovery::ck(($pr['binding']??null)===$binding&&($pr['status']??null)==='FINISHED'&&($pr['recovery_scope_sha256']??null)===WebProdPhase2Recovery::scope()
            &&WebProdPhase2Recovery::finished($pr['state']??[])&&($pr['state']['written']??null)===0&&($pr['state']['confirmed']??null)===($pr['state']['present']??null)&&($pr['authorization']??null)==='NONE','WEB2R_PREVIEW_REQUIRED');
        WebProdPhase2Recovery::permit($permit,$previewHash);MigrationPreparation::read($work.'/backup-receipt.json',1048576,$permit['backup_receipt_sha256']);
        $locked=(int)WebProdPhase2Execution::one($web,'SELECT GET_LOCK(?,0) AS l',['prisma.migration.prod.web'])['l']===1;
        WebProdPhase2Recovery::ck($locked,'WEB2_WEB_BUSY');$binding=MigrationInitialSource::hash([$binding,$previewHash]);
    }
    $statePath=$work.'/'.$mode.'-state.json';
    if(is_file($statePath))$s=MigrationPreparation::read($statePath,65536);
    elseif($write)$s=WebProdPhase2Execution::fresh($binding)+['quarantined'=>[]];
    else $s=array_replace($prefix,['binding'=>$binding,'quarantined'=>[]]);
    WebProdPhase2Recovery::ck(($s['binding']??null)===$binding&&is_int($s['index']??null)&&$s['index']>=($write?0:237)&&$s['index']<=238
        &&($s['rows']??null)===min(118986,$s['index']*500)&&is_array($s['counts']??null)&&array_keys($s['counts'])===array_keys(WebProdPhase2Execution::COUNTS)
        &&array_sum($s['counts'])===$s['rows']&&($s['quarantined']??null)===($s['index']===238?WebProdPhase2Recovery::HOLD:[]),'WEB2R_STATE');
    $stage='CENSUS';
    WebProdPhase2Recovery::ck((int)WebProdPhase2Execution::one($src,'SELECT COUNT(*) AS n FROM inscripcions')['n']===118986
        &&(int)WebProdPhase2Execution::one($web,'SELECT COUNT(*) AS n FROM inscripcions')['n']===118986
        &&(int)WebProdPhase2Execution::one($web,'SELECT COUNT(*) AS n FROM prisma_web_origin WHERE table_name=?',['inscripcions'])['n']===118986,'WEB2_CENSUS_DRIFT');
    $stage='PAGES';$start=microtime(true);
    while($s['index']<238&&microtime(true)-$start<$c['budget_seconds']){
        if($write)WebProdPhase2Recovery::permit($permit,$previewHash);
        $ref=$refs[$s['index']];$b=MigrationPreparation::read($input.'/'.$ref['file'],16777216,$ref['sha256']);$page=WebProdPhase2Execution::validatePage($b,$ref,$s['after']);
        if($s['index']!==237)foreach($b['rows'] as $item)WebProdPhase2Recovery::ck(!in_array($item['key'][0],WebProdPhase2Recovery::HOLD,true),'WEB2R_HOLD_WRONG_PAGE');
        WebProdPhase2Recovery::ck($web->exec($write?'START TRANSACTION READ WRITE':'START TRANSACTION READ ONLY')!==false&&$web->inTransaction(),'WEB2_TRANSACTION');
        try{
            $result=$s['index']===237?WebProdPhase2Recovery::lastPage($src,$web,$spec,$b,$page,$write):WebProdPhase2Execution::page($src,$web,$spec,$b,$page,$write);
            WebProdPhase2Recovery::ck($web->commit(),'WEB2_COMMIT');
        }catch(Throwable $e){if($web->inTransaction())$web->rollBack();throw $e;}
        foreach($result['counts'] as $k=>$n)$s['counts'][$k]+=$n;
        foreach(['candidates','confirmed','written','present'] as $k)$s[$k]+=$result[$k];
        if(isset($result['quarantined']))$s['quarantined']=$result['quarantined'];
        $s['index']++;$s['rows']+=$ref['rows'];$s['after']=$page['end'];MigrationLiveAnalysis::atomic($statePath,$s);
    }
    $finished=$s['index']===238;
    if($finished){
        $stage='FINAL_COUNTS';WebProdPhase2Recovery::ck(WebProdPhase2Recovery::finished($s)&&(!$write||$s['confirmed']===WebProdPhase2Recovery::CANDIDATES),'WEB2R_TOTALS');
        if(!$write){
            if(!is_file($receipt))MigrationLiveAnalysis::atomic($receipt,['status'=>'FINISHED','plan_sha256'=>WebProdPhase2Execution::PLAN,'recovery_scope_sha256'=>WebProdPhase2Recovery::scope(),
                'binding'=>$binding,'state'=>$s,'completed_at'=>gmdate('c'),'authorization'=>'NONE']);
            $rr=MigrationPreparation::read($receipt,65536);WebProdPhase2Recovery::ck(($rr['binding']??null)===$binding&&($rr['state']??null)===$s,'WEB2R_RECEIPT_DRIFT');
        }
    }
    WebProdPhase2Recovery::ck(hash_equals(WebProdPhase2Recovery::PREFIX,hash_file('sha256',$old.'/preview-state.json'))
        &&hash_equals(WebProdPhase2Recovery::DIAGNOSTIC,hash_file('sha256',$old.'/last-page-diagnostic.json')),'WEB2R_ORIGINAL_PROOF_CHANGED');
    $report=['status'=>$finished?'FINISHED':'IN_PROGRESS','mode'=>$mode,'stage'=>$stage,'run'=>WebProdPhase2Execution::RUN,'plan_sha256'=>WebProdPhase2Execution::PLAN,
        'recovery_scope_sha256'=>WebProdPhase2Recovery::scope(),'preserved_preview_state_sha256'=>WebProdPhase2Recovery::PREFIX,'pages'=>$s['index'],'rows'=>$s['rows'],
        'counts'=>$s['counts'],'candidates'=>$s['candidates'],'confirmed'=>$s['confirmed'],'written'=>$s['written'],'present'=>$s['present'],'quarantined'=>$s['quarantined'],
        'preview_sha256'=>is_file($receipt)?hash_file('sha256',$receipt):null,'authorization'=>$write?'PRIVATE_PERMIT':'NONE','updated_at'=>gmdate('c')];
    MigrationLiveAnalysis::atomic($work.'/report.json',$report);echo 'WEB2R_'.$report['status']."\n";
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():MigrationAnalysisDb::error($e);
    foreach([$src,$web] as $db)if($db instanceof PDO)try{if($db->inTransaction())$db->rollBack();}catch(Throwable){}
    if($active&&$work!==null)try{MigrationLiveAnalysis::atomic($work.'/report.json',['status'=>'ERROR','stage'=>$stage,'code'=>$code,'pages'=>$s['index']??0,'updated_at'=>gmdate('c')]);}catch(Throwable){}
    error_log('MIGRATION_WEB2R stage='.$stage.' code='.$code);echo "WEB2R_ERROR ".$stage.' '.$code."\n";exit(1);
}finally{
    if($locked&&$web instanceof PDO)try{WebProdPhase2Execution::one($web,'SELECT RELEASE_LOCK(?) AS l',['prisma.migration.prod.web']);}catch(Throwable){}
    if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}
}
