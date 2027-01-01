<?php
declare(strict_types=1);
// No HTTP, no commands accepted from requests. Manual/private CLI only.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');
umask(0077);

/** Private own directories only; never change migration-data or the active run. */
function econDir(string $path): void {
    if(is_link($path))throw new DomainException('COVERAGE_PRIVATE_DIR');
    if(!is_dir($path)&&!mkdir($path,0700))throw new DomainException('COVERAGE_PRIVATE_DIR');
    if(realpath($path)!==$path||(fileperms($path)&0077)!==0)throw new DomainException('COVERAGE_PRIVATE_DIR');
}
function econWrite(string $path,array $data): void {
    if(is_link($path))throw new DomainException('COVERAGE_FILE');
    $tmp=$path.'.tmp.'.bin2hex(random_bytes(6));
    try{
        $json=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if(file_put_contents($tmp,$json,LOCK_EX)!==strlen($json)||!chmod($tmp,0600)||!rename($tmp,$path))
            throw new DomainException('COVERAGE_FILE');
    }finally{if(is_file($tmp))unlink($tmp);}
}
function econRead(string $path,int $limit=33554432): array {
    if(!is_file($path)||is_link($path)||filesize($path)>$limit)throw new DomainException('COVERAGE_FILE');
    $v=json_decode(file_get_contents($path),true,64,JSON_THROW_ON_ERROR);
    if(!is_array($v))throw new DomainException('COVERAGE_FILE');
    return $v;
}
function econCode(Throwable $e): string {
    if($e instanceof DomainException&&preg_match('/^[A-Z0-9_]{2,100}$/D',$e->getMessage()))return $e->getMessage();
    if($e instanceof PDOException)return 'PDO_'.(int)($e->errorInfo[1]??0);
    return 'COVERAGE_UNEXPECTED_ERROR';
}
/** Existing native read-only observers. Keep production and DEV connections separate. */
function econConnections(string $pay,array $cfg): array {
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
        [$raw,$pins]=MigrationCoverageSupport::connect($engine,$runtime,$cfg,'LEGACY');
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

function econText(string $path,string $content):void{
    if(is_link($path))throw new DomainException('ECON_FILE');
    $tmp=$path.'.tmp.'.bin2hex(random_bytes(6));
    try{
        if(file_put_contents($tmp,$content,LOCK_EX)!==strlen($content)||!chmod($tmp,0600)||!rename($tmp,$path))
            throw new DomainException('ECON_FILE');
    }finally{if(is_file($tmp))unlink($tmp);}
}
function econPrivateBytes(string $path,int $limit,string $sha):string{
    MigrationEconomic::check(MigrationEconomic::hex($sha)&&is_file($path)&&!is_link($path)&&realpath($path)===$path
        &&(fileperms($path)&0077)===0&&filesize($path)<=$limit,'ECON_PRIVATE_EVIDENCE');
    $b=file_get_contents($path);MigrationEconomic::check(is_string($b)&&hash_equals($sha,hash('sha256',$b)),'ECON_EVIDENCE_HASH');return $b;
}
/** Optional, only for reviewed PROD candidates, never for a live census.
 * Verifies the settled prior audit and the seven content-addressed plan indexes. */
function econPrior(string $pay,array $cfg,array &$s):void{
    if($cfg['environment']!=='production'||!$s['review_total'])return;
    $old=$pay.'/private/migration';
    $file=$old.'/lots/final-sif-audit.local.php';MigrationLiveAnalysis::sourceConfigPrivate($file);$a=require $file;
    MigrationEconomic::check(is_array($a)&&MigrationLiveAnalysis::validRun($a['run']??null)&&count($a['plans']??[])===7,'ECON_SEVEN_PLANS');
    $reportPath=$pay.'/private/migration-data/final-sif-audit/'.$a['run'].'/report.json';
    $report=json_decode(econPrivateBytes($reportPath,16777216,$cfg['audit_report_sha256']),true,64,JSON_THROW_ON_ERROR);
    MigrationEconomic::check(($report['format']??null)==='PROD_SIF_FINAL_RECONCILIATION_V1'&&($report['run']??null)===$a['run']
        &&($report['status']??null)==='FINISHED'&&($report['stable_two_passes']??null)===true
        &&($report['plan_chain_complete']??null)===true&&array_column($report['plans']??[],'hash')===$a['plans'],'ECON_FINAL_AUDIT_REQUIRED');
    if($s['prior_plans_verified']){
        MigrationEconomic::check($s['prior_plan_hashes']===$a['plans'],'ECON_PLAN_CHANGED');return;
    }
    require_once $old.'/lots/final-sif-audit.php';
    $file=$old.'/produccio/config.php';MigrationLiveAnalysis::sourceConfigPrivate($file);$engine=require $file;
    $dir=$engine['private']??null;
    MigrationEconomic::check(is_string($dir)&&realpath($dir)===$dir&&!is_link($dir)&&(fileperms($dir)&0077)===0&&str_starts_with($dir,$pay.'/private/'),'ECON_PLAN_PRIVATE');
    [$plans,$manifests]=FinalSifAudit::plans($dir,$a['plans'],$a['document_snapshot'],$engine['pins']['gestio']['server']);
    $all=[];
    foreach($plans as $plan){
        $p=FinalSifAudit::artifact($dir,$plan['hash']);
        $idx=FinalSifAudit::artifact($dir,$p['fingerprint_index'],33554432);
        MigrationEconomic::check(count($idx)===$plan['count']&&!array_intersect_key($all,$idx),'ECON_PRIOR_PLAN_OVERLAP');
        foreach($idx as $k=>$h){
            MigrationEconomic::check(is_string($k)&&MigrationEconomic::hex($h),'ECON_PLAN_INDEX');$all[$k]=$h;
            if(str_starts_with($k,'PRICE:')||preg_match('/^EVENT:(CHARGE|REFUND):(.+)$/D',$k,$m)){
                $s['seen']['key'][$k]=true;
                if(isset($m[2])){
                    // Conservative cross-method comparison: a prior index does not expose the payment method.
                    $s['seen']['receipt'][MigrationEconomic::ref('TRANSFERENCIA',$m[2])]=true;
                    $s['seen']['raw_ref'][MigrationEconomic::ref('TRANSFERENCIA',$m[2])]=true;
                    if(preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$m[2])&&ltrim($m[2],'0')!=='')
                        $s['seen']['receipt'][MigrationEconomic::ref('REDSYS',$m[2])]=true;
                }
            }
            unset($m);
        }
    }
    $s['prior_plans_verified']=true;$s['prior_plan_hashes']=$a['plans'];$s['audit_stability_verified']=true;
}
function econReport(array $s,string $status,?string $code=null):array{
    return ['format'=>MigrationEconomic::FORMAT,'run'=>$s['run'],'environment'=>$s['environment'],'status'=>$status,'code'=>$code,
        'go'=>'NO_GO','apply_authorized'=>false,'database_writes'=>0,'flags_changed'=>0,'credit_balance'=>'DEFERRED_NO_BACKFILL',
        'phase'=>$s['phase'],'steps'=>$s['steps'],'source_max_id'=>$s['upper'],'payment_max_id'=>$s['payment_upper'],
        'allocation_max_id'=>$s['allocation_upper'],'counts'=>$s['counts'],'projection_targets'=>count(MigrationEconomicProjection::targets()),
        'projection_observed'=>count($s['projections']),'review_total'=>$s['review_total'],'review_examined'=>$s['review_index'],
        'candidate_count'=>count($s['decision_candidates']),'before_owner_candidate_count'=>$s['counts']['BEFORE_OWNER_CANDIDATE']??0,'fund_partition_candidate_count'=>$s['counts']['FUND_PARTITION_OWNER_CANDIDATE']??0,
        'prior_plans_verified'=>$s['prior_plans_verified'],'audit_stability_verified'=>$s['audit_stability_verified'],'original_evidence'=>'HUMAN_REVIEW_NOT_BANK_AUTHENTICATION',
        'snapshot'=>'BOUNDED_READ_ONLY_PER_TICK_NOT_GLOBAL_SNAPSHOT','updated_at'=>gmdate('c')];
}
function econRun():int{
    $pay=dirname(__DIR__,2);$base=$pay.'/private/migration-economics-data';$old=$pay.'/private/migration';
    $cov=$pay.'/private/migration-coverage';$lock=null;$raw=[];$root=null;$s=null;$stage='BOOT';$active=false;$done=false;
    register_shutdown_function(static function()use(&$done,&$active,&$stage,$base):void{
        if($active&&!$done)try{econWrite($base.'/boot-report.json',['status'=>'ERROR','stage'=>$stage,'code'=>'ECON_EARLY_EXIT','updated_at'=>gmdate('c')]);}catch(Throwable){}
    });
    try{
        econDir($base);if(is_link($base.'/lock'))throw new DomainException('ECON_LOCK');
        $lock=fopen($base.'/lock','c');if(!is_resource($lock))throw new DomainException('ECON_LOCK');
        if(!flock($lock,LOCK_EX|LOCK_NB)){echo "ECON_BUSY\n";return 0;}$active=true;
        econWrite($base.'/boot-report.json',['status'=>'RUNNING','stage'=>$stage,'updated_at'=>gmdate('c')]);
        $stage='DEPENDENCIES';
        require_once $old.'/lots/analysis-db.php';require_once $old.'/lots/initial-source.php';
        require_once $cov.'/audit-support.php';require_once $cov.'/coverage.php';
        require_once __DIR__.'/economic.php';require_once __DIR__.'/projection.php';require_once __DIR__.'/runtime.php';
        $stage='CONFIG';$file=__DIR__.'/economics.local.php';MigrationLiveAnalysis::sourceConfigPrivate($file);$cfg=require $file;
        MigrationCoverage::check(is_array($cfg),'ECON_CONFIG');MigrationCoverage::cfg($cfg);
        MigrationEconomic::check($cfg['passes']===1&&array_key_exists('review_sha256',$cfg)
            &&($cfg['review_sha256']===''||MigrationEconomic::hex($cfg['review_sha256']))
            &&array_key_exists('audit_report_sha256',$cfg)&&($cfg['audit_report_sha256']===''||MigrationEconomic::hex($cfg['audit_report_sha256']))
            &&($cfg['environment']!=='production'||$cfg['review_sha256']===''||MigrationEconomic::hex($cfg['audit_report_sha256'])),'ECON_CONFIG');
        $root=$base.'/'.$cfg['run'];econDir($root);$reviews=[];
        if($cfg['review_sha256']!==''){
            foreach(['proofs','originals'] as $name)econDir($root.'/'.$name);
            $reviews=json_decode(econPrivateBytes($root.'/reviews.json',65536,$cfg['review_sha256']),true,64,JSON_THROW_ON_ERROR);
            MigrationEconomic::check(is_array($reviews)&&array_is_list($reviews)&&count($reviews)<=MigrationEconomic::MAX_REVIEWS,'ECON_REVIEW_LIST');
            foreach($reviews as $h)MigrationEconomic::check(MigrationEconomic::hex($h),'ECON_REVIEW_LIST');
            MigrationEconomic::check(count(array_unique($reviews))===count($reviews),'ECON_DUPLICATE_PROOF');
        }
        $mapPath=$old.'/incremental-dev/panell/mapa.json';$spec=MigrationCoverageSupport::map(file_get_contents($mapPath));$hashes=[];
        foreach([__FILE__,__DIR__.'/economic.php',__DIR__.'/projection.php',__DIR__.'/runtime.php',$cov.'/coverage.php',$cov.'/audit-support.php',
            $old.'/lots/analysis-core.php',$old.'/lots/analysis-db.php',$old.'/lots/initial-source.php',$mapPath,
            $pay.'/src/Service/HistoricalReceiptExactPartition.php',$pay.'/src/Service/ManualLinkedSettlementPolicy.php',$pay.'/src/Repository/HistoricalFundFiscalLinkRepository.php'] as $path){
            MigrationEconomic::check(is_file($path)&&!is_link($path),'ECON_DEPENDENCY');$hashes[basename($path)]=hash_file('sha256',$path);
        }
        if($cfg['environment']==='production'&&$reviews)foreach([$old.'/lots/final-sif-audit.php',$old.'/lots/document-plan.php',
            $old.'/lots/pending-issue.php',$old.'/produccio/jobs.php',$old.'/incremental-dev/panell/base.php'] as $path){
            MigrationEconomic::check(is_file($path)&&!is_link($path),'ECON_AUDIT_DEPENDENCY');$hashes[basename($path)]=hash_file('sha256',$path);
        }
        $binding=MigrationEconomic::hash([$cfg['run'],$cfg['environment'],$hashes,$cfg['review_sha256'],$cfg['audit_report_sha256']]);$statePath=$root.'/state.json';
        $s=is_file($statePath)?econRead($statePath,67108864):null;
        if($s!==null)MigrationEconomic::check($s['binding']===$binding&&$s['environment']===$cfg['environment']&&$s['run']===$cfg['run'],'ECON_NEW_RUN_REQUIRED');
        if($s===null||$s['phase']!=='FINISHED'){
            $stage='CONNECTIONS';[$db,$pins,$raw]=econConnections($pay,$cfg);
            $stage='STRUCTURE';$meta=MigrationCoverage::observeStructure($db);
            $scope=['GESTIO'=>['factures','inscripcions'],'WEB'=>['prisma_migration_v3','inscripcions','prisma_web_origin','curs','packs','respGrups','promocions','descomptes',...array_keys(MigrationEconomicProjection::WEB)],
                'SIF'=>['prisma_migration_v3','factura','factura_linia','fact_rels','historical_invoice_legacy_coverage','payment_transaction','payment_allocation','enrollment_fund_movement',
                    'payment_external_receipt_claim','redsys_payment_intent','redsys_notifications','factura_rectificacio','credit_balance','uc090_family_payer_lot_reservation','enrollment_fund_movement_provenance',...array_keys(MigrationEconomicProjection::SIF)]];
            $m=[];foreach($scope as $role=>$tables)foreach($tables as $t)$m[$role][$t]=$meta[$role][$t]??null;
            $schema=MigrationEconomic::hash($m);
            $clocks=[];foreach($db as $role=>$d)$clocks[$role]=MigrationEconomic::read($d,'SELECT @@session.time_zone AS clock')[0]['clock'];
            if($s===null){
                $upper=static fn(PDO $d,string $t,string $id):int=>(int)MigrationEconomic::read($d,'SELECT COALESCE(MAX('.MigrationCoverage::id($id).'),0) AS n FROM '.MigrationCoverage::id($t))[0]['n'];
                $s=['binding'=>$binding,'run'=>$cfg['run'],'environment'=>$cfg['environment'],'pins'=>$pins,'schema'=>$schema,'clocks'=>$clocks,
                    'prior_plans_verified'=>false,'prior_plan_hashes'=>[],'audit_stability_verified'=>false,'phase'=>'CENSUS','cursor'=>0,'upper'=>$upper($db['GESTIO'],'factures','id'),'steps'=>0,
                    'payment_cursor'=>0,'payment_upper'=>$upper($db['SIF'],'payment_transaction','ID'),'allocation_cursor'=>0,
                    'allocation_upper'=>$upper($db['SIF'],'payment_allocation','ID'),'before_ids'=>[],'before_index'=>0,
                    'projection_index'=>0,'review_index'=>0,'review_total'=>count($reviews),'counts'=>[],
                    'receipt_review'=>[],'payment_issues'=>[],'orphan_allocations'=>[],'owner_candidates'=>[],
                    'decision_candidates'=>[],'review_issues'=>[],'seen'=>[],'taken'=>[],'projections'=>[]];
            }
            MigrationEconomic::check($s['pins']===$pins&&$s['schema']===$schema&&$s['clocks']===$clocks,'ECON_PIN_OR_SCHEMA_CHANGED');
            $stage='OBSERVE';$start=microtime(true);$steps=0;
            while($s['phase']!=='FINISHED'&&$steps<$cfg['max_steps']&&microtime(true)-$start<$cfg['budget_seconds']){
                if($s['phase']==='REVIEW')econPrior($pay,$cfg,$s);
                MigrationEconomicRuntime::step($db,$meta,$spec,$s,$reviews,$root);$steps++;
            }
            econWrite($statePath,$s);
        }
        $stage='REPORT';$finished=$s['phase']==='FINISHED';$status=$finished?'FINISHED':'IN_PROGRESS';
        if($finished){
            $header=['format'=>MigrationEconomic::FORMAT,'environment'=>$s['environment'],'run'=>$s['run'],'go'=>'NO_GO','apply_authorized'=>false,
                'prior_plans_verified'=>$s['prior_plans_verified'],'fresh_recheck_required'=>true];
            econWrite($root.'/private-receipt-review.json',$header+['source_hints'=>$s['receipt_review'],'payment_issues'=>$s['payment_issues'],'orphan_allocations'=>$s['orphan_allocations']]);
            econWrite($root.'/private-owner-candidates.json',$header+['reconstruction_candidates'=>$s['owner_candidates'],'reviewed_decisions'=>$s['decision_candidates'],
                'rejected'=>$s['review_issues']]);
            econWrite($root.'/reconstruction-plan.json',$header+['tables'=>$s['projections']]);
        }
        econWrite($root.'/report.json',econReport($s,$status));
        econWrite($base.'/boot-report.json',['status'=>$status,'stage'=>$stage,'run'=>$cfg['run'],'updated_at'=>gmdate('c')]);
        echo $finished?"ECON_FINISHED\n":"ECON_IN_PROGRESS\n";return 0;
    }catch(Throwable $e){
        $code=econCode($e);
        if($active)try{
            econWrite($base.'/boot-report.json',['status'=>'ERROR','stage'=>$stage,'code'=>$code,'updated_at'=>gmdate('c')]);
            if($root)econWrite($root.'/report.json',$s&&class_exists('MigrationEconomic')?econReport($s,'ERROR',$code):
                ['format'=>'PRISMA_MIGRATION_ECONOMIC_V1','status'=>'ERROR','code'=>$code,'go'=>'NO_GO','database_writes'=>0]);
        }catch(Throwable){}
        error_log('MIGRATION_ECONOMICS '.$stage.' '.$code);echo 'ECON_ERROR '.$code."\n";return 1;
    }finally{
        $done=true;foreach($raw as $d)if($d instanceof PDO&&$d->inTransaction())$d->rollBack();
        if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}
    }
}
exit(econRun());
