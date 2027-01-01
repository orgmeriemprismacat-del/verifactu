<?php
declare(strict_types=1);
// DEC-MIG-PROD-VERSION-RECOVERY-2027-01-01-01. CLI only; outside lotVersion() globs.
// V3 can load the current engine only for read-only preview reconciliation.
// Never invokes apply, changes DB records/config/flags or runs the applying cron.
const IVR_RUN='prod-sif-relacions-20261231-02';
const IVR_PLAN='750a0968e72687f158a2b5f9726f7150fe87322e2fb6bdfd33a3c118c6fb527d';
const IVR_MIN_COMPLETED=85;
const IVR_MIN_DONE=1430;
// Exact pair and clean checkpoint reported by PAY PROD (V1 + V2, NO_SAFE_MATCH).
const IVR_JOURNAL_OLD='85a76afaaeabc19fdf82fac1ab8f792010d2caa87f8a187a895fb00a23d62afa';
const IVR_JOURNAL_NEW='81d7ba328e8a21a435a5b224e703ce6550b24c64d2b9061b0fd9b094197a932d';

function ivrAssert(bool $ok,string $code):void{
    if(!$ok)throw new DomainException($code);
}
function ivrSha($v):bool{return is_string($v)&&preg_match('/\A[a-f0-9]{64}\z/D',$v)===1;}

/** A bounded list of independently invoked readers, not engine dependencies.
 * null means absent from the previous deployment; literal hashes are verified
 * GitHub file bytes. Shared transitions are listed separately in ivrTransitions.
 * Never omit/substitute model, adapter, controller, map or effective config.
 * Only the final audit's distinctly named private configuration may be absent;
 * its bytes are hashed but never read as PHP or reported.
 */
function ivrReviewed():array{
    return [
        'final-sif-audit.php'=>['now'=>['45cd539dabf8e842e91a92c4d75968f9528375b50f20c45d7d9729dbf0a6a8a8'],'before'=>[null]],
        'final-sif-audit-cron.php'=>['now'=>['adea496b9bf215e3ade462137ec75ca9d201967689646d4ed03e1354a355f71d'],'before'=>[null]],
        'final-sif-audit.local.example.php'=>['now'=>['db2f6b5202bae52a85e2c706d7919a967c4765a179bc378b53f2ae256e38c12a'],'before'=>[null]],
        'final-sif-audit.local.php'=>['now'=>null,'before'=>[null]],
        'document-coordinate-cron.php'=>['now'=>['2a71a709bf93f4c431ea8a757e6656fc1f4c1790f0e448a47869ccf753c6bc16'],'before'=>['fdae51ac5c43ac89ed4d2893cb99a91d97349ccae5fc48b687a2808fe010dca8']],
        'sif-dev-residual-rectifications-cron.php'=>['now'=>['fecb325cc0276b6d1edcb3e3dd7f37cf98a38f2de6a6f6a208ade3024c739825','ccc3f08489b2c65a7a61bcd4cc22c950b8b8d5da59e08f5cdc1ccc86c4092776'],'before'=>[null,'fecb325cc0276b6d1edcb3e3dd7f37cf98a38f2de6a6f6a208ade3024c739825']],
        'sif-dev-historical-links-transfer-cron.php'=>['now'=>['9f08a050a4d7416ea13781c62f2768bb1038e87de2e478b1bc5d7c3d4013d19e','038b8409b296576e7b6e3830f3d94f9a7800ac5d4b386fa340319b06a31d10ec'],'before'=>[null,'9f08a050a4d7416ea13781c62f2768bb1038e87de2e478b1bc5d7c3d4013d19e']],
    ];
}

/** Exact released bytes of scope-reviewed, forward-only transitions.
 * Stages 0..5: #3072, #3076, #3077, #3081, #3082, 6f0da79 (pending issue).
 * All three jobs/plan/planner variants are compared against the exact saved
 * footprint. No arbitrary change or downgrade may be substituted. */
