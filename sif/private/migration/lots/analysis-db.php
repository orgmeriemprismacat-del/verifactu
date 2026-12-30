<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
require_once __DIR__.'/analysis-core.php';
// All business queries in this module are fixed SELECTs; no apply engine.
final class MigrationAnalysisDb
{
    private static ?WeakMap $sourceTransactions=null;
    public static function query(PDO $d,string $sql,array $args=[]):array{
        MigrationLiveAnalysis::readSql($sql);
        if(self::$sourceTransactions!==null&&isset(self::$sourceTransactions[$d]))
            MigrationLiveAnalysis::check($d->inTransaction(),'READ_ONLY_FAILED');
        $q=$d->prepare($sql);$q->execute($args);$rows=$q->fetchAll(PDO::FETCH_ASSOC);$q->closeCursor();return $rows;
    }
    public static function bundle(string $prefix):array{return ['dsn'=>(string)getenv($prefix.'DSN'),'user'=>(string)getenv($prefix.'USER'),'password'=>(string)getenv($prefix.'PASSWORD')];}
    public static function connect(array $b,string $schema,string $ca='',bool $productionObservation=false):PDO{
        MigrationLiveAnalysis::check(!$productionObservation||in_array($schema,['web','web_prisma','factures'],true),'DSN_INVALID');
        $strict=$schema==='gestio'||$productionObservation;
        // Same DSN validator as WEB migration; no options injected by private config.
        $dsn=$strict?MigrationLiveAnalysis::sourceDsn($b,$schema):DevMigrationWebScope::dsn($b,$b,$schema);
        $o=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_PERSISTENT=>false,
            PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false,
            PDO::ATTR_TIMEOUT=>3,PDO::ATTR_STRINGIFY_FETCHES=>true];
        if($strict){
            preg_match('/(?:^|;)\s*host\s*=\s*([^;]+)/i',substr($dsn,6),$m);$host=trim($m[1]??'');
            if(!in_array(strtolower($host),['localhost','127.0.0.1','::1'],true)){
                // A remote source always uses certificate verification. Use an
                // explicit CA or the PHP/OpenSSL trust file if available.
                if($ca===''&&function_exists('openssl_get_cert_locations')){
                    $locations=openssl_get_cert_locations();
                    foreach(['ini_cafile','default_cert_file'] as $k){$candidate=$locations[$k]??'';if(is_string($candidate)&&$candidate!==''&&is_file($candidate)&&is_readable($candidate)){$ca=$candidate;break;}}
                }
                MigrationLiveAnalysis::check($ca!==''&&is_file($ca)&&is_readable($ca),'SOURCE_TLS_CA');
                $o[PDO::MYSQL_ATTR_SSL_CA]=$ca;$o[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT]=true;
            }
        }
        $d=new PDO($dsn,$b['user'],$b['password'],$o);
        if($strict&&isset($o[PDO::MYSQL_ATTR_SSL_CA])){
            $row=$d->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_NUM);
            MigrationLiveAnalysis::check(is_array($row)&&!empty($row[1]),'SOURCE_TLS');
        }
        return $d;
    }
    public static function open(array $c):array{
        $pay=dirname(__DIR__,3);
        require_once $pay.'/config/load-runtime-secrets.php';
        MigrationLiveAnalysis::check(getenv('SIF_ENV')==='development','DEV_ONLY');
        require_once $pay.'/src/autoload.php';
        require_once dirname(__DIR__).'/incremental-dev/panell/web-scope.php';
        require_once __DIR__.'/connection-check.php';
        $cfg=(static function($root){return require $root.'/config/sif.php';})($pay);
        MigrationLiveAnalysis::check(($cfg['env']??null)==='development'&&!Prisma\Sif\Service\FiscalRuntimeFlags::aeatEnabled()
            &&!Prisma\Sif\Service\FiscalRuntimeFlags::qrEnabled()&&getenv('SIF_AEAT_PRODUCTION_ENABLED')!=='1','DEV_ONLY');
        SifDatabaseCredentialBoundary::assertSafe($cfg);
        $history=self::bundle('SIF_LEGACY_HISTORY_DB_');$web=$cfg['legacy_db']??[];$sif=$cfg['db']??[];
        $db=[];$mode=MigrationLiveAnalysis::sourceMode($c);
        $db['web_dev']=DevMigrationWebScope::open($cfg,$web);
        $db['gestio_dev']=self::connect($history,'gestio_dev');
        DevMigrationWebScope::dsn($sif,$sif,'sif_dev');
        $db['sif_dev']=Prisma\Sif\Database\ConnectionFactory::make($cfg);
        $pins=[];
        foreach($db as $schema=>$d)$pins[$schema]=self::prepareRead($d,$schema);
        if($mode!=='import'){
            $source=$c['source']??[];
            MigrationLiveAnalysis::check(is_array($source),'SOURCE_CONFIG');
            MigrationLiveAnalysis::sourceDsn($source);
            // Old strict mode retains the grant/account checks unchanged.
            // Explicit existing-account mode uses only a separate CLI connection;
            // never inject this credential into the application environment or factories.
            if($mode==='direct')foreach([$history,$web,$sif] as $dev)
                MigrationLiveAnalysis::check(($source['user']??null)!==($dev['user']??null),'SOURCE_IDENTITY');
            $db['gestio']=self::connect($source,'gestio',(string)($c['source_ca']??''));
            $pins['gestio']=self::prepareSource($db['gestio'],$mode);
        }
        return [$db,$pins];
    }
    public static function prepareSource(PDO $d,string $mode):string{
        MigrationLiveAnalysis::check(in_array($mode,['direct','direct-existing-account'],true)&&!$d->inTransaction(),'SOURCE_CONFIG');
        // Apply and verify session read-only, exact schema and timeout before any
        // data query. Existing-account mode deliberately does NOT alter GRANTs.
        $pin=self::prepareRead($d,'gestio');
        if($mode==='direct')MigrationLiveAnalysis::sourceGrants($d->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN));
        MigrationLiveAnalysis::check($d->exec('START TRANSACTION READ ONLY')!==false&&$d->inTransaction(),'READ_ONLY_FAILED');
        self::$sourceTransactions??=new WeakMap();self::$sourceTransactions[$d]=true;
        // No commit or write path; the connection is disposed at the end of the cron.
        return $pin;
    }
    public static function prepareRead(PDO $d,string $schema,bool $productionObservation=false):string{
        MigrationLiveAnalysis::check($productionObservation?in_array($schema,['web','web_prisma','factures'],true):in_array($schema,MigrationLiveAnalysis::SCHEMAS,true),'DSN_INVALID');
        MigrationLiveAnalysis::check($d->setAttribute(PDO::ATTR_STRINGIFY_FETCHES,true),'READ_ONLY_FAILED');
        // Explicit read-only and bounded server execution, MySQL or MariaDB.
        MigrationLiveAnalysis::check($d->exec('SET SESSION TRANSACTION READ ONLY')!==false,'READ_ONLY_FAILED');
        try{$ro=$d->query('SELECT @@session.transaction_read_only')->fetchColumn();}
        catch(PDOException $e){if((int)($e->errorInfo[1]??0)!==1193)throw $e;$ro=$d->query('SELECT @@session.tx_read_only')->fetchColumn();}
        MigrationLiveAnalysis::check(in_array($ro,[1,'1'],true)&&$d->query('SELECT DATABASE()')->fetchColumn()===$schema,'READ_ONLY_FAILED');
        MigrationLiveAnalysis::check($d->exec('SET NAMES utf8mb4')!==false,'READ_ONLY_FAILED');
        try{MigrationLiveAnalysis::check($d->exec('SET SESSION MAX_EXECUTION_TIME=2500')!==false,'READ_ONLY_FAILED');}
        catch(PDOException $e){if((int)($e->errorInfo[1]??0)!==1193)throw $e;MigrationLiveAnalysis::check($d->exec('SET SESSION max_statement_time=2.5')!==false,'READ_ONLY_FAILED');}
        $identity=self::query($d,'SELECT @@hostname AS host,@@port AS port,DATABASE() AS db,CURRENT_USER() AS account');
        return hash('sha256',json_encode($identity,JSON_THROW_ON_ERROR));
    }
    /** Only for the separate private production census, never an application factory. */
    public static function productionRead(array $bundle,string $schema,string $ca=''):array{
        $d=self::connect($bundle,$schema,$ca,true);
        $pin=self::prepareRead($d,$schema,true);
        MigrationLiveAnalysis::check($d->exec('START TRANSACTION READ ONLY')!==false&&$d->inTransaction(),'READ_ONLY_FAILED');
        self::$sourceTransactions??=new WeakMap();self::$sourceTransactions[$d]=true;
        return [$d,$pin];
    }
    public static function inventory(array $db):array{
        $out=[];foreach($db as $name=>$d){$out[$name]=[];
            foreach(self::query($d,"SELECT TABLE_NAME,ENGINE,TABLE_ROWS FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME") as $row)
                $out[$name][$row['TABLE_NAME']]=['engine'=>$row['ENGINE'],'estimate'=>max(0,(int)$row['TABLE_ROWS'])];
        }return $out;
    }
    public static function schema(PDO $d,string $table,array $m):void{
        $cols=array_column(self::query($d,'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]),'COLUMN_NAME');
        MigrationLiveAnalysis::check($cols&&!array_diff($m['cols'],$cols),'COLUMNS');
        $pk=array_column(self::query($d,"SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX",[$table]),'COLUMN_NAME');
        MigrationLiveAnalysis::check($pk===$m['pk'],'PRIMARY_KEY');
    }
    public static function page(PDO $d,string $table,array $m,?array $cursor,int $limit,bool $reverse):array{
        [$where,$args]=MigrationLiveAnalysis::after($m['pk'],$cursor);
        $proj=$reverse?implode(',',array_map([MigrationLiveAnalysis::class,'id'],$m['pk'])):MigrationLiveAnalysis::projection($m);
        // Creation/document date only; never represented as last modified.
        if(!$reverse&&in_array($table,['inscripcions','factures'],true)){
            $col=MigrationLiveAnalysis::id($table==='inscripcions'?'DATA_INSC':'data');$proj.=",IF($col>='2026-10-28',1,0) AS `__recent`";
            if($table==='factures')$proj.=",IF(`data_pagament` IS NOT NULL AND CAST(`data_pagament` AS CHAR) NOT LIKE '0000-00-00%',1,0) AS `__paid`";
            if($table==='inscripcions')$proj.=",`IDPAG` AS `__idpag`,`FACTURA_RELACIONADA` AS `__family`";
        }
        $sql='SELECT '.$proj.' FROM '.MigrationLiveAnalysis::id($table).$where.' ORDER BY '.implode(',',array_map([MigrationLiveAnalysis::class,'id'],$m['pk'])).' LIMIT '.(int)$limit;
        return self::query($d,$sql,$args);
    }
    public static function matching(PDO $d,string $table,array $m,array $page,bool $reverse):array{
        if(!$page)return [];
        $pk=$m['pk'];$keys=array_map(fn($r)=>array_map(fn($k)=>(string)$r[$k],$pk),$page);
        [$where,$args]=MigrationLiveAnalysis::filter($pk,$keys);
        $proj=$reverse?implode(',',array_map([MigrationLiveAnalysis::class,'id'],$pk)):MigrationLiveAnalysis::projection($m);
        return self::query($d,'SELECT '.$proj.' FROM '.MigrationLiveAnalysis::id($table).' WHERE '.$where,$args);
    }
    public static function fiscal(array $db,array $page,array &$f):void{
        if(!$page)return;
        [$where,$args]=MigrationLiveAnalysis::filter(['SOURCE_ID'],array_map(fn($r)=>["{$r['id']}"],$page));
        // Only UUIDs and origin keys in memory. An existing row is not fiscal proof.
        $cov=self::query($db['sif_dev'],"SELECT h.SOURCE_ID,h.UUID_FACTURA,f.ESTAT_FACTURA,f.ESTAT_AEAT,f.SOURCE_CHANNEL FROM historical_invoice_legacy_coverage h LEFT JOIN factura f ON f.UUID_FACTURA=h.UUID_FACTURA WHERE h.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND h.".$where,$args);
        $group=[];$uuids=[];foreach($cov as $r){$group[(string)$r['SOURCE_ID']][]=$r;if($r['UUID_FACTURA']!==null)$uuids[(string)$r['UUID_FACTURA']]=true;}
        $bridges=[];
        foreach(array_chunk(array_keys($uuids),500) as $chunk){
            [$w,$a]=MigrationLiveAnalysis::filter(['SIF_UUID_FACTURA'],array_map(fn($u)=>[$u],$chunk));
            foreach(self::query($db['web_dev'],'SELECT SIF_UUID_FACTURA,COUNT(*) AS n FROM fact_rels WHERE '.$w.' GROUP BY SIF_UUID_FACTURA',$a) as $r)$bridges[$r['SIF_UUID_FACTURA']]=(int)$r['n'];
        }
        foreach($page as $r){$f['checked']++;$matches=$group[(string)$r['id']]??[];
            if(!$matches){$f['uncovered']++;continue;}
            if(count($matches)!==1||$matches[0]['ESTAT_FACTURA']!=='HISTORICAL'||$matches[0]['ESTAT_AEAT']!=='NO_VERIFACTU'||$matches[0]['SOURCE_CHANNEL']!=='MIGRACIO'){$f['review']++;continue;}
            $f['covered']++;$n=$bridges[$matches[0]['UUID_FACTURA']]??0;
            if(!$n)$f['no_bridge']++;elseif($n>1)$f['bridge_review']++;else $f['bridge_present']++;
        }
    }
    public static function projections(PDO $web,array $page,array $other,array &$p):void{
        if(!$page)return;$index=MigrationLiveAnalysis::index($other,['ID']);$keys=[];
        foreach($page as $r){$target=$index[MigrationLiveAnalysis::key($r,['ID'])]??null;
            if($target&&hash_equals((string)$r['__digest'],(string)$target['__digest']))$keys[]=[(string)$r['ID']];else $p['unresolved']++;
        }
        if(!$keys)return;[$where,$args]=MigrationLiveAnalysis::filter(['ID_INSC'],$keys);$counts=[];
        foreach(['course_enrollment_pricing_snapshot','usoc_affiliate_enrollment_price_snapshot'] as $table){
            foreach(self::query($web,'SELECT ID_INSC,COUNT(*) n FROM '.MigrationLiveAnalysis::id($table).' WHERE '.$where.' GROUP BY ID_INSC',$args) as $r)$counts[(string)$r['ID_INSC']]=($counts[(string)$r['ID_INSC']]??0)+(int)$r['n'];
        }
        foreach($keys as [$id]){$p['checked']++;$n=$counts[$id]??0;if(!$n)$p['no_price']++;elseif($n===1)$p['price_present']++;else $p['review']++;}
    }
    public static function overlap(PDO $web,array $page,array $other,array &$p):void{
        $index=MigrationLiveAnalysis::index($other,['ID']);$absent=[];
        foreach($page as $r)if(!isset($index[MigrationLiveAnalysis::key($r,['ID'])]))$absent[]=$r;
        foreach(['__idpag'=>'IDPAG','__family'=>'FACTURA_RELACIONADA'] as $alias=>$column){
            $keys=[];foreach($absent as $r)if(ctype_digit((string)($r[$alias]??''))&&(int)$r[$alias]>0)$keys[(string)$r[$alias]]=true;
            if(!$keys)continue;
            [$where,$args]=MigrationLiveAnalysis::filter([$column],array_map(fn($v)=>[(string)$v],array_keys($keys)));
            $matches=self::query($web,'SELECT '.MigrationLiveAnalysis::id($column).' AS ref FROM inscripcions WHERE '.$where.' GROUP BY '.MigrationLiveAnalysis::id($column),$args);
            $found=array_fill_keys(array_column($matches,'ref'),true);
            foreach($absent as $r)if(isset($found[(string)($r[$alias]??'')]))$p[$alias==='__idpag'?'idpag_overlap':'family_overlap']++;
        }
    }
    public static function error(Throwable $e):string{
        $allowed=['COLUMNS','PRIMARY_KEY','NULL_KEY','DUPLICATE_KEY','DIGEST','SOURCE_GRANTS','SOURCE_CONFIG','SOURCE_IDENTITY','SOURCE_TLS','SOURCE_TLS_CA','CONFIG_MISMATCH','DSN_INVALID','DEV_ONLY','DEV_SCOPE','READ_ONLY_FAILED','PIN_CHANGED','CONFIG','PATH','STATE_WRITE','STATE_INVALID','SOURCE_CREDENTIALS_ON_DEV','SOURCE_CONFIG_PERMISSIONS','READ_QUERY','SOURCE_MANIFEST','SOURCE_HASH','SOURCE_ROW','SOURCE_COUNT','SOURCE_DRIFT','SOURCE_INCOMPLETE','SOURCE_ROLE'];
        if($e instanceof DomainException&&in_array($e->getMessage(),$allowed,true))return $e->getMessage();
        if($e instanceof PDOException){$n=(int)($e->errorInfo[1]??0);return match($n){1044,1045,1142,1143,1227=>'ACCESS_DENIED',1146=>'TABLE_NOT_FOUND',1054=>'COLUMNS',1205,1317,1969,3024=>'TIMEOUT',default=>'DB_ERROR'};}
        return 'ANALYSIS_ERROR';
    }
    public static function initial(string $run,array $map,array $inventory,array $pins):array{
        $tables=[];foreach($map as $t=>$m)$tables[$t]=MigrationLiveAnalysis::blank($m['dest']);
        return ['version'=>MigrationLiveAnalysis::VERSION,'run'=>$run,'started'=>gmdate('c'),'pins'=>$pins,'map_hash'=>hash('sha256',json_encode($map,JSON_THROW_ON_ERROR)),'inventory'=>$inventory,
            'tables'=>$tables,'index'=>0,'reverse'=>false,'cursor'=>null,'phase'=>'scan',
            'fiscal'=>array_fill_keys(['checked','covered','uncovered','review','no_bridge','bridge_review','bridge_present','error'],0),
            'projections'=>array_fill_keys(['checked','unresolved','no_price','price_present','review','idpag_overlap','family_overlap','error'],0)];
    }
    public static function sourceControls(array &$state,array $db,string $t,array $page,array $other,array &$row):void{
        if($t==='factures'&&!$state['fiscal']['error']){
            try{$f=$state['fiscal'];self::fiscal($db,$page,$f);$state['fiscal']=$f;}
            catch(Throwable $e){$state['fiscal']['error']=self::error($e);}
        }
        if($t==='inscripcions'&&!$state['projections']['error']){
            try{$p=$state['projections'];self::projections($db['web_dev'],$page,$other,$p);self::overlap($db['web_dev'],$page,$other,$p);$state['projections']=$p;}
            catch(Throwable $e){$state['projections']['error']=self::error($e);}
        }
        if(in_array($t,['factures','inscripcions'],true))$row['recent_dated']=($row['recent_dated']??0)+array_sum(array_map(fn($r)=>(int)($r['__recent']??0),$page));
        if($t==='factures')$row['paid_dated']=($row['paid_dated']??0)+array_sum(array_map(fn($r)=>(int)($r['__paid']??0),$page));
    }
    public static function advance(array &$state,array $db,array $map,int $limit):void{
        $t=array_keys($map)[$state['index']]??null;
        if($t===null){$state['phase']='finished';return;}
        $m=$map[$t];$dest=$m['dest'];$rev=$state['reverse'];$row=&$state['tables'][$t];$start=microtime(true);
        try{
            if($row['status']==='PENDENT'){
                self::schema($db['gestio'],$t,$m);self::schema($db[$dest],$t,$m);$row['status']='EN_CURS';
            }
            $a=$db[$rev?$dest:'gestio'];$b=$db[$rev?'gestio':$dest];
            $page=self::page($a,$t,$m,$state['cursor'],$limit,$rev);$other=self::matching($b,$t,$m,$page,$rev);
            $counts=MigrationLiveAnalysis::tally($page,$other,$m['pk'],$rev);
            if(!$rev)self::sourceControls($state,$db,$t,$page,$other,$row);
            MigrationLiveAnalysis::add($row,$counts,$rev,microtime(true)-$start);
            if(count($page)===$limit){$last=end($page);$state['cursor']=json_decode(MigrationLiveAnalysis::key($last,$m['pk']),true,16,JSON_THROW_ON_ERROR);return;}
            $state['cursor']=null;if(!$rev){$state['reverse']=true;return;}
            $row['status']='COMPLET';
        }catch(Throwable $e){$code=self::error($e);if(in_array($code,['READ_ONLY_FAILED','READ_QUERY'],true))throw $e;$row['status']=$code;$row['seconds']+=microtime(true)-$start;}
        $state['index']++;$state['reverse']=false;$state['cursor']=null;
        if($state['index']>=count($map))$state['phase']='finished';
    }
}
