<?php

declare(strict_types=1);

/**
 * Native, offline regression tests for read-only migration reconciliation.
 * Run: php sif/tests/run-aeat-migration-reconciliation-offline.php
 * Uses checked-in SQL and disposable synthetic files; no PDO/network/transport.
 */

use Prisma\Sif\Database\MigrationReconciliationPlan;
use Prisma\Sif\Database\MigrationTriggerInventory;

require_once __DIR__ . '/../src/Database/MigrationReconciliationPlan.php';
require_once __DIR__ . '/../src/Database/MigrationTriggerInventory.php';

$database = dirname(__DIR__) . '/database';
$passed = 0;
$failed = 0;

$test = static function (string $name, callable $check) use (&$passed, &$failed): void {
    try {
        $check();
        ++$passed;
        echo "PASS {$name}\n";
    } catch (Throwable $error) {
        ++$failed;
        fwrite(STDERR, "FAIL {$name}: {$error->getMessage()}\n");
    }
};

function aeatReconSame(mixed $expected, mixed $actual, string $label = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(($label === '' ? '' : $label . ': ')
            . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function aeatReconTrue(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
}

function aeatReconBootstrapLedger(string $database): array
{
    $sql = file_get_contents($database . '/bootstrap/sif_dev_full_2026-10-11.sql');
    if (!is_string($sql)) {
        throw new RuntimeException('Bootstrap fixture unavailable');
    }
    preg_match_all(
        "/^INSERT INTO sif_schema_migration \\(MIGRATION_FILE, SHA256\\) VALUES \\('([^']+)', '([a-f0-9]{64})'\\);$/m",
        $sql,
        $matches,
        PREG_SET_ORDER
    );
    $ledger = [];
    foreach ($matches as $match) {
        if (isset($ledger[$match[1]])) {
            throw new RuntimeException('Duplicate bootstrap fixture entry');
        }
        $ledger[$match[1]] = $match[2];
    }
    return $ledger;
}

function aeatReconSourceDigest(string $database): string
{
    $paths = array_merge(glob($database . '/migrations/*.sql') ?: [],
        glob($database . '/seeds/*.sql') ?: [], glob($database . '/bootstrap/*.sql') ?: []);
    sort($paths, SORT_STRING);
    $hashes = [];
    foreach ($paths as $path) {
        $hashes[] = basename($path) . ':' . hash_file('sha256', $path);
    }
    return hash('sha256', implode("\n", $hashes));
}

function aeatReconRemoveFixture(string $path): void
{
    if (is_link($path) || is_file($path)) {
        unlink($path);
        return;
    }
    if (!is_dir($path)) {
        return;
    }
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            aeatReconRemoveFixture($path . '/' . $entry);
        }
    }
    rmdir($path);
}

function aeatReconWithFixture(callable $check, ?string $sourceDatabase = null): void
{
    $root = sys_get_temp_dir() . '/sif-aeat-reconciliation-' . bin2hex(random_bytes(8));
    mkdir($root, 0700);
    try {
        foreach (['migrations', 'seeds', 'bootstrap'] as $directory) {
            mkdir($root . '/' . $directory, 0700);
            if ($sourceDatabase !== null) {
                foreach (glob($sourceDatabase . '/' . $directory . '/*.sql') ?: [] as $file) {
                    if (!copy($file, $root . '/' . $directory . '/' . basename($file))) {
                        throw new RuntimeException('Cannot prepare offline source fixture');
                    }
                }
            }
        }
        $check($root);
    } finally {
        aeatReconRemoveFixture($root);
    }
}