function ivrTransitions():array{
    return [
        'lots/document-plan.php'=>['1c2714a65b0b8fdebbf29034fee9fabe54661c90fc7a31ff0e6c3a80d53a51a5','f808fc28cc6389379b39adad73673127aeb0d7ad17e19b4728a5bd7c47c3dc74','6623e9495e74b148beea84827f110569d9c200ae7fe9ba984828707b50c663ec','4e853510cd15fdf856a6d15a42dff0ff7b5d5f6952e967cb98511f9ea31fc6c2','c7cf045c6c4ef969bf230b3f787a7ca417fe312b66b2669b955dba83d30a7bc9','446f23eee707d074858fa8f0893339cef3f4c555cf6fc9b8357699d370bec3ff'],
        'lots/sif-dev-transfer.php'=>['d15b560a5d9dfc88020f25f6bdd990e46a2293bdbc17a5b6c84bedb1050cdae3','67778cdedb785c84d353f59bd9bddbbb1c70e4b36d108c7e3653bde937565420','31995a000c0afc70b869c247bab18d38e70f69111c7f2f6f8bf1afa0380c72aa','7aa4b8ecc29cd390dbd5b17a8c07c113ba16350a25f6defd18d1a4ea2843949a','69ccfd30e8628b4c25d225e74ae66f35b9eb4d00cfd7d07caad4ca9a239c9c92','51d1f8c98b02da3bfce33ad4effce198866320289a5170e75940d0a6f96ac618'],
        'produccio/jobs.php'=>['279e901a89e809e54b9da5ba948ac2feda91a2421ad225770aa39b442f7898fe','0c862ea18cb0e53da84a9471e9dd8c7b97fb127c3c16b322743ae040696eb3a7','aae234ac1536d819c1e125f8525a7189a7a6767b104bcdaa37b864751dbad5b9','ab74db38a6823d3729d0e52c0a2ccf1afc9c672e9bbf094f6017224b172b3ace','746285c6f73b3fd46936a347e54ca9569843defd7251bdf35efd590c5d7f5d6a','c07e32a896b96fcfa5de795b63bf00f094aecc28f62ad6412a29d00273928168'],
    ];
}
function ivrBulkVersions():array{return ['8f3d1516ebad5be3e4785b8c981c00f96fe7809bc70dc2617fe98f15278ee7ea','0baebb52c4bbb7bad8146e95d88898159005fa1484b0bbf4f6447e03259aac3f'];} // #3085 -> #3086, WEB only
function ivrPendingHash():string{return '3c407785c3134953b818b6d890093f76e55f536c6b5773ff368c92615d85873c';} // 6f0da79, new class only

/** Reproduce the deployed lotVersion() byte for byte, including absolute
 * filenames, serialized array order, map and effective configuration. */
function ivrInputs(string $root,array $c):array{
    $lots=$root.'/private/migration/lots';
    $front=$root.'/public/migracio.php';
    $files=[];
    $add=static function(string $p)use(&$files):void{
        ivrAssert(is_file($p)&&!is_link($p),'FINGERPRINT_FILE');
        $hash=hash_file('sha256',$p);ivrAssert(ivrSha($hash),'FINGERPRINT_READ');$files[$p]=$hash;
    };
    $add($front);
    foreach([$lots,$root.'/private/migration/incremental-dev/panell',$root.'/private/migration/produccio'] as $dir){
        ivrAssert(is_dir($dir)&&realpath($dir)===$dir,'FINGERPRINT_LAYOUT');
        $paths=glob($dir.'/*.php');ivrAssert(is_array($paths),'FINGERPRINT_GLOB');
        foreach($paths as $f)if(!in_array(basename($f),['local.php','local.example.php','config.example.php'],true))$add($f);
    }
    $map=$root.'/private/migration/incremental-dev/panell/mapa.json';
    ivrAssert(is_file($map)&&!is_link($map),'FINGERPRINT_MAP');
    $hash=hash_file('sha256',$map);ivrAssert(ivrSha($hash),'FINGERPRINT_MAP');
    return [$files,$hash,$c['environment'],$c['scope'],$c['size'],$c['run'],$c['tables'],$c['manifests'],$c['initial_manifest']??null,$c['document_plan']??null,$c['config']];
}

/** Find an exact old digest. Alternatives are only reviewed bytes (or
 * reviewed additions), preserving absolute keys and ordering. The original
 * hash is still mandatory. Shared transitions are conditional until the
 * sealed manifest scan proves that none of the changed routes is used. */
