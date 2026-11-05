<?php
declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\StructureCheckTransitionGuard;

/** Source/context boundaries only; no connection and no SQL execution. */
final class CheckNoDb extends PDO
{
    public int $reads=0;public int $writes=0;
    public function __construct(){}
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {++$this->reads;if(!str_starts_with(ltrim($query),'SELECT'))++$this->writes;return false;}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false
    {++$this->reads;if(!str_starts_with(ltrim($query),'SELECT'))++$this->writes;return false;}
    public function exec(string $sql):int|false{++$this->writes;throw new LogicException('WRITE_FORBIDDEN');}
}
$plan=json_decode(file_get_contents(dirname(__DIR__,2).'/scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json'),true,512,JSON_THROW_ON_ERROR);
$pending=array_column($plan['files'],'migration_file');
if(is_file(dirname(__DIR__).'/database/migrations/2026_10_30_000001_widen_uc090_reviewer_action_code.sql'))$pending[]='2026_10_30_000001_widen_uc090_reviewer_action_code.sql';
$sources=array_map(static fn(int $step):string=>$pending[$step-1],[38,76,78,80,84,85,86,87]);
$passed=0;$failed=[];
function pureCheck(string $name,callable $test):void{global$passed,$failed;try{$test();++$passed;echo "PASS $name\n";}catch(Throwable $e){$failed[]=$name.': '.$e->getMessage();}}
foreach($sources as $name){
    pureCheck('closed source '.$name,static function()use($name):void{if(!StructureCheckTransitionGuard::supports($name))throw new LogicException('Source rejected');});
    foreach(['executionSql','executionStatements','assertAfter']as$method)pureCheck($method.' fails closed without metadata '.$name,
        static function()use($name,$method,$pending):void{
            $db=new CheckNoDb();$error=null;
            try{(new StructureCheckTransitionGuard())->$method($db,dirname(__DIR__).'/database/migrations/'.$name,$pending);}catch(RuntimeException $e){$error=$e;}
            if($error===null||$db->reads<1||$db->writes!==0)throw new LogicException('Metadata failure did not fail before writes');
        });
}
foreach(['unknown.sql','../'.$sources[0],strtoupper($sources[0]),'2026_10_27_000095_uc090_commercial_authorities.sql']as$name)
    pureCheck('unsupported dispatch '.$name,static function()use($name):void{if(StructureCheckTransitionGuard::supports($name))throw new LogicException('Unsupported source accepted');});
foreach(['executionSql','executionStatements','assertAfter']as$method)pureCheck($method.' altered source rejected before metadata',static function()use($method,$sources,$pending):void{
    $folder=sys_get_temp_dir().'/prisma-check-pure-'.bin2hex(random_bytes(8));mkdir($folder,0700);$file=$folder.'/'.$sources[0];
    file_put_contents($file,file_get_contents(dirname(__DIR__).'/database/migrations/'.$sources[0])."\n-- changed\n");chmod($file,0600);
    $db=new CheckNoDb();$error=null;
    try{(new StructureCheckTransitionGuard())->$method($db,$file,$pending);}catch(RuntimeException $e){$error=$e;}finally{unlink($file);rmdir($folder);}
    if($error===null||$db->reads!==0||$db->writes!==0)throw new LogicException('Changed source reached metadata');
});
foreach([[],array_reverse($pending),array_slice($pending,1),[...array_slice($pending,0,37),'unknown.sql']]as$i=>$selection)
    pureCheck('selection drift rejected before metadata '.$i,static function()use($selection,$sources):void{
        $db=new CheckNoDb();$error=null;try{(new StructureCheckTransitionGuard())->executionSql($db,dirname(__DIR__).'/database/migrations/'.$sources[0],$selection);}catch(RuntimeException $e){$error=$e;}
        if($error===null||$db->reads!==0||$db->writes!==0)throw new LogicException('Invalid selection reached PDO');
    });
pureCheck('fifteen exact reviewer actions without duplicates',static function():void{$a=StructureCheckTransitionGuard::reviewerActionCodes();if(count($a)!==15||count(array_unique($a))!==15||max(array_map('strlen',$a))!==35)throw new LogicException('Action contract differs');});
echo json_encode(['passed'=>$passed,'failed'=>count($failed),'failures'=>$failed,'database_connected'=>false,'sql_writes_performed'=>false],JSON_THROW_ON_ERROR),"\n";
exit($failed===[]?0:1);
