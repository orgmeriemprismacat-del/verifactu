<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/tools/uc082/RunIdentity.php';

use Prisma\Sif\Tools\Uc082\RunIdentity;

function uc082Assert(bool $ok, string $title): void {
    if (!$ok) { throw new RuntimeException('FAIL ' . $title); }
    echo 'PASS ' . $title . "\n";
}
function uc082Invalid(callable $fn, string $title): void {
    try { $fn(); } catch (InvalidArgumentException) {
        echo 'PASS ' . $title . "\n";
        return;
    }
    throw new RuntimeException('FAIL ' . $title);
}
$manifest = [
    'scope_key' => 'DEV:INSCRIPCIO:20261015',
    'rule_version' => 'UC082-DIAG-V1',
    'idempotency_key' => 'scope-15-oct-run-1',
    'actor_id' => 'offline-auditor',
    'correlation_id' => 'offline-local-001',
    'sources' => [
        'SIF' => ['captured_at' => '2026-10-15T10:00:00+02:00', 'cursor' => 'SIF:1234', 'scope_complete' => true],
        'WEB' => ['captured_at' => '2026-10-15T10:00:00+02:00', 'cursor' => 'WEB:5678', 'scope_complete' => true],
    ],
];
$service = new RunIdentity();
$a = $service->inspect($manifest, '{"sif":1}', '{"web":1}');
uc082Assert($a['status'] === 'NEW_INPUT_CANDIDATE', 'new snapshot candidate');
uc082Assert($a['cross_host_atomicity_verified'] === false && $a['persisted_run_or_items'] === false, 'no false atomic or persistence GO');
uc082Assert($a['input_hash'] === $service->inspect($manifest, '{"sif":1}', '{"web":1}')['input_hash'], 'stable identity');
uc082Assert($a['status'] !== 'SAME_INPUT_REPLAY_CANDIDATE', 'new is not replay');
$old = ['input_hash' => $a['input_hash'], 'idempotency_key_sha256' => $a['idempotency_key_sha256']];
uc082Assert($service->inspect($manifest, '{"sif":1}', '{"web":1}', $old)['status'] === 'SAME_INPUT_REPLAY_CANDIDATE', 'same key equivalent snapshot replay candidate');
uc082Assert($service->inspect($manifest, '{"sif":2}', '{"web":1}', $old)['status'] === 'CONFLICT_DIFFERENT_INPUT_SAME_KEY', 'changed content same key conflict');
$cursorChanged = $manifest; $cursorChanged['sources']['SIF']['cursor'] = 'SIF:1235';
uc082Assert($service->inspect($cursorChanged, '{"sif":1}', '{"web":1}', $old)['status'] === 'CONFLICT_DIFFERENT_INPUT_SAME_KEY', 'new cursor same key conflict');
$ruleChanged = $manifest; $ruleChanged['rule_version'] = 'UC082-DIAG-V2';
uc082Assert($service->inspect($ruleChanged, '{"sif":1}', '{"web":1}', $old)['status'] === 'CONFLICT_DIFFERENT_INPUT_SAME_KEY', 'rule change same key conflict');
$newKey = $manifest; $newKey['idempotency_key'] = 'scope-15-oct-run-2';
uc082Assert($service->inspect($newKey, '{"sif":2}', '{"web":1}', $old)['status'] === 'NEW_INPUT_CANDIDATE', 'new key new input');
$timeChanged = $manifest; $timeChanged['sources']['WEB']['captured_at'] = '2026-10-15T10:05:00+02:00';
uc082Assert($service->inspect($timeChanged, '{"sif":1}', '{"web":1}')['capture_times_differ'], 'time mismatch exposed');
$partial = $manifest; $partial['sources']['SIF']['scope_complete'] = false;
uc082Assert($service->inspect($partial, '{"sif":1}', '{"web":1}')['status'] === 'INCOMPLETE_SOURCE_SCOPE', 'incomplete source never claims zero differences');
$bad = $manifest; unset($bad['sources']['WEB']);
uc082Invalid(fn() => $service->inspect($bad, '1', '2'), 'missing WEB descriptor rejected');
$bad = $manifest; $bad['sources']['WEB']['captured_at'] = '2026-10-15T10:00:00';
uc082Invalid(fn() => $service->inspect($bad, '1', '2'), 'timezone-less cursor rejected');
$bad = $manifest; $bad['sources']['SIF']['scope_complete'] = 'yes';
uc082Invalid(fn() => $service->inspect($bad, '1', '2'), 'boolean completeness mandatory');
uc082Invalid(fn() => $service->inspect($manifest, '', '2'), 'empty source rejected');
uc082Invalid(fn() => $service->inspect($manifest, '1', '2', ['input_hash' => 'xxx', 'idempotency_key_sha256' => 'yyy']), 'untrusted previous fingerprint rejected');
$impossible = $manifest; $impossible['sources']['SIF']['captured_at'] = '2026-02-30T10:00:00+02:00';
uc082Invalid(fn() => $service->inspect($impossible, '1', '2'), 'impossible calendar date rejected');
$reordered = $manifest; $reordered['sources'] = ['WEB' => $manifest['sources']['WEB'], 'SIF' => $manifest['sources']['SIF']];
uc082Assert($service->inspect($reordered, '{"sif":1}', '{"web":1}')['input_hash'] === $a['input_hash'], 'JSON object ordering independent');
$partialConflict = $manifest; $partialConflict['sources']['WEB']['scope_complete'] = false;
uc082Assert($service->inspect($partialConflict, '{"sif":2}', '{"web":1}', $old)['status'] === 'CONFLICT_DIFFERENT_INPUT_SAME_KEY', 'idempotency conflict not masked by partial input');
$offset = $manifest; $offset['sources']['WEB']['captured_at'] = '2026-10-15T08:00:00Z';
uc082Assert($service->inspect($offset, '1', '2')['capture_times_differ'] === false, 'equivalent timezones not flagged as different instant');