function ivrProve(array $input,string $lots,string $old,array &$report):?array{
    $choices=[];$report['reviewed_candidates']=[];
    foreach(ivrReviewed() as $name=>$rule){
        $path=$lots.'/'.$name;
        if(!isset($input[0][$path]))continue;
        $actual=$input[0][$path];
        $eligible=$rule['now']===null||in_array($actual,$rule['now'],true);
        $report['reviewed_candidates'][$name]=$eligible?'REVIEWED':'UNKNOWN_BYTES';
        if($rule['now']!==null)$report['reviewed_candidate_sha256']['lots/'.$name]=$actual;
        if(!$eligible)continue;
        $alternatives=[];
        foreach($rule['before'] as $v)if($v!==$actual){ivrAssert($v===null||ivrSha($v),'REVIEWED_DIGEST');$alternatives[]=['hash'=>$v,'label'=>$v===null?'ADDED_INDEPENDENT':'CHANGED_INDEPENDENT','stages'=>[]];}
        if($alternatives)$choices[]=['path'=>$path,'name'=>$name,'alternatives'=>$alternatives];
    }
    $migration=dirname($lots);
    foreach(ivrTransitions() as $name=>$versions){
        $path=$migration.'/'.$name;if(!isset($input[0][$path]))continue;
        $current=array_search($input[0][$path],$versions,true);
        $report['reviewed_candidates'][$name]=$current===false?'UNKNOWN_BYTES':'REVIEWED_STAGE_'.$current;
        $report['reviewed_candidate_sha256'][$name]=$input[0][$path];
        if($current===false||$current===0)continue;
        $alternatives=[];
        for($i=0;$i<$current;$i++){
            $alternatives[]=['hash'=>$versions[$i],'label'=>'SHARED_STAGE_'.$i.'_TO_'.$current,'stages'=>range($i+1,$current)];
        }
        $choices[]=['path'=>$path,'name'=>$name,'alternatives'=>$alternatives];
    }
    $path=$migration.'/produccio/bulk.php';$bulk=ivrBulkVersions();
    if(isset($input[0][$path])){
        $report['reviewed_candidates']['produccio/bulk.php']=in_array($input[0][$path],$bulk,true)?'REVIEWED':'UNKNOWN_BYTES';
        $report['reviewed_candidate_sha256']['produccio/bulk.php']=$input[0][$path];
        if($input[0][$path]===$bulk[1])$choices[]=['path'=>$path,'name'=>'produccio/bulk.php','alternatives'=>[['hash'=>$bulk[0],'label'=>'WEB_ONLY_BULK_WARNING','stages'=>[6]]]];
    }
    $path=$lots.'/pending-issue.php';
    if(isset($input[0][$path])){
        $report['reviewed_candidates']['lots/pending-issue.php']=$input[0][$path]===ivrPendingHash()?'REVIEWED':'UNKNOWN_BYTES';
        $report['reviewed_candidate_sha256']['lots/pending-issue.php']=$input[0][$path];
        if($input[0][$path]===ivrPendingHash())$choices[]=['path'=>$path,'name'=>'lots/pending-issue.php','alternatives'=>[['hash'=>null,'label'=>'ADDED_PENDING_ISSUE_CLASS','stages'=>[5]]]];
    }
    $match=null;$matchStages=[];$matchProof=[];$tried=0;$matches=0;
    $walk=static function(int $i,array $files,array $changes,array $stages,array $proof)use(&$walk,&$match,&$matchStages,&$matchProof,&$tried,&$matches,$choices,$input,$old):void{
        if($i===count($choices)){
            ivrAssert(++$tried<=65536,'PROOF_LIMIT');
            $candidate=$input;$candidate[0]=$files;
            if(hash_equals($old,lotId($candidate))){$match=$changes;$matchStages=$stages;$matchProof=$proof;$matches++;}
            return;
        }
        $v=$choices[$i];$path=$v['path'];
        $walk($i+1,$files,$changes,$stages,$proof);
        foreach($v['alternatives'] as $prior){
            $copy=$files;$diff=$changes;$proofCopy=$proof;$hash=$prior['hash'];
            if($hash===null)unset($copy[$path]);else $copy[$path]=$hash;
            $diff[$v['name']]=$prior['label'];
            if($prior['stages'])$proofCopy[$v['name']]=['previous_sha256'=>$hash,'current_sha256'=>$files[$path]];
            $walk($i+1,$copy,$diff,array_values(array_unique(array_merge($stages,$prior['stages']))),$proofCopy);
        }
    };
    $walk(0,$input[0],[],[],[]);
    $report['candidates_checked']=$tried;
    ivrAssert($matches<=1,'AMBIGUOUS_PROOF');
    if($matches===1&&$match!==[]){
        sort($matchStages,SORT_NUMERIC);$report['conditional_stages']=$matchStages;$report['shared_hash_proof']=$matchProof;
        return $match;
    }
    return null;
}

/** Read exactly the content-addressed evidence format used by prodEvidence(),
 * without loading the engine or consulting a database. */
function ivrEvidence(string $dir,string $hash):array{
    ivrAssert(ivrSha($hash),'SEALED_HASH');$path=$dir.'/'.$hash;
    ivrAssert(is_file($path)&&!is_link($path),'SEALED_MISSING');
    $bytes=file_get_contents($path);
    ivrAssert(is_string($bytes)&&hash_equals($hash,hash('sha256',$bytes)),'SEALED_CHANGED');
    $v=json_decode($bytes,true,128,JSON_THROW_ON_ERROR);ivrAssert(is_array($v),'SEALED_FORMAT');return $v;
}

/** Under a reviewed transition, a feature introduced/changed in the interval
 * must be absent even in already completed entries. array_key_exists is
 * intentional: null fields cannot silently activate a new route. */
