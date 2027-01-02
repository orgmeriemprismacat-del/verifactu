<?php
declare(strict_types=1);
if (!defined('PRISMA_BATCH_PRIVATE')) exit(1);

/** Single-slot scheduler, private filesystem only. No SQL, no configuration
 * editing, no synthetic authorization. The owner performs every operation. */
final class MigrationMasterWorkflow
{
    const ACTIVE=['QUEUED','RUNNING','UNCERTAIN'];
    const MAX_JSON=33554432;
    static function need(bool $ok,string $code):void{if(!$ok)throw new DomainException($code);}
    static function tasks():array{return require __DIR__.'/tasks.php';}
    static function lane(string $id):string{
        return str_starts_with($id,'dev-graph-')||in_array($id,['priority-check','schema-check','services-check','production-check','complement','web-prepare','web-check','web-apply','web-apply-direct','pack-dev','economic-queue','economic-dev-export','economic-residual-stage','economic-prepare','economic-preview','economic-apply','economic-verify','pack-preview','pack-prepare','pack-apply','pack-reconcile'],true)?'A':'B';
    }
    static function runName(mixed $run):bool{return is_string($run)&&preg_match('/^[a-zA-Z0-9._-]{12,80}$/D',$run)===1&&!str_contains($run,'..');}
    static function safe(string $private,string $rel):string{
        self::need(realpath($private)===$private&&preg_match('~^[A-Za-z0-9_./-]+$~D',$rel)===1&&!str_contains($rel,'..')&&!str_starts_with($rel,'/'),'MASTER_PATH');
        $p=$private.'/'.$rel;$cur=$private;
        foreach(explode('/',$rel) as $piece){self::need($piece!==''&&$piece!=='.','MASTER_PATH');$cur.='/'.$piece;self::need(!is_link($cur),'MASTER_SYMLINK');}
        return $p;
    }
    static function privateFile(string $p):bool{
        return is_file($p)&&realpath($p)===$p&&!is_link($p)&&((fileperms($p)&0077)===0);
    }
    static function json(string $p):?array{
        if(!file_exists($p)&&!is_link($p))return null;
        self::need(self::privateFile($p)&&filesize($p)>0&&filesize($p)<=self::MAX_JSON,'MASTER_PRIVATE_FILE');
        $b=file_get_contents($p);self::need(is_string($b),'MASTER_READ');
        $r=json_decode($b,true,128,JSON_THROW_ON_ERROR);self::need(is_array($r),'MASTER_JSON');
        return ['value'=>$r,'sha'=>hash('sha256',$b)];
    }
    static function dir(string $private,bool $create=false):string{
        $p=self::safe($private,'migration-master-data');
        if($create&&!is_dir($p)){umask(0077);self::need(@mkdir($p,0700)||is_dir($p),'MASTER_DIR');}
        if(is_dir($p))self::need(realpath($p)===$p&&(fileperms($p)&0077)===0,'MASTER_DIR');
        elseif(file_exists($p))self::need(false,'MASTER_DIR');
        return $p;
    }
    static function lock(string $private){
        $dir=self::dir($private,true);$p=self::safe($private,'migration-master-data/lock');
        $f=@fopen($p,'x+');
        if(is_resource($f)){self::need(chmod($p,0600),'MASTER_LOCK');clearstatcache(true,$p);}
        else $f=@fopen($p,'c');
        self::need(is_resource($f),'MASTER_LOCK');
        if(!self::privateFile($p)||!flock($f,LOCK_EX|LOCK_NB)){fclose($f);throw new DomainException('MASTER_BUSY');}
        return $f;
    }
    static function state(string $private):array{
        self::dir($private);
        $r=self::json(self::safe($private,'migration-master-data/state.json'));
        $s=$r['value']??['format'=>'PRISMA_MIGRATION_MASTER_V2','rev'=>0,'job'=>null,'history'=>[]];
        self::need(($s['format']??null)==='PRISMA_MIGRATION_MASTER_V2'&&is_int($s['rev']??null)&&is_array($s['history']??null)&&array_key_exists('job',$s),'MASTER_STATE');
        $j=$s['job'];if($j!==null){
            self::need(is_array($j)&&is_string($j['task']??null)&&self::runName($j['run']??null)
                &&in_array($j['environment']??null,['production','development'],true)
                &&is_string($j['key']??null)&&hash_equals(hash('sha256',$j['environment']."\0".$j['task']."\0".$j['run']),$j['key'])
                &&in_array($j['status']??null,['QUEUED','RUNNING','UNCERTAIN','FINISHED','PAUSED','REVIEW'],true)
                &&is_bool($j['write']??null)&&is_array($j['pins']??null)&&is_int($j['expires']??null)&&is_int($j['ticks']??null),'MASTER_STATE_JOB');
        }
        return $s;
    }
    static function save(string $private,array &$s):void{
        $dir=self::dir($private,true);$p=self::safe($private,'migration-master-data/state.json');$s['rev']++;
        $tmp=tempnam($dir,'master-');self::need(is_string($tmp),'MASTER_SAVE');
        try{$b=json_encode($s,JSON_THROW_ON_ERROR);self::need(chmod($tmp,0600)&&file_put_contents($tmp,$b,LOCK_EX)===strlen($b)&&rename($tmp,$p),'MASTER_SAVE');}
        finally{if(is_file($tmp))unlink($tmp);}
    }
    static function blocked(array $s):bool{return in_array($s['job']['status']??null,self::ACTIVE,true)||(($s['job']['status']??null)==='PAUSED'&&($s['job']['write']??false)===true&&($s['job']['ticks']??0)>0);}
    static function descriptor(string $id,string $env,string $run):array{
        $t=self::tasks()[$id]??null;
        self::need(is_array($t)&&in_array($env,$t['env'],true)&&self::runName($run)&&($t['fixed']===null||$run===$t['fixed']),'MASTER_TASK');
        $t['extra']=array_map(static fn($p)=>str_replace('{run}',$run,$p),$t['extra']);
        return $t;
    }
    static function entryPath(string $private,array $t):string{
        if(in_array($t['entry'],['@scripts/comvive-production-db-connections.php','@scripts/comvive-production-services-readiness.php'],true))
            return self::safe(dirname($private),substr($t['entry'],1));
        return self::safe($private,$t['entry']);
    }
    static function configPins(string $private,array $t):array{
        $paths=array_unique(array_filter([$t['cfg'],...$t['extra'],'migration/lots/local.php','migration/produccio/config.php','migration/lots/analysis.local.php']));
        $out=[];
        foreach($paths as $rel){
            $p=self::safe($private,$rel);
            // Optional WEB recovery/backup files: absence is also pinned.
            if(!file_exists($p)&&!is_link($p)){self::need($rel!==$t['cfg']&&$rel!=='migration/lots/local.php','MASTER_CONFIG_MISSING');$out[$rel]=null;continue;}
            self::need(self::privateFile($p),'MASTER_CONFIG_PRIVATE');$out[$rel]=hash_file('sha256',$p);
        }
        $entry=self::entryPath($private,$t);self::need(is_file($entry)&&realpath($entry)===$entry,'MASTER_ENTRY_MISSING');
        $out[$t['entry']]=hash_file('sha256',$entry);
        foreach($out as $sha)self::need($sha===null||is_string($sha),'MASTER_HASH');
        return $out;
    }
    static function report(string $private,array $t,string $run):?array{
        $r=self::json(self::safe($private,str_replace('{run}',$run,$t['report'])));
        if(str_starts_with($t['entry'],'@scripts/')){
            // Both native probes write the same filename to private/logs or
            // private as fallback. Prefer the actual most recent observation.
            $paths=[$t['report'],basename($t['report'])];$newest=null;$time=-1;
            foreach($paths as $rel){$p=self::safe($private,$rel);if(!file_exists($p))continue;
                $candidate=self::json($p);$mtime=filemtime($p);
                if($mtime!==false&&$mtime>$time){$newest=$candidate;$time=$mtime;}}
            if($newest===null)return null;
            $r=$newest;
            if($t['entry']==='@scripts/comvive-production-services-readiness.php'){
                $valid=($r['value']['environment_verified']??false)===true&&($r['value']['environment']['ini_environment']??null)==='production';
            }else{
                $valid=($r['value']['environment']??null)==='production'&&($r['value']['mode']??null)==='READ_ONLY';
            }
            $r['value']['environment']='production';
            $r['value']['status']=$valid&&($r['value']['ok']??false)===true?'VERIFIED':'REVIEW_REQUIRED';
            return $r;
        }
        if($r===null)return null;
        $v=$r['value'];
        $formats=['migration-residual-supplement/dev-cron.php'=>'PRISMA_HELD_RESIDUAL_SUPPLEMENT_V1','migration-residual-supplement/prod-cron.php'=>'PRISMA_HELD_RESIDUAL_SUPPLEMENT_V1','migration-supplement/dev-cron.php'=>'PRISMA_HELD_SUPPLEMENT_V1','migration-supplement/prod-cron.php'=>'PRISMA_HELD_SUPPLEMENT_V1','migration-residual-stage/holds-cron.php'=>'PRISMA_GRAPH_HOLD_REVIEW_V1','migration-residual-stage/stage-cron.php'=>'PRISMA_RESIDUAL_STAGE_V1','migration-dev-graph/export-cron.php'=>'PRISMA_DEV_HISTORICAL_GRAPH_V1','migration-dev-graph/panel-apply-cron.php'=>'PRISMA_DEV_HISTORICAL_GRAPH_V1','migration-dev-graph/cron.php'=>'PRISMA_DEV_HISTORICAL_GRAPH_V1','migration-custody-preview/cron.php'=>'PRISMA_HISTORICAL_CUSTODY_PREVIEW_V1','migration-priority/cron.php'=>'PRISMA_MIGRATION_OPERATIONAL_PRIORITY_V1','migration-coverage/cron.php'=>'PRISMA_WEB_SIF_MIGRATION_COVERAGE_V1','migration-economics/cron.php'=>'PRISMA_MIGRATION_ECONOMIC_V1','migration-economic-final/cron.php'=>'PRISMA_HISTORICAL_ECONOMIC_FINAL_V1','migration-economic-final/dev-export-cron.php'=>'PRISMA_DEV_ECONOMIC_INCREMENT_V1','migration-economic-final/prepare-cron.php'=>'PRISMA_ECONOMIC_PREPARATION_V1','migration/lots/final-sif-audit-cron.php'=>'PROD_SIF_FINAL_RECONCILIATION_V1'];
        if(self::amountEntry($t))$formats[$t['entry']]='PRISMA_DEV_HISTORICAL_GRAPH_V1';
        if(isset($formats[$t['entry']]))self::need(($v['format']??null)===$formats[$t['entry']],'MASTER_REPORT_FORMAT');
        if(isset($v['run'])&&$v['run']!==$run){
            // A shared reader report can still belong to an older run.
            self::need(!str_contains($t['report'],'{run}')&&self::runName($v['run']),'MASTER_REPORT_RUN');return null;
        }
        if($t['runField']&&!isset($v['run'])){
            // Error reports may intentionally omit identity; do not adopt them.
            self::need(($v['status']??null)==='ERROR','MASTER_REPORT_RUN');
        }
        if(isset($v['environment']))self::need(is_string($v['environment']),'MASTER_REPORT_ENV');
        self::need(is_string($v['status']??null)&&preg_match('/^[A-Z0-9_]{2,80}$/D',$v['status'])===1,'MASTER_REPORT_STATUS');
        return $r;
    }
    static function terminal(array $t,?array $report):bool{
        if(!$report)return false;$v=$report['value'];$status=$v['status']??null;
        // ECON shares a report across stages. A later stage must never trigger earlier writes.
        if($t['mode']&&$t['mode'][0]==='operation'){
            $order=['queue'=>0,'preview'=>1,'apply'=>2,'verify'=>3];$mode=$v['mode']??null;
            $want=strtolower($t['mode'][1]);
            if(isset($order[$mode])&&$order[$mode]>$order[$want])return true;
            if($mode!==$want)return false;
        }
        if($t['write']&&str_contains($t['entry'],'web-prod-phase2-online')&&($v['mode']??null)==='check')return $status==='ALREADY_FINISHED_NO_WRITES';
        return in_array($status,$t['done'],true);
    }
    static function lotLock(string $private,array $c){
        $dir=$c['state']??null;self::need(is_string($dir)&&str_starts_with($dir,$private.'/')&&realpath($dir)===$dir&&(fileperms($dir)&0077)===0,'MASTER_LOT_STATE');
        $path=$dir.'/migration.lock';self::need(!is_link($path),'MASTER_LOT_LOCK');
        umask(0077);$f=fopen($path,'c');self::need(is_resource($f),'MASTER_LOT_LOCK');
        if(!flock($f,LOCK_EX|LOCK_NB)){fclose($f);throw new DomainException('MASTER_LOT_BUSY');}
        return $f;
    }
    static function lotIdle(string $private,array $c):void{
        // All persisted checkpoints, not just the selected run. Old paused
        // incomplete runs may exist, but no auto/armed/busy write is allowed.
        $dir=$c['state'];$n=0;
        foreach(new DirectoryIterator($dir) as $ent){
            if($ent->isDot()||!preg_match('/^[a-f0-9]{64}\.json$/D',$ent->getFilename()))continue;
            self::need(++$n<=2000,'MASTER_LOT_SCAN_LIMIT');
            $r=self::json($ent->getPathname());self::need($r!==null,'MASTER_LOT_STATE');$s=$r['value'];
            self::need(($s['busy']??null)===false&&empty($s['auto'])&&(($s['phase']??null)==='finished'||empty($s['armed'])),'MASTER_LOT_ACTIVE');
        }
    }
    static function amountEntry(array $t):bool{
        return in_array($t['entry'],['migration-dev-graph/amount-preview-cron.php','migration-dev-graph/amount-apply-cron.php','migration-dev-graph/amount-verify-cron.php'],true);
    }
    static function stageGuard(string $private,array $t,string $run,?array $report,bool $recovery=false):void{
        // A normalized historical receipt is accepted only by the explicit
        // direct entry, not by the old byte-exact permitted engine.
        if($t['write']&&$t['entry']==='migration/tools/web-prod-phase2-online-cron.php')
            self::need(($report['value']['proof_compatibility']??null)!=='DIRECT_ONLY','MASTER_WEB_PROOF_DIRECT_ONLY');
        if($t['mode']&&$t['mode'][0]==='operation'){
            $mode=$t['mode'][1];$r=$report['value']??[];
            if($mode==='APPLY')self::need(in_array($r['mode']??null,['preview','apply'],true)&&($r['status']??null)==='FINISHED','MASTER_PREVIEW_REQUIRED');
            if($mode==='VERIFY'&&!$recovery)self::need(in_array($r['mode']??null,['apply','verify'],true)&&($r['status']??null)==='FINISHED','MASTER_APPLY_REQUIRED');
        }
        if(self::amountEntry($t)||in_array($t['entry'],['migration-dev-graph/cron.php','migration-dev-graph/panel-apply-cron.php','migration-supplement/prod-cron.php','migration-residual-supplement/prod-cron.php'],true)){
            if(self::amountEntry($t)){
                $parent=self::json(self::safe($private,'migration-dev-graph-data/prod-historical-bulk-20270102-03/apply-report.json'))['value']??[];
                self::need(($parent['run']??null)==='prod-historical-bulk-20270102-03'&&($parent['status']??null)==='FINISHED'&&($parent['mode']??null)==='APPLY'&&($parent['preview_sha256']??null)==='2dfa7bc79bd14aafdcc3d805f473c3c0dbc508f06fcc63799eeba6aa8b42806a'&&is_int($parent['total']??null)&&$parent['total']>0&&($parent['processed']??null)===$parent['total'],'MASTER_GRAPH_PARENT_APPLY_REQUIRED');
            }
            $base=(self::amountEntry($t)?'migration-amount-residual-data/':match($t['entry']){'migration-supplement/prod-cron.php'=>'migration-supplement-prod-data/','migration-residual-supplement/prod-cron.php'=>'migration-residual-supplement-prod-data/',default=>'migration-dev-graph-data/'}).$run.'/';$mode=$t['mode'][1];
            if($mode==='APPLY'){
                $preview=self::json(self::safe($private,$base.'preview-report.json'))['value']??[];
                self::need(($preview['status']??null)==='FINISHED','MASTER_PREVIEW_REQUIRED');
                self::need(is_int($preview['ready_count']??null)&&$preview['ready_count']>0,'MASTER_GRAPH_NO_READY');
            }
            if($mode==='VERIFY')self::need((self::json(self::safe($private,$base.'apply-report.json'))['value']['status']??null)==='FINISHED','MASTER_APPLY_REQUIRED');
        }
        if($t['entry']==='pack-final-normalization/final-cron.php'){
            $base='migration-data/pack-final-normalization/'.$run.'/';
            $mode=$t['mode'][1];
            if($mode==='PREPARE')self::need(!file_exists(self::safe($private,$base.'apply-report.json'))&&!file_exists(self::safe($private,$base.'reconciliation-report.json')),'MASTER_DOWNSTREAM_EXISTS');
            if($mode==='APPLY')self::need(!file_exists(self::safe($private,$base.'reconciliation-report.json')),'MASTER_DOWNSTREAM_EXISTS');
            if($mode==='APPLY'){
                $prepared=self::json(self::safe($private,$base.'prepare-report.json'))['value']??[];
                self::need(($prepared['status']??null)==='SEALED','MASTER_PREPARE_REQUIRED');
                self::need(is_int($prepared['counts']['READY']??null)&&$prepared['counts']['READY']>0,'MASTER_PACK_NO_READY');
            }
            if($mode==='RECONCILE')self::need((self::json(self::safe($private,$base.'apply-report.json'))['value']['status']??null)==='APPLY_COMPLETE_RECONCILE_REQUIRED','MASTER_APPLY_REQUIRED');
        }
    }
    /** Only an authenticated, explicit panel APPLY creates operator evidence.
     * No modification of local PHP configurations or fabricated backup hashes. */
    static function panelGraphAuthorization(string $private,string $run,array $post,int $now,bool $amount=false):void{
        require_once self::safe($private,'migration-dev-graph/panel-authorization.php');
        $base=($amount?'migration-amount-residual-data/':'migration-dev-graph-data/').$run.'/';
        $preview=self::json(self::safe($private,$base.'preview-report.json'))['value']??[];
        self::need(($preview['run']??null)===$run&&DevGraphPanelAuthorization::hex($preview['report_sha256']??null),'MASTER_GRAPH_PREVIEW_REQUIRED');
        $sealed=self::json(self::safe($private,$base.$preview['report_sha256']));
        self::need($sealed!==null&&$sealed['sha']===$preview['report_sha256']&&($sealed['value']+['report_sha256'=>$sealed['sha']])===$preview,'MASTER_GRAPH_PREVIEW_SEAL');
        $p=self::safe($private,$base.DevGraphPanelAuthorization::FILE);
        $old=self::json($p);
        if($old!==null){
            DevGraphPanelAuthorization::validate($old['value'],$run,$preview['manifest_sha256'],$preview['report_sha256'],$now);
            self::need($old['value']['ready_count']===$preview['ready_count'],'MASTER_GRAPH_PREVIEW_SEAL');return;
        }
        // Cannot change the authority for a partially applied run.
        self::need(!file_exists(self::safe($private,$base.'apply-state.json'))&& !file_exists(self::safe($private,$base.'apply-report.json')),'MASTER_GRAPH_EXISTING_APPLY');
        $a=DevGraphPanelAuthorization::create($preview,$post,$now);
        self::need(realpath(dirname($p))===dirname($p)&&(fileperms(dirname($p))&0077)===0,'MASTER_PRIVATE_FILE');
        $b=json_encode($a,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);$tmp=tempnam(dirname($p),'operator-');
        self::need(is_string($tmp),'MASTER_SAVE');try{self::need(chmod($tmp,0600)&&file_put_contents($tmp,$b,LOCK_EX)===strlen($b)&&!file_exists($p)&&rename($tmp,$p),'MASTER_SAVE');}finally{if(is_file($tmp))unlink($tmp);}
    }
    static function canRecover(?array $held,string $id,string $run,string $env):bool{
        return $id==='economic-verify'&&$env==='production'&&($held['environment']??null)===$env
            &&($held['run']??null)===$run&&in_array($held['status']??null,['RUNNING','UNCERTAIN','PAUSED'],true)
            &&(($held['task']??null)==='economic-apply'||(($held['task']??null)==='economic-verify'&&($held['recovery']??false)===true));
    }
    /** One narrowly identified pre-lock boot failure: the old panel owner
     * rejected the byte-exact CRLF canonical engine before devGraphLock(),
     * hence before a transaction or state write. Do not repair general
     * UNCERTAIN jobs, replace authorizations, or rebind the sealed engine. */
    static function graphCrlfBootRepair(string $private,array $held,array $current):bool{
        if(($held['task']??null)!=='dev-graph-apply-panel'||($held['environment']??null)!=='production'||($held['run']??null)!=='prod-historical-bulk-20270102-03'||($held['status']??null)!=='UNCERTAIN'||($held['code']??null)!=='MASTER_OWNER_REVIEW'||($held['ticks']??null)!==1||($held['owner_status']??null)!==null||($held['report_sha']??null)!==null)return false;
        $entry='migration-dev-graph/panel-apply-cron.php';$old=$held['pins']??[];
        // Exact downloaded PROD files; original wrapper checks the raw SHA of
        // cron.php against the LF SHA and necessarily fails on these bytes.
        if(($old[$entry]??null)!=='de142b5f78610d6617981fb3dca65017bb352d2445bd03214f4d1c640e4ab46c'||($old['migration-dev-graph/cron.php']??null)!=='ee58dc7f4b661ebdd3dae0ec7490f04e1744a50c04ad04b5caaae6373e8d9a74'||($old['migration-dev-graph/panel-authorization.php']??null)!=='483e584d5cd4aa7e2a7039dfef4a8426769c4025dbba6da8acc8921c0adbe9de')return false;
        // Only the single reviewed patch in its LF or CRLF encoding is valid.
        if(!in_array($current[$entry]??null,['f0fcec66e070eb051b14deec2270ae1f100ce1c6bacd42fa4757bf63e1b7d476','cbcd4fa16762db9181e9571de2fd1305c1921a3c874ba59ac5c7f1ba90b4ef3c'],true))return false;
        $old[$entry]=$current[$entry];
        // The operator also switched graph.local.php to APPLY with the exact
        // same run, export, manifest, sealed preview, 15 s budget and null
        // manual permit. These are the reviewed PROD bytes (CRLF and LF).
        // Permit ONLY this pin transition from the observed original pin.
        // The CLI still validates the config and all sealed dependencies.
        $local='migration-dev-graph/graph.local.php';
        if(($old[$local]??null)!==($current[$local]??null)){
            if(($old[$local]??null)!=='09261b55aba37535eb82c3adcf6a017ddfbfd8c2f01109af662696052673f3b0'||!in_array($current[$local]??null,['c7bb6622919eb5186fc27a780e19d20c850cfc2208fa77bb66e92e2f28c6eb1d','3e25e3e97a806ed58409374748fc9aef1225e0133348635c8678edc501d40551'],true))return false;
            $old[$local]=$current[$local];
        }
        if($old!==$current)return false;
        $base='migration-dev-graph-data/'.$held['run'].'/';
        foreach(['apply-state.json','apply-report.json','verify-state.json','verify-report.json'] as $name)if(file_exists(self::safe($private,$base.$name)))return false;
        return true;
    }
    static function enqueue(string $private,array $c,array $post,array &$s,int $now):void{
        $id=$post['task']??null;$run=$post['run']??null;$env=$c['environment']??null;
        self::need(is_string($id)&&is_string($run)&&is_string($env),'MASTER_TASK');
        $t=self::descriptor($id,$env,$run);
        self::need($id!=='economic-dev-export','MASTER_DEV_GRAPH_REPLACES_V1');
        $held=$s['job']??null;$recovery=self::canRecover($held,$id,$run,$env);
        $graphResume=in_array($id,['dev-graph-apply','dev-graph-apply-panel','dev-graph-amount-apply','dev-graph-supplement-apply','dev-graph-remaining-apply'],true)&&($held['task']??null)===$id&&($held['run']??null)===$run&&($held['status']??null)==='UNCERTAIN'&&($held['environment']??null)===$env;
        $repair=false;$resumePins=null;
        if($graphResume){
            $resumePins=self::configPins($private,$t);
            if($resumePins!==$held['pins']){$repair=$id==='dev-graph-apply-panel'&&self::graphCrlfBootRepair($private,$held,$resumePins);self::need($repair,'MASTER_GRAPH_ORIGINAL_PIN');}
        }
        self::need($graphResume||$recovery||!self::blocked($s)||(($held['status']??null)==='PAUSED'&&($held['task']??null)===$id&&($held['run']??null)===$run),'MASTER_ACTIVE');
        $key=hash('sha256',$env."\0".$id."\0".$run);
        $r=self::report($private,$t,$run);
        if(isset($r['value']['environment']))self::need($r['value']['environment']===$env,'MASTER_REPORT_ENV');
        $recheck=($id==='web-check'&&in_array($r['value']['status']??null,['BACKUP_REQUIRED','READY_NO_WRITES'],true))||(in_array($id,['schema-check','services-check'],true)&&$r!==null);
        self::need($recovery||$recheck||(!self::terminal($t,$r)&&($s['history'][$key]['status']??null)!=='FINISHED'),'MASTER_ALREADY_DONE');
        self::stageGuard($private,$t,$run,$r,$recovery);
        $prior=$s['history'][$key]??null;
        $resume=$prior!==null||(($r['value']['status']??null)==='ERROR')||(($r['value']['status']??null)==='IN_PROGRESS');
        $word=$recovery?'CONTRASTAR':($recheck?'RECOMPROVAR':($resume?'REPRENDRE':($t['write']?'APLICAR':'PREPARAR')));
        self::need(($post['confirm']??null)===$word.' '.$id.' '.$run,'MASTER_CONFIRM');
        if($t['write'])self::need(($post['ack']??null)==='1','MASTER_OWNER_APPROVAL');
        self::need(count($s['history'])<512||isset($s['history'][$key]),'MASTER_HISTORY_LIMIT');
        if(in_array($id,['dev-graph-apply-panel','dev-graph-amount-apply'],true))self::panelGraphAuthorization($private,$run,$post,$now,$id==='dev-graph-amount-apply');
        $pins=self::configPins($private,$t);if($resumePins!==null)self::need($pins===$resumePins,'MASTER_GRAPH_ORIGINAL_PIN');
        $s['job']=['key'=>$key,'task'=>$id,'run'=>$run,'environment'=>$env,'status'=>'QUEUED','write'=>$t['write'],
            'pins'=>$pins,'issued'=>$now,'expires'=>$now+43200,'ticks'=>(int)($prior['ticks']??0),'recheck'=>$recheck,'recovery'=>$recovery,'report_sha'=>$r['sha']??null,'owner_status'=>$r['value']['status']??null,'code'=>null];
        if($repair){
            $s['job']['pin_repair']=['reason'=>'EXACT_CRLF_PRELOCK_BOOT','previous_entry_sha256'=>$held['pins'][$t['entry']],'entry_sha256'=>$pins[$t['entry']],'utc'=>gmdate('c',$now)];
            if($held['pins'][$t['cfg']]!==$pins[$t['cfg']])$s['job']['pin_repair']['reviewed_config']=['previous_sha256'=>$held['pins'][$t['cfg']],'sha256'=>$pins[$t['cfg']]];
        }
        elseif($graphResume&&isset($held['pin_repair']))$s['job']['pin_repair']=$held['pin_repair'];
        $s['history'][$key]=['status'=>'QUEUED','task'=>$id,'run'=>$run,'ticks'=>$s['job']['ticks']];self::save($private,$s);
    }
    static function finish(string $private,array &$s,string $status,?string $code=null):void{
        $s['job']['status']=$status;$s['job']['code']=$code;
        $k=$s['job']['key'];$s['history'][$k]=['status'=>$status,'task'=>$s['job']['task'],'run'=>$s['job']['run'],'ticks'=>$s['job']['ticks'],'owner_status'=>$s['job']['owner_status']??null];self::save($private,$s);
    }
    static function post(string $private,array $c,array $post):void{
        $l=self::lock($private);try{
            $s=self::state($private);self::need(is_string($post['revision']??null)&&(string)$s['rev']===$post['revision'],'MASTER_STALE');
            if(($post['action']??null)==='master_enqueue'){
                $ll=self::lotLock($private,$c);try{self::lotIdle($private,$c);self::enqueue($private,$c,$post,$s,time());}finally{fclose($ll);}
            }elseif(($post['action']??null)==='master_pause'){
                self::need(($s['job']['status']??null)==='QUEUED','MASTER_NOT_QUEUED');self::finish($private,$s,($s['job']['recovery']??false)?'UNCERTAIN':'PAUSED');
            }elseif(($post['action']??null)==='master_review'){
                // Never clear a crash merely because the operator clicks.
                $j=$s['job'];self::need(in_array($j['status']??null,['RUNNING','UNCERTAIN'],true)&&($j['environment']??null)===$c['environment'],'MASTER_NOT_UNCERTAIN');
                $t=self::descriptor($j['task'],$j['environment'],$j['run']);$r=self::report($private,$t,$j['run']);
                self::need($r!==null&&($r['sha']??null)!==$j['report_sha']&&self::terminal($t,$r)
                    &&(!isset($r['value']['environment'])||$r['value']['environment']===$j['environment'])
                    &&(!(in_array($j['task'],['economic-apply','economic-verify'],true))||($r['value']['status']??null)==='FINISHED'),'MASTER_OWNER_RECONCILIATION_REQUIRED');
                $s['job']['owner_status']=$r['value']['status']??null;self::finish($private,$s,'FINISHED','OWNER_TERMINAL_REPORT');
            }else self::need(false,'MASTER_ACTION');
        }finally{fclose($l);}
    }
    static function validateOwner(string $private,array $t,string $run,string $env):void{
        self::need(PHP_SAPI==='cli','MASTER_CLI_ONLY');
        if($t['cfg']===null)return;
        $p=self::safe($private,$t['cfg']);self::need(self::privateFile($p),'MASTER_CONFIG_PRIVATE');
        if(!defined('PRISMA_MIGRATION_ANALYSIS'))define('PRISMA_MIGRATION_ANALYSIS',true);
        $cfg=(static function(string $f){return require $f;})($p);self::need(is_array($cfg),'MASTER_CONFIG');
        if($t['runKey']!==null)self::need(($cfg[$t['runKey']]??null)===$run,'MASTER_OWNER_RUN');
        if(isset($cfg['environment']))self::need($cfg['environment']===$env,'MASTER_OWNER_ENV');
        if($t['entry']==='migration-dev-graph/panel-apply-cron.php')self::need(in_array($cfg['mode']??null,['PREVIEW','APPLY'],true),'MASTER_OWNER_MODE');
        elseif($t['mode']!==null)self::need(($cfg[$t['mode'][0]]??null)===$t['mode'][1],'MASTER_OWNER_MODE');
        if(in_array($t['entry'],['pack-final-normalization/preview-cron.php','pack-final-normalization/final-cron.php'],true)
            &&($t['mode'][1]??null)!=='RECONCILE')
            self::need(($cfg['scope']??null)==='OPERATIONAL_UNPAID','MASTER_PACK_HISTORICAL_DEFERRED');
        if($t['entry']==='migration/lots/document-coordinate-cron.php'){
            $delta=!empty($cfg['document_coordination_baseline']);
            self::need($delta===str_contains($t['report'],'supplements'),'MASTER_COORDINATION_MODE');
        }
    }
    /** One tick; production child has no command/args from HTTP. No forced kill
     * during owner transactions. If worker dies RUNNING remains durable. */
    static function tick(string $private,array $c,array &$s,callable $launch,int $now):void{
        $j=$s['job']??null;if(!$j||$j['status']!=='QUEUED')return;
        $t=self::descriptor($j['task'],$j['environment'],$j['run']);
        self::need($j['environment']===$c['environment'],'MASTER_ENV');
        if($j['expires']<=$now){self::finish($private,$s,($j['recovery']??false)?'UNCERTAIN':'PAUSED','MASTER_EXPIRED');return;}
        try{
            self::need(self::configPins($private,$t)===$j['pins'],'MASTER_CONFIG_CHANGED');
            $r=self::report($private,$t,$j['run']);
            if(self::terminal($t,$r)&&!($j['recheck']??false)&&!($j['recovery']??false)){$s['job']['owner_status']=$r['value']['status'];self::finish($private,$s,'FINISHED','OWNER_ALREADY_DONE');return;}
            self::need(($r['sha']??null)===$j['report_sha'],'MASTER_OWNER_REPORT_CHANGED');
            if(isset($r['value']['environment']))self::need($r['value']['environment']===$j['environment'],'MASTER_REPORT_ENV');
            self::stageGuard($private,$t,$j['run'],$r,$j['recovery']??false);
            self::validateOwner($private,$t,$j['run'],$j['environment']);
        }catch(Throwable $e){self::finish($private,$s,($j['recovery']??false)?'UNCERTAIN':'PAUSED',$e instanceof DomainException?$e->getMessage():'MASTER_PREFLIGHT');return;}
        $s['job']['status']='RUNNING';$s['job']['ticks']++;self::save($private,$s);
        try{
            $code=$launch(self::entryPath($private,$t));
            $after=self::report($private,$t,$j['run']);
            self::need(($code===0||(str_starts_with($t['entry'],'@scripts/')&&$code===1))&&$after!==null&&$after['sha']!==$j['report_sha'],'MASTER_NO_NEW_RECEIPT');
            if(isset($after['value']['environment']))self::need($after['value']['environment']===$j['environment'],'MASTER_REPORT_ENV');
            // Matching result mode required; no stale check/preview used as apply completion.
            if(!$t['write']&&$j['task']==='web-check')self::need(($after['value']['mode']??null)==='check','MASTER_RESULT_MODE');
            if($t['write']&&str_contains($t['entry'],'web-prod-phase2-online'))self::need(($after['value']['mode']??null)==='apply'||($after['value']['status']??null)==='ALREADY_FINISHED_NO_WRITES','MASTER_RESULT_MODE');
            if($t['mode']&&$t['mode'][0]==='operation')self::need(($after['value']['mode']??null)===strtolower($t['mode'][1]),'MASTER_RESULT_MODE');
            if(self::amountEntry($t)||in_array($t['entry'],['migration-dev-graph/cron.php','migration-dev-graph/panel-apply-cron.php','migration-supplement/prod-cron.php','migration-residual-supplement/prod-cron.php'],true))self::need(($after['value']['mode']??null)===$t['mode'][1],'MASTER_RESULT_MODE');
            $s['job']['owner_status']=$after['value']['status']??null;$s['job']['report_sha']=$after['sha'];
            if(($j['recovery']??false)&&($after['value']['status']??null)!=='FINISHED')throw new DomainException('MASTER_RECOVERY_NOT_VERIFIED');
            if(self::terminal($t,$after)){self::finish($private,$s,'FINISHED');return;}
            if(in_array($after['value']['status']??null,['IN_PROGRESS','RUNNING','WAITING_ROW_LOCK','WAITING_MIGRATION_LOCK'],true)){
                self::finish($private,$s,'QUEUED');return;
            }
            throw new DomainException('MASTER_OWNER_REVIEW');
        }catch(Throwable){self::finish($private,$s,($j['write']||($j['recovery']??false))?'UNCERTAIN':'REVIEW','MASTER_OWNER_REVIEW');}
    }
    static function launchAvailable():bool{
        return PHP_SAPI==='cli'&&function_exists('proc_open')&&function_exists('proc_close')
            &&is_string(PHP_BINARY)&&is_executable(PHP_BINARY);
    }
    static function launch(string $entry):int{
        self::need(self::launchAvailable(),'MASTER_PROCESS_UNAVAILABLE');
        $php=PHP_BINARY;
        $p=proc_open([$php,$entry],[0=>['file','/dev/null','r'],1=>['file','/dev/null','a'],2=>['file','/dev/null','a']],$pipes,dirname($entry),null,['bypass_shell'=>true]);
        self::need(is_resource($p),'MASTER_PROCESS');return proc_close($p);
    }
    static function render(string $private,array $c,string $csrf,bool $readonly=false):string{
        $h=static fn($x)=>htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        try{$s=self::state($private);$j=$s['job'];$env=$c['environment']??'';}catch(Throwable){return '<p>Coordinador privat no disponible. No continuar fins revisar-lo.</p>';}
        $o='<div style="background:#fff;margin:1rem 0;padding:1rem;border-radius:12px"><h2>Cua única de processos</h2>';
        $o.='<p>A: executa originals i reconstrucció operativa abans del contrast global. B: històric; conserva les dependències segellades. Els modes A/B es trien a la configuració privada del propietari. Un propietari per torn. Els lots segueixen amb els seus controls originals. El cron mestre no inicia una fase nova automàticament.</p>';
        if($j)$o.='<p><b>'.$h($j['task']).' · '.$h($j['run']).'</b> · '.$h($j['status']).' · '.$h($j['ticks']) .' ticks · propietari '.$h($j['owner_status']??'sense informe').' · '.$h($j['code']??'').'</p>';
        else $o.='<p>Cap procés encarregat.</p>';
        if($s['history']){
            $o.='<details><summary>Històric privat de la cua (no és conciliació)</summary><ul>';
            foreach(array_slice(array_reverse($s['history']),0,30) as $record)$o.='<li>'.$h($record['task']??'').' · '.$h($record['run']??'').' · '.$h($record['status']??'').'</li>';
            $o.='</ul></details>';
        }
        $o.='<details><summary>Propietaris, configuracions i informes</summary><ul>';
        foreach(self::tasks() as $id=>$t)if(in_array($env,$t['env'],true))$o.='<li><b>'.$h($id).'</b> · '.$h($t['label']).'<br>Config: <code>'.$h($t['cfg']??'cap').'</code><br>Informe: <code>'.$h($t['report']).'</code></li>';
        $o.='</ul></details>';
        if($readonly)return $o.'<p>Formulari DEV de lectura: no permet encarregar processos.</p></div>';
        $hidden='<input type="hidden" name="token" value="'.$h($csrf).'"><input type="hidden" name="revision" value="'.$h($s['rev']).'">';
        if(self::blocked($s)&&($j['status']??null)!=='PAUSED'){
            $button=($j['status']==='QUEUED')?'master_pause':'master_review';
            $o.='<form method="post">'.$hidden.'<button name="action" value="'.$button.'">'.($button==='master_pause'?'Atura després del tick':'Contrasta el rebut terminal (no reexecuta)').'</button></form>';
            if(in_array($j['task']??null,['dev-graph-apply','dev-graph-apply-panel','dev-graph-amount-apply','dev-graph-supplement-apply','dev-graph-remaining-apply'],true)&&($j['status']??null)==='UNCERTAIN'){
                $o.='<form method="post">'.$hidden.'<input type="hidden" name="task" value="'.$h($j['task']).'"><input type="hidden" name="run" value="'.$h($j['run']).'"><p>Reprendre només el mateix APPLY amb els pins i el PREVIEW originals. El propietari comprova els commits existents abans d’inserir. Confirmació: <code>REPRENDRE '.$h($j['task']).' '.$h($j['run']).'</code>.</p><input name="confirm" required maxlength="180"><label><input type="checkbox" name="ack" value="1" required> Mantinc còpia i permís vàlids</label><button name="action" value="master_enqueue">Reprendre graf amb verificació</button></form>';
            }
            if(self::canRecover($j,'economic-verify',$j['run'],$env)){
                $o.='<form method="post">'.$hidden.'<input type="hidden" name="task" value="economic-verify"><input type="hidden" name="run" value="'.$h($j['run']).'">'
                    .'<p>Només VERIFY del mateix run. Configura operation=VERIFY amb els hashes originals (mai APPLY). Confirmació: <code>CONTRASTAR economic-verify '.$h($j['run']).'</code>.</p>'
                    .'<input name="confirm" required maxlength="180" autocomplete="off"><button name="action" value="master_enqueue">Verifica el resultat incert</button></form>';
            }
            return $o.'</div>';
        }
        if($env==='production'){
            $run=($j['task']??null)==='dev-graph-preview'||($j['task']??null)==='dev-graph-apply-panel'?($j['run']??''):'';
            $word=($j['task']??null)==='dev-graph-apply-panel'?'REPRENDRE':'APLICAR';
            $o.='<details open><summary><b>APPLY de grafs · còpia Comvive confirmada</b></summary><p>Només el PREVIEW complet i segellat. La declaració manual no acredita checksums ni restauració provada pel migrador. Atura els escriptors i no reprenguis activitat fins al final.</p><form method="post">'.$hidden.'<input type="hidden" name="task" value="dev-graph-apply-panel"><p><label>Run del PREVIEW <input name="run" required maxlength="80" value="'.$h($run).'"></label></p><p><label>Referència de còpia Comvive (data/hora o identificador, no credencials) <input name="provider_backup_ref" maxlength="160"></label></p><p><label>Referència de còpia manual de BD actual (data/hora o identificador) <input name="manual_backup_ref" maxlength="160"></label></p><p><label><input type="checkbox" name="graph_backup_confirmed" value="1" required> Confirmo una còpia recuperable i coherent de les BD, fitxers i configuració, inclosa la intranet antiga; he comprovat la disponibilitat de restauració i aturat els escriptors. Mantinc el tall durant APPLY.</label></p><p><label><input type="checkbox" name="ack" value="1" required> Autoritzo l’APPLY dels components READY, sense sobreescriure dades noves.</label></p><p>Confirmació: <code>'.$h($word.' dev-graph-apply-panel '.$run).'</code></p><input name="confirm" required maxlength="180" autocomplete="off" value="'.$h($run!==''?$word.' dev-graph-apply-panel '.$run:'').'"><p><button name="action" value="master_enqueue">Encarrega APPLY amb còpia confirmada</button></p></form></details>';
            $amountRun='prod-historical-amount-residual-20270102-01';
            try{$amountPreview=self::json(self::safe($private,'migration-amount-residual-data/'.$amountRun.'/preview-report.json'))['value']??[];$amountApply=self::json(self::safe($private,'migration-amount-residual-data/'.$amountRun.'/apply-report.json'))['value']??[];}catch(Throwable){$amountPreview=[];$amountApply=[];}
            if(($amountPreview['status']??null)==='FINISHED'&&($amountPreview['apply_ready']??null)===true&&($amountApply['status']??null)!=='FINISHED'){
                $run=$amountRun;$key=hash('sha256',$env."\0".'dev-graph-amount-apply'."\0".$run);$word=isset($s['history'][$key])||in_array($amountApply['status']??null,['ERROR','IN_PROGRESS'],true)?'REPRENDRE':'APLICAR';
                $o.='<details open><summary><b>APPLY residual · cèntims exactes · còpia actual confirmada</b></summary><p>Només el PREVIEW complet i segellat. La declaració manual no acredita checksums ni restauració provada pel migrador. Atura els escriptors i no reprenguis activitat fins al final.</p><form method="post">'.$hidden.'<input type="hidden" name="task" value="dev-graph-amount-apply"><p><label>Run del PREVIEW <input name="run" readonly required maxlength="80" value="'.$h($run).'"></label></p><p><label>Referència de còpia Comvive (data/hora o identificador, no credencials) <input name="provider_backup_ref" maxlength="160"></label></p><p><label>Referència de còpia manual de BD actual (data/hora o identificador) <input name="manual_backup_ref" maxlength="160"></label></p><p><label><input type="checkbox" name="graph_backup_confirmed" value="1" required> Confirmo una còpia recuperable i coherent de les BD, fitxers i configuració, inclosa la intranet antiga; he comprovat la disponibilitat de restauració i aturat els escriptors. Mantinc el tall durant APPLY.</label></p><p><label><input type="checkbox" name="ack" value="1" required> Autoritzo l’APPLY dels components READY, sense sobreescriure dades noves.</label></p><p>Confirmació: <code>'.$h($word.' dev-graph-amount-apply '.$run).'</code></p><input name="confirm" required maxlength="180" autocomplete="off" value="'.$h($run!==''?$word.' dev-graph-amount-apply '.$run:'').'"><p><button name="action" value="master_enqueue">Encarrega APPLY amb còpia confirmada</button></p></form></details>';
            }

        }
        $o.='<form method="post">'.$hidden.'<label>Procés <select name="task" required>';
        foreach(['A'=>'A · Operativa prioritària','B'=>'B · Històric i reconstrucció'] as $lane=>$label){
            $o.='<optgroup label="'.$h($label).'">';
            foreach(self::tasks() as $id=>$t)if(!in_array($id,['economic-dev-export','dev-graph-apply-panel','dev-graph-amount-apply'],true)&&in_array($env,$t['env'],true)&&self::lane($id)===$lane)$o.='<option value="'.$h($id).'">'.$h($id.' · '.$t['label'].($t['fixed']?' ('.$t['fixed'].')':'')).'</option>';
            $o.='</optgroup>';
        }
        $o.='</select></label><p><label>Run exacte del propietari <input name="run" required maxlength="80"></label></p>'
            .'<p>Confirmació: PREPARAR, APLICAR, REPRENDRE (o RECOMPROVAR només per renovar comprovacions de WEB/connexions/serveis), seguida de l’ID del procés i el run. Exemple PROD: <code>PREPARAR priority-check priority-prod-20270101-01</code>.</p>'
            .'<p><input name="confirm" required maxlength="180" autocomplete="off"></p>'
            .'<label><input type="checkbox" name="ack" value="1"> Només per a APPLY: he verificat còpia, autorització i configuració pròpia del propietari.</label>'
            .'<p><button name="action" value="master_enqueue">Encarrega al cron mestre</button></p></form>'
            .'<p><small>Atura els crons independents i no edites configuracions mentre hi ha cua. La cua no canvia local.php ni activa cap flag. Només el formulari específic de grafs crea la declaració explícita de l’operador. Els reports i la cadena segellada són l’autoritat.</small></p></div>';
        return $o;
    }
}


