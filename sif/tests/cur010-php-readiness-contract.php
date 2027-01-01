<?php
declare(strict_types=1);
// Pure validation of the envelope. No approval file, DB or operational probe.
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\Cur010PhpAdmissionReadiness as R;
function check(bool $v,string $why):void {if (!$v) throw new RuntimeException($why);echo "PASS $why\n";}
$now=1234567;$sha=str_repeat('a',64);$server='unit-test-server';
$p=['version'=>1,'database'=>'web_dev','server_uuid'=>$server,'schema_sha256'=>$sha,'pay_release_sha256'=>$sha,
    'reviewed_at'=>$now-1,'expires_at'=>$now+3600,'reviewer'=>'UNIT TEST ONLY','channels'=>[],
    'external_direct_sql_excluded'=>true,'concurrency'=>['server_uuid'=>$server,'first_session'=>1,'second_session'=>2,
        'contender_blocked'=>true,'contender_after_release'=>true,'actual_writer_cases_sha256'=>$sha]];
foreach (['WEB','PAY','INTRANET','ALUMNE','TUTOR','CRONS','EXTERNAL_SQL'] as $name)
    $p['channels'][$name]=['status'=>$name==='EXTERNAL_SQL'?'DISABLED':'CENTRALIZED','inventory_sha256'=>$sha];
check(R::validate($p,$server,$sha,$sha,$now),'valid envelope shape only, no operational approval');
$facSha=str_repeat('b',64);
check(!R::validate($p,$server,$sha,$sha,$now,true),'CUR010-only proof cannot qualify FAC044');
$q=$p;$q['fac044_projection']=['schema_profile'=>R::FAC044_SCHEMA_PROFILE,'schema_sha256'=>$facSha];
check(R::validate($q,$server,$facSha,$sha,$now,true),'FAC044 profile uses separate exact digest');
$pre=$q;$pre['database']='web_pre';
$env=getenv('SIF_ENV');
putenv('SIF_ENV=preproduction');
check(R::validate($pre,$server,$facSha,$sha,$now,true),'PRE accepts matching individual proof');
check(!R::validate($q,$server,$facSha,$sha,$now,true),'PRE rejects DEV proof');
check(!R::validate($pre,$server,$sha,$sha,$now),'PRE individual proof cannot enable course cancellation');
putenv('SIF_ENV=development');
check(!R::validate($pre,$server,$facSha,$sha,$now,true),'DEV rejects PRE proof');
putenv($env===false?'SIF_ENV':'SIF_ENV='.$env);
check(R::validate($q,$server,$sha,$sha,$now),'strict CUR010 unchanged');
check(!R::validate($q,$server,$sha,$sha,$now,true),'strict digest cannot qualify FAC044');
unset($q['schema_sha256']);
check(R::validate($q,$server,$facSha,$sha,$now,true),'FAC044 does not require strict CUR010 schema digest');
check(!R::validate($q,$server,$sha,$sha,$now),'FAC044-only envelope cannot qualify CUR010');
$q['fac044_projection']['schema_profile']='OLD';
check(!R::validate($q,$server,$facSha,$sha,$now,true),'incorrect schema profile denied');
foreach (['server','schema','release','expiry','future','channel','unknown','raw_sql','probe','session','inventory','case_hash'] as $bad) {
    $q=$p;$s=$server;$schema=$release=$sha;
    switch($bad){
        case 'server':$s='different';break;
        case 'schema':$schema=str_repeat('b',64);break;
        case 'release':$release=str_repeat('b',64);break;
        case 'expiry':$q['expires_at']=$now;break;
        case 'future':$q['reviewed_at']=$now+1;break;
        case 'channel':unset($q['channels']['TUTOR']);break;
        case 'unknown':$q['channels']['CRONS']['status']='UNKNOWN';break;
        case 'raw_sql':$q['channels']['EXTERNAL_SQL']['status']='CENTRALIZED';break;
        case 'probe':$q['concurrency']['contender_after_release']=false;break;
        case 'session':$q['concurrency']['second_session']=1;break;
        case 'inventory':$q['channels']['WEB']['inventory_sha256']='';break;
        case 'case_hash':unset($q['concurrency']['actual_writer_cases_sha256']);break;
    }
    check(!R::validate($q,$s,$schema,$release,$now),'reject '.$bad);
}
check(!R::validate(['qualified'=>true],$server,$sha,$sha,$now),'boolean cannot qualify');
$runtimeSource=file_get_contents(__DIR__.'/../src/Service/Cur010PhpAdmissionReadiness.php');
$runtimeMethod=substr($runtimeSource,strpos($runtimeSource,'public static function runtimeReady('),
    strpos($runtimeSource,'public static function qualified(')-strpos($runtimeSource,'public static function runtimeReady('));
check(str_contains($runtimeMethod,'self::schema($web,true)')&&!str_contains($runtimeMethod,'privateFile(')
    &&!str_contains($runtimeMethod,'diagnostic(')&&!str_contains($runtimeMethod,'qualified('),'transitional admission never reads proof; actual schema required');
echo "CUR010 PHP readiness contract PASS\n";