function ivrEntryCompatible(array $e,array $stages):void{
    $kind=$e['kind']??null;$a=$e['decision']??null;
    ivrAssert(is_array($a)&&($a['approved']??null)===true&&ivrSha($a['proof']??null),'SEALED_ENTRY');
    ivrAssert(in_array($kind,['INVOICE','BRIDGE','EVENT','PRICE'],true),'NEW_OR_UNKNOWN_DOCUMENT_KIND');
    $has=static function(array $v,array $keys):bool{foreach($keys as $key)if(array_key_exists($key,$v))return true;return false;};
    foreach($stages as $stage){
        if($stage===1)ivrAssert(!$has($a,['relation_references','method_source']),'ACTIVE_RELATION_REFERENCE_CHANGE');
        if($stage===2)ivrAssert(!$has($a,['operation_description']),'ACTIVE_DESCRIPTION_CHANGE');
        if($stage===3&&$kind==='BRIDGE')ivrAssert(!$has($a,['bridge_policy','member_ids','member_count']),'ACTIVE_BRIDGE_CHANGE');
        if($stage===4)ivrAssert(!$has($a,['member_policy','historical_members']),'ACTIVE_HISTORICAL_MEMBER_CHANGE');
        if($stage===5)ivrAssert(!$has($a,['pending_policy','not_issued']),'ACTIVE_PENDING_ISSUE_CHANGE');
        if($kind==='INVOICE'&&in_array($stage,[2,3],true)){
            $rects=$a['rectifies']??[];ivrAssert(is_array($rects)&&array_is_list($rects),'SEALED_RECTIFIES');
            foreach($rects as $r){
                ivrAssert(is_array($r),'SEALED_RECTIFIES');
                if($stage===2)ivrAssert(!$has($r,['details','parent_source_digest','parent_number','parent_total']),'ACTIVE_RECTIFICATION_METADATA_CHANGE');
                if($stage===3)ivrAssert(!$has($r,['details_policy','rectifier_invoice']),'ACTIVE_STRUCTURED_RECTIFICATION_CHANGE');
            }
        }
    }
}

/** Recheck the coordinated plan and every sealed manifest, not just the next
 * lot. Rebuild the ordered groups exactly as lotInventory() did at creation.
 * The config/manifest hashes are already part of the exact old footprint. */
function ivrCheckSealedPlan(array $c,array $s,array $stages,array &$report):void{
    ivrAssert($c['scope']==='INITIAL_DOCUMENTS'&&$stages!==[],'COMPATIBILITY_SCOPE');
    $p=$c['config'];$dir=$p['private']??null;
    ivrAssert(is_string($dir)&&realpath($dir)===$dir&&is_dir($dir)&&!(fileperms($dir)&0077),'PRIVATE_EVIDENCE');
    $plan=ivrEvidence($dir,$c['document_plan']??'');$manifestHashes=$c['manifests']??null;
    ivrAssert(($plan['format']??null)==='SIF_COORDINATED_DOCUMENTS_V1'&&($plan['status']??null)==='COMPILED_REQUIRES_PROD_PREFLIGHT'
        &&($plan['go']??null)==='NO_GO'&&($plan['environment']??null)==='production'&&($plan['source']??null)==='gestio'
        &&ivrSha($p['snapshot']??null)&&($plan['snapshot']??null)===$p['snapshot']&&($plan['source_server']??null)===($p['pins']['gestio']['server']??null)
        &&is_string($p['pins']['gestio']['server']??null)&&is_array($manifestHashes)&&array_is_list($manifestHashes)&&$manifestHashes!==[]
        &&$manifestHashes===($plan['manifests']??null)&&count($manifestHashes)===count(array_unique($manifestHashes)),'SEALED_COORDINATED_PLAN');
    foreach(['dev_final_manifest','gestio_index','sif_dev_index','fingerprint_index'] as $key)ivrAssert(ivrSha($plan[$key]??null),'SEALED_COORDINATED_PLAN');
    $groups=[];$entries=0;$kinds=[];
    foreach($manifestHashes as $hash){
        $m=ivrEvidence($dir,$hash);
        ivrAssert(($m['format']??null)==='GESTIO_INITIAL_DOCUMENTS_V1'&&($m['source']??null)==='gestio'
            &&($m['source_server']??null)===$p['pins']['gestio']['server']&&($m['environment']??null)==='production'
            &&($m['snapshot']??null)===$p['snapshot']&&($m['approved']??null)===true
            &&is_array($m['entries']??null)&&array_is_list($m['entries'])&&count($m['entries'])>0&&count($m['entries'])<=500,'SEALED_MANIFEST');
        foreach($m['entries'] as $i=>$e){
            ivrAssert(is_array($e),'SEALED_ENTRY');ivrEntryCompatible($e,$stages);
            $key=$e['kind'];
            if($key==='EVENT'){
                ivrAssert(in_array($e['decision']['kind']??null,['CHARGE','REFUND','TRANSFER','EXIT','CREDIT'],true),'SEALED_EVENT_KIND');
                $key.='.' .$e['decision']['kind'];
            }
            if(!$i||end($groups)['class']!==$key)$groups[]=['class'=>$key,'manifest'=>$hash,'base'=>$i,'n'=>0];
            $groups[array_key_last($groups)]['n']++;$entries++;$kinds[$key]=($kinds[$key]??0)+1;
        }
        unset($m);
    }
    ivrAssert($entries===$s['total']&&$groups===$s['groups'],'SEALED_GROUPS_CHANGED');
    $report['sealed_plan_check']=['status'=>'COMPATIBLE','manifests'=>count($manifestHashes),'entries'=>$entries,'kinds'=>$kinds,'stages_excluded'=>$stages];
}

