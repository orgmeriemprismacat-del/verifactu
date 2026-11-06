<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

/** Closed, SELECT-only qualification of additive C43 source149. */
final class HistoricalInvoiceCoexistenceHoldMigrationGuard
{
    public const MIGRATION = '2026_11_04_000001_add_historical_invoice_coexistence_hold.sql';
    public const SOURCE_SHA256 = 'ff53933b62e3653a448c343c985d1acd9fdb19b1e0e49020f3d20df5c427890c';
    public const PREDECESSORS_SHA256 = 'b255cce79fe3710bb03e6c0fc5d5e9f4a4a6589b0cff8ff8b83f16686a272f94';
    public const TABLE = 'historical_invoice_coexistence_hold';
    public const COLUMNS = ['SINGLETON_ID','STATE','SERVER_UUID','TARGET_SCHEMA','PERMIT_SHA256',
        'DECISION_ID','POLICY_SHA256','SOURCE_SHA256','ACTIVATED_AT'];
    public const TRIGGERS = [
        'trg_fiscal_sequence_coexistence_insert' => 'INSERT',
        'trg_fiscal_sequence_coexistence_update' => 'UPDATE',
    ];

    public function __construct(private ?string $databaseDir = null)
    {
        $this->databaseDir ??= dirname(__DIR__, 2).'/database';
    }

    public static function supports(string $name): bool { return $name === self::MIGRATION; }

    /** Exact current successor inventory; unknown extra files are never hidden. */
    public function canonicalFiles(): array
    {
        $files = glob($this->databaseDir.'/migrations/*.sql') ?: [];
        sort($files, SORT_STRING);
        $result = [];
        foreach ($files as $file) {
            $this->need(is_file($file) && !is_link($file), 'canonical source alias');
            $hash = hash_file('sha256', $file);
            $this->need(is_string($hash) && preg_match('/^[a-f0-9]{64}$/D', $hash) === 1,
                'canonical source unreadable');
            $result[basename($file)] = $hash;
        }
        $this->need(count($result) === 149 && array_key_last($result) === self::MIGRATION
            && ($result[self::MIGRATION] ?? null) === self::SOURCE_SHA256,
            'exact149 canonical inventory required');
        $predecessors=$result;
        unset($predecessors[self::MIGRATION]);
        $this->need(hash('sha256',json_encode($predecessors,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR))
            ===self::PREDECESSORS_SHA256, 'original148 canonical source inventory differs');
        return $result;
    }

    /** Requires the real148 predecessor records; it never adopts or writes one. */
    public function ledger(\PDO $db, bool $requireRegistered = false): array
    {
        $canonical = $this->canonicalFiles();
        $rows = MigrationReadOnlyPdo::rows($db,
            'SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE');
        $applied = [];
        foreach ($rows as $row) {
            $name = $row['MIGRATION_FILE'] ?? null;
            $this->need(array_keys($row) === ['MIGRATION_FILE','SHA256'] && is_string($name)
                && !isset($applied[$name]) && ($canonical[$name] ?? null) === $row['SHA256'],
                'canonical ledger identity or SHA differs');
            $applied[$name] = $row['SHA256'];
        }
        $predecessors = $canonical;
        unset($predecessors[self::MIGRATION]);
        $actual = $applied;
        unset($actual[self::MIGRATION]);
        $this->need($actual === $predecessors, 'complete exact148 canonical predecessors required');
        $this->need(!$requireRegistered || isset($applied[self::MIGRATION]), 'registered149 required');
        return $applied;
    }

    /** Recognize this ONE complete registered successor when replaying the original148 prefix. */
    public function historicalPrefixLedger(\PDO $db, array $canonicalPredecessors, array $applied): array
    {
        if (!isset($applied[self::MIGRATION])) return $applied;
        $canonical = $this->canonicalFiles(); unset($canonical[self::MIGRATION]);
        $this->need($canonicalPredecessors === $canonical, 'historical replay predecessor inventory differs');
        $this->need($applied[self::MIGRATION] === self::SOURCE_SHA256, 'registered successor SHA differs');
        // Requires all148 natural predecessor rows and the exact complete physical hold.
        $this->assertRegisteredOrdinary($db, $this->databaseDir.'/migrations/'.self::MIGRATION);
        unset($applied[self::MIGRATION]);
        return $applied;
    }

