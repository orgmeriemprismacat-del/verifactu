<?php

declare(strict_types=1);

// All runtime services, gateways, repositories and classifiers are real.
// Only PDO/statement storage is simulated; this is not a MySQL or hosting test.
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Uc053CanonicalPdo.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\LegacyReconciliationComparisonService;
use Prisma\Sif\Service\LegacyReconciliationEvidence;
use Prisma\Sif\Service\LegacyReconciliationWorkflow;

$pass = $fail = 0;
$check = static function (bool $value, string $message) use (&$pass, &$fail): void {
    $value ? $pass++ : $fail++;
    echo ($value ? 'PASS ' : 'FAIL ') . $message . PHP_EOL;
};
$scenario = static function (string $name, callable $test) use ($check): void {
    try { $test(); }
    catch (Throwable $error) { $check(false, $name . ': ' . $error::class . ' ' . $error->getMessage()); }
};
$reject = static function (callable $call, string $message) use ($check): void {
    try { $call(); $check(false, $message); }
    catch (SifException $error) { $check(in_array($error->getCode(), [403, 404, 409], true), $message); }
};
$context = ['actor_id' => 'audit-operator', 'request_id' => 'uc053-v3-request', 'correlation_id' => 'uc053-v3-case',
    'environment' => 'test', 'reason' => 'SUMMARY_REVIEW', 'channel' => 'CLI', 'roles' => ['OPERATOR'], 'can_reconcile' => true];
$actor = ['actor_id' => 'audit-operator', 'roles' => ['OPERATOR']];
$fixture = static function (?Closure $writer = null): array {
    $sif = new Uc053CanonicalV3Pdo('sif'); $web = new Uc053CanonicalV3Pdo('web');
    return [$sif, $web, new LegacyReconciliationComparisonService($sif, $web),
        new LegacyReconciliationWorkflow($sif, $web, ['OPERATOR'], ['OPERATOR'], 'test', $writer, 'CLI')];
};
$preview = static fn(LegacyReconciliationComparisonService $service): array => $service->compare([101], 'preview-v3', $context, true);
$entry = static fn(array $preview): array => $preview['snapshot']['enrollments'][0];
$missing = static function (Uc053CanonicalV3Pdo $sif, Uc053CanonicalV3Pdo $web): void {
    $web->state = $web->history = []; $sif->projection = $sif->projectionItems = [];
};
$restore = static function (Uc053CanonicalV3Pdo $sif, Uc053CanonicalV3Pdo $web): void {
    $healthySif = new Uc053CanonicalV3Pdo('sif'); $healthyWeb = new Uc053CanonicalV3Pdo('web');
    $sif->revision = $healthySif->revision; $sif->projection = $healthySif->projection; $sif->projectionItems = $healthySif->projectionItems;
    $web->state = $healthyWeb->state; $web->history = $healthyWeb->history;
};
$record = static function (LegacyReconciliationComparisonService $service, string $key = 'record-v3') use ($preview, $context): array {
    $p = $preview($service);
    return $service->compare([101], $key, $context, false, $p['input_hash']);
};
$command = static fn(string $uuid, string $hash, string $key = 'resolve-v3'): array => [
    'action' => 'resolve', 'uuid_item' => $uuid, 'resolution' => 'VERIFY', 'expected_hash' => $hash,
    'command_key' => $key, 'reason' => 'SUMMARY_REVIEW'];
$reorder = static function (mixed $value) use (&$reorder): mixed {
    if (!is_array($value)) return $value;
    foreach ($value as $key => $child) $value[$key] = $reorder($child);
    return array_is_list($value) ? $value : array_reverse($value, true);
};

