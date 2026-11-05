<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\StructureRemainingPrefixGuard;

$manifest=json_decode(file_get_contents(dirname(__DIR__).'/src/Database/structure-remaining-prefix-contracts.json'),true,512,JSON_THROW_ON_ERROR);
$plan=json_decode(file_get_contents(dirname(__DIR__,2).'/scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json'),true,512,JSON_THROW_ON_ERROR);
$selected=array_column($plan['files'],'migration_file');
if(is_file(dirname(__DIR__).'/database/migrations/2026_10_30_000001_widen_uc090_reviewer_action_code.sql'))$selected[]='2026_10_30_000001_widen_uc090_reviewer_action_code.sql';
final class RemainingUnavailablePdo extends PDO{
 public int $reads=0;public int $writes=0;public function __construct(){}
 public function prepare(string$query,array$options=[]):PDOStatement|false{++$this->reads;if(!str_starts_with(ltrim($query),'SELECT'))++$this->writes;throw new RuntimeException('TEST_METADATA_UNAVAILABLE');}
 public function query(string$query,?int$fetchMode=null,mixed...$args):PDOStatement|false{++$this->reads;if(!str_starts_with(ltrim($query),'SELECT'))++$this->writes;throw new RuntimeException('TEST_METADATA_UNAVAILABLE');}
 public function exec(string$statement):int|false{++$this->writes;throw new LogicException('UNEXPECTED_WRITE');}
}
$passed=0;$failures=[];
function remainingPure(string$name,callable$test):void{global$passed,$failures;try{$test();++$passed;echo'PASS '.$name."\n";}catch(Throwable$e){$failures[]=$name.': '.$e->getMessage();}}
function remainingNeed(bool$ok,string$message):void{if(!$ok)throw new RuntimeException($message);}
$guard=new StructureRemainingPrefixGuard();$temp=sys_get_temp_dir().'/remaining-prefix-'.bin2hex(random_bytes(8));if(!mkdir($temp,0700))throw new RuntimeException('PRIVATE_TEMP_REQUIRED');
try{
 foreach($manifest['files']as$name=>$record){
  remainingPure('closed dispatch '.$name,static fn()=>remainingNeed(StructureRemainingPrefixGuard::supports($name),'Known source unsupported'));
  remainingPure('source drift rejected before metadata '.$name,static function()use($guard,$selected,$name,$temp):void{
   $path=$temp.'/'.$name;file_put_contents($path,'SELECT 1;');$db=new RemainingUnavailablePdo();
   try{$guard->executionSql($db,$path,$selected);throw new LogicException('MUTATED_SOURCE_ACCEPTED');}
   catch(RuntimeException$e){remainingNeed(str_contains($e->getMessage(),'immutable canonical source SHA drift'),'Wrong source-drift failure: '.$e->getMessage());}
   remainingNeed($db->reads===0&&$db->writes===0,'Source drift touched metadata');unlink($path);
  });
  remainingPure('missing metadata rejects without write '.$name,static function()use($guard,$selected,$name):void{
   $db=new RemainingUnavailablePdo();try{$guard->executionSql($db,dirname(__DIR__).'/database/migrations/'.$name,$selected);throw new LogicException('UNAVAILABLE_METADATA_ACCEPTED');}
   catch(RuntimeException$e){remainingNeed($e->getMessage()==='TEST_METADATA_UNAVAILABLE','Wrong metadata failure: '.$e->getMessage());}
   remainingNeed($db->reads>=1&&$db->writes===0,'Unavailable metadata attempted write');
  });
 }
 foreach(['unknown.sql','2026_10_29_000001_reconcile_existing_dashboard_checks.sql','2026_10_30_000001_widen_uc090_reviewer_action_code.sql']as$name)
  remainingPure('separate owner/unknown dispatch '.$name,static fn()=>remainingNeed(!StructureRemainingPrefixGuard::supports($name),'Unknown owner adopted'));
}finally{foreach(glob($temp.'/*')?:[]as$file)unlink($file);rmdir($temp);}
echo json_encode(['status'=>$failures===[]?'PASS':'FAIL','passed'=>$passed,'failures'=>$failures,'connections'=>0,'sql_writes'=>0],JSON_THROW_ON_ERROR)."\n";
exit($failures===[]?0:1);
