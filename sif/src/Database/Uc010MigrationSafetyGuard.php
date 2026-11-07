<?php

namespace Prisma\Sif\Database;

/**
 * Read-only guards before UC-010 migrations which can fail partially on MySQL DDL.
 * This does not make a multi-statement migration atomic; it rejects known unsafe
 * historic states and interrupted attempts before any DROP/ALTER/UPDATE.
 */
final class Uc010MigrationSafetyGuard
{
    public function __construct(private ?StructureDevTransitionAuthority $devTransitionAuthority = null) {}

    private const FIRST_BLOCK_RECOVERY_SOURCES = [
        '2026_10_02_000033_allow_usoc_course_change_execution.sql' => '6c01df85fc7fdf755b22ebf37cbf76e1f4f2f3d4571816e456df71f792fca980',
        '2026_10_04_000001_harden_uc010_version_governance.sql' => '600454d266ef322ee8b8f36e71a800c45d519e3d6e4ac39ca48d1859ad8c8b92',
        '2026_10_04_000002_harden_uc010_singleton_state.sql' => '704a939f1fec6c4d2ea4dc7972871e4f9daa15b8e2e685312afb770fbea3385a',
    ];

    public static function supportsFirstBlockRecovery(string $migrationFile): bool
    {
        return isset(self::FIRST_BLOCK_RECOVERY_SOURCES[$migrationFile]);
    }

    /** SELECT-only preparation for the explicitly reviewed, additive prefix mode. */
    public function firstBlockRecoverySql(\PDO $db, string $file, array $selectedOriginalNames=[]): string
    {
        $actions = $this->firstBlockRecoveryActions($db, $file, $selectedOriginalNames);
        return $actions === [] ? 'DO 0' : implode("\n\n", $actions);
    }

    /** One qualified SQL statement per PDO::exec; never send concatenated CREATE TRIGGER statements. */
    public function executionStatements(\PDO $db,string $file,array $selectedOriginalNames=[]): array
    {
        return $this->firstBlockRecoveryActions($db,$file,$selectedOriginalNames);
    }

    /** The canonical runner alone records the source after this complete proof. */
    public function assertAfterFirstBlockRecovery(\PDO $db, string $file, array $selectedOriginalNames=[]): void
    {
        $this->require($this->firstBlockRecoveryActions($db, $file, $selectedOriginalNames) === [],
            'First-block additive recovery is not complete; no migration ledger record is permitted');
    }

