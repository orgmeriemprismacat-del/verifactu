<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\LegacyDivergenceSnapshotInspector;

$uuid = '00000000-0000-4000-8000-000000000001';
$key = str_repeat('a', 64);
$hash = static fn(string $state): string => hash('sha256', json_encode(['F26-1', $state], JSON_THROW_ON_ERROR));
$source = static function () use ($uuid, $key, $hash): array {
    return [
        'scope_complete' => true, 'inventory_mode' => 'FULL', 'detail_version' => 1,
        'summary_contract' => 'UC047_VERSIONED_V1',
        'requested_scope' => ['invoice_uuids' => [$uuid], 'enrollment_ids' => ['5']],
        'sif_invoices' => [['uuid_factura' => $uuid, 'num_visible' => 'F26-1',
            'tipus_factura' => 'F1', 'estat_factura' => 'ISSUED', 'estat_cobrament' => 'PAID',
            'estat_aeat' => 'PENDING', 'total' => '100.00', 'paid_amount' => '100.00',
            'calculated_payment_state' => 'PAID', 'enrollment_count' => 1,
            'economic_scope_simple' => true]],
        'sif_relations' => [['uuid_factura' => $uuid, 'source_type' => 'INSCRIPCIO',
            'source_id' => '5', 'relation_type' => 'ORIGIN', 'line_id' => '1',
            'factura_relacionada' => '8', 'idpag' => '20']],
        'legacy_inscriptions' => [['id' => '5', 'idpag' => '20', 'factura_relacionada' => '8',
            'due_amount' => '100.00', 'paid_amount' => '100.00', 'payment_date' => '2026-10-18',
            // Older notes are history: more than one state is legitimate.
            'summary_markers' => [
                ['uuid_factura' => $uuid, 'num_visible' => 'F26-1', 'estat_cobrament' => 'PENDING'],
                ['uuid_factura' => $uuid, 'num_visible' => 'F26-1', 'estat_cobrament' => 'PARTIAL'],
                ['uuid_factura' => $uuid, 'num_visible' => 'F26-1', 'estat_cobrament' => 'PAID'],
            ]]],
        'web_relations' => [['uuid_factura' => $uuid, 'factura_relacionada' => '8',
            'document_type' => 'INVOICE', 'sync_state' => 'VERIFIED']],
        'web_summary_states' => [['uuid_factura' => $uuid, 'source_type' => 'INSCRIPCIO',
            'source_id' => '5', 'version_no' => '3', 'num_visible' => 'F26-1',
            'estat_cobrament' => 'PAID', 'snapshot_hash' => $hash('PAID'), 'projection_key' => $key]],
        'web_summary_history_latest' => [['uuid_factura' => $uuid, 'source_type' => 'INSCRIPCIO',
            'source_id' => '5', 'version_no' => '3', 'num_visible' => 'F26-1',
            'estat_cobrament' => 'PAID', 'snapshot_hash' => $hash('PAID'), 'projection_key' => $key]],
        'sif_summary_revisions' => [['uuid_factura' => $uuid, 'version_no' => '3',
            'snapshot_hash' => $hash('PAID')]],
        'sif_summary_projections' => [['projection_key' => $key, 'uuid_factura' => $uuid,
            'status' => 'VERIFIED']],
        'sif_summary_projection_items' => [['projection_key' => $key,
            'source_type' => 'INSCRIPCIO', 'source_id' => '5',
            'result' => 'ALREADY_SYNCED', 'last_error_code' => null]],
    ];
};