/** Validate the original plan identity and the exact durable cursor. */
function ivrValidateCheckpoint(array $c,array $s,string $expectedPlan=IVR_PLAN):void{
    ivrAssert(($c['environment']??null)==='production'&&($c['scope']??null)==='INITIAL_DOCUMENTS'&&($c['run']??null)===IVR_RUN,'WRONG_RUN');
    ivrAssert(($s['plan']??null)===$expectedPlan&&ivrSha($s['version']??null),'WRONG_PLAN');
    ivrAssert(($s['busy']??null)===false,'UNCERTAIN_STEP');
    ivrAssert(in_array($s['phase']??null,['preview','apply'],true),'CHECKPOINT_PHASE');
    ivrAssert(!isset($s['version_recovery']),'RECOVERY_ALREADY_USED');
    ivrAssert(is_array($s['groups']??null)&&array_is_list($s['groups'])&&count($s['groups'])>0,'CHECKPOINT_GROUPS');
    ivrAssert(hash_equals($s['plan'],lotId([$s['version'],$c['environment'],$c['run'],$c['scope'],$c['size'],$s['groups']])),'PLAN_INTEGRITY');
    foreach(['index','offset','completed','done','total','batches','rev'] as $k)ivrAssert(is_int($s[$k]??null)&&$s[$k]>=0,'CHECKPOINT_COUNTERS');
    ivrAssert($s['rev']<PHP_INT_MAX&&$s['index']<count($s['groups'])&&$s['completed']>=IVR_MIN_COMPLETED&&$s['done']>=IVR_MIN_DONE,'CHECKPOINT_RANGE');
    ivrAssert(is_array($s['after']??null)&&is_array($s['stats']??null)&&is_bool($s['armed']??null)&&is_bool($s['auto']??null),'CHECKPOINT_STATE');
    $total=0;$batches=0;$done=0;$completed=0;$size=$c['size'];
    foreach($s['groups'] as $i=>$g){
        ivrAssert(is_array($g)&&is_int($g['n']??null)&&$g['n']>0,'CHECKPOINT_GROUP');
        $total+=$g['n'];$batches+=(int)ceil($g['n']/$size);
        if($i<$s['index']){$done+=$g['n'];$completed+=(int)ceil($g['n']/$size);}
        elseif($i===$s['index']){
            ivrAssert($s['offset']<$g['n']&&$s['offset']%$size===0,'CHECKPOINT_OFFSET');
            $done+=$s['offset'];$completed+=intdiv($s['offset'],$size);
        }
    }
    ivrAssert($total===$s['total']&&$batches===$s['batches']&&$done===$s['done']&&$completed===$s['completed']&&$done<$total,'CHECKPOINT_COUNTER_MISMATCH');
}

/** The active plan identity (including its original version) is preserved.
 * Record lineage; revoke the old receipt/ticket/arming, and force a preview.
 * Every other field, including groups, cursor, progress, and stats stays intact. */
function ivrRebind(array $s,string $new,array $changes,string $backup,array $proof=[]):array{
    $old=$s['version'];$s['version']=$new;
    $s['version_recovery']=['previous_version'=>$old,'new_version'=>$new,'plan_origin_version'=>$old,
        'recovered_at_utc'=>gmdate('c'),'reviewed_changes'=>$changes,'compatibility_proof'=>$proof,'backup_sha256'=>$backup];
    $s['rev']++;$s['armed']=false;$s['auto']=false;$s['phase']='preview';$s['receipt']=null;$s['until']=0;
    unset($s['approval'],$s['error'],$s['survey']);
    return $s;
}

