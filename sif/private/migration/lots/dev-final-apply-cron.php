<?php
declare(strict_types=1);
// Explicit, private DEV-only apply of the already sealed originals. A permit is
// deliberately not installed by Git. No PROD, fiscal document or application flag.
require_once __DIR__.'/dev-final-full-preview-cron.php';
final class MigrationDevFinalApply
{
    const FORMAT='DEV_FINAL_APPLY_V1';
    const PERMIT='DEV_FINAL_APPLY_PERMIT_V1';
    const SIZE=5;
    const BUDGET=12;
    const SCOPES=['DOC_FIELDS','ABSENT_ORIGINALS'];
    static function check(bool $ok,string $why):void{MigrationDevFinalPreview::check($ok,$why);}
    static function permit(string $path,array $final,array $plan):array{
        MigrationLiveAnalysis::sourceConfigPrivate($path);
        $p=MigrationPreparation::read($path,8192);
        self::check(($p['format']??null)===self::PERMIT&&($p['environment']??null)==='development'
            &&($p['run']??null)===$final['run']&&($p['batch_manifest']??null)===$final['batch_manifest']
            &&($p['document_plan']??null)===$plan['sha256']&&($p['scope']??null)===self::SCOPES
            &&($p['approved_apply']??null)===true&&($p['web_dev_backup_verified']??null)===true
            &&($p['gestio_dev_backup_verified']??null)===true&&($p['sif_dev_backup_verified']??null)===true
            &&($p['dev_write_window_confirmed']??null)===true&&($p['dev_effect_workers_paused']??null)===true
            &&($p['incremental_live_source_acknowledged']??null)===true,'DEV_APPLY_PERMIT_REQUIRED');
        $until=$p['valid_until']??null;
        self::check(is_string($until)&&preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D',$until)===1,'DEV_APPLY_PERMIT_EXPIRY');
        $time=strtotime($until);self::check(is_int($time)&&$time>=time()&&$time<=time()+86400,'DEV_APPLY_PERMIT_EXPIRY');
        return $p;
    }
    static function initial(array $final,array $plan):array{
        return ['format'=>self::FORMAT,'run'=>$final['run'],'batch_manifest'=>$final['batch_manifest'],'plan_sha256'=>$plan['sha256'],
            'status'=>'IN_PROGRESS','stage'=>'START','database_writes_authorized'=>true,'prod_authorized'=>false,'source_frozen'=>false,
            'document'=>['total_jobs'=>$plan['jobs'],'total_rows'=>$plan['rows'],'next_job'=>1,'confirmed_jobs'=>0,'confirmed_rows'=>0,'blocked_jobs'=>0,'blocked_rows'=>0,'ranges'=>[]],
            'absent'=>['expected'=>['inscripcions'=>$final['rows']['inscripcions']['ABSENT'],'factures'=>$final['rows']['factures']['ABSENT']],
                'scanned_pages'=>0,'total_pages'=>count($final['pages']),'groups_total'=>null,'next_group'=>0,'confirmed'=>['inscripcions'=>0,'factures'=>0],'blocked'=>['inscripcions'=>0,'factures'=>0],'reasons'=>[]],
            'divergent_review'=>['inscripcions'=>$final['rows']['inscripcions']['DIFFERENT'],'factures'=>$final['rows']['factures']['DIFFERENT']],
            'dev_only_excluded'=>$final['dev_only_excluded'],'started'=>gmdate('c'),'processing_seconds'=>0.0,
            'go'=>'DEV_INCREMENTAL_ONLY_PROD_NO_GO'];
    }
    static function receipt(string $receipts,array $plan,int $start,int $limit,array $result,bool $apply):string{
        $file=$receipts.'/'.($apply?'apply-'.$plan['sha256'].'-'.$start.'.json':MigrationDevFullPreview::receiptName($plan['sha256'],$start,$limit));
        self::check(is_file($file)&&!is_link($file),'DEV_APPLY_RECEIPT');$hash=hash_file('sha256',$file);
        self::check(is_string($hash)&&hash_equals($hash,hash('sha256',json_encode($result,JSON_THROW_ON_ERROR))),'DEV_APPLY_RECEIPT');return $hash;
    }
    static function results(array $r,array $jobs,bool $apply):void{
        $start=array_key_first($jobs);$n=count($jobs);
        self::check($n>0&&($r['ok']??null)===true&&($r['next']??null)===$start+$n&&count($r['results']??[])===$n,'DEV_APPLY_RESULT');
        foreach($r['results'] as $i=>$v){$j=$jobs[$start+$i];
            self::check(($v[0]??null)===$start+$i&&($v[1]??null)===$j['id']&&($v[3]??null)===$j['kind']
                &&in_array($v[2]??null,$apply?['COMMITTED','ALREADY_COMMITTED']:['CHECKED','ALREADY_COMMITTED'],true),'DEV_APPLY_RESULT');}
    }
    // Use the canonical executor twice, never a new DML path. Apply only with
    // exact current receipt, exact plan/range, renewed private permit and pins.
    static function execute(array $engine,array $plan,array $jobs,string $receipts,callable $authorize,callable $stage):array{
        self::check(($engine['sha256']??null)===$plan['sha256']&&($engine['start']??null)===array_key_first($jobs)&&($engine['limit']??null)===count($jobs)&&($engine['apply_digest']??null)===null&&!isset($engine['receipt']),'DEV_APPLY_ENGINE_SCOPE');
        $stage('EXECUTOR_PREVIEW');$preview=devBatch($engine,false);self::results($preview,$jobs,false);
        $engine['receipt']=self::receipt($receipts,$plan,$engine['start'],$engine['limit'],$preview,false);
        $authorize();$engine['apply_digest']=$plan['sha256'].':'.$engine['start'].':'.$engine['limit'];
        $stage('EXECUTOR_APPLY');$result=devBatch($engine,true);self::results($result,$jobs,true);
        return ['receipt_sha256'=>self::receipt($receipts,$plan,$engine['start'],$engine['limit'],$result,true),
            'preview_ms'=>$preview['elapsed_ms'],'apply_ms'=>$result['elapsed_ms']];
    }
    static function docCheckpoint(array $d,array $refs,array $plan,string $receipts):void{
        self::check(($d['total_jobs']??null)===$plan['jobs']&&($d['total_rows']??null)===$plan['rows']&&is_array($d['ranges']??null)&&array_is_list($d['ranges']),'DEV_APPLY_CHECKPOINT');
        $pos=1;$yes=0;$no=0;$yr=0;$nr=0;
        foreach($d['ranges'] as $r){$n=$r['jobs']??null;
            self::check(is_int($n)&&$n>=1&&$n<=self::SIZE&&($r['start']??null)===$pos&&$pos+$n-1<=$plan['jobs'],'DEV_APPLY_CHECKPOINT');
            $rows=array_sum(array_column(array_column(array_slice($refs,$pos-1,$n),'document_job'),'rows'));
            self::check(($r['rows']??null)===$rows,'DEV_APPLY_CHECKPOINT');
            if(($r['outcome']??null)==='CONFIRMED'){
                $file=$receipts.'/apply-'.$plan['sha256'].'-'.$pos.'.json';
                self::check(MigrationDevFinalPreview::hex($r['receipt_sha256']??null)&&is_file($file)&&!is_link($file)&&hash_equals($r['receipt_sha256'],hash_file('sha256',$file)),'DEV_APPLY_RECEIPT_CHANGED');
                $yes+=$n;$yr+=$rows;
            }else{self::check($n===1&&($r['outcome']??null)==='BLOCKED_SOURCE_OR_DEV_DRIFT'&&self::docDrift($r['reason']??''),'DEV_APPLY_CHECKPOINT');$no+=$n;$nr+=$rows;}
            $pos+=$n;
        }
        self::check($d['next_job']===$pos&&$d['confirmed_jobs']===$yes&&$d['blocked_jobs']===$no&&$d['confirmed_rows']===$yr&&$d['blocked_rows']===$nr,'DEV_APPLY_CHECKPOINT');
    }
    static function docDrift(string $why):bool{return in_array($why,['PREVIEW_LIVE_DRIFT','PREVIEW_DOCUMENT_DRIFT','PREVIEW_ROW_MISSING','PREVIEW_DOCUMENT_CALCULATION'],true);}
    static function docRecord(array &$d,int $from,int $n,int $rows,?array $receipt,string $reason=''):void{
        self::check($from===$d['next_job']&&$n>0&&$n<=self::SIZE&&$rows>0,'DEV_APPLY_CHECKPOINT');
        if($receipt===null){self::check($n===1&&self::docDrift($reason),'DEV_APPLY_CHECKPOINT');$r=['outcome'=>'BLOCKED_SOURCE_OR_DEV_DRIFT','reason'=>$reason];$d['blocked_jobs']+=$n;$d['blocked_rows']+=$rows;}
        else{$r=['outcome'=>'CONFIRMED']+$receipt;$d['confirmed_jobs']+=$n;$d['confirmed_rows']+=$rows;}
        $d['ranges'][]=['start'=>$from,'jobs'=>$n,'rows'=>$rows]+$r;$d['next_job']+=$n;
    }
    static function batch(array $f,array $ref,string $dir,array $map,?array &$review=null):array{
        self::check(in_array($ref['table']??null,['inscripcions','factures'],true)&&preg_match('/^batch-[0-9]{7}\.json$/D',$ref['file']??'')===1
            &&MigrationDevFinalPreview::hex($ref['sha256']??null),'DEV_ABSENT_BATCH');
        $b=MigrationPreparation::read($dir.'/'.$ref['file'],16777216,$ref['sha256']);$t=$ref['table'];
        self::check(($b['format']??null)===$f['format']&&($b['binding']??null)===$f['binding']&&($b['source_manifest']??null)===$f['source_manifest']
            &&($b['table']??null)===$t&&($b['dev_target']??null)===$map[$t]['dest']&&($b['approved']??null)===false&&($b['go']??null)==='NO_GO'
            &&is_array($b['rows']??null)&&count($b['rows'])===$ref['rows'],'DEV_ABSENT_BATCH');
        $out=[];foreach($b['rows'] as $r){
            if(($r['status']??null)!=='ABSENT'){
                if($review!==null&&($r['status']??null)==='DIFFERENT'){
                    $v=$r['dev_delta'];$fields=$v['fields']??[];$route=$v['route']??null;
                    self::check(is_array($fields)&&$fields&&is_string($route)&&preg_match('/^[A-Z_]+$/D',$route)===1
                        &&!array_diff($fields,$map[$t]['cols'])&&MigrationDevFinalPreview::hex($r['source_hash']??null)&&MigrationDevFinalPreview::hex($r['dev_hash']??null),'DEV_REVIEW_INDEX');
                    $review[]=['table'=>$t,'key'=>$r['key'],'route'=>$route,'fields'=>$fields,'source_hash'=>$r['source_hash'],'dev_hash'=>$r['dev_hash'],'batch'=>$ref['file'],'batch_sha256'=>$ref['sha256']];
                }
                continue;
            }
            self::check(($r['approved']??null)===false&&array_key_exists('dev_hash',$r)&&$r['dev_hash']===null&&($r['dev_delta']['route']??null)==='ROWS_INSERT_REVIEW'
                &&($r['dev_delta']['before']??null)===null&&($r['dev_delta']['values']??null)===$r['source_values']
                &&is_array($r['key']??null)&&array_is_list($r['key'])&&count($r['key'])===1&&is_string($r['key'][0])
                &&MigrationDevFinalPreview::hex($r['source_hash']??null)&&MigrationDevCompletion::digest($r['source_values'],$map[$t])===$r['source_hash']
                &&MigrationLiveAnalysis::key($r['source_values'],$map[$t]['pk'])===json_encode($r['key'],JSON_THROW_ON_ERROR),'DEV_ABSENT_ROW');
            $out[]=['table'=>$t,'key'=>$r['key'],'source_hash'=>$r['source_hash'],'dev_hash'=>null,'fields'=>null,'batch'=>$ref['sha256'],
                'idpag'=>$t==='inscripcions'?(int)$r['source_values']['IDPAG']:0,'family'=>$t==='inscripcions'?(int)$r['source_values']['FACTURA_RELACIONADA']:0];
        }return $out;
    }
    // Connected components of absent originals sharing either positive IDPAG
    // or invoice family. Never split the same absent family between jobs.
    static function groups(array $candidates):array{
        $groups=[];$parents=[];$lookup=[];$seen=[];
        $find=static function(int $i)use(&$parents):int{while($parents[$i]!==$i)$i=$parents[$i];return $i;};
        foreach($candidates as $i=>$r){
            $key=$r['table'].'|'.json_encode($r['key'],JSON_THROW_ON_ERROR);self::check(!isset($seen[$key]),'DEV_ABSENT_DUPLICATE');$seen[$key]=true;$parents[$i]=$i;
            if($r['table']!=='inscripcions')continue;
            foreach(['idpag','family'] as $k){if($r[$k]<=0)continue;$ref=$k.':'.$r[$k];
                if(isset($lookup[$ref]))$parents[$find($i)]=$find($lookup[$ref]);else $lookup[$ref]=$i;}
        }
        foreach($candidates as $i=>$r)$groups[$find($i)][]=$r;
        $groups=array_values($groups);usort($groups,static fn($a,$b)=>($a[0]['table']==='factures'?1:0)<=>($b[0]['table']==='factures'?1:0));return $groups;
    }
    static function privateBytes(string $path,string $bytes):void{
        self::check(!is_link($path),'DEV_ABSENT_PRIVATE');
        if(is_file($path)){self::check(hash_equals(hash('sha256',$bytes),hash_file('sha256',$path)),'DEV_ABSENT_PRIVATE_HASH');return;}
        $tmp=$path.'.tmp.'.bin2hex(random_bytes(6));
        try{self::check(file_put_contents($tmp,$bytes,LOCK_EX)===strlen($bytes)&&chmod($tmp,0600)&&rename($tmp,$path),'DEV_ABSENT_PRIVATE');}
        finally{if(is_file($tmp))unlink($tmp);}
    }
    static function absentBlock(string $why):bool{return in_array($why,[
        'DEV_REVIEW_STALE','DEV_SOURCE_MISSING','DEV_GROUP_EXCLUSIVE_REVIEW','DEV_GROUP_MEMBER_REVIEW','DEV_GROUP_LIMIT','DEV_SL_2015_REVIEW',
        'DEV_ABSENT_LIVE_DRIFT','DEV_ABSENT_SOURCE_CHANGED','DEV_ABSENT_DOCUMENT_REVIEW','IDPAG_PAYMENT_EXISTS','IDPAG_INTENT_EXISTS','INVOICE_FAMILY_COLLISION','PRIOR_WEB_ATTEMPT','IDPAG_COLLISION',
        'DUPLICATE_STUDENT','NUMBER_COLLISION','NON_POSITIVE_ID','STALE_inscripcions','STALE_factures','DEV_EDITION_REVIEW','IDENTITY_CHANGE','DEV_DUPLICATE_RESOURCE'],true);}
    // Read the live originals and compile only absent originals (not divergent
    // DEV rows). A matching sibling is a no-op companion in the canonical compiler.
    static function absentEngine(array $group,array $f,array $cfg,array $map,array $state,string $root,string $work,string $evidence):?array{
        self::check($group&&count($group)<=500,'DEV_GROUP_LIMIT');$t=$group[0]['table'];
        [$db,$pins]=MigrationAnalysisDb::open($cfg);MigrationDevCompletion::utc($db);
        self::check(MigrationDevCompletion::init($map,$pins,$state['structures'],$f['run'])['binding']===$state['binding'],'PREVIEW_PIN_CHANGED');
        MigrationDevCompletion::schema($db,$t,$map[$t]);$pending=[];
        foreach($group as $r){
            self::check($r['table']===$t,'DEV_ABSENT_BATCH');[$a,$b]=MigrationDevCompletion::liveRow($db,$map,$t,$r['key']);
            self::check(MigrationDevCompletion::digest($a,$map[$t])===$r['source_hash'],'DEV_ABSENT_SOURCE_CHANGED');
            if($b!==null){
                self::check(MigrationDevCompletion::digest($b,$map[$t])===$r['source_hash'],'DEV_ABSENT_LIVE_DRIFT');
                if($t==='inscripcions'&&($type=migrationDocumentType($a['DNI']??null))!==null){
                    $extra=MigrationDevReviewSummary::extraRows($db['web_dev'],[$r['key']],['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT']);
                    $current=$extra[json_encode($r['key'],JSON_THROW_ON_ERROR)]??[];
                    self::check(matches($current,['TIPUS_DOCUMENT'=>$type,'PAIS_EMISSOR_DOCUMENT'=>'ES']),'DEV_ABSENT_DOCUMENT_REVIEW');
                }
                continue;
            }
            if($t==='inscripcions')self::check(count(MigrationDevCompletion::read($db['web_dev'],'SELECT ID_CURS FROM curs WHERE `ANY`=? AND MES=? AND CURS=?',[$a['ANY'],$a['MES'],$a['CURS']]))===1,'DEV_EDITION_REVIEW');
            $pending[]=['key'=>$r['key'],'source_hash'=>$r['source_hash'],'dev_hash'=>null,'fields'=>null];
        }
        if(!$pending)return null;
        $proof=['format'=>'DEV_ABSENT_ORIGINALS_V1','run'=>$f['run'],'batch_manifest'=>$f['batch_manifest'],'table'=>$t,'originals'=>$group,
            'rule'=>'ABSENT_SOURCE_ONLY_NO_DIVERGENT_OVERWRITE','authorization'=>'PRIVATE_DEV_FINAL_APPLY_PERMIT'];
        $bytes=json_encode($proof,JSON_THROW_ON_ERROR);$hash=hash('sha256',$bytes);self::privateBytes($evidence.'/'.$hash,$bytes);
        $review=['format'=>MigrationDevCompletion::FORMAT,'environment'=>'development','approved'=>true,'decisions'=>[['kind'=>'ROWS','table'=>$t,'rows'=>$pending,'proof'=>$hash,'approved'=>true]]];
        $compiled=MigrationDevCompletion::compile($db,$map,$review,$evidence);self::check(count($compiled)===1&&$compiled[0]['kind']==='ROWS','DEV_ABSENT_COMPILE');
        $j=$compiled[0];$expected=array_column($pending,null,'source_hash');$inserted=0;
        foreach($j['items'] as $i){
            self::check($i['table']===$t,'DEV_ABSENT_COMPILE');
            if($i['before']===null){$dig=MigrationDevCompletion::digest($i['values'],$map[$t]);self::check(isset($expected[$dig])&&$i['key']===json_encode($expected[$dig]['key'],JSON_THROW_ON_ERROR),'DEV_ABSENT_COMPILE');$inserted++;}
            else self::check($t==='inscripcions'&&$i['values']===['IDPAG'=>$i['before']['IDPAG']],'DEV_ABSENT_NO_OVERWRITE');
        }
        self::check($inserted===count($pending),'DEV_ABSENT_COMPILE');
        $bytes=json_encode($j,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";$sha=hash('sha256',$bytes);$plan=['sha256'=>$sha,'file'=>'absent-'.$sha.'.jsonl'];self::privateBytes($work.'/'.$plan['file'],$bytes);
        $servers=[];foreach(['web_dev','gestio_dev','sif_dev'] as $name){$r=MigrationDevCompletion::read($db[$name],'SELECT @@server_uuid AS server_uuid');self::check(count($r)===1&&is_string($r[0]['server_uuid']??null)&&$r[0]['server_uuid']!=='','PREVIEW_SERVER_UUID');$servers[$name]=$r[0]['server_uuid'];}
        $runtime=(static function($root){return require $root.'/config/sif.php';})($root);self::check(($runtime['env']??null)==='development'&&getenv('SIF_ENV')==='development','DEV_ONLY');
        $engine=MigrationDevFinalPreview::executorPreviewConfig($root,$work,$evidence,$plan,$servers,$runtime['legacy_db'],MigrationAnalysisDb::bundle('SIF_LEGACY_HISTORY_DB_'));
        unset($db,$runtime);return [$engine,$plan,[1=>$j]];
    }
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
ini_set('display_errors','0');umask(0077);
$C=MigrationDevFinalApply::class;$P=MigrationDevFinalPreview::class;$F=MigrationDevFullPreview::class;
$base=dirname(__DIR__,2).'/migration-data/dev-completion';$path=$base.'/apply-dev-report.json';$receipts=dirname(__DIR__).'/incremental-dev/panell';
$permit=$base.'/dev-final-apply-permit.json';$out=['format'=>$C::FORMAT,'status'=>'WAITING_PERMIT','stage'=>'START','prod_authorized'=>false];
$lock=null;$active=false;$done=false;$start=hrtime(true);
$save=static function(string $stage,string $status='IN_PROGRESS')use(&$out,$P,$path):void{$out['stage']=$stage;$out['status']=$status;$out['updated']=gmdate('c');$P::save($path,$out);};
register_shutdown_function(static function()use(&$active,&$done,&$out,$save):void{if(!$active||$done)return;$out['error']=['code'=>'DEV_APPLY_EARLY_EXIT_OR_TIMEOUT'];try{$save($out['stage'],'ERROR');}catch(Throwable){}});
try{
    $perms=is_dir($base)?fileperms($base):false;$C::check(is_int($perms)&&realpath($base)===$base&&($perms&0077)===0&&!is_link($base.'/lock'),'PREVIEW_PRIVATE_PATH');
    $lock=fopen($base.'/lock','c');$C::check(is_resource($lock),'PREVIEW_LOCK');if(!flock($lock,LOCK_EX|LOCK_NB)){echo "DEV_APPLY_BUSY\n";exit;}
    if(is_file($path)){$C::check(!is_link($path)&&filesize($path)<=2097152,'DEV_APPLY_CHECKPOINT');$old=json_decode(file_get_contents($path),true,64,JSON_THROW_ON_ERROR);$C::check(is_array($old)&&($old['format']??null)===$C::FORMAT,'DEV_APPLY_CHECKPOINT');$out=$old;}
    $wasFinished=($out['status']??null)==='FINISHED_WITH_REVIEW';$active=true;$save('LOAD_RUNTIME');require_once __DIR__.'/dev-completion-review-cron.php';require_once $receipts.'/runner.php';
    $C::check(function_exists('migrationDocumentFields')&&function_exists('devBatch')&&method_exists($F,'engine'),'UPDATE_EXECUTOR_BEFORE_PREVIEW');
    $final=MigrationPreparation::read($base.'/final-report.json');$C::check(MigrationLiveAnalysis::validRun($final['run']??null),'PREVIEW_RUN');
    $run=$final['run'];$runDir=$base.'/'.$run;MigrationPreparation::privateDir($runDir);$dir=$runDir.'/final-batches-v1';MigrationPreparation::privateDir($dir);
    $evidence=dirname($base).'/evidencies';MigrationPreparation::privateDir($evidence);[$plan,$refs]=$F::refs($final,MigrationPreparation::read($dir.'/manifest.json'));
    $first=MigrationPreparation::read($base.'/first-preview-report.json');$C::check(($first['status']??null)==='PREVIEW_OK'&&($first['plan_sha256']??null)===$plan['sha256']&&($first['run']??null)===$run&&($first['web_exact_explain']??null)==='OK','FIRST_PREVIEW_REQUIRED');
    $expected=$C::initial($final,$plan);if(!isset($out['document']))$out=$expected;
    foreach(['format','run','batch_manifest','plan_sha256','prod_authorized','divergent_review','dev_only_excluded'] as $k)$C::check(($out[$k]??null)===$expected[$k],'DEV_APPLY_CHECKPOINT');
    $C::docCheckpoint($out['document'],$refs,$plan,$receipts);
    if($wasFinished){$C::check($out['document']['next_job']===$plan['jobs']+1&&is_int($out['absent']['groups_total'])&&$out['absent']['next_group']===$out['absent']['groups_total'],'DEV_APPLY_CHECKPOINT');$out['database_writes_authorized']=false;$save('COMPLETE','FINISHED_WITH_REVIEW');$done=true;echo "DEV_APPLY_FINISHED_WITH_REVIEW\n";exit;}
    if(!is_file($permit)){$out['database_writes_authorized']=false;$save('PERMIT_REQUIRED','WAITING_PERMIT');$done=true;echo "DEV_APPLY_WAITING_PERMIT\n";exit;}
    $approved=$C::permit($permit,$final,$plan);$out['database_writes_authorized']=true;unset($out['error']);
    $authorize=static function()use($C,$permit,$final,$plan,$approved):void{$C::check($C::permit($permit,$final,$plan)===$approved,'DEV_APPLY_PERMIT_CHANGED');};
    $map=MigrationLiveAnalysis::map();$state=MigrationPreparation::read($runDir.'/state.json');$report=MigrationPreparation::read($base.'/report.json',4194304);
    MigrationDevReviewSummary::verify($report,$state,MigrationPreparation::read($runDir.'/manifest.json'));
    $C::check($report['manifest']===$final['source_manifest']&&MigrationDevCompletion::hash([$report['manifest'],hash_file('sha256',$base.'/review-summary.json'),$final['format']])===$final['binding'],'PREVIEW_SOURCE_BINDING');
    $cf=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cf);$cfg=require $cf;MigrationLiveAnalysis::validate($cfg);$C::check(($cfg['dev_completion_run']??$cfg['run'])===$run&&MigrationLiveAnalysis::sourceMode($cfg)!=='import','PREVIEW_RUN');$root=dirname(__DIR__,3);
    $work=$runDir.'/dev-apply-v1';if(!is_dir($work))$C::check(mkdir($work,0700),'DEV_ABSENT_PRIVATE');MigrationPreparation::privateDir($work);
    $stage=static function(string $s,?int $i=null)use(&$out,$save):void{if($i!==null)$out['current_job']=$i;if($out['stage']!==$s||$i!==null)$save($s);};
    do{
        $clock=hrtime(true);$d=&$out['document'];
        if($d['next_job']<=$plan['jobs']){
            $from=$d['next_job'];$n=min($C::SIZE,$plan['jobs']-$from+1);$out['current_job']=$from;
            // Isolate live drift without dropping unrelated sealed jobs. Only a
            // pre-write mismatch may be skipped; any executor/apply error stops.
            while(true){
                $save('DOC_SEALED_RANGE');$jobs=$F::range($dir,$evidence,$plan,$refs,$from,$n);$counts=[];
                try{$engine=$F::engine($cfg,$map,$state,$run,$root,$dir,$evidence,$plan,$jobs,$counts,$stage);break;}
                catch(DomainException $e){if(!$C::docDrift($e->getMessage()))throw $e;if($n>1){$n=1;continue;}
                    $C::docRecord($d,$from,1,count($jobs[$from]['documents']),null,$e->getMessage());$engine=null;break;}
            }
            if($engine!==null){$r=$C::execute($engine,$plan,$jobs,$receipts,$authorize,$stage);$C::docRecord($d,$from,$n,$counts['rows'],$r);}
            unset($engine,$jobs,$out['current_job'],$d);$out['processing_seconds']+=round((hrtime(true)-$clock)/1e9,3);$save('DOC_RANGE_COMPLETE');
        }else{
            unset($d);$a=&$out['absent'];$scanPath=$work.'/absent-scan.json';$groupPath=$work.'/absent-groups.json';
            $scan=is_file($scanPath)?MigrationPreparation::read($scanPath):['manifest'=>$final['batch_manifest'],'next'=>0,'candidates'=>[],'review'=>[]];
            $C::check(($scan['manifest']??null)===$final['batch_manifest']&&is_int($scan['next']??null)&&is_array($scan['candidates']??null)&&is_array($scan['review']??null)&&$scan['next']>=0&&$scan['next']<=count($final['pages']),'DEV_ABSENT_CHECKPOINT');
            if($scan['next']<count($final['pages'])){
                $save('ABSENT_SEALED_SCAN');
                // No DB census; only read private sealed batch bytes, 20 pages at a time.
                for($i=0;$i<20&&$scan['next']<count($final['pages']);$i++){
                    $scan['candidates']=array_merge($scan['candidates'],$C::batch($final,$final['pages'][$scan['next']],$dir,$map,$scan['review']));$scan['next']++;
                }
                $P::save($scanPath,$scan);$a['scanned_pages']=$scan['next'];$out['processing_seconds']+=round((hrtime(true)-$clock)/1e9,3);$save('ABSENT_SCAN_CHECKPOINT');unset($a);continue;
            }
            $a['scanned_pages']=$scan['next'];$actual=array_count_values(array_column($scan['candidates'],'table'));
            foreach($a['expected'] as $t=>$n)$C::check(($actual[$t]??0)===$n,'DEV_ABSENT_TOTAL');
            $rc=array_count_values(array_column($scan['review'],'table'));foreach($out['divergent_review'] as $t=>$n)$C::check(($rc[$t]??0)===$n,'DEV_REVIEW_INDEX');
            $out['review_routes']=array_count_values(array_column($scan['review'],'route'));
            $out['timestamp_only_review']=count(array_filter($scan['review'],fn($r)=>$r['table']==='inscripcions'&&$r['fields']===['antibug']));
            $reviewBytes=json_encode(['manifest'=>$final['batch_manifest'],'entries'=>$scan['review']],JSON_THROW_ON_ERROR);$C::privateBytes($work.'/divergent-review-index.json',$reviewBytes);
            $groups=$C::groups($scan['candidates']);$bytes=json_encode($groups,JSON_THROW_ON_ERROR);$C::privateBytes($groupPath,$bytes);$a['groups_total']=count($groups);
            $progressPath=$work.'/absent-progress.json';$progress=is_file($progressPath)?MigrationPreparation::read($progressPath):['group_sha256'=>hash('sha256',$bytes),'results'=>[]];
            $C::check(($progress['group_sha256']??null)===hash('sha256',$bytes)&&is_array($progress['results']??null)&&array_is_list($progress['results'])&&count($progress['results'])<=count($groups),'DEV_ABSENT_CHECKPOINT');
            // Derive report counters from private per-group results on every resume.
            $a['confirmed']=['inscripcions'=>0,'factures'=>0];$a['blocked']=['inscripcions'=>0,'factures'=>0];$a['reasons']=[];
            foreach($progress['results'] as $i=>$r){$t=$groups[$i][0]['table'];$n=count($groups[$i]);$C::check(($r['group']??null)===$i&&($r['rows']??null)===$n&&($r['table']??null)===$t,'DEV_ABSENT_CHECKPOINT');
                if(($r['outcome']??null)==='CONFIRMED'){
                    if(isset($r['plan_sha256'])){$f=$receipts.'/apply-'.$r['plan_sha256'].'-1.json';$C::check(MigrationDevFinalPreview::hex($r['plan_sha256'])&&MigrationDevFinalPreview::hex($r['receipt_sha256']??null)&&is_file($f)&&!is_link($f)&&hash_equals($r['receipt_sha256'],hash_file('sha256',$f)),'DEV_APPLY_RECEIPT_CHANGED');}
                    $a['confirmed'][$t]+=$n;
                }else{$C::check(($r['outcome']??null)==='BLOCKED'&&$C::absentBlock($r['reason']??''),'DEV_ABSENT_CHECKPOINT');$a['blocked'][$t]+=$n;$a['reasons'][$r['reason']]=($a['reasons'][$r['reason']]??0)+$n;}
            }
            $a['next_group']=count($progress['results']);if($a['next_group']===count($groups)){unset($a);$out['database_writes_authorized']=false;$save('COMPLETE','FINISHED_WITH_REVIEW');$done=true;echo "DEV_APPLY_FINISHED_WITH_REVIEW\n";exit;}
            $i=$a['next_group'];$g=$groups[$i];$t=$g[0]['table'];$n=count($g);$out['current_group']=$i+1;$save('ABSENT_COMPILE');$blocked=null;
            try{$action=$C::absentEngine($g,$final,$cfg,$map,$state,$root,$work,$evidence);}
            catch(DomainException $e){if(!$C::absentBlock($e->getMessage()))throw $e;$blocked=$e->getMessage();$action=null;}
            $result=['group'=>$i,'table'=>$t,'rows'=>$n];
            if($blocked!==null)$result+=['outcome'=>'BLOCKED','reason'=>$blocked];
            elseif($action!==null){[$engine,$p,$jobs]=$action;
                // A failed preview has written no business rows; isolate known conflicts.
                $phase='preview';$absentStage=static function(string $s)use(&$phase,$stage):void{if($s==='EXECUTOR_APPLY')$phase='apply';$stage($s);};
                try{$rec=$C::execute($engine,$p,$jobs,$receipts,$authorize,$absentStage);$result+=['outcome'=>'CONFIRMED','plan_sha256'=>$p['sha256']]+$rec;}
                catch(DomainException $e){if($phase!=='preview'||!$C::absentBlock($e->getMessage()))throw $e;$result+=['outcome'=>'BLOCKED','reason'=>$e->getMessage()];}
            }else $result+=['outcome'=>'CONFIRMED','already_present'=>true];
            $progress['results'][]=$result;$P::save($progressPath,$progress);$a['next_group']++;
            if($result['outcome']==='CONFIRMED')$a['confirmed'][$t]+=$n;else{$a['blocked'][$t]+=$n;$a['reasons'][$result['reason']]=($a['reasons'][$result['reason']]??0)+$n;}
            unset($action,$engine,$jobs,$a,$out['current_group']);$out['processing_seconds']+=round((hrtime(true)-$clock)/1e9,3);$save('ABSENT_GROUP_COMPLETE');
        }
    }while((hrtime(true)-$start)/1e9<$C::BUDGET);
    $save('CHECKPOINT');$done=true;echo "DEV_APPLY_IN_PROGRESS\n";
}catch(Throwable $e){
    $details=class_exists('MigrationDevCompletion',false)?MigrationDevCompletion::errorDetails($e):['code'=>'DEV_APPLY_RUNTIME_ERROR','file'=>basename($e->getFile()),'line'=>$e->getLine()];
    if($active){$out['error']=$details;$out['database_writes_authorized']=false;try{$save($out['stage'],'ERROR');}catch(Throwable){}}
    $done=true;error_log('MIGRATION_DEV_APPLY '.$details['code']);echo 'DEV_APPLY_ERROR '.$details['code']."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
