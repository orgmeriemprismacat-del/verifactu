<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\Uc090ReviewerActionCapacityMigrationGuard as Guard;
use Prisma\Sif\Database\SifBaselineCheckReconciliationGuard;

/** The exact89 prefix and its closed90 successor; no PDO connection or DDL. */
final class CapacityContextUnavailablePdo extends PDO
{
    public int $reads=0;public int $writes=0;public function __construct(){}
    public function prepare(string $sql,array $options=[]):PDOStatement|false
    {++$this->reads;if(!str_starts_with(ltrim($sql),'SELECT'))++$this->writes;return false;}
    public function exec(string $sql):int|false{++$this->writes;throw new RuntimeException('WRITE_FORBIDDEN');}
}
$plan=json_decode(file_get_contents(dirname(__DIR__,2).'/scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json'),true,512,JSON_THROW_ON_ERROR);
$prefix=[...array_column($plan['files'],'migration_file'),Guard::MIGRATION,SifBaselineCheckReconciliationGuard::MIGRATION];
$source=dirname(__DIR__).'/database/migrations/'.Guard::MIGRATION;$passed=0;$failures=[];
function capacityContextCase(string $name,callable $test):void{global$passed,$failures;try{$test();++$passed;echo'PASS '.$name."\n";}catch(Throwable$e){$failures[]=$name.': '.$e->getMessage();}}
function capacityContextProve(bool $ok,string $reason):void{if(!$ok)throw new RuntimeException($reason);}
foreach([89,90]as$count)foreach(['executionSql','executionStatements','assertAfter']as$method)
    capacityContextCase('closed prefix'.$count.' reaches readonly metadata '.$method,static function()use($prefix,$source,$count,$method):void{
        $db=new CapacityContextUnavailablePdo();$error=null;try{(new Guard())->$method($db,$source,array_slice($prefix,0,$count));}catch(RuntimeException$e){$error=$e;}
        capacityContextProve($error!==null&&str_starts_with($error->getMessage(),'SIF CHECK transition REVIEW:')&&$db->reads===1&&$db->writes===0,'Known context rejected before shared readonly inspection or wrote');
    });
$wrong=$prefix;$wrong[89]='2026_10_30_000002_unknown_baseline_checks.sql';$renamed=$prefix;$renamed[0]='unknown_original.sql';$swapped=$prefix;[$swapped[88],$swapped[89]]=[$swapped[89],$swapped[88]];
foreach([array_slice($prefix,0,88),[...$prefix,'2026_10_31_unreviewed.sql'],$wrong,$renamed,$swapped]as$i=>$selected)
    foreach(['executionSql','executionStatements','assertAfter']as$method)
        capacityContextCase('invalid closed context'.$i.' stops before PDO '.$method,static function()use($selected,$source,$method):void{
            $db=new CapacityContextUnavailablePdo();$error=null;try{(new Guard())->$method($db,$source,$selected);}catch(RuntimeException$e){$error=$e;}
            capacityContextProve($error!==null&&$db->reads===0&&$db->writes===0,'Invalid selection reached metadata/DDL');
        });
echo json_encode(['status'=>$failures===[]?'PASS':'FAIL','passed'=>$passed,'failures'=>$failures,'connections'=>0,'sql_writes'=>0],JSON_THROW_ON_ERROR)."\n";
exit($failures===[]?0:1);
