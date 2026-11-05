<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\HistoricalInvoiceCoexistenceHoldMigrationGuard;
use Prisma\Sif\Database\MigrationReadOnlyPdo;

/** Explicit maintenance control; never an allocator, importer or auto-release. */
final class HistoricalInvoiceCoexistenceHold
{
    public const DECISION_ID = 'EXEC-MIGRACIO-PERMIS-HISTORIC-ACOTAT-I-CRONOLOGIA-RECTIFICATIVES-2026-11-04-43';
    public const POLICY_SHA256 = '34c5291ec4da74abe86a7d8954e9f2c4dcd4ccea33fdd5040c349cf08de51baa';
    public const ACTIVATION_CONFIRMATION = 'ACTIVATE_REVIEWED_HISTORICAL_COEXISTENCE_HOLD';
    private const FIELDS = ['server_uuid','target_schema','permit_sha256','decision_id','policy_sha256','source_sha256'];

    /** Called inside each existing owner import transaction. No writes. */
    public function assertHeld(\PDO $db, array $expected): void
    {
        $expected = $this->binding($expected);
        $this->need($db->inTransaction(), 'existing import transaction required');
        $this->target($db, $expected);
        // Transactional MDL is taken before metadata inspection and retained
        // through the owner commit. A concurrent ALTER/DROP cannot invalidate
        // the barrier after its definition has been qualified.
        MigrationReadOnlyPdo::rows($db, 'SELECT ID FROM fiscal_sequence LIMIT 0');
        MigrationReadOnlyPdo::rows($db, 'SELECT SINGLETON_ID FROM historical_invoice_coexistence_hold LIMIT 0');
        $guard = new HistoricalInvoiceCoexistenceHoldMigrationGuard();
        $guard->assertRegisteredOrdinary($db, $this->sourcePath());
        $this->assertRow($this->rows($db, true), $expected);
    }

    /** SELECT-only activation review, including exact current checkpoints. */
    public function planActivation(\PDO $db, array $expected): array
    {
        $expected = $this->binding($expected);
        $this->need(!$db->inTransaction(), 'dedicated activation session required');
        $target = $this->target($db, $expected);
        $guard = new HistoricalInvoiceCoexistenceHoldMigrationGuard();
        $guard->assertRegisteredOrdinary($db, $this->sourcePath());
        $schema = $guard->inspect($db);
        $rows = $this->rows($db, false);
        if ($rows !== []) $this->assertRow($rows, $expected);
        $binding = ['expected'=>$expected,'target'=>$target,
            'migration_source_sha256'=>HistoricalInvoiceCoexistenceHoldMigrationGuard::SOURCE_SHA256,
            'trigger_definition_sha256'=>$schema['trigger_definition_sha256'],
            'checkpoint_sha256'=>$this->checkpointDigest($db),
            'fiscal_chain_sha256'=>$this->chainDigest($db),
            'implementation_sha256'=>[
                'hold_control'=>hash_file('sha256',__FILE__),
                'schema_guard'=>hash_file('sha256',dirname(__DIR__).'/Database/HistoricalInvoiceCoexistenceHoldMigrationGuard.php'),
            ]];
        return ['format'=>'PRISMA_HISTORICAL_COEXISTENCE_HOLD_ACTIVATION_PLAN_V1',
            'binding'=>$binding,'binding_sha256'=>$this->digest($binding),
            'hold_state'=>$rows===[]?'ABSENT':'ACTIVE','read_only'=>true,
            'activation_performed'=>false,'application_allowed'=>false,
            'runtime_accounts_effective_privileges_certified'=>false,
            'workers_network_AEAT_quiescence_certified'=>false];
    }

