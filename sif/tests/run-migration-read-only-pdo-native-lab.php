<?php

declare(strict_types=1);

// SELECT-only driver checks in an existing isolated lab. No fixture writes.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\MigrationReadOnlyPdo as Read;
use Prisma\Sif\Database\WebInvoiceRelationOutboxMigrationGuard;
use Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight;

$options = getopt('', ['socket:', 'schema:', 'expected-uuid:']);
$socket = $options['socket'] ?? '';
$schema = $options['schema'] ?? '';
$uuid = $options['expected-uuid'] ?? '';
if (!is_string($socket) || !str_starts_with($socket, '/') || !file_exists($socket)
    || !is_string($schema) || preg_match('/^migration_lab_[A-Za-z0-9_]{1,50}$/D', $schema) !== 1
    || !is_string($uuid) || preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $uuid) !== 1) {
    fwrite(STDERR, "Isolated socket/schema/UUID arguments required\n");
    exit(2);
}

final class MigrationReadOnlyNativePdo extends PDO
{
    public int $reads = 0;

    private function read(string $sql): void
    {
        if (preg_match('/^\s*SELECT\b/i', $sql) !== 1) {
            throw new LogicException('Native fixture accepts SELECT only');
        }
        ++$this->reads;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->read($query);
        return parent::prepare($query, $options);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        $this->read($query);
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$args);
    }

    public function exec(string $statement): int|false
    {
        throw new LogicException('Native fixture refuses SQL mutation');
    }
}

$db = new MigrationReadOnlyNativePdo(
    'mysql:unix_socket=' . $socket . ';dbname=' . $schema . ';charset=utf8mb4', 'root', '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT, PDO::ATTR_EMULATE_PREPARES => false]
);
$identity = $db->query('SELECT DATABASE() AS selected_schema,@@server_uuid AS uuid,VERSION() AS version,@@skip_networking AS isolated');
$context = $identity instanceof PDOStatement ? $identity->fetch(PDO::FETCH_ASSOC) : false;
if ($context !== ['selected_schema' => $schema, 'uuid' => $uuid, 'version' => '8.0.40', 'isolated' => 1]) {
    fwrite(STDERR, "Isolated MySQL8.0.40 identity differs\n");
    exit(2);
}

$passed = $failed = 0;
$check = static function (string $label, callable $test) use (&$passed, &$failed): void {
    try {
        if ($test() !== true) throw new RuntimeException('Native assertion differs');
        ++$passed;
        echo '[PASS] ', $label, "\n";
    } catch (Throwable) {
        ++$failed;
        echo '[FAIL] ', $label, "\n";
    }
};
$blocked = static function (callable $read): bool {
    try { $read(); } catch (Throwable) { return true; }
    return false;
};
$ledgerBefore = Read::rows($db, 'SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE');
$tablesBefore = Read::count($db, 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()');
$check('native metadata COUNT is positive', static fn (): bool => $tablesBefore > 0);
$check('native bound COUNT zero is a qualified zero', static fn (): bool => Read::count($db,
    'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',
    ['c23_no_such_table_read_probe']) === 0);
$check('native empty ledger lookup is zero rows', static fn (): bool => Read::rows($db,
    'SELECT SHA256 FROM sif_schema_migration WHERE MIGRATION_FILE=?', ['C23_READ_PROBE_NEVER_A_MIGRATION.sql']) === []);
$check('native associative result preserves nullable cells', static fn (): bool => Read::rows($db,
    'SELECT 0 AS qualified_zero,NULL AS nullable_cell') === [['qualified_zero' => 0, 'nullable_cell' => null]]);
$check('native empty scalar result is not COUNT zero', static fn (): bool => $blocked(
    static fn () => Read::count($db, 'SELECT 1 WHERE 1=0')));
$check('native NULL scalar is not COUNT zero', static fn (): bool => $blocked(
    static fn () => Read::count($db, 'SELECT NULL')));
$check('native malformed decimal scalar is rejected', static fn (): bool => $blocked(
    static fn () => Read::count($db, "SELECT '1.0'")));
$check('native overflow scalar is rejected', static fn (): bool => $blocked(
    static fn () => Read::count($db, "SELECT '9223372036854775808'")));
$check('native silent invalid column never means zero', static fn (): bool => $blocked(
    static fn () => Read::count($db, 'SELECT COUNT(c23_missing_column) FROM sif_schema_migration')));
$check('native silent invalid row query never means absence', static fn (): bool => $blocked(
    static fn () => Read::rows($db, 'SELECT c23_missing_column FROM sif_schema_migration')));
$check('native missing bind acknowledgement blocks', static fn (): bool => $blocked(
    static fn () => Read::count($db, 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=?')));
$check('native empty initial95 preflight preserves its read-only state', static function () use ($db): bool {
    $report = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);
    return $report['schema_state'] === 'NOT_APPLIED' && $report['blocking_count'] === 0
        && $report['read_only'] === true && $report['production_authorized'] === false;
});
$check('native static prelude permits its known missing-child profile', static function () use ($db): bool {
    (new WebInvoiceRelationOutboxMigrationGuard())->assertBefore($db,
        WebInvoiceRelationOutboxMigrationGuard::STATIC_PRELUDE);
    return true;
});
$check('native dynamic prelude keeps its existing compatibility policy', static function () use ($db): bool {
    (new WebInvoiceRelationOutboxMigrationGuard())->assertBefore($db);
    return true;
});
$check('native historical ASCII policy remains blocked for this Unicode parent', static function () use ($db): bool {
    try {
        (new WebInvoiceRelationOutboxMigrationGuard())->assertBefore($db,
            WebInvoiceRelationOutboxMigrationGuard::HISTORICAL);
    } catch (RuntimeException $error) {
        return str_contains($error->getMessage(), 'requires ascii/ascii_bin parent UUID');
    }
    return false;
});
$check('ledger is unchanged', static fn (): bool => Read::rows($db,
    'SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE') === $ledgerBefore);
$check('table inventory is unchanged', static fn (): bool => Read::count($db,
    'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()') === $tablesBefore);
echo json_encode(['passed' => $passed, 'failed' => $failed, 'select_reads' => $db->reads,
    'sql_writes' => 0, 'fixture_or_business_rows_created' => false,
    'scope' => 'Native silent PDO and empty existing lab reads only; no backfill/import certification'], JSON_THROW_ON_ERROR), "\n";
exit($failed === 0 ? 0 : 1);
