<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

/** SELECT-only qualification of the additive UC090 action-code capacity fix. */
final class Uc090ReviewerActionCapacityMigrationGuard
{
    public function __construct(private ?StructureDevTransitionAuthority $devTransitionAuthority = null) {}

    public const MIGRATION = '2026_10_30_000001_widen_uc090_reviewer_action_code.sql';
    private const SOURCE_SHA256 = 'e40fe65af1e689937f9ccf2dd93c77e8c92b82680276163fe5b6937564de7089';

    public static function supports(string $name): bool
    {
        return $name === self::MIGRATION;
    }

    public function executionSql(\PDO $db, string $file, array $selectedOriginalNames = []): string
    {
        $sql = $this->source($file);
        $state = $this->state($db, $selectedOriginalNames);
        return $state['action_width'] === 64 ? 'DO 0;' : $sql;
    }

    public function executionStatements(\PDO $db, string $file, array $selectedOriginalNames = []): array
    {
        $sql = $this->source($file);
        $state = $this->state($db, $selectedOriginalNames, true);
        return $state['action_width'] === 64 ? [] : [$sql];
    }

    public function assertAfter(\PDO $db, string $file, array $selectedOriginalNames = []): void
    {
        $this->source($file);
        $state = $this->state($db, $selectedOriginalNames, true);
        if ($state['action_width'] !== 64) {
            throw new \RuntimeException('PRISMA_UC090_CAPACITY_REVIEW_REQUIRED: action capacity is not the exact successor');
        }
    }

    /** Ordinary runner only: exact additive89, without authorizing CHECK DROP. */
    public function ordinaryExecutionStatements(\PDO $db, string $file): array
    {
        $sql=$this->source($file);
        $state=$this->ordinaryState($db,false);
        return $state['action_width']===64?[]:[$sql];
    }

    /** Physical postflight after DDL and before its natural record. No writes. */
    public function assertAfterOrdinary(\PDO $db, string $file): void
    {
        $this->source($file);
        $this->ordinaryState($db,true);
    }

    /** Skip requires the actual89 record, not the runner's earlier snapshot. */
    public function assertRegisteredOrdinary(\PDO $db, string $file): void
    {
        $this->source($file);
        $this->ordinaryState($db,true,true);
    }

    private function ordinaryState(\PDO $db, bool $requireSuccessor, bool $requireRegistered = false): array
    {
        // Reuse the original147 source bindings; migration90 need not exist or
        // have run. New unrelated successor files do not change this contract.
        $manifest=SifBaselineCheckContractManifest::load();
        $known=$manifest['source_files_sha256'];
        $this->ordinaryNeed(($known[self::MIGRATION]??null)===self::SOURCE_SHA256,
            'closed capacity source binding differs');
        $predecessors=$known;unset($predecessors[self::MIGRATION]);
        $this->ordinaryNeed(count($predecessors)===146,'closed predecessor source set differs');
        foreach ($predecessors as $name=>$hash) $this->ordinaryNeed(strcmp($name,self::MIGRATION)<0,
            'closed predecessor order differs');
        $version=$this->ordinaryRows($db,'SELECT VERSION() AS UC090_CAPACITY_MYSQL_VERSION');
        $this->ordinaryNeed($version===[['UC090_CAPACITY_MYSQL_VERSION'=>'8.0.40']],
            'reviewed MySQL8.0.40 metadata contract required');
        // This is the actual ledger at each call, rather than migrateLocked's
        // initial snapshot, which predates records written earlier in its loop.
        $rows=$this->ordinaryRows($db,'SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE');
        $applied=[];$successors=[];
        foreach ($rows as $row) {
            $this->ordinaryNeed(array_keys($row)===['MIGRATION_FILE','SHA256']
                &&is_string($row['MIGRATION_FILE'])&&is_string($row['SHA256'])
                &&preg_match('/^[A-Za-z0-9_-]+\.sql$/D',$row['MIGRATION_FILE'])===1
                &&preg_match('/^[a-f0-9]{64}$/D',$row['SHA256'])===1
                &&!isset($applied[$row['MIGRATION_FILE']]),'canonical ledger row is not qualified');
            $name=$row['MIGRATION_FILE'];$hash=$row['SHA256'];
            if (isset($known[$name])) {
                $this->ordinaryNeed(hash_equals($known[$name],$hash),'known canonical ledger hash differs: '.$name);
            } else {
                $this->ordinaryNeed(strcmp($name,self::MIGRATION)>0,'unknown earlier canonical ledger source');
                $path=dirname(__DIR__,2).'/database/migrations/'.$name;
                $this->ordinaryNeed(is_file($path)&&!is_link($path)
                    &&hash_equals($hash,(string)hash_file('sha256',$path)),
                    'successor ledger source is absent or changed');
                if ($name===$manifest['migration_file']) $this->ordinaryNeed(
                    hash_equals($manifest['migration_sha256'],$hash),'known baseline90 source differs');
                $successors[]=$name;
            }
            $applied[$name]=$hash;
        }
        foreach ($predecessors as $name=>$hash) $this->ordinaryNeed(($applied[$name]??null)===$hash,
            'canonical predecessor is absent or changed: '.$name);
        $registered=isset($applied[self::MIGRATION]);
        $this->ordinaryNeed(!$requireRegistered||$registered,
            'registered capacity89 record is absent from actual ledger');
        $this->ordinaryNeed($registered||$successors===[],
            'later canonical record cannot bridge missing capacity89');
        $physical=new StructureCheckTransitionGuard($this->devTransitionAuthority);
        $state=($registered||$requireSuccessor)
            ?$physical->assertUc090CapacitySuccessor($db)
            :$physical->assertUc090CapacityPredecessorOrSuccessor($db);
        return $state+['registered_capacity'=>$registered,'canonical_predecessor_count'=>146];
    }