function ivrPrivateFile(string $p):void{
    ivrAssert(is_file($p)&&!is_link($p)&&!(fileperms($p)&0077),'PRIVATE_FILE');
}
function ivrBackup(string $p,string $bytes):void{
    $f=fopen($p,'xb');ivrAssert(is_resource($f),'BACKUP_CREATE');
    try{
        ivrAssert(chmod($p,0600),'BACKUP_PERMISSIONS');clearstatcache(true,$p);ivrPrivateFile($p);
        ivrAssert(fwrite($f,$bytes)===strlen($bytes)&&fflush($f),'BACKUP_WRITE');
        if(function_exists('fsync'))ivrAssert(fsync($f),'BACKUP_SYNC');
    }finally{fclose($f);}
    ivrPrivateFile($p);ivrAssert(hash_file('sha256',$p)===hash('sha256',$bytes),'BACKUP_VERIFY');
}

/** Narrow exception for the actual observed run. Do not silently use the
 * journal route as a generic override of any future footprint or cursor. */
function ivrJournalEligible(array $s,string $version):bool{
    return ($s['plan']??null)===IVR_PLAN&&($s['version']??null)===IVR_JOURNAL_OLD&&$version===IVR_JOURNAL_NEW
        &&($s['completed']??null)===85&&($s['done']??null)===1430&&($s['total']??null)===75091&&($s['batches']??null)===3918
        &&($s['busy']??null)===false;
}

/** Validate every completed unit with the current production preview engine.
 * The current inventory is reconstructed from all sealed manifests by the
 * real lotInventory(), not from a partial report. Each production preview
 * rebuilds canonical jobs, checks proof files, actual DB pins, cutover and
 * safety, and migrationUnit returns existing=true ONLY for a matching body
 * hash in prisma_migration_v3 and verified committed destination data.
 * Any absent ledger row, conflict or changed source blocks recovery. The
 * original durable state is not modified until ALL receipts are verified. */
function ivrJournalProof(array $c,array $s,array &$report,callable $inventory,callable $preview,?callable $heartbeat=null):array{
    ivrAssert($c['scope']==='INITIAL_DOCUMENTS'&&$c['environment']==='production','JOURNAL_SCOPE');
    $report['journal_reconciliation']=['status'=>'CHECKING','expected_lots'=>$s['completed'],'expected_units'=>$s['done'],'verified_lots'=>0,'verified_units'=>0];
    if($heartbeat)$heartbeat($report);
    $groups=$inventory($c);
    ivrAssert($groups===$s['groups'],'JOURNAL_INVENTORY_CHANGED');
    $cursor=lotInit($c,$groups,$s['version']);
    ivrAssert($cursor['plan']===$s['plan']&&$cursor['total']===$s['total']&&$cursor['batches']===$s['batches'],'JOURNAL_PLAN_CHANGED');
    $receipts=[];$safety=null;
    for($i=0;$i<$s['completed'];$i++){
        $g=lotCurrent($c,$cursor);
        ivrAssert(($g['class']??null)==='INVOICE'&&ivrSha($g['manifest']??null)&&$g['limit']>0,'JOURNAL_PREFIX_SCOPE');
        $p=$c['config'];$p['migration_scope']='INITIAL_DOCUMENTS';$p['authorization']=null;
        $p['document_plan']=$c['document_plan'];
        $p['request']=['kind'=>'INITIAL_DOCUMENTS','manifest'=>$g['manifest'],'offset'=>$g['start'],'limit'=>$g['limit']];
        // Preview callback is fixed by ivrProductionJournal() in the real CLI;
        // injectable here only to test the read-only, strict result contract.
        $v=$preview($p);
        ivrAssert(is_array($v)&&ivrSha($v['hash']??null)&&is_array($v['receipt']??null),'JOURNAL_RECEIPT');
        $r=$v['receipt'];
        ivrAssert(($r['mode']??null)==='preview'&&ivrSha($r['plan']??null)&&ivrSha($r['safety']??null)
            &&is_array($r['results']??null)&&array_is_list($r['results'])&&count($r['results'])===$g['limit'],'JOURNAL_RECEIPT');
        if($safety===null)$safety=$r['safety'];
        ivrAssert(hash_equals($safety,$r['safety']),'JOURNAL_FISCAL_DRIFT');
        foreach($r['results'] as $entry){
            ivrAssert(is_array($entry)&&ivrSha($entry['digest']??null),'JOURNAL_RECEIPT');
            ivrAssert(($entry['existing']??null)===true,'JOURNAL_NOT_COMMITTED');
        }
        $receipts[]=['manifest'=>$g['manifest'],'offset'=>$g['start'],'limit'=>$g['limit'],'receipt'=>$v['hash']];
        lotNext($cursor,$g,['n'=>$g['limit']]);
        $report['journal_reconciliation']['verified_lots']=$cursor['completed'];
        $report['journal_reconciliation']['verified_units']=$cursor['done'];
        if($heartbeat&&($cursor['completed']%16===0||$cursor['completed']===$s['completed']))$heartbeat($report);
    }
    foreach(['index','offset','after','completed','done','total','batches'] as $key)
        ivrAssert($cursor[$key]===$s[$key],'JOURNAL_CURSOR_CHANGED');
    ivrAssert($safety!==null&&count($receipts)===$s['completed'],'JOURNAL_INCOMPLETE');
    $report['journal_reconciliation']['status']='VERIFIED';
    $report['journal_reconciliation']['receipts_sha256']=lotId($receipts);
    return ['summary'=>$report['journal_reconciliation'],'receipts'=>$receipts,'fiscal_safety'=>$safety];
}

