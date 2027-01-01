<?php
declare(strict_types=1);
// Independent, read-only diagnosis of the observed last-page error.
// Never modifies the preview receipt/cursor, any SIF state or application data.
if(PHP_SAPI!=='cli')exit(1);
define('PRISMA_WEB_PROD_PHASE2_EXECUTION_LIBRARY',true);
require_once __DIR__.'/web-prod-phase2-execute-cron.php';

final class Web2LastPageDiagnostic
{
    const STATE='28373d5b3cd553b19a5ad548157d99a3bc94074ca720b6a957d25af38c6bd957';
    const INDEX=237;
    const AFTER=['125094'];
    const VERIFIED=118500;

    static function state(array $s):void{
        WebProdPhase2Execution::ck(($s['index']??null)===self::INDEX&&($s['after']??null)===self::AFTER
            &&($s['rows']??null)===self::VERIFIED&&($s['candidates']??null)===117810
            &&($s['counts']??null)===['DOCUMENT_FIELDS_CANDIDATE'=>117810,'DOCUMENT_NOT_INFERABLE'=>676,'DEV_IDENTITY_REVIEW'=>14,'DEV_MISSING'=>0]
            &&($s['written']??null)===0&&($s['confirmed']??null)===0&&($s['present']??null)===0
            &&MigrationInitialSource::hex($s['binding']??null),'WEB2_DIAG_STATE');
    }
    static function index(array $rows,array $spec):array{
        $out=[];foreach($rows as $r){
            $k=MigrationInitialSource::key($r,$spec['pk'])[0];
            WebProdPhase2Execution::ck(!isset($out[$k]),'WEB2_DIAG_DUP_ROW');$out[$k]=$r;
        }return $out;
    }
    static function classify(array $item,?array $source,?array $target,?string $owner,array $spec):array{
        $key=$item['key'];$candidate=$item['status']==='DOCUMENT_FIELDS_CANDIDATE';$issues=[];$columns=[];
        $sh=$source===null?null:MigrationInitialSource::digest($source,$spec['cols']);
        $th=$target===null?null:MigrationInitialSource::digest($target,$spec['cols']);
        if($source===null)$issues[]='SOURCE_MISSING';
        elseif($sh!==$item['source_hash'])$issues[]='SOURCE_SEALED_HASH_DRIFT';
        if($target===null)$issues[]='TARGET_MISSING';
        elseif($th!==$item['source_hash'])$issues[]='TARGET_SEALED_HASH_DRIFT';
        if($owner===null)$issues[]='OWNER_MISSING';
        elseif($owner!==$item['source_hash'])$issues[]='OWNER_SEALED_HASH_DRIFT';
        if($source!==null&&$target!==null)foreach($spec['cols'] as $col){
            if(MigrationInitialSource::digest($source,[$col])!==MigrationInitialSource::digest($target,[$col]))$columns[]=$col;
        }
        $documentState='NOT_APPLICABLE';
        if($candidate&&$target!==null){
            $cur=['TIPUS_DOCUMENT'=>$target['TIPUS_DOCUMENT'],'PAIS_EMISSOR_DOCUMENT'=>$target['PAIS_EMISSOR_DOCUMENT']];
            $documentState=$cur===($item['after']??null)?'AFTER':($cur===($item['before']??null)?'BEFORE':'OTHER');
        }
        $result=null;
        if(!$issues){
            try{$result=WebProdPhase2Execution::decide($item,$source,$target,$owner,$spec);}
            catch(DomainException $e){
                WebProdPhase2Execution::ck(in_array($e->getMessage(),['WEB2_ORIGINAL_OR_OWNER_DRIFT','WEB2_DOCUMENT_PROOF','WEB2_BEFORE','WEB2_NO_CHANGE','WEB2_TARGET_DOCUMENT_DRIFT'],true),'WEB2_DIAG_UNEXPECTED');
                $issues[]=$e->getMessage();
            }
        }
        $outcome=$issues?($candidate?'CANDIDATE_HOLD':'EXCLUDED_DRIFT'):match($result){
            'WRITE'=>'CANDIDATE_BEFORE_MATCH','PRESENT'=>'CANDIDATE_ALREADY_PRESENT','EXCLUDED'=>'EXCLUDED_MATCH',default=>throw new DomainException('WEB2_DIAG_DISPOSITION')
        };
        return ['key'=>$key,'plan_status'=>$item['status'],'outcome'=>$outcome,'issues'=>$issues,'different_original_columns'=>$columns,
            'source_plan_matches'=>$sh!==null&&$sh===$item['source_hash'],'target_plan_matches'=>$th!==null&&$th===$item['source_hash'],
            'owner_plan_matches'=>$owner!==null&&$owner===$item['source_hash'],'owner_target_matches'=>$owner!==null&&$th!==null&&$owner===$th,
            'document_state'=>$documentState];
    }
}
if(defined('PRISMA_WEB2_LAST_PAGE_DIAGNOSTIC_TEST')&&PRISMA_WEB2_LAST_PAGE_DIAGNOSTIC_TEST===true)return;
if(isset($argc)&&$argc!==1)exit(1);
ini_set('display_errors','0');umask(0077);
$stage='RUNTIME';$work=null;$lock=null;$active=false;$src=null;$web=null;
try{
    $pay=dirname(__DIR__,3);require_once $pay.'/config/load-runtime-secrets.php';
    WebProdPhase2Execution::ck(getenv('SIF_ENV')==='production','WEB2_PROD_ONLY');
    $input=dirname(__DIR__,2).'/migration-data/web-prod-phase2/'.WebProdPhase2Execution::RUN;$work=$input.'/execution';
    foreach([$input,$work] as $path)WebProdPhase2Execution::ck(is_dir($path)&&realpath($path)===$path&&(fileperms($path)&0077)===0,'PATH');
    $stage='LOCK';WebProdPhase2Execution::ck(is_file($work.'/lock')&&!is_link($work.'/lock'),'PATH');
    $lock=fopen($work.'/lock','r+');WebProdPhase2Execution::ck(is_resource($lock),'PATH');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "WEB2_DIAGNOSTIC_BUSY\n";exit;}$active=true;
    $stage='SEALED_STATE';
    $s=MigrationPreparation::read($work.'/preview-state.json',65536,Web2LastPageDiagnostic::STATE);Web2LastPageDiagnostic::state($s);
    $reportPath=$work.'/last-page-diagnostic.json';
    $p=MigrationPreparation::read($input.'/plan.json',16777216,WebProdPhase2Execution::PLAN);
    $refs=WebProdPhase2Execution::plan($p);$ref=$refs[Web2LastPageDiagnostic::INDEX];
    $b=MigrationPreparation::read($input.'/'.$ref['file'],16777216,$ref['sha256']);
    $page=WebProdPhase2Execution::validatePage($b,$ref,$s['after']);
    $stage='CONFIG';$cfg=__DIR__.'/web-prod-phase2-execute.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;
    WebProdPhase2Execution::ck(is_array($c)&&($c['mode']??null)==='preview','WEB2_DIAG_PREVIEW_ONLY');
    $pc=dirname(__DIR__).'/produccio/config.php';MigrationLiveAnalysis::sourceConfigPrivate($pc);$prod=require $pc;
    WebProdPhase2Execution::ck(is_array($prod)&&is_array($prod['connections']['gestio']??null)&&is_array($prod['connections']['web']??null)
        &&is_array($prod['pins']['gestio']??null)&&is_array($prod['pins']['web']??null),'WEB2_PRODUCTION_CONFIG');
    $schema=$prod['pins']['web']['schema']??'web';WebProdPhase2Execution::ck(in_array($schema,['web','web_prisma'],true),'WEB2_SCOPE');
    $stage='CONNECT_READ_ONLY';
    $src=MigrationAnalysisDb::connect(WebProdPhase2Execution::bundle($prod['connections']['gestio']),'gestio',(string)($c['source_ca']??''));
    MigrationAnalysisDb::prepareSource($src,'direct-existing-account');$srcIdentity=WebProdPhase2Execution::pin($src,$prod['pins']['gestio'],'gestio');
    $web=MigrationAnalysisDb::connect(WebProdPhase2Execution::bundle($prod['connections']['web']),$schema,(string)($c['web_ca']??''),true);
    $webIdentity=WebProdPhase2Execution::pin($web,$prod['pins']['web'],'web');
    WebProdPhase2Execution::targetPlanPin($webIdentity,$p,$c['observed_read_identity']??null);
    MigrationInitialSource::prepareSession($web);MigrationAnalysisDb::prepareRead($web,$schema,true);
    WebProdPhase2Execution::ck($web->exec('START TRANSACTION READ ONLY')!==false&&$web->inTransaction()&&$src->inTransaction(),'WEB2_DIAG_READ_ONLY');
    $map=array_map(fn($m)=>['pk'=>$m['pk'],'cols'=>$m['cols']],MigrationProductionCheck::map(MigrationLiveAnalysis::map()));$spec=$map['inscripcions'];
    WebProdPhase2Execution::ck($spec['pk']===['ID'],'WEB2_MAP');
    $binding=MigrationInitialSource::hash([WebProdPhase2Execution::PLAN,hash_file('sha256',__DIR__.'/web-prod-phase2-execute-cron.php'),$srcIdentity,$webIdentity,$spec]);
    WebProdPhase2Execution::ck(hash_equals($s['binding'],$binding),'WEB2_DIAG_BINDING');
    MigrationAnalysisDb::schema($src,'inscripcions',$spec);MigrationAnalysisDb::schema($web,'inscripcions',$spec);
    $stage='LAST_PAGE';
    [$where,$args]=MigrationLiveAnalysis::after($spec['pk'],$page['after']?:null);$cols=MigrationInitialReconciliation::columns($spec['cols']);
    $sr=MigrationAnalysisDb::query($src,'SELECT '.$cols.' FROM inscripcions'.$where.' ORDER BY ID LIMIT 500',$args);
    $pageMatch=count($sr)===$page['n']&&$sr!==[]&&MigrationInitialSource::key(end($sr),$spec['pk'])===$page['end']
        &&MigrationInitialSource::page($sr,$spec)===$page['digest'];
    $keys=array_map(fn($r)=>$r['key'],$b['rows']);[$w,$a]=MigrationInitialReconciliation::filter(['ID'],$keys);
    if(!$pageMatch)$sr=MigrationAnalysisDb::query($src,'SELECT '.$cols.' FROM inscripcions WHERE '.$w.' ORDER BY ID',$a);
    $tr=MigrationAnalysisDb::query($web,'SELECT '.$cols.','.MigrationInitialReconciliation::columns(WebProdPhase2Execution::EXTRA).' FROM inscripcions WHERE '.$w.' ORDER BY ID',$a);
    $claimKeys=array_map(fn($k)=>[MigrationInitialSource::hash($k)],$keys);[$f,$ca]=MigrationInitialReconciliation::filter(['key_hash'],$claimKeys);
    $claims=MigrationAnalysisDb::query($web,'SELECT key_hash,row_hash FROM prisma_web_origin WHERE table_name=? AND '.$f.' ORDER BY key_hash',['inscripcions',...$ca]);
    $owners=array_column($claims,'row_hash','key_hash');WebProdPhase2Execution::ck(count($owners)===count($claims),'WEB2_DIAG_DUP_OWNER');
    $sources=Web2LastPageDiagnostic::index($sr,$spec);$targets=Web2LastPageDiagnostic::index($tr,$spec);
    $counts=[];$diff=[];$issues=[];$statuses=[];$details=[];
    foreach($b['rows'] as $item){
        $id=$item['key'][0];$r=Web2LastPageDiagnostic::classify($item,$sources[$id]??null,$targets[$id]??null,$owners[MigrationInitialSource::hash($item['key'])]??null,$spec);
        $counts[$r['outcome']]=($counts[$r['outcome']]??0)+1;
        $statuses[$r['plan_status']]=($statuses[$r['plan_status']]??0)+1;
        foreach($r['different_original_columns'] as $column)$diff[$column]=($diff[$column]??0)+1;
        foreach($r['issues'] as $reason)$issues[$reason]=($issues[$reason]??0)+1;
        if($r['issues'])$details[]=$r;
    }
    $web->rollBack();$src->rollBack();
    WebProdPhase2Execution::ck(hash_equals(Web2LastPageDiagnostic::STATE,hash_file('sha256',$work.'/preview-state.json')),'WEB2_DIAG_STATE_CHANGED');
    MigrationLiveAnalysis::atomic($reportPath,['status'=>'FINISHED','go'=>'NO_GO','authorization'=>'NONE','run'=>WebProdPhase2Execution::RUN,
        'plan_sha256'=>WebProdPhase2Execution::PLAN,'preserved_preview_state_sha256'=>Web2LastPageDiagnostic::STATE,
        'verified_pages'=>237,'verified_rows'=>118500,'last_batch'=>$ref['file'],'last_batch_sha256'=>$ref['sha256'],'source_page_matches'=>$pageMatch,
        'rows_examined'=>count($b['rows']),'plan_status_counts'=>$statuses,'outcome_counts'=>$counts,'issue_counts'=>$issues,'different_original_column_counts'=>$diff,
        'first_issue'=>$details[0]??null,'issues'=>$details,'updated_at'=>gmdate('c')]);
    echo "WEB2_LAST_PAGE_DIAGNOSTIC_FINISHED\n";
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():MigrationAnalysisDb::error($e);
    foreach([$src,$web] as $db)if($db instanceof PDO)try{if($db->inTransaction())$db->rollBack();}catch(Throwable){}
    if($active&&$work!==null)try{MigrationLiveAnalysis::atomic($work.'/last-page-diagnostic.json',['status'=>'ERROR','stage'=>$stage,'code'=>$code,'go'=>'NO_GO','updated_at'=>gmdate('c')]);}catch(Throwable){}
    error_log('MIGRATION_WEB2_LAST_PAGE stage='.$stage.' code='.$code);echo "WEB2_LAST_PAGE_ERROR ".$stage.' '.$code."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