    private function ordinaryRows(\PDO $db,string $sql): array
    {
        $s=$db->prepare($sql);
        $this->ordinaryNeed($s instanceof \PDOStatement&&$s->execute()===true,
            'SELECT-only ordinary metadata query failed');
        $rows=$s->fetchAll(\PDO::FETCH_ASSOC);
        $this->ordinaryNeed(is_array($rows)&&array_is_list($rows),'ordinary metadata result is unqualified');
        foreach ($rows as $row) $this->ordinaryNeed(is_array($row),'ordinary metadata row is unqualified');
        return $rows;
    }

    private function ordinaryNeed(bool $ok,string $reason): void
    {
        if (!$ok) throw new \RuntimeException('PRISMA_UC090_CAPACITY_REVIEW_REQUIRED: '.$reason);
    }

    private function state(\PDO $db, array $selected, bool $forExecution = false): array
    {
        if (!array_is_list($selected) || !in_array(count($selected), [89,90], true)
            || ($selected[88] ?? null) !== self::MIGRATION
            || (count($selected) === 90
                && ($selected[89] ?? null) !== SifBaselineCheckReconciliationGuard::MIGRATION)) {
            throw new \RuntimeException('PRISMA_UC090_CAPACITY_REVIEW_REQUIRED: complete selected prefix is required');
        }
        Uc010GovernancePrefixRecoveryGuard::assertOriginalSelectedPrefix($selected);
        // The shared checker verifies the complete table, exact enforced CHECK,
        // parent/FK, indexes, triggers, existing data and contiguous canonical
        // ledger. A wider field alone never proves that the migration ran.
        $state = (new StructureCheckTransitionGuard($this->devTransitionAuthority))->assertUc090ReviewerTable($db, $selected);
        if (($state['registered_prefix_count'] ?? 89) < 88) {
            if ($forExecution) {
                throw new \RuntimeException('PRISMA_UC090_CAPACITY_REVIEW_REQUIRED: canonical predecessors must complete before capacity DDL');
            }
            // Read-only whole-prefix preview only. The shared checker has
            // qualified the currently registered producer. It may forecast an
            // absent future table, but executionStatements/assertAfter require
            // the real contiguous88 predecessor and final15-action CHECK.
            return $state;
        }
        if (($state['present'] ?? null) !== true
            || ($state['action_count'] ?? null) !== 15
            || !in_array($state['action_width'] ?? null, [30, 64], true)
            || !is_int($state['registered_prefix_count'] ?? null)
            || $state['registered_prefix_count'] < 88
            || $state['registered_prefix_count'] > count($selected)) {
            throw new \RuntimeException('PRISMA_UC090_CAPACITY_REVIEW_REQUIRED: incomplete canonical predecessor or divergent schema');
        }
        return $state;
    }

    private function source(string $file): string
    {
        $sql = is_file($file)&&!is_link($file) ? file_get_contents($file) : false;
        if (basename($file) !== self::MIGRATION || !is_string($sql)
            || !hash_equals(self::SOURCE_SHA256, hash('sha256', $sql))) {
            throw new \RuntimeException('PRISMA_UC090_CAPACITY_REVIEW_REQUIRED: canonical source identity or SHA changed');
        }
        return $sql;
    }
}
