<?php
declare(strict_types=1);
/**
 * Opt-in, isolated MySQL 8.0.40 documentary-writer test. Private inputs are
 * mandatory and never embedded or printed. This is not a DEV deployment test.
 *
 * --plan=/private/plan.json --sha256=<external SHA> --source-cases=/private/source.json
 * --source-sha256=<external SHA> --socket=/tmp/c45-native-projection-lab-<run>/s.sock
 * --target-profile=/private/targets.json --target-profile-sha256=<external SHA>
 * --journal-dir=/private/native-journal [--mode=full|resume|verify-replay]
 * Small known cohorts require one scenario per fresh fixture:
 * --scenario=lease-ambiguity|conflict|rollback|concurrency|complete
 *
 * Mutates only this disposable fixture: WEB links and technical outbox/events.
 * A pending test link is inserted/removed to verify no-overwrite behavior.
 */
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\HistoricalInvoicePrivateInputGuard as PrivateInput;
use Prisma\Sif\Service\WebSifInvoiceBridgePlanner as Planner;
use Prisma\Sif\Service\WebSifInvoiceBridgeReadService as Reader;
use Prisma\Sif\Service\WebInvoiceHistoricalPlanJournal as Journal;
use Prisma\Sif\Service\WebInvoiceRelationWriter as Writer;
use Prisma\Sif\Service\WebInvoiceRelationOutbox as Outbox;
use Prisma\Sif\Service\WebInvoiceHistoricalPlanPreparation as Preparation;

final class NativeAmbiguousHistoricalWebPdo extends PDO {
    private bool $once=true;
    public function commit():bool {
        $done=parent::commit();
        if($this->once){$this->once=false;throw new RuntimeException('SYNTHETIC_AMBIGUOUS_COMMIT');}
        return $done;
    }
}
final class NativeRollbackHistoricalWebPdo extends PDO {
    private bool $armed=false;
    private bool $once=true;
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        if($this->once&&$this->armed){$this->once=false;throw new RuntimeException('SYNTHETIC_POST_INSERT_OUTAGE');}
        if($this->once&&preg_match('/^\s*INSERT\s+INTO\s+fact_rels\b/i',$query)===1)$this->armed=true;
        return parent::prepare($query,$options);
    }
}

