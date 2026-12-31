<?php
declare(strict_types=1);
// Independent PAY DEV reader. This file is outside lotVersion's runtime globs.
// Never connects to WEB or SIF, never authorizes or applies a migration.
if(PHP_SAPI!=='cli')exit(1);
if(!defined('PRISMA_MIGRATION_ANALYSIS'))define('PRISMA_MIGRATION_ANALYSIS',true);
require_once __DIR__.'/../lots/initial-source.php';

final class MigrationWebManifestRefresh
{
    const VERSION='20261231-refresh-01';
    public static function check(bool $ok,string $code):void{MigrationInitialSource::check($ok,$code);}
    public static function initialize(string $binding):array{
        return ['binding'=>$binding,'phase'=>'capture','index'=>0,'after'=>[],'table_rows'=>0,'verify_page'=>0,'tables'=>[],'captured_pages'=>0,'verified_pages'=>0];
    }
    public static function meta(array $map,string $server,array $tables):array{
        $m=['format'=>MigrationInitialSource::FORMAT,'source'=>'gestio','server'=>$server,'page_size'=>MigrationInitialSource::PAGE,
            'map'=>MigrationInitialSource::hash($map),'finished'=>true,'tables'=>$tables];
        MigrationInitialSource::groups($m,$map,$server);return $m;
    }
    // Exactly one bounded page per call; never reuses a digest from a stale photo.
    public static function advance(array &$s,array $map,callable $schema,callable $count,callable $read):void{
        $order=MigrationInitialSource::tables($map);$t=$order[$s['index']]??null;
        self::check($t!==null&&in_array($s['phase'],['capture','verify'],true),'REFRESH_STATE');
        $spec=$map[$t];$limit=MigrationInitialSource::PAGE;
        if($s['phase']==='capture'){
            if(!isset($s['tables'][$t])){$schema($t,$spec);$s['tables'][$t]=['count'=>$count($t),'pages'=>[]];}
            $page=$read($t,$spec,$s['after']);$n=count($page);$m=&$s['tables'][$t];
            self::check($n<=$limit&&$s['table_rows']+$n<=$m['count'],'REFRESH_SOURCE_DRIFT');
            if($n){$end=MigrationInitialSource::key(end($page),$spec['pk']);
                self::check($end!==$s['after'],'REFRESH_SOURCE_DRIFT');
                $m['pages'][]=['after'=>$s['after'],'end'=>$end,'n'=>$n,'digest'=>MigrationInitialSource::page($page,$spec)];
                $s['after']=$end;$s['table_rows']+=$n;$s['captured_pages']++;
            }
            if($n<$limit||$s['table_rows']===$m['count']){
                self::check($s['table_rows']===$m['count']&&$count($t)===$m['count'],'REFRESH_SOURCE_DRIFT');
                $s['index']++;$s['after']=[];$s['table_rows']=0;
                if($s['index']===count($order)){$s['phase']='verify';$s['index']=0;}
            }
            unset($m);return;
        }
        $m=$s['tables'][$t];$i=$s['verify_page'];$expected=$m['pages'][$i]??null;
        if($i===0){$schema($t,$spec);self::check($count($t)===$m['count'],'REFRESH_SOURCE_DRIFT');}
        $page=$read($t,$spec,$expected['after']??[]);
        if($expected===null)self::check($i===0&&$m['count']===0&&$page===[],'REFRESH_SOURCE_DRIFT');
        else{
            self::check(count($page)===$expected['n']&&$page!==[]&&MigrationInitialSource::key(end($page),$spec['pk'])===$expected['end']
                &&hash_equals($expected['digest'],MigrationInitialSource::page($page,$spec)),'REFRESH_SOURCE_DRIFT');
            $s['verify_page']++;$s['verified_pages']++;
        }
        if($s['verify_page']===count($m['pages'])){
            self::check($count($t)===$m['count'],'REFRESH_SOURCE_DRIFT');$s['index']++;$s['verify_page']=0;
            if($s['index']===count($order))$s['phase']='finished';
        }
    }
    public static function differences(array $old,array $fresh,int $confirmed):array{
        $before=$old['tables']['inscripcions'];$after=$fresh['tables']['inscripcions'];
        self::check($confirmed>=0&&$confirmed<=$before['count']&&$confirmed%MigrationInitialSource::PAGE===0,'REFRESH_CONFIRMED_COUNT');
        $changed=0;$prefix=0;$pages=max(count($before['pages']),count($after['pages']));
        for($i=0;$i<$pages;$i++)if(($before['pages'][$i]??null)!==($after['pages'][$i]??null)){
            $changed++;if($i<intdiv($confirmed,MigrationInitialSource::PAGE))$prefix++;
        }
        return ['old_enrollments'=>$before['count'],'new_enrollments'=>$after['count'],'previously_reported_committed'=>$confirmed,
            'pending_if_exact'=>max(0,$after['count']-$confirmed),'changed_enrollment_pages'=>$changed,'changed_committed_prefix_pages'=>$prefix,
            'continuation'=>$prefix||$after['count']<$confirmed?'REVIEW_REQUIRED':'PROD_RECONCILIATION_REQUIRED'];
    }
}

