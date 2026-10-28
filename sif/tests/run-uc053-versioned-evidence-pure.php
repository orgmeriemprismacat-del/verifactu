<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\LegacyVersionedSummaryEvidence;

// Executes the real pure class, not a stub; no DB, network or config.
$uuid = '00000000-0000-4000-8000-000000000001';
$key = str_repeat('a', 64);
$hash = hash('sha256', json_encode(['F26-1', 'PAID'], JSON_THROW_ON_ERROR));
$state = ['uuid_factura' => $uuid, 'source_type' => 'INSCRIPCIO', 'source_id' => '5',
    'version_no' => '3', 'num_visible' => 'F26-1', 'estat_cobrament' => 'PAID',
    'snapshot_hash' => $hash, 'projection_key' => $key];
$base = [
    'web_summary_states' => [$state], 'web_summary_history_latest' => [$state],
    'sif_summary_revisions' => [['uuid_factura' => $uuid, 'version_no' => '3',
        'snapshot_hash' => $hash]],
    'sif_summary_projections' => [['uuid_factura' => $uuid,
        'projection_key' => $key, 'status' => 'VERIFIED']],
    'sif_summary_projection_items' => [['projection_key' => $key,
        'source_type' => 'INSCRIPCIO', 'source_id' => '5',
        'result' => 'UPDATED', 'last_error_code' => null]],
];
$invoice = ['num_visible' => 'F26-1', 'estat_cobrament' => 'PAID'];
$cases = [
    ['current verified', $base, []],
    ['never projected', array_replace($base,
        ['web_summary_states' => [], 'web_summary_history_latest' => [],
         'sif_summary_projections' => []]), ['SUMMARY_VERSIONED_MISSING']],
    ['WEB never wrote state but UC-047 RETRY journal exists', array_replace($base,
        ['web_summary_states'=>[], 'web_summary_history_latest'=>[],
         'sif_summary_projections'=>[['uuid_factura'=>$uuid,
            'projection_key'=>$key,'status'=>'RETRY']]]),
        ['SUMMARY_VERSIONED_PROJECTION_NOT_VERIFIED']],
    ['WEB never wrote state but UC-047 REVIEW_REQUIRED exists', array_replace($base,
        ['web_summary_states'=>[], 'web_summary_history_latest'=>[],
         'sif_summary_projections'=>[['uuid_factura'=>$uuid,
            'projection_key'=>$key,'status'=>'REVIEW_REQUIRED']]]),
        ['SUMMARY_VERSIONED_PROJECTION_NOT_VERIFIED']],
    ['WEB never wrote state but UC-047 PENDING exists', array_replace($base,
        ['web_summary_states'=>[], 'web_summary_history_latest'=>[],
         'sif_summary_projections'=>[['uuid_factura'=>$uuid,
            'projection_key'=>$key,'status'=>'PENDING']]]),
        ['SUMMARY_VERSIONED_PROJECTION_NOT_VERIFIED']],
    ['WEB data lost but SIF verified journal survives', array_replace($base,
        ['web_summary_states' => [], 'web_summary_history_latest' => []]),
        ['SUMMARY_VERSIONED_STATE_LOST']],
    ['state lost', array_replace($base, ['web_summary_states' => []]),
        ['SUMMARY_VERSIONED_STATE_LOST']],
    ['history lost', array_replace($base, ['web_summary_history_latest' => []]),
        ['SUMMARY_VERSIONED_HISTORY_MISSING']],
    ['cursor lost', array_replace($base, ['sif_summary_revisions' => []]),
        ['SUMMARY_VERSIONED_SIF_CURSOR_MISSING']],
    ['journal lost', array_replace($base, ['sif_summary_projections' => []]),
        ['SUMMARY_VERSIONED_PROJECTION_MISSING']],
    ['journal pending', array_replace($base,
        ['sif_summary_projections' => [['uuid_factura' => $uuid,
            'projection_key' => $key, 'status' => 'RETRY']]]),
        ['SUMMARY_VERSIONED_PROJECTION_NOT_VERIFIED']],
    ['missing per-enrollment checkpoint', array_replace($base,
        ['sif_summary_projection_items' => []]), ['SUMMARY_VERSIONED_PROJECTION_ITEM_MISSING']],
    ['checkpoint for a different enrollment', array_replace($base,
        ['sif_summary_projection_items' => [['projection_key' => $key,
            'source_type' => 'INSCRIPCIO', 'source_id' => '6',
            'result' => 'UPDATED', 'last_error_code' => null]]]),
        ['SUMMARY_VERSIONED_PROJECTION_ITEM_MISSING']],
    ['per-enrollment checkpoint RETRY', array_replace($base,
        ['sif_summary_projection_items' => [['projection_key' => $key,
            'source_type' => 'INSCRIPCIO', 'source_id' => '5',
            'result' => 'RETRY', 'last_error_code' => null]]]),
        ['SUMMARY_VERSIONED_PROJECTION_ITEM_NOT_VERIFIED']],
    ['boolean checkpoint cannot claim UPDATED', array_replace($base,
        ['sif_summary_projection_items' => [['projection_key' => $key,
            'source_type' => 'INSCRIPCIO', 'source_id' => '5',
            'result' => true, 'last_error_code' => null]]]),
        ['SUMMARY_VERSIONED_PROJECTION_ITEM_NOT_VERIFIED']],
    ['per-enrollment checkpoint has error', array_replace($base,
        ['sif_summary_projection_items' => [['projection_key' => $key,
            'source_type' => 'INSCRIPCIO', 'source_id' => '5',
            'result' => 'UPDATED', 'last_error_code' => 'FAILED']]]),
        ['SUMMARY_VERSIONED_PROJECTION_ITEM_NOT_VERIFIED']],
    ['duplicate per-enrollment checkpoint', array_replace($base,
        ['sif_summary_projection_items' => array_merge(
            $base['sif_summary_projection_items'], $base['sif_summary_projection_items'])]),
        ['SUMMARY_VERSIONED_AMBIGUOUS']],
    ['duplicate current state', array_replace($base, ['web_summary_states' => [$state, $state]]),
        ['SUMMARY_VERSIONED_AMBIGUOUS']],
    ['stale revision', array_replace($base, ['sif_summary_revisions' =>
        [['uuid_factura' => $uuid, 'version_no' => '4', 'snapshot_hash' => $hash]]]),
        ['SUMMARY_VERSIONED_STALE']],
    ['future revision', array_replace($base, ['sif_summary_revisions' =>
        [['uuid_factura' => $uuid, 'version_no' => '2', 'snapshot_hash' => $hash]]]),
        ['SUMMARY_VERSIONED_REVISION_CONFLICT']],
    ['history revision differs', array_replace($base,
        ['web_summary_history_latest' => [array_replace($state, ['version_no' => '2'])]]),
        ['SUMMARY_VERSIONED_HISTORY_CONFLICT']],
    ['corrupt WEB hash', array_replace($base,
        ['web_summary_states' => [array_replace($state, ['snapshot_hash' => str_repeat('b', 64)])]]),
        ['SUMMARY_VERSIONED_CORRUPT']],
    ['corrupt projection key', array_replace($base,
        ['web_summary_states' => [array_replace($state, ['projection_key' => 'bad'])]]),
        ['SUMMARY_VERSIONED_PROJECTION_CORRUPT']],
    ['SIF cursor stale', array_replace($base, ['sif_summary_revisions' =>
        [['uuid_factura' => $uuid, 'version_no' => '3', 'snapshot_hash' => str_repeat('b', 64)]]]),
        ['SUMMARY_VERSIONED_SIF_CURSOR_STALE']],
    ['foreign SIF journal', array_replace($base, ['sif_summary_projections' =>
        [['uuid_factura' => '00000000-0000-4000-8000-000000000002',
          'projection_key' => $key, 'status' => 'VERIFIED']]]),
        ['SUMMARY_VERSIONED_PROJECTION_MISSING']],
];
$pass = $fail = 0;
foreach ($cases as [$name, $capture, $expected]) {
    try {
        $unchanged = serialize($capture);
        $actual = (new LegacyVersionedSummaryEvidence())->classify($capture, $invoice, $uuid, '5');
        if ($actual !== $expected || serialize($capture) !== $unchanged) {
            throw new RuntimeException('Classification or immutability changed');
        }
        $pass++;
        echo "PASS {$name}\n";
    } catch (Throwable $e) {
        $fail++;
        echo "FAIL {$name}: {$e->getMessage()}\n";
    }
}
echo "UC053_VERSIONED_EVIDENCE_PURE: {$pass} PASS / {$fail} FAIL (no database)\n";
exit($fail === 0 && $pass === count($cases) ? 0 : 1);
