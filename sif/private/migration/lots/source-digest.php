<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
require_once __DIR__.'/analysis-db.php';
/** Compact private transfer protocol. No SQL statements or credentials in the artefact. */
final class MigrationSourceDigest
{
    const MAX_LINE=8192;
    public static function directory(string $kind,string $run,bool $create=false):string{
        MigrationLiveAnalysis::check(in_array($kind,['source-export','source-import','source-state'],true)&&MigrationLiveAnalysis::validRun($run),'PATH');
        $private=dirname(__DIR__,2);$path=$private.'/migration-data';
        foreach([$path,$path.'/'.$kind,$path.'/'.$kind.'/'.$run] as $dir){
            MigrationLiveAnalysis::check(!is_link($dir),'PATH');
            if(!is_dir($dir)&&$create)MigrationLiveAnalysis::check(mkdir($dir,0700),'PATH');
            MigrationLiveAnalysis::check(is_dir($dir)&&realpath($dir)===$dir,'SOURCE_INCOMPLETE');
        }
        return $path.'/'.$kind.'/'.$run;
    }
    public static function file(string $dir,string $table):string{
        MigrationLiveAnalysis::check(preg_match('/^[a-zA-Z0-9_]+$/D',$table)===1,'SOURCE_MANIFEST');
        $p=$dir.'/'.$table.'.jsonl';MigrationLiveAnalysis::check(!is_link($p),'PATH');return $p;
    }
    public static function normalize(string $t,array $m,array $r):array{
        $out=[];foreach($m['pk'] as $k){
            MigrationLiveAnalysis::check(isset($r[$k])&&(is_string($r[$k])||is_int($r[$k]))&&strlen((string)$r[$k])<=255,'SOURCE_ROW');$out[$k]=(string)$r[$k];
        }
        MigrationLiveAnalysis::check(is_string($r['__digest']??null)&&preg_match('/^[a-f0-9]{64}$/D',$r['__digest'])===1,'SOURCE_ROW');$out['__digest']=$r['__digest'];
        foreach($t==='factures'?['__recent','__paid']:($t==='inscripcions'?['__recent']:[]) as $k){MigrationLiveAnalysis::check(in_array($r[$k]??null,[0,1,'0','1'],true),'SOURCE_ROW');$out[$k]=(int)$r[$k];}
        if($t==='inscripcions')foreach(['__idpag','__family'] as $k){$val=$r[$k]??null;MigrationLiveAnalysis::check($val===null||(is_int($val)||is_string($val))&&preg_match('/^-?[0-9]{1,20}$/D',(string)$val)===1,'SOURCE_ROW');$out[$k]=$val===null?null:(string)$val;}
        MigrationLiveAnalysis::check(!array_diff(array_keys($r),array_keys($out)),'SOURCE_ROW');return $out;
    }
    public static function initial(string $run,array $map,array $inventory,string $pin):array{
        $tables=[];foreach($map as $t=>$m)$tables[$t]=['status'=>'PENDENT','rows'=>0,'bytes'=>0,'sha256'=>null];
        return ['format'=>MigrationLiveAnalysis::SOURCE_FORMAT,'run'=>$run,'map_hash'=>hash('sha256',json_encode($map,JSON_THROW_ON_ERROR)),
            'started'=>gmdate('c'),'finished'=>null,'pin'=>$pin,'inventory'=>$inventory,'tables'=>$tables,'index'=>0,'cursor'=>null];
    }
    public static function append(string $path,int $offset,array $page):int{
        // If interrupted after append but before committing the checkpoint, truncate only
        // the uncommitted tail of our private digest file; never modify a database.
        $f=fopen($path,'c+b');MigrationLiveAnalysis::check(is_resource($f),'STATE_WRITE');
        try{
            MigrationLiveAnalysis::check(chmod($path,0600),'STATE_WRITE');$stat=fstat($f);
            MigrationLiveAnalysis::check(is_array($stat)&&$stat['size']>=$offset&&ftruncate($f,$offset)&&fseek($f,$offset)===0,'STATE_WRITE');
            foreach($page as $r){$line=json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)."\n";
                MigrationLiveAnalysis::check(strlen($line)<self::MAX_LINE&&fwrite($f,$line)===strlen($line),'STATE_WRITE');}
            MigrationLiveAnalysis::check(fflush($f),'STATE_WRITE');$n=ftell($f);MigrationLiveAnalysis::check(is_int($n),'STATE_WRITE');return $n;
        }finally{fclose($f);}
    }
    public static function captureStep(array &$state,PDO $db,array $map,string $dir,int $limit):void{
        $t=array_keys($map)[$state['index']]??null;if($t===null){$state['finished']=gmdate('c');return;}
        $m=$map[$t];$row=&$state['tables'][$t];
        try{
            if($row['status']==='PENDENT'){MigrationAnalysisDb::schema($db,$t,$m);$row['status']='EN_CURS';}
            $page=MigrationAnalysisDb::page($db,$t,$m,$state['cursor'],$limit,false);
            $page=array_map(fn($r)=>self::normalize($t,$m,$r),$page);
            $path=self::file($dir,$t);$row['bytes']=self::append($path,$row['bytes'],$page);$row['rows']+=count($page);
            if(count($page)===$limit){$state['cursor']=json_decode(MigrationLiveAnalysis::key(end($page),$m['pk']),true,16,JSON_THROW_ON_ERROR);return;}
            $hash=hash_file('sha256',$path);MigrationLiveAnalysis::check(is_string($hash),'SOURCE_HASH');$row['sha256']=$hash;$row['status']='COMPLET';
        }catch(Throwable $e){$row['status']=MigrationAnalysisDb::error($e);}
        $state['index']++;$state['cursor']=null;if($state['index']>=count($map))$state['finished']=gmdate('c');
    }
    public static function manifest(array $state):array{
        MigrationLiveAnalysis::check(is_string($state['finished']??null),'SOURCE_INCOMPLETE');
        return array_intersect_key($state,array_flip(['format','run','map_hash','started','finished','inventory','tables']));
    }
    public static function load(string $dir,string $run,array $map):array{
        $p=$dir.'/manifest.json';MigrationLiveAnalysis::check(is_file($p)&&!is_link($p)&&filesize($p)<1024*1024,'SOURCE_INCOMPLETE');
        $raw=file_get_contents($p);MigrationLiveAnalysis::check(is_string($raw),'SOURCE_MANIFEST');
        $m=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
        MigrationLiveAnalysis::check(is_array($m)&&($m['format']??null)===MigrationLiveAnalysis::SOURCE_FORMAT&&($m['run']??null)===$run&&($m['map_hash']??null)===hash('sha256',json_encode($map,JSON_THROW_ON_ERROR))&&is_string($m['started']??null)&&is_string($m['finished']??null)&&is_array($m['tables']??null)&&array_keys($m['tables'])===array_keys($map)&&is_array($m['inventory']??null),'SOURCE_MANIFEST');
        foreach($m['tables'] as $t=>$r){
            MigrationLiveAnalysis::check(is_array($r)&&is_string($r['status']??null)&&is_int($r['rows']??null)&&$r['rows']>=0&&is_int($r['bytes']??null)&&$r['bytes']>=0,'SOURCE_MANIFEST');
            if($r['status']==='COMPLET'){
                $path=self::file($dir,$t);MigrationLiveAnalysis::check(is_file($path)&&filesize($path)===$r['bytes']&&is_string($r['sha256']??null)&&preg_match('/^[a-f0-9]{64}$/D',$r['sha256'])===1,'SOURCE_INCOMPLETE');
            }
        }
        $m['manifest_hash']=hash('sha256',$raw);return $m;
    }
    public static function verifyFile(string $dir,string $t,array $meta):void{
        $path=self::file($dir,$t);clearstatcache(true,$path);MigrationLiveAnalysis::check(is_file($path)&&filesize($path)===$meta['bytes']&&hash_equals($meta['sha256'],(string)hash_file('sha256',$path)),'SOURCE_HASH');
    }
    public static function readPage(string $dir,string $t,array $m,array $meta,int $offset,int $limit):array{
        $path=self::file($dir,$t);clearstatcache(true,$path);
        MigrationLiveAnalysis::check($offset>=0&&$offset<=$meta['bytes']&&is_file($path)&&filesize($path)===$meta['bytes'],'SOURCE_HASH');
        $fh=fopen($path,'rb');MigrationLiveAnalysis::check(is_resource($fh),'SOURCE_INCOMPLETE');$rows=[];
        try{
            MigrationLiveAnalysis::check(fseek($fh,$offset)===0,'SOURCE_HASH');
            while(count($rows)<$limit&&($line=fgets($fh,self::MAX_LINE))!==false){
                MigrationLiveAnalysis::check(str_ends_with($line,"\n")&&strlen($line)<self::MAX_LINE,'SOURCE_ROW');
                $r=json_decode($line,true,32,JSON_THROW_ON_ERROR);MigrationLiveAnalysis::check(is_array($r),'SOURCE_ROW');$rows[]=self::normalize($t,$m,$r);
            }
            $next=ftell($fh);MigrationLiveAnalysis::check(is_int($next)&&$next<=$meta['bytes'],'SOURCE_HASH');return [$rows,$next];
        }finally{fclose($fh);}
    }
    public static function advance(array &$state,array $db,array $map,string $dir,array $manifest,int $limit):void{
        $t=array_keys($map)[$state['index']]??null;if($t===null){$state['phase']='finished';return;}
        $row=&$state['tables'][$t];$m=$map[$t];$dest=$m['dest'];$rev=$state['reverse'];$meta=$manifest['tables'][$t];$start=microtime(true);
        try{
            if($row['status']==='PENDENT'){
                MigrationLiveAnalysis::check($meta['status']==='COMPLET','SOURCE_INCOMPLETE');self::verifyFile($dir,$t,$meta);
                MigrationAnalysisDb::schema($db[$dest],$t,$m);$row['status']='EN_CURS';
            }
            if(!$rev){
                [$page,$offset]=self::readPage($dir,$t,$m,$meta,$state['source_offset']??0,$limit);
                $other=MigrationAnalysisDb::matching($db[$dest],$t,$m,$page,false);
                $counts=MigrationLiveAnalysis::tally($page,$other,$m['pk'],false);
                MigrationAnalysisDb::sourceControls($state,$db,$t,$page,$other,$row);
                MigrationLiveAnalysis::add($row,$counts,false,microtime(true)-$start);$state['source_offset']=$offset;
                if($offset<$meta['bytes'])return;
                self::verifyFile($dir,$t,$meta);MigrationLiveAnalysis::check($row['source']===$meta['rows'],'SOURCE_COUNT');
                $state['cursor']=null;$state['reverse']=true;return;
            }
            // Count target rows by PK without accessing gestio or storing a second index.
            // |DEV only| = |DEV| - |source ∩ DEV|; observational, not a row-level proof.
            $page=MigrationAnalysisDb::page($db[$dest],$t,$m,$state['cursor'],$limit,true);
            MigrationLiveAnalysis::add($row,['seen'=>count($page),'same'=>0,'missing'=>0,'different'=>0,'dev_only'=>0],true,microtime(true)-$start);
            if(count($page)===$limit){$state['cursor']=json_decode(MigrationLiveAnalysis::key(end($page),$m['pk']),true,16,JSON_THROW_ON_ERROR);return;}
            $matched=$row['same']+$row['different'];MigrationLiveAnalysis::check($row['destination']>=$matched,'SOURCE_DRIFT');
            $row['dev_only']=$row['destination']-$matched;$row['status']='COMPLET';
        }catch(Throwable $e){$row['status']=MigrationAnalysisDb::error($e);$row['seconds']+=microtime(true)-$start;}
        $state['index']++;$state['reverse']=false;$state['cursor']=null;$state['source_offset']=0;
        if($state['index']>=count($map))$state['phase']='finished';
    }
}
