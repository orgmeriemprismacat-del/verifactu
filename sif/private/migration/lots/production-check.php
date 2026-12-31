<?php
declare(strict_types=1);
if(!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
require_once __DIR__.'/preparation.php';

/** Read-only follow-up on the sealed source preparation, never an apply manifest. */
final class MigrationProductionCheck
{
    const FORMAT='PRODUCTION_CENSUS_NOT_EXECUTABLE_V1';
    const VERSION='20261231-02';
    const PREVIOUS_VERSION='20261231-01';
    const LANES=['ACTIVE_OR_BALANCE_REVIEW','HISTORICAL_UNRESOLVED','CLOSED_SETTLED_DEFERRAL_CANDIDATE'];
    const WEB_CONTROLS=['prisma_web_origin','fact_rels','idpag_sequence','uc107_enrollment_receipt','course_enrollment_attempt_journal'];
    const SIF_CONTROLS=['factura','historical_invoice_legacy_coverage','payment_transaction','payment_allocation','redsys_payment_intent','prisma_migration_v3'];
    public static function check(bool $ok,string $code='PRODUCTION_CENSUS_INVALID'):void{MigrationLiveAnalysis::check($ok,$code);}
    public static function config(array $c):void{
        self::check(MigrationLiveAnalysis::validRun($c['run']??null),'PRODUCTION_CONFIG');
        foreach(['web','factures'] as $name){
            $b=$c[$name]??null;self::check(is_array($b),'PRODUCTION_CONFIG');
            MigrationLiveAnalysis::sourceDsn($b,self::schema($c,$name));
            self::check(is_string($b['ca']??null)&&is_string($b['pin']??null)&&($b['pin']===''||preg_match('/^[a-f0-9]{64}$/D',$b['pin'])===1),'PRODUCTION_CONFIG');
        }
    }
    public static function schema(array $c,string $name):string{
        self::check(in_array($name,['web','factures'],true),'PRODUCTION_CONFIG');
        $schema=$c[$name]['schema']??$name;
        self::check(is_string($schema)&&in_array($schema,$name==='web'?['web','web_prisma']:['factures'],true),'PRODUCTION_CONFIG');
        return $schema;
    }
    const MAP_SEMANTIC_SHA256='15f6107b0a13402bf1204538756500d546f25256c34dfa635dd3b767417a507e';
    public static function mapBytes(string $bytes):array{
        // FTP ASCII transfers can alter line endings without changing the catalog.
        // Pin ALL decoded fields/keys/order, not only the 62 production routes.
        try{$full=json_decode($bytes,true,64,JSON_THROW_ON_ERROR);}
        catch(JsonException){throw new DomainException('MAP_CONTENT_MISMATCH');}
        self::check(is_array($full)&&hash_equals(self::MAP_SEMANTIC_SHA256,
            hash('sha256',json_encode($full,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))),'MAP_CONTENT_MISMATCH');
        return $full;
    }
    public static function mapFile():string{
        $path=dirname(__DIR__).'/incremental-dev/panell/mapa.json';
        self::check(is_file($path)&&!is_link($path)&&filesize($path)<262144,'MAP_FILE');
        $bytes=file_get_contents($path);self::check(is_string($bytes),'MAP_FILE');return $bytes;
    }
    public static function mapDiagnostic():array{
        $bytes=self::mapFile();$full=json_decode($bytes,true,64,JSON_THROW_ON_ERROR);
        return ['raw_sha256'=>hash('sha256',$bytes),
            'semantic_sha256'=>hash('sha256',json_encode($full,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)),
            'expected_semantic_sha256'=>self::MAP_SEMANTIC_SHA256];
    }
    public static function map(array $map):array{
        $full=self::mapBytes(self::mapFile());
        $readMap=array_filter($full,fn($m,$t)=>in_array($m['dest']??null,['web_dev','gestio_dev'],true)&&!in_array($t,['intranet','params'],true),ARRAY_FILTER_USE_BOTH);
        self::check($readMap===$map,'MAP_SOURCE_DRIFT');
        $prod=array_filter($map,fn($m,$t)=>$m['dest']==='web_dev'&&!in_array($t,['params','intranet','facts_rels','fact_rels','factures'],true),ARRAY_FILTER_USE_BOTH);
        self::check(count($prod)===62,'MAP_ROUTE_COUNT');return $prod;
    }
    public static function lane(array $g):string{
        if($g['priority']==='P2_CLOSED_SETTLED_CANDIDATE')return self::LANES[2];
        // An apparent outstanding or ambiguous amount remains a priority even
        // after course end. No other P0 is silently promoted to deferrable.
        return array_intersect($g['reasons'],['CURRENT_OR_FUTURE_EDITION','PENDING_LEGACY_BALANCE','BALANCE_REVIEW'])?self::LANES[0]:self::LANES[1];
    }
    public static function prodHash(mixed $v):string{return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));}
    public static function ownerHash(array $row,array $m):string{
        $canonical=[];foreach($m['cols'] as $k){
            self::check(array_key_exists($k,$row),'COLUMNS');$v=$row[$k];
            if($v!==null&&strtolower($k)==='import'){
                self::check(preg_match('/^(-?)([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$v,$n)===1,'MONEY');
                $v=($n[1]==='-'?-1:1)*((int)$n[2]*100+(int)str_pad($n[3]??'',2,'0'));
            }elseif($v!==null)$v=(string)$v;
            $canonical[]=$v;
        }return self::prodHash($canonical);
    }
    public static function disposition(?string $source,?string $target,?string $tracked,?string $owner,bool $journal):string{
        if(!$journal)return $target===null?'ABSENT_JOURNAL_PENDING':($source===$target?'SAME_UNOWNED_REVIEW':'DIFFERENT_UNOWNED_REVIEW');
        if($target===null)return $tracked===null?'ABSENT_REVIEW':'STALE_CLAIM_REVIEW';
        if($tracked===null)return $source===$target?'SAME_UNOWNED_REVIEW':'DIFFERENT_UNOWNED_REVIEW';
        if($owner!==$tracked)return 'TARGET_DRIFT_REVIEW';
        return $source===$target?'SAME_TRACKED_OBSERVED':'DIFFERENT_TRACKED_REVIEW';
    }
    public static function columns(PDO $d,string $t):array{
        return array_column(MigrationAnalysisDb::query($d,'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]),'COLUMN_NAME');
    }
    public static function exactCount(PDO $d,string $t):int{
        return (int)MigrationAnalysisDb::query($d,'SELECT COUNT(*) AS n FROM '.MigrationLiveAnalysis::id($t))[0]['n'];
    }
    public static function inventoryShape(array $inventory):array{
        return array_map(fn($tables)=>array_map(fn($meta)=>$meta['engine'],$tables),$inventory);
    }
    /** A schema observation may restart a read-only census, never an identity change. */
    public static function inventoryDelta(array $old,array $new):array{
        $changes=[];
        foreach(array_unique([...array_keys($old),...array_keys($new)]) as $schema){
            $a=$old[$schema]??[];$b=$new[$schema]??[];
            foreach(array_unique([...array_keys($a),...array_keys($b)]) as $t){
                $before=$a[$t]??null;$after=$b[$t]??null;
                if($before!==$after)$changes[]=['schema'=>$schema,'table'=>$t,'before'=>$before,'after'=>$after];
            }
        }
        return $changes;
    }
    public static function resumeReason(array $s,array $pins,array $inventory,array $structures):?string{
        foreach(['web','factures'] as $name)self::check(
            $s['pins'][$name]['schema']===$pins[$name]['schema']
            &&hash_equals($s['pins'][$name]['fingerprint'],$pins[$name]['fingerprint']),'PROD_IDENTITY_CHANGED');
        if($s['structures']!==$structures||self::inventoryShape($s['inventory'])!==self::inventoryShape($inventory))return 'PROD_SCHEMA_CHANGED';
        if($s['version']!==self::VERSION)return 'CENSUS_VERSION_CHANGED';
        return null;
    }
    public static function archive(string $dir,string $base,array $s,string $reason):string{
        // Called only under the existing exclusive cron lock, after checking identity and source manifest.
        MigrationPreparation::privateDir($dir);
        $name=basename($dir).'.archive-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(6));
        $dst=$base.'/'.$name;
        self::check(!file_exists($dst)&&!is_link($dst),'PATH');
        MigrationLiveAnalysis::atomic($dir.'/archive-reason.json',['reason'=>$reason,'utc'=>gmdate('c'),'go'=>'NO_GO']);
        $report=$base.'/report.json';
        if(is_file($report)&&!is_link($report)){
            $r=MigrationPreparation::read($report,1048576);
            if(($r['run']??null)===$s['run']&&($r['generation']??'legacy')===($s['generation']??'legacy'))
                MigrationLiveAnalysis::atomic($dir.'/report-last.json',$r);
        }
        self::check(rename($dir,$dst),'PATH');
        MigrationPreparation::privateDir($dir);
        return $name;
    }
    /** Metadata hashes only: also detect same-engine column/index/FK/trigger drift. */
    public static function schemaFingerprints(array $db):array{
        $r=[];
        foreach(['web','factures'] as $schema){
            $d=$db[$schema];
            $m=[
                'columns'=>MigrationAnalysisDb::query($d,'SELECT TABLE_NAME,COLUMN_NAME,ORDINAL_POSITION,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION'),
                'indexes'=>MigrationAnalysisDb::query($d,'SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX'),
                'keys'=>MigrationAnalysisDb::query($d,'SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,ORDINAL_POSITION,REFERENCED_TABLE_SCHEMA,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION'),
                'triggers'=>MigrationAnalysisDb::query($d,'SELECT EVENT_OBJECT_TABLE,TRIGGER_NAME,EVENT_MANIPULATION,ACTION_TIMING,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY EVENT_OBJECT_TABLE,TRIGGER_NAME')];
            $r[$schema]=array_map(fn($part)=>self::prodHash($part),$m);
        }
        return $r;
    }
    public static function controlEngines(array $inventory):array{
        $r=[];
        foreach(['web'=>self::WEB_CONTROLS,'factures'=>self::SIF_CONTROLS] as $schema=>$tables)
            foreach($tables as $t)$r[$schema][$t]=$inventory[$schema][$t]['engine']??null;
        return $r;
    }
    /** Explicit minimum projection for a read-only observation; writes still require InnoDB. */
    public static function fiscalReadable(array $db,array $inventory):array{
        $requirements=['factures'=>[
            'factura'=>['UUID_FACTURA','ESTAT_FACTURA','ESTAT_AEAT','SOURCE_CHANNEL'],
            'historical_invoice_legacy_coverage'=>['SOURCE_ID','SOURCE_TYPE','UUID_FACTURA']],
            'web'=>['fact_rels'=>['SIF_UUID_FACTURA']]];
        $flags=[];
        foreach($requirements as $schema=>$tables)foreach($tables as $t=>$cols){
            $flags[$t]=isset($inventory[$schema][$t])&&!array_diff($cols,self::columns($db[$schema],$t));
        }
        return ['coverage'=>$flags['factura']&&$flags['historical_invoice_legacy_coverage'],'bridge'=>$flags['fact_rels']];
    }
    public static function controls(array $inventory,array $names):array{
        $r=[];foreach($names as $t)$r[$t]=isset($inventory[$t])?($inventory[$t]['engine']==='InnoDB'?'PRESENT_INNODB':'ENGINE_REVIEW'):'STRUCTURE_PENDING';return $r;
    }
    public static function init(array $prep,array $pins,array $inventory,array $structures,string $run,string $manifest,array $map):array{
        $lanes=[];foreach(self::LANES as $lane)$lanes[$lane]=['groups'=>0,'members'=>0,'dev_pending'=>0,'prod_pending'=>0,'prod_unknown'=>0];
        $web=[];foreach(self::map($map) as $t=>$m)$web[$t]=['status'=>'PENDING','source'=>0,'target'=>null,'claims'=>null,'matched'=>0,'counts'=>[]];
        return ['format'=>self::FORMAT,'version'=>self::VERSION,'run'=>$run,'preparation_run'=>$prep['run'],'preparation_manifest'=>$manifest,'pins'=>$pins,
            'inventory'=>$inventory,'structures'=>$structures,'generation'=>bin2hex(random_bytes(12)),'started'=>gmdate('c'),'phase'=>'tables','table_index'=>0,'page_index'=>0,'group_index'=>0,'seal_index'=>0,'web'=>$web,'fiscal'=>[],'fiscal_observed'=>[],'fiscal_dev'=>[],
            'overlap'=>['idpag_overlap'=>0,'family_overlap'=>0],'dev_rows'=>0,'dev_page_lots'=>0,'prod_page_lots'=>0,'fiscal_page_lots'=>0,'lanes'=>$lanes,'files'=>[]];
    }
    public static function table(array &$s,array $db,array $map,array $prep):void{
        $t=array_keys($map)[$s['table_index']];$m=$map[$t];
        MigrationAnalysisDb::schema($db['gestio'],$t,$m);
        self::check(self::exactCount($db['gestio'],$t)===$prep['tables'][$t]['source'],'SOURCE_DRIFT');
        if(isset($s['web'][$t])){
            $r=&$s['web'][$t];$r['source']=$prep['tables'][$t]['source'];
            $r['source_extra_columns']=count(array_diff(self::columns($db['gestio'],$t),$m['cols']));
            if(!isset($s['inventory']['web'][$t]))$r['status']='STRUCTURE_PENDING';
            else{
                $r['target']=self::exactCount($db['web'],$t);
                try{MigrationAnalysisDb::schema($db['web'],$t,$m);$r['status']='READABLE';}
                catch(DomainException $e){if(!in_array($e->getMessage(),['COLUMNS','PRIMARY_KEY'],true))throw $e;$r['status']=$e->getMessage();}
                $r['engine']=$s['inventory']['web'][$t]['engine'];
                $r['triggers']=count(MigrationAnalysisDb::query($db['web'],'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=?',[$t]));
                if($s['structures']['web']['prisma_web_origin']==='PRESENT_INNODB'){
                    $r['claims']=(int)MigrationAnalysisDb::query($db['web'],'SELECT COUNT(*) AS n FROM prisma_web_origin WHERE table_name=?',[$t])[0]['n'];
                }
            }
        }
        if(++$s['table_index']===count($map))$s['phase']='pages';
    }
    public static function compare(PDO $d,array $s,string $t,array $m,array $page):array{
        $keys=array_map(fn($r)=>json_decode(MigrationLiveAnalysis::key($r,$m['pk']),true,16,JSON_THROW_ON_ERROR),$page);
        [$where,$args]=MigrationLiveAnalysis::filter($m['pk'],$keys);
        $cols=implode(',',array_map([MigrationLiveAnalysis::class,'id'],$m['cols']));
        $projection=MigrationLiveAnalysis::projection($m);
        $digest=substr($projection,strpos($projection,',SHA2(')+1);
        $target=MigrationLiveAnalysis::index(MigrationAnalysisDb::query($d,'SELECT '.$cols.','.$digest.' FROM '.MigrationLiveAnalysis::id($t).' WHERE '.$where,$args),$m['pk']);
        $journal=$s['structures']['web']['prisma_web_origin']==='PRESENT_INNODB';$claims=[];
        if($journal){
            $hashed=array_map(fn($k)=>[self::prodHash($k)],$keys);[$w,$a]=MigrationLiveAnalysis::filter(['key_hash'],$hashed);
            foreach(MigrationAnalysisDb::query($d,'SELECT key_hash,row_hash FROM prisma_web_origin WHERE table_name=? AND '.$w,[$t,...$a]) as $c){
                self::check(!isset($claims[$c['key_hash']]),'DUPLICATE_KEY');$claims[$c['key_hash']]=$c['row_hash'];
            }
        }
        $items=[];$counts=[];$matched=0;
        foreach($page as $r){
            $key=MigrationLiveAnalysis::key($r,$m['pk']);$ref=json_decode($key,true,16,JSON_THROW_ON_ERROR);$v=$target[$key]??null;
            $tracked=$claims[self::prodHash($ref)]??null;$owner=$v===null||$tracked===null?null:self::ownerHash($v,$m);
            $status=self::disposition($r['__digest'],$v['__digest']??null,$tracked,$owner,$journal);
            $counts[$status]=($counts[$status]??0)+1;$matched+=(int)($v!==null);
            if($status!=='SAME_TRACKED_OBSERVED')$items[]=['key'=>$ref,'source_digest'=>$r['__digest'],'target_digest'=>$v['__digest']??null,'status'=>$status];
        }
        $overlap=['idpag_overlap'=>0,'family_overlap'=>0];if($t==='inscripcions')MigrationAnalysisDb::overlap($d,$page,array_values($target),$overlap);
        return [$items,$counts,$matched,$overlap];
    }
    public static function advancePage(array &$s,array $db,array $map,array $prep,string $srcDir,string $dir):void{
        $i=$s['page_index'];$meta=$prep['pages'][$i];$p=MigrationPreparation::read($srcDir.'/'.$meta['file'],16777216,$meta['sha256']);$t=$meta['table'];$m=$map[$t];
        self::check($p['table']===$t&&$p['run']===$prep['run']&&$p['authorization']===null,'PREPARATION_HASH');
        $range=$p['range'];$page=MigrationAnalysisDb::page($db['gestio'],$t,$m,$range['after']?:null,$range['count'],false);
        [$refs,]=MigrationPreparation::candidateRows($page,[],$m);
        self::check(count($page)===$range['count']&&hash_equals($range['source_digest'],MigrationPreparation::hash($refs)),'SOURCE_DRIFT');
        [$unused,$devCandidates]=MigrationPreparation::candidateRows($page,MigrationAnalysisDb::matching($db[$m['dest']],$t,$m,$page,false),$m);
        $out=['format'=>self::FORMAT,'source'=>'gestio','table'=>$t,'range'=>$range,'authorization'=>null,'dev'=>$devCandidates,'prod'=>[],'fiscal'=>[],'fiscal_dev'=>[]];
        if($out['dev']){$s['dev_page_lots']++;$s['dev_rows']+=count($out['dev']);}
        if(isset($s['web'][$t])){
            $r=&$s['web'][$t];
            if($r['status']==='READABLE'){
                [$out['prod'],$counts,$matched,$overlap]=self::compare($db['web'],$s,$t,$m,$page);$r['matched']+=$matched;foreach($overlap as $k=>$n)$s['overlap'][$k]+=$n;
                foreach($counts as $k=>$n)$r['counts'][$k]=($r['counts'][$k]??0)+$n;
            }else{$r['counts']['STRUCTURE_REVIEW']=($r['counts']['STRUCTURE_REVIEW']??0)+count($page);}
            if($out['prod'])$s['prod_page_lots']++;
        }
        if($t==='factures'){
            foreach(MigrationPreparation::fiscal($db,$page) as $v){$k=$v['dev'];$s['fiscal_dev'][$k]=($s['fiscal_dev'][$k]??0)+1;if($k!=='COVERAGE_AND_BRIDGE_PRESENT_UNVERIFIED')$out['fiscal_dev'][]=['id'=>$v['id'],'source_digest'=>$v['source_digest'],'status'=>$k];}
            $ok=($s['structures']['sif']['factura']==='PRESENT_INNODB'&&$s['structures']['sif']['historical_invoice_legacy_coverage']==='PRESENT_INNODB');
            $bridgeOk=$s['structures']['web']['fact_rels']==='PRESENT_INNODB';
            $read=$s['fiscal_readable'];
            if($read['coverage']){
                $f=MigrationPreparation::fiscal(['web_dev'=>$db['web'],'sif_dev'=>$db['factures']],$page,$read['bridge']);
                foreach($f as $v){
                    $observed=$v['dev'];$s['fiscal_observed'][$observed]=($s['fiscal_observed'][$observed]??0)+1;
                    $k=!$ok?'STRUCTURE_REVIEW':(!$bridgeOk&&in_array($observed,['BRIDGE_REVIEW','COVERAGE_AND_BRIDGE_PRESENT_UNVERIFIED','MULTIPLE_BRIDGES_REVIEW'],true)?'BRIDGE_STRUCTURE_REVIEW':$observed);
                    $s['fiscal'][$k]=($s['fiscal'][$k]??0)+1;
                    if($k!=='COVERAGE_AND_BRIDGE_PRESENT_UNVERIFIED')$out['fiscal'][]=['id'=>$v['id'],'source_digest'=>$v['source_digest'],'status'=>$k,'observation'=>$observed];
                }
            }else{
                $s['fiscal']['STRUCTURE_REVIEW']=($s['fiscal']['STRUCTURE_REVIEW']??0)+count($page);
                $s['fiscal_observed']['STRUCTURE_REVIEW']=($s['fiscal_observed']['STRUCTURE_REVIEW']??0)+count($page);
            }
            if($out['fiscal']||$out['fiscal_dev'])$s['fiscal_page_lots']++;
        }
        if($out['dev']||$out['prod']||$out['fiscal']||$out['fiscal_dev'])$s['files'][]=MigrationPreparation::write($dir,sprintf('page-%06d.json',$i),$out);
        // Recheck table tail before leaving the range, including rows appended since preparation.
        $next=$prep['pages'][$i+1]['table']??null;
        if($next!==$t){
            self::check(!MigrationAnalysisDb::page($db['gestio'],$t,$m,$range['last'],1,false)&&self::exactCount($db['gestio'],$t)===$prep['tables'][$t]['source'],'SOURCE_DRIFT');
            if(isset($s['web'][$t])&&$s['web'][$t]['status']==='READABLE')self::check(self::exactCount($db['web'],$t)===$s['web'][$t]['target']&&$s['web'][$t]['matched']<=$s['web'][$t]['target'],'PROD_LIVE_DRIFT');
        }
        if(++$s['page_index']===count($prep['pages']))$s['phase']='groups';
    }
    public static function advanceGroup(array &$s,array $db,array $map,array $prep,string $srcDir,string $dir):void{
        $i=$s['group_index'];$meta=$prep['group_files'][$i];$file=MigrationPreparation::read($srcDir.'/'.$meta['file'],16777216,$meta['sha256']);
        self::check($file['run']===$prep['run']&&$file['authorization']===null,'PREPARATION_HASH');
        $queues=[];$prodByGroup=[];$devByGroup=[];
        $readable=$s['web']['inscripcions']['status']==='READABLE';
        $members=[];foreach($file['groups'] as $g)array_push($members,...$g['members']);
        $observedProd=[];$observedDev=[];
        // One bounded set of lookups per 500 members, not one query per IDPAG.
        foreach(array_chunk($members,500) as $chunk){
            $page=array_map(fn($m)=>['ID'=>$m['id'],'__digest'=>$m['source_digest']],$chunk);
            $other=MigrationAnalysisDb::matching($db['web_dev'],'inscripcions',$map['inscripcions'],$page,false);
            array_push($observedDev,...MigrationPreparation::enrollments($db,$map['inscripcions'],$page,$other,$prep['as_of'],$prep['structures']));
            if($readable){
                $other=MigrationAnalysisDb::matching($db['web'],'inscripcions',$map['inscripcions'],$page,false);
                array_push($observedProd,...MigrationPreparation::enrollments(['gestio'=>$db['gestio'],'web_dev'=>$db['web']],$map['inscripcions'],$page,$other,$prep['as_of'],$s['structures']['prices']));
            }
        }
        foreach(MigrationPreparation::groups($observedDev) as $g)$devByGroup[$g['group']]=$g;
        if($readable)foreach(MigrationPreparation::groups($observedProd) as $g)$prodByGroup[$g['group']]=$g;
        foreach($file['groups'] as $g){
            $d=$devByGroup[$g['group']]??null;$p=$prodByGroup[$g['group']]??null;$n=count($g['members']);
            self::check($d!==null&&count($d['members'])===$n&&$d['priority']===$g['priority']&&!array_diff($d['reasons'],$g['reasons'])&&!array_diff($g['reasons'],$d['reasons']),'SOURCE_DRIFT');
            if($readable)self::check($p!==null&&count($p['members'])===$n&&$p['priority']===$g['priority']&&!array_diff($p['reasons'],$g['reasons'])&&!array_diff($g['reasons'],$p['reasons']),'SOURCE_DRIFT');
            $lane=self::lane($g);$r=&$s['lanes'][$lane];$r['groups']++;$r['members']+=$n;$r['dev_pending']+=$d['dev_pending_members'];
            if($readable)$r['prod_pending']+=$p['dev_pending_members'];else $r['prod_unknown']+=$n;
            $queues[$lane][]=['group'=>$g['group'],'members'=>$n,'reasons'=>$g['reasons'],'dev_pending'=>$d['dev_pending_members'],'prod_pending'=>$readable?$p['dev_pending_members']:null];
            unset($r);
        }
        // Keep original group file name; references are private, not executable.
        $s['files'][]=MigrationPreparation::write($dir,$meta['file'],['format'=>self::FORMAT,'source_group_sha256'=>$meta['sha256'],'source_group_file'=>$meta['file'],'queues'=>$queues,'authorization'=>null]);
        if(++$s['group_index']===count($prep['group_files']))$s['phase']='seal';
    }
    public static function report(array $s,array $c,array $prepReport):array{
        $finished=$s['phase']==='finished';$counts=[];$extra=0;$blocked=0;
        foreach($s['web'] as $t=>$r){
            foreach($r['counts'] as $k=>$n)$counts[$k]=($counts[$k]??0)+$n;
            if($r['target']!==null&&$r['status']==='READABLE')$extra+=max(0,$r['target']-$r['matched']);
            if($r['status']!=='READABLE'||($r['source_extra_columns']??0)!==0||($r['engine']??'')!=='InnoDB'||($r['triggers']??0)!==0||($r['claims']??-1)!==($r['target']??-2))$blocked++;
        }
        $f=$s['fiscal'];$l=$s['lanes'];$scenarios=[];$blockers=[];
        foreach(['web','sif'] as $scope)foreach($s['structures'][$scope]??[] as $name=>$value)
            if($value!=='PRESENT_INNODB')$blockers[]=['scope'=>$scope,'table'=>$name,'status'=>$value];
        if($finished&&!$blockers&&!($counts['STRUCTURE_REVIEW']??0)&&!($f['STRUCTURE_REVIEW']??0)&&!($f['BRIDGE_STRUCTURE_REVIEW']??0)&&!array_sum(array_column($l,'prod_unknown'))){
            $rows=$s['dev_rows']+($counts['ABSENT_REVIEW']??0)+($counts['ABSENT_JOURNAL_PENDING']??0)+($counts['DIFFERENT_TRACKED_REVIEW']??0);
            $invoices=($s['fiscal_dev']['INVOICE_AND_BRIDGE_REVIEW']??0)+($f['INVOICE_AND_BRIDGE_REVIEW']??0);
            $bridges=$invoices+($s['fiscal_dev']['BRIDGE_REVIEW']??0)+($f['BRIDGE_REVIEW']??0);
            $projections=$l[self::LANES[0]]['dev_pending']+$l[self::LANES[0]]['prod_pending'];
            $units=compact('rows','invoices','bridges','projections');
            foreach(['rapid'=>[20,1,5,5],'mitja'=>[10,.5,2,2],'lent'=>[5,.25,1,1]] as $k=>$rates)$scenarios[$k]=MigrationLiveAnalysis::deadline($units,array_combine(MigrationLiveAnalysis::CLASSES,$rates),$c);
        }
        return ['format'=>self::FORMAT,'version'=>self::VERSION,'run'=>$s['run'],'preparation_run'=>$s['preparation_run'],'preparation_manifest'=>$s['preparation_manifest'],'phase'=>$s['phase'],'started'=>$s['started'],'updated'=>$s['finished_at']??gmdate('c'),
            'generation'=>$s['generation']??'legacy','restart'=>$s['restart']??null,'pins'=>$s['pins'],'structures'=>$s['structures'],'control_engines'=>self::controlEngines($s['inventory']),'fiscal_readable'=>$s['fiscal_readable']??null,'write_structure_blockers'=>$blockers,'schema_fingerprints'=>$s['schema_fingerprints']??null,'web'=>$s['web'],'web_counts'=>$counts,'prod_enrollment_overlap'=>$s['overlap'],'prod_only_estimate_live'=>$finished?$extra:null,'web_table_review'=>$finished?$blocked:null,'fiscal_prod'=>$f,'fiscal_prod_observational'=>$s['fiscal_observed']??[],'fiscal_dev'=>$s['fiscal_dev'],
            'dev_candidate_rows'=>$s['dev_rows'],'dev_page_lots'=>$s['dev_page_lots'],'prod_page_lots'=>$s['prod_page_lots'],'fiscal_page_lots'=>$s['fiscal_page_lots'],'lanes'=>$l,
            'progress'=>['tables'=>$s['table_index'],'pages'=>$s['page_index'],'groups'=>$s['group_index'],'sealed_lots'=>$s['seal_index']],
            'manifest_sha256'=>$finished?MigrationPreparation::hash([$s['preparation_manifest'],$s['pins'],$s['files']]):null,
            'partial_scenarios_minutes'=>$scenarios,'partial_scenarios_exclude_unresolved'=>true,'fixed_minutes'=>$c['fixed_minutes'],'margin_percent'=>$c['margin_percent'],'reserve_minutes'=>$c['reserve_minutes'],
            'source_frozen'=>false,'production_identity_independently_approved'=>false,'baseline'=>'NOT_VERIFIED','approval'=>null,'go'=>'NO_GO'];
    }
}
