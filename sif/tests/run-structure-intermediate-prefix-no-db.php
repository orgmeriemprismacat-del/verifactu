<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Database\StructureIntermediatePrefixGuard;
use Prisma\Sif\Database\StructureAdditivePrefixGuard;

final class IntermediateNoConnectionPdo extends PDO
{
    public int $reads=0;
    public function __construct() {}
    public function prepare(string $query,array $options=[]): PDOStatement|false
    { ++$this->reads;throw new LogicException('No PDO interaction allowed'); }
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false
    { ++$this->reads;throw new LogicException('No PDO interaction allowed'); }
    public function exec(string $statement): int|false
    { throw new LogicException('No SQL execution allowed'); }
}
$repo=dirname(__DIR__,2);
$plan=json_decode(file_get_contents($repo.'/scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json'),true,512,JSON_THROW_ON_ERROR);
$selected=array_slice(array_column($plan['files'],'migration_file'),0,56);
$guard=new StructureIntermediatePrefixGuard();$db=new IntermediateNoConnectionPdo();$cases=0;
function midPure(bool $ok,string $message): void
{ global $cases;if(!$ok)throw new RuntimeException('FAIL '.$message);++$cases; }
function midPureRejected(callable $fn): void
{
    try {$fn();}catch(RuntimeException|InvalidArgumentException $e) {
        midPure(!str_contains($e->getMessage(),'No PDO interaction'),'rejected before database access');return;
    }
    throw new RuntimeException('Expected prefix/source rejection');
}
foreach(array_slice($selected,38,18) as $name) {
    midPure(StructureIntermediatePrefixGuard::supports($name),'all18 source identities supported');
    midPure(StructureAdditivePrefixGuard::supports($name),'existing additive adapter delegates source');
}
midPure(!StructureIntermediatePrefixGuard::supports('2026_10_12_000013_withdrawn_debt_restricted_pay_link.sql'),'CHECK38 belongs to its owner guard');
midPure(!StructureIntermediatePrefixGuard::supports('2026_10_26_000001_scope_usoc_course_change_fund_transfers.sql'),'57 belongs to its owner guard');
$name=$selected[43];$path=$repo.'/sif/database/migrations/'.$name;
midPureRejected(fn()=>$guard->executionSql($db,$path,[]));
$wrong=$selected;$wrong[40]=$wrong[39];midPureRejected(fn()=>$guard->executionSql($db,$path,$wrong));
$short=array_slice($selected,0,43);midPureRejected(fn()=>$guard->executionSql($db,$path,$short));
midPureRejected(fn()=>$guard->executionSql($db,$repo.'/sif/database/migrations/unknown.sql',$selected));
$folder=sys_get_temp_dir().'/migration-lab-intermediate-pure-'.bin2hex(random_bytes(8));
if(!mkdir($folder,0700))throw new RuntimeException('Private source fixture directory unavailable');
$copy=$folder.'/'.$name;
try {
    file_put_contents($copy,file_get_contents($path)."\n-- divergent source fixture\n");chmod($copy,0600);
    midPureRejected(fn()=>$guard->executionSql($db,$copy,$selected));
} finally { if(is_file($copy))unlink($copy);rmdir($folder); }
$forecasts=$guard->forecastContracts($selected,$selected[55]);
midPure(isset($forecasts['uc090_late_discount_choice']),'later FK consumer receives qualified earlier55 forecast');
midPure(!isset($forecasts['sif_incident_atomic_command']),'forecast excludes consumer56 same-file CREATEs');
midPure($db->reads===0,'pure requests made no PDO calls');
echo json_encode(['state'=>'PASS','cases'=>$cases,'pdo_calls'=>$db->reads,'sql_writes'=>0],JSON_THROW_ON_ERROR)."\n";