/** Independent fixture extraction, limited to the literal canonical SQL grammar. */
function aeatReconCanonicalTriggerRows(string $database): array
{
    $files = glob($database . '/migrations/*.sql') ?: [];
    sort($files, SORT_STRING);
    $rows = [];
    foreach ($files as $file) {
        $sql = (string) file_get_contents($file);
        preg_match_all(
            '/^CREATE TRIGGER (\w+)\s+BEFORE (INSERT|UPDATE|DELETE) ON (\w+)\s+'
            . 'FOR EACH ROW\s+((?:BEGIN[\s\S]*?\nEND|SIGNAL[\s\S]*?));/m',
            $sql,
            $matches,
            PREG_SET_ORDER
        );
        foreach ($matches as $match) {
            $rows[$match[1]] = [
                'TRIGGER_NAME' => $match[1],
                'EVENT_OBJECT_TABLE' => $match[3],
                'ACTION_TIMING' => 'BEFORE',
                'EVENT_MANIPULATION' => $match[2],
                'ACTION_ORIENTATION' => 'ROW',
                'ACTION_STATEMENT' => $match[4],
            ];
        }
    }
    ksort($rows, SORT_STRING);
    return array_values($rows);
}

function aeatReconTriggerByName(array $report, string $name): array
{
    foreach ($report['triggers'] ?? [] as $trigger) {
        if (($trigger['name'] ?? null) === $name) {
            return $trigger;
        }
    }
    throw new RuntimeException('Expected source trigger absent from diagnostic');
}

function aeatReconSyntheticTrigger(string $directory): array
{
    $body = "SIGNAL SQLSTATE '45000'\n    SET MESSAGE_TEXT = 'Keep  Case';";
    file_put_contents($directory . '/migrations/2026_01_01_000001_trigger.sql',
        "-- CREATE TRIGGER ignored_comment BEFORE DELETE ON factura FOR EACH ROW SET @a=1;\n"
        . "CREATE TRIGGER trg_sif_declaration_no_update\nBEFORE UPDATE ON sif_declaration\n"
        . "FOR EACH ROW\n" . $body . "\n");
    return [
        'TRIGGER_NAME' => 'trg_sif_declaration_no_update',
        'EVENT_OBJECT_TABLE' => 'sif_declaration',
        'ACTION_TIMING' => 'BEFORE',
        'EVENT_MANIPULATION' => 'UPDATE',
        'ACTION_ORIENTATION' => 'ROW',
        'ACTION_STATEMENT' => rtrim($body, ';'),
    ];
}

$ledger = aeatReconBootstrapLedger($database);
$plan = new MigrationReconciliationPlan($database);
$sourceDigestBefore = aeatReconSourceDigest($database);

$test('canonical bootstrap has 60 exact entries and leaves 85 pending', static function () use ($plan, $ledger): void {
    aeatReconSame(60, count($ledger), 'independent bootstrap fixture');
    $report = $plan->inspect($ledger, [], []);
    aeatReconSame(true, $report['ok']);
    aeatReconSame(145, $report['summary']['source_migration_count']);
    aeatReconSame(85, $report['summary']['pending_count']);
    aeatReconSame(true, $report['bootstrap_provenance']['source_hashes_match']);
    aeatReconSame(true, $report['bootstrap_provenance']['actual_ledger_exact_match']);
    aeatReconSame(false, $report['bootstrap_provenance']['import_execution_proven']);
});

$test('60 rows with a different filename do not prove bootstrap provenance', static function () use ($plan, $ledger): void {
    $wrong = $ledger;
    $key = array_key_first($wrong);
    $hash = $wrong[$key];
    unset($wrong[$key]);
    $wrong['private_customer_secret.sql'] = $hash;
    $report = $plan->inspect($wrong, [], []);
    aeatReconSame(false, $report['bootstrap_provenance']['actual_ledger_exact_match']);
    aeatReconTrue(!str_contains(json_encode($report, JSON_THROW_ON_ERROR), 'private_customer_secret'),
        'Unknown registration name leaked into report');
});

$test('same 60 filenames with a changed hash fail exact provenance', static function () use ($plan, $ledger): void {
    $wrong = $ledger;
    $wrong[array_key_first($wrong)] = str_repeat('0', 64);
    $report = $plan->inspect($wrong, [], []);
    aeatReconSame(false, $report['bootstrap_provenance']['actual_ledger_exact_match']);
    aeatReconSame(1, $report['summary']['hash_mismatch_count']);
});

$test('reordered exact ledger remains an exact match', static function () use ($plan, $ledger): void {
    $report = $plan->inspect(array_reverse($ledger, true), [], []);
    aeatReconSame(true, $report['bootstrap_provenance']['actual_ledger_exact_match']);
});

