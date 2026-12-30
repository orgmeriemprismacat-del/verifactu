<?php
declare(strict_types=1);
// Mòdul d'inventari observacional: no inclou cap motor d'aplicació.
if(!defined('PRISMA_MIGRATION_ANALYSIS')&&!defined('PRISMA_BATCH_PRIVATE'))exit(1);

final class MigrationLiveAnalysis
{
    const VERSION='20261230-03';
    const SOURCE_FORMAT='gestio-digest-v1';
    const SCHEMAS=['gestio','web_dev','gestio_dev','sif_dev'];
    const CLASSES=['rows','invoices','bridges','projections'];
    public static function check(bool $ok,string $code):void{if(!$ok)throw new DomainException($code);}
    public static function id(string $s):string{
        self::check($s!==''&&strlen($s)<=128&&!preg_match('/[\x00-\x1f\x7f]/',$s),'CATALOG');
        return '`'.str_replace('`','``',$s).'`';
    }
    public static function map():array{
        $map=json_decode(file_get_contents(dirname(__DIR__).'/incremental-dev/panell/mapa.json'),true,64,JSON_THROW_ON_ERROR);
        $out=[];
        foreach($map as $t=>$m){
            // Same exclusions as the four-snapshot incremental planner.
            if(!in_array($m['dest']??null,['web_dev','gestio_dev'],true)||in_array($t,['intranet','params'],true))continue;
            self::check(is_array($m['pk']??null)&&$m['pk']&&is_array($m['cols']??null)&&!array_diff($m['pk'],$m['cols']),'CATALOG');
            self::id($t);foreach($m['cols'] as $c)self::id($c);
            $out[$t]=$m;
        }
        return $out;
    }
    public static function validRun(mixed $run):bool{return is_string($run)&&preg_match('/^[a-zA-Z0-9._-]{12,80}$/D',$run)===1&&!str_contains($run,'..');}
    public static function sourceMode(array $c):string{
        $mode=$c['source_mode']??'direct';self::check(in_array($mode,['direct','direct-existing-account','import'],true),'CONFIG');return $mode;
    }
    public static function sourceConfigPrivate(string $path):void{
        clearstatcache(true,$path);$perms=is_file($path)?fileperms($path):false;
        self::check(!is_link($path)&&is_int($perms)&&($perms&0077)===0&&($perms&0400)!==0,'SOURCE_CONFIG_PERMISSIONS');
    }
    public static function readSql(string $sql):void{
        // No externally supplied SQL, multiple statements, file output, locking
        // reads or session/user-variable mutations. All callers build closed SELECTs.
        self::check(str_starts_with($sql,'SELECT ')&&!preg_match('/;|--|\/\*|#|:=|\bINTO\b|\bFOR\s+(?:UPDATE|SHARE)\b|\bLOCK\s+IN\s+SHARE\s+MODE\b|\b(?:GET_LOCK|RELEASE_LOCK|RELEASE_ALL_LOCKS|SLEEP|BENCHMARK|LOAD_FILE)\s*\(/i',$sql),'READ_QUERY');
    }
    public static function sourceDsn(array $b,string $schema='gestio'):string{
        self::check(in_array($schema,['gestio','web','web_prisma','factures'],true),'DSN_INVALID');
        foreach(['dsn','user','password'] as $k)self::check(is_string($b[$k]??null)&&$b[$k]!=='','SOURCE_CONFIG');
        self::check(!isset($b['options'])&&str_starts_with($b['dsn'],'mysql:'),'DSN_INVALID');$parts=[];
        foreach(explode(';',substr($b['dsn'],6)) as $p){if($p==='')continue;
            self::check(str_contains($p,'='),'DSN_INVALID');[$k,$v]=array_map('trim',explode('=',$p,2));
            self::check(in_array($k,['host','port','dbname','charset'],true)&&!isset($parts[$k])&&$v!==''&&!preg_match('/[\x00-\x1f\x7f]/',$v),'DSN_INVALID');$parts[$k]=$v;}
        $port=$parts['port']??'3306';self::check(($parts['dbname']??null)===$schema&&!empty($parts['host'])&&!str_starts_with(strtolower($parts['host']),'p:')&&($parts['charset']??'utf8mb4')==='utf8mb4'&&ctype_digit($port)&&(int)$port>=1&&(int)$port<=65535,'DSN_INVALID');
        return $b['dsn'];
    }
    public static function validate(array $c):void{
        self::check(self::validRun($c['run']??null),'CONFIG');
        if(self::sourceMode($c)==='direct-existing-account'){self::check(is_array($c['source']??null),'SOURCE_CONFIG');self::sourceDsn($c['source']);}
        if(self::sourceMode($c)==='import'){self::check(self::validRun($c['source_run']??null),'CONFIG');
            self::check(empty($c['source']['dsn'])&&empty($c['source']['user'])&&empty($c['source']['password']),'SOURCE_CREDENTIALS_ON_DEV');}
        foreach(['batch_rows'=>[1,500],'budget_seconds'=>[1,20],'reserve_minutes'=>[1,1439],'margin_percent'=>[0,200]] as $k=>[$min,$max])
            self::check(is_int($c[$k]??null)&&$c[$k]>=$min&&$c[$k]<=$max,'CONFIG');
        self::check(array_key_exists('fixed_minutes',$c)&&($c['fixed_minutes']===null||(is_int($c['fixed_minutes'])&&$c['fixed_minutes']>=0)),'CONFIG');
        self::check(is_array($c['measured_rates']??null)&&!array_diff(array_keys($c['measured_rates']),self::CLASSES),'CONFIG');
        foreach($c['measured_rates'] as $rate)self::check((is_int($rate)||is_float($rate))&&is_finite((float)$rate)&&$rate>0,'CONFIG');
    }
    // Strict 'direct' mode still requires an independently provisioned reader,
    // not merely a writer in a READ ONLY transaction. Reject roles, grant option and wildcard scopes.
    public static function sourceGrants(array $grants):void{
        $select=false;
        foreach($grants as $grant){
            self::check(is_string($grant)&&!preg_match('/WITH\s+(?:GRANT|ADMIN)\s+OPTION/i',$grant),'SOURCE_GRANTS');
            if(preg_match('/^GRANT USAGE ON \*\.\* TO /i',$grant))continue;
            if(preg_match('/^GRANT SELECT ON `?gestio`?\.(?:\*|`[a-zA-Z0-9_]+`|[a-zA-Z0-9_]+) TO /i',$grant)){$select=true;continue;}
            throw new DomainException('SOURCE_GRANTS');
        }
        self::check($select,'SOURCE_GRANTS');
    }
    public static function key(array $row,array $pk):string{
        return json_encode(array_map(static function($col)use($row){self::check(isset($row[$col]),'NULL_KEY');return (string)$row[$col];},$pk),JSON_THROW_ON_ERROR);
    }
    // Lexicographic keyset scans; index-compatible even for the composite cursos key.
    public static function after(array $pk,?array $cursor):array{
        if($cursor===null)return ['',[]];
        self::check(count($cursor)===count($pk),'CURSOR');$or=[];$args=[];
        foreach($pk as $i=>$col){$and=[];for($j=0;$j<$i;$j++){$and[]=self::id($pk[$j]).'=?';$args[]=$cursor[$j];}
            $and[]=self::id($col).'>?';$args[]=$cursor[$i];$or[]='('.implode(' AND ',$and).')';}
        return [' WHERE '.implode(' OR ',$or),$args];
    }
    public static function filter(array $cols,array $keys):array{
        self::check($keys&&count($keys)<=500&&$cols,'KEYSET');
        $tuple=count($cols)>1;
        $lhs=implode(',',array_map([self::class,'id'],$cols));
        $atom=implode(',',array_fill(0,count($cols),'?'));
        $args=[];foreach($keys as $key){self::check(count($key)===count($cols),'KEYSET');array_push($args,...$key);}
        return [($tuple?'('.$lhs.')':$lhs).' IN ('.implode(',',array_fill(0,count($keys),$tuple?'('.$atom.')':$atom)).')',$args];
    }
    // Digest only mapped fields, with a separate representation of NULL.
    // The projected rows never include names, addresses, fiscal data or passwords.
    public static function projection(array $m):string{
        $parts=[];foreach($m['cols'] as $col){$q=self::id($col);$parts[]="IF($q IS NULL,'N',CONCAT('V',SHA2(CAST($q AS CHAR CHARACTER SET utf8mb4),256)))";}
        return implode(',',array_map([self::class,'id'],$m['pk'])).',SHA2(CONCAT('.implode(',',$parts).'),256) AS `__digest`';
    }
    public static function index(array $rows,array $pk):array{
        $out=[];foreach($rows as $r){$k=self::key($r,$pk);self::check(!isset($out[$k]),'DUPLICATE_KEY');$out[$k]=$r;}return $out;
    }
    public static function tally(array $a,array $b,array $pk,bool $reverse):array{
        $other=self::index($b,$pk);$r=['seen'=>0,'same'=>0,'missing'=>0,'different'=>0,'dev_only'=>0];
        foreach($a as $row){$r['seen']++;$k=self::key($row,$pk);$v=$other[$k]??null;
            if($reverse){if(!$v)$r['dev_only']++;continue;}
            self::check(is_string($row['__digest']??null)&&preg_match('/^[a-f0-9]{64}$/D',$row['__digest'])===1,'DIGEST');
            if(!$v)$r['missing']++;else{self::check(is_string($v['__digest']??null)&&preg_match('/^[a-f0-9]{64}$/D',$v['__digest'])===1,'DIGEST');
                if(hash_equals($row['__digest'],$v['__digest']))$r['same']++;else $r['different']++;}
        }return $r;
    }
    public static function blank(string $dest):array{
        return ['dest'=>$dest,'source'=>0,'destination'=>0,'same'=>0,'missing'=>0,'different'=>0,'dev_only'=>0,'seconds'=>0.0,'batches'=>0,'status'=>'PENDENT'];
    }
    public static function add(array &$row,array $counts,bool $reverse,float $seconds):void{
        $row[$reverse?'destination':'source']+=$counts['seen'];foreach(['same','missing','different','dev_only'] as $key)$row[$key]+=$counts[$key];
        $row['seconds']+=$seconds;$row['batches']++;
    }
    public static function deadline(array $units,array $rates,array $c):?int{
        $s=0.0;foreach(self::CLASSES as $kind){$n=$units[$kind]??0;if(!$n)continue;$rate=$rates[$kind]??0;if($rate<=0)return null;$s+=$n/$rate;}
        return (int)ceil($s*(1+$c['margin_percent']/100)/60)+$c['reserve_minutes']+($c['fixed_minutes']??0);
    }
    public static function report(array $state,array $c):array{
        $units=array_fill_keys(self::CLASSES,0);$prod=0;$bad=0;$done=0;$review=0;$seen=0;$seconds=0.0;
        foreach($state['tables'] as $r){
            $seen+=$r['source']+$r['destination'];$seconds+=$r['seconds'];
            if($r['status']==='COMPLET')$done++;elseif($r['status']!=='PENDENT'&&$r['status']!=='EN_CURS')$bad++;
            $units['rows']+=$r['missing']+$r['different'];$review+=$r['different']+$r['dev_only'];if($r['dest']==='web_dev')$prod+=$r['source'];
        }
        $f=$state['fiscal'];$p=$state['projections'];
        $units['invoices']=$f['uncovered'];$units['bridges']=$f['no_bridge']+$f['uncovered'];$units['projections']=$p['no_price']+$p['unresolved'];
        $complete=$state['phase']==='finished'&&$bad===0&&!$f['error']&&!$p['error'];
        // Metadata counts are approximate, never a proof of the number of rows.
        $totalApprox=0;foreach($state['tables'] as $t=>$r){foreach(['gestio',$r['dest']] as $db)$totalApprox+=(int)($state['inventory'][$db][$t]['estimate']??0);}
        $scanRemaining=$seen>0&&$seconds>0&&$totalApprox>=$seen?(int)ceil(($totalApprox-$seen)*$seconds/$seen):null;
        $elapsed=max(0,strtotime($state['observed_at']??gmdate('c'))-strtotime($state['started']));
        $wallRemaining=$seen>0&&$elapsed>0&&$totalApprox>=$seen?(int)ceil(($totalApprox-$seen)*$elapsed/$seen):null;
        $rates=['rapid'=>['rows'=>20,'invoices'=>1,'bridges'=>5,'projections'=>5],
            'mitja'=>['rows'=>10,'invoices'=>0.5,'bridges'=>2,'projections'=>2],
            'lent'=>['rows'=>5,'invoices'=>0.25,'bridges'=>1,'projections'=>1]];
        $scenarios=[];foreach($rates as $name=>$rate)$scenarios[$name]=['rates'=>$rate,
            'dev_minutes'=>$complete?self::deadline($units,$rate,$c):null,
            'web_initial_minutes'=>$complete?self::deadline(['rows'=>$prod],$rate,$c):null,
            'combined_partial_minutes'=>$complete?self::deadline(array_replace($units,['rows'=>$units['rows']+$prod]),$rate,$c):null];
        $measured=$complete&&$c['fixed_minutes']!==null?self::deadline($units,$c['measured_rates'],$c):null;
        return ['version'=>self::VERSION,'run'=>$c['run'],'started'=>$state['started'],'updated'=>$state['observed_at']??gmdate('c'),
            'source_mode'=>$state['source_mode']??'direct','source_capture'=>$state['source_capture']??null,'phase'=>$state['phase'],'tables'=>$state['tables'],'done_tables'=>$done,'failed_tables'=>$bad,
            'seen'=>$seen,'scan_seconds'=>round($seconds,2),'approx_rows'=>$totalApprox,'approx_scan_remaining_seconds'=>$complete?0:$scanRemaining,'wall_elapsed_seconds'=>$elapsed,'approx_wall_remaining_seconds'=>$complete?0:$wallRemaining,
            'inventory'=>$state['inventory'],'fiscal'=>$f,'projections'=>$p,'units'=>$units,'review_rows'=>$review,
            'prod_web_source_rows'=>$prod,'scenarios'=>$scenarios,'measured_minutes'=>$measured,'fixed_minutes'=>$c['fixed_minutes'],
            'measured_rates'=>$c['measured_rates'],'margin_percent'=>$c['margin_percent'],'reserve_minutes'=>$c['reserve_minutes'],
            'window_minutes'=>1439,'complete'=>$complete,'baseline'=>'NO_VERIFICADA','production'=>'DESTINS_NO_INSPECCIONATS','go'=>'NO_GO'];
    }
    public static function path():string{return dirname(__DIR__,2).'/migration-data/analysis-live';}
    public static function readReport():?array{
        $path=self::path().'/report.json';if(!is_file($path)||is_link($path)||filesize($path)>4*1024*1024)return null;
        try{$r=json_decode(file_get_contents($path),true,64,JSON_THROW_ON_ERROR);return is_array($r)&&($r['version']??null)===self::VERSION?$r:null;}catch(Throwable){return null;}
    }
    public static function atomic(string $path,array $data):void{
        self::check(!is_link($path),'PATH');$tmp=$path.'.tmp.'.bin2hex(random_bytes(6));
        try{self::check(file_put_contents($tmp,json_encode($data,JSON_THROW_ON_ERROR),LOCK_EX)!==false,'STATE_WRITE');
            self::check(chmod($tmp,0600)&&rename($tmp,$path),'STATE_WRITE');}finally{if(is_file($tmp))unlink($tmp);}
    }
}
