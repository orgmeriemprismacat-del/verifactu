<?php
/**
 * Static contract test: must not contact MySQL or modify databases.
 * Run from repository root: php intranet/tests/check-intra-greenfield-contract-2026-10-11.php
 */
declare(strict_types=1);

$directory = dirname(__DIR__) . '/database/schema-next';
$schemas = [
    'intra_dev' => $directory . '/intra_dev_greenfield_2026-10-10.sql',
    'intra_pre' => $directory . '/intra_pre_greenfield_2026-10-10.sql',
];

$errors = [];
$normalized = [];
foreach ($schemas as $db => $path) {
    $sql = @file_get_contents($path);
    if (!is_string($sql) || $sql === '') {
        $errors[] = "$db: cannot read schema file $path";
        continue;
    }

    preg_match_all('/^CREATE TABLE `([^`]+)`/m', $sql, $tableMatches);
    $tables = $tableMatches[1];
    $retired = ['apartats_', 'calendari_moduls', 'model_calendaris'];
    if (count($tables) !== 15 || count(array_unique($tables)) !== 15) {
        $errors[] = "$db: expected 15 distinct CREATE TABLE statements";
    }
    foreach ($retired as $table) {
        if (in_array($table, $tables, true)) {
            $errors[] = "$db: retired table $table is still created";
        }
    }
    foreach (['motiu_canvi', 'intra_apartat_permission', 'intra_user_role',
              'intra_role_permission', 'intra_sif_action_journal'] as $table) {
        if (!in_array($table, $tables, true)) {
            $errors[] = "$db: expected table $table missing";
        }
    }

    preg_match_all('/^USE `([^`]+)`;/m', $sql, $uses);
    if ($uses[1] !== [$db]) {
        $errors[] = "$db: incorrect or repeated USE clause";
    }
    preg_match_all('/ENGINE=InnoDB\b/', $sql, $engineMatches);
    if (count($engineMatches[0]) !== 15 || preg_match('/ENGINE=MyISAM/i', $sql)) {
        $errors[] = "$db: expected 15 InnoDB engines";
    }
    if (preg_match('/COLLATE\s*=?\s*latin1_|DEFAULT CHARSET=latin1|CHARACTER SET latin1/i', $sql)) {
        $errors[] = "$db: invalid legacy charset or collation";
    }

    foreach (['SIF_UUID_EVENT', 'ID_INSC_DESTI', 'ACTOR_ID', 'CORRELATION_ID',
              'REASON_CODE', 'OCCURRED_AT', 'uq_motiu_canvi_sif_event',
              'idx_motiu_canvi_insc_occurred'] as $term) {
        if (strpos($sql, $term) === false) {
            $errors[] = "$db: missing course-change traceability component $term";
        }
    }
    if (preg_match('/^\s*(DROP\s+TABLE|TRUNCATE|INSERT\s+INTO|UPDATE\s+\w+|DELETE\s+FROM)\b/im', $sql)) {
        $errors[] = "$db: destructive or data-modifying statement";
    }
    preg_match_all('/\bFOREIGN KEY \(/i', $sql, $fkMatches);
    preg_match_all('/\bCHECK\s*\(/i', $sql, $checkMatches);
    if (count($fkMatches[0]) !== 7 || count($checkMatches[0]) !== 3) {
        $errors[] = "$db: expected 7 FK and 3 CHECK constraints";
    }
    $normalized[$db] = str_replace(
        ['intra_dev', 'intra_pre'],
        ['TARGET', 'TARGET'],
        $sql
    );
}

if (count($normalized) === 2 && $normalized['intra_dev'] !== $normalized['intra_pre']) {
    $errors[] = 'DEV/PRE schema drift beyond the target database name';
}

if ($errors !== []) {
    fwrite(STDERR, "FAIL: INTRA GREENFIELD CONTRACT\n" . implode("\n", $errors) . "\n");
    exit(1);
}
echo "PASS: 15 tables, no retired calendars, UUID SIF reason fields, 7 FK, 3 CHECK, charset, DEV/PRE parity\n";
