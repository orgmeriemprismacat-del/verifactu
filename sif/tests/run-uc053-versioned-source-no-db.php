<?php
declare(strict_types=1);

// Reuse the same real PDO classes and already proven SQL doubles; no MySQL.
require __DIR__ . '/run-uc053-pdo-boundaries-no-db.php';

use Prisma\Sif\Service\LegacyDivergenceSnapshotInspector;
use Prisma\Sif\Service\PdoLegacyDivergenceSource;

$summaryKey = str_repeat('a', 64);
$summaryHash = hash('sha256', json_encode(['F26-1', 'PENDING'], JSON_THROW_ON_ERROR));
$journalStatus = 'VERIFIED';
$stateVisible = true;
$historyVisible = true;
$webSchema = true;
$sifSchema = true;
$sifOmittedTable = null;
$versionEngine = 'InnoDB';
$versionStateRows = 1;
$journalItemVisible = true;
$journalItemResult = 'UPDATED';

$sifVersioned = static function(string $sql, array $args) use (
    $sifHandler, $sifTables, $meta, $u, $summaryKey, $summaryHash,
    &$journalStatus, &$sifSchema, &$versionEngine, &$sifOmittedTable,
    &$journalItemVisible, &$journalItemResult
): array {
    if (str_contains($sql, 'information_schema')) {
        $tables = $sifSchema
            ? array_merge($sifTables, ['sif_legacy_summary_revision', 'sif_legacy_summary_projection',
                'sif_legacy_summary_projection_item', 'sif_legacy_summary_projection_event'])
            : $sifTables;
        if ($sifOmittedTable !== null) $tables = array_values(array_diff($tables, [$sifOmittedTable]));
        return array_map(static fn(string $t): array =>
            ['TABLE_NAME' => $t, 'ENGINE' => str_starts_with($t, 'sif_legacy_summary_') ? $versionEngine : 'InnoDB'],
            array_values(array_intersect($args, $tables)));
    }
    if (str_contains($sql, 'FROM sif_legacy_summary_revision')) {
        return [['UUID_FACTURA' => $u, 'VERSION_NO' => '1', 'SNAPSHOT_HASH' => $summaryHash]];
    }
    if (str_contains($sql, 'FROM sif_legacy_summary_projection_item')) {
        return $journalItemVisible ? [['PROJECTION_KEY' => $summaryKey,
            'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '5',
            'RESULT' => $journalItemResult, 'LAST_ERROR_CODE' => null]] : [];
    }
    if (str_contains($sql, 'FROM sif_legacy_summary_projection')) {
        return $journalStatus === 'NONE' ? [] :
            [['PROJECTION_KEY' => $summaryKey, 'UUID_FACTURA' => $u, 'STATUS' => $journalStatus]];
    }
    return $sifHandler($sql, $args);
};
$webVersioned = static function(string $sql, array $args) use (
    $webHandler, $meta, $u, $summaryKey, $summaryHash, &$stateVisible,
    &$historyVisible, &$webSchema, &$versionEngine, &$versionStateRows
): array {
    if (str_contains($sql, 'information_schema')) {
        $tables = $webSchema
            ? ['inscripcions', 'fact_rels', 'sif_legacy_summary_state', 'sif_legacy_summary_history']
            : ['inscripcions', 'fact_rels'];
        return array_map(static fn(string $t): array =>
            ['TABLE_NAME' => $t, 'ENGINE' => str_starts_with($t, 'sif_legacy_summary_') ? $versionEngine : 'InnoDB'],
            array_values(array_intersect($args, $tables)));
    }
    if (str_contains($sql, 'FROM sif_legacy_summary_state')) {
        if (!$stateVisible) return [];
        return array_fill(0, $versionStateRows, [
            'UUID_FACTURA' => $u, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '5',
            'VERSION_NO' => '1', 'NUM_VISIBLE' => 'F26-1', 'ESTAT_COBRAMENT' => 'PENDING',
            'SNAPSHOT_HASH' => $summaryHash, 'PROJECTION_KEY' => $summaryKey
        ]);
    }
    if (str_contains($sql, 'FROM sif_legacy_summary_history')) {
        if (!$historyVisible) return [];
        return [['UUID_FACTURA' => $u, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '5',
            'VERSION_NO' => '1', 'NUM_VISIBLE' => 'F26-1', 'ESTAT_COBRAMENT' => 'PENDING',
            'SNAPSHOT_HASH' => $summaryHash, 'PROJECTION_KEY' => $summaryKey]];
    }
    return $webHandler($sql, $args);
};
$make = static fn(): array => [new Uc053Pdo($sifVersioned), new Uc053Pdo($webVersioned)];
$inspect = static function() use ($make, $scope): array {
    [$sif, $web] = $make();
    $snapshot = (new PdoLegacyDivergenceSource($sif, $web))->read($scope);
    return [$snapshot, $sif, $web,
        (new LegacyDivergenceSnapshotInspector())->inspect($snapshot['snapshot'])];
};
[$observation, $sifReader, $webReader, $result] = $inspect();
$check($observation['snapshot']['summary_contract'] === 'UC047_VERSIONED_V1',
    'fully installed UC-047 schema selects versioned summary');
$check($result['items'][0]['checks_complete'] === true && $result['items'][0]['comparison_codes'] === [],
    'verified current WEB state, history, SIF cursor and journal reconcile');
