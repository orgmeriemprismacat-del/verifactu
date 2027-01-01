<?php
declare(strict_types=1);
// Independent, private CLI executor. Never modifies the original preview,
// original migration states, SIF, fiscal flags, or any tables other than
// the two document fields on the exact sealed historical WEB keys.
if(PHP_SAPI!=='cli')exit(1);
define('PRISMA_WEB2_RECOVERY_LIBRARY',true);
require_once __DIR__.'/web-prod-phase2-recovery-cron.php';

final class WebProdPhase2Online
{
    const PREVIEW='a344fd16aed3d912f4d7667cad61e581a7990843bc02f224c2036499a3a79822';
    const SLICE=50;
    const SLICES=2380;
    const HOLD_CODES=['SOURCE_MISSING','SOURCE_DRIFT','TARGET_MISSING','OWNER_DRIFT','DOCUMENT_IDENTITY_DRIFT','DOCUMENT_VALUE_DRIFT'];
    static function ck(bool $b,string $code):void{WebProdPhase2Execution::ck($b,$code);}
    static function scope():string{return MigrationInitialSource::hash(['WEB2_ONLINE_DOC_FIELDS_V1',WebProdPhase2Recovery::scope(),self::PREVIEW,self::SLICE,self::HOLD_CODES]);}
    static function preview(array $p,string $recoveryBinding):void{
        self::ck(($p['status']??null)==='FINISHED'&&($p['plan_sha256']??null)===WebProdPhase2Execution::PLAN
            &&($p['recovery_scope_sha256']??null)===WebProdPhase2Recovery::scope()&&($p['binding']??null)===$recoveryBinding
            &&($p['state']['binding']??null)===$recoveryBinding&&WebProdPhase2Recovery::finished($p['state']??[])
            &&($p['state']['written']??null)===0&&($p['state']['confirmed']??null)===0&&($p['state']['present']??null)===0
            &&($p['authorization']??null)==='NONE','WEB2O_PREVIEW');
    }
    static function part(int $i):array{
        self::ck($i>=0&&$i<self::SLICES,'WEB2O_SLICE');
        return [intdiv($i,10),($i%10)*self::SLICE,min(self::SLICE,WebProdPhase2Execution::N-$i*self::SLICE)];
    }
    static function backup(array $r,string $schema,int $now):void{
        $at=$r['backup_at']??null;
        $t=is_string($at)&&preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D',$at)?strtotime($at):false;
        self::ck(($r['database']??null)===$schema&&($r['includes_inscripcions']??null)===true
            &&is_string($r['backup_reference']??null)&&strlen(trim($r['backup_reference']))>=5&&strlen($r['backup_reference'])<=512
            &&$t!==false&&$t<=$now&&$t>=$now-172800,'WEB2O_BACKUP_RECEIPT');
    }
    static function permitTemplate(string $backup,string $binding,int $now):array{
        return ['online_scope_sha256'=>self::scope(),'plan_sha256'=>WebProdPhase2Execution::PLAN,'preview_sha256'=>self::PREVIEW,
            'confirmation'=>'APLICAR WEB DOC_FIELDS ONLINE '.self::PREVIEW,'online_row_batches'=>true,'executor_binding_sha256'=>$binding,'backup_receipt_sha256'=>$backup,'expires_at'=>$now+82800];
    }
    static function permit(array $v,string $backup,string $binding,int $now):void{
        $expect=self::permitTemplate($backup,$binding,$now);unset($expect['expires_at']);
        foreach($expect as $k=>$x)self::ck(($v[$k]??null)===$x,'WEB2O_PERMIT');
        self::ck(MigrationInitialSource::hex($backup)&&MigrationInitialSource::hex($binding)&&is_int($v['expires_at']??null)&&$v['expires_at']>$now&&$v['expires_at']<=$now+86400,'WEB2O_PERMIT');
    }
    // A changed target row is not a changed identity. The sealed source hash,
    // target ID, immutable origin claim and exact document identifier all have
    // to agree. No other original column on the live target is authoritative
    // for the two document fields; it is preserved during the locked readback.
    static function decision(array $item,?array $src,?array $target,?string $owner,array $spec):string{
        if($item['status']!=='DOCUMENT_FIELDS_CANDIDATE')return 'EXCLUDED';
        if(in_array($item['key'][0],WebProdPhase2Recovery::HOLD,true))return 'ORIGINAL_HOLD';
        if($src===null)return 'SOURCE_MISSING';
        if(MigrationInitialSource::key($src,$spec['pk'])!==$item['key']||MigrationInitialSource::digest($src,$spec['cols'])!==$item['source_hash'])return 'SOURCE_DRIFT';
        if($target===null)return 'TARGET_MISSING';
        if($owner!==$item['source_hash']||MigrationInitialSource::key($target,$spec['pk'])!==$item['key'])return 'OWNER_DRIFT';
        if(($src['DNI']??null)!==($target['DNI']??null))return 'DOCUMENT_IDENTITY_DRIFT';
        $after=$item['after']??null;$before=$item['before']??null;$type=migrationDocumentType($src['DNI']??null);
        self::ck($type!==null&&$after===['TIPUS_DOCUMENT'=>$type,'PAIS_EMISSOR_DOCUMENT'=>'ES']
            &&is_array($before)&&array_keys($before)===WebProdPhase2Execution::DOC
            &&$before!==$after&&in_array($item['proof']??null,['ORIGINAL_CHECKSUM','ORIGINAL_CHECKSUM_AND_DEV'],true),'WEB2O_PLAN_DOCUMENT');
        $present=true;
        foreach($after as $f=>$v){
            self::ck(in_array($before[$f],[null,'',$v],true)&&array_key_exists($f,$target),'WEB2O_PLAN_BEFORE');
            $current=$target[$f];if($current===$v)continue;
            $present=false;
            // Accept both representations of missing only if the sealed value
            // was missing. Never replace a non-empty incompatible value.
            if(!in_array($before[$f],[null,''],true)||!in_array($current,[null,''],true))return 'DOCUMENT_VALUE_DRIFT';
        }
        return $present?'PRESENT':'WRITE';
    }
    static function index(array $rows,string $key):array{
        $out=[];foreach($rows as $r){self::ck(isset($r[$key])&&!isset($out[(string)$r[$key]]),'WEB2O_DUPLICATE_KEY');$out[(string)$r[$key]]=$r;}return $out;
    }
    static function slice(PDO $src,PDO $web,array $spec,array $items):array{
        self::ck(count($items)>0&&count($items)<=self::SLICE&&$src->inTransaction()&&$web->inTransaction(),'WEB2O_TRANSACTION');
        $eligible=array_values(array_filter($items,fn($i)=>$i['status']==='DOCUMENT_FIELDS_CANDIDATE'&&!in_array($i['key'][0],WebProdPhase2Recovery::HOLD,true)));
        $original=[];$target=[];$owner=[];$updates=[];$out=[];
        if($eligible){
            $keys=array_column($eligible,'key');[$w,$a]=MigrationInitialReconciliation::filter(['ID'],$keys);
            $cols=MigrationInitialReconciliation::columns($spec['cols']);
            $original=self::index(MigrationAnalysisDb::query($src,'SELECT '.$cols.' FROM inscripcions WHERE '.$w.' ORDER BY ID',$a),'ID');
            $select='SELECT '.$cols.','.MigrationInitialReconciliation::columns(WebProdPhase2Execution::EXTRA).' FROM inscripcions FORCE INDEX (PRIMARY) WHERE '.$w.' ORDER BY ID';
            $target=self::index(WebProdPhase2Execution::query($web,$select.' FOR UPDATE',$a),'ID');
            $claimKeys=array_map(fn($k)=>[MigrationInitialSource::hash($k)],$keys);[$f,$ca]=MigrationInitialReconciliation::filter(['key_hash'],$claimKeys);
            $owner=self::index(WebProdPhase2Execution::query($web,'SELECT key_hash,row_hash FROM prisma_web_origin FORCE INDEX (PRIMARY) WHERE table_name=? AND '.$f.' ORDER BY key_hash FOR UPDATE',['inscripcions',...$ca]),'key_hash');
        }
        foreach($items as $item){
            $id=$item['key'][0];$d=self::decision($item,$original[$id]??null,$target[$id]??null,$owner[MigrationInitialSource::hash($item['key'])]['row_hash']??null,$spec);
            if($d==='WRITE'){$updates[$item['after']['TIPUS_DOCUMENT']][]=$id;$target[$id]=array_replace($target[$id],$item['after']);$d='WRITTEN';}
            $out[]=['id'=>$id,'outcome'=>$d];
        }
        foreach($updates as $type=>$ids){
            self::ck(!array_intersect($ids,WebProdPhase2Recovery::HOLD),'WEB2O_ORIGINAL_HOLD_WRITE');
            $q=$web->prepare('UPDATE inscripcions SET TIPUS_DOCUMENT=?,PAIS_EMISSOR_DOCUMENT=?,antibug=antibug WHERE ID IN ('.implode(',',array_fill(0,count($ids),'?')).')');
            $q->execute([$type,'ES',...$ids]);$n=$q->rowCount();$q->closeCursor();
            self::ck(migrationLastWriteWarning($web)===false&&$n===count($ids),'WEB2O_WRITE_WARNING_OR_COUNT');
        }
        if($eligible&&$updates){
            $readback=self::index(WebProdPhase2Execution::query($web,$select.' FOR UPDATE',$a),'ID');
            self::ck($readback===$target,'WEB2O_READBACK_DRIFT');
        }
        return $out;
    }
    static function initial(string $binding):array{
        return ['binding'=>$binding,'slice'=>0,'rows'=>0,'counts'=>array_fill_keys(array_keys(WebProdPhase2Execution::COUNTS),0),'written'=>0,'present'=>0,'original_holds'=>0,'new_holds'=>0];
    }
    static function state(array $s,string $binding):void{
        self::ck(($s['binding']??null)===$binding&&is_int($s['slice']??null)&&$s['slice']>=0&&$s['slice']<=self::SLICES
            &&($s['rows']??null)===min(WebProdPhase2Execution::N,$s['slice']*self::SLICE)
            &&is_array($s['counts']??null)&&array_keys($s['counts'])===array_keys(WebProdPhase2Execution::COUNTS)&&array_sum($s['counts'])===$s['rows'],'WEB2O_STATE');
        foreach($s['counts'] as $k=>$n)self::ck(is_int($n)&&$n>=0&&$n<=WebProdPhase2Execution::COUNTS[$k],'WEB2O_STATE_COUNTS');
        foreach(['written','present','original_holds','new_holds'] as $k)self::ck(is_int($s[$k]??null)&&$s[$k]>=0,'WEB2O_STATE_OUTCOMES');
        self::ck($s['original_holds']<=2&&$s['written']+$s['present']+$s['original_holds']+$s['new_holds']===$s['counts']['DOCUMENT_FIELDS_CANDIDATE'],'WEB2O_STATE_OUTCOMES');
        if($s['slice']===self::SLICES)self::ck($s['counts']===WebProdPhase2Execution::COUNTS&&$s['original_holds']===2,'WEB2O_TOTALS');
    }
    static function advance(array $s,array $receipt,array $items,string $batch):array{
        self::ck(($receipt['binding']??null)===$s['binding']&&($receipt['slice']??null)===$s['slice']&&($receipt['batch_sha256']??null)===$batch
            &&is_array($receipt['outcomes']??null)&&array_is_list($receipt['outcomes'])&&count($receipt['outcomes'])===count($items),'WEB2O_CHUNK_RECEIPT');
        foreach($items as $i=>$item){
            $o=$receipt['outcomes'][$i];$id=$item['key'][0];$s['counts'][$item['status']]++;
            self::ck(($o['id']??null)===$id,'WEB2O_RECEIPT_KEY');$d=$o['outcome']??null;
            if($item['status']!=='DOCUMENT_FIELDS_CANDIDATE')self::ck($d==='EXCLUDED','WEB2O_RECEIPT_EXCLUSION');
            elseif(in_array($id,WebProdPhase2Recovery::HOLD,true)){self::ck($d==='ORIGINAL_HOLD','WEB2O_RECEIPT_HOLD');$s['original_holds']++;}
            elseif($d==='WRITTEN')$s['written']++;
            elseif($d==='PRESENT')$s['present']++;
            else{self::ck(in_array($d,self::HOLD_CODES,true),'WEB2O_RECEIPT_OUTCOME');$s['new_holds']++;}
        }
        $s['slice']++;$s['rows']+=count($items);self::state($s,$s['binding']);return $s;
    }
    static function reconcile(string $work,string $input,array $refs,array $state):array{
        // Reconcile private receipts against the exact manifest, not against a
        // live global census or an across-the-board post-cut snapshot.
        self::state($state,$state['binding']);self::ck($state['slice']===self::SLICES,'WEB2O_AUDIT_INCOMPLETE');
        $audit=self::initial($state['binding']);$after=[];$held=[];$reasons=[];
        foreach($refs as $page=>$ref){
            $b=MigrationPreparation::read($input.'/'.$ref['file'],16777216,$ref['sha256']);
            $p=WebProdPhase2Execution::validatePage($b,$ref,$after);$after=$p['end'];
            for($offset=0;$offset<$ref['rows'];$offset+=self::SLICE){
                $items=array_slice($b['rows'],$offset,self::SLICE);
                $r=MigrationPreparation::read($work.sprintf('/slice-%06d.json',$audit['slice']),65536);
                $audit=self::advance($audit,$r,$items,$ref['sha256']);
                foreach($r['outcomes'] as $o)if($o['outcome']==='ORIGINAL_HOLD'||in_array($o['outcome'],self::HOLD_CODES,true)){
                    $held[]=$o;$reasons[$o['outcome']]=($reasons[$o['outcome']]??0)+1;
                }
            }
        }
        self::ck($audit===$state&&count($held)===$state['original_holds']+$state['new_holds'],'WEB2O_AUDIT_MISMATCH');
        return ['scope_sha256'=>self::scope(),'preview_sha256'=>self::PREVIEW,'counts_by_reason'=>$reasons,'holds'=>$held];
    }
    static function contention(Throwable $e):bool{return $e instanceof PDOException&&in_array((int)($e->errorInfo[1]??0),[1205,1213,3572],true);}
}

