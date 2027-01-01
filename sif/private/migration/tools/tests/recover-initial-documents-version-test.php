<?php
declare(strict_types=1);
// Local fixture only; no runtime secrets, PDO, database or production state.
require dirname(__DIR__).'/recover-initial-documents-version-cron.php';
$source=dirname(__DIR__,2).'/lots';
$root=sys_get_temp_dir().'/ivr-'.bin2hex(random_bytes(6));
umask(0077);
function chk(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
function reject(callable $fn,string $code):void{
    try{$fn();}catch(DomainException $e){chk($e->getMessage()===$code,'expected '.$code.' but got '.$e->getMessage());return;}
    throw new RuntimeException('expected rejection '.$code);
}
function clean(string $d):void{foreach(scandir($d) as $f)if($f!=='.'&&$f!=='..'){if(is_dir($d.'/'.$f))clean($d.'/'.$f);else unlink($d.'/'.$f);}rmdir($d);}
mkdir($root,0700);
try{
    foreach(['public','private/migration/lots','private/migration/produccio','private/migration/incremental-dev/panell','private/migration-data/state'] as $dir)mkdir($root.'/'.$dir,0700,true);
    $lots=$root.'/private/migration/lots';
    foreach(['model.php','adapters.php','control.php'] as $name)copy($source.'/'.$name,$lots.'/'.$name);
    require $lots.'/control.php';
    file_put_contents($root.'/public/migracio.php','<?php // fixture');
    file_put_contents($root.'/private/migration/incremental-dev/panell/mapa.json','{}');
    $bulk=$root.'/private/migration/produccio/bulk.php';file_put_contents($bulk,'<?php // ORIGINAL');
    $c=['environment'=>'production','scope'=>'INITIAL_DOCUMENTS','run'=>IVR_RUN,'size'=>20,'state'=>$root.'/private/migration-data/state','tables'=>[],'manifests'=>['fixture'],'document_plan'=>'fixture','config'=>['test'=>'fixture'],'interval'=>60,'margin_percent'=>25,'reserve_minutes'=>null];
    $groups=array_fill(0,84,['class'=>'INVOICE','n'=>17]);$groups[]=['class'=>'INVOICE','n'=>2];$groups[]=['class'=>'INVOICE','n'=>40];
    $state=lotInit($c,$groups,lotVersion($c));$state['index']=85;$state['completed']=85;$state['done']=1430;$state['rev']=172;$state['phase']='apply';$state['armed']=true;$state['auto']=false;$state['approval']='old';$state['receipt']='old';$state['until']=time()+1800;$state['stats']=['INVOICE'=>['apply'=>['n'=>85,'seconds'=>14.3]]];
    $plan=$state['plan'];$file=$c['state'].'/'.lotId([$c['environment'],$c['run']]).'.json';lotSave($file,$state);$raw=file_get_contents($file);
    chk(hash_equals(lotVersion($c),lotId(ivrInputs($root,$c))),'exact deployed formula');
    ivrValidateCheckpoint($c,$state,$plan);
    $bad=$state;$bad['done']++;reject(fn()=>ivrValidateCheckpoint($c,$bad,$plan),'CHECKPOINT_COUNTER_MISMATCH');
    $bad=$state;$bad['busy']='write';reject(fn()=>ivrValidateCheckpoint($c,$bad,$plan),'UNCERTAIN_STEP');
    $bad=$state;$bad['groups'][0]['n']++;reject(fn()=>ivrValidateCheckpoint($c,$bad,$plan),'PLAN_INTEGRITY');
    $bad=$state;reject(fn()=>ivrValidateCheckpoint($c,$bad,IVR_PLAN),'WRONG_PLAN');
    // Prove both a missing independent observer and a known historical reader revision.
    $proofIn=ivrInputs($root,$c);$old=$proofIn;
    $rule=ivrReviewed()['document-coordinate-cron.php'];$p=$lots.'/document-coordinate-cron.php';
    $old[0][$p]=$rule['before'][0];$proofIn[0][$p]=$rule['now'][0];
    $q=$lots.'/final-sif-audit.php';$proofIn[0][$q]=ivrReviewed()['final-sif-audit.php']['now'][0];
    $rep=[];$found=ivrProve($proofIn,$lots,lotId($old),$rep);
    chk($found===['document-coordinate-cron.php'=>'CHANGED_INDEPENDENT','final-sif-audit.php'=>'ADDED_INDEPENDENT']||$found===['final-sif-audit.php'=>'ADDED_INDEPENDENT','document-coordinate-cron.php'=>'CHANGED_INDEPENDENT'],'historical proof');
    $proofIn[0][$q]=str_repeat('f',64);$rep=[];chk(ivrProve($proofIn,$lots,lotId($old),$rep)===null,'unknown bytes rejected');
    // The local config is private and independent; never execute/include its contents.
    file_put_contents($lots.'/final-sif-audit.local.php','<?php throw new RuntimeException("MUST NOT LOAD");');
    // Use real reviewed GitHub bytes, not a forged hash.
    copy($source.'/final-sif-audit.php',$lots.'/final-sif-audit.php');
    chk(hash_file('sha256',$lots.'/final-sif-audit.php')===ivrReviewed()['final-sif-audit.php']['now'][0],'reviewed release bytes');
    $newVersion=lotVersion($c);chk($newVersion!==$state['version'],'real drift');
    file_put_contents($bulk,'<?php // CHANGED');$rep=[];reject(function()use($c,$root,&$rep,$plan){ivrRecover($c,$root,$rep,$plan);},'NO_SAFE_MATCH');
    chk(file_get_contents($file)===$raw,'engine change leaves exact state');file_put_contents($bulk,'<?php // ORIGINAL');
    $wrongConfig=$c;$wrongConfig['config']['test']='changed';$rep=[];reject(function()use($wrongConfig,$root,&$rep,$plan){ivrRecover($wrongConfig,$root,$rep,$plan);},'NO_SAFE_MATCH');
    chk(file_get_contents($file)===$raw,'config change leaves exact state');
    $rep=[];ivrRecover($c,$root,$rep,$plan);chk($rep['status']==='RECOVERED','recovery');
    $next=json_decode(file_get_contents($file),true,128,JSON_THROW_ON_ERROR);
    chk($next['version']===$newVersion&&$next['plan']===$plan&&$next['rev']===173,'new version, old plan and fresh revision');
    foreach(['groups','index','offset','after','completed','done','total','batches','stats','busy'] as $field)chk($next[$field]===$state[$field],'preserve '.$field);
    chk($next['phase']==='preview'&&!$next['armed']&&!$next['auto']&&$next['receipt']===null&&$next['until']===0&&!isset($next['approval']),'force fresh authorization and preview');
    chk(file_get_contents($c['state'].'/'.$rep['backup'])===$raw,'exact backup');
    $newRaw=file_get_contents($file);$rep=[];ivrRecover($c,$root,$rep,$plan);
    chk($rep['status']==='ALREADY_COMPATIBLE'&&file_get_contents($file)===$newRaw,'idempotent');
    // Actual shared code bytes from main. The old fixture footprint is assembled
    // only from the reviewed Github bytes of stage 1 and the prior WEB bulk.
    $migration=dirname($source);$destMigration=dirname($lots);
    foreach(['lots/document-plan.php','lots/sif-dev-transfer.php','lots/pending-issue.php','produccio/jobs.php','produccio/bulk.php'] as $name){
        copy($migration.'/'.$name,$destMigration.'/'.$name);
    }
    $evidence=$root.'/private/migration-data/evidence';mkdir($evidence,0700);
    $seal=static function(array $v)use($evidence):string{
        $raw=json_encode($v,JSON_THROW_ON_ERROR);$h=hash('sha256',$raw);file_put_contents($evidence.'/'.$h,$raw);return $h;
    };
    $snap=str_repeat('a',64);$server='12345678-1234-1234-1234-123456789abc';
    $currentConfig=$c;$currentConfig['config']=['private'=>$evidence,'snapshot'=>$snap,'pins'=>['gestio'=>['server'=>$server]]];
    $build=static function(bool $newFeature=false)use($seal,$snap,$server,$currentConfig):array{
        $cfg=$currentConfig;$g=[];$hashes=[];$id=0;
        foreach(array_merge(array_fill(0,84,17),[2,40]) as $n){
            $entries=[];for($i=0;$i<$n;$i++){
                $id++;$a=['approved'=>true,'proof'=>str_repeat('b',64),'type'=>'F1','rectifies'=>[]];
                // Stage 1 already has original reference support; stage 4 does not
                // apply unless the historical member policy appears in the plan.
                if($newFeature&&$id===1)$a['member_policy']='HISTORICAL_ORIGINAL_MEMBER_LINK_V1';
                $entries[]=['kind'=>'INVOICE','invoice'=>$id,'decision'=>$a];
            }
            $h=$seal(['format'=>'GESTIO_INITIAL_DOCUMENTS_V1','source'=>'gestio','source_server'=>$server,'environment'=>'production','snapshot'=>$snap,'approved'=>true,'entries'=>$entries]);
            $hashes[]=$h;$g[]=['class'=>'INVOICE','manifest'=>$h,'base'=>0,'n'=>$n];
        }
        $cfg['manifests']=$hashes;$cfg['document_plan']=$seal(['format'=>'SIF_COORDINATED_DOCUMENTS_V1','status'=>'COMPILED_REQUIRES_PROD_PREFLIGHT','go'=>'NO_GO','environment'=>'production','source'=>'gestio','snapshot'=>$snap,'source_server'=>$server,'dev_final_manifest'=>$snap,'gestio_index'=>$snap,'sif_dev_index'=>$snap,'fingerprint_index'=>$snap,'manifests'=>$hashes]);
        return [$cfg,$g];
    };
    $legacyFixture=static function(array $cfg,array $g)use($root,$destMigration):array{
        $current=ivrInputs($root,$cfg);$old=$current;
        foreach(ivrTransitions() as $name=>$versions){chk($current[0][$destMigration.'/'.$name]===$versions[5],'reviewed current stage bytes');$old[0][$destMigration.'/'.$name]=$versions[1];}
        chk($current[0][$destMigration.'/produccio/bulk.php']===ivrBulkVersions()[1],'reviewed current bulk bytes');
        $old[0][$destMigration.'/produccio/bulk.php']=ivrBulkVersions()[0];
        unset($old[0][$destMigration.'/lots/pending-issue.php'],$old[0][$destMigration.'/lots/final-sif-audit.local.php'],$old[0][$destMigration.'/lots/final-sif-audit.php']);
        $s=lotInit($cfg,$g,lotId($old));$s['index']=85;$s['completed']=85;$s['done']=1430;$s['rev']=172;$s['phase']='apply';$s['armed']=true;$s['auto']=false;$s['receipt']='old';$s['approval']='old';$s['until']=time()+1800;return $s;
    };
    [$cfg,$g]=$build(true);$s=$legacyFixture($cfg,$g);lotSave($file,$s);$raw=file_get_contents($file);$rep=[];
    reject(function()use($cfg,$root,&$rep,$s){ivrRecover($cfg,$root,$rep,$s['plan']);},'ACTIVE_HISTORICAL_MEMBER_CHANGE');
    chk(file_get_contents($file)===$raw,'new policy cannot rebind');
    [$cfg,$g]=$build();$s=$legacyFixture($cfg,$g);lotSave($file,$s);$raw=file_get_contents($file);
    $bad=$s;$bad['groups'][0]['manifest']=str_repeat('f',64);$rep=[];reject(function()use($cfg,$bad,&$rep){ivrCheckSealedPlan($cfg,$bad,[2,3,4,5,6],$rep);},'SEALED_GROUPS_CHANGED');
    $first=$evidence.'/'.$cfg['manifests'][0];$bytes=file_get_contents($first);file_put_contents($first,$bytes.' ');$rep=[];
    reject(function()use($cfg,$root,&$rep,$s){ivrRecover($cfg,$root,$rep,$s['plan']);},'SEALED_CHANGED');chk(file_get_contents($file)===$raw,'changed sealed evidence leaves state');file_put_contents($first,$bytes);
    $rep=[];ivrRecover($cfg,$root,$rep,$s['plan']);chk($rep['status']==='RECOVERED'&&$rep['sealed_plan_check']['entries']===1470&&$rep['conditional_stages']===[2,3,4,5,6],'shared verified recovery');
    $recovered=json_decode(file_get_contents($file),true,128,JSON_THROW_ON_ERROR);
    foreach(['plan','groups','index','offset','after','completed','done','total','batches','stats','busy'] as $key)chk($recovered[$key]===$s[$key],'shared preserve '.$key);
    chk($recovered['version']===lotVersion($cfg)&&!$recovered['armed']&&!$recovered['auto']&&$recovered['phase']==='preview','shared fresh preview');
    $entry=['kind'=>'INVOICE','decision'=>['approved'=>true,'proof'=>str_repeat('b',64),'relation_references'=>[]]];
    ivrEntryCompatible($entry,[2,3,4,5,6]);reject(fn()=>ivrEntryCompatible($entry,[1]),'ACTIVE_RELATION_REFERENCE_CHANGE');
    $entry['decision']['operation_description']='x';reject(fn()=>ivrEntryCompatible($entry,[2]),'ACTIVE_DESCRIPTION_CHANGE');
    $pending=['kind'=>'PENDING_ISSUE','decision'=>['approved'=>true,'proof'=>str_repeat('b',64)]];reject(fn()=>ivrEntryCompatible($pending,[5]),'NEW_OR_UNKNOWN_DOCUMENT_KIND');
    // V3: test the exact prefix verifier, not a substitute for real MySQL.
    // Use the sealed fixture groups from the V2 test and real cursor functions.
    $rep=[];$calls=0;$safety=str_repeat('d',64);
    $preview=static function(array $p)use(&$calls,$safety):array{
        chk($p['authorization']===null&&$p['migration_scope']==='INITIAL_DOCUMENTS'&&$p['request']['kind']==='INITIAL_DOCUMENTS','preview scope/authorization');
        $calls++;
        return ['hash'=>lotId($p['request']),'receipt'=>['mode'=>'preview','plan'=>str_repeat('c',64),'safety'=>$safety,'results'=>array_fill(0,$p['request']['limit'],['digest'=>str_repeat('e',64),'existing'=>true])]];
    };
    $proof=ivrJournalProof($cfg,$s,$rep,fn($c)=>$s['groups'],$preview);
    chk($calls===85&&$proof['summary']['verified_units']===1430&&$proof['summary']['verified_lots']===85&&$proof['summary']['status']==='VERIFIED','exact journal prefix checked');
    $rep=[];$n=0;$absent=static function(array $p)use(&$n,$safety):array{
        $n++;
        return ['hash'=>lotId($p['request']),'receipt'=>['mode'=>'preview','plan'=>str_repeat('c',64),'safety'=>$safety,'results'=>array_fill(0,$p['request']['limit'],['digest'=>str_repeat('e',64),'existing'=>$n<2])]];
    };
    reject(function()use($cfg,$s,&$rep,$absent){ivrJournalProof($cfg,$s,$rep,fn($c)=>$s['groups'],$absent);},'JOURNAL_NOT_COMMITTED');
    chk($rep['journal_reconciliation']['verified_lots']===1,'missing ledger blocks next unit');
    $rep=[];reject(function()use($cfg,$s,&$rep,$preview){ivrJournalProof($cfg,$s,$rep,fn($c)=>[],$preview);},'JOURNAL_INVENTORY_CHANGED');
    $rep=[];$n=0;$drift=static function(array $p)use(&$n):array{$n++;return ['hash'=>lotId($p['request']),'receipt'=>['mode'=>'preview','plan'=>str_repeat('c',64),'safety'=>str_repeat($n===1?'d':'a',64),'results'=>array_fill(0,$p['request']['limit'],['digest'=>str_repeat('e',64),'existing'=>true])]];};
    reject(function()use($cfg,$s,&$rep,$drift){ivrJournalProof($cfg,$s,$rep,fn($c)=>$s['groups'],$drift);},'JOURNAL_FISCAL_DRIFT');
    $observed=['plan'=>IVR_PLAN,'version'=>IVR_JOURNAL_OLD,'completed'=>85,'done'=>1430,'total'=>75091,'batches'=>3918,'busy'=>false];
    chk(ivrJournalEligible($observed,IVR_JOURNAL_NEW)&&!ivrJournalEligible($observed,str_repeat('0',64)),'pin observed footprint');
    echo "PASS V3: exact 85 lots/1430 units receipt contract, missing ledger, fiscal drift, inventory change and other footprints blocked.\n";
    echo "PASS V2: exact previous shared bytes, all sealed groups, compatible shared transition, tampered seal/new policy rejected, progress preserved.\n";
    echo "PASS: exact fingerprint, bounded proof, cursor, fail-closed engine/config/unknown changes, backup, rebind, fresh authorization, idempotence.\n";
}finally{clean($root);}