$check(count($observation['snapshot']['web_summary_states']) === 1
    && count($observation['snapshot']['web_summary_history_latest']) === 1
    && count($observation['snapshot']['sif_summary_revisions']) === 1
    && count($observation['snapshot']['sif_summary_projections']) === 1
    && count($observation['snapshot']['sif_summary_projection_items']) === 1,
    'reader exposes bounded, cross-checked current and history evidence');
$check($sifReader->commits === 1 && $webReader->commits === 1
    && !$sifReader->active && !$webReader->active,
    'both source transactions have committed their readonly snapshots');
$writeQueries = array_filter(array_merge($sifReader->log, $webReader->log),
    static fn(array $line): bool => preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP)/i', $line[0]) === 1);
$check($writeQueries === [], 'versioned snapshot cannot mutate SIF or WEB');
$journalItemVisible = false;
[$observation, $sifReader, $webReader, $result] = $inspect();
$check(in_array('SUMMARY_VERSIONED_PROJECTION_ITEM_MISSING', $result['items'][0]['comparison_codes'], true),
    'journal header VERIFIED without this enrollment checkpoint is not enough');
$journalItemVisible = true;
$journalItemResult = 'RETRY';
[$observation, $sifReader, $webReader, $result] = $inspect();
$check(in_array('SUMMARY_VERSIONED_PROJECTION_ITEM_NOT_VERIFIED', $result['items'][0]['comparison_codes'], true),
    'journal enrollment checkpoint still RETRY cannot close a divergence');
$journalItemResult = 'UPDATED';
$journalStatus = 'RETRY';
[$observation, $sifReader, $webReader, $result] = $inspect();
$check(in_array('SUMMARY_VERSIONED_PROJECTION_NOT_VERIFIED', $result['items'][0]['comparison_codes'], true)
    && $result['items'][0]['checks_complete'] === false,
    'unacknowledged UC-047 journal cannot close divergence');
$journalStatus = 'VERIFIED';

$stateVisible = false;
[$observation, $sifReader, $webReader, $result] = $inspect();
$check(in_array('SUMMARY_VERSIONED_STATE_LOST', $result['items'][0]['comparison_codes'], true),
    'lost WEB current state with existing history blocks unsafe fallback');
$historyVisible = false;
[$observation, $sifReader, $webReader, $result] = $inspect();
$check($result['items'][0]['comparison_codes'] === ['SUMMARY_VERSIONED_STATE_LOST'],
    'previously VERIFIED SIF journal prevents an unsafe reproject after WEB data loss');
$journalStatus = 'RETRY';
[$observation, $sifReader, $webReader, $result] = $inspect();
$check($result['items'][0]['comparison_codes'] === ['SUMMARY_VERSIONED_PROJECTION_NOT_VERIFIED'],
    'previously RETRY SIF journal blocks a second UC-053 projection after WEB loss');
$journalStatus = 'REVIEW_REQUIRED';
[$observation, $sifReader, $webReader, $result] = $inspect();
$check($result['items'][0]['comparison_codes'] === ['SUMMARY_VERSIONED_PROJECTION_NOT_VERIFIED'],
    'previously REVIEW_REQUIRED SIF journal requires UC-047 review rather than blind recovery');
$journalStatus = 'NONE';
[$observation, $sifReader, $webReader, $result] = $inspect();
$check($result['items'][0]['comparison_codes'] === ['SUMMARY_VERSIONED_MISSING']
    && $result['items'][0]['checks_complete'] === false,
    'never-projected WEB state can be recovered by UC-047 only');
$historyVisible = true;
$stateVisible = true;
$journalStatus = 'VERIFIED';

$webSchema = false;
[$sif, $web] = $make();
$reject(fn() => (new PdoLegacyDivergenceSource($sif, $web))->read($scope),
    'SIF installed but WEB summary tables missing fails closed');
$check(!$sif->active && !$web->active, 'partial schema never opens source transactions');
$webSchema = true;
$sifSchema = false;
[$sif, $web] = $make();
$reject(fn() => (new PdoLegacyDivergenceSource($sif, $web))->read($scope),
    'WEB installed but SIF cursor or journal missing fails closed');
$sifSchema = true;
foreach (['sif_legacy_summary_projection_item', 'sif_legacy_summary_projection_event'] as $missingJournalTable) {
    $sifOmittedTable = $missingJournalTable;
    [$sif, $web] = $make();
    $reject(fn() => (new PdoLegacyDivergenceSource($sif, $web))->read($scope),
        'missing UC-047 SIF journal table ' . $missingJournalTable . ' fails closed');
    $check(!$sif->active && !$web->active,
        'partial UC-047 SIF journal does not start source transactions: ' . $missingJournalTable);
}
$sifOmittedTable = null;
$versionEngine = 'MyISAM';
[$sif, $web] = $make();
$reject(fn() => (new PdoLegacyDivergenceSource($sif, $web))->read($scope),
    'nontransactional UC-047 projection is forbidden');
$versionEngine = 'InnoDB';
$versionStateRows = 5001;
[$sif, $web] = $make();
$reject(fn() => (new PdoLegacyDivergenceSource($sif, $web))->read($scope),
    'truncated WEB projection scope refuses to claim completeness');
$check($sif->rollbacks === 1 && $web->rollbacks === 1,
    'oversized WEB projection rolls back both read-only transactions');
echo "UC053_VERSIONED_SOURCE: PDO-doubles PASS; no MySQL, hosting or cross-server atomicity verified\n";