$assertions=0;
$stage='INPUTS';
function nativeDemand(bool $ok,string $code):void {global$assertions;if(!$ok)throw new RuntimeException($code);$assertions++;}
function nativeRows(PDO $db,string $sql,array $args=[]):array {
    $s=$db->prepare($sql);if(!$s instanceof PDOStatement||$s->execute($args)!==true||$s->errorCode()!=='00000')throw new RuntimeException('NATIVE_SQL_FAILED');
    $r=$s->fetchAll(PDO::FETCH_ASSOC);if($s->errorCode()!=='00000')throw new RuntimeException('NATIVE_SQL_FAILED');return$r;
}
function nativeExecute(PDO $db,string $sql,array $args=[]):void {
    $s=$db->prepare($sql);if(!$s instanceof PDOStatement||$s->execute($args)!==true||$s->errorCode()!=='00000')throw new RuntimeException('NATIVE_SQL_FAILED');
}
function nativeReject(callable $work,string $code):void {
    try{$work();}catch(Throwable $e){nativeDemand($e->getMessage()===$code,'NATIVE_EXPECTED_FAILURE_MISMATCH');return;}
    throw new RuntimeException('NATIVE_EXPECTED_FAILURE_MISSING');
}
function nativeDb(array $profile,string $channel,string $class=PDO::class):PDO {
    if(($profile['mode']??null)!=='isolated-lab'||!in_array($channel,['sif','web'],true))throw new RuntimeException('NATIVE_SCHEMA_NOT_ISOLATED');
    $target=$profile['targets'][$channel];
    return new $class($target['dsn'],$target['user'],$target['password'],[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
}
function nativeDigestRows(PDO $db,string $table):string {
    if(!in_array($table,['factura','factura_linia','fact_rels','historical_invoice_legacy_coverage','factura_rectificacio','invoice_before_payment_coverage','inscripcions'],true))throw new RuntimeException('NATIVE_TABLE_NOT_ALLOWLISTED');
    $rows=nativeRows($db,'SELECT * FROM `'.$table.'`');$encoded=[];
    foreach($rows as$row){ksort($row);foreach($row as&$value){if($value!==null)$value=(string)$value;}unset($value);$encoded[]=json_encode($row,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}
    sort($encoded,SORT_STRING);return hash('sha256',json_encode($encoded,JSON_THROW_ON_ERROR));
}
function nativeFinish(PDO $sif,Outbox $outbox,Journal $journal,array $claim,string $state,string $code):void {
    nativeDemand($outbox->finish($sif,$claim,$state,$code,true),'NATIVE_OUTBOX_FINISH_FAILED');
    $events=nativeRows($sif,'SELECT ID,UUID_FACTURA,LEASE_TOKEN,ATTEMPT,RESULT_STATUS,RESULT_CODE FROM web_invoice_relation_projection_event WHERE UUID_FACTURA=? AND LEASE_TOKEN=?',[$claim['uuid'],$claim['token']]);
    nativeDemand(count($events)===1,'NATIVE_EVENT_NOT_UNIQUE');$journal->appendResult($claim,$state,$code,$events[0]);
}
function nativeCase(array $plan,array $claim):array {
    $cases=array_values(array_filter($plan['cases'],static fn(array$c):bool=>$c['uuid_factura']===$claim['uuid']));
    if(count($cases)!==1)throw new RuntimeException('NATIVE_CASE_NOT_UNIQUE');return$cases[0];
}
function nativeParentWebDigest(PDO $web,array $plan):string {
    $cases=[];
    foreach($plan['cases']as$case){
        $rows=[];
        foreach($case['expected_parent_web_links']as$expected){
            $actual=nativeRows($web,'SELECT * FROM fact_rels WHERE ID=?',[$expected['ID']]);
            nativeDemand(count($actual)===1,'NATIVE_PARENT_WEB_ROW_MISSING');$rows[]=$actual[0];
        }
        $cases[]=['legacy_invoice_id'=>$case['legacy_invoice_id'],'expected_parent_web_links'=>$rows];
    }
    return Planner::historicalParentWebDigest($cases);
}
function nativePreservedGroupsDigest(PDO $web,array $plan):string {
    $cases=[];$shared=Planner::historicalCohort($plan['policy'])['shared_group_children']??false;$pairs=[];
    if($shared)foreach($plan['cases']as$child)$pairs[$child['source_group']][$child['uuid_factura']]=$child;
    foreach($plan['cases']as$case){$groups=[];
        foreach($case['full_WEB_preservation_groups']as$group){
            $actual=nativeRows($web,'SELECT * FROM fact_rels WHERE FACTURA_RELACIONADA=? AND (SIF_UUID_FACTURA IS NULL OR LOWER(SIF_UUID_FACTURA)<>?) ORDER BY ID LIMIT 5001',[$group['source_group'],$case['uuid_factura']]);
            if($shared){$retained=[];
                foreach($actual as$row){$uuid=strtolower((string)($row['SIF_UUID_FACTURA']??''));
                    if(isset($pairs[$group['source_group']][$uuid])){
                        $candidate=$pairs[$group['source_group']][$uuid];$canonical=$candidate;$canonical['expected_web_link']=null;
                        Writer::inspectHistoricalLink($canonical,[$row],[]);Writer::inspectHistoricalLink($candidate,[$row],[]);
                    }else$retained[]=$row;
                }$actual=$retained;
            }
            $groups[]=['source_group'=>$group['source_group'],'rows'=>$actual];
        }
        $cases[]=['legacy_invoice_id'=>$case['legacy_invoice_id'],'full_WEB_preservation_groups'=>$groups];
    }
    return Planner::historicalWebPreservationDigest($cases);
}
try {
    $options=[];
    foreach(array_slice($argv,1)as$arg){if(preg_match('/^--(plan|sha256|source-cases|source-sha256|socket|journal-dir|target-profile|target-profile-sha256|mode|scenario|duplicate-claim|duplicate-sha256)=(.+)$/D',$arg,$m)!==1||isset($options[$m[1]]))throw new RuntimeException('NATIVE_ARGUMENTS_REQUIRED');$options[$m[1]]=$m[2];}
    foreach(['plan','sha256','source-cases','source-sha256','socket','journal-dir','target-profile','target-profile-sha256']as$key)if(!isset($options[$key]))throw new RuntimeException('NATIVE_ARGUMENTS_REQUIRED');
    $options['mode']??='full';$options['scenario']??='all';
    if(!in_array($options['scenario'],['all','lease-ambiguity','conflict','rollback','concurrency','complete'],true))throw new RuntimeException('NATIVE_SCENARIO_INVALID');
    if(!in_array($options['mode'],['full','resume','verify-replay'],true))throw new RuntimeException('NATIVE_MODE_INVALID');
    $profile=Preparation::readTargetProfile($options['target-profile'],$options['target-profile-sha256']);
    if($profile['mode']!=='isolated-lab'||($profile['instance']['socket']??null)!==$options['socket'])throw new RuntimeException('NATIVE_SOCKET_NOT_ISOLATED');
    $root=dirname(__DIR__,2);$public=dirname(__DIR__).'/public';
    $journal=new Journal($options['plan'],$options['sha256'],$options['journal-dir']);$plan=$journal->plan();Planner::assertHistoricalPlan($plan);
    foreach(['sif','web']as$channel)nativeDemand($plan['targets'][$channel]===['database'=>$profile['targets'][$channel]['database'],'server_uuid'=>$profile['targets'][$channel]['server_uuid']],'NATIVE_PLAN_NOT_ISOLATED');
    $bytes=PrivateInput::readBytes($options['source-cases'],$root,$public,16777216);
    nativeDemand(preg_match('/^[a-f0-9]{64}$/D',$options['source-sha256'])===1&&hash_equals($options['source-sha256'],hash('sha256',$bytes)),'NATIVE_SOURCE_SHA_CHANGED');
    $sources=json_decode($bytes,true,64,JSON_THROW_ON_ERROR);
    $cohort=Planner::historicalCohort($plan['policy']);$scopeCount=$cohort['count'];
    nativeDemand($options['source-sha256']===$cohort['source_cases_sha256'],'NATIVE_SOURCE_NOT_REVIEWED');
    nativeDemand(is_array($sources['cases']??null)&&count($sources['cases'])===$scopeCount&&Planner::historicalContextDigest($sources['cases'])===$cohort['context_sha256'],'NATIVE_SOURCE_CONTEXT_CHANGED');
    foreach($sources['cases']as$source){$matches=array_values(array_filter($plan['cases'],static fn(array$c):bool=>$c['legacy_invoice_id']===$source['legacy_invoice_id']));nativeDemand(count($matches)===1,'NATIVE_SOURCE_CASE_NOT_UNIQUE');foreach($source as$key=>$value)nativeDemand(array_key_exists($key,$matches[0])&&$matches[0][$key]===$value,'NATIVE_SOURCE_CASE_CHANGED');}
    if($scopeCount<5&&$options['mode']==='full'&&$options['scenario']==='all')throw new RuntimeException('NATIVE_SMALL_SCOPE_SCENARIO_REQUIRED');
    $runLease=$options['mode']==='full'&&in_array($options['scenario'],['all','lease-ambiguity'],true);
    $runConflict=$options['mode']==='full'&&in_array($options['scenario'],['all','conflict'],true);
    $runRollback=$options['mode']==='full'&&in_array($options['scenario'],['all','rollback'],true);
    $runConcurrent=$options['mode']!=='verify-replay'&&in_array($options['scenario'],['all','concurrency'],true);
    $sif=nativeDb($profile,'sif');$web=nativeDb($profile,'web');
    $server=nativeRows($sif,'SELECT VERSION() AS version,@@skip_networking AS no_network');
    nativeDemand(count($server)===1&&str_starts_with($server[0]['version'],'8.0.40')&&(string)$server[0]['no_network']==='1','NATIVE_SERVER_NOT_QUALIFIED');
    $web->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $reader=new Reader();$writer=new Writer();$outbox=new Outbox();$uuids=array_column($plan['cases'],'uuid_factura');
    if(isset($options['duplicate-claim'])){
        if(!isset($options['duplicate-sha256']))throw new RuntimeException('NATIVE_DUPLICATE_CLAIM_SHA_REQUIRED');
        $claimBytes=PrivateInput::readBytes($options['duplicate-claim'],$root,$public,4096);
        if(!hash_equals($options['duplicate-sha256'],hash('sha256',$claimBytes)))throw new RuntimeException('NATIVE_DUPLICATE_CLAIM_CHANGED');
        $claim=json_decode($claimBytes,true,8,JSON_THROW_ON_ERROR);$writer->syncHistorical($sif,$web,$journal,$claim);
        echo '{"status":"DONE"}',PHP_EOL;exit(0);
    }
    $before=[];foreach(['factura','factura_linia','fact_rels','historical_invoice_legacy_coverage','factura_rectificacio','invoice_before_payment_coverage']as$table)$before[$table]=nativeDigestRows($sif,$table);
    $enrollmentBefore=nativeDigestRows($web,'inscripcions');
    $stage='PREFLIGHT';
    $preflight=$reader->previewHistorical($sif,$web,$plan);nativeDemand($preflight['status']==='QUALIFIED'&&$preflight['ready_for_write']===false,'NATIVE_PREFLIGHT_NOT_QUALIFIED');
    $initialWeb=nativeDigestRows($web,'fact_rels');
    $fullGroups=$cohort['full_group_preservation']??false;
    $parentWebBefore=$fullGroups?nativePreservedGroupsDigest($web,$plan):($cohort['preserve_parent_web_links']?nativeParentWebDigest($web,$plan):null);
    if($parentWebBefore!==null)nativeDemand($parentWebBefore===$cohort[$fullGroups?'web_preservation_sha256':'parent_web_sha256'],'NATIVE_PARENT_WEB_SOURCE_CHANGED');
    if($fullGroups){
        $actualClaimGuard=true;
        $special=null;$oldR=null;$fallback=null;
        foreach($plan['cases']as$index=>$candidate){
            if($candidate['preserved_foreign_sif_component']['factura']===[])continue;
            $special=$index;foreach($candidate['preserved_foreign_sif_component']['factura']as$invoice){$fallback=$invoice['UUID_FACTURA'];if(($invoice['TIPUS_SERIE']??null)==='R')$oldR=$invoice['UUID_FACTURA'];}
        }
        $oldR??=$fallback;
        nativeDemand(is_int($special)&&is_string($oldR),'NATIVE_REVIEWED_FOREIGN_COMPONENT_REQUIRED');
        if($cohort['shared_group_children']??false){
            $excluded=$uuids;foreach($plan['cases'][$special]['preserved_foreign_sif_component']['factura']as$invoice)$excluded[]=$invoice['UUID_FACTURA'];
            $marks=implode(',',array_fill(0,count($excluded),'?'));
            $unrelated=nativeRows($sif,"SELECT UUID_FACTURA FROM factura WHERE UUID_FACTURA NOT IN ($marks) LIMIT 1",$excluded);
            if($unrelated!==[])$oldR=$unrelated[0]['UUID_FACTURA'];
            else$actualClaimGuard=false;
        }
        $other=$special===0?1:0;$forged=$plan;$forged['cases'][$other]['uuid_factura']=$oldR;$forged['cases'][$other]['expected_claim']['UUID_FACTURA']=$oldR;
        nativeReject(fn()=>$reader->previewHistoricalCase($sif,$web,$forged,$forged['cases'][$special]),($cohort['shared_group_children']??false)&&$unrelated===[]?'HISTORICAL_FOREIGN_COMPONENT_IDENTITY_INVALID':'HISTORICAL_CHILD_SCOPE_CLAIM_CHANGED');
        $forged=$plan;
        if(($forged['cases'][$other]['normalized_payload']['series']??null)==='R')$forged['cases'][$other]['normalized_payload']['rectification']['reason']='SYNTHETIC_SOURCE_TAMPER';
        else$forged['cases'][$other]['normalized_payload']['totals']['total']='0.01';
        nativeReject(fn()=>$reader->previewHistoricalCase($sif,$web,$forged,$forged['cases'][$special]),'HISTORICAL_SOURCE_MATERIAL_HASH_CHANGED');
        foreach(['full_WEB_preservation_groups','preserved_foreign_sif_component','expected_parent_family_edges']as$field){
            $forged=$plan;
            if($field==='full_WEB_preservation_groups'){
                if($forged['cases'][$special][$field][0]['rows']===[])$forged['cases'][$special][$field][0]['rows'][]=['ID'=>999999,'FACTURA_RELACIONADA'=>$forged['cases'][$special]['source_group'],'SIF_UUID_FACTURA'=>$oldR,'IDEMPOTENCY_KEY'=>'SYNTHETIC_ADOPTION'];
                else$forged['cases'][$special][$field][0]['rows'][0]['IDEMPOTENCY_KEY']='SYNTHETIC_ADOPTION';
            }
            elseif($field==='preserved_foreign_sif_component')$forged['cases'][$special][$field]['factura_linia'][0]['CONCEPTE']='SYNTHETIC_ADOPTION';
            else{
                if($forged['cases'][$special][$field]===[])$forged['cases'][$special][$field][]=['UUID_FACTURA_RECTIFICATIVA'=>$oldR,'UUID_FACTURA_RECTIFICADA'=>$fallback,'DETAILS'=>'SYNTHETIC_ADOPTION'];
                else$forged['cases'][$special][$field][0]['DETAILS']='SYNTHETIC_ADOPTION';
            }
            nativeReject(fn()=>Planner::assertHistoricalPlan($forged),'HISTORICAL_REVIEWED_SNAPSHOT_SOURCE_CHANGED');
        }
    }
    $recoveredDuplicateClaims=0;
    if($options['mode']==='resume'){
        foreach(glob($options['journal-dir'].'/duplicate-claim-*.json')?:[]as$oldClaimPath){
            $oldBytes=PrivateInput::readBytes($oldClaimPath,$root,$public,4096);
            $oldClaim=json_decode($oldBytes,true,8,JSON_THROW_ON_ERROR);
            if(!is_array($oldClaim)||!is_string($oldClaim['uuid']??null)||!is_string($oldClaim['token']??null)
                ||$journal->latestPrepared($oldClaim['uuid'],$oldClaim['token'])===null)continue;
            $current=nativeRows($sif,'SELECT STATUS,LEASE_TOKEN,(LEASE_UNTIL>=NOW(6)) AS LEASE_ACTIVE FROM web_invoice_relation_outbox WHERE UUID_FACTURA=?',[$oldClaim['uuid']]);
            if(count($current)!==1||$current[0]['STATUS']!=='IN_PROGRESS'||$current[0]['LEASE_TOKEN']!==$oldClaim['token']||(string)$current[0]['LEASE_ACTIVE']!=='1')continue;
            $writer->syncHistorical($sif,$web,$journal,$oldClaim);nativeFinish($sif,$outbox,$journal,$oldClaim,'DONE','NATIVE_DUPLICATE_RESUME');$recoveredDuplicateClaims++;
        }
        $initialWeb=nativeDigestRows($web,'fact_rels');
    }
    nativeReject(fn()=>$writer->sync($sif,$web,$uuids[0]),'DOCUMENT_NOT_CURRENT_ISSUED');
    nativeDemand(nativeDigestRows($web,'fact_rels')===$initialWeb,'NATIVE_ORDINARY_MODE_WROTE_HISTORY');
    if($options['mode']!=='verify-replay'){
    foreach($uuids as$uuid)$outbox->enqueue($sif,$uuid,true);
    nativeDemand($outbox->claim($sif)===null,'NATIVE_ORDINARY_WORKER_STOLE_HISTORY');
    if($runLease){
    $stage='EXPIRED_LEASE';
    $claim=$outbox->claimForHistorical($sif,$plan);nativeDemand(is_array($claim),'NATIVE_FRESH_FIXTURE_REQUIRED');
    nativeExecute($sif,'UPDATE web_invoice_relation_outbox SET LEASE_UNTIL=DATE_SUB(NOW(6),INTERVAL 1 SECOND) WHERE UUID_FACTURA=? AND LEASE_TOKEN=?',[$claim['uuid'],$claim['token']]);
    nativeReject(fn()=>$writer->syncHistorical($sif,$web,$journal,$claim),'HISTORICAL_OUTBOX_LEASE_LOST');
    nativeDemand(!$outbox->finish($sif,$claim,'DONE','NATIVE_STALE_LEASE',true),'NATIVE_EXPIRED_LEASE_FINISHED');
    nativeDemand(nativeDigestRows($web,'fact_rels')===$initialWeb,'NATIVE_STALE_LEASE_WROTE_WEB');
    $claim=$outbox->claimForHistorical($sif,$plan);nativeDemand(is_array($claim),'NATIVE_RECLAIM_MISSING');
    $stage='AMBIGUOUS_COMMIT';
    $ambiguous=nativeDb($profile,'web',NativeAmbiguousHistoricalWebPdo::class);$ambiguous->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    nativeReject(fn()=>$writer->syncHistorical($sif,$ambiguous,$journal,$claim),'SYNTHETIC_AMBIGUOUS_COMMIT');
    nativeDemand(count(nativeRows($web,'SELECT ID FROM fact_rels WHERE SIF_UUID_FACTURA=?',[$claim['uuid']]))===1,'NATIVE_AMBIGUOUS_COMMIT_NOT_PERSISTED');
    nativeFinish($sif,$outbox,$journal,$claim,'RETRY','HISTORICAL_WEB_UNAVAILABLE');
    nativeExecute($sif,'UPDATE web_invoice_relation_outbox SET NEXT_ATTEMPT_AT=NOW(6) WHERE UUID_FACTURA=?',[$claim['uuid']]);
    $replay=$outbox->claimForHistorical($sif,$plan);nativeDemand(is_array($replay)&&$replay['uuid']===$claim['uuid'],'NATIVE_AMBIGUOUS_REPLAY_ID_CHANGED');
    $committedBefore=nativeDigestRows($web,'fact_rels');$writer->syncHistorical($sif,$web,$journal,$replay);nativeDemand(nativeDigestRows($web,'fact_rels')===$committedBefore,'NATIVE_AMBIGUOUS_REPLAY_CHANGED_METADATA');
    nativeFinish($sif,$outbox,$journal,$replay,'DONE','NATIVE_AMBIGUOUS_REPLAY');
    }
    if($runConflict){
    $stage='EXISTING_CONFLICT';
    // A committed pre-existing PENDING link is a review case, never promoted.
    $claim=$outbox->claimForHistorical($sif,$plan);nativeDemand(is_array($claim),'NATIVE_CONFLICT_CASE_MISSING');$case=nativeCase($plan,$claim);
    nativeDemand($case['expected_web_link']===null,'NATIVE_CONFLICT_FIXTURE_NOT_EMPTY');
    $key='web-sif-group-v1:'.hash('sha256',$case['source_group'].'|'.$case['uuid_factura'].'|'.$case['document_type']);
    nativeExecute($web,"INSERT INTO fact_rels (FACTURA_RELACIONADA,SIF_UUID_FACTURA,TIPUS_DOCUMENT,FORMA_PAGAMENT,SYNC_STATE,IDEMPOTENCY_KEY) VALUES (?,?,?,NULL,'PENDING',?)",[$case['source_group'],$case['uuid_factura'],$case['document_type'],$key]);
    $pendingId=$web->lastInsertId();$pendingBefore=nativeDigestRows($web,'fact_rels');
    nativeReject(fn()=>$writer->syncHistorical($sif,$web,$journal,$claim),'EXISTING_LINK_REQUIRES_REVIEW');nativeDemand(nativeDigestRows($web,'fact_rels')===$pendingBefore,'NATIVE_PENDING_LINK_OVERWRITTEN');
    $siblingClaim=null;
    if($cohort['shared_group_children']??false){
        $siblingClaim=$outbox->claimForHistorical($sif,$plan);nativeDemand(is_array($siblingClaim),'NATIVE_SIBLING_CLAIM_REQUIRED');
        nativeReject(fn()=>$writer->syncHistorical($sif,$web,$journal,$siblingClaim),'EXISTING_LINK_REQUIRES_REVIEW');
        nativeDemand(nativeDigestRows($web,'fact_rels')===$pendingBefore,'NATIVE_DIVERGENT_SIBLING_OVERWRITTEN');
    }
    nativeExecute($web,"DELETE FROM fact_rels WHERE ID=? AND SIF_UUID_FACTURA=? AND SYNC_STATE='PENDING'",[$pendingId,$case['uuid_factura']]);
    $writer->syncHistorical($sif,$web,$journal,$claim);nativeFinish($sif,$outbox,$journal,$claim,'DONE','NATIVE_AFTER_CONFLICT_FIXTURE');
    if($siblingClaim!==null){$writer->syncHistorical($sif,$web,$journal,$siblingClaim);nativeFinish($sif,$outbox,$journal,$siblingClaim,'DONE','NATIVE_AFTER_SIBLING_CONFLICT');}
    }
    if($runRollback){
    $stage='ROLLBACK';
    // Fail after the actual INSERT, before its read-back/commit: rollback wins.
    $claim=$outbox->claimForHistorical($sif,$plan);nativeDemand(is_array($claim),'NATIVE_ROLLBACK_CASE_MISSING');$beforeRollback=nativeDigestRows($web,'fact_rels');
    $rollback=nativeDb($profile,'web',NativeRollbackHistoricalWebPdo::class);$rollback->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    nativeReject(fn()=>$writer->syncHistorical($sif,$rollback,$journal,$claim),'SYNTHETIC_POST_INSERT_OUTAGE');nativeDemand(nativeDigestRows($web,'fact_rels')===$beforeRollback,'NATIVE_INSERT_WAS_NOT_ROLLED_BACK');
    $writer->syncHistorical($sif,$web,$journal,$claim);nativeFinish($sif,$outbox,$journal,$claim,'DONE','NATIVE_ROLLBACK_REPLAY');
    }
    if($runConcurrent){
    $stage='CONCURRENCY';
    // Two independent PHP/PDO workers deliver the same valid claim concurrently.
    $claim=$outbox->claimForHistorical($sif,$plan);nativeDemand(is_array($claim),'NATIVE_CONCURRENT_CASE_MISSING');
    $journal->withCaseLock($claim['uuid'],static fn()=>null);
    $claimPath=$options['journal-dir'].'/duplicate-claim-'.bin2hex(random_bytes(6)).'.json';$claimBytes=json_encode($claim,JSON_THROW_ON_ERROR);
    $h=fopen($claimPath,'xb');if(!is_resource($h))throw new RuntimeException('NATIVE_CLAIM_FILE_FAILED');chmod($claimPath,0600);if(fwrite($h,$claimBytes)!==strlen($claimBytes)||!fflush($h)||!fsync($h))throw new RuntimeException('NATIVE_CLAIM_FILE_FAILED');fclose($h);
    // The deliberately small native server has a bounded connection budget.
    // Release the parent's test PDOs before opening four independent child PDOs.
    $sif=null;$web=null;$ambiguous=null;$rollback=null;
    $children=[];
    for($i=0;$i<2;$i++){$args=[PHP_BINARY,__FILE__];foreach($options as$key=>$value)$args[]='--'.$key.'='.$value;$args[]='--duplicate-claim='.$claimPath;$args[]='--duplicate-sha256='.hash('sha256',$claimBytes);$pipes=[];$process=proc_open($args,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$root);if(!is_resource($process))throw new RuntimeException('NATIVE_WORKER_PROCESS_FAILED');fclose($pipes[0]);$children[]=[$process,$pipes];}
    foreach($children as$index=>[$process,$pipes]){$stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
        $logPath=$options['journal-dir'].'/child-result-'.bin2hex(random_bytes(8)).'.json';
        file_put_contents($logPath,json_encode(['exit'=>$exit,'stdout'=>$stdout,'stderr'=>$stderr],JSON_THROW_ON_ERROR)."\n",LOCK_EX);chmod($logPath,0600);
        if($exit!==0||$stderr!==''||trim($stdout)!=='{"status":"DONE"}'){
            $child=json_decode($stderr,true);$childCode=is_array($child)?($child['code']??''):'NON_JSON_CHILD_FAILURE';
            if(!is_string($childCode)||preg_match('/^[A-Z0-9_]{2,100}$/D',$childCode)!==1)$childCode='NON_JSON_CHILD_FAILURE';
            throw new RuntimeException('NATIVE_CHILD_'.$childCode);
        }nativeDemand(true,'NATIVE_CONCURRENT_WORKER_FAILED');}
    $sif=nativeDb($profile,'sif');$web=nativeDb($profile,'web');$web->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    nativeDemand(count(nativeRows($web,'SELECT ID FROM fact_rels WHERE SIF_UUID_FACTURA=?',[$claim['uuid']]))===1,'NATIVE_CONCURRENT_DUPLICATE_LINK');nativeFinish($sif,$outbox,$journal,$claim,'DONE','NATIVE_CONCURRENT_DUPLICATE');
    }
    $stage='COMPLETE_REVIEWED_COHORT';
    while(($claim=$outbox->claimForHistorical($sif,$plan))!==null){$writer->syncHistorical($sif,$web,$journal,$claim);nativeFinish($sif,$outbox,$journal,$claim,'DONE','NATIVE_DOCUMENTARY_LINK');}
    }
    $stage='POSTFLIGHT';
    $final=$reader->previewHistorical($sif,$web,$plan);nativeDemand($final['status']==='QUALIFIED','NATIVE_FINAL_PREFLIGHT_NOT_QUALIFIED');
    $marks=implode(',',array_fill(0,$scopeCount,'?'));$states=nativeRows($sif,"SELECT STATUS,COUNT(*) AS total FROM web_invoice_relation_outbox WHERE UUID_FACTURA IN ($marks) GROUP BY STATUS",$uuids);
    nativeDemand(count($states)===1&&$states[0]['STATUS']==='DONE'&&(int)$states[0]['total']===$scopeCount,'NATIVE_SCOPE_NOT_DONE');
    $countRows=nativeRows($web,"SELECT COUNT(*) AS total FROM fact_rels WHERE SIF_UUID_FACTURA IN ($marks)",$uuids);nativeDemand((int)$countRows[0]['total']===$scopeCount,'NATIVE_SCOPE_NOT_EXACT');
    $afterLinks=nativeDigestRows($web,'fact_rels');
    nativeDemand($outbox->claimForHistorical($sif,$plan)===null&&nativeDigestRows($web,'fact_rels')===$afterLinks,'NATIVE_COMPLETED_REPLAY_CHANGED_LINKS');
    foreach($before as$table=>$digest)nativeDemand(nativeDigestRows($sif,$table)===$digest,'NATIVE_SIF_SOURCE_GRAPH_CHANGED');
    nativeDemand(nativeDigestRows($web,'inscripcions')===$enrollmentBefore,'NATIVE_WEB_ENROLLMENTS_CHANGED');
    if($parentWebBefore!==null)nativeDemand(($fullGroups?nativePreservedGroupsDigest($web,$plan):nativeParentWebDigest($web,$plan))===$parentWebBefore,'NATIVE_PARENT_WEB_FULL_ROWS_CHANGED');
    echo json_encode(['status'=>'PASS','scope'=>$cohort['native_scope'],'assertions'=>$assertions,
        'mode'=>$options['mode'],'application_executed'=>$options['mode']!=='verify-replay','completed_scope_replay'=>true,'recovered_duplicate_claims'=>$recoveredDuplicateClaims,'documents'=>$scopeCount,'web_links'=>$scopeCount,'outbox_done'=>$scopeCount,'source_graph_preserved'=>true,'enrollment_context_preserved'=>true,
        'ordinary_mode_denial'=>true,'ordinary_worker_skips_historical'=>$options['mode']!=='verify-replay','expired_lease_denial'=>$runLease,
        'actual_post_insert_rollback'=>$runRollback,'ambiguous_commit_replay'=>$runLease,'pending_link_preserved'=>$runConflict,
        'concurrent_duplicate_delivery_processes'=>$runConcurrent?2:0,'plan_sha256'=>$journal->planSha256(),
        'source_graph_sha256'=>$before,...($parentWebBefore!==null?['parent_web_full_rows_preserved'=>true,'parent_web_source_sha256'=>$parentWebBefore]:[]),
        ...($fullGroups?['reviewed_parent_family_snapshot_preserved'=>true,'reviewed_foreign_sif_component_preserved'=>true,'cross_case_actual_claim_scope_guard'=>$actualClaimGuard,'cross_case_plan_identity_guard'=>true,'cross_case_source_lineage_guard'=>true,
            'parent_family_source_sha256'=>$cohort['parent_family_sha256'],'foreign_sif_source_sha256'=>$cohort['foreign_sif_sha256']]:[]),
        ...(($cohort['shared_group_children']??false)?['shared_group_siblings_source_validated'=>true,'divergent_sibling_denial'=>$runConflict]:[]),
        ...($options['scenario']!=='all'?['scenario'=>$options['scenario']]:[]),'DEV_or_production_connected'=>false,'full_migration_or_hosting_certified'=>false],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable$error){$message=$error->getMessage();$code=preg_match('/^[A-Z0-9_]{2,100}$/D',$message)===1?$message:'NATIVE_TEST_FAILED';fwrite(STDERR,json_encode(['status'=>'FAIL','stage'=>$stage,'code'=>$code,'exception'=>get_class($error),'sqlstate'=>$error instanceof PDOException?(string)$error->getCode():null,'assertions'=>$assertions],JSON_THROW_ON_ERROR).PHP_EOL);exit(1);}