$cases = [
    'current structured revision ignores multiple historical notes'
        => [static fn(array $s): array => $s, []],
    'WEB state absent and never historically projected is recoverable'
        => [static function(array $s): array { $s['web_summary_states'] = []; $s['web_summary_history_latest'] = []; $s['sif_summary_projections'] = []; return $s; }, ['SUMMARY_VERSIONED_MISSING']],
    'WEB absent with UC-047 RETRY journal is not never-projected'
        => [static function(array $s): array {
            $s['web_summary_states']=[]; $s['web_summary_history_latest']=[];
            $s['sif_summary_projections'][0]['status']='RETRY'; return $s;
        }, ['SUMMARY_VERSIONED_PROJECTION_NOT_VERIFIED']],
    'WEB absent with UC-047 REVIEW_REQUIRED journal is not never-projected'
        => [static function(array $s): array {
            $s['web_summary_states']=[]; $s['web_summary_history_latest']=[];
            $s['sif_summary_projections'][0]['status']='REVIEW_REQUIRED'; return $s;
        }, ['SUMMARY_VERSIONED_PROJECTION_NOT_VERIFIED']],
    'WEB current and history lost but VERIFIED SIF journal remains blocks recovery'
        => [static function(array $s): array { $s['web_summary_states'] = []; $s['web_summary_history_latest'] = []; return $s; }, ['SUMMARY_VERSIONED_STATE_LOST']],
    'WEB current missing but history survives is never reprojected blindly'
        => [static function(array $s): array { $s['web_summary_states'] = []; return $s; }, ['SUMMARY_VERSIONED_STATE_LOST']],
    'missing WEB history is corruption not success'
        => [static function(array $s): array { $s['web_summary_history_latest'] = []; return $s; }, ['SUMMARY_VERSIONED_HISTORY_MISSING']],
    'newer SIF revision rejects stale WEB state'
        => [static function(array $s): array { $s['sif_summary_revisions'][0]['version_no'] = '4'; return $s; }, ['SUMMARY_VERSIONED_STALE']],
    'WEB revision ahead of SIF is invalid'
        => [static function(array $s): array { $s['sif_summary_revisions'][0]['version_no'] = '2'; return $s; }, ['SUMMARY_VERSIONED_REVISION_CONFLICT']],
    'SIF cursor without the observed invoice state is stale'
        => [static function(array $s): array { $s['sif_summary_revisions'][0]['snapshot_hash'] = str_repeat('b', 64); return $s; }, ['SUMMARY_VERSIONED_SIF_CURSOR_STALE']],
    'WEB row amount-state hash cannot be forged'
        => [static function(array $s): array { $s['web_summary_states'][0]['snapshot_hash'] = str_repeat('b', 64); return $s; }, ['SUMMARY_VERSIONED_CORRUPT']],
    'history must correspond to the current revision'
        => [static function(array $s): array { $s['web_summary_history_latest'][0]['version_no'] = '2'; return $s; }, ['SUMMARY_VERSIONED_HISTORY_CONFLICT']],
    'missing SIF cursor is not current state proof'
        => [static function(array $s): array { $s['sif_summary_revisions'] = []; return $s; }, ['SUMMARY_VERSIONED_SIF_CURSOR_MISSING']],
    'missing SIF VERIFIED journal is not current state proof'
        => [static function(array $s): array { $s['sif_summary_projections'] = []; return $s; }, ['SUMMARY_VERSIONED_PROJECTION_MISSING']],
    'unacknowledged UC047 projection is not VERIFIED'
        => [static function(array $s): array { $s['sif_summary_projections'][0]['status'] = 'RETRY'; return $s; }, ['SUMMARY_VERSIONED_PROJECTION_NOT_VERIFIED']],
    'foreign journal invoice cannot attest the WEB projection'
        => [static function(array $s): array { $s['sif_summary_projections'][0]['uuid_factura'] = '00000000-0000-4000-8000-000000000002'; return $s; }, ['SUMMARY_VERSIONED_PROJECTION_MISSING']],
    'corrupt projection key is rejected'
        => [static function(array $s): array { $s['web_summary_states'][0]['projection_key'] = 'bad'; return $s; }, ['SUMMARY_VERSIONED_PROJECTION_CORRUPT']],
    'SIF journal without enrollment checkpoint cannot close item'
        => [static function(array $s): array { $s['sif_summary_projection_items'] = []; return $s; },
            ['SUMMARY_VERSIONED_PROJECTION_ITEM_MISSING']],
    'SIF journal enrollment checkpoint in RETRY cannot close item'
        => [static function(array $s): array { $s['sif_summary_projection_items'][0]['result'] = 'RETRY'; return $s; },
            ['SUMMARY_VERSIONED_PROJECTION_ITEM_NOT_VERIFIED']],
    'duplicate current state is not resolved'
        => [static function(array $s): array { $s['web_summary_states'][] = $s['web_summary_states'][0]; return $s; }, ['SUMMARY_VERSIONED_AMBIGUOUS']],
    'unrecognized evidence contract fails closed'
        => [static function(array $s): array { $s['summary_contract'] = 'UNSUPPORTED'; return $s; }, ['SUMMARY_EVIDENCE_CONTRACT_UNSUPPORTED']],
    'historical-only fixture remains historical'
        => [static function(array $s): array { unset($s['summary_contract']); return $s; }, ['SUMMARY_MARKER_DUPLICATE']],
];
$inspector = new LegacyDivergenceSnapshotInspector();
$pass = $fail = 0;
foreach ($cases as $name => [$mutate, $expected]) {
    try {
        $snapshot = $mutate($source());
        $copy = serialize($snapshot);
        $out = $inspector->inspect($snapshot);
        $item = $out['items'][0] ?? null;
        $codes = $item['comparison_codes'] ?? [];
        sort($codes, SORT_STRING);
        $expectedSorted = $expected;
        sort($expectedSorted, SORT_STRING);
        $correct = $codes === $expectedSorted
            && ($item['checks_complete'] ?? false) === ($expected === [])
            && ($out['uc053_complete'] ?? null) === false
            && ($out['writes_any_database'] ?? null) === false
            && serialize($snapshot) === $copy;
        if (!$correct) {
            throw new RuntimeException(json_encode(['expected' => $expectedSorted, 'actual' => $codes]));
        }
        $pass++;
        echo "PASS {$name}\n";
    } catch (Throwable $error) {
        $fail++;
        echo "FAIL {$name}: {$error->getMessage()}\n";
    }
}
echo "UC053_VERSIONED_SUMMARY: {$pass} PASS / {$fail} FAIL; pure fixture only, no DB\n";
exit($fail === 0 ? 0 : 1);