// Importable only from CLI tests; normal invocation has no arguments.
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;
if($argc!==1)exit(1);
ini_set('display_errors','0');umask(0077);
$lots=__DIR__.'/../lots';require_once $lots.'/production-check.php';
$root=dirname(__DIR__,2).'/migration-data';$lock=null;$active=false;$dir=null;$s=null;
try{
    $pay=dirname(__DIR__,3);require_once $pay.'/config/load-runtime-secrets.php';
    MigrationWebManifestRefresh::check(getenv('SIF_ENV')==='development','REFRESH_DEV_ONLY');
    $cfg=__DIR__.'/web-manifest-refresh.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$r=require $cfg;
    MigrationWebManifestRefresh::check(is_array($r)&&MigrationLiveAnalysis::validRun($r['run']??null)&&MigrationLiveAnalysis::validRun($r['baseline_run']??null)
        &&MigrationInitialSource::hex($r['baseline_manifest']??null)&&is_int($r['confirmed_enrollments']??null),'REFRESH_CONFIG');
    $acfg=$lots.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($acfg);$c=require $acfg;MigrationLiveAnalysis::validate($c);
    $mode=MigrationLiveAnalysis::sourceMode($c);MigrationWebManifestRefresh::check(in_array($mode,['direct','direct-existing-account'],true),'REFRESH_SOURCE_MODE');
    MigrationWebManifestRefresh::check(is_dir($root)&&realpath($root)===$root&&(fileperms($root)&0077)===0,'PATH');
    $original=$root.'/initial-source/'.$r['baseline_run'];MigrationWebManifestRefresh::check(realpath($original)===$original,'REFRESH_BASELINE_PATH');
    $old=MigrationPreparation::read($original.'/web-'.$r['baseline_manifest'].'.json',33554432,$r['baseline_manifest']);
    $base=$root.'/web-manifest-refresh';MigrationPreparation::privateDir($base);$dir=$base.'/'.$r['run'];MigrationPreparation::privateDir($dir);
    MigrationWebManifestRefresh::check(!is_link($dir.'/lock')&&!is_link($dir.'/state.json')&&!is_link($dir.'/report.json'),'PATH');
    $lock=fopen($dir.'/lock','c');MigrationWebManifestRefresh::check(is_resource($lock),'PATH');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "WEB_REFRESH_BUSY\n";exit;}$active=true;
    $map=array_map(fn($m)=>['pk'=>$m['pk'],'cols'=>$m['cols']],MigrationProductionCheck::map(MigrationLiveAnalysis::map()));
    $source=MigrationAnalysisDb::connect($c['source'],'gestio',(string)($c['source_ca']??''));$pin=MigrationAnalysisDb::prepareSource($source,$mode);
    $query=static fn(string $sql,array $args=[])=>MigrationAnalysisDb::query($source,$sql,$args);
    $identity=$query('SELECT @@server_uuid AS server,DATABASE() AS db')[0];$server=$identity['server'];
    MigrationWebManifestRefresh::check($identity['db']==='gestio'&&$server===($old['server']??null),'REFRESH_SOURCE_IDENTITY');
    MigrationInitialSource::groups($old,$map,$server);
    $confirmed=$r['confirmed_enrollments'];MigrationWebManifestRefresh::differences($old,$old,$confirmed);
    $clock=$query('SELECT @@session.time_zone AS zone, TIMESTAMPDIFF(SECOND,UTC_TIMESTAMP(),NOW()) AS utc_offset')[0];
    $binding=MigrationInitialSource::hash([MigrationWebManifestRefresh::VERSION,$r,$pin,$server,MigrationInitialSource::hash($map),$clock]);
    $statePath=$dir.'/state.json';$s=is_file($statePath)?MigrationPreparation::read($statePath,33554432):MigrationWebManifestRefresh::initialize($binding);
    MigrationWebManifestRefresh::check($s['binding']===$binding,'REFRESH_BINDING_CHANGED');
    MigrationWebManifestRefresh::check($s['phase']!=='failed','REFRESH_NEW_RUN_REQUIRED');
    $schema=static function(string $t,array $spec)use($source,$query):void{
        MigrationAnalysisDb::schema($source,$t,$spec);
        $cols=array_column($query('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]),'COLUMN_NAME');
        MigrationWebManifestRefresh::check(!array_diff($cols,$spec['cols'])&&!array_diff($spec['cols'],$cols),'REFRESH_SCHEMA_DRIFT');
    };
    $count=static fn(string $t)=>(int)$query('SELECT COUNT(*) n FROM '.MigrationLiveAnalysis::id($t))[0]['n'];
    $read=static function(string $t,array $spec,array $after)use($query):array{
        [$where,$args]=MigrationLiveAnalysis::after($spec['pk'],$after?:null);
        return $query('SELECT '.implode(',',array_map([MigrationLiveAnalysis::class,'id'],$spec['cols'])).' FROM '.MigrationLiveAnalysis::id($t).$where
            .' ORDER BY '.implode(',',array_map([MigrationLiveAnalysis::class,'id'],$spec['pk'])).' LIMIT '.MigrationInitialSource::PAGE,$args);
    };
    $start=microtime(true);while($s['phase']!=='finished'&&microtime(true)-$start<$c['budget_seconds']){
        MigrationWebManifestRefresh::advance($s,$map,$schema,$count,$read);MigrationLiveAnalysis::atomic($statePath,$s);
    }
    $report=['status'=>$s['phase']==='finished'?'FINISHED':'IN_PROGRESS','phase'=>$s['phase'],'run'=>$r['run'],'baseline'=>$r['baseline_manifest'],
        'captured_pages'=>$s['captured_pages'],'verified_pages'=>$s['verified_pages'],'table_index'=>$s['index'],'go'=>'NO_GO','updated_at'=>gmdate('c')];
    if($s['phase']==='finished'){
        $manifest=MigrationWebManifestRefresh::meta($map,$server,$s['tables']);$hash=hash('sha256',json_encode($manifest,JSON_THROW_ON_ERROR));
        $path=$dir.'/web-'.$hash.'.json';
        if(is_file($path))MigrationPreparation::read($path,33554432,$hash);else MigrationLiveAnalysis::atomic($path,$manifest);
        $report+=['web_manifest'=>$hash,'file'=>'web-'.$hash.'.json','size'=>filesize($path)]+MigrationWebManifestRefresh::differences($old,$manifest,$confirmed);
    }
    MigrationLiveAnalysis::atomic($dir.'/report.json',$report);echo $s['phase']==='finished'?"WEB_REFRESH_FINISHED\n":"WEB_REFRESH_IN_PROGRESS\n";
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():(class_exists('MigrationAnalysisDb',false)?MigrationAnalysisDb::error($e):'REFRESH_ERROR');
    if($active&&$dir!==null)try{
        if($s!==null&&in_array($code,['REFRESH_SOURCE_DRIFT','REFRESH_SCHEMA_DRIFT'],true)){$s['phase']='failed';MigrationLiveAnalysis::atomic($dir.'/state.json',$s);}
        MigrationLiveAnalysis::atomic($dir.'/report.json',['status'=>'ERROR','code'=>$code,'go'=>'NO_GO','updated_at'=>gmdate('c')]);
    }catch(Throwable){}
    error_log('MIGRATION_WEB_REFRESH '.$code);echo "WEB_REFRESH_ERROR ".$code."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