/** The actual fallback uses only the existing inventory and production preview
 * methods. Receipts are private content-addressed files, no DB writes. The
 * engine never receives 'apply', and no previous preview is used as approval.
 * Confirm the receipt belongs to the exact request, cutover and selected plan. */
function ivrProductionJournal(array $c,array $s,array &$report):array{
    lotEngine($c);
    return ivrJournalProof($c,$s,$report,'lotInventory',static function(array $p):array{
        $hash=production($p,'preview');
        $r=prodEvidence($p['private'],$hash);
        $cutover=prodCutoverPolicy($p,$p['private']);
        $m=prodEvidence($p['private'],$p['request']['manifest']);
        $parts=['production-batch-v5',$cutover['binding'],$p['request'],$p['pins'],$p['release'],$p['snapshot'],prodRoles($p),$p['document_plan']];
        if(prodInitialDocumentClock($m)==='UTC')$parts[]='DOC_CLOCK_UTC_V1';
        ivrAssert(($r['plan']??null)===prodHash($parts),'JOURNAL_RECEIPT_SCOPE');
        ivrAssert(is_int($r['time']??null)&&$r['time']<=time()&&$r['time']>=time()-1800,'JOURNAL_RECEIPT_STALE');
        return ['hash'=>$hash,'receipt'=>$r];
    },static function(array $r)use($c):void{
        $r['status']='CHECKING';lotSave($c['state'].'/version-recovery-report.json',$r);
    });
}

/** The actual recovery uses the same exclusive lock as browser/cron. The
 * original bytes are preserved before any state replacement. */