$test('pending ALTER on existing RELEASE_ID is a replay conflict', static function () use ($plan, $ledger): void {
    $report = $plan->inspect($ledger, ['aeat_submission_attempt'], ['aeat_submission_attempt' => ['RELEASE_ID']]);
    $migration = $report['pending_migrations']['2026_10_08_000001_add_aeat_attempt_release_id.sql'];
    aeatReconSame(true, $migration['replay_conflict_detected']);
    aeatReconSame(['RELEASE_ID'], $migration['already_present_add_columns']['aeat_submission_attempt']);
    aeatReconSame(false, $migration['auto_apply_allowed']);
    aeatReconSame('VERIFICATION_REQUIRED', $migration['status']);
});

$test('CREATE TABLE presence does not establish schema equivalence', static function () use ($plan, $ledger): void {
    $report = $plan->inspect($ledger, ['sif_seed_migration'], ['sif_seed_migration' => ['SEED_FILE', 'SHA256', 'APPLIED_AT']]);
    $migration = $report['pending_migrations']['2026_10_08_000008_add_seed_migration_ledger.sql'];
    aeatReconSame(['sif_seed_migration'], $migration['already_present_create_tables']);
    aeatReconSame(false, $report['schema_equivalence_verified']);
    aeatReconSame(false, $report['sql_syntax_verified']);
    aeatReconSame(false, $report['auto_apply_allowed']);
    aeatReconSame('VERIFICATION_REQUIRED', $migration['status']);
});

$test('all pending files remain review-only even when names exist', static function () use ($plan, $ledger): void {
    $report = $plan->inspect($ledger, [], []);
    foreach ($report['pending_migrations'] as $migration) {
        aeatReconSame('VERIFICATION_REQUIRED', $migration['status']);
        aeatReconSame(false, $migration['auto_apply_allowed']);
    }
    aeatReconSame('READ_ONLY', $report['mode']);
});

$test('UC010 normalization exposes both trigger replacement and data rewrite', static function () use ($plan, $ledger): void {
    $report = $plan->inspect($ledger, [], []);
    $entry = $report['pending_migrations']['2026_10_08_000003_normalize_uc010_declaration_status.sql'];
    foreach (['TRIGGER_REPLACEMENT', 'DATA_UPDATE_OR_DELETE', 'ALTER_REQUIRES_REVIEW'] as $operation) {
        aeatReconTrue(in_array($operation, $entry['operations'], true), 'Missing operation risk: ' . $operation);
    }
    aeatReconSame(false, $entry['auto_apply_allowed']);
});

$test('bootstrap seed text is distinct from proof of seed execution or chain validity', static function () use ($plan, $ledger): void {
    $report = $plan->inspect($ledger, ['sif_seed_migration', 'fiscal_chain_state'], []);
    $seed = $report['seed_provenance'];
    aeatReconSame(false, $seed['bootstrap_has_seed_ledger_insert']);
    aeatReconSame(true, $seed['seed_ledger_table_present']);
    aeatReconSame(false, $seed['seed_execution_proven']);
    aeatReconSame(false, $seed['fiscal_chain_state_assessed']);
    aeatReconSame(false, $seed['initial_seed_replay_allowed']);
    aeatReconSame(true, $seed['sources'][0]['sql_present_in_bootstrap']);
});

$test('complete migration ledger is not an equivalence certification', static function () use ($plan, $database): void {
    $full = [];
    foreach (glob($database . '/migrations/*.sql') ?: [] as $file) {
        $full[basename($file)] = hash_file('sha256', $file);
    }
    $report = $plan->inspect($full, [], []);
    aeatReconSame(0, $report['summary']['pending_count']);
    aeatReconSame(false, $report['schema_equivalence_verified']);
    aeatReconSame(false, $report['auto_apply_allowed']);
    aeatReconSame(false, $report['bootstrap_provenance']['actual_ledger_exact_match']);
});