$otherScope = $manifest;
$otherScope['scope_key'] = 'DEV:INSCRIPCIO:20261016';
uc082Assert(
    $service->inspect($otherScope, '{"sif":1}', '{"web":1}', $old)['status'] === 'CONFLICT_DIFFERENT_INPUT_SAME_KEY',
    'same key different scope is conflict'
);
$otherActor = $manifest;
$otherActor['actor_id'] = 'another-auditor';
uc082Assert(
    $service->inspect($otherActor, '{"sif":1}', '{"web":1}', $old)['status'] === 'SAME_INPUT_REPLAY_CANDIDATE',
    'actor change does not redefine source identity'
);
$oversize = str_repeat('x', 5_000_001);
uc082Invalid(fn() => $service->inspect($manifest, $oversize, '2'), 'oversized snapshot rejected');
$nonBoolean = $manifest;
$nonBoolean['sources']['SIF']['scope_complete'] = 1;
uc082Invalid(fn() => $service->inspect($nonBoolean, '1', '2'), 'integer completeness rejected');
$invalidKey = $manifest;
$invalidKey['idempotency_key'] = '';
uc082Invalid(fn() => $service->inspect($invalidKey, '1', '2'), 'empty idempotency key rejected');

$tooPrecise = $manifest;
$tooPrecise['sources']['SIF']['captured_at'] = '2026-10-15T10:00:00.1234561Z';
uc082Invalid(fn() => $service->inspect($tooPrecise, '1', '2'), 'submicrosecond precision rejected instead of silent truncation');
$microsecond = $manifest;
$microsecond['sources']['SIF']['captured_at'] = '2026-10-15T10:00:00.123456Z';
uc082Assert($service->inspect($microsecond, '1', '2')['source_evidence']['SIF']['captured_at'] === '2026-10-15T10:00:00.123456+00:00', 'six digit capture precision preserved exactly');
