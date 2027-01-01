<?php
declare(strict_types=1);

/** Independent observation; no engine, permit, manifest compiler or writes. */
final class MigrationCoverage
{
    const FORMAT = 'PRISMA_WEB_SIF_MIGRATION_COVERAGE_V1';
    const ROLES = ['GESTIO','WEB','SIF'];
    const PAGE = 250;
    const LANES = [
        'SOURCE_ORIGINAL','SOURCE_RETAIN_OR_REVIEW','MIGRATE_ORIGINAL','MIGRATE_WITH_PROOF',
        'RETAIN_MAPPED_ORIGINAL','RECONSTRUCT_WITH_PROOF','REVIEW_ACTIVE_OR_NATIVE',
        'INITIALIZE_OR_VERIFY','NATIVE_ONLY','LOCAL_LEDGER','REVIEW_UNCLASSIFIED'
    ];
    const MIGRATION = ['MIGRATE_ORIGINAL','MIGRATE_WITH_PROOF','RETAIN_MAPPED_ORIGINAL'];
    const RECONSTRUCTION = ['RECONSTRUCT_WITH_PROOF','REVIEW_ACTIVE_OR_NATIVE','INITIALIZE_OR_VERIFY'];
    const PHASES = ['INVENTORY','WEB_SOURCE','WEB_TARGET','SIF_SOURCE','SIF_TARGET','END'];

