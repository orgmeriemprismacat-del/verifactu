<?php
declare(strict_types=1);
require_once __DIR__.'/../uc130/WebCommercialReadFence.php';
use Prisma\Intranet\Uc130\WebCommercialReadFence;
if (getenv('UC130_WEB_FENCE_TEST')!=='1'||getenv('UC130_MYSQL_HOST')!=='uc130-test-mysql') {
    fwrite(STDERR,"Explicit synthetic uc130-test-mysql fixture required\n");exit(2);
}
function webFenceDb(bool $database=true):PDO {
    return new PDO('mysql:host=uc130-test-mysql;'.($database?'dbname=uc130_web_fence_test;':'').'charset=utf8mb4',
        'root',getenv('UC130_MYSQL_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
}
if (($argv[1]??'')==='worker') {
    $db=webFenceDb();$db->exec('SET SESSION innodb_lock_wait_timeout=1');$results=[];
    foreach (["UPDATE preu SET IMPORT=101 WHERE ID=1", "INSERT INTO descomptes_grup SELECT 2,ID_PREU,NUM_ALUMN_MIN,NUM_ALUMN_MAX,MES,CURS,PREU,ORDRE,DATAI,DATAF FROM descomptes_grup WHERE ID=1"] as $sql) {
        try {$db->exec($sql);$results[]='WROTE';}
        catch(PDOException $e){$results[]=(int)($e->errorInfo[1]??0);}
    }
    echo json_encode($results);exit;
}
$root=webFenceDb(false);$root->exec('DROP DATABASE IF EXISTS uc130_web_fence_test');
$root->exec('CREATE DATABASE uc130_web_fence_test CHARACTER SET utf8mb4');$db=webFenceDb();
$sql=file_get_contents(dirname(__DIR__,2).'/web/database/schema-candidates/web_dev_separated_candidate_2026-10-11.sql');
foreach (['inscripcions','curs','aula','preu','descomptes_grup'] as $table) {
    if (!preg_match('/CREATE TABLE(?: IF NOT EXISTS)? `?'.$table.'`?\s*\([\s\S]*?\) ENGINE=[^;]+;/',$sql,$match))throw new RuntimeException('missing source DDL');
    $db->exec($match[0]);
}
$seed=static function(string $table,array $row)use($db):void {
    foreach($db->query('SHOW COLUMNS FROM `'.$table.'`')->fetchAll(PDO::FETCH_ASSOC) as $c){
        if(array_key_exists($c['Field'],$row)||$c['Null']==='YES'||$c['Default']!==null||str_contains($c['Extra'],'auto_increment'))continue;
        $row[$c['Field']]=preg_match('/int|decimal|float|double/',$c['Type'])?0:(preg_match('/timestamp|datetime/',$c['Type'])?'2026-01-01 00:00:00':(preg_match('/date/',$c['Type'])?'2026-01-01':'x'));
    }
    $q=$db->prepare('INSERT INTO `'.$table.'` (`'.implode('`,`',array_keys($row)).'`) VALUES ('.implode(',',array_fill(0,count($row),'?')).')');$q->execute(array_values($row));
};
$seed('inscripcions',['ID'=>1,'ANY'=>2026,'MES'=>'10','CURS'=>'A','Grup'=>'A']);
$seed('aula',['ID_AULA'=>1,'AULA'=>'A']);
$seed('preu',['ID'=>1,'IMPORT'=>100]);
$seed('curs',['ID_CURS'=>'202610A','ANY'=>2026,'MES'=>'10','CURS'=>'A','ID_AULA'=>1,'ID_PREU'=>1]);
$seed('descomptes_grup',['ID'=>1,'ID_PREU'=>1,'NUM_ALUMN_MIN'=>2,'NUM_ALUMN_MAX'=>3,'PREU'=>80]);
$checks=0;$check=static function(bool $ok,string $name)use(&$checks):void {if(!$ok)throw new RuntimeException('FAIL '.$name);++$checks;};
try {
    $fence=new WebCommercialReadFence($db,3);$calls=0;
    $result=$fence->run([1],function()use(&$calls,$check,$db):string {
        ++$calls;$check($db->inTransaction(),'same source PDO remains locked');
        $proc=proc_open([PHP_BINARY,__FILE__,'worker'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if(!is_resource($proc))throw new RuntimeException('worker unavailable');fclose($pipes[0]);
        $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        $check(proc_close($proc)===0,'separate process completed '.$err);
        $check(json_decode($out,true)===[1205,1205],'tariff update and inserted tier both blocked');return 'COMMERCIAL_RESULT';
    });
    $check($result==='COMMERCIAL_RESULT'&&$calls===1,'known callback result returned exactly once');
    $check(!$db->inTransaction(),'WEB read transaction released');
    $db->exec('UPDATE preu SET IMPORT=101 WHERE ID=1');$check((int)$db->query('SELECT IMPORT FROM preu WHERE ID=1')->fetchColumn()===101,'writer resumes after fence');
    try {$fence->run([1],fn()=>throw new RuntimeException('BUSINESS_FAILURE',409));throw new LogicException('missing failure');}
    catch(RuntimeException $e){$check($e->getCode()===409&&$e->getMessage()==='BUSINESS_FAILURE','callback business error preserved');}
    $check(!$db->inTransaction(),'failure releases WEB locks');
    $db->beginTransaction();try{$fence->run([1],fn()=>null);throw new LogicException('missing rejection');}
    catch(RuntimeException $e){$check($e->getCode()===503,'nested source transaction refused');}finally{$db->rollBack();}
    echo "UC130 WEB read fence: $checks PASS (MySQL8 exact source schemas, two connections/processes)\n";
} finally {$db=null;$root->exec('DROP DATABASE uc130_web_fence_test');}
