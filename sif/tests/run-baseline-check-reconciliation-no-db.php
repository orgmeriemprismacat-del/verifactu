<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\SifBaselineCheckReconciliationGuard as Guard;
final class BaselineUnavailablePdo extends PDO {
 public int $reads=0;public int $writes=0;public function __construct(){}
 public function prepare(string $sql,array $options=[]):PDOStatement|false {++$this->reads;if(!str_starts_with(ltrim($sql),'SELECT'))++$this->writes;return false;}
 public function exec(string $sql):int|false {++$this->writes;throw new LogicException('GUARD_MUST_NOT_EXEC');}
}
$passed=0;$failures=[];
function baselinePure(string $name,callable $test):void{global$passed,$failures;try{$test();++$passed;echo'PASS '.$name."\n";}catch(Throwable$e){$failures[]=$name.': '.$e->getMessage();}}
function baselineProve(bool $ok,string $reason):void{if(!$ok)throw new RuntimeException($reason);}
function baselineReview(callable $test,string $fragment):void{try{$test();}catch(RuntimeException$e){baselineProve(str_contains($e->getMessage(),$fragment),'Unexpected failure '.$e->getMessage());return;}throw new RuntimeException('Expected REVIEW');}
$guard=new Guard();$source=dirname(__DIR__).'/database/migrations/'.Guard::MIGRATION;
baselinePure('only exact source90 dispatch',static fn()=>baselineProve(Guard::supports(Guard::MIGRATION),'Source90 unsupported'));
foreach(['unknown.sql','2026_10_30_000001_widen_uc090_reviewer_action_code.sql','../'.Guard::MIGRATION]as$name)baselinePure('separate source rejected '.$name,static fn()=>baselineProve(!Guard::supports($name),'Unknown source adopted'));
$temp=sys_get_temp_dir().'/baseline-check-'.bin2hex(random_bytes(8));mkdir($temp,0700);file_put_contents($temp.'/'.Guard::MIGRATION,'SELECT 1;');
try{
 foreach(['executionSql','executionStatements','assertAfter']as$method)baselinePure('source drift before metadata '.$method,static function()use($guard,$method,$temp):void{$db=new BaselineUnavailablePdo();baselineReview(fn()=>$guard->$method($db,$temp.'/'.Guard::MIGRATION),'source SHA differs');baselineProve($db->reads===0&&$db->writes===0,'Drift touched database');});
}finally{unlink($temp.'/'.Guard::MIGRATION);rmdir($temp);}
baselinePure('metadata absence is REVIEW without write',static function()use($guard):void{$db=new BaselineUnavailablePdo();baselineReview(fn()=>$guard->inspect($db),'SELECT-only baseline metadata query failed');baselineProve($db->reads===1&&$db->writes===0,'Read-only metadata boundary changed');});
baselinePure('postflight cannot adopt unavailable metadata',static function()use($guard,$source):void{$db=new BaselineUnavailablePdo();baselineReview(fn()=>$guard->assertAfter($db,$source),'SELECT-only baseline metadata query failed');baselineProve($db->writes===0,'Postflight wrote');});
baselinePure('noncontiguous selected prefix rejected before metadata',static function()use($guard,$source):void{$db=new BaselineUnavailablePdo();baselineReview(fn()=>$guard->executionStatements($db,$source,[Guard::MIGRATION]),'prefix');baselineProve($db->reads===0&&$db->writes===0,'Unreviewed prefix touched database');});
$clause=new ReflectionMethod(Guard::class,'nativeClause');
$plain="(`MOVEMENT_TYPE` in (_utf8mb4'NO_MOVEMENT'))";
baselinePure('plain native CHECK serialization preserves exact literal',static fn()=>baselineProve($clause->invoke($guard,$plain)===$plain,'Plain clause changed'));
baselinePure('single native quote-boundary escape preserves exact literal',static function()use($clause,$guard,$plain):void{$escaped=str_replace("'",chr(92)."'",$plain);baselineProve($clause->invoke($guard,$escaped)===$plain,'Native boundary variant rejected');});
foreach([2,3]as$slashes)baselinePure('repeated quote-boundary escape is not a serialization alias '.$slashes,static function()use($clause,$guard,$plain,$slashes):void{$bad=str_replace("'",str_repeat(chr(92),$slashes)."'",$plain);baselineReview(fn()=>$clause->invoke($guard,$bad),'serialization');});
baselinePure('literal trailing backslash cannot be erased into canonical CHECK',static function()use($clause,$guard,$plain):void{$bad=str_replace('NO_MOVEMENT','NO_MOVEMENT'.str_repeat(chr(92),2),$plain);baselineReview(fn()=>$clause->invoke($guard,$bad),'serialization');});
echo json_encode(['status'=>$failures===[]?'PASS':'FAIL','passed'=>$passed,'failures'=>$failures,'connections'=>0,'sql_writes'=>0],JSON_THROW_ON_ERROR)."\n";exit($failures===[]?0:1);
