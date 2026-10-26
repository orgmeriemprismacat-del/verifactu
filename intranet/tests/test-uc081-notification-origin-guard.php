<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/SifIncidentNotificationOriginGuard.php';

$passed = 0;
$check = static function (bool $actual, string $name) use (&$passed): void {
    if (!$actual) throw new RuntimeException($name);
    ++$passed;
};
$uuid1 = '550e8400-e29b-41d4-a716-446655440000';
$uuid2 = '550e8400-e29b-41d4-a716-446655440001';
$canonical = ['ID_EVENT_ORIGEN' => $uuid1, 'UUID_INCIDENCIA_SIF' => $uuid1];
$valid = SifIncidentNotificationOriginGuard::inspect([$canonical, ['ID_EVENT_ORIGEN' => $uuid2, 'UUID_INCIDENCIA_SIF' => $uuid2]]);
$check($valid['identity_compatible'] === true && $valid['activation_authorized'] === false, 'Canonical rows do not imply activation');
$check($valid['scanned'] === 2 && $valid['uuid_origins'] === 2, 'Canonical counts');
$check(SifIncidentNotificationOriginGuard::inspect([])['identity_compatible'] === true, 'Empty projection compatible');
$reject = static function (array $rows, string $reason, bool $truncated = false) use ($check): void {
    $state = SifIncidentNotificationOriginGuard::inspect($rows, $truncated);
    $check($state['identity_compatible'] === false && $state['review_required'] === true, "Not rejected: {$reason}");
    $check(in_array($reason, $state['reason_codes'], true), "Missing reason: {$reason}");
    $check(!isset($state['id_event_origen']) && !isset($state['uuid_incident']), 'Identity leaked into report');
};
$reject([['ID_EVENT_ORIGEN' => 'INCIDENT:15', 'UUID_INCIDENCIA_SIF' => $uuid1]], 'LEGACY_NUMERIC_ORIGIN');
$reject([['ID_EVENT_ORIGEN' => $uuid1, 'UUID_INCIDENCIA_SIF' => null]], 'MISSING_OR_INVALID_UUID');
$reject([['ID_EVENT_ORIGEN' => 'unknown', 'UUID_INCIDENCIA_SIF' => $uuid1]], 'UNKNOWN_ORIGIN_FORMAT');
$reject([['ID_EVENT_ORIGEN' => strtoupper($uuid1), 'UUID_INCIDENCIA_SIF' => $uuid1]], 'UNKNOWN_ORIGIN_FORMAT');
$reject([['ID_EVENT_ORIGEN' => $uuid1, 'UUID_INCIDENCIA_SIF' => $uuid2]], 'ORIGIN_UUID_MISMATCH');
$reject([$canonical, $canonical], 'DUPLICATE_ORIGIN');
$reject([$canonical, $canonical], 'DUPLICATE_UUID');
$reject([['ID_EVENT_ORIGEN' => $uuid1, 'UUID_INCIDENCIA_SIF' => $uuid1, 'EMAIL' => 'hidden@example.invalid']], 'UNRECOGNIZED_ROW');
$reject([['ID_EVENT_ORIGEN' => '', 'UUID_INCIDENCIA_SIF' => $uuid1]], 'INVALID_ORIGIN');
$reject([$canonical], 'TOO_MANY_OR_UNBOUNDED_ROWS', true);
$reject(array_fill(0, 1001, $canonical), 'TOO_MANY_OR_UNBOUNDED_ROWS');

// Structural integration contract: no production writer is enabled by this PR.
$app = file_get_contents(dirname(__DIR__) . '/SifIncidentSyncApplication.php');
$guard = file_get_contents(dirname(__DIR__) . '/SifIncidentNotificationOriginGuard.php');
if (!is_string($app) || !is_string($guard)) throw new RuntimeException('Integration source missing');
$guardCall = strpos($app, 'SifIncidentNotificationOriginGuard::assertCompatible($lockedDb)');
$check($guardCall !== false, 'Guard wired into canonical runner');
$check(strpos($app, "INTRA_NOTIFICACIONS_SYNC_ENABLED") < $guardCall, 'Disabled-by-default gate retained');
$check(strpos($app, "'intra_dev'") < $guardCall, 'DEV-only DB gate precedes origin guard');
$check(strpos($app, 'SifIncidentSyncRunner::run(') < $guardCall,
    'Guard passed as a callback within the canonical runner');
$check(str_contains($app, 'afterLockPreflight: static function (mysqli $lockedDb): void'),
    'Guard callback is bound to the runner lock');
$check(str_contains($guard, 'SELECT ID_EVENT_ORIGEN, UUID_INCIDENCIA_SIF'), 'Minimal read-only projection');
$check(str_contains($guard, "CATEGORIA IN ('SIF_INCIDENCIA', 'SIF_INCIDENT')"),
    'Both canonical and alternative SIF incident categories must be scanned');
$canonical = file_get_contents(dirname(__DIR__) . '/NotificacionsService.php');
$alternative = file_get_contents(dirname(__DIR__) . '/SifIncidentNotificationProjection.php');
$check(is_string($canonical) && str_contains($canonical, "'category' => 'SIF_INCIDENCIA'"),
    'Canonical notification category must remain covered');
$check(is_string($alternative) && str_contains($alternative, "'SIF_INCIDENT'"),
    'Alternative historical category must remain covered');
$check(!preg_match('/\b(?:INSERT\s+INTO|UPDATE\s+|DELETE\s+FROM|REPLACE\s+INTO)\b/i', $guard), 'Guard contains no DML');
echo "PASS {$passed} UC-081 projection-origin assertions including canonical-writer fail-closed contract\n";