$test('source change cannot retain a verified bootstrap source fingerprint', static function () use ($database, $ledger): void {
    aeatReconWithFixture(static function (string $root) use ($ledger): void {
        file_put_contents($root . '/migrations/' . array_key_first($ledger), "\n-- changed source\n", FILE_APPEND);
        $report = (new MigrationReconciliationPlan($root))->inspect($ledger, [], []);
        aeatReconSame(false, $report['bootstrap_provenance']['source_hashes_match']);
        aeatReconSame(false, $report['auto_apply_allowed']);
    }, $database);
});

$test('unavailable source fails closed and does not expose its path', static function (): void {
    $path = sys_get_temp_dir() . '/missing-private-runtime-' . bin2hex(random_bytes(6));
    $report = (new MigrationReconciliationPlan($path))->inspect([], [], []);
    aeatReconSame(false, $report['ok']);
    aeatReconSame(false, $report['auto_apply_allowed']);
    aeatReconTrue(!str_contains(json_encode($report, JSON_THROW_ON_ERROR), $path), 'Private path leaked');
});

$test('malformed bootstrap ledger cannot prove source provenance', static function () use ($database, $ledger): void {
    aeatReconWithFixture(static function (string $root) use ($ledger): void {
        file_put_contents($root . '/bootstrap/sif_dev_full_2026-10-11.sql',
            "INSERT INTO sif_schema_migration (MIGRATION_FILE, SHA256) VALUES ('unfinished\n");
        $report = (new MigrationReconciliationPlan($root))->inspect($ledger, [], []);
        aeatReconSame(false, $report['ok']);
        aeatReconSame(false, $report['auto_apply_allowed']);
    }, $database);
});

$inventory = new MigrationTriggerInventory($database);
$canonicalRows = aeatReconCanonicalTriggerRows($database);
$expectedNames = [
    'trg_operational_event_uc010_no_delete', 'trg_operational_event_uc010_no_update',
    'trg_sif_audit_event_uc010_no_delete', 'trg_sif_audit_event_uc010_no_update',
    'trg_sif_declaration_no_delete', 'trg_sif_declaration_no_update', 'trg_sif_declaration_validate_insert',
    'trg_sif_version_activation_no_delete', 'trg_sif_version_activation_no_update',
    'trg_sif_version_activation_validate_chain', 'trg_sif_version_activation_validate_insert',
    'trg_sif_version_no_delete', 'trg_sif_version_state_no_delete', 'trg_sif_version_state_validate_pointer',
    'trg_sif_version_validate_insert', 'trg_sif_version_validate_update',
];

$test('canonical SQL resolves the 16 known final UC010 trigger names', static function () use ($inventory, $canonicalRows, $expectedNames): void {
    $report = $inventory->expected();
    aeatReconSame(16, count($canonicalRows), 'independent fixture parser');
    aeatReconSame(16, $report['expected_count']);
    $actualNames = array_column($report['triggers'], 'name');
    sort($actualNames, SORT_STRING);
    aeatReconSame($expectedNames, $actualNames);
    foreach ($report['triggers'] as $trigger) {
        aeatReconTrue(!in_array($trigger['table'], ['factura', 'factura_registres', 'fiscal_queue'], true),
            'Governance trigger incorrectly treated as invoice or queue trigger');
    }
});

$test('all known canonical trigger bodies can match without certifying dynamic SQL', static function () use ($inventory, $canonicalRows): void {
    $report = $inventory->inspect($canonicalRows);
    aeatReconSame(true, $report['static_definitions_match']);
    aeatReconSame(false, $report['source_complete']);
    aeatReconSame(false, $report['complete']);
    foreach ($report['triggers'] as $trigger) {
        aeatReconSame('PRESENT_VERIFIED', $trigger['status'], $trigger['name']);
    }
});

$test('zero visible triggers yields 16 explicit missing definitions', static function () use ($inventory): void {
    $report = $inventory->inspect([]);
    aeatReconSame(false, $report['static_definitions_match']);
    aeatReconSame(false, $report['complete']);
    aeatReconSame(16, count(array_filter($report['triggers'],
        static fn (array $entry): bool => $entry['status'] === 'MISSING')));
});

