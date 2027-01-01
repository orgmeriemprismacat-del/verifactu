<?php
declare(strict_types=1);
// Explicit manual/private CLI launch IS the authorization for this one sealed
// WEB document import. Uploading the file or running the old check cron never
// applies it. Operator takes a real backup first; this entry does not pretend
// that a backup or restore has been verified. Reuse the exact online engine,
// original preview, state binding and receipts, not an alternative SQL path.
// File identity is still pinned to the original approved SHA-256. A JSON
// file may be transferred with different whitespace or a read-only receipt
// may be regenerated with a new timestamp. Re-encode using the original
// serializer and, only for the two receipts, restore the approved timestamp
// in memory. The last-page diagnostic may also observe that the same 325
// approved candidates are now PRESENT instead of BEFORE; its other counts,
// issue details and all other bytes must still reproduce the approved SHA.
// This is historical-proof normalization only, never skipping a live row.
// Never adopt changed plan/state data or rewrite evidence on disk.
final class WebProdPhase2DirectEvidence
{
    private static function diagnosticProgress(array $value):?array{
        $counts=$value['outcome_counts']??null;
        $allowed=['CANDIDATE_BEFORE_MATCH','CANDIDATE_ALREADY_PRESENT','EXCLUDED_MATCH','CANDIDATE_HOLD'];
        if(!is_array($counts)||array_diff(array_keys($counts),$allowed))return null;
        foreach($counts as $n)if(!is_int($n)||$n<0||$n>486)return null;
        $before=$counts['CANDIDATE_BEFORE_MATCH']??0;$present=$counts['CANDIDATE_ALREADY_PRESENT']??0;
        if($present<1||$before+$present!==325||($counts['EXCLUDED_MATCH']??null)!==159||($counts['CANDIDATE_HOLD']??null)!==2)return null;
        // The original distribution is the historical proof used to authorize
        // precisely the two holds. The live online engine will still classify
        // every sealed candidate under its own row lock before applying.
        return ['CANDIDATE_BEFORE_MATCH'=>325,'EXCLUDED_MATCH'=>159,'CANDIDATE_HOLD'=>2];
    }
    static function read(string $path,int $limit,string $approved,string $name,array &$report,?array $clock=null,bool $allowDocumentProgress=false):array{
        $report[$name]=['expected_sha256'=>$approved,'actual_sha256'=>null,'match'=>'UNREAD'];
        if(!is_file($path)||is_link($path)||filesize($path)>$limit)throw new DomainException('WEB2O_PROOF_'.$name.'_FILE');
        $bytes=file_get_contents($path);
        if(!is_string($bytes)||strlen($bytes)>$limit)throw new DomainException('WEB2O_PROOF_'.$name.'_FILE');
        $actual=hash('sha256',$bytes);$report[$name]['actual_sha256']=$actual;
        try{$value=json_decode($bytes,true,64,JSON_THROW_ON_ERROR);}
        catch(JsonException){$report[$name]['match']='INVALID_JSON';throw new DomainException('WEB2O_PROOF_'.$name.'_JSON');}
        if(!is_array($value))throw new DomainException('WEB2O_PROOF_'.$name.'_JSON');
        if(hash_equals($approved,$actual)){$report[$name]['match']='EXACT';return $value;}
        $candidate=$value;
        if($clock!==null){
            [$field,$original]=$clock;$observed=$candidate[$field]??null;
            if(!is_string($observed)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D',$observed)){
                $report[$name]['match']='INVALID_TIMESTAMP';throw new DomainException('WEB2O_PROOF_'.$name.'_HASH');
            }
            $candidate[$field]=$original;
        }
        $progress=false;
        if($allowDocumentProgress&&$name==='DIAGNOSTIC'&&$clock!==null&&$clock[0]==='updated_at'){
            $originalCounts=self::diagnosticProgress($value);
            if($originalCounts!==null){$candidate['outcome_counts']=$originalCounts;$progress=true;}
        }
        try{$normalized=hash('sha256',json_encode($candidate,JSON_THROW_ON_ERROR));}
        catch(JsonException){throw new DomainException('WEB2O_PROOF_'.$name.'_JSON');}
        $report[$name]['normalized_sha256']=$normalized;
        if(!hash_equals($approved,$normalized)){$report[$name]['match']='CONTENT_MISMATCH';throw new DomainException('WEB2O_PROOF_'.$name.'_HASH');}
        if($progress){
            $report[$name]['match']='DOCUMENT_PROGRESS_ONLY';
            $report[$name]['observed_outcome_counts']=$value['outcome_counts'];
            // Return the reconstructed approved historical document solely
            // to the existing strict proof validator. Keep observed counts
            // separately in the report; no plan/evidence/cursor is changed.
            return $candidate;
        }
        $report[$name]['match']=$clock!==null&&$observed!==$original?'TIMESTAMP_OR_FORMAT_ONLY':'FORMAT_ONLY';
        return $value;
    }
}
if(defined('PRISMA_WEB2O_DIRECT_EVIDENCE_LIBRARY')&&PRISMA_WEB2O_DIRECT_EVIDENCE_LIBRARY===true)return;