if(defined('PRISMA_WEB2_ONLINE_LIBRARY')&&PRISMA_WEB2_ONLINE_LIBRARY===true)return;
if(isset($argc)&&$argc!==1){echo "WEB2O_ERROR ARGUMENTS\n";exit(1);}
ini_set('display_errors','0');umask(0077);
$stage='RUNTIME';$work=null;$lock=null;$src=null;$web=null;$s=null;$active=false;$mode='check';
try{
    $pay=dirname(__DIR__,3);require_once $pay.'/config/load-runtime-secrets.php';
    WebProdPhase2Online::ck(getenv('SIF_ENV')==='production','WEB2_PROD_ONLY');
    $input=dirname(__DIR__,2).'/migration-data/web-prod-phase2/'.WebProdPhase2Execution::RUN;$old=$input.'/execution';$recovery=$old.'/recovery';
    foreach([$input,$old,$recovery] as $path)WebProdPhase2Online::ck(is_dir($path)&&realpath($path)===$path&&(fileperms($path)&0077)===0,'PATH');
    $stage='LOCK';WebProdPhase2Online::ck(is_file($old.'/lock')&&!is_link($old.'/lock'),'PATH');
    $lock=fopen($old.'/lock','r+');WebProdPhase2Online::ck(is_resource($lock),'PATH');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "WEB2O_BUSY\n";exit;}
    $work=$old.'/online';MigrationPreparation::privateDir($work);$active=true;
    $stage='PROOF';
    $prefix=MigrationPreparation::read($old.'/preview-state.json',65536,WebProdPhase2Recovery::PREFIX);
    $diag=MigrationPreparation::read($old.'/last-page-diagnostic.json',1048576,WebProdPhase2Recovery::DIAGNOSTIC);WebProdPhase2Recovery::proof($prefix,$diag);
    $pr=MigrationPreparation::read($recovery.'/preview.json',65536,WebProdPhase2Online::PREVIEW);
    $p=MigrationPreparation::read($input.'/plan.json',16777216,WebProdPhase2Execution::PLAN);$refs=WebProdPhase2Execution::plan($p);
    WebProdPhase2Online::ck($refs[237]['sha256']===$diag['last_batch_sha256'],'WEB2O_LAST_PROOF');
    // No original or recovery apply can coexist with this independent online run.
    foreach([$old.'/permit.json',$old.'/apply-state.json',$old.'/preview.json',$recovery.'/permit.json',$recovery.'/apply-state.json'] as $f)
        WebProdPhase2Online::ck(!file_exists($f)&&!is_link($f),'WEB2O_OTHER_APPLY_ARMED');
    $stage='CONFIG';$cfg=__DIR__.'/web-prod-phase2-execute.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;
    WebProdPhase2Online::ck(is_array($c)&&($c['mode']??null)==='preview'&&is_int($c['budget_seconds']??null)&&$c['budget_seconds']>=1&&$c['budget_seconds']<=12,'WEB2O_ORIGINAL_CONFIG');
    $rc=__DIR__.'/web-prod-phase2-recovery.local.php';
    if(file_exists($rc)||is_link($rc)){MigrationLiveAnalysis::sourceConfigPrivate($rc);$r=require $rc;WebProdPhase2Online::ck(is_array($r)&&($r['mode']??null)==='preview','WEB2O_OTHER_APPLY_ARMED');}
    $oc=__DIR__.'/web-prod-phase2-online.local.php';
    if(file_exists($oc)||is_link($oc)){MigrationLiveAnalysis::sourceConfigPrivate($oc);$o=require $oc;WebProdPhase2Online::ck(is_array($o)&&in_array($o['mode']??null,['check','apply'],true),'WEB2O_MODE');$mode=$o['mode'];}
    $write=$mode==='apply';
    if($write){
        require_once $pay.'/src/autoload.php';
        WebProdPhase2Online::ck(!Prisma\Sif\Service\FiscalRuntimeFlags::aeatEnabled()&&!Prisma\Sif\Service\FiscalRuntimeFlags::qrEnabled()&&getenv('SIF_AEAT_PRODUCTION_ENABLED')!=='1','WEB2_TRANSITIONAL_ONLY');
    }
    $pc=dirname(__DIR__).'/produccio/config.php';MigrationLiveAnalysis::sourceConfigPrivate($pc);$prod=require $pc;
    WebProdPhase2Online::ck(is_array($prod)&&is_array($prod['connections']['gestio']??null)&&is_array($prod['connections']['web']??null)
        &&is_array($prod['pins']['gestio']??null)&&is_array($prod['pins']['web']??null),'WEB2_PRODUCTION_CONFIG');
    $schema=$prod['pins']['web']['schema']??'web';WebProdPhase2Online::ck(in_array($schema,['web','web_prisma'],true),'WEB2_SCOPE');
    $stage='CONNECTIONS';
    $src=MigrationAnalysisDb::connect(WebProdPhase2Execution::bundle($prod['connections']['gestio']),'gestio',(string)($c['source_ca']??''));
    MigrationAnalysisDb::prepareSource($src,'direct-existing-account');$srcIdentity=WebProdPhase2Execution::pin($src,$prod['pins']['gestio'],'gestio');
    $web=MigrationAnalysisDb::connect(WebProdPhase2Execution::bundle($prod['connections']['web']),$schema,(string)($c['web_ca']??''),true);
    $webIdentity=WebProdPhase2Execution::pin($web,$prod['pins']['web'],'web');WebProdPhase2Execution::targetPlanPin($webIdentity,$p,$c['observed_read_identity']??null);
    MigrationInitialSource::prepareSession($web);if(!$write)MigrationAnalysisDb::prepareRead($web,$schema,true);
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
    $binding=MigrationInitialSource::hash([WebProdPhase2Online::scope(),hash_file('sha256',__FILE__),$recoveryBinding]);
    $stage='BACKUP';$bp=$work.'/backup-receipt.json';$backupHash=null;
    if(file_exists($bp)||is_link($bp)){
        MigrationLiveAnalysis::sourceConfigPrivate($bp);$backupHash=hash_file('sha256',$bp);$backup=MigrationPreparation::read($bp,65536,$backupHash);
        WebProdPhase2Online::backup($backup,$schema,time());
    }
    $statePath=$work.'/state.json';WebProdPhase2Online::ck(!is_link($statePath),'PATH');$s=is_file($statePath)?MigrationPreparation::read($statePath,65536):WebProdPhase2Online::initial($binding);
    WebProdPhase2Online::state($s,$binding);
    $status=$s['slice']===WebProdPhase2Online::SLICES?'ALREADY_FINISHED_NO_WRITES':($backupHash===null?'BACKUP_REQUIRED':'READY_NO_WRITES');$holdsHash=null;
    if(!$write){
        $stage='BATCH_FILES';
        foreach($refs as $ref){$path=$input.'/'.$ref['file'];WebProdPhase2Online::ck(is_file($path)&&!is_link($path)&&filesize($path)<16777216&&hash_equals($ref['sha256'],hash_file('sha256',$path)),'WEB2_BATCH_FILE');}
    }else{
        $stage='PERMIT';WebProdPhase2Online::ck($backupHash!==null,'WEB2O_BACKUP_REQUIRED');$ap=$work.'/permit.json';MigrationLiveAnalysis::sourceConfigPrivate($ap);
        $permit=MigrationPreparation::read($ap,65536);WebProdPhase2Online::permit($permit,$backupHash,$binding,time());
        // Session-only: no table/gap locking strategy or server setting changes.
        // Wait at most one second for competing live rows; yield and resume.
        WebProdPhase2Online::ck($web->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED')!==false
            &&$web->exec('SET SESSION innodb_lock_wait_timeout=1')!==false&&$web->exec('SET SESSION lock_wait_timeout=2')!==false
            &&(int)WebProdPhase2Execution::one($web,'SELECT @@session.innodb_lock_wait_timeout AS t')['t']===1,'WEB2O_SESSION');
        $stage='APPLY';$start=microtime(true);$status='IN_PROGRESS';$cachedPage=-1;$batch=null;
        while($s['slice']<WebProdPhase2Online::SLICES&&microtime(true)-$start<$c['budget_seconds']){
            WebProdPhase2Online::permit($permit,$backupHash,$binding,time());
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
    }
    $stage='REPORT';
    WebProdPhase2Online::ck(hash_equals(WebProdPhase2Online::PREVIEW,hash_file('sha256',$recovery.'/preview.json')),'WEB2O_PREVIEW_CHANGED');
    $report=['status'=>$status,'mode'=>$mode,'stage'=>$stage,'run'=>WebProdPhase2Execution::RUN,'online_scope_sha256'=>WebProdPhase2Online::scope(),
        'plan_sha256'=>WebProdPhase2Execution::PLAN,'preview_sha256'=>WebProdPhase2Online::PREVIEW,'backup_receipt_sha256'=>$backupHash,'database'=>$schema,
        'total_slices'=>WebProdPhase2Online::SLICES,'total_rows'=>WebProdPhase2Execution::N,'state'=>$s,'confirmed'=>$s['written']+$s['present'],
        'original_quarantine'=>WebProdPhase2Recovery::HOLD,'holds_sha256'=>$holdsHash,'coverage'=>'PER_SLICE_COMMITTED_OR_PRESENT_NO_GLOBAL_LIVE_CENSUS','authorization'=>$write?'PRIVATE_ONLINE_PERMIT':'NONE','updated_at'=>gmdate('c')];
    if(!$write&&$backupHash!==null)$report['permit_template']=WebProdPhase2Online::permitTemplate($backupHash,$binding,time());
    MigrationLiveAnalysis::atomic($work.'/report.json',$report);echo 'WEB2O_'.$status."\n";
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():MigrationAnalysisDb::error($e);
    foreach([$src,$web] as $db)if($db instanceof PDO)try{if($db->inTransaction())$db->rollBack();}catch(Throwable){}
    if($active&&$work!==null)try{MigrationLiveAnalysis::atomic($work.'/report.json',['status'=>'ERROR','mode'=>$mode,'stage'=>$stage,'code'=>$code,'state'=>$s,'updated_at'=>gmdate('c')]);}catch(Throwable){}
    error_log('MIGRATION_WEB2O stage='.$stage.' code='.$code);echo "WEB2O_ERROR ".$stage.' '.$code."\n";exit(1);
}finally{
    if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}
}