$scenario('versioned current state', function () use ($fixture, $preview, $entry, $check): void {
    [$sif, $web, $service] = $fixture();
    $web->enrollment['OBSERVACIONS'] = "\xffSECRET NOTES";
    $p = $preview($service); $e = $entry($p);
    $check($p['snapshot']['rule_version'] === 'UC082-ENROLLMENT-3' && ($e['summary']['schema_status'] ?? null) === 'COMPLETE', 'producer emits versioned V3 evidence');
    $check($e['differences'] === [], 'verified UC047 state resolves summary even with unrelated historical notes');
    $check($e['legacy'][0]['OBSERVACIONS'] === [] && !str_contains(json_encode($p, JSON_THROW_ON_ERROR), 'SECRET'), 'historical notes are neither read nor persisted');
    $check(!$sif->inTransaction() && !$web->inTransaction(), 'source snapshots close before gateway terminal');
});
$scenario('false legacy marker', function () use ($fixture, $preview, $entry, $check): void {
    [$sif, $web, $service] = $fixture();
    $web->enrollment['OBSERVACIONS'] = "\nSIF F/26/1 PENDING " . Uc053CanonicalV3Pdo::INVOICE;
    foreach (['state', 'history'] as $field) {
        $web->{$field}[0]['ESTAT_COBRAMENT'] = 'PAID';
        $web->{$field}[0]['SNAPSHOT_HASH'] = hash('sha256', json_encode(['F/26/1', 'PAID'], JSON_THROW_ON_ERROR));
    }
    $check(in_array('SUMMARY_VERSIONED_STATE_CONFLICT', $entry($preview($service))['differences'], true), 'matching legacy marker cannot conceal a conflicting current structured state');
});
$scenario('absent schema', function () use ($fixture, $preview, $entry, $check): void {
    [$sif, $web, $service] = $fixture();
    foreach ([$sif, $web] as $db) foreach (array_keys($db->catalog) as $table) if (str_starts_with($table, 'sif_legacy_summary_')) unset($db->catalog[$table]);
    $web->enrollment['OBSERVACIONS'] = "\nSIF F/26/1 PENDING " . Uc053CanonicalV3Pdo::INVOICE;
    $check(in_array('SUMMARY_VERSIONED_SCHEMA_MISSING', $entry($preview($service))['differences'], true), 'missing UC047 schema is pending even when a legacy marker matches');
});
// The same executable can isolate the reproducible pre-V3 regression on its original runtime.
if (($argv[1] ?? null) === '--baseline-probe') {
    echo json_encode(['pass' => $pass, 'fail' => $fail, 'scope' => 'canonical producer baseline probe; PDO doubles']) . PHP_EOL;
    exit($fail === 0 ? 0 : 1);
}

