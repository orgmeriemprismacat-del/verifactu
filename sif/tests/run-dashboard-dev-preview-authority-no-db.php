<?php

declare(strict_types=1);

/** Regression for #1604. No real PDO connection, MySQL, DDL, ledger or permission file. */
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Database\SifUnregisteredDashboardSchemaGuard;
use Prisma\Sif\Database\StructureDevTransitionAuthority;

final class C51ScalarStatement extends PDOStatement
{
    public function __construct(private string $value) {}
    public function fetchColumn(int $column = 0): mixed { return $this->value; }
}
final class C51GuardProbePdo extends PDO
{
    public int $reads = 0;
    public int $writes = 0;
    public function __construct(public string $schema) {}
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        ++$this->reads;
        if ($query === 'SELECT DATABASE()') return new C51ScalarStatement($this->schema);
        throw new RuntimeException('C51_TEST_METADATA_STAGE_REACHED');
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    { throw new LogicException('C51_TEST_UNEXPECTED_PREPARE'); }
    public function exec(string $statement): int|false
    { ++$this->writes; throw new LogicException('C51_TEST_UNEXPECTED_WRITE'); }
}

function requireFailure(string $label, callable $check, string $expected): void
{
    try { $check(); } catch (Throwable $error) {
        if ($error->getMessage() === $expected) return;
        throw new RuntimeException($label.': unexpected '.$error->getMessage(), 0, $error);
    }
    throw new RuntimeException($label.': expected failure '. $expected);
}

$root=dirname(__DIR__,2);
$baseline=$root.'/scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json';
$baselineSha='c71011cdf859077aa965232a55d9999e8e6c08fd62cb87078dd1f1d7869a76f5';
if (!is_file($baseline) || !hash_equals($baselineSha, hash_file('sha256',$baseline)))
    throw new RuntimeException('Missing pinned baseline in source checkout');
$original=json_decode((string)file_get_contents($baseline),true,512,JSON_THROW_ON_ERROR);
$selected=array_column(array_slice($original['files'],0,25),'migration_file');
if (count($selected)!==25) throw new RuntimeException('Original25 source selection invalid');
$file=$root.'/sif/database/migrations/'.SifUnregisteredDashboardSchemaGuard::MIGRATION;
$uuid='12345678-1234-1234-1234-123456789abc';
$planHash=str_repeat('a',64);
$devAuthority=StructureDevTransitionAuthority::preview('sif_dev',$uuid,90,$planHash);
$labAuthority=StructureDevTransitionAuthority::preview('migration_lab_c51_guard',$uuid,90,$planHash);

$dev=new C51GuardProbePdo('sif_dev');
requireFailure('without authority DEV must stay blocked',
    fn()=>(new SifUnregisteredDashboardSchemaGuard())->inspectRecovery($dev,$file,$selected),
    'Dashboard25 recovery is isolated-lab only');
requireFailure('authority for different schema cannot unlock DEV',
    fn()=>(new SifUnregisteredDashboardSchemaGuard($labAuthority))->inspectRecovery($dev,$file,$selected),
    'Dashboard25 recovery is isolated-lab only');
requireFailure('explicit DEV preview may reach physical metadata checks',
    fn()=>(new SifUnregisteredDashboardSchemaGuard($devAuthority))->inspectRecovery($dev,$file,$selected),
    'C51_TEST_METADATA_STAGE_REACHED');
$selected90=array_merge(array_column($original['files'],'migration_file'),[
    '2026_10_30_000001_widen_uc090_reviewer_action_code.sql',
    '2026_10_30_000002_reconcile_registered_baseline_checks.sql'
]);
if (count($selected90)!==90) throw new RuntimeException('Original90 review selection invalid');
requireFailure('explicit DEV review accepts the canonical 90-file prefix',
    fn()=>(new SifUnregisteredDashboardSchemaGuard($devAuthority))->inspectRecovery($dev,$file,$selected90),
    'C51_TEST_UNEXPECTED_PREPARE');
$lab=new C51GuardProbePdo('migration_lab_c51_guard');
requireFailure('LAB preview remains valid without DEV authority',
    fn()=>(new SifUnregisteredDashboardSchemaGuard())->inspectRecovery($lab,$file,$selected),
    'C51_TEST_METADATA_STAGE_REACHED');
$prod=new C51GuardProbePdo('sif_prod');
requireFailure('production cannot use DEV authority',
    fn()=>(new SifUnregisteredDashboardSchemaGuard($devAuthority))->inspectRecovery($prod,$file,$selected),
    'Dashboard25 recovery is isolated-lab only');

$runner=(string)file_get_contents(dirname(__DIR__).'/src/Database/MigrationRunner.php');
if (substr_count($runner,'new SifUnregisteredDashboardSchemaGuard($this->devTransitionAuthority)')!==4
    || substr_count($runner,'new SifUnregisteredDashboardSchemaGuard()')!==2)
    throw new RuntimeException('Canonical runner must pass DEV authority only to explicit prefix callers');
foreach([$dev,$lab,$prod] as $pdo) if ($pdo->writes!==0)
    throw new RuntimeException('Unexpected SQL write from review probe');

echo json_encode(['result'=>'PASS','cases'=>6,'pure_source_checks'=>2,
    'pdo_connections'=>0,'mysql_writes'=>0,'real_permit_created'=>false],JSON_THROW_ON_ERROR)."\n";