if(PHP_SAPI!=='cli')exit(1);
$onlineLibrary=__DIR__.'/web-prod-phase2-online-cron.php';
if(!is_file($onlineLibrary)||is_link($onlineLibrary)||!hash_equals('3e522e015b8c41afd4e4ca318d9e63dcfebb6f1e41039b9726a4db7a9f44478a',hash_file('sha256',$onlineLibrary))){
    error_log('MIGRATION_WEB2O_DIRECT stage=ENTRY code=ONLINE_LIBRARY_HASH');
    echo "WEB2O_ERROR ENTRY ONLINE_LIBRARY_HASH\n";exit(1);
}
define('PRISMA_WEB2_ONLINE_LIBRARY',true);
require_once $onlineLibrary;
if(isset($argc)&&$argc!==1){echo "WEB2O_ERROR ARGUMENTS\n";exit(1);}
ini_set('display_errors','0');umask(0077);
$stage='RUNTIME';$work=null;$lock=null;$src=null;$web=null;$s=null;$active=false;$mode='apply';$evidence=[];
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
    // The earlier permitted workflow may exist in check mode, but do not
    // run two application entrypoints together.
    $oc=__DIR__.'/web-prod-phase2-online.local.php';
    if(file_exists($oc)||is_link($oc)){MigrationLiveAnalysis::sourceConfigPrivate($oc);$o=require $oc;WebProdPhase2Online::ck(is_array($o)&&($o['mode']??null)==='check','WEB2O_OTHER_APPLY_ARMED');}
    require_once $pay.'/src/autoload.php';
    WebProdPhase2Online::ck(!Prisma\Sif\Service\FiscalRuntimeFlags::aeatEnabled()&&!Prisma\Sif\Service\FiscalRuntimeFlags::qrEnabled()&&getenv('SIF_AEAT_PRODUCTION_ENABLED')!=='1','WEB2_TRANSITIONAL_ONLY');
    $pc=dirname(__DIR__).'/produccio/config.php';MigrationLiveAnalysis::sourceConfigPrivate($pc);$prod=require $pc;
    WebProdPhase2Online::ck(is_array($prod)&&is_array($prod['connections']['gestio']??null)&&is_array($prod['connections']['web']??null)
        &&is_array($prod['pins']['gestio']??null)&&is_array($prod['pins']['web']??null),'WEB2_PRODUCTION_CONFIG');
    $schema=$prod['pins']['web']['schema']??'web';WebProdPhase2Online::ck(in_array($schema,['web','web_prisma'],true),'WEB2_SCOPE');
    $stage='CONNECTIONS';
    $src=MigrationAnalysisDb::connect(WebProdPhase2Execution::bundle($prod['connections']['gestio']),'gestio',(string)($c['source_ca']??''));
    MigrationAnalysisDb::prepareSource($src,'direct-existing-account');$srcIdentity=WebProdPhase2Execution::pin($src,$prod['pins']['gestio'],'gestio');
    $web=MigrationAnalysisDb::connect(WebProdPhase2Execution::bundle($prod['connections']['web']),$schema,(string)($c['web_ca']??''),true);
    $webIdentity=WebProdPhase2Execution::pin($web,$prod['pins']['web'],'web');WebProdPhase2Execution::targetPlanPin($webIdentity,$p,$c['observed_read_identity']??null);
    MigrationInitialSource::prepareSession($web);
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
    // Exactly the previous online binding, so a partially applied online
    // run resumes at the same slice. No reset, no new preview, no new plan.
    $binding=MigrationInitialSource::hash([WebProdPhase2Online::scope(),hash_file('sha256',$onlineLibrary),$recoveryBinding]);
    $statePath=$work.'/state.json';WebProdPhase2Online::ck(!is_link($statePath),'PATH');$s=is_file($statePath)?MigrationPreparation::read($statePath,65536):WebProdPhase2Online::initial($binding);
    WebProdPhase2Online::state($s,$binding);$holdsHash=null;
    // Explicit invocation replaces the hand-written permit only. The exact
    // preview, immutable scope, original locks and runtime/connection/schema
    // checks are still prerequisites. Never fabricate a backup receipt.
    // Session-only: no table/gap locking strategy or server setting changes.
    // Wait at most one second for competing live rows; yield and resume.
    WebProdPhase2Online::ck($web->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED')!==false
        &&$web->exec('SET SESSION innodb_lock_wait_timeout=1')!==false&&$web->exec('SET SESSION lock_wait_timeout=2')!==false
        &&(int)WebProdPhase2Execution::one($web,'SELECT @@session.innodb_lock_wait_timeout AS t')['t']===1,'WEB2O_SESSION');
    $stage='APPLY';$start=microtime(true);$status='IN_PROGRESS';$cachedPage=-1;$batch=null;
    while($s['slice']<WebProdPhase2Online::SLICES&&microtime(true)-$start<$c['budget_seconds']){
        [$page,$offset,$n]=WebProdPhase2Online::part($s['slice']);$ref=$refs[$page];
        if($cachedPage!==$page){
            $batch=MigrationPreparation::read($input.'/'.$ref['file'],16777216,$ref['sha256']);
            $previous=$page===0?[]:MigrationPreparation::read($input.'/'.$refs[$page-1]['file'],16777216,$refs[$page-1]['sha256'])['source_page']['end'];
            WebProdPhase2Execution::validatePage($batch,$ref,$previous);$cachedPage=$page;
        }
        $items=array_slice($batch['rows'],$offset,$n);WebProdPhase2Online::ck(count($items)===$n,'WEB2O_SLICE_ROWS');
        $rp=$work.sprintf('/slice-%06d.json',$s['slice']);WebProdPhase2Online::ck(!is_link($rp),'PATH');
        if(is_file($rp))$receipt=MigrationPreparation::read($rp,65536);
        else{
            // Observe, NEVER take, the SIF migration's advisory lock:
            // its existing engine treats a busy named lock as a blocker.
            // If it starts after this observation, ordinary row locks and
            // the one-second timeout protect this bounded transaction.
            if((int)WebProdPhase2Execution::one($web,'SELECT IS_FREE_LOCK(?) AS l',['prisma.migration.prod.web'])['l']!==1){$status='WAITING_MIGRATION_LOCK';break;}
            try{
                WebProdPhase2Online::ck($web->exec('START TRANSACTION READ WRITE')!==false&&$web->inTransaction(),'WEB2O_TRANSACTION');
                $out=WebProdPhase2Online::slice($src,$web,$spec,$items);
                $receipt=['binding'=>$binding,'slice'=>$s['slice'],'batch_sha256'=>$ref['sha256'],'outcomes'=>$out];
                WebProdPhase2Online::advance($s,$receipt,$items,$ref['sha256']); // validate before commit
                WebProdPhase2Online::ck($web->commit(),'WEB2O_COMMIT');
                // If interrupted after commit, repeat safely (PRESENT).
                MigrationLiveAnalysis::atomic($rp,$receipt);
            }catch(Throwable $e){
                if($web->inTransaction())$web->rollBack();
                if(WebProdPhase2Online::contention($e)){$status='WAITING_ROW_LOCK';break;}
                throw $e;
            }
        }
        $s=WebProdPhase2Online::advance($s,$receipt,$items,$ref['sha256']);MigrationLiveAnalysis::atomic($statePath,$s);
    }
    if($s['slice']===WebProdPhase2Online::SLICES){
        $stage='RECONCILE';$holds=WebProdPhase2Online::reconcile($work,$input,$refs,$s);
        MigrationLiveAnalysis::atomic($work.'/holds.json',$holds);$holdsHash=hash_file('sha256',$work.'/holds.json');
        $status=$s['new_holds']?'FINISHED_WITH_HOLDS':'FINISHED';
    }
    $stage='REPORT';
    $finalEvidence=[];
    WebProdPhase2DirectEvidence::read($recovery.'/preview.json',65536,WebProdPhase2Online::PREVIEW,'PREVIEW',$finalEvidence,['completed_at','2027-01-01T03:01:01+00:00']);
    WebProdPhase2Online::ck($evidence['PREVIEW']['actual_sha256']===$finalEvidence['PREVIEW']['actual_sha256'],'WEB2O_PREVIEW_CHANGED');
    $report=['status'=>$status,'mode'=>$mode,'stage'=>$stage,'run'=>WebProdPhase2Execution::RUN,'online_scope_sha256'=>WebProdPhase2Online::scope(),
        'plan_sha256'=>WebProdPhase2Execution::PLAN,'preview_sha256'=>WebProdPhase2Online::PREVIEW,'backup_policy'=>'OPERATOR_BACKUP_NOT_VERIFIED_BY_CRON','proof_evidence'=>$evidence,'database'=>$schema,
        'total_slices'=>WebProdPhase2Online::SLICES,'total_rows'=>WebProdPhase2Execution::N,'state'=>$s,'confirmed'=>$s['written']+$s['present'],
        'original_quarantine'=>WebProdPhase2Recovery::HOLD,'holds_sha256'=>$holdsHash,'coverage'=>'PER_SLICE_COMMITTED_OR_PRESENT_NO_GLOBAL_LIVE_CENSUS','authorization'=>'EXPLICIT_PRIVATE_APPLY_CRON','entry_sha256'=>hash_file('sha256',__FILE__),'updated_at'=>gmdate('c')];
    MigrationLiveAnalysis::atomic($work.'/report.json',$report);echo 'WEB2O_'.$status."\n";
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():MigrationAnalysisDb::error($e);
    foreach([$src,$web] as $db)if($db instanceof PDO)try{if($db->inTransaction())$db->rollBack();}catch(Throwable){}
    if($active&&$work!==null)try{MigrationLiveAnalysis::atomic($work.'/report.json',['status'=>'ERROR','mode'=>$mode,'stage'=>$stage,'code'=>$code,'proof_evidence'=>$evidence,'state'=>$s,'updated_at'=>gmdate('c')]);}catch(Throwable){}
    error_log('MIGRATION_WEB2O stage='.$stage.' code='.$code);echo "WEB2O_ERROR ".$stage.' '.$code."\n";exit(1);
}finally{
    if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}
}