foreach (['sif_legacy_summary_revision', 'sif_legacy_summary_projection', 'sif_legacy_summary_projection_item',
    'sif_legacy_summary_projection_event', 'sif_legacy_summary_state', 'sif_legacy_summary_history'] as $table) {
    $scenario('partial schema ' . $table, function () use ($fixture, $preview, $entry, $check, $table): void {
        [$sif, $web, $service] = $fixture();
        unset($sif->catalog[$table], $web->catalog[$table]);
        $e = $entry($preview($service));
        $check(in_array('SUMMARY_VERSIONED_SCHEMA_INCOMPLETE', $e['differences'], true), 'missing schema component stays pending: ' . $table);
        $check($e['legacy'][0]['OBSERVACIONS'] === [], 'partial schema does not enable historical notes: ' . $table);
    });
}
$scenario('nontransactional summary', function () use ($fixture, $preview, $entry, $check): void {
    [$sif, $web, $service] = $fixture(); $web->catalog['sif_legacy_summary_state'] = 'MyISAM';
    $check(in_array('SUMMARY_VERSIONED_SCHEMA_INCOMPLETE', $entry($preview($service))['differences'], true), 'nontransactional summary tables stay pending');
});
foreach (['PENDING', 'RETRY', 'REVIEW_REQUIRED'] as $status) {
    $scenario('pending journal ' . $status, function () use ($fixture, $preview, $entry, $check, $status): void {
        [$sif, $web, $service] = $fixture(); $web->state = $web->history = []; $sif->projection[0]['STATUS'] = $status;
        $e = $entry($preview($service));
        $check(in_array('SUMMARY_VERSIONED_PROJECTION_NOT_VERIFIED', $e['differences'], true)
            && !in_array('SYNC_PENDING', $e['differences'], true), 'existing ' . $status . ' journal cannot become a new missing projection');
    });
}
$scenario('per-source proof', function () use ($fixture, $preview, $entry, $check): void {
    [$sif, $web, $service] = $fixture(); $sif->projectionItems = [];
    $check(in_array('SUMMARY_VERSIONED_PROJECTION_ITEM_MISSING', $entry($preview($service))['differences'], true), 'VERIFIED header without enrollment checkpoint cannot close');
    $sif->projectionItems = [['PROJECTION_KEY' => $sif->projection[0]['PROJECTION_KEY'], 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 101, 'RESULT' => 'RETRY', 'LAST_ERROR_CODE' => null]];
    $check(in_array('SUMMARY_VERSIONED_PROJECTION_ITEM_NOT_VERIFIED', $entry($preview($service))['differences'], true), 'nonconfirmed enrollment checkpoint cannot close');
});
$scenario('lost structured state', function () use ($fixture, $preview, $entry, $check): void {
    [$sif, $web, $service] = $fixture(); $web->state = $web->history = [];
    $check(in_array('SUMMARY_VERSIONED_STATE_LOST', $entry($preview($service))['differences'], true), 'VERIFIED SIF journal with missing WEB state is loss, not never-projected');
});
$scenario('DV05 group projection scope', function () use ($fixture, $preview, $entry, $record, $check, $reorder): void {
    [$sif, $web, $service, $workflow] = $fixture();
    $web->state = $web->history = []; $sif->projectionItems = [];
    $payload = json_decode($sif->projection[0]['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
    $payload['relations'][0]['source_id'] = 102; // A has a journal; selected B=101 never had one.
    $key = (new Prisma\Sif\Repository\LegacySummaryProjectionJournal())->key($payload);
    $sif->projection[0]['PROJECTION_KEY'] = $key;
    $sif->projection[0]['PAYLOAD_JSON'] = json_encode($payload, JSON_THROW_ON_ERROR);
    $p = $preview($service);
    $check($entry($p)['summary']['diagnostic_codes'] === ['SYNC_PENDING'], 'DV05: verified projection of A does not imply lost state for never-projected B');
    $sif->projection[0]['PAYLOAD_JSON'] = json_encode($reorder($payload), JSON_THROW_ON_ERROR);
    $check($preview($service)['input_hash'] === $p['input_hash'], 'projection payload JSON key reorder preserves membership proof and V3 hash');
    $run = $record($service, 'group-scope');
    $uuid = $run['items'][0]['UUID_ITEM'];
    $check($workflow->readItemForInvestigation($uuid)['frozen']['entry']['summary']['diagnostic_codes'] === ['SYNC_PENDING'], 'group membership proof survives persisted V3 validation');
    $sif->projectionItems = [['PROJECTION_KEY' => $key, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 101,
        'RESULT' => 'UPDATED', 'LAST_ERROR_CODE' => null]];
    $check($entry($preview($service))['summary']['diagnostic_codes'] === ['SUMMARY_VERSIONED_PROJECTION_SCOPE_UNVERIFIED'],
        'checkpoint for B contradicting a payload containing only A remains pending');
});
foreach (['missing payload', 'payload hash mismatch', 'header payment mismatch', 'future payload', 'duplicated source'] as $fault) {
    $scenario('projection scope ' . $fault, function () use ($fixture, $preview, $entry, $record, $check, $fault): void {
        [$sif, $web, $service, $workflow] = $fixture(); $web->state = $web->history = []; $sif->projectionItems = [];
        $payload = json_decode($sif->projection[0]['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
        if ($fault === 'missing payload') unset($sif->projection[0]['PAYLOAD_JSON']);
        elseif ($fault === 'payload hash mismatch') $sif->projection[0]['PROJECTION_KEY'] = str_repeat('e', 64);
        elseif ($fault === 'header payment mismatch') $sif->projection[0]['UUID_PAYMENT'] = '33333333-3333-4333-8333-333333333333';
        else {
            if ($fault === 'future payload') $payload['opaque_private_data'] = 'PRIVATE SOURCE TEXT';
            else $payload['relations'][] = $payload['relations'][0];
            $sif->projection[0]['PAYLOAD_JSON'] = json_encode($payload, JSON_THROW_ON_ERROR);
            $sif->projection[0]['PROJECTION_KEY'] = (new Prisma\Sif\Repository\LegacySummaryProjectionJournal())->key($payload);
        }
        $p = $preview($service); $e = $entry($p);
        $check($e['summary']['diagnostic_codes'] === ['SUMMARY_VERSIONED_PROJECTION_SCOPE_UNVERIFIED']
            && $e['summary']['sif_summary_projections'][0]['payload'] === null, $fault . ' cannot prove never attempted or leak opaque payload');
        $run = $record($service, 'scope-' . str_replace(' ', '-', $fault));
        $check($workflow->readItemForInvestigation($run['items'][0]['UUID_ITEM'])['item']['difference_code'] === 'SUMMARY_VERSIONED_PROJECTION_SCOPE_UNVERIFIED',
            $fault . ' remains an inspectable pending item');
    });
}
$scenario('producer, frozen inspection and replay', function () use ($fixture, $missing, $restore, $record, $preview, $actor, $command, $check, $reorder): void {
    [$sif, $web, $service, $workflow] = $fixture(); $missing($sif, $web); $run = $record($service);
    $check(count($run['items']) === 1 && $run['items'][0]['DIFFERENCE_CODE'] === 'SYNC_PENDING', 'real producer persists an actionable missing-summary item');
    $again = $record($service);
    $check($again['idempotency_reused'] === true && count($sif->runs) === 1 && count($sif->items) === 1, 'same V3 comparison key reuses one immutable run and item');
    $uuid = $run['items'][0]['UUID_ITEM'];
    $inspection = $workflow->dispatch($actor, ['action' => 'inspect', 'uuid_item' => $uuid]);
    $check($inspection['item']['source_id'] === 101 && $inspection['item']['rule_version'] === 'UC082-ENROLLMENT-3'
        && $inspection['frozen']['entry']['summary']['checks'][0]['codes'] === ['SUMMARY_VERSIONED_MISSING'], 'read-role inspect returns only the validated selected frozen entry');
    foreach ($sif->runs as &$row) $row['SUMMARY_JSON'] = json_encode($reorder(json_decode($row['SUMMARY_JSON'], true)), JSON_THROW_ON_ERROR);
    unset($row);
    $sif->items[$uuid]['DIFFERENCE_JSON'] = json_encode($reorder(json_decode($sif->items[$uuid]['DIFFERENCE_JSON'], true)), JSON_THROW_ON_ERROR);
    $reordered = $workflow->readItemForInvestigation($uuid);
    $check($reordered['item']['item_evidence_hash'] === $inspection['item']['item_evidence_hash'], 'V3 hashes and item anchors tolerate MySQL JSON object-key reorder');
    $restore($sif, $web); $live = $preview($service);
    $payload = $command($uuid, $live['input_hash']); $payload['expected_item_evidence_hash'] = $inspection['item']['item_evidence_hash'];
    $result = $workflow->dispatch($actor, $payload);
    $check($result['status'] === 'RESOLVED' && $sif->commands['resolve-v3']['STATUS'] === 'COMPLETED', 'current structured evidence closes the same frozen item atomically');
    $webReads = count($web->queries);
    $replay = $workflow->dispatch($actor, $payload);
    $check($replay['idempotency_reused'] === true && count($web->queries) === $webReads, 'completed V3 receipt replays with real audit validation and no live WEB read');
    $locks = array_column($sif->queries, 'sql');
    $check(count(array_filter($locks, static fn(string $sql): bool => str_contains($sql, 'sif_legacy_summary_revision') && str_contains($sql, 'FOR UPDATE'))) > 0
        && count(array_filter($locks, static fn(string $sql): bool => str_contains($sql, 'sif_legacy_summary_projection_item') && str_contains($sql, 'FOR UPDATE'))) > 0,
        'final verification requests locks for revision and enrollment proof');
    $terminals = array_values(array_filter($sif->paymentAudit, static fn(array $event): bool => $event['IS_TERMINAL'] === 1));
    $check(end($terminals)['RESULT'] === 'REUSED' && count($sif->audit) === 3, 'canonical UC086 gateway and SIF audit record producer, resolution and replay phases');
    $historyQueries = array_filter($web->queries, static fn(array $q): bool => str_contains($q['sql'], 'FROM sif_legacy_summary_history'));
    $check($historyQueries !== [] && count(array_filter($historyQueries, static fn(array $q): bool => !$q['transaction'])) === 0,
        'final WEB verification also owns one read snapshot across proof queries');
});
$mutations = [
    'false summary diagnosis with rehashed envelope' => static function (array &$entry): void { $entry['summary']['checks'][0]['codes'] = []; },
    'different detail source with rehashed envelope' => static function (array &$entry): void { $entry['detail']['source_id'] = 102; },
    'conflicting duplicate legacy values with rehashed envelope' => static function (array &$entry): void { $entry['detail']['legacy']['paid_amount'] = '50.00'; },
    'unsupported summary schema with rehashed envelope' => static function (array &$entry): void { $entry['summary']['schema_status'] = 'ABSENT'; },
    'historical notes restored in V3 with rehashed envelope' => static function (array &$entry): void { $entry['legacy'][0]['OBSERVACIONS'] = [1]; },
    'another fiscal identity in detail with rehashed envelope' => static function (array &$entry): void {
        $other = '22222222-2222-4222-8222-222222222222';
        $entry['detail']['invoices'][0]['uuid_factura'] = $other;
        $entry['detail']['invoices'][0]['web_relations'][0]['uuid_factura'] = $other;
    },
];
foreach ($mutations as $label => $mutate) {
    $scenario($label, function () use ($fixture, $missing, $record, $mutate, $label, $reject): void {
        [$sif, $web, $service, $workflow] = $fixture(); $missing($sif, $web); $run = $record($service); $uuid = $run['items'][0]['UUID_ITEM'];
        $summary = json_decode($sif->runs[$run['uuid_run']]['SUMMARY_JSON'], true);
        $mutate($summary['snapshot']['enrollments'][0]);
        $hash = LegacyReconciliationEvidence::hash($summary['snapshot']); $summary['input_hash'] = $hash;
        $sif->runs[$run['uuid_run']]['SUMMARY_JSON'] = json_encode($summary, JSON_THROW_ON_ERROR);
        $sif->runs[$run['uuid_run']]['INPUT_HASH'] = $hash;
        $evidence = json_decode($sif->items[$uuid]['DIFFERENCE_JSON'], true);
        $evidence['snapshot_hash'] = LegacyReconciliationEvidence::hash($summary['snapshot']['enrollments'][0]);
        $sif->items[$uuid]['DIFFERENCE_JSON'] = json_encode($evidence, JSON_THROW_ON_ERROR);
        $reject(fn() => $workflow->readItemForInvestigation($uuid), $label . ' is rejected');
    });
}
$scenario('optional reviewed item anchor', function () use ($fixture, $missing, $record, $preview, $actor, $command, $reject, $check): void {
    [$sif, $web, $service, $workflow] = $fixture(); $missing($sif, $web); $run = $record($service);
    $uuid = $run['items'][0]['UUID_ITEM']; $p = $command($uuid, $preview($service)['input_hash']);
    $p['expected_item_evidence_hash'] = str_repeat('f', 64); $webReads = count($web->queries);
    $reject(fn() => $workflow->dispatch($actor, $p), 'wrong reviewed item anchor denied');
    $check(count($web->queries) === $webReads && $sif->commands === [], 'anchor mismatch is rejected before live reads and reservation');
    $reject(fn() => $workflow->readItemForInvestigation($uuid, true), 'internal locked read requires caller transaction');
    $reject(fn() => $workflow->dispatch(['actor_id' => 'guest', 'roles' => ['UNAUTHORIZED']], ['action' => 'inspect', 'uuid_item' => $uuid]), 'public inspect enforces server read role');
});
$scenario('summary reclassification blocks old cause', function () use ($fixture, $missing, $record, $preview, $actor, $command, $reject, $check): void {
    $writerCalls = 0; [$sif, $web, $service, $workflow] = $fixture(function () use (&$writerCalls): PDO { $writerCalls++; return new Uc053CanonicalV3Pdo('web'); });
    $missing($sif, $web); $run = $record($service); $uuid = $run['items'][0]['UUID_ITEM'];
    $sif->projection = (new Uc053CanonicalV3Pdo('sif'))->projection;
    $sif->projection[0]['STATUS'] = 'RETRY';
    $p = $command($uuid, $preview($service)['input_hash']); $p['resolution'] = 'SYNC_SUMMARY';
    $reject(fn() => $workflow->dispatch($actor, $p), 'old SYNC_PENDING cannot restart an existing retry journal');
    $check($writerCalls === 0 && $sif->items[$uuid]['RESOLUTION_STATUS'] === 'PENDING', 'journal conflict remains pending before opening a WEB writer');
    $p['resolution'] = 'VERIFY'; $p['command_key'] = 'verify-reclassified';
    $reject(fn() => $workflow->dispatch($actor, $p), 'renamed summary defect cannot make original missing-summary cause resolved');
});
$scenario('proof changes under terminal locks', function () use ($fixture, $missing, $restore, $record, $preview, $actor, $command, $reject, $check): void {
    [$sif, $web, $service, $workflow] = $fixture(); $missing($sif, $web); $run = $record($service); $uuid = $run['items'][0]['UUID_ITEM'];
    $restore($sif, $web); $p = $command($uuid, $preview($service)['input_hash']);
    $sif->onItemLock = static function () use ($sif): void { $sif->projectionItems[0]['RESULT'] = 'RETRY'; };
    $reject(fn() => $workflow->dispatch($actor, $p), 'changed enrollment proof under terminal lock invalidates verification');
    $check($sif->items[$uuid]['RESOLUTION_STATUS'] === 'PENDING' && $sif->commands['resolve-v3']['STATUS'] === 'PENDING', 'failed final proof retains item and durable reservation');
});
$scenario('terminal recovery', function () use ($fixture, $missing, $restore, $record, $preview, $actor, $command, $check): void {
    [$sif, $web, $service, $workflow] = $fixture(); $missing($sif, $web); $run = $record($service); $uuid = $run['items'][0]['UUID_ITEM'];
    $restore($sif, $web); $p = $command($uuid, $preview($service)['input_hash']); $sif->failTerminal = true;
    try { $workflow->dispatch($actor, $p); $check(false, 'terminal audit failure surfaces'); }
    catch (RuntimeException $error) { $check($error->getMessage() === 'Synthetic terminal failure', 'terminal audit failure surfaces'); }
    $check($sif->items[$uuid]['RESOLUTION_STATUS'] === 'PENDING' && $sif->commands['resolve-v3']['STATUS'] === 'PENDING', 'real gateway rollback keeps durable reservation and no false resolution');
    $sif->failTerminal = false;
    $check($workflow->dispatch($actor, $p)['status'] === 'RESOLVED', 'durable V3 reservation resumes after failed terminal without another writer');
});
$scenario('V2 item, V3 live verification', function () use ($fixture, $missing, $restore, $record, $preview, $actor, $command, $check): void {
    [$sif, $web, $service, $workflow] = $fixture(); $missing($sif, $web); $run = $record($service); $uuid = $run['items'][0]['UUID_ITEM'];
    $row =& $sif->runs[$run['uuid_run']]; $summary = json_decode($row['SUMMARY_JSON'], true);
    $summary['rule_version'] = $summary['snapshot']['rule_version'] = 'UC082-ENROLLMENT-2';
    $oldEntry =& $summary['snapshot']['enrollments'][0]; unset($oldEntry['summary'], $oldEntry['detail']);
    $oldEntry['legacy'][0]['OBSERVACIONS'] = [0];
    $summary['input_hash'] = hash('sha256', json_encode($summary['snapshot'], JSON_THROW_ON_ERROR));
    $row['INPUT_HASH'] = $summary['input_hash']; $row['SUMMARY_JSON'] = json_encode($summary, JSON_THROW_ON_ERROR);
    $evidence = json_decode($sif->items[$uuid]['DIFFERENCE_JSON'], true); $evidence['rule_version'] = 'UC082-ENROLLMENT-2';
    $evidence['snapshot_hash'] = hash('sha256', json_encode($oldEntry, JSON_THROW_ON_ERROR));
    $sif->items[$uuid]['DIFFERENCE_JSON'] = json_encode($evidence, JSON_THROW_ON_ERROR);
    $before = $row['SUMMARY_JSON']; $inspect = $workflow->dispatch($actor, ['action' => 'inspect', 'uuid_item' => $uuid]);
    $check($inspect['item']['rule_version'] === 'UC082-ENROLLMENT-2', 'frozen V2 item remains readable under its original encoder');
    $restore($sif, $web); $p = $command($uuid, $preview($service)['input_hash'], 'resolve-v2-item');
    $check($workflow->dispatch($actor, $p)['status'] === 'RESOLVED' && $row['SUMMARY_JSON'] === $before, 'V2 item resolves against V3 structured sources without rewriting frozen evidence');
    $check($workflow->dispatch($actor, $p)['idempotency_reused'] === true, 'V2 frozen item with current terminal remains replayable');
});
$scenario('source outage', function () use ($fixture, $preview, $check): void {
    [$sif, $web, $service] = $fixture(); $web->failQueryContaining = 'FROM sif_legacy_summary_history';
    try { $preview($service); $check(false, 'source outage surfaces'); }
    catch (RuntimeException) { $check(true, 'source outage surfaces'); }
    $check(!$sif->inTransaction() && !$web->inTransaction() && $sif->runs === [], 'read outage rolls back source snapshots and creates no false run');
});

echo json_encode(['pass' => $pass, 'fail' => $fail, 'php' => PHP_VERSION,
    'scope' => 'real canonical comparator/workflow/classifier/gateway/repositories; PDO doubles; no MySQL or environment']) . PHP_EOL;
exit($fail === 0 ? 0 : 1);