    /**
     * Drains both allocation statements before persisting ACTIVE. The row
     * survives UNLOCK/disconnect; expiry never deletes/releases it. Runtime
     * account/grant and non-allocation quiescence evidence remain separate.
     */
    public function activate(\PDO $db, array $expected, array $reviewedPlan,
        string $confirmation, bool $writersQuiesced): array
    {
        $expected = $this->binding($expected);
        $this->need($confirmation===self::ACTIVATION_CONFIRMATION && $writersQuiesced,
            'explicit activation confirmation and operator quiescence required');
        $fresh = $this->planActivation($db, $expected);
        $this->samePlan($reviewedPlan, $fresh);
        $locked = false;
        try {
            $this->need($db->exec('LOCK TABLES fiscal_sequence WRITE, historical_invoice_coexistence_hold WRITE, sif_schema_migration READ, fiscal_chain_state READ') !== false,
                'exclusive allocation drain lock failed');
            $locked = true;
            // Existing allocations may complete while the lock is acquired.
            // Re-read under it; a changed checkpoint requires a new review.
            $current = $this->planActivation($db, $expected);
            $this->samePlan($reviewedPlan, $current);
            $created = false;
            if ($current['hold_state']==='ABSENT') {
                $statement = $db->prepare('INSERT INTO historical_invoice_coexistence_hold
                    (SINGLETON_ID,STATE,SERVER_UUID,TARGET_SCHEMA,PERMIT_SHA256,DECISION_ID,POLICY_SHA256,SOURCE_SHA256,ACTIVATED_AT)
                    VALUES (1,\'ACTIVE\',?,?,?,?,?,?,CURRENT_TIMESTAMP(6))');
                $this->need($statement instanceof \PDOStatement
                    && $statement->execute(array_values($expected))===true && $statement->errorCode()==='00000',
                    'persistent hold insert failed');
                $created = true;
            }
            $this->assertRow($this->rows($db,false), $expected);
            $this->need($this->checkpointDigest($db)===$fresh['binding']['checkpoint_sha256'],
                'checkpoint changed during activation');
            $this->need($this->chainDigest($db)===$fresh['binding']['fiscal_chain_sha256'],
                'fiscal chain changed during activation');
            $this->target($db, $expected);
            return ['format'=>'PRISMA_HISTORICAL_COEXISTENCE_HOLD_ACTIVATION_RESULT_V1',
                'binding_sha256'=>$fresh['binding_sha256'],'hold_state'=>'ACTIVE','created'=>$created,
                'checkpoint_unchanged'=>true,'counter_update_performed'=>false,'automatic_release_available'=>false,
                'runtime_accounts_effective_privileges_certified'=>false,
                'workers_network_AEAT_quiescence_certified'=>false,'fiscal_or_payment_action_executed'=>false];
        } finally {
            if ($locked) $this->need($db->exec('UNLOCK TABLES')!==false, 'allocation drain unlock failed; persistent hold retained');
        }
    }

    private function binding(array $expected): array
    {
        $keys = array_keys($expected);$wanted=self::FIELDS;sort($keys);sort($wanted);
        $this->need($keys===$wanted, 'exact six-field reviewed binding required');
        foreach (self::FIELDS as $key) $this->need(is_string($expected[$key]) && $expected[$key]!=='',
            'reviewed binding field type differs');
        $this->need(preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$expected['server_uuid'])===1,
            'canonical server UUID required');
        $this->need($expected['target_schema']==='sif_dev'
            || preg_match('/^migration_lab_[A-Za-z0-9_]+$/D',$expected['target_schema'])===1,
            'explicit nonproduction physical target required');
        foreach (['permit_sha256','policy_sha256','source_sha256'] as $key)
            $this->need(preg_match('/^[a-f0-9]{64}$/D',$expected[$key])===1, 'exact reviewed SHA required');
        $this->need($expected['decision_id']===self::DECISION_ID && $expected['policy_sha256']===self::POLICY_SHA256,
            'C43 decision or policy differs');
        $policy=dirname(__DIR__,3).'/00-control/01-governanca/'.self::DECISION_ID.'.md';
        $this->need(is_file($policy) && !is_link($policy)
            && hash_equals(self::POLICY_SHA256,(string)hash_file('sha256',$policy)), 'versioned C43 policy bytes differ');
        // Fixed field order is also the SQL parameter order.
        return array_replace(array_fill_keys(self::FIELDS,''),$expected);
    }