    private function firstBlockRecoveryActions(\PDO $db, string $file, array $selectedOriginalNames=[]): array
    {
        $name = basename($file);
        $this->require(self::supportsFirstBlockRecovery($name) && is_file($file) && !is_link($file),
            'First-block recovery source is not supported');
        $source = file_get_contents($file);
        $this->require(is_string($source)
            && hash_equals(self::FIRST_BLOCK_RECOVERY_SOURCES[$name], hash('sha256', $source)),
            'First-block immutable recovery source changed');
        $this->firstBlockRecoveryGovernance($db);
        if ($selectedOriginalNames!==[]) {
            (new Uc010GovernancePrefixRecoveryGuard($this->devTransitionAuthority))->assertSelectedGovernance($db,$selectedOriginalNames);
        }
        $lines = explode("\n", $source);
        $fragment = static function (int $first, int $last) use ($lines): string {
            // Closed source ranges are valid only for the exact SHA above.
            return trim(implode("\n", array_slice($lines, $first - 1, $last - $first + 1)));
        };
        $actions = [];
        if ($name === '2026_10_02_000033_allow_usoc_course_change_execution.sql') {
            $this->firstBlockMetadata($db, ['usoc_lifecycle_execution' => [
                'OPERATION' => ['varchar(30)','NO',null,'utf8mb4','utf8mb4_unicode_ci'],
            ]]);
            $this->require($this->firstBlockCount($db,
                "SELECT COUNT(*) FROM usoc_lifecycle_execution WHERE OPERATION IS NULL
                 OR OPERATION NOT IN ('CANCELLATION','COURSE_CHANGE')") === 0,
                'First-block historic USOC operations require reconciliation');
            if (!$this->firstBlockUsocCheckIsFinal($db)) {
                // The original58 CHECK is verified separately; the immutable
                // step1 source replaces it atomically in ONE canonical ALTER.
                // Returning ADD-only would collide with its existing name.
                $actions[] = $source;
            }
        } elseif ($name === '2026_10_04_000001_harden_uc010_version_governance.sql') {
            $clauses = [];
            $columnPresent = $this->firstBlockRecoveryGeneratedColumn($db);
            $indexPresent = $this->firstBlockRecoveryUniqueIndex($db);
            $this->require(!$indexPresent || $columnPresent,
                'First-block ACTIVE index exists without its generated column');
            if (!$columnPresent) $clauses[] = rtrim($fragment(10, 13), ',');
            if (!$indexPresent) $clauses[] = rtrim($fragment(14, 14), ',');
            if (!$this->firstBlockRecoveryCheck($db, 'sif_version', 'chk_sif_version_status_uc010',
                "(`STATUS` in (_utf8mb4'DRAFT',_utf8mb4'ACTIVE',_utf8mb4'SUPERSEDED'))")) {
                $clauses[] = rtrim($fragment(15, 16), ';');
            }
            if ($clauses !== []) $actions[] = "ALTER TABLE sif_version\n    " . implode(",\n    ", $clauses) . ';';
            if (!$this->firstBlockRecoveryCheck($db, 'sif_version_activation',
                'chk_sif_version_activation_status_uc010', "(`STATUS` = _utf8mb4'ACTIVATED')")) {
                $actions[] = $fragment(18, 20);
            }
            $triggers = [
                'trg_sif_version_activation_no_update' => ['UPDATE', $fragment(23, 27)],
                'trg_sif_version_activation_no_delete' => ['DELETE', $fragment(30, 34)],
            ];
            foreach ($this->firstBlockRecoveryTriggers($db, ['sif_version','sif_version_activation'],
                'sif_version_activation', $triggers, $selectedOriginalNames) as $sql) $actions[] = $sql;
        } else {
            $this->require($this->firstBlockCount($db,
                "SELECT COUNT(*) FROM sif_version_state AS state_row JOIN (
                    SELECT COUNT(*) AS ACTIVE_COUNT FROM sif_version WHERE STATUS='ACTIVE'
                 ) AS active_state ON active_state.ACTIVE_COUNT=1
                 WHERE state_row.ID=1 AND state_row.ACTIVE_UUID_VERSION IS NULL") === 0,
                'First-block canonical pointer UPDATE is not proven to affect zero rows');
            if (!$this->firstBlockRecoveryCheck($db, 'sif_version_state',
                'chk_sif_version_state_singleton_uc010', '(`ID` = 1)')) $actions[] = $fragment(20, 22);
            foreach ($this->firstBlockRecoveryTriggers($db, ['sif_version_state'], 'sif_version_state', [
                'trg_sif_version_state_no_delete' => ['DELETE', $fragment(25, 29)],
            ], $selectedOriginalNames) as $sql) $actions[] = $sql;
        }
        foreach ($actions as $sql) {
            if ($name === '2026_10_02_000033_allow_usoc_course_change_execution.sql'
                && $sql === $source) continue; // exact SHA-pinned source1 DROP+ADD only
            $this->require(preg_match('/^(?:ALTER TABLE|CREATE TRIGGER)\b/', $sql) === 1
                // UPDATE/DELETE here are the immutable trigger's event names,
                // never executable row DML; all fragments are SHA-bound above.
                && preg_match('/\b(?:DROP|TRUNCATE|INSERT|REPLACE|GRANT|REVOKE)\b/',
                    preg_replace("/'(?:[^'\\\\]|\\\\.)*'/s", "''", $sql) ?? '') === 0,
                'First-block recovery generated an unqualified effect');
        }
        return $actions;
    }

    private function firstBlockRecoveryGovernance(\PDO $db): void
    {
        $this->firstBlockMetadata($db, [
            'sif_version' => [
                'UUID_VERSION'=>['char(36)','NO',null,'utf8mb4','utf8mb4_unicode_ci'],
                'STATUS'=>['varchar(30)','NO','DRAFT','utf8mb4','utf8mb4_unicode_ci'],
            ],
            'sif_version_activation' => ['STATUS'=>['varchar(30)','NO','ACTIVATED','utf8mb4','utf8mb4_unicode_ci']],
            'sif_version_state' => [
                'ID'=>['tinyint','NO',null,null,null],
                'ACTIVE_UUID_VERSION'=>['char(36)','YES',null,'utf8mb4','utf8mb4_unicode_ci'],
                'LOCK_VERSION'=>['bigint','NO','0',null,null],
            ],
        ]);
        (new DirectTriggerMetadataVisibility())->assertForTables($db,
            ['usoc_lifecycle_execution','sif_version','sif_version_activation','sif_version_state'], true);
        $this->require($this->firstBlockCount($db, 'SELECT COUNT(*) FROM sif_version') === 0
            && $this->firstBlockCount($db, 'SELECT COUNT(*) FROM sif_version_activation') === 0,
            'First-block recovery requires empty version and activation history');
        $this->require($this->firstBlockCount($db, 'SELECT COUNT(*) FROM usoc_lifecycle_execution') === 0,
            'First-block recovery requires empty USOC execution history');
        $state = $this->firstBlockRows($db, 'SELECT ID,ACTIVE_UUID_VERSION,LOCK_VERSION FROM sif_version_state');
        $this->require(count($state) === 1 && array_keys($state[0]) === ['ID','ACTIVE_UUID_VERSION','LOCK_VERSION']
            && $this->firstBlockInteger($state[0]['ID']) === 1
            && $state[0]['ACTIVE_UUID_VERSION'] === null && $this->firstBlockInteger($state[0]['LOCK_VERSION']) === 0,
            'First-block recovery requires the untouched initial singleton; no pointer adoption');
        $primary = $this->firstBlockRows($db,
            "SELECT COLUMN_NAME,NON_UNIQUE,SEQ_IN_INDEX,SUB_PART,INDEX_TYPE,IS_VISIBLE,EXPRESSION
             FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE()
               AND TABLE_NAME='sif_version_state' AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX");
        $this->require($primary === [[
            'COLUMN_NAME'=>'ID','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1,'SUB_PART'=>null,
            'INDEX_TYPE'=>'BTREE','IS_VISIBLE'=>'YES','EXPRESSION'=>null,
        ]], 'First-block recovery singleton primary key is not qualified');
    }

    private function firstBlockRecoveryCheck(\PDO $db, string $table, string $name, string $clause): bool
    {
        $rows = $this->firstBlockRows($db,
            "SELECT t.TABLE_NAME,t.CONSTRAINT_NAME,t.CONSTRAINT_TYPE,t.ENFORCED,c.CHECK_CLAUSE
             FROM information_schema.TABLE_CONSTRAINTS t LEFT JOIN information_schema.CHECK_CONSTRAINTS c
               ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME
             WHERE t.CONSTRAINT_SCHEMA=DATABASE() AND t.CONSTRAINT_NAME=?", [$name]);
        if ($rows === []) return false;
        $this->require(count($rows) === 1
            && array_keys($rows[0]) === ['TABLE_NAME','CONSTRAINT_NAME','CONSTRAINT_TYPE','ENFORCED','CHECK_CLAUSE']
            && $rows[0]['TABLE_NAME'] === $table && $rows[0]['CONSTRAINT_NAME'] === $name
            && $rows[0]['CONSTRAINT_TYPE'] === 'CHECK' && $rows[0]['ENFORCED'] === 'YES'
            && $this->firstBlockRecoveryNativeExpression($rows[0]['CHECK_CLAUSE'], $clause),
            'First-block existing CHECK is divergent, old, unenforced or unqualified: ' . $name);
        return true;
    }

    /** Select-only distinction: source58 predecessor vs final source1 CHECK. */
    private function firstBlockUsocCheckIsFinal(\PDO $db): bool
    {
        $name='chk_usoc_lifecycle_operation';
        $rows=$this->firstBlockRows($db,
            "SELECT t.TABLE_NAME,t.CONSTRAINT_NAME,t.CONSTRAINT_TYPE,t.ENFORCED,c.CHECK_CLAUSE
             FROM information_schema.TABLE_CONSTRAINTS t LEFT JOIN information_schema.CHECK_CONSTRAINTS c
               ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME
             WHERE t.CONSTRAINT_SCHEMA=DATABASE() AND t.CONSTRAINT_NAME=?",[$name]);
        $this->require(count($rows)===1&&$rows[0]['TABLE_NAME']==='usoc_lifecycle_execution'
            &&$rows[0]['CONSTRAINT_NAME']===$name&&$rows[0]['CONSTRAINT_TYPE']==='CHECK'
            &&$rows[0]['ENFORCED']==='YES',
            'First-block USOC CHECK absent, unenforced or schema-wide collision');
        $final="(`OPERATION` in (_utf8mb4'CANCELLATION',_utf8mb4'COURSE_CHANGE'))";
        if ($this->firstBlockRecoveryNativeExpression($rows[0]['CHECK_CLAUSE'],$final)) return true;
        $this->assertUsocOperationPredecessor($db);
        return false;
    }

    private function firstBlockRecoveryGeneratedColumn(\PDO $db): bool
    {
        $rows = $this->firstBlockRows($db,
            "SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,CHARACTER_SET_NAME,
                    COLLATION_NAME,GENERATION_EXPRESSION,COLUMN_COMMENT
             FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_version'
               AND COLUMN_NAME='ACTIVE_UNIQUE_GUARD'");
        if ($rows === []) return false;
        $this->require(count($rows) === 1 && array_keys($rows[0]) === [
            'COLUMN_NAME','COLUMN_TYPE','IS_NULLABLE','COLUMN_DEFAULT','EXTRA','CHARACTER_SET_NAME',
            'COLLATION_NAME','GENERATION_EXPRESSION','COLUMN_COMMENT',
        ], 'First-block generated column metadata is unqualified');
        $row = $rows[0];
        $this->require($row['COLUMN_NAME'] === 'ACTIVE_UNIQUE_GUARD'
            && preg_replace('/^tinyint\([0-9]+\)$/D', 'tinyint', $row['COLUMN_TYPE']) === 'tinyint'
            && $row['IS_NULLABLE'] === 'YES' && $row['COLUMN_DEFAULT'] === null
            && $row['EXTRA'] === 'STORED GENERATED' && $row['CHARACTER_SET_NAME'] === null
            && $row['COLLATION_NAME'] === null && $row['COLUMN_COMMENT'] === ''
            && $this->firstBlockRecoveryNativeExpression($row['GENERATION_EXPRESSION'],
                "(case when (`STATUS` = _utf8mb4'ACTIVE') then 1 else NULL end)"),
            'First-block existing generated column definition differs');
        return true;
    }

    private function firstBlockRecoveryUniqueIndex(\PDO $db): bool
    {
        $rows = $this->firstBlockRows($db,
            "SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,COLLATION,INDEX_TYPE,
                    IS_VISIBLE,EXPRESSION,INDEX_COMMENT,PACKED
             FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_version'
               AND INDEX_NAME='uq_sif_version_single_active' ORDER BY SEQ_IN_INDEX");
        if ($rows === []) return false;
        $this->require($rows === [[
            'INDEX_NAME'=>'uq_sif_version_single_active','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1,
            'COLUMN_NAME'=>'ACTIVE_UNIQUE_GUARD','SUB_PART'=>null,'COLLATION'=>'A','INDEX_TYPE'=>'BTREE',
            'IS_VISIBLE'=>'YES','EXPRESSION'=>null,'INDEX_COMMENT'=>'','PACKED'=>null,
        ]], 'First-block existing ACTIVE unique index definition differs');
        return true;
    }

    private function firstBlockRecoveryNativeExpression(mixed $actual, string $canonical): bool
    {
        // Closed MySQL8 native renderings only. Never rewrite bytes inside literals,
        // strip arbitrary whitespace/backticks, or infer semantic SQL equivalence.
        return is_string($actual) && in_array($actual,
            [$canonical, str_replace("'", "\\'", $canonical)], true);
    }

    private function firstBlockRecoveryTriggers(\PDO $db, array $tables, string $target, array $expected, array $selectedOriginalNames=[]): array
    {
        $context = $this->firstBlockRows($db, 'SELECT CURRENT_USER() AS DEFINER,@@SESSION.sql_mode AS SQL_MODE,
            @@SESSION.character_set_client AS CHARACTER_SET_CLIENT,@@SESSION.collation_connection AS COLLATION_CONNECTION,
            (SELECT DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=DATABASE()) AS DATABASE_COLLATION');
        $keys = ['DEFINER','SQL_MODE','CHARACTER_SET_CLIENT','COLLATION_CONNECTION','DATABASE_COLLATION'];
        $this->require(count($context) === 1 && array_keys($context[0]) === $keys,
            'First-block trigger creation context is unqualified');
        foreach ($keys as $key) $this->require(is_string($context[0][$key]) && $context[0][$key] !== '',
            'First-block trigger creation context is incomplete');
        $in = implode(',', array_fill(0, count($tables), '?'));
        $names = implode(',', array_fill(0, count($expected), '?'));
        $rows = $this->firstBlockRows($db,
            "SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE,ACTION_TIMING,EVENT_MANIPULATION,ACTION_STATEMENT,ACTION_ORDER,
                    ACTION_ORIENTATION,SQL_MODE,DEFINER,CHARACTER_SET_CLIENT,COLLATION_CONNECTION,DATABASE_COLLATION
             FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()
               AND (EVENT_OBJECT_TABLE IN ($in) OR TRIGGER_NAME IN ($names)) ORDER BY TRIGGER_NAME",
            array_merge($tables, array_keys($expected)));
        $found = [];
        foreach ($rows as $row) {
            $name = $row['TRIGGER_NAME'] ?? '';
            if (!isset($expected[$name]) && $selectedOriginalNames!==[]
                && (new Uc010GovernancePrefixRecoveryGuard($this->devTransitionAuthority))->assertSelectedExtraTrigger($db,$row,$selectedOriginalNames)) {
                continue;
            }
            $this->require(isset($expected[$name]) && !isset($found[$name]),
                'First-block existing trigger name/table requires reconciliation');
            [$event, $sql] = $expected[$name];
            $body = substr($sql, strpos($sql, 'SIGNAL SQLSTATE'));
            $body = rtrim($body, ';');
            $this->require(array_keys($row) === ['TRIGGER_NAME','EVENT_OBJECT_TABLE','ACTION_TIMING',
                'EVENT_MANIPULATION','ACTION_STATEMENT','ACTION_ORDER','ACTION_ORIENTATION',
                'SQL_MODE','DEFINER','CHARACTER_SET_CLIENT','COLLATION_CONNECTION','DATABASE_COLLATION']
                && $row['EVENT_OBJECT_TABLE'] === $target && $row['ACTION_TIMING'] === 'BEFORE'
                && $row['EVENT_MANIPULATION'] === $event
                && in_array($row['ACTION_STATEMENT'], [$body, $body . ';'], true)
                && $this->firstBlockInteger($row['ACTION_ORDER']) === 1 && $row['ACTION_ORIENTATION'] === 'ROW',
                'First-block existing immutable trigger definition differs: ' . $name);
            foreach ($keys as $key) $this->require($row[$key] === $context[0][$key],
                'First-block existing trigger context differs: ' . $name . '.' . $key);
            $found[$name] = true;
        }
        return array_values(array_map(static fn (array $entry): string => $entry[1],
            array_diff_key($expected, $found)));
    }

    public function assertBefore(\PDO $db, string $migrationFile): void
    {
        switch ($migrationFile) {
            case '2026_10_02_000033_allow_usoc_course_change_execution.sql':
                $this->assertUsocOperationPredecessor($db);
                break;

            case '2026_10_04_000001_harden_uc010_version_governance.sql':
                $this->assertVersionGovernancePredecessor($db);
                break;

            case '2026_10_04_000002_harden_uc010_singleton_state.sql':
                $this->assertSingletonPredecessor($db);
                break;

            case '2026_10_08_000001_harden_uc010_declaration_immutability.sql':
                $this->requireTriggersAbsent($db, [
                    'trg_sif_declaration_no_update',
                    'trg_sif_declaration_no_delete',
                ]);
                break;

            case '2026_10_08_000004_harden_uc010_state_pointer.sql':
                $this->requireTriggersAbsent($db, [
                    'trg_sif_version_state_validate_pointer',
                ]);
                break;

            case '2026_10_08_000005_harden_uc010_version_state_machine.sql':
                $this->requireTriggersAbsent($db, [
                    'trg_sif_version_validate_insert',
                    'trg_sif_version_validate_update',
                    'trg_sif_version_no_delete',
                ]);
                break;

            case '2026_10_08_000006_harden_uc010_authoritative_inserts.sql':
                $this->requireTriggers($db, ['trg_sif_version_validate_insert']);
                $this->requireTriggersAbsent($db, [
                    'trg_sif_declaration_validate_insert',
                    'trg_sif_version_activation_validate_insert',
                ]);
                break;

            case '2026_10_08_000007_harden_uc010_authoritative_clock.sql':
                $this->requireTriggerBodiesWithout($db, [
                    'trg_sif_version_validate_insert',
                    'trg_sif_version_validate_update',
                    'trg_sif_declaration_validate_insert',
                    'trg_sif_version_activation_validate_insert',
                ], 'NOW(6)');
                break;

            case '2026_10_08_000008_add_seed_migration_ledger.sql':
                // CREATE TABLE IF NOT EXISTS could mask an interrupted DDL
                // whose schema was never recorded in sif_schema_migration.
                $seedLedgerAlreadyExists = MigrationReadOnlyPdo::count($db,
                    "SELECT COUNT(*) FROM information_schema.TABLES
                     WHERE TABLE_SCHEMA = DATABASE()
                       AND TABLE_NAME = 'sif_seed_migration'"
                );
                $this->require(
                    $seedLedgerAlreadyExists === 0,
                    'Seed ledger table exists without migration ledger entry'
                );
                break;

            case '2026_10_08_000009_harden_uc010_state_lock_version.sql':
                $this->requireTriggerBodiesWithout($db, [
                    'trg_sif_version_state_validate_pointer',
                ], 'LOCK_VERSION');
                break;

            case '2026_10_08_000010_harden_uc010_activation_chain.sql':
                $this->requireTriggersAbsent($db, [
                    'trg_sif_version_activation_validate_chain',
                ]);
                break;

            case '2026_10_08_000012_harden_uc010_activation_trace_immutability.sql':
                $this->requireTriggersAbsent($db, [
                    'trg_sif_audit_event_uc010_no_update',
                    'trg_sif_audit_event_uc010_no_delete',
                    'trg_operational_event_uc010_no_update',
                    'trg_operational_event_uc010_no_delete',
                ]);
                break;

            case '2026_10_08_000002_harden_uc010_single_activation.sql':
                $existingIndex = MigrationReadOnlyPdo::count($db,
                    "SELECT COUNT(*) FROM information_schema.STATISTICS
                     WHERE TABLE_SCHEMA = DATABASE()
                       AND TABLE_NAME = 'sif_version_activation'
                       AND INDEX_NAME = 'uq_sif_version_activation_once'"
                );
                $this->require(
                    $existingIndex === 0,
                    'Activation unique index already exists without migration ledger entry'
                );
                $duplicates = MigrationReadOnlyPdo::count($db,
                    'SELECT COUNT(*) FROM (
                        SELECT UUID_VERSION
                        FROM sif_version_activation
                        GROUP BY UUID_VERSION
                        HAVING COUNT(*) > 1
                    ) AS duplicated'
                );
                $this->require($duplicates === 0, 'Duplicate UC-010 activation version keys require reconciliation');
                break;

            case '2026_10_08_000003_normalize_uc010_declaration_status.sql':
                $this->requireTriggers($db, [
                    'trg_sif_declaration_no_update',
                    'trg_sif_declaration_no_delete',
                ]);
                $existingConstraint = MigrationReadOnlyPdo::count($db,
                    "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                     WHERE CONSTRAINT_SCHEMA = DATABASE()
                       AND TABLE_NAME = 'sif_declaration'
                       AND CONSTRAINT_NAME = 'chk_sif_declaration_status_uc010'"
                );
                $this->require(
                    $existingConstraint === 0,
                    'Declaration status constraint already exists without migration ledger entry'
                );
                $invalidStatuses = MigrationReadOnlyPdo::count($db,
                    "SELECT COUNT(*) FROM sif_declaration
                     WHERE STATUS IS NULL OR STATUS NOT IN ('ACTIVE', 'APPROVED')"
                );
                $this->require($invalidStatuses === 0, 'Unexpected historic declaration status');
                $incompleteApproval = MigrationReadOnlyPdo::count($db,
                    "SELECT COUNT(*) FROM sif_declaration
                     WHERE STATUS = 'ACTIVE'
                       AND (APPROVED_BY IS NULL OR TRIM(APPROVED_BY) = ''
                            OR APPROVED_AT IS NULL)"
                );
                $this->require($incompleteApproval === 0, 'Legacy ACTIVE declaration has incomplete approval');
                break;

            case '2026_10_08_000011_normalize_uc010_legacy_active_lock.sql':
                $this->requireTriggers($db, ['trg_sif_version_state_validate_pointer']);
                $rows = $db->query(
                    'SELECT ID, ACTIVE_UUID_VERSION, LOCK_VERSION FROM sif_version_state'
                )->fetchAll(\PDO::FETCH_ASSOC);
                $this->require(
                    count($rows) === 1 && (int) $rows[0]['ID'] === 1,
                    'Version singleton must contain exactly ID=1'
                );
                $active = $db->query(
                    "SELECT UUID_VERSION FROM sif_version WHERE STATUS = 'ACTIVE'"
                )->fetchAll(\PDO::FETCH_COLUMN);
                $this->require(count($active) <= 1, 'Multiple ACTIVE versions detected');
                $pointer = trim((string) ($rows[0]['ACTIVE_UUID_VERSION'] ?? ''));
                $activeUuid = count($active) === 1 ? trim((string) $active[0]) : '';
                $this->require(
                    $pointer === $activeUuid,
                    'Version singleton pointer and ACTIVE version disagree'
                );
                $lockVersion = (int) $rows[0]['LOCK_VERSION'];
                $journalRows = MigrationReadOnlyPdo::count($db,
                    'SELECT COUNT(*) FROM sif_version_activation'
                );
                $this->require($lockVersion >= 0, 'Negative version state lock');
                $this->require(
                    !($lockVersion === 0 && $journalRows !== 0),
                    'Legacy zero lock cannot have activation journal history'
                );
                $this->require(
                    $lockVersion >= $journalRows,
                    'Version lock is behind activation journal'
                );
                break;
        }
    }

    private function assertUsocOperationPredecessor(\PDO $db): void
    {
        $this->firstBlockMetadata($db, ['usoc_lifecycle_execution' => [
            'OPERATION' => ['varchar(30)', 'NO', null, 'utf8mb4', 'utf8mb4_unicode_ci'],
        ]]);
        $checks = $this->firstBlockRows($db,
            "SELECT t.TABLE_NAME,t.CONSTRAINT_NAME,t.CONSTRAINT_TYPE,t.ENFORCED,c.CHECK_CLAUSE
             FROM information_schema.TABLE_CONSTRAINTS t
             LEFT JOIN information_schema.CHECK_CONSTRAINTS c
               ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME
             WHERE t.CONSTRAINT_SCHEMA=DATABASE() AND t.CONSTRAINT_NAME=?",
            ['chk_usoc_lifecycle_operation']);
        // Closed native renderings of the one-literal predecessor CHECK,
        // including the escaped literal form emitted by MySQL 8.0.40.
        $clauses = ["(`OPERATION` = _utf8mb4'CANCELLATION')", "(`OPERATION` = _utf8mb4\\'CANCELLATION\\')"];
        $this->require(count($checks) === 1
            && array_keys($checks[0]) === ['TABLE_NAME','CONSTRAINT_NAME','CONSTRAINT_TYPE','ENFORCED','CHECK_CLAUSE']
            && $checks[0]['TABLE_NAME'] === 'usoc_lifecycle_execution'
            && $checks[0]['CONSTRAINT_NAME'] === 'chk_usoc_lifecycle_operation'
            && $checks[0]['CONSTRAINT_TYPE'] === 'CHECK' && $checks[0]['ENFORCED'] === 'YES'
            && in_array($checks[0]['CHECK_CLAUSE'], $clauses, true),
            'USOC predecessor CHECK is missing, unenforced, already upgraded or unqualified');
        $this->require($this->firstBlockCount($db,
            "SELECT COUNT(*) FROM usoc_lifecycle_execution
             WHERE OPERATION IS NULL OR OPERATION NOT IN ('CANCELLATION')") === 0,
            'USOC historic operations require reconciliation');
    }

    private function assertVersionGovernancePredecessor(\PDO $db): void
    {
        $this->firstBlockMetadata($db, [
            'sif_version' => ['STATUS' => ['varchar(30)','NO','DRAFT','utf8mb4','utf8mb4_unicode_ci']],
            'sif_version_activation' => ['STATUS' => ['varchar(30)','NO','ACTIVATED','utf8mb4','utf8mb4_unicode_ci']],
        ]);
        $this->require($this->firstBlockRows($db,
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_version' AND COLUMN_NAME='ACTIVE_UNIQUE_GUARD'") === [],
            'ACTIVE unique guard already exists without migration ledger entry');
        $this->require($this->firstBlockRows($db,
            "SELECT INDEX_NAME FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sif_version' AND INDEX_NAME='uq_sif_version_single_active'") === [],
            'ACTIVE unique index already exists without migration ledger entry');
        $this->firstBlockTriggersAbsent($db, ['sif_version','sif_version_activation'],
            ['trg_sif_version_activation_no_update','trg_sif_version_activation_no_delete']);
        $this->firstBlockChecksAbsent($db, ['chk_sif_version_status_uc010','chk_sif_version_activation_status_uc010']);
        $this->require($this->firstBlockCount($db,
            "SELECT COUNT(*) FROM sif_version WHERE STATUS IS NULL OR STATUS NOT IN ('DRAFT','ACTIVE','SUPERSEDED')") === 0,
            'Version historic statuses require reconciliation');
        $this->require($this->firstBlockCount($db,
            "SELECT COUNT(*) FROM sif_version WHERE STATUS='ACTIVE'") <= 1,
            'Multiple ACTIVE versions require reconciliation');
        $this->require($this->firstBlockCount($db,
            "SELECT COUNT(*) FROM sif_version_activation WHERE STATUS IS NULL OR STATUS<>'ACTIVATED'") === 0,
            'Activation historic statuses require reconciliation');
    }

    private function assertSingletonPredecessor(\PDO $db): void
    {
        $this->firstBlockMetadata($db, [
            'sif_version_state' => [
                'ID' => ['tinyint','NO',null,null,null],
                'ACTIVE_UUID_VERSION' => ['char(36)','YES',null,'utf8mb4','utf8mb4_unicode_ci'],
                'LOCK_VERSION' => ['bigint','NO','0',null,null],
            ],
            'sif_version' => [
                'UUID_VERSION' => ['char(36)','NO',null,'utf8mb4','utf8mb4_unicode_ci'],
                'STATUS' => ['varchar(30)','NO','DRAFT','utf8mb4','utf8mb4_unicode_ci'],
            ],
            'sif_version_activation' => ['STATUS' => ['varchar(30)','NO','ACTIVATED','utf8mb4','utf8mb4_unicode_ci']],
        ]);
        $this->firstBlockTriggersAbsent($db, ['sif_version_state'], ['trg_sif_version_state_no_delete']);
        $this->firstBlockChecksAbsent($db, ['chk_sif_version_state_singleton_uc010']);
        $primary = $this->firstBlockRows($db,
            "SELECT COLUMN_NAME,NON_UNIQUE,SEQ_IN_INDEX,SUB_PART,INDEX_TYPE,IS_VISIBLE,EXPRESSION
             FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE()
               AND TABLE_NAME='sif_version_state' AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX");
        $this->require(count($primary) === 1 && $primary[0] === [
            'COLUMN_NAME'=>'ID','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1,'SUB_PART'=>null,
            'INDEX_TYPE'=>'BTREE','IS_VISIBLE'=>'YES','EXPRESSION'=>null,
        ], 'Singleton primary key is not qualified');
        $state = $this->firstBlockRows($db, 'SELECT ID,ACTIVE_UUID_VERSION,LOCK_VERSION FROM sif_version_state');
        $this->require(count($state) === 1 && array_keys($state[0]) === ['ID','ACTIVE_UUID_VERSION','LOCK_VERSION']
            && $this->firstBlockInteger($state[0]['ID']) === 1,
            'Version singleton must contain exactly ID=1');
        $lock = $this->firstBlockInteger($state[0]['LOCK_VERSION']);
        $this->require($lock >= 0, 'Version singleton lock is negative');
        $this->require($this->firstBlockCount($db,
            "SELECT COUNT(*) FROM sif_version WHERE STATUS IS NULL OR STATUS NOT IN ('DRAFT','ACTIVE','SUPERSEDED')") === 0,
            'Version historic statuses require reconciliation');
        $active = $this->firstBlockRows($db, "SELECT UUID_VERSION FROM sif_version WHERE STATUS='ACTIVE'");
        $this->require(count($active) <= 1, 'Multiple ACTIVE versions require reconciliation');
        $pointer = $state[0]['ACTIVE_UUID_VERSION'];
        if ($active === []) {
            $this->require($pointer === null && $lock === 0,
                'Version singleton without ACTIVE must retain the initial null pointer and zero lock');
        } else {
            $this->require(array_keys($active[0]) === ['UUID_VERSION']
                && is_string($active[0]['UUID_VERSION'])
                && preg_match('/^[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}$/D', $active[0]['UUID_VERSION']) === 1,
                'ACTIVE version identity is not qualified');
            $this->require($pointer !== null, 'NULL to ACTIVE pointer adoption requires material reconciliation');
            $this->require(is_string($pointer) && $pointer === $active[0]['UUID_VERSION'],
                'Version singleton pointer and ACTIVE version disagree');
        }
        $this->require($this->firstBlockCount($db,
            "SELECT COUNT(*) FROM sif_version_activation WHERE STATUS IS NULL OR STATUS<>'ACTIVATED'") === 0,
            'Activation historic statuses require reconciliation');
        $journalRows = $this->firstBlockCount($db, 'SELECT COUNT(*) FROM sif_version_activation');
        $this->require($lock >= $journalRows && !($lock === 0 && $journalRows !== 0),
            'Version singleton lock and activation journal require reconciliation');
    }

    /** Qualify selected physical prerequisites, not the complete schema. */
    private function firstBlockMetadata(\PDO $db, array $expected): void
    {
        foreach ($expected as $table => $columns) {
            $tables = $this->firstBlockRows($db,
                'SELECT TABLE_NAME,TABLE_TYPE,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table]);
            $this->require($tables === [['TABLE_NAME'=>$table,'TABLE_TYPE'=>'BASE TABLE','ENGINE'=>'InnoDB']],
                'First-block table metadata is absent, divergent or invisible: ' . $table);
            $in = implode(',', array_fill(0, count($columns), '?'));
            $rows = $this->firstBlockRows($db,
                "SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,CHARACTER_SET_NAME,COLLATION_NAME,GENERATION_EXPRESSION
                 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME IN ($in)",
                array_merge([$table], array_keys($columns)));
            $found = [];
            foreach ($rows as $row) {
                $this->require(array_keys($row) === ['COLUMN_NAME','COLUMN_TYPE','IS_NULLABLE','COLUMN_DEFAULT','EXTRA','CHARACTER_SET_NAME','COLLATION_NAME','GENERATION_EXPRESSION']
                    && isset($columns[$row['COLUMN_NAME']]) && !isset($found[$row['COLUMN_NAME']]),
                    'First-block column metadata is ambiguous: ' . $table);
                $found[$row['COLUMN_NAME']] = true;
                [$type,$nullable,$default,$charset,$collation] = $columns[$row['COLUMN_NAME']];
                $nativeType = is_string($row['COLUMN_TYPE'])
                    ? preg_replace('/^(tinyint|bigint)\([0-9]+\)$/D', '$1', $row['COLUMN_TYPE']) : null;
                $this->require($nativeType === $type && $row['IS_NULLABLE'] === $nullable
                    && $row['COLUMN_DEFAULT'] === $default && $row['EXTRA'] === ''
                    && $row['CHARACTER_SET_NAME'] === $charset && $row['COLLATION_NAME'] === $collation
                    && $row['GENERATION_EXPRESSION'] === '',
                    'First-block column definition is not qualified: ' . $table . '.' . $row['COLUMN_NAME']);
            }
            $this->require(count($found) === count($columns), 'First-block required columns are absent or invisible: ' . $table);
        }
    }

    private function firstBlockChecksAbsent(\PDO $db, array $names): void
    {
        $in = implode(',', array_fill(0, count($names), '?'));
        $this->require($this->firstBlockRows($db,
            "SELECT TABLE_NAME,CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME IN ($in)", $names) === [],
            'First-block constraint name is already occupied without migration ledger entry');
    }

    private function firstBlockTriggersAbsent(\PDO $db, array $tables, array $dropNames): void
    {
        // CHECK names are schema-wide in MySQL. A table-only privilege proof
        // cannot rule out a hidden collision on another table in this schema.
        (new DirectTriggerMetadataVisibility())->assertForTables($db, $tables, true);
        $in = implode(',', array_fill(0, count($tables), '?'));
        $names = implode(',', array_fill(0, count($dropNames), '?'));
        $this->require($this->firstBlockRows($db,
            "SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()
             AND (EVENT_OBJECT_TABLE IN ($in) OR TRIGGER_NAME IN ($names))", array_merge($tables,$dropNames)) === [],
            'First-block table has triggers requiring manual reconciliation');
    }

    private function firstBlockRows(\PDO $db, string $sql, array $params = []): array
    {
        $statement = $db->prepare($sql);
        $this->require($statement instanceof \PDOStatement && $statement->execute($params) === true,
            'First-block read-only query failed');
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        // SQLSTATE after fetch must be clean even when PDO returns plausible rows.
        $this->require($statement->errorCode() === '00000', 'First-block SQLSTATE is not qualified');
        $this->require(is_array($rows) && array_is_list($rows), 'First-block query result is not qualified');
        foreach ($rows as $row) $this->require(is_array($row), 'First-block query row is not qualified');
        return $rows;
    }

    private function firstBlockCount(\PDO $db, string $sql): int
    {
        $rows = $this->firstBlockRows($db, $sql);
        $this->require(count($rows) === 1 && array_keys($rows[0]) === ['COUNT(*)'], 'First-block count result is not qualified');
        $count = $this->firstBlockInteger($rows[0]['COUNT(*)']);
        $this->require($count >= 0, 'First-block count is negative');
        return $count;
    }

    private function firstBlockInteger(mixed $value): int
    {
        $this->require(is_int($value) || (is_string($value) && preg_match('/^(?:0|-?[1-9][0-9]*)$/D', $value) === 1),
            'First-block integer result is not qualified');
        $parsed = filter_var($value, FILTER_VALIDATE_INT);
        $this->require($parsed !== false, 'First-block integer is outside the PHP range');
        return $parsed;
    }

    /**
     * A new UC-010 trigger with no migration ledger is evidence of an
     * interrupted migration, not permission to silently DROP and recreate it.
     */
    private function requireTriggersAbsent(\PDO $db, array $names): void
    {
        $found = $db->query(
            'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS
             WHERE TRIGGER_SCHEMA = DATABASE()'
        )->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($names as $name) {
            $this->require(
                !in_array($name, $found, true),
                'UC-010 trigger exists without migration ledger entry: ' . $name
            );
        }
    }

    /**
     * A migration replacing an older trigger must not silently re-run after
     * its upgraded body is already present without the migration ledger.
     * Compare against stable tokens that exist only in the new definition.
     */
    private function requireTriggerBodiesWithout(\PDO $db, array $names, string $marker): void
    {
        $definitions = $db->query(
            'SELECT TRIGGER_NAME, ACTION_STATEMENT FROM information_schema.TRIGGERS
             WHERE TRIGGER_SCHEMA = DATABASE()'
        )->fetchAll(\PDO::FETCH_KEY_PAIR);
        $expectedMarker = strtoupper(preg_replace('/\s+/', '', $marker) ?? '');
        foreach ($names as $name) {
            $this->require(
                isset($definitions[$name]),
                'Required preceding UC-010 trigger missing: ' . $name
            );
            $body = strtoupper(str_replace(chr(96), '', (string) $definitions[$name]));
            $body = preg_replace('/\s+/', '', $body) ?? '';
            $this->require(
                !str_contains($body, $expectedMarker),
                'UC-010 trigger already upgraded without migration ledger entry: ' . $name
            );
        }
    }

    /** The trigger guard must be present before the migration temporarily drops it. */
    private function requireTriggers(\PDO $db, array $names): void
    {
        $found = $db->query(
            'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS
             WHERE TRIGGER_SCHEMA = DATABASE()'
        )->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($names as $name) {
            $this->require(
                in_array($name, $found, true),
                'Required UC-010 protective trigger missing: ' . $name
            );
        }
    }

    private function require(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \RuntimeException('UC-010 migration safety preflight: ' . $message);
        }
    }
}