    /** Physical table and both exact trigger definitions; no negative-grant claim. */
    public function inspect(\PDO $db): array
    {
        $version = MigrationReadOnlyPdo::rows($db, 'SELECT VERSION() AS COEXISTENCE_MYSQL_VERSION');
        $this->need($version === [['COEXISTENCE_MYSQL_VERSION' => '8.0.40']],
            'reviewed native MySQL8.0.40 required');
        (new DirectTriggerMetadataVisibility())->assertForTables($db, [self::TABLE,'fiscal_sequence'], true);
        $physical = MigrationReadOnlyPdo::rows($db,
            'SELECT TABLE_NAME,TABLE_TYPE,ENGINE,TABLE_COLLATION,CREATE_OPTIONS,TABLE_COMMENT
             FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
               AND TABLE_NAME IN (?,?) ORDER BY TABLE_NAME', [self::TABLE,'fiscal_sequence']);
        $tables = [];
        foreach ($physical as $row) {
            $name = $row['TABLE_NAME'] ?? null;
            $this->need(is_string($name) && !isset($tables[$name]) && in_array($name, [self::TABLE,'fiscal_sequence'], true)
                && $row === ['TABLE_NAME'=>$name,'TABLE_TYPE'=>'BASE TABLE','ENGINE'=>'InnoDB',
                    'TABLE_COLLATION'=>'utf8mb4_unicode_ci','CREATE_OPTIONS'=>'','TABLE_COMMENT'=>''],
                'target table engine/default/options differs');
            $tables[$name] = true;
        }
        $this->need(isset($tables['fiscal_sequence']), 'physical fiscal_sequence prerequisite absent');
        $this->assertColumns($db, 'fiscal_sequence', [
            ['ID','bigint','NO',null,'auto_increment',null,null],
            ['TIPUS_SERIE','char(1)','NO',null,'','utf8mb4','utf8mb4_unicode_ci'],
            ['ANY_FACT','smallint','NO',null,'',null,null],
            ['LAST_NUM','int','NO','0','',null,null],
            ['UPDATED_AT','timestamp','NO','CURRENT_TIMESTAMP','DEFAULT_GENERATED on update CURRENT_TIMESTAMP',null,null],
        ]);
        $this->assertIndexes($db, 'fiscal_sequence', [
            ['PRIMARY',0,1,'ID'],['uq_fiscal_sequence',0,1,'TIPUS_SERIE'],['uq_fiscal_sequence',0,2,'ANY_FACT'],
        ]);
        $present = isset($tables[self::TABLE]);
        if ($present) {
            $this->assertColumns($db, self::TABLE, [
                ['SINGLETON_ID','tinyint unsigned','NO',null,'',null,null],
                ['STATE',"enum('ACTIVE','RELEASED')",'NO',null,'','ascii','ascii_bin'],
                ['SERVER_UUID','char(36)','NO',null,'','ascii','ascii_bin'],
                ['TARGET_SCHEMA','varchar(64)','NO',null,'','ascii','ascii_bin'],
                ['PERMIT_SHA256','char(64)','NO',null,'','ascii','ascii_bin'],
                ['DECISION_ID','varchar(128)','NO',null,'','ascii','ascii_bin'],
                ['POLICY_SHA256','char(64)','NO',null,'','ascii','ascii_bin'],
                ['SOURCE_SHA256','char(64)','NO',null,'','ascii','ascii_bin'],
                ['ACTIVATED_AT','datetime(6)','NO',null,'',null,null],
            ]);
            $this->assertIndexes($db, self::TABLE, [['PRIMARY',0,1,'SINGLETON_ID']]);
            $this->need(MigrationReadOnlyPdo::rows($db,
                'SELECT CONSTRAINT_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS
                 WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME=?', [self::TABLE]) === [], 'unexpected hold FK');
        }
        $checks = MigrationReadOnlyPdo::rows($db,
            'SELECT t.TABLE_NAME,t.CONSTRAINT_NAME,t.CONSTRAINT_TYPE,t.ENFORCED,c.CHECK_CLAUSE
             FROM information_schema.TABLE_CONSTRAINTS t LEFT JOIN information_schema.CHECK_CONSTRAINTS c
               ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME
             WHERE t.TABLE_SCHEMA=DATABASE() AND (t.TABLE_NAME=? OR t.CONSTRAINT_NAME IN (?,?))
             ORDER BY t.CONSTRAINT_NAME,t.TABLE_NAME',
            [self::TABLE,'chk_historical_coexistence_singleton','chk_historical_coexistence_state']);
        $expectedChecks = $present ? [
            ['TABLE_NAME'=>self::TABLE,'CONSTRAINT_NAME'=>'chk_historical_coexistence_singleton','CONSTRAINT_TYPE'=>'CHECK',
                'ENFORCED'=>'YES','CHECK_CLAUSE'=>'(`SINGLETON_ID` = 1)'],
            ['TABLE_NAME'=>self::TABLE,'CONSTRAINT_NAME'=>'chk_historical_coexistence_state','CONSTRAINT_TYPE'=>'CHECK',
                'ENFORCED'=>'YES','CHECK_CLAUSE'=>"(`STATE` in (_utf8mb4\\'ACTIVE\\',_utf8mb4\\'RELEASED\\'))"],
            ['TABLE_NAME'=>self::TABLE,'CONSTRAINT_NAME'=>'PRIMARY','CONSTRAINT_TYPE'=>'PRIMARY KEY','ENFORCED'=>'YES','CHECK_CLAUSE'=>null],
        ] : [];
        $this->need($checks === $expectedChecks, 'hold constraints/name ownership/enforcement differs');
        $triggers = MigrationReadOnlyPdo::rows($db,
            'SELECT TRIGGER_NAME,EVENT_MANIPULATION,EVENT_OBJECT_TABLE,ACTION_ORDER,ACTION_CONDITION,
                    ACTION_STATEMENT,ACTION_ORIENTATION,ACTION_TIMING,SQL_MODE,DEFINER,CHARACTER_SET_CLIENT
             FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()
               AND (EVENT_OBJECT_TABLE IN (?,?) OR TRIGGER_NAME IN (?,?)) ORDER BY TRIGGER_NAME',
            [self::TABLE,'fiscal_sequence',...array_keys(self::TRIGGERS)]);
        $account = MigrationReadOnlyPdo::rows($db, 'SELECT CURRENT_USER() AS COEXISTENCE_DEFINER');
        $this->need(count($account) === 1 && array_keys($account[0]) === ['COEXISTENCE_DEFINER']
            && is_string($account[0]['COEXISTENCE_DEFINER']), 'definition account unavailable');
        $found = [];
        foreach ($triggers as $row) {
            $name = $row['TRIGGER_NAME'] ?? null;
            $modes = is_string($row['SQL_MODE'] ?? null) ? explode(',', $row['SQL_MODE']) : [];
            $this->need(is_string($name) && isset(self::TRIGGERS[$name]) && !isset($found[$name])
                && $present && ($row['EVENT_MANIPULATION'] ?? null) === self::TRIGGERS[$name]
                && ($row['EVENT_OBJECT_TABLE'] ?? null) === 'fiscal_sequence'
                && ($row['ACTION_ORDER'] ?? null) === 1 && array_key_exists('ACTION_CONDITION',$row)
                && $row['ACTION_CONDITION'] === null
                && ($row['ACTION_STATEMENT'] ?? null) === $this->triggerBody()
                && ($row['ACTION_ORIENTATION'] ?? null) === 'ROW' && ($row['ACTION_TIMING'] ?? null) === 'BEFORE'
                && ($row['DEFINER'] ?? null) === $account[0]['COEXISTENCE_DEFINER']
                && ($row['CHARACTER_SET_CLIENT'] ?? null) === 'utf8mb4'
                && (in_array('STRICT_ALL_TABLES',$modes,true) || in_array('STRICT_TRANS_TABLES',$modes,true))
                && in_array('NO_ENGINE_SUBSTITUTION',$modes,true), 'existing trigger definition/context differs');
            $found[$name] = hash('sha256', json_encode($row, JSON_THROW_ON_ERROR));
        }
        $rowCount = $present ? MigrationReadOnlyPdo::count($db, 'SELECT COUNT(*) FROM '.self::TABLE) : 0;
        $this->need($rowCount <= 1, 'hold cardinality differs');
        $this->need($rowCount === 0 || count($found) === 2, 'hold row exists before both barriers');
        return ['format'=>'PRISMA_HISTORICAL_COEXISTENCE_HOLD_SCHEMA_V1','hold_table_present'=>$present,
            'trigger_definition_sha256'=>$found,'complete'=>$present && count($found)===2,
            'technical_rows'=>$rowCount,'read_only'=>true,'runtime_effective_privileges_certified'=>false];
    }

    public function executionStatements(\PDO $db, string $file): array
    {
        $statements = $this->sourceStatements($file);
        $ledger = $this->ledger($db);
        $state = $this->inspect($db);
        if (!isset($ledger[self::MIGRATION])) $this->need($state['technical_rows'] === 0,
            'unregistered149 must have no active or historical hold row');
        $actions = [];
        if (!$state['hold_table_present']) $actions[] = $statements[0];
        foreach (array_keys(self::TRIGGERS) as $i=>$name) {
            if (!isset($state['trigger_definition_sha256'][$name])) $actions[] = $statements[$i+1];
        }
        $this->need(!isset($ledger[self::MIGRATION]) || $actions === [], 'registered149 physical contract missing');
        return $actions;
    }

    public function assertAfter(\PDO $db, string $file): void
    {
        $this->sourceStatements($file);
        $this->need($this->inspect($db)['complete'] === true, 'both complete barriers required before registration');
    }

    public function assertRegisteredOrdinary(\PDO $db, string $file): void
    {
        $this->ledger($db, true);
        $this->assertAfter($db, $file);
    }

    /** Immutable source slices, not an SQL parser or a second DDL executor. */
    public function sourceStatements(string $file): array
    {
        $this->need(basename($file)===self::MIGRATION && !str_contains($file,'://') && !str_contains($file,"\0")
            && is_file($file) && !is_link($file), 'canonical149 source differs');
        $before=lstat($file);
        $this->need(is_array($before) && ($before['mode']&0170000)===0100000 && $before['nlink']===1,
            'canonical149 source filesystem identity differs');
        $raw=file_get_contents($file);
        clearstatcache(true,$file);
        $after=lstat($file);
        $this->need(is_string($raw) && hash_equals(self::SOURCE_SHA256,hash('sha256',$raw))
            && is_array($after) && !is_link($file), 'canonical149 source differs');
        foreach (['dev','ino','mode','nlink','size','mtime','ctime'] as $key)
            $this->need($before[$key]===$after[$key], 'canonical149 source changed while reading');
        $starts = [strpos($raw,'CREATE TABLE '),strpos($raw,'CREATE TRIGGER '.array_keys(self::TRIGGERS)[0]),
            strpos($raw,'CREATE TRIGGER '.array_keys(self::TRIGGERS)[1])];
        $this->need(!in_array(false,$starts,true), 'closed source boundaries absent');
        return [trim(substr($raw,$starts[0],$starts[1]-$starts[0])),
            trim(substr($raw,$starts[1],$starts[2]-$starts[1])),trim(substr($raw,$starts[2]))];
    }

    public function triggerBody(): string
    {
        $sql = $this->sourceStatements($this->databaseDir.'/migrations/'.self::MIGRATION)[1];
        return substr($sql,strpos($sql,'BEGIN'),-1);
    }

    private function assertColumns(\PDO $db, string $table, array $spec): void
    {
        $expected = [];
        foreach ($spec as $i=>$s) $expected[] = ['COLUMN_NAME'=>$s[0],'COLUMN_TYPE'=>$s[1],'IS_NULLABLE'=>$s[2],
            'COLUMN_DEFAULT'=>$s[3],'EXTRA'=>$s[4],'GENERATION_EXPRESSION'=>'','CHARACTER_SET_NAME'=>$s[5],
            'COLLATION_NAME'=>$s[6],'COLUMN_COMMENT'=>'','ORDINAL_POSITION'=>$i+1];
        $actual = MigrationReadOnlyPdo::rows($db,
            'SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,GENERATION_EXPRESSION,
                    CHARACTER_SET_NAME,COLLATION_NAME,COLUMN_COMMENT,ORDINAL_POSITION
             FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION', [$table]);
        $this->need($actual===$expected, 'column set/order/attributes differs: '.$table);
    }

    private function assertIndexes(\PDO $db, string $table, array $spec): void
    {
        $expected=[];
        foreach ($spec as $s) $expected[]=['INDEX_NAME'=>$s[0],'NON_UNIQUE'=>$s[1],'SEQ_IN_INDEX'=>$s[2],
            'COLUMN_NAME'=>$s[3],'SUB_PART'=>null,'COLLATION'=>'A','INDEX_TYPE'=>'BTREE','IS_VISIBLE'=>'YES',
            'EXPRESSION'=>null,'INDEX_COMMENT'=>'','PACKED'=>null];
        $actual=MigrationReadOnlyPdo::rows($db,'SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,
            COLLATION,INDEX_TYPE,IS_VISIBLE,EXPRESSION,INDEX_COMMENT,PACKED FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY INDEX_NAME,SEQ_IN_INDEX',[$table]);
        $this->need($actual===$expected, 'index set/definition differs: '.$table);
    }

    private function need(bool $ok, string $reason): void
    {
        if (!$ok) throw new \RuntimeException('HISTORICAL_COEXISTENCE_HOLD_REVIEW_REQUIRED: '.$reason);
    }
}
