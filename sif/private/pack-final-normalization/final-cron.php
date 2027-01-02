<?php
declare(strict_types=1);
// Optional, independent private CLI. No automatic registration, no public route.
if(PHP_SAPI!=='cli'||$argc!==1||realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__))exit(1);
ini_set('display_errors','0');umask(0077);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
$lots=dirname(__DIR__).'/migration/lots';
require_once $lots.'/preparation.php';
require_once $lots.'/final-sif-audit.php';
require_once __DIR__.'/executor.php';
$lock=null;$db=[];$writers=[];$root=null;
try{
    $pay=dirname(__DIR__,2);require_once $pay.'/config/load-runtime-secrets.php';require_once $pay.'/src/autoload.php';
    $cfg=__DIR__.'/final.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;
    PackFinalPlan::check(is_array($c)&&MigrationLiveAnalysis::validRun($c['run']??null)&&MigrationLiveAnalysis::validRun($c['preview_run']??null)
        &&MigrationInitialSource::hex($c['preview_report_sha256']??null)&&in_array($c['mode']??null,['PREPARE','APPLY','RECONCILE'],true)
        &&is_array($c['fees']??null)&&is_array($c['ca']??null),'FINAL_CONFIG');
    $mode=$c['mode'];$scope=PackFinalPlan::scopeMode($c);PackFinalPlan::productionScope($scope,$mode);$op=$scope===PackFinalPlan::OPERATIONAL;
    PackFinalPlan::check(!$op||!$c['fees'],'OPERATIONAL_PACK_FEES');
    $prod=dirname($lots).'/produccio/config.php';MigrationLiveAnalysis::sourceConfigPrivate($prod);$engine=require $prod;$runtime=require $pay.'/config/sif.php';
    PackFinalPlan::check(getenv('SIF_ENV')==='production'&&($runtime['env']??null)==='production'&&($engine['sif_root']??null)===$pay,'PROD_ONLY');
    $base=$pay.'/private/migration-data/pack-final-normalization';MigrationPreparation::privateDir($base);
    $root=$base.'/'.$c['run'];MigrationPreparation::privateDir($root);
    $preview=$base.'/'.$c['preview_run'];
    PackFinalPlan::check($root!==$preview,'FINAL_RUN_MUST_DIFFER');
    $privateRead=static function(string $p,string $hash):array{
        PackFinalPlan::check(is_file($p)&&!is_link($p)&&realpath($p)===$p&&(fileperms($p)&0077)===0&&filesize($p)<=33554432,'PRIVATE_ARTIFACT_PATH');
        $b=file_get_contents($p);PackFinalPlan::check(is_string($b)&&hash_equals($hash,hash('sha256',$b)),'PRIVATE_ARTIFACT_HASH');
        return json_decode($b,true,512,JSON_THROW_ON_ERROR);
    };
    $report=$privateRead($preview.'/report.json',$c['preview_report_sha256']);
    PackFinalPlan::check($report['run']===$c['preview_run']&&PackFinalPlan::scopeMode($report)===$scope,'PREVIEW_RUN');
    PackFinalPlan::check(($report['version']??null)===PackFinalPlan::VERSION,'PACK_PREVIEW_NEW_VERSION_REQUIRED');
    if($op)PackFinalPlan::check(($report['audit_run']??null)===''&&($report['audit_report_sha256']??null)==='','OPERATIONAL_PACK_AUDIT_SCOPE');
    else{
        PackFinalPlan::check(MigrationLiveAnalysis::validRun($report['audit_run']??null)&&MigrationInitialSource::hex($report['audit_report_sha256']??null),'PREVIEW_RUN');
        $ar=$privateRead($pay.'/private/migration-data/final-sif-audit/'.$report['audit_run'].'/report.json',$report['audit_report_sha256']);
        PackFinalPlan::audit($ar,FinalSifAudit::PLAN_COUNT);
        PackFinalPlan::check(($ar['run']??null)===$report['audit_run'],'AUDIT_RUN');
    }
    PackFinalPlan::check(!is_link($base.'/lock'),'LOCK_PATH');$lock=fopen($base.'/lock','c');PackFinalPlan::check(is_resource($lock)&&flock($lock,LOCK_EX|LOCK_NB),'PACK_FINAL_BUSY');
    $rows=PackFinalExecutor::previewRows($preview,$report);
    $spec=FinalSifAudit::map(file_get_contents(dirname($lots).'/incremental-dev/panell/mapa.json'));$cols=$spec['cols'];
    [$db,$pins]=FinalSifAuditCron::connect($engine,$runtime,$c,'LEGACY');
    $files=[__FILE__,__DIR__.'/executor.php',__DIR__.'/reconcile.php',__DIR__.'/plan.php',__DIR__.'/reader.php',dirname(__DIR__).'/checkout-release/inc/PackEnrollmentMoneyAllocator.php',
        $pay.'/src/Repository/EnrollmentFundMovementRepository.php',$pay.'/src/Repository/StudentEconomicReadRepository.php',$pay.'/src/Service/AcademicNoticePaymentRead.php',
        $pay.'/src/Service/TransitionalEnrollmentPaymentProjection.php',$pay.'/src/Service/SensitiveDiscountPaymentFence.php'];
    $binding=PackFinalPlan::hash([$scope,$c['run'],$c['preview_report_sha256'],$c['fees'],$pins,array_map(static fn($f)=>hash_file('sha256',$f),$files)]);
    $planFile=$root.'/execution-plan.json';
    if($mode==='PREPARE'){
        if(is_file($planFile)){
            $sealed=MigrationPreparation::read($planFile,33554432);
            PackFinalPlan::check($sealed['binding']===$binding,'EXECUTION_PLAN_BINDING_CHANGED');
            MigrationLiveAnalysis::atomic($root.'/prepare-report.json',['status'=>'SEALED','run'=>$c['run'],'environment'=>'production','scope'=>$scope,'preview_run'=>$c['preview_run'],'plan_sha256'=>hash_file('sha256',$planFile),
                'counts'=>array_count_values(array_column($sealed['cases'],'status')),'reasons'=>array_count_values(array_filter(array_column($sealed['cases'],'reason'),'is_string')),'processed'=>count($sealed['cases']),'total'=>count($rows),'database_writes'=>0,'apply_authorized'=>false,'go'=>'NO_GO']);
            echo "PACK_EXECUTION_PLAN_SEALED\n";exit;
        }
        $p=$root.'/prepare-state.json';$state=is_file($p)?MigrationPreparation::read($p,33554432):['binding'=>$binding,'cases'=>[]];
        PackFinalPlan::check($state['binding']===$binding&&count($state['cases'])<=count($rows),'PREPARE_BINDING_CHANGED');
        $start=microtime(true);$n=count($state['cases']);
        while($n<count($rows)){
            $state['cases'][]=PackFinalExecutor::compile($db,$rows[$n++],$c['fees'],$cols,$op);
            if(microtime(true)-$start>=10)break;
        }
        MigrationLiveAnalysis::atomic($p,$state);
        if($n===count($rows)){
            $plan=['format'=>PackFinalExecutor::FORMAT,'scope'=>$scope,'binding'=>$binding,'preview_sha256'=>$c['preview_report_sha256'],'cases'=>$state['cases'],
                'no_idpag'=>$report['no_idpag'],'database_writes'=>0,'apply_authorized'=>false];
            MigrationLiveAnalysis::atomic($planFile,$plan);
            $counts=array_count_values(array_column($state['cases'],'status'));
            MigrationLiveAnalysis::atomic($root.'/prepare-report.json',['status'=>'SEALED','run'=>$c['run'],'environment'=>'production','scope'=>$scope,'preview_run'=>$c['preview_run'],'plan_sha256'=>hash_file('sha256',$planFile),'counts'=>$counts,'reasons'=>array_count_values(array_filter(array_column($state['cases'],'reason'),'is_string')),'processed'=>$n,'total'=>count($rows),'database_writes'=>0,'apply_authorized'=>false,'go'=>'NO_GO']);
            echo "PACK_EXECUTION_PLAN_SEALED\n";
        }else {
            MigrationLiveAnalysis::atomic($root.'/prepare-report.json',['status'=>'IN_PROGRESS','run'=>$c['run'],'environment'=>'production',
                'scope'=>$scope,'preview_run'=>$c['preview_run'],'counts'=>array_count_values(array_column($state['cases'],'status')),'reasons'=>array_count_values(array_filter(array_column($state['cases'],'reason'),'is_string')),
                'processed'=>$n,'total'=>count($rows),'database_writes'=>0,'apply_authorized'=>false,'go'=>'NO_GO']);
            echo "PACK_EXECUTION_PREPARE_IN_PROGRESS\n";
        }
        exit;
    }
    PackFinalPlan::check(MigrationInitialSource::hex($c['execution_plan_sha256']??null),'EXECUTION_PLAN_SHA_REQUIRED');
    $sha=$c['execution_plan_sha256'];$plan=$privateRead($planFile,$sha);
    PackFinalPlan::check($plan['format']===PackFinalExecutor::FORMAT&&$plan['binding']===$binding&&$plan['preview_sha256']===$c['preview_report_sha256']
        &&count($plan['cases'])===count($rows),'EXECUTION_PLAN_BINDING_CHANGED');
    PackFinalExecutor::assertCensus($db,$rows,$plan['no_idpag'],$op);
    PackFinalPlan::check(PackFinalPlan::scopeMode($plan)===$scope,'EXECUTION_PLAN_SCOPE');
    $ready=array_values(array_filter($plan['cases'],static fn($r)=>$r['status']==='READY'));
    $deferred=array_values(array_filter($plan['cases'],static fn($r)=>in_array($r['status'],['DEFERRED_HISTORICAL_MEMBERS','DEFERRED_INACTIVE_PACK'],true)));
    $review=array_values(array_filter($plan['cases'],static fn($r)=>!in_array($r['status'],['READY','PRESERVE_HISTORY','EXCLUDED_DUPLICATES','ALREADY_NORMALIZED','DEFERRED_HISTORICAL_MEMBERS','DEFERRED_INACTIVE_PACK'],true)));
    if($mode==='APPLY'){
        PackFinalPlan::check(count($ready)>0,'PACK_ZERO_READY_CASES');
        // Separate explicit approval (NOT a runtime flag). A sealed plan
        // alone never grants writing, and review cases are never written.
        $permit=__DIR__.'/apply.local.php';MigrationLiveAnalysis::sourceConfigPrivate($permit);$a=require $permit;
        PackFinalPlan::check(is_array($a)&&($a['plan_sha256']??null)===$sha&&($a['run']??null)===$c['run']
            &&is_string($a['approved_by']??null)&&trim($a['approved_by'])!==''&&is_string($a['freeze_evidence']??null)&&trim($a['freeze_evidence'])!==''
            &&is_int($a['expires']??null)&&$a['expires']>time()&&$a['expires']<=time()+86400
            &&($a['writers_stopped']??null)===true
            &&($op?(is_string($a['operational_review_evidence']??null)&&trim($a['operational_review_evidence'])!==''&&is_string($a['backup_evidence']??null)&&trim($a['backup_evidence'])!==''):(is_string($a['audit_review_evidence']??null)&&trim($a['audit_review_evidence'])!==''))&&($a['approved_transfer_count']??null)===array_sum(array_map(static fn($r)=>count($r['transfers']),$ready))
            &&($a['approved_case_count']??null)===count($ready),'EXPLICIT_CUTOVER_APPROVAL_REQUIRED');
        if($op)foreach($ready as $case)PackFinalPlan::check(PackFinalPlan::activeOnly($case)&&$case['totals']['before_pagament_cents']===0&&$case['totals']['proposed_pagament_cents']===0&&$case['totals']['fees_cents']===0&&!$case['transfers'],'OPERATIONAL_PACK_WRITER_SCOPE');
        // Lock the same namespaces as the old migrator, without changing its
        // config, flags, journal or code. GESTIO remains an actual read-only PDO.
        foreach(['web','factures'] as $name){
            $db[$name]->rollBack();$pin=$engine['pins'][$name];$schema=$pin['schema']??$name;
            $raw=$name==='factures'?$runtime['db']:$engine['connections'][$name];
            $d=MigrationAnalysisDb::connect(array_intersect_key($raw,array_flip(['dsn','user','password'])),$schema,$c['ca'][$name]??'',true);
            $writers[$name]=$d;
            MigrationInitialSource::prepareSession($d);
            $id=$d->query('SELECT DATABASE() db,@@server_uuid AS server,CURRENT_USER() account')->fetch(PDO::FETCH_ASSOC);
            PackFinalPlan::check($id['db']===$schema&&$id['server']===$pin['server']&&$id['account']===$pin['account'],'WRITER_PIN_CHANGED');
            $q=$d->prepare('SELECT GET_LOCK(?,0)');$q->execute(['prisma.migration.prod.'.$name]);
            PackFinalPlan::check((int)$q->fetchColumn()===1,'ACTIVE_MIGRATOR_LOCK');
            $d->beginTransaction();$db[$name]=$d;
            $tables=$name==='web'?['inscripcions','pack_final_normalization_journal','prisma_web_origin']:['pack_final_normalization_journal','enrollment_fund_movement','enrollment_fund_movement_provenance'];
            foreach($tables as $t){
                $rowsEngine=PackFinalReconciliation::rows($d,'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]);
                PackFinalPlan::check(count($rowsEngine)===1&&strtoupper($rowsEngine[0]['ENGINE'])==='INNODB','NORMALIZATION_SCHEMA_NOT_READY');
            }
        }
        // One pack per invocation. Read journals to resume; no external
        // checkpoint can skip an unacknowledged case.
        $done=0;$applied=false;$next=null;
        foreach($ready as $case){
            $j=PackFinalExecutor::journal($db['factures'],$case['idpag']);
            if($j&&$j['state']==='ACK'){
                PackFinalExecutor::assertJournal($j,$sha,PackFinalPlan::hash($case),['ACK']);
                $webJournal=PackFinalExecutor::journal($db['web'],$case['idpag']);
                PackFinalPlan::check($webJournal!==null,'ACK_WITHOUT_WEB');
                PackFinalExecutor::assertJournal($webJournal,$sha,PackFinalPlan::hash($case),['WEB_APPLIED']);
                ++$done;continue;
            }
            $next=$case;break;
        }
        if($next!==null){if($op)PackFinalExecutor::operationalFence($db,$next);PackFinalExecutor::apply($db,$next,$cols,$sha);++$done;$applied=true;}
        MigrationLiveAnalysis::atomic($root.'/apply-report.json',['status'=>$done===count($ready)?'APPLY_COMPLETE_RECONCILE_REQUIRED':'IN_PROGRESS',
            'run'=>$c['run'],'environment'=>'production','scope'=>$scope,'plan_sha256'=>$sha,'acknowledged'=>$done,'ready'=>count($ready),'review'=>count($review),'deferred'=>count($deferred),'go'=>'NO_GO']);
        echo $applied?"PACK_FINAL_APPLIED_ONE\n":"PACK_FINAL_APPLY_COMPLETE\n";
    }else{
        // Observational reconciliation only, including immutable source claims
        // and SIF document/receipt hashes, in new read-only transactions.
        $p=$root.'/reconcile-state.json';$state=is_file($p)?MigrationPreparation::read($p,33554432):['sha'=>$sha,'cursor'=>0,'done'=>0,'find'=>[]];
        PackFinalPlan::check($state['sha']===$sha&&$state['cursor']<=count($ready),'RECONCILE_BINDING_CHANGED');
        $start=microtime(true);
        while($state['cursor']<count($ready)){
            $case=$ready[$state['cursor']];
            try{PackFinalExecutor::reconcile($db,$case,$cols,$sha);++$state['done'];}
            catch(DomainException $e){$state['find'][]=['idpag'=>$case['idpag'],'reason'=>$e->getMessage()];}
            ++$state['cursor'];if(microtime(true)-$start>=10)break;
        }
        MigrationLiveAnalysis::atomic($p,$state);
        $noKey=array_sum($plan['no_idpag']);
        $status=$state['cursor']<count($ready)?'IN_PROGRESS':(!$state['find']&&!$review&&!$noKey?'RECONCILED':'REVIEW_REQUIRED');
        MigrationLiveAnalysis::atomic($root.'/reconciliation-report.json',['status'=>$status,'run'=>$c['run'],'environment'=>'production','scope'=>$scope,'plan_sha256'=>$sha,'reconciled'=>$state['done'],'processed'=>$state['cursor'],'ready'=>count($ready),
            'review_cases'=>$review,'deferred_cases'=>$deferred,'findings'=>$state['find'],'missing_idpag'=>$noKey,'database_writes'=>0,'go'=>'NO_GO']);
        echo "PACK_FINAL_RECONCILIATION_".$status."\n";
    }
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]{2,100}$/D',$e->getMessage())?$e->getMessage():'PACK_FINAL_RUNTIME_ERROR';
    error_log('PACK_FINAL_EXECUTION '.$code);echo 'PACK_FINAL_EXECUTION_ERROR '.$code."\n";exit(1);
}finally{
    foreach(array_merge(array_values($db),array_values($writers)) as $d)if($d->inTransaction())$d->rollBack();
    if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}
}

