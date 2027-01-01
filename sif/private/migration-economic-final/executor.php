<?php
declare(strict_types=1);
final class EconomicFinalExecutor
{
    static function need(bool $ok,string $why):void{EconomicFinalBatch::need($ok,$why);}
    static function config(string $file):array{
        MigrationLiveAnalysis::sourceConfigPrivate($file);$a=require $file;self::need(is_array($a),'FINAL_CONFIG');return $a;
    }
    /** Read actual finished census; no connection and no business writes. */
    static function queue(string $pay,array $cfg,string $out):array{
        $root=$pay.'/private/migration-economics-data/'.$cfg['census_run'];EconomicFinalFiles::dir($root);
        $r=EconomicFinalFiles::json($root.'/report.json');$h=EconomicFinalFiles::json($root.'/private-receipt-review.json');
        $p=EconomicFinalFiles::json($root.'/reconstruction-plan.json');
        foreach([$r,$h,$p] as $a)self::need($a['format']===MigrationEconomic::FORMAT&&$a['environment']===$cfg['environment']&&$a['run']===$cfg['census_run']&&$a['apply_authorized']===false,'FINAL_CENSUS_BINDING');
        self::need($r['status']==='FINISHED'&&$r['phase']==='FINISHED'&&$r['database_writes']===0&&$r['flags_changed']===0,'FINAL_CENSUS_NOT_FINISHED');
        $index=[];
        $queue=EconomicFinalBatch::queue($h['source_hints'],$r['counts'],static function(array $page)use(&$index,$out,$cfg):void{
            $index[]=EconomicFinalFiles::save($out,['format'=>'PRISMA_HISTORIC_REVIEW_QUEUE_PAGE_V1','environment'=>$cfg['environment'],'census_run'=>$cfg['census_run'],'apply_authorized'=>false,'groups'=>$page]);
        });
        $matrix=EconomicFinalSchema::matrix($p['tables']);
        $mh=EconomicFinalFiles::save($out,['format'=>'PRISMA_HISTORIC_REBUILD_ROUTES_V1','apply_authorized'=>false,'tables'=>$matrix]);
        $routeCounts=[];foreach($matrix as $t)$routeCounts[$t['execution_route']]=($routeCounts[$t['execution_route']]??0)+1;
        $candidatePages=[];$candidateCounts=[];$candidateSource=null;
        if(file_exists($root.'/private-owner-candidates.json')||is_link($root.'/private-owner-candidates.json')){
            $owner=EconomicFinalFiles::json($root.'/private-owner-candidates.json',67108864);
            self::need($owner['format']===MigrationEconomic::FORMAT&&$owner['environment']===$cfg['environment']&&$owner['run']===$cfg['census_run']&&$owner['apply_authorized']===false,'FINAL_OWNER_CENSUS_BINDING');
            $candidateSource=hash_file('sha256',$root.'/private-owner-candidates.json');
            foreach(array_chunk(EconomicFinalReconstruction::candidateQueue($owner['reconstruction_candidates']),250) as $page){
                foreach($page as $r)$candidateCounts[$r['kind']]=($candidateCounts[$r['kind']]??0)+1;
                $candidatePages[]=EconomicFinalFiles::save($out,['format'=>'PRISMA_HISTORIC_RECONSTRUCTION_REVIEW_PAGE_V1','environment'=>$cfg['environment'],'census_run'=>$cfg['census_run'],'apply_authorized'=>false,'candidates'=>$page]);
            }
        }
        return ['format'=>'PRISMA_HISTORICAL_ECONOMIC_FINAL_V1','mode'=>'queue','status'=>'FINISHED','environment'=>$cfg['environment'],
            'census_run'=>$cfg['census_run'],'source_report_sha256'=>hash_file('sha256',$root.'/report.json'),
            'source_review_sha256'=>hash_file('sha256',$root.'/private-receipt-review.json'),'database_writes'=>0,'flags_changed'=>0,'apply_authorized'=>false,
            'counts'=>$r['counts'],'lanes'=>$queue['summary'],'review_pages'=>$index,'rebuild_matrix'=>$mh,'rebuild_routes'=>$routeCounts,'owner_candidate_source_sha256'=>$candidateSource,'owner_candidate_pages'=>$candidatePages,'owner_candidate_counts'=>$candidateCounts,'credit_balance'=>'DEFERRED','time'=>time()];
    }
    static function prior(string $pay,array $c,array $batch):array{
        $old=$pay.'/private/migration';$a=self::config($old.'/lots/final-sif-audit.local.php');
        $op=EconomicFinalBatch::operational($batch);
        self::need(MigrationLiveAnalysis::validRun($a['run']??null)&&is_array($a['plans']??null)
            &&($op?array_slice($batch['prior_plans'],0,min(count($a['plans']),count($batch['prior_plans'])))===array_slice($a['plans'],0,min(count($a['plans']),count($batch['prior_plans']))):$a['plans']===$batch['prior_plans']),'FINAL_PRIOR_CHAIN');
        if(!$op){
            $r=EconomicFinalFiles::json($pay.'/private/migration-data/final-sif-audit/'.$a['run'].'/report.json',16777216,$batch['audit_report']);
            self::need($r['format']==='PROD_SIF_FINAL_RECONCILIATION_V1'&&$r['run']===$a['run']&&$r['status']==='FINISHED'
                &&$r['stable_two_passes']===true&&$r['plan_chain_complete']===true&&array_column($r['plans'],'hash')===$a['plans'],'FINAL_STABLE_AUDIT_REQUIRED');
        }
        [$plans,$manifests]=FinalSifAudit::plans($c['private'],$batch['prior_plans'],$a['document_snapshot'],$c['pins']['gestio']['server']);
        $s=['keys'=>[],'seen'=>[],'taken'=>[],'date_parts'=>[],'environment'=>'production'];
        foreach($plans as $plan){
            $p=FinalSifAudit::artifact($c['private'],$plan['hash']);
            $idx=FinalSifAudit::artifact($c['private'],$p['fingerprint_index'],33554432);
            self::need(count($idx)===$plan['count']&&!array_intersect_key($s['keys'],$idx),'FINAL_PRIOR_INDEX_OVERLAP');
            foreach($idx as $k=>$h){
                self::need(is_string($k)&&MigrationEconomic::hex($h),'FINAL_PRIOR_INDEX');$s['keys'][$k]=true;
                if(preg_match('/^EVENT:(CHARGE|REFUND):(.+)$/D',$k,$m)){
                    $raw=MigrationEconomic::ref('TRANSFERENCIA',$m[2]);
                    $s['seen']['raw_ref'][$raw]=true;$s['seen']['receipt'][$raw]=true;
                    if(preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$m[2])&&ltrim($m[2],'0')!=='')
                        $s['seen']['receipt'][MigrationEconomic::ref('REDSYS',$m[2])]=true;
                }
            }
        }
        if($op)$s['priority_documents']=EconomicPriorityDocuments::select($c,$a,$batch,$manifests,$plans);
        return $s;
    }
    /** Bind installed code and all canonical writers used by this executor.
     * Hashes are calculated from bytes, not a configurable label. */
    static function code(string $pay):array{
        $local=['cron.php','private-files.php','batch.php','legacy-source.php','settlement.php','reconstruction.php','owners.php','executor.php','schema.php','priority-documents.php'];
        $files=array_map(fn($p)=>'private/migration-economic-final/'.$p,$local);
        foreach(['economic.php','runtime.php','projection.php'] as $p)$files[]='private/migration-economics/'.$p;
        foreach(['audit-support.php','coverage.php'] as $p)$files[]='private/migration-coverage/'.$p;
        foreach(['produccio/engine.php','produccio/core.php','produccio/jobs.php','produccio/bulk.php','lots/initial-source.php','lots/final-sif-audit.php','lots/document-plan.php','lots/pending-issue.php','lots/analysis-core.php','lots/analysis-db.php','incremental-dev/panell/base.php','incremental-dev/panell/sif.php','incremental-dev/panell/canvi.php','incremental-dev/panell/preus.php','incremental-dev/panell/runner.php','incremental-dev/panell/mapa.json'] as $p)$files[]='private/migration/'.$p;
        foreach(['Service/HistoricalReceiptExactPartition.php','Service/ManualLinkedSettlementPolicy.php','Repository/HistoricalFundFiscalLinkRepository.php','Repository/HistoricalFiscalLotProvenanceRepository.php','Repository/OperationLineInvoiceLinkRepository.php','Repository/TemporalCourseSnapshotPolicy.php','Repository/TemporalCourseStackedSnapshotPolicy.php','Exception/SifException.php','Service/PaymentService.php','Service/PaymentPayloadValidator.php','Service/PaymentSingleRecipientGuard.php','Service/SensitiveDiscountPaymentFence.php','Service/InvoicePaymentReservationGuard.php','Service/RedsysGiftPrincipalAccount.php','Repository/PaymentRepository.php','Repository/EnrollmentFundMovementRepository.php','Repository/InvoiceBeforePaymentCoverageRepository.php','Repository/OperationalEventRepository.php','Repository/SifAuditEventRepository.php','Domain/PaymentStatusCalculator.php','Domain/UuidGenerator.php','Database/TransactionRunner.php'] as $p)$files[]='src/'.$p;
        $h=[];foreach($files as $p){self::need(is_file($pay.'/'.$p)&&!is_link($pay.'/'.$p),'FINAL_WRITER_DEPENDENCY');$h[$p]=hash_file('sha256',$pay.'/'.$p);}return $h;
    }
    static function run(string $pay,array $cfg,string $out):array{
        self::need($cfg['environment']==='production','FINAL_PROD_ONLY');
        require_once $pay.'/config/load-runtime-secrets.php';
        self::need(getenv('SIF_ENV')==='production','FINAL_PROD_ONLY');
        $old=$pay.'/private/migration';require_once $old.'/produccio/engine.php';require_once $old.'/lots/final-sif-audit.php';
        $c=self::config($old.'/produccio/config.php');$c['migration_scope']='INITIAL_DOCUMENTS';$c['migration_document_clock']='LEGACY';
        self::need(($c['pins']['web']['schema']??'web')==='web','FINAL_WEB_PIN');
        self::need(realpath($c['sif_root'])===$pay&&($c['sif_root']===$pay)&&preg_match('/^[0-9a-f]{40}$/D',$c['release'])===1&&MigrationEconomic::hex($c['snapshot']),'FINAL_ENGINE_PIN');
        $dir=$c['private'];self::need(is_string($dir)&&str_starts_with($dir,$pay.'/private/'),'FINAL_PRIVATE_ROOT');EconomicFinalFiles::dir($dir);
        self::need(MigrationEconomic::hex($c['backup']??null),'FINAL_BACKUP_REQUIRED');
        $backup=EconomicFinalFiles::json($dir.'/'.$c['backup'],16777216,$c['backup']);prodFreeze($backup,$c);
        $bh=$cfg['review_batch_sha256'];$batch=EconomicFinalBatch::layout(EconomicFinalFiles::json($dir.'/'.$bh,65536,$bh));
        self::need($batch['snapshot']===$c['snapshot'],'FINAL_BATCH_SNAPSHOT');
        $s=self::prior($pay,$c,$batch);$proofs=[];$role=null;
        foreach($batch['reviewed_proofs'] as $h){
            $p=EconomicFinalBatch::proof(EconomicFinalFiles::json($dir.'/'.$h,1048576,$h),$h);
            $original=EconomicFinalFiles::bytes($dir.'/'.$p['original_artifact'],33554432,$p['original_artifact']);if(EconomicLegacySource::isProof($p))EconomicLegacySource::artifact($p,$original);
            $r=EconomicFinalOwners::type($p);self::need($role===null||$role===$r,'FINAL_BATCH_ONE_DATABASE');$role=$r;
            if(in_array($p['decision']['kind'],EconomicFinalReconstruction::KINDS,true))self::need(count($batch['reviewed_proofs'])===1,'FINAL_REBUILD_SINGLE_PROOF');
            if(EconomicFinalBatch::operational($batch))EconomicPriorityDocuments::proofScope($p,count($batch['prior_plans']));
            $proofs[$h]=$p;
        }
        $plan=prodHash(['economic-final-v1',$bh,$c['pins'],$c['release'],$c['snapshot'],$c['backup'],$role,self::code($pay)]);
        $apply=$cfg['operation']==='APPLY';$verify=$cfg['operation']==='VERIFY';$prior=null;
        if($apply||$verify){
            $h=$cfg['preview_sha256'];$prior=EconomicFinalFiles::json($out.'/'.$h,16777216,$h);
            if($apply)prodApproval($prior,$plan);else self::need($prior['mode']==='preview'&&hash_equals($plan,$prior['plan']),'FINAL_VERIFY_BINDING');
            self::need($prior['status']==='FINISHED'&&$prior['role']===$role&&$prior['batch']===$bh&&$prior['apply_authorized']===false&&count($prior['results'])===count($proofs),'FINAL_PREVIEW_REQUIRED');
        }
        $db=prodConnections($c);$target=$db[$role];$sif=$db['factures'];$src=$db['gestio'];$web=$db['web'];
        $logical=['GESTIO'=>$src,'WEB'=>$web,'SIF'=>$sif];$spec=MigrationCoverageSupport::map(file_get_contents($old.'/incremental-dev/panell/mapa.json'));
        $results=[];$prepared=[];$committed=false;$writes=0;$verified=0;
        try{
            // The canonical WEB bridge validates fiscal claims with locking SELECTs.
            // Start a transaction on all three dedicated connections; only the
            // selected destination may run a writer and only that connection commits.
            foreach($db as $d)$d->beginTransaction();
            $baseline=safety($sif);if($apply||$verify)self::need($baseline===$prior['safety'],'FINAL_FISCAL_DRIFT');
            if(EconomicFinalBatch::operational($batch)){
                EconomicPriorityDocuments::validate($pay,$c,$s['priority_documents'],$proofs,$logical);
                prodFreeze($backup,$c);
            }
            foreach($proofs as $h=>$p){
                prodFreeze($backup,$c);
                $rebuild=in_array($p['decision']['kind'],EconomicFinalReconstruction::KINDS,true);
                if($rebuild){
                    $e=EconomicFinalReconstruction::prepare($logical,$spec,$p,$h,EconomicFinalFiles::bytes($dir.'/'.$p['original_artifact'],33554432,$p['original_artifact']));
                    self::need(EconomicFinalBatch::role($e)===$role,'FINAL_BATCH_ROLE');
                    EconomicFinalBatch::reserve($e,$s);
                    $key=EconomicFinalBatch::eventKey($e);
                    if($verify){
                        $expected=$prior['results'][count($results)]??null;
                        self::need(is_array($expected)&&$expected['proof']===$h&&$expected['key']===$key&&$expected['body_hash']===$e['body_hash'],'FINAL_VERIFY_SOURCE_CHANGED');
                        if($e['existing'])$verified++;
                        $results[]=['proof'=>$h,'key'=>$key,'state'=>$e['existing']?'VERIFIED':'NOT_COMMITTED'];
                    }else{
                        $results[]=['proof'=>$h,'key'=>$key,'digest'=>prodHash($e),'body_hash'=>$e['body_hash'],'state'=>$e['existing']?'ALREADY_COVERED':'CHECKED'];
                        $prepared[]=[$e,null];
                    }
                    continue;
                }
                if($verify){
                    $expected=$prior['results'][count($results)]??null;
                    self::need(is_array($expected)&&$expected['proof']===$h,'FINAL_VERIFY_PROOF');
                    $e=EconomicFinalOwners::committedJob($logical,$spec,$p,$h,$s);
                    self::need(EconomicFinalBatch::role($e)===$role&&EconomicFinalBatch::eventKey($e)===$expected['key'],'FINAL_VERIFY_KEY');
                    if($e['kind']==='BEFORE_PAYMENT'){
                        self::need($e['body_hash']===$expected['body_hash'],'FINAL_VERIFY_SOURCE_CHANGED');
                        $state=$e['existing']?'VERIFIED':'NOT_COMMITTED';
                    }else{
                        $j=prodJob($db,$e,null,true);verifyProofs($j,$dir);
                        $key=isset($j['event'])?hash('sha256',$j['event']['kind'].'|'.$j['event']['ref']):$j['id'];
                        $body=migrationBodyHash($j);self::need($body===$expected['body_hash'],'FINAL_VERIFY_SOURCE_CHANGED');
                        $ledger=rows($target,'SELECT body_hash,job_type,evidence,plan_hash FROM prisma_migration_v3 WHERE job_key=? FOR UPDATE',[$key]);
                        if(!$ledger)$state='NOT_COMMITTED';
                        else{
                            $row=$ledger[0];self::need(count($ledger)===1&&$row['body_hash']===$body&&$row['plan_hash']===$plan
                                &&$row['job_type']===($j['event']['kind']??$j['kind'])&&$row['evidence']===($j['event']['proof']??null),'FINAL_VERIFY_JOURNAL');
                            EconomicFinalOwners::verify($target,$web,$sif,$j);$state='VERIFIED';
                        }
                    }
                    if($state==='VERIFIED')$verified++;
                    $results[]=['proof'=>$h,'key'=>$expected['key'],'state'=>$state];continue;
                }
                $e=EconomicFinalOwners::prepare($logical,$spec,$p,$h,$s);
                self::need(EconomicFinalBatch::role($e)===$role,'FINAL_BATCH_ROLE');
                EconomicFinalBatch::reserve($e,$s);
                if($e['kind']==='BEFORE_PAYMENT'){
                    $j=null;$result=['proof'=>$h,'key'=>EconomicFinalBatch::eventKey($e),'digest'=>prodHash($e),'body_hash'=>$e['body_hash'],'state'=>$e['existing']?'ALREADY_COVERED':'CHECKED'];
                }else{
                    $j=prodJob($db,$e,null,true);
                    foreach($j['sources']??[] as $source)self::need(($e['invoice_digests'][(int)$source['id']]??null)===MigrationEconomic::hash($source),'FINAL_SOURCE_DRIFT');
                    verifyProofs($j,$dir);
                    // Do not silently adopt a legacy journal or a previously
                    // committed nonidentical batch. The private reconciliation
                    // report is required before re-planning a committed job.
                    $key=isset($j['event'])?hash('sha256',$j['event']['kind'].'|'.$j['event']['ref']):$j['id'];
                    self::need(!rows($target,'SELECT job_key FROM prisma_migration_v3 WHERE job_key=? OR evidence=? FOR UPDATE',[$key,$h]),'FINAL_JOURNAL_EXISTS_RECONCILE');
                    $state=migrationUnit($target,$src,$web,$sif,$j,[],false,$c['vault'],$plan,true);
                    self::need($state==='CHECKED','FINAL_PREVIEW_STATE');
                    $result=['proof'=>$h,'key'=>EconomicFinalBatch::eventKey($e),'digest'=>prodHash([$e,$j]),'body_hash'=>migrationBodyHash($j),'state'=>$state];
                }
                // Independent jobs only. REFUND input must refer to roots committed
                // by an earlier batch, not a guessed UUID from this batch.
                $results[]=$result;$prepared[]=[$e,$j];
            }
            if($apply){
                prodApproval($prior,$plan);self::need($results===$prior['results'],'FINAL_PREVIEW_CHANGED');
                foreach($prepared as [$e,$j]){
                    prodFreeze($backup,$c);prodApproval($prior,$plan);
                    if($j===null){
                        if(in_array($e['kind'],EconomicFinalReconstruction::KINDS,true)){
                            EconomicFinalReconstruction::apply($target,$e);
                            $proofHash=array_key_first($proofs);$proof=$proofs[$proofHash];
                            $post=EconomicFinalReconstruction::prepare($logical,$spec,$proof,$proofHash,EconomicFinalFiles::bytes($dir.'/'.$proof['original_artifact'],33554432,$proof['original_artifact']));
                            self::need($post['existing']&&$post['body_hash']===$e['body_hash'],'FINAL_REBUILD_POST');
                        }else EconomicFinalOwners::before($target,$e,true);
                        if(!$e['existing'])$writes++;
                    }
                    else{
                        verifyProofs($j,$dir);
                        self::need(migrationUnit($target,$src,$web,$sif,$j,[],true,$c['vault'],$plan,true)==='COMMITTED','FINAL_COMMIT_STATE');
                        EconomicFinalOwners::post($target,$j);$writes++;
                    }
                    self::need($target->inTransaction()&&safety($sif)===$baseline,'FINAL_FISCAL_DRIFT');
                }
                prodFreeze($backup,$c);prodApproval($prior,$plan);
                self::need(safety($sif)===$baseline,'FINAL_FISCAL_DRIFT');
                $target->commit();$committed=true;
            }
        }finally{
            foreach($db as $d)if($d->inTransaction())$d->rollBack();
        }
        return ['format'=>'PRISMA_HISTORICAL_ECONOMIC_FINAL_V1','mode'=>$apply?'apply':($verify?'verify':'preview'),'status'=>$verify&&$verified!==count($proofs)?'REVIEW_REQUIRED':'FINISHED',
            'environment'=>'production','scope'=>EconomicFinalBatch::operational($batch)?'OPERATIONAL':'HISTORICAL','role'=>$role,'batch'=>$bh,'plan'=>$plan,'time'=>time(),'results'=>$results,'safety'=>$baseline,
            'committed'=>$committed,'committed_jobs'=>$writes,'verified_jobs'=>$verified,'database_writes'=>$apply?'CANONICAL_WRITER_JOBS_ONLY':0,'flags_changed'=>0,
            'apply_authorized'=>false,'credit_balance'=>'DEFERRED','backup_policy'=>'BACKUP_VERIFIED'];
    }
}