function ivrRecover(array $c,string $root,array &$report,string $expectedPlan=IVR_PLAN):void{
    ivrAssert(($c['environment']??null)==='production'&&($c['scope']??null)==='INITIAL_DOCUMENTS'&&($c['run']??null)===IVR_RUN,'WRONG_RUN');
    $dir=realpath($c['state']);
    ivrAssert(is_string($dir)&&$dir===$c['state']&&is_dir($dir)&&!(fileperms($dir)&0077),'PRIVATE_STATE');
    $lockPath=$dir.'/migration.lock';
    ivrAssert(!is_link($lockPath)&&(!file_exists($lockPath)||is_file($lockPath)),'PRIVATE_LOCK');
    $lock=fopen($lockPath,'c');ivrAssert(is_resource($lock),'LOCKED');
    try{
        ivrAssert(flock($lock,LOCK_EX|LOCK_NB),'LOCKED');
        $file=$dir.'/'.lotId([$c['environment'],$c['run']]).'.json';
        ivrPrivateFile($file);$raw=file_get_contents($file);ivrAssert(is_string($raw),'STATE_READ');
        $s=json_decode($raw,true,128,JSON_THROW_ON_ERROR);
        ivrAssert(is_array($s)&&($s['plan']??null)===$expectedPlan&&ivrSha($s['version']??null),'WRONG_PLAN');
        $input=ivrInputs($root,$c);$version=lotVersion($c);
        ivrAssert(ivrSha($version)&&hash_equals($version,lotId($input)),'VERSION_ALGORITHM_MISMATCH');
        $report+=['plan'=>$s['plan'],'previous_version'=>$s['version'],'current_version'=>$version,
            'completed'=>$s['completed']??null,'done'=>$s['done']??null,'total'=>$s['total']??null,'batches'=>$s['batches']??null,
            'busy'=>$s['busy']??null,'phase'=>$s['phase']??null];
        if(hash_equals($s['version'],$version)){
            ivrAssert(($s['busy']??null)===false,'UNCERTAIN_STEP');
            $report['status']='ALREADY_COMPATIBLE';
            $report['recovery_previously_recorded']=isset($s['version_recovery']);
            return;
        }
        ivrValidateCheckpoint($c,$s,$expectedPlan);
        $journalProof=null;
        if(ivrJournalEligible($s,$version)){
            // V2 already exhausted the reviewed candidates for this exact pair
            // on PAY PROD. Reconcile the prefix independently instead of guessing.
            $report['recovery_method']='CURRENT_ENGINE_JOURNAL_RECONCILIATION';
            $journalProof=ivrProductionJournal($c,$s,$report);
            $changes=['current_engine'=>'RECONCILED_ALL_COMPLETED_UNITS'];
        }else{
            $changes=ivrProve($input,$root.'/private/migration/lots',$s['version'],$report);
        }
        if(!is_array($changes)){
            // Old aggregate alone cannot identify unreviewed changes. Provide
            // only recent relative filenames/times (never content or config hashes).
            $latest=[];foreach(array_keys($input[0]) as $path){
                $mtime=filemtime($path);if(is_int($mtime))$latest[substr($path,strlen($root)+1)]=$mtime;
            }
            arsort($latest,SORT_NUMERIC);$report['latest_fingerprinted_files_utc']=array_map(static fn($t)=>gmdate('c',$t),array_slice($latest,0,20,true));
            throw new DomainException('NO_SAFE_MATCH');
        }
        $stages=$report['conditional_stages']??[];
        if($stages){
            $m=$root.'/private/migration/';$planVersions=ivrTransitions()['lots/document-plan.php'];
            if(($input[0][$m.'lots/document-plan.php']??null)===$planVersions[5])
                ivrAssert(($input[0][$m.'lots/pending-issue.php']??null)===ivrPendingHash(),'PENDING_DEPENDENCY_CHANGED');
            ivrCheckSealedPlan($c,$s,$stages,$report);
        }
        // Re-read the complete current footprint and the state under lock immediately
        // before backing up; no FTP/deploys are allowed during this operation.
        ivrAssert(hash_equals($version,lotVersion($c))&&hash_equals($version,lotId(ivrInputs($root,$c))),'VERSION_CHANGED_DURING_RECOVERY');
        ivrAssert(file_get_contents($file)===$raw,'STATE_CHANGED_DURING_RECOVERY');
        $digest=hash('sha256',$raw);
        $backup=basename($file,'.json').'.before-version-recovery-'.$digest.'.bak';
        $backupPath=$dir.'/'.$backup;
        if(file_exists($backupPath)){ivrPrivateFile($backupPath);ivrAssert(hash_file('sha256',$backupPath)===$digest,'BACKUP_VERIFY');}
        else ivrBackup($backupPath,$raw);
        $report['backup']=$backup;$report['backup_sha256']=$digest;
        $next=ivrRebind($s,$version,$changes,$digest,['conditional_stages'=>$stages,'sealed_plan_check'=>$report['sealed_plan_check']??null,'shared_hash_proof'=>$report['shared_hash_proof']??[],'journal_reconciliation'=>$journalProof]);
        ivrAssert(file_get_contents($file)===$raw&&hash_equals($version,lotVersion($c)),'CHANGED_BEFORE_SAVE');
        lotSave($file,$next);
        ivrPrivateFile($file);
        ivrAssert(file_get_contents($file)===json_encode($next,JSON_THROW_ON_ERROR),'STATE_VERIFY');
        $report['status']='RECOVERED';$report['reviewed_changes']=$changes;
        $report['phase']='preview';$report['armed']=false;$report['auto']=false;
    }finally{fclose($lock);}
}

function ivrMain():int{
    umask(0077);ini_set('display_errors','0');
    $report=['tool'=>'INITIAL_DOCUMENTS_VERSION_RECOVERY_V3','run'=>IVR_RUN,'time_utc'=>gmdate('c'),'status'=>'BLOCKED','database_writes'=>false];
    $dir=null;$exit=1;
    try{
        define('PRISMA_BATCH_PRIVATE',true);
        $root=realpath(dirname(__DIR__,3));ivrAssert(is_string($root),'LAYOUT');
        require $root.'/private/migration/lots/bootstrap.php';
        $c=lotConfig();
        ivrAssert($c['environment']==='production'&&$c['scope']==='INITIAL_DOCUMENTS'&&$c['run']===IVR_RUN,'WRONG_RUN');
        $dir=realpath($c['state']);ivrAssert(is_string($dir)&&$dir===$c['state']&&!(fileperms($dir)&0077),'PRIVATE_STATE');
        ivrRecover($c,$root,$report);$exit=0;
    }catch(Throwable $e){
        $report['status']='BLOCKED';$report['code']=$e instanceof DomainException&&preg_match('/\A[A-Z0-9_]{1,80}\z/D',$e->getMessage())?$e->getMessage():'RECOVERY_ERROR';
    }
    if(is_string($dir)&&is_dir($dir)&&!(fileperms($dir)&0077)){
        try{lotSave($dir.'/version-recovery-report.json',$report);}
        catch(Throwable){$report['report_file_error']=true;$exit=1;}
    }
    echo json_encode($report,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
    return $exit;
}

// Inclusion is allowed only for private CLI tests; an HTTP request never executes.
if(PHP_SAPI!=='cli')exit(1);
if(realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){
    if(($argc??0)!==1)exit(1);
    exit(ivrMain());
}
