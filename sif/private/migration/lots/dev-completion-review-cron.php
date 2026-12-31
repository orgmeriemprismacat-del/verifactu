<?php
declare(strict_types=1);
// Only aggregate the already-sealed DEV census. No database or credentials,
// no review.json, no executable plans. This is a private CLI-only reader.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
ini_set('display_errors','0');umask(0077);
require_once __DIR__.'/preparation.php';
final class MigrationDevReviewSummary
{
    const FORMAT='DEV_COMPLETION_REVIEW_SUMMARY_V1';
    const STATUSES=['MATCH','ABSENT','DIFFERENT','DEV_ONLY_EXCLUDED'];
    static function check(bool $ok,string $code='SUMMARY_INVALID'):void{MigrationLiveAnalysis::check($ok,$code);}
    static function count(array &$a,string $k):void{$a[$k]=($a[$k]??0)+1;}
    static function code(mixed $v):string{
        self::check(is_string($v)&&preg_match('/^[A-Z][A-Z0-9_]{0,100}$/D',$v)===1,'SUMMARY_CODE');return $v;
    }
    static function verify(array $r,array $s,array $m):void{
        self::check(($r['format']??null)==='DEV_COMPLETION_V1'&&($r['status']??null)==='FINISHED'&&($r['go']??null)==='NO_GO'
            &&($s['format']??null)==='DEV_COMPLETION_V1'&&($s['phase']??null)==='finished'
            &&($m['format']??null)==='DEV_COMPLETION_V1'&&($m['approved']??null)===false
            &&($r['run']??null)===($s['run']??null)&&$m['run']===$r['run'],'SUMMARY_UNSEALED');
        $digest=hash('sha256',json_encode([$s['binding'],$s['started'],$s['pages']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        self::check($digest===$r['manifest']&&$digest===$m['manifest']&&$s['pages']===$m['pages']
            &&count($m['pages'])===$r['pages']&&$r['tables']===$s['tables'],'SUMMARY_MANIFEST');
    }
    static function init(array $r):array{
        return ['format'=>self::FORMAT,'run'=>$r['run'],'manifest'=>$r['manifest'],'status'=>'IN_PROGRESS',
            'pages_processed'=>0,'pages_total'=>$r['pages'],'tables'=>[],'projection_lanes'=>[],'projection_terms_by_lane'=>[],
            'projection_snapshot_by_lane'=>[],'fiscal_counts'=>[],'fiscal_by_row_status'=>[],'approved_jobs'=>0,'go'=>'NO_GO'];
    }
    static function page(array &$out,array $page,array $ref,array $map):void{
        $t=$ref['table'];$dir=$page['direction']??null;
        self::check(isset($map[$t])&&($page['table']??null)===$t&&($page['target']??null)===$map[$t]['dest']
            &&($page['format']??null)==='DEV_COMPLETION_V1'&&($page['approved']??null)===false
            &&in_array($dir,['source','dev'],true)&&is_array($page['entries']??null)
            &&array_is_list($page['entries'])&&count($page['entries'])===$ref['n'],'SUMMARY_PAGE');
        $a=&$out['tables'][$t];
        $a??=['observed'=>[],'changed_columns'=>[],'changed_column_sets'=>[]];
        foreach($page['entries'] as $entry){
            $status=$entry['status']??null;
            self::check(in_array($status,self::STATUSES,true)&&($dir==='dev')===($status==='DEV_ONLY_EXCLUDED'),'SUMMARY_STATUS');
            self::count($a['observed'],$status);
            if($status==='DIFFERENT'){
                $fields=$entry['fields']??null;
                self::check(is_array($fields)&&array_is_list($fields)&&$fields!==[]
                    &&!array_diff($fields,$map[$t]['cols'])&&count(array_unique($fields))===count($fields),'SUMMARY_FIELDS');
                sort($fields,SORT_STRING);
                foreach($fields as $f)self::count($a['changed_columns'],$f);
                self::count($a['changed_column_sets'],json_encode($fields,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
            }
            if($dir==='dev')continue;
            if($t==='inscripcions'){
                $p=$entry['projection']??[];$lane=self::code($p['lane']??null);
                self::count($out['projection_lanes'],$lane);
                $out['projection_terms_by_lane'][$lane]??=[];$out['projection_snapshot_by_lane'][$lane]??=[];
                self::count($out['projection_terms_by_lane'][$lane],self::code($p['terms']??null));
                self::count($out['projection_snapshot_by_lane'][$lane],self::code($p['state']??null));
            }
            if($t==='factures'){
                $f=$entry['fiscal']??[];$selection=self::code($f['prod_selection']??null);
                foreach(['fields','bridge','prod_selection'] as $k)self::count($out['fiscal_counts'],self::code($f[$k]??null));
                self::check(is_bool($f['generation_observed']??null)&&is_bool($f['closure_observed']??null),'SUMMARY_FISCAL');
                $group=$selection.'|'.($f['generation_observed']?'DATED':'NO_VALID_DATE').'|'.($f['closure_observed']?'CLOSURE_OBSERVED':'CLOSURE_PENDING');
                $out['fiscal_by_row_status'][$status]??=[];self::count($out['fiscal_by_row_status'][$status],$group);
            }
        }
        $out['pages_processed']++;
    }
    static function finish(array &$out,array $r,array $map):void{
        self::check($out['pages_processed']===$r['pages'],'SUMMARY_COUNT');
        foreach($r['tables'] as $t=>$v){
            self::check(isset($map[$t])&&($v['finished']??null)===true&&($v['count_consistent']??null)===true,'SUMMARY_TABLE');
            $a=&$out['tables'][$t];$a??=['observed'=>[],'changed_columns'=>[],'changed_column_sets'=>[]];
            foreach(['ABSENT'=>'absent','DIFFERENT'=>'different','DEV_ONLY_EXCLUDED'=>'dev_only','MATCH'=>'match'] as $status=>$k){
                $expected=$status==='MATCH'&&!in_array($t,['inscripcions','factures'],true)?0:$v[$k];
                self::check(($a['observed'][$status]??0)===$expected,'SUMMARY_COUNT');
            }
            $a['target']=$map[$t]['dest'];$a['source_rows']=$v['source'];$a['matching_rows']=$v['match'];
            arsort($a['changed_columns']);arsort($a['changed_column_sets']);
            unset($a);
        }
        self::check($out['projection_lanes']==$r['projections']&&$out['fiscal_counts']==$r['fiscal'],'SUMMARY_COUNT');
        $out['status']='FINISHED';$out['count_consistent']=true;
    }
}
// A direct CLI invocation runs the cron; requiring the class for a CLI unit test is inert.
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;
$base=dirname(__DIR__,2).'/migration-data/dev-completion';$lock=null;$active=false;$out=null;$path=$base.'/review-summary.json';
try{
    MigrationPreparation::privateDir($base);
    MigrationDevReviewSummary::check(!is_link($base.'/lock'),'PATH');
    $lock=fopen($base.'/lock','c');MigrationDevReviewSummary::check(is_resource($lock),'PATH');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "DEV_REVIEW_BUSY\n";exit;}
    $active=true;
    $report=MigrationPreparation::read($base.'/report.json',4194304);
    MigrationDevReviewSummary::check(MigrationLiveAnalysis::validRun($report['run']??null),'SUMMARY_RUN');
    $dir=$base.'/'.$report['run'];MigrationPreparation::privateDir($dir);
    $state=MigrationPreparation::read($dir.'/state.json');
    $manifest=MigrationPreparation::read($dir.'/manifest.json');
    MigrationDevReviewSummary::verify($report,$state,$manifest);
    $map=MigrationLiveAnalysis::map();
    $out=MigrationDevReviewSummary::init($report);
    if(is_file($path)){
        $previous=MigrationPreparation::read($path);
        if(($previous['format']??null)===$out['format']&&($previous['manifest']??null)===$out['manifest']
            &&($previous['run']??null)===$out['run']&&in_array($previous['status']??null,['IN_PROGRESS','FINISHED'],true))$out=$previous;
    }
    if($out['status']==='FINISHED'){echo "DEV_REVIEW_FINISHED\n";exit;}
    $started=microtime(true);
    while($out['pages_processed']<$out['pages_total']){
        $i=$out['pages_processed'];$ref=$manifest['pages'][$i];
        MigrationDevReviewSummary::check($ref['file']===sprintf('page-%07d.json',$i)&&preg_match('/^[a-f0-9]{64}$/D',$ref['sha256'])===1,'SUMMARY_PATH');
        $page=MigrationPreparation::read($dir.'/'.$ref['file'],16777216,$ref['sha256']);
        MigrationDevReviewSummary::page($out,$page,$ref,$map);
        // Persist inter-tick checkpoint; restart from last complete window on interruption.
        if($out['pages_processed']%25===0||microtime(true)-$started>=8) {
            $out['updated']=gmdate('c');MigrationLiveAnalysis::atomic($path,$out);
        }
        if(microtime(true)-$started>=8)break;
    }
    if($out['pages_processed']===$out['pages_total'])MigrationDevReviewSummary::finish($out,$report,$map);
    $out['updated']=gmdate('c');MigrationLiveAnalysis::atomic($path,$out);
    echo 'DEV_REVIEW_'.$out['status']."\n";
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'SUMMARY_ERROR';
    if($active)try{MigrationLiveAnalysis::atomic($path,['format'=>MigrationDevReviewSummary::FORMAT,'status'=>'ERROR','code'=>$code,'updated'=>gmdate('c'),'approved_jobs'=>0,'go'=>'NO_GO']);}catch(Throwable){}
    error_log('MIGRATION_DEV_REVIEW '.$code);echo 'DEV_REVIEW_ERROR '.$code."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
