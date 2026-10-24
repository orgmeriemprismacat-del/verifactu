<?php

declare(strict_types=1);

/** UC-069: read-only evidence tables/columns/unique-index contract; no DB. */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\InvoiceBeforePaymentEvidenceSchemaPreflight;

final class Uc069EvidenceFakeStatement extends PDOStatement
{
    public function __construct(private array $rows) {}
    public function fetchColumn(int $column = 0): mixed
    {
        $first = $this->rows[0] ?? null;
        return $first === null ? false : (array_values($first)[$column] ?? false);
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
}

final class Uc069EvidenceFakePdo extends PDO
{
    public array $queries = [];
    public function __construct(public array $tables, public array $indexes = [], public array $storage = []) {}
    public function quote(string $string, int $type = PDO::PARAM_STR): string|false
    {
        return "'" . str_replace("'", "''", $string) . "'";
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $this->queries[] = $query;
        if (preg_match("/^SHOW TABLES LIKE '([a-z_]+)'$/D", $query, $m) === 1) {
            // Simulate MySQL LIKE semantics: each underscore matches one char.
            $regex = '/^' . str_replace('_', '.', preg_quote($m[1], '/')) . '$/D';
            $matches = [];
            foreach (array_keys($this->tables) as $table) {
                if (preg_match($regex, $table) === 1) $matches[] = [$table];
            }
            usort($matches, static fn (array $a, array $b): int => strcmp($a[0], $b[0]));
            return new Uc069EvidenceFakeStatement($matches);
        }
        if (preg_match('/^SHOW COLUMNS FROM `([a-z_]+)`$/D', $query, $m) === 1) {
            if (!isset($this->tables[$m[1]])) return false;
            return new Uc069EvidenceFakeStatement(array_map(
                static fn (string $name): array => ['Field' => $name], $this->tables[$m[1]]
            ));
        }
        if (preg_match("/^SHOW TABLE STATUS LIKE '([a-z_]+)'$/D", $query, $m) === 1) {
            $regex = '/^' . str_replace('_', '.', preg_quote($m[1], '/')) . '$/D';
            $matches = [];
            foreach (array_keys($this->tables) as $table) {
                if (preg_match($regex, $table) === 1) {
                    $matches[] = [
                        'Name' => $table,
                        'Engine' => $this->storage[$table]['Engine'] ?? 'InnoDB',
                        'Collation' => $this->storage[$table]['Collation'] ?? 'utf8mb4_unicode_ci',
                    ];
                }
            }
            usort($matches, static fn (array $a, array $b): int => strcmp($a['Name'], $b['Name']));
            return new Uc069EvidenceFakeStatement($matches);
        }
        if ($query === 'SHOW INDEX FROM `billing_profile_history`') {
            return new Uc069EvidenceFakeStatement($this->indexes);
        }
        throw new RuntimeException('Non-read-only or unexpected schema query: ' . $query);
    }
}

$profile = [
    'ID', 'UUID_PROFILE_VERSION', 'SUBJECT_TYPE', 'SUBJECT_ID', 'VERSION_NO',
    'BILLING_SNAPSHOT_JSON', 'SNAPSHOT_HASH', 'VALID_FROM', 'VALID_TO',
    'CHANGE_REASON', 'ACTOR_ID', 'CORRELATION_ID', 'CREATED_AT',
];
$audit = [
    'ID', 'UUID_EVENT', 'REQUEST_ID', 'CORRELATION_ID', 'CAUSATION_ID',
    'ACTION', 'RESULT', 'RESOURCE_TYPE', 'RESOURCE_ID',
    'SOURCE_ENVIRONMENT', 'SOURCE_CHANNEL', 'ACTOR_TYPE', 'ACTOR_ID',
    'ACTOR_ROLE', 'REASON_CODE', 'BEFORE_HASH', 'AFTER_HASH',
    'CHANGESET_JSON', 'ERROR_CODE', 'OCCURRED_AT', 'RECORDED_AT',
];
$indexes = [];
foreach (['SUBJECT_TYPE', 'SUBJECT_ID', 'VERSION_NO'] as $i => $column) {
    $indexes[] = [
        'Key_name' => 'uq_billing_profile_version',
        'Non_unique' => 0,
        'Seq_in_index' => $i + 1,
        'Column_name' => $column,
    ];
}
$pass = 0;
$fail = 0;
$check = static function (bool $condition, string $label) use (&$pass, &$fail): void {
    $condition ? ++$pass : ++$fail;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
};
$inspect = static function (array $tables, array $indexes, array $storage = []) : array {
    $db = new Uc069EvidenceFakePdo($tables, $indexes, $storage);
    return [InvoiceBeforePaymentEvidenceSchemaPreflight::inspect($db), $db->queries];
};

[$valid, $queries] = $inspect(['billing_profile_history' => $profile, 'sif_audit_event' => $audit], $indexes);
$check(count($valid) === 7 && count(array_filter($valid)) === 7,
    'Canonical fiscal profile/audit table, column and unique-version checks all pass');
$check(count($queries) === 7 && array_reduce($queries,
    static fn (bool $ok, string $sql): bool => $ok && str_starts_with($sql, 'SHOW '), true),
    'All schema inspections are five read-only SHOW queries');

[$missing, $queries] = $inspect(['sif_audit_event' => $audit], $indexes);
$check(!$missing['sif_billing_profile_history_table']
    && !$missing['sif_billing_profile_history_columns']
    && !$missing['sif_billing_profile_unique_version']
    && !$missing['sif_billing_profile_storage']
    && $missing['sif_audit_event_columns'],
    'Missing profile table fails closed without issuing a profile/index query');
$check(count($queries) === 4, 'Missing table does not query its columns/index/storage');

[$missingAudit] = $inspect(['billing_profile_history' => $profile], $indexes);
$check(!$missingAudit['sif_audit_event_table'] && !$missingAudit['sif_audit_event_columns']
    && !$missingAudit['sif_audit_event_storage'],
    'Missing audit table fails closed');

$corrupt = $profile;
$corrupt[array_search('SNAPSHOT_HASH', $corrupt, true)] = 'SNAPSHOT_HASH_OLD';
[$missingHash] = $inspect(['billing_profile_history' => $corrupt, 'sif_audit_event' => $audit], $indexes);
$check(!$missingHash['sif_billing_profile_history_columns']
    && !$missingHash['sif_billing_profile_unique_version'],
    'Missing fiscal SNAPSHOT_HASH column blocks UC069 evidence');

$corruptAudit = $audit;
$corruptAudit[array_search('AFTER_HASH', $corruptAudit, true)] = 'AFTER_HASH_OLD';
[$missingAuditHash] = $inspect(['billing_profile_history' => $profile, 'sif_audit_event' => $corruptAudit], $indexes);
$check(!$missingAuditHash['sif_audit_event_columns'],
    'Missing AFTER_HASH makes audit evidence unavailable');

[$noIndex] = $inspect(['billing_profile_history' => $profile, 'sif_audit_event' => $audit], []);
$check(!$noIndex['sif_billing_profile_unique_version'],
    'No UNIQUE profile version constraint is a NO-GO');

$notUnique = array_map(static function (array $index): array {
    $index['Non_unique'] = 1;
    return $index;
}, $indexes);
[$nonuniqueResult] = $inspect(['billing_profile_history' => $profile, 'sif_audit_event' => $audit], $notUnique);
$check(!$nonuniqueResult['sif_billing_profile_unique_version'],
    'A nonunique version index cannot stand in for UNIQUE');

$badOrder = $indexes;
$badOrder[1]['Column_name'] = 'VERSION_NO';
$badOrder[2]['Column_name'] = 'SUBJECT_ID';
[$order] = $inspect(['billing_profile_history' => $profile, 'sif_audit_event' => $audit], $badOrder);
$check(!$order['sif_billing_profile_unique_version'],
    'Incorrect UNIQUE column ordering is not accepted');

// LIKE pattern '_' is a wildcard: similar names are never sufficient.
[$aliasOnly] = $inspect(['billingXprofile_history' => $profile, 'sif_audit_event' => $audit], $indexes);
$check(!$aliasOnly['sif_billing_profile_history_table']
    && !$aliasOnly['sif_billing_profile_unique_version'],
    'Lookalike fiscal profile table cannot satisfy exact-name preflight');
[$aliasAndExact] = $inspect([
    'billingXprofile_history' => $profile,
    'billing_profile_history' => $profile,
    'sif_audit_event' => $audit,
], $indexes);
$check(count(array_filter($aliasAndExact)) === 7,
    'Exact table still passes if SHOW TABLES LIKE returns a lookalike first');

// The actual CLI entry must wire the schema inspector and block PROD first.
$cli = file_get_contents(__DIR__ . '/../scripts/preflight-invoice-before-payment-from-legacy.php');
$check(is_string($cli)
    && str_contains($cli, 'InvoiceBeforePaymentEvidenceSchemaPreflight::inspect($sifDb)')
    && str_contains($cli, "'sif_billing_profile_unique_version' => false")
    && str_contains($cli, "'sif_audit_event_columns' => false")
    && str_contains($cli, "'sif_billing_profile_storage' => false")
    && str_contains($cli, "'sif_audit_event_storage' => false"),
    'Real UC004 CLI preflight checks evidence schema, not only coverage table');
$guard = is_string($cli) ? strpos($cli, "if (!\$checks['environment_not_production'])") : false;
$connect = is_string($cli) ? strpos($cli, 'ConnectionFactory::make($config)') : false;
$check($guard !== false && $connect !== false && $guard < $connect,
    'Production guard exits before any SIF database connection');
$check(is_string($cli) && str_contains($cli,
    "['development', 'test', 'testing', 'preproduction', 'local']"),
    'Unknown environment names cannot bypass production preflight denial');

$badEngine = ['billing_profile_history' => ['Engine' => 'MyISAM']];
[$notTransactional] = $inspect([
    'billing_profile_history' => $profile, 'sif_audit_event' => $audit,
], $indexes, $badEngine);
$check(!$notTransactional['sif_billing_profile_storage']
    && $notTransactional['sif_audit_event_storage'],
    'Profile on non-transactional storage is a NO-GO');
$badCollation = ['sif_audit_event' => ['Collation' => 'utf8_general_ci']];
[$notUtf8mb4] = $inspect([
    'billing_profile_history' => $profile, 'sif_audit_event' => $audit,
], $indexes, $badCollation);
$check(!$notUtf8mb4['sif_audit_event_storage']
    && $notUtf8mb4['sif_billing_profile_storage'],
    'Audit on non-utf8mb4 collation is a NO-GO');

printf("UC069 evidence schema preflight: %d PASS / %d FAIL (no database)\n", $pass, $fail);
exit($pass === 17 && $fail === 0 ? 0 : 1);