$test('matching trigger name with a different body is not accepted', static function () use ($inventory, $canonicalRows): void {
    $rows = $canonicalRows;
    $rows[0]['ACTION_STATEMENT'] = "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'private-runtime-secret';";
    $report = $inventory->inspect($rows);
    $entry = aeatReconTriggerByName($report, $rows[0]['TRIGGER_NAME']);
    aeatReconSame('DEFINITION_REVIEW', $entry['status']);
    aeatReconSame(false, $report['static_definitions_match']);
    aeatReconTrue(!str_contains(json_encode($report, JSON_THROW_ON_ERROR), 'private-runtime-secret'), 'Body leaked');
});

$test('matching body on the wrong table is a metadata mismatch', static function () use ($inventory, $canonicalRows): void {
    $rows = $canonicalRows;
    $rows[0]['EVENT_OBJECT_TABLE'] = 'factura';
    $report = $inventory->inspect($rows);
    aeatReconSame('METADATA_MISMATCH', aeatReconTriggerByName($report, $rows[0]['TRIGGER_NAME'])['status']);
    aeatReconSame(false, $report['static_definitions_match']);
});

$test('unreadable trigger body remains unverified', static function () use ($inventory, $canonicalRows): void {
    $rows = $canonicalRows;
    $rows[0]['ACTION_STATEMENT'] = null;
    $report = $inventory->inspect($rows);
    aeatReconSame('DEFINITION_REVIEW', aeatReconTriggerByName($report, $rows[0]['TRIGGER_NAME'])['status']);
    aeatReconSame(false, $report['static_definitions_match']);
});

$test('unknown actual trigger names are counted without being exposed', static function () use ($inventory, $canonicalRows): void {
    $rows = $canonicalRows;
    $rows[] = [
        'TRIGGER_NAME' => 'private-customer@example.test', 'ACTION_STATEMENT' => 'private-body-secret',
        'EVENT_OBJECT_TABLE' => 'private-table-secret', 'ACTION_TIMING' => 'BEFORE', 'EVENT_MANIPULATION' => 'DELETE',
    ];
    $report = $inventory->inspect($rows);
    aeatReconSame(1, $report['unknown_actual_count']);
    aeatReconSame(false, $report['static_definitions_match']);
    $json = json_encode($report, JSON_THROW_ON_ERROR);
    foreach (['private-customer@example.test', 'private-body-secret', 'private-table-secret'] as $secret) {
        aeatReconTrue(!str_contains($json, $secret), 'Untrusted metadata leaked');
    }
});

$test('duplicate actual trigger rows cannot pass', static function () use ($inventory, $canonicalRows): void {
    $rows = $canonicalRows;
    $rows[] = $rows[0];
    $report = $inventory->inspect($rows);
    aeatReconSame('DUPLICATE_ACTUAL', aeatReconTriggerByName($report, $rows[0]['TRIGGER_NAME'])['status']);
    aeatReconSame(false, $report['static_definitions_match']);
});

$test('formatting outside quoted literals does not change a simple definition', static function (): void {
    aeatReconWithFixture(static function (string $root): void {
        $row = aeatReconSyntheticTrigger($root);
        $row['ACTION_STATEMENT'] = " SIGNAL   SQLSTATE '45000' SET\n MESSAGE_TEXT  = 'Keep  Case' ; ";
        $report = (new MigrationTriggerInventory($root))->inspect([$row]);
        aeatReconSame(1, $report['expected_count']);
        aeatReconSame(true, $report['source_complete']);
        aeatReconSame(true, $report['static_definitions_match']);
    });
});

$test('two literal spaces cannot be collapsed into one', static function (): void {
    aeatReconWithFixture(static function (string $root): void {
        $row = aeatReconSyntheticTrigger($root);
        $row['ACTION_STATEMENT'] = str_replace('Keep  Case', 'Keep Case', $row['ACTION_STATEMENT']);
        $report = (new MigrationTriggerInventory($root))->inspect([$row]);
        aeatReconSame('DEFINITION_REVIEW', $report['triggers'][0]['status']);
        aeatReconSame(false, $report['static_definitions_match']);
    });
});