    private function target(\PDO $db, array $expected): array
    {
        $rows=MigrationReadOnlyPdo::rows($db,'SELECT DATABASE() AS TARGET_SCHEMA,@@server_uuid AS SERVER_UUID,
            @@SESSION.autocommit AS AUTOCOMMIT,@@SESSION.foreign_key_checks AS FK_CHECKS,
            @@SESSION.unique_checks AS UNIQUE_CHECKS');
        $this->need(count($rows)===1 && array_keys($rows[0])===['TARGET_SCHEMA','SERVER_UUID','AUTOCOMMIT','FK_CHECKS','UNIQUE_CHECKS']
            && $rows[0]['TARGET_SCHEMA']===$expected['target_schema'] && $rows[0]['SERVER_UUID']===$expected['server_uuid']
            && $rows[0]['AUTOCOMMIT']===1 && $rows[0]['FK_CHECKS']===1 && $rows[0]['UNIQUE_CHECKS']===1,
            'physical target or checked session differs');
        return ['target_schema'=>$rows[0]['TARGET_SCHEMA'],'server_uuid'=>$rows[0]['SERVER_UUID']];
    }

    private function rows(\PDO $db, bool $lock): array
    {
        return MigrationReadOnlyPdo::rows($db,'SELECT SINGLETON_ID,STATE,SERVER_UUID,TARGET_SCHEMA,PERMIT_SHA256,
            DECISION_ID,POLICY_SHA256,SOURCE_SHA256,ACTIVATED_AT
            FROM historical_invoice_coexistence_hold ORDER BY SINGLETON_ID'.($lock?' FOR UPDATE':''));
    }

    private function assertRow(array $rows, array $expected): void
    {
        $this->need(count($rows)===1 && array_keys($rows[0])===['SINGLETON_ID','STATE','SERVER_UUID','TARGET_SCHEMA',
            'PERMIT_SHA256','DECISION_ID','POLICY_SHA256','SOURCE_SHA256','ACTIVATED_AT']
            && $rows[0]['SINGLETON_ID']===1 && $rows[0]['STATE']==='ACTIVE'
            && is_string($rows[0]['ACTIVATED_AT'])
            && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{6}$/D',$rows[0]['ACTIVATED_AT'])===1,
            'exact persistent ACTIVE singleton required');
        foreach ($expected as $key=>$value) $this->need($rows[0][strtoupper($key)]===$value,
            'active hold binding differs: '.$key);
    }

    private function checkpointDigest(\PDO $db): string
    {
        return HistoricalInvoiceCoexistencePermit::snapshotDigest(MigrationReadOnlyPdo::rows($db,
            'SELECT ID,TIPUS_SERIE,ANY_FACT,LAST_NUM,UPDATED_AT FROM fiscal_sequence ORDER BY ID'));
    }

    private function chainDigest(\PDO $db): string
    {
        return HistoricalInvoiceCoexistencePermit::snapshotDigest(MigrationReadOnlyPdo::rows($db,
            'SELECT ID,LAST_FISCAL_ORDER,LAST_HASH,UPDATED_AT FROM fiscal_chain_state ORDER BY ID'));
    }

    /** Actual read-only target projection; never proof that issuance is OFF. */
    public function inspectTarget(\PDO $db): array
    {
        $target=MigrationReadOnlyPdo::rows($db,'SELECT DATABASE() AS TARGET_SCHEMA,@@server_uuid AS SERVER_UUID');
        $this->need(count($target)===1 && array_keys($target[0])===['TARGET_SCHEMA','SERVER_UUID']
            && is_string($target[0]['TARGET_SCHEMA']) && ($target[0]['TARGET_SCHEMA']==='sif_dev'
                || preg_match('/^migration_lab_[A-Za-z0-9_]+$/D',$target[0]['TARGET_SCHEMA'])===1)
            && is_string($target[0]['SERVER_UUID'])
            && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$target[0]['SERVER_UUID'])===1,
            'actual nonproduction physical target required');
        $sequence=MigrationReadOnlyPdo::rows($db,
            'SELECT ID,TIPUS_SERIE,ANY_FACT,LAST_NUM,UPDATED_AT FROM fiscal_sequence ORDER BY ID');
        $chain=MigrationReadOnlyPdo::rows($db,
            'SELECT ID,LAST_FISCAL_ORDER,LAST_HASH,UPDATED_AT FROM fiscal_chain_state ORDER BY ID');
        $checkpoints=[];
        foreach (['A','R'] as $series) {
            $selected=array_values(array_filter($sequence,static fn(array $r):bool=>
                ($r['TIPUS_SERIE']??null)===$series && in_array($r['ANY_FACT']??null,[2026,'2026'],true)));
            $this->need(count($selected)<=1, 'target checkpoint identity is ambiguous');
            $last=$selected===[]?null:$selected[0]['LAST_NUM'];
            $this->need(($selected===[] && $last===null) || (is_int($last) && $last>=0 && $last<=2147483647)
                || (is_string($last) && preg_match('/^(?:0|[1-9][0-9]{0,9})$/D',$last)===1 && (int)$last<=2147483647),
                'target checkpoint value is not a canonical nonnegative integer');
            $checkpoints[]=['series'=>$series,'year'=>2026,'last_num'=>$last===null?null:(int)$last];
        }
        return ['format'=>'PRISMA_UC011_COEXISTENCE_TARGET_PROFILE_V1',
            'server_uuid'=>$target[0]['SERVER_UUID'],'target_schema'=>$target[0]['TARGET_SCHEMA'],
            'checkpoints'=>$checkpoints,'fiscal_sequence_sha256'=>HistoricalInvoiceCoexistencePermit::snapshotDigest($sequence),
            'fiscal_chain_sha256'=>HistoricalInvoiceCoexistencePermit::snapshotDigest($chain)];
    }

    private function samePlan(array $reviewed, array $fresh): void
    {
        $this->need(($reviewed['format']??null)===$fresh['format'] && is_array($reviewed['binding']??null)
            && ($reviewed['binding_sha256']??null)===$this->digest($reviewed['binding'])
            && $reviewed['binding']===$fresh['binding'] && $reviewed['binding_sha256']===$fresh['binding_sha256'],
            'activation review/source/target/checkpoint changed');
    }

    private function sourcePath(): string
    {
        return dirname(__DIR__,2).'/database/migrations/'.HistoricalInvoiceCoexistenceHoldMigrationGuard::MIGRATION;
    }

    private function digest(array $value): string { return hash('sha256',json_encode($value,JSON_THROW_ON_ERROR)); }
    private function need(bool $ok,string $reason): void
    {
        if (!$ok) throw new \RuntimeException('HISTORICAL_COEXISTENCE_HOLD_DENIED: '.$reason);
    }
}