    static function check(bool $ok, string $code): void {
        if (!$ok) throw new DomainException($code);
    }
    static function hash(mixed $v): string {
        return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }
    static function id(string $s): string {
        self::check(preg_match('/^[A-Za-z0-9_][A-Za-z0-9_ ]{0,63}$/D',$s)===1&&trim($s)===$s,'UNSUPPORTED_IDENTIFIER');
        return '`'.$s.'`';
    }
    static function cfg(array $c): void {
        self::check(is_string($c['run']??null)&&preg_match('/^[a-zA-Z0-9._-]{12,80}$/D',$c['run'])===1
            &&!str_contains($c['run'],'..'),'COVERAGE_RUN');
        self::check(in_array($c['environment']??null,['production','development'],true),'COVERAGE_ENV');
        self::check(in_array($c['passes']??null,[1,2],true),'COVERAGE_PASSES');
        self::check(is_int($c['budget_seconds']??null)&&$c['budget_seconds']>=1&&$c['budget_seconds']<=12
            &&is_int($c['max_steps']??null)&&$c['max_steps']>=1&&$c['max_steps']<=32,'COVERAGE_BUDGET');
        self::check(is_array($c['ca']??null)&&!array_diff(array_keys($c['ca']),['gestio','web','factures']),'COVERAGE_CA');
        foreach($c['ca'] as $ca) self::check(is_string($ca),'COVERAGE_CA');
    }
    static function catalog(array $c,array $map): array {
        self::check(($c['format']??null)==='PRISMA_MIGRATION_COVERAGE_CATALOG_V1'
            &&is_array($c['roles']??null)&&array_keys($c['roles'])===self::ROLES,'COVERAGE_CATALOG');
        foreach($c['roles'] as $role=>$tables){
            self::check(is_array($tables),'COVERAGE_CATALOG');
            foreach($tables as $name=>$policy){
                self::id($name);
                self::check(is_array($policy)&&in_array($policy['lane']??null,self::LANES,true)
                    &&is_string($policy['why']??null)&&is_string($policy['owner']??null)
                    &&is_array($policy['source']??null),'COVERAGE_POLICY');
            }
        }
        // No alteration of existing source map; correct order/hash validated by the canonical observer.
        $mapped=array_keys(array_filter($map,fn($m,$t)=>($m['dest']??null)==='web_dev'
            &&!in_array($t,['params','intranet','facts_rels','fact_rels','factures'],true),ARRAY_FILTER_USE_BOTH));
        self::check(count($mapped)===62&&($c['web_map_tables']??null)===62,'COVERAGE_MAP');
        foreach($mapped as $name)self::check(($c['roles']['WEB'][$name]['lane']??null)===
            ($name==='inscripcions'?'MIGRATE_ORIGINAL':'RETAIN_MAPPED_ORIGINAL'),'COVERAGE_MAP_POLICY');
        return $c['roles'];
    }
    static function policy(array $policies,string $role,string $name): array {
        return $policies[$role][$name]??[
            'lane'=>'REVIEW_UNCLASSIFIED','why'=>'Taula física fora del catàleg; cal qualificar-la.',
            'owner'=>'REVIEW_REQUIRED','source'=>[],'declared'=>'physical_only','definitions'=>[]
        ];
    }
    static function read(PDO $d,string $sql,array $args=[]): array {
        return MigrationCoverageSupport::read($d,$sql,$args);
    }
    static function meta(PDO $d): array {
        $tables=[];
        foreach(self::read($d,"SELECT TABLE_NAME,TABLE_TYPE,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME") as $t){
            $name=(string)$t['TABLE_NAME'];
            $tables[$name]=['type'=>$t['TABLE_TYPE'],'engine'=>$t['ENGINE'],'columns'=>[],'pk'=>[]];
        }
        foreach(self::read($d,"SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,DATA_TYPE,IS_NULLABLE,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION") as $c){
            if(isset($tables[$c['TABLE_NAME']]))$tables[$c['TABLE_NAME']]['columns'][$c['COLUMN_NAME']]=
                [$c['COLUMN_TYPE'],$c['DATA_TYPE'],$c['IS_NULLABLE'],$c['EXTRA']];
        }
        foreach(self::read($d,"SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND CONSTRAINT_NAME='PRIMARY' ORDER BY TABLE_NAME,ORDINAL_POSITION") as $p)
            if(isset($tables[$p['TABLE_NAME']]))$tables[$p['TABLE_NAME']]['pk'][]=$p['COLUMN_NAME'];
        return $tables;
    }
    static function observeStructure(array $db): array {
        $m=[];foreach(self::ROLES as $role)$m[$role]=self::meta($db[$role]);
        return $m;
    }
    static function items(array $m,array $policy): array {
        $out=[];foreach(self::ROLES as $role){
            $names=array_values(array_unique(array_merge(array_keys($m[$role]),array_keys($policy[$role]))));
            sort($names,SORT_STRING);
            foreach($names as $name)$out[]=[$role,$name];
        }
        return $out;
    }
    static function base(array $m,string $role,string $name): bool {
        return ($m[$role][$name]['type']??null)==='BASE TABLE';
    }
    static function have(array $m,string $role,string $name,array $cols): bool {
        return self::base($m,$role,$name)&&!array_diff($cols,array_keys($m[$role][$name]['columns']));
    }
    static function inventoryRow(array $db,array $m,array $policies,string $role,string $name): array {
        $p=self::policy($policies,$role,$name);
        $t=$m[$role][$name]??null;
        $r=['role'=>$role,'name'=>$name,'policy'=>$p['lane'],'owner'=>$p['owner'],'declared'=>$p['declared'],
            'reason'=>$p['why'],'sources'=>$p['source'],'physical'=>$t!==null,'type'=>$t['type']??null,
            'engine'=>$t['engine']??null,'column_count'=>count($t['columns']??[]),'pk'=>$t['pk']??[],
            'schema_fingerprint'=>$t?self::hash($t):null,'count'=>null,'count_status'=>'NOT_PRESENT'];
        if(!$t)return $r;
        if($t['type']!=='BASE TABLE'){$r['count_status']='VIEW_OR_OTHER_NOT_COUNTED';return $r;}
        if(!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$name)){$r['count_status']='UNSUPPORTED_IDENTIFIER';return $r;}
        try{
            $n=self::read($db[$role],'SELECT COUNT(*) AS n FROM '.self::id($name))[0]['n']??null;
            self::check(is_numeric($n)&&preg_match('/^[0-9]+$/D',(string)$n)===1,'COVERAGE_COUNT');
            $r['count']=(int)$n;$r['count_status']='EXACT_COUNT';
        }catch(PDOException $e){
            // A timed-out or denied COUNT is not zero. Preserve it as review and never retry in a tight loop.
            $errno=(int)($e->errorInfo[1]??0);
            if(!in_array($errno,[1142,1143,1227,1317,1969,3024],true))throw $e;
            $r['count_status']='COUNT_UNAVAILABLE_REVIEW';$r['mysql_errno']=$errno;
        }
        return $r;
    }
    static function fresh(int $pass,array $m,array $policies): array {
        return ['pass'=>$pass,'phase'=>'INVENTORY','inventory_index'=>0,'items'=>self::items($m,$policies),
            'meta'=>$m,'schema_sha'=>self::hash($m),'tables'=>[],'cursor'=>'0','counts'=>[],
            'chain'=>str_repeat('0',64),'steps'=>0,'skipped'=>[],'web_column_type_review'=>[]];
    }
    static function next(array &$s): void {
        $i=array_search($s['phase'],self::PHASES,true);
        self::check(is_int($i)&&isset(self::PHASES[$i+1]),'COVERAGE_PHASE');
        $s['phase']=self::PHASES[$i+1];$s['cursor']='0';
    }
    static function bump(array &$s,array $delta,mixed $fingerprint): void {
        foreach($delta as $k=>$n)$s['counts'][$s['phase']][$k]=($s['counts'][$s['phase']][$k]??0)+$n;
        $s['chain']=self::hash([$s['chain'],$s['phase'],$delta,$fingerprint]);$s['steps']++;
    }
    static function skip(array &$s,string $reason): void {
        $s['skipped'][$s['phase']]=$reason;self::bump($s,['skipped'=>1],$reason);self::next($s);
    }
    static function phaseTable(array $s,string $role,string $table): ?array {
        foreach($s['tables'] as $r)if($r['role']===$role&&$r['name']===$table)return $r;
        return null;
    }
    static function rows(PDO $d,string $table,string $field,array $cols,string $cursor): array {
        $sql='SELECT '.implode(',',array_map([self::class,'id'],$cols)).' FROM '.self::id($table).
            ' WHERE '.self::id($field).'>? ORDER BY '.self::id($field).' LIMIT '.self::PAGE;
        return self::read($d,$sql,[$cursor]);
    }
    static function byKeys(PDO $d,string $table,string $field,array $cols,array $keys): array {
        if(!$keys)return [];
        return self::read($d,'SELECT '.implode(',',array_map([self::class,'id'],$cols)).' FROM '.self::id($table).
            ' WHERE '.self::id($field).' IN ('.implode(',',array_fill(0,count($keys),'?')).') ORDER BY '.self::id($field),$keys);
    }
    static function groups(array $rows,string $field): array {
        $out=[];foreach($rows as $r)$out[(string)$r[$field]][]=$r;return $out;
    }
    static function webPage(array $db,array &$s,array $spec,string $env): void {
        $m=$s['meta'];$cols=$spec['cols'];$reverse=$s['phase']==='WEB_TARGET';
        if(!self::have($m,'GESTIO','inscripcions',$cols)||!self::have($m,'WEB','inscripcions',$cols)
            ||$m['GESTIO']['inscripcions']['pk']!==['ID']||$m['WEB']['inscripcions']['pk']!==['ID']){
            self::skip($s,'INSCRIPCIONS_STRUCTURE_REVIEW');return;
        }
        $from=$reverse?'WEB':'GESTIO';$to=$reverse?'GESTIO':'WEB';
        foreach($cols as $col)if($m['GESTIO']['inscripcions']['columns'][$col][1]!==$m['WEB']['inscripcions']['columns'][$col][1])
            $s['web_column_type_review'][$col]=[$m['GESTIO']['inscripcions']['columns'][$col][1],$m['WEB']['inscripcions']['columns'][$col][1]];
        // Same UTC session; compare exactly mapped fields, not new projections.
        $page=self::rows($db[$from],'inscripcions','ID',$cols,$s['cursor']);$ids=array_column($page,'ID');
        $other=self::groups(self::byKeys($db[$to],'inscripcions','ID',$cols,$ids),'ID');
        $count=['rows'=>count($page),'same_mapped_content'=>0,'different_mapped_content'=>0,'missing_counterpart'=>0,
            'multiple_counterparts'=>0,'owner_exact'=>0,'owner_review'=>0,'owner_not_checked'=>0];
        $owners=[];
        $ownerCheck=$env==='production'&&self::have($m,'WEB','prisma_web_origin',['table_name','key_hash','row_hash','batch_hash']);
        if($ownerCheck&&$ids){
            $keys=array_map(fn($id)=>MigrationInitialSource::hash([(string)$id]),$ids);
            $owners=self::groups(self::read($db['WEB'],"SELECT key_hash,row_hash,batch_hash FROM prisma_web_origin WHERE table_name='inscripcions' AND key_hash IN (".
                implode(',',array_fill(0,count($keys),'?')).') ORDER BY key_hash',$keys),'key_hash');
        }
        foreach($page as $r){
            $matches=$other[(string)$r['ID']]??[];
            if(count($matches)!==1){$count[$matches?'multiple_counterparts':'missing_counterpart']++;continue;}
            $a=MigrationInitialSource::digest($r,$cols);$b=MigrationInitialSource::digest($matches[0],$cols);
            $count[$a===$b?'same_mapped_content':'different_mapped_content']++;
            if(!$ownerCheck)$count['owner_not_checked']++;
            else {
                $claim=$owners[MigrationInitialSource::hash([(string)$r['ID']])]??[];
                $webHash=$reverse?$a:$b;
                $count[count($claim)===1&&$claim[0]['row_hash']===$webHash&&MigrationInitialSource::hex($claim[0]['batch_hash'])
                    ?'owner_exact':'owner_review']++;
            }
        }
        self::bump($s,$count,[$page,$other,$owners]);
        if($page)$s['cursor']=(string)end($page)['ID'];
        if(count($page)<self::PAGE)self::next($s);
    }
    static function fiscalClass(array $original,array $coverage,array $pending,bool $pendingObservable): string {
        if($coverage&&$pending)return 'CONFLICT';
        $id=(int)$original['id'];
        if($coverage)return MigrationCoverageSupport::goodCoverage($coverage,$id)
            &&MigrationCoverageSupport::fieldMatch($coverage[0],['NUM_VISIBLE'=>$original['num'],'TOTAL'=>$original['import'],'E_FACT'=>$original['E_FACT']],['TOTAL'])
                ?'ORIGIN_CLAIM_MATCH':'CONFLICT';
        if($pending)return count($pending)===1&&MigrationCoverageSupport::fieldMatch($pending[0],[
            'source_id'=>$id,'original_reference'=>$original['num'],'family_id'=>$original['factura_relacionada'],
            'original_amount'=>$original['import'],'status'=>'PENDING_ISSUE'],['original_amount'])
                ?'PENDING_ISSUE_MATCH':'CONFLICT';
        if(!$pendingObservable)return 'NO_FISCAL_CLAIM_PENDING_UNOBSERVABLE';
        return $original['generada']===null&&(string)$original['E_FACT']==='0'
            ?'UNCOVERED_NOT_GENERATED':'UNCOVERED_ISSUED_OR_UNKNOWN';
    }
    static function originColumns(): array {
        return ['id','num','import','E_FACT','generada','factura_relacionada'];
    }
    static function fiscalReady(array $m): bool {
        return self::have($m,'GESTIO','factures',self::originColumns())
            &&($m['GESTIO']['factures']['pk']??null)===['id']
            &&self::have($m,'SIF','factura',['ID','UUID_FACTURA','IDEMPOTENCY_KEY','NUM_VISIBLE','TOTAL','E_FACT','ESTAT_FACTURA','ESTAT_AEAT','SOURCE_CHANNEL'])
            &&($m['SIF']['factura']['pk']??null)===['ID']
            &&self::have($m,'SIF','historical_invoice_legacy_coverage',['SOURCE_TYPE','SOURCE_ID','UUID_FACTURA','IDEMPOTENCY_KEY']);
    }
    static function sifSource(array $db,array &$s): void {
        $m=$s['meta'];if(!self::fiscalReady($m)){self::skip($s,'FISCAL_CLAIM_STRUCTURE_REVIEW');return;}
        $pendingObservable=self::have($m,'SIF','historical_pending_issue',['source_id','original_reference','family_id','original_amount','status']);
        $page=self::rows($db['GESTIO'],'factures','id',self::originColumns(),$s['cursor']);$ids=array_column($page,'id');
        $cov=MigrationCoverageSupport::coverage($db['SIF'],$ids);
        $pending=$pendingObservable?self::groups(self::byKeys($db['SIF'],'historical_pending_issue','source_id',
            ['source_id','original_reference','family_id','original_amount','status'],$ids),'source_id'):[];
        $count=['rows'=>count($page)];
        foreach($page as $r){
            $class=self::fiscalClass($r,$cov[$r['id']]??[],$pending[$r['id']]??[],$pendingObservable);
            $count[$class]=($count[$class]??0)+1;
        }
        self::bump($s,$count,[$page,$cov,$pending,$pendingObservable]);
        if($page)$s['cursor']=(string)end($page)['id'];
        if(count($page)<self::PAGE)self::next($s);
    }
    static function sifTarget(array $db,array &$s): void {
        if(!self::fiscalReady($s['meta'])){self::skip($s,'FISCAL_CLAIM_STRUCTURE_REVIEW');return;}
        $page=self::rows($db['SIF'],'factura','ID',['ID','UUID_FACTURA','IDEMPOTENCY_KEY','NUM_VISIBLE','TOTAL','E_FACT','ESTAT_FACTURA','ESTAT_AEAT','SOURCE_CHANNEL'],$s['cursor']);
        $uuid=array_column($page,'UUID_FACTURA');
        $claims=self::groups(self::byKeys($db['SIF'],'historical_invoice_legacy_coverage','UUID_FACTURA',
            ['SOURCE_TYPE','SOURCE_ID','UUID_FACTURA','IDEMPOTENCY_KEY'],$uuid),'UUID_FACTURA');
        $ids=[];foreach($claims as $cs)foreach($cs as $c)if($c['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES')$ids[]=$c['SOURCE_ID'];
        $orig=self::groups(self::byKeys($db['GESTIO'],'factures','id',self::originColumns(),array_values(array_unique($ids))),'id');
        $count=['rows'=>count($page),'historical_claim_matches'=>0,'historic_or_claim_review'=>0,'native_or_review'=>0];
        foreach($page as $f){
            $cs=$claims[$f['UUID_FACTURA']]??[];
            if($f['ESTAT_FACTURA']!=='HISTORICAL'&&$f['ESTAT_AEAT']!=='NO_VERIFACTU'&&$f['SOURCE_CHANNEL']!=='MIGRACIO'&&!$cs){
                $count['native_or_review']++;continue;
            }
            $c=$cs[0]??[];$r=$orig[$c['SOURCE_ID']??'']??[];
            $ok=count($cs)===1&&($c['SOURCE_TYPE']??null)==='HISTORIC_WEB_FACTURES'&&count($r)===1
                &&self::fiscalClass($r[0],[array_merge($f,['CLAIM_UUID'=>$c['UUID_FACTURA'],'CLAIM_KEY'=>$c['IDEMPOTENCY_KEY']])],[],true)==='ORIGIN_CLAIM_MATCH';
            $count[$ok?'historical_claim_matches':'historic_or_claim_review']++;
        }
        self::bump($s,$count,[$page,$claims,$orig]);
        if($page)$s['cursor']=(string)end($page)['ID'];
        if(count($page)<self::PAGE)self::next($s);
    }
    static function step(array $db,array &$s,array $policies,array $spec,string $env): void {
        switch($s['phase']){
            case 'INVENTORY':
                $i=$s['inventory_index'];if($i===count($s['items'])){self::next($s);return;}
                [$role,$name]=$s['items'][$i];$r=self::inventoryRow($db,$s['meta'],$policies,$role,$name);
                $s['tables'][]=$r;$s['inventory_index']++;
                self::bump($s,['tables'=>1,'exact_counts'=>$r['count_status']==='EXACT_COUNT'?1:0],$r);
                return;
            case 'WEB_SOURCE':case 'WEB_TARGET':self::webPage($db,$s,$spec,$env);return;
            case 'SIF_SOURCE':self::sifSource($db,$s);return;
            case 'SIF_TARGET':self::sifTarget($db,$s);return;
            default:throw new DomainException('COVERAGE_PHASE');
        }
    }
    static function summary(array $s): array {
        $consistency=[];foreach(['WEB_SOURCE'=>['GESTIO','inscripcions'],'WEB_TARGET'=>['WEB','inscripcions'],
            'SIF_SOURCE'=>['GESTIO','factures'],'SIF_TARGET'=>['SIF','factura']] as $phase=>[$role,$table]){
            $actual=self::phaseTable($s,$role,$table);
            $observed=$s['counts'][$phase]['rows']??null;
            $consistency[$phase]=($actual['count_status']??null)==='EXACT_COUNT'&&$observed!==null&&$actual['count']===$observed
                ?'COUNT_MATCH': 'REVIEW';
        }
        return ['pass'=>$s['pass'],'chain'=>$s['chain'],'schema_sha'=>$s['schema_sha'],'steps'=>$s['steps'],
            'counts'=>$s['counts'],'skipped'=>$s['skipped'],'scan_count_consistency'=>$consistency,
            'web_column_type_review'=>$s['web_column_type_review'],'tables'=>$s['tables']];
    }
    static function status(array $state,string $status,?string $code=null): array {
        $s=$state['work']??null;$summary=$s?self::summary($s):null;
        $done=$status==='FINISHED';
        $two=$done&&($state['passes']??null)===2&&isset($state['first']);
        $stable=$two&&$state['first']['chain']===$summary['chain']&&$state['first']['schema_sha']===$summary['schema_sha'];
        return ['format'=>self::FORMAT,'run'=>$state['run']??null,'environment'=>$state['environment']??null,'status'=>$status,
            'code'=>$code,'assessment'=>!$done?'INCOMPLETE':($two?($stable?'STABLE_OBSERVATION':'DRIFT_REVIEW'):'PRELIMINARY_OBSERVATION'),
            'go'=>'NO_GO','apply_authorized'=>false,'database_writes'=>0,'flags_changed'=>0,'updated_at'=>gmdate('c'),
            'pass'=>$s['pass']??null,'phase'=>$s['phase']??null,'inventory_done'=>$s['inventory_index']??0,
            'inventory_total'=>count($s['items']??[]),'stable_two_passes'=>$stable,
            'snapshot_semantics'=>'READ_ONLY_PER_TICK_NOT_GLOBAL_SNAPSHOT','plan_membership_and_fiscal_proof_verified'=>false,
            'observations'=>$summary,'first_pass'=>$state['first']??null];
    }
    static function backlog(array $summary): array {
        $migration=[];$reconstruction=[];$review=[];$index=[];$sourceTables=[];
        foreach($summary['tables'] as $r){
            $index[$r['role'].'.'.$r['name']]=$r;
            if($r['role']==='GESTIO')$sourceTables[]=$r;
        }
        foreach($summary['tables'] as $r){
            $observed=[];
            foreach($r['sources'] as $source){
                $o=$index[$source]??null;
                $observed[]=['source'=>$source,'count'=>$o['count']??null,'count_status'=>$o['count_status']??'EXTERNAL_PROOF_OR_NOT_OBSERVED'];
            }
            $r['source_observations']=$observed;
            // A count delta is meaningful only for 1:1 original WEB routes; it is never a missing-PK count.
            if($r['role']==='WEB'&&in_array($r['policy'],['MIGRATE_ORIGINAL','RETAIN_MAPPED_ORIGINAL'],true)
                &&count($observed)===1&&$r['count_status']==='EXACT_COUNT'&&$observed[0]['count_status']==='EXACT_COUNT'){
                $r['source_minus_target_count_only']=$observed[0]['count']-$r['count'];
            }
            if(in_array($r['policy'],self::MIGRATION,true))$migration[]=$r;
            elseif(in_array($r['policy'],self::RECONSTRUCTION,true))$reconstruction[]=$r;
            elseif($r['policy']==='REVIEW_UNCLASSIFIED')$review[]=$r;
        }
        return ['migration'=>$migration,'reconstruction'=>$reconstruction,'unclassified'=>$review,'source_tables'=>$sourceTables];
    }
}