$test('literal character case cannot be normalized away', static function (): void {
    aeatReconWithFixture(static function (string $root): void {
        $row = aeatReconSyntheticTrigger($root);
        $row['ACTION_STATEMENT'] = str_replace('Keep  Case', 'keep  Case', $row['ACTION_STATEMENT']);
        $report = (new MigrationTriggerInventory($root))->inspect([$row]);
        aeatReconSame('DEFINITION_REVIEW', $report['triggers'][0]['status']);
        aeatReconSame(false, $report['static_definitions_match']);
    });
});

$test('number-token separation cannot be normalized into the source expression', static function (): void {
    aeatReconWithFixture(static function (string $root): void {
        $row = aeatReconSyntheticTrigger($root);
        file_put_contents($root . '/migrations/2026_01_01_000001_trigger.sql',
            "CREATE TRIGGER trg_sif_declaration_no_update BEFORE UPDATE ON sif_declaration "
            . "FOR EACH ROW SET @value = 1e1;\n");
        $row['ACTION_STATEMENT'] = 'SET @value = 1 e1';
        $report = (new MigrationTriggerInventory($root))->inspect([$row]);
        aeatReconSame('DEFINITION_REVIEW', $report['triggers'][0]['status']);
        aeatReconSame(false, $report['static_definitions_match']);
    });
});

$test('executable MySQL comments are reviewed rather than discarded', static function (): void {
    aeatReconWithFixture(static function (string $root): void {
        $row = aeatReconSyntheticTrigger($root);
        $row['ACTION_STATEMENT'] = '/*!50000 ' . $row['ACTION_STATEMENT'] . ' */';
        $report = (new MigrationTriggerInventory($root))->inspect([$row]);
        aeatReconSame('DEFINITION_REVIEW', $report['triggers'][0]['status']);
        aeatReconSame(false, $report['static_definitions_match']);
    });
});

$test('a later DROP removes an earlier static trigger definition', static function (): void {
    aeatReconWithFixture(static function (string $root): void {
        aeatReconSyntheticTrigger($root);
        file_put_contents($root . '/migrations/2026_01_02_000001_drop.sql',
            "DROP TRIGGER IF EXISTS trg_sif_declaration_no_update;\n");
        $report = (new MigrationTriggerInventory($root))->expected();
        aeatReconSame(0, $report['expected_count']);
        aeatReconSame(false, $report['source_complete']); // Empty inventory is never a positive readiness signal.
    });
});

$test('dynamic trigger DDL is flagged as source review, never interpreted as execution', static function (): void {
    aeatReconWithFixture(static function (string $root): void {
        aeatReconSyntheticTrigger($root);
        file_put_contents($root . '/migrations/2026_01_02_000001_dynamic.sql',
            "SET @sql = 'DROP TRIGGER trg_sif_declaration_no_update';\nPREPARE dyn FROM @sql;\nEXECUTE dyn;\n");
        $report = (new MigrationTriggerInventory($root))->expected();
        aeatReconSame(false, $report['source_complete']);
        aeatReconSame(1, $report['expected_count']);
    });
});

$test('an unfinished trigger source cannot produce a complete inventory', static function (): void {
    aeatReconWithFixture(static function (string $root): void {
        file_put_contents($root . '/migrations/2026_01_01_000001_bad.sql',
            "CREATE TRIGGER trg_sif_declaration_no_update BEFORE UPDATE ON sif_declaration FOR EACH ROW\n");
        $report = (new MigrationTriggerInventory($root))->expected();
        aeatReconSame(false, $report['source_complete']);
    });
});

$test('unterminated quoted SQL remains source review', static function (): void {
    aeatReconWithFixture(static function (string $root): void {
        file_put_contents($root . '/migrations/2026_01_01_000001_bad.sql',
            "CREATE TRIGGER trg_sif_declaration_no_update BEFORE UPDATE ON sif_declaration FOR EACH ROW "
            . "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'unterminated;\n");
        $report = (new MigrationTriggerInventory($root))->expected();
        aeatReconSame(false, $report['source_complete']);
    });
});

$test('inspections leave every canonical SQL byte unchanged', static function () use ($database, $sourceDigestBefore): void {
    aeatReconSame($sourceDigestBefore, aeatReconSourceDigest($database));
});

echo "Migration reconciliation offline: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
