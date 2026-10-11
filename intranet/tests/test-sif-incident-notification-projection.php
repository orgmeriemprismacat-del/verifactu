<?php
declare(strict_types=1);

require dirname(__DIR__) . '/SifIncidentNotificationProjection.php';

function check(bool $value, string $case): void
{
    if (!$value) {
        throw new RuntimeException('FAIL: ' . $case);
    }
}

function rejects(callable $f, string $label): void
{
    try {
        $f();
    } catch (DomainException $e) {
        return;
    }
    throw new RuntimeException('Expected DomainException: ' . $label);
}

$base = [
    'ID' => 19,
    'UUID_INCIDENT' => 'c0c0c0c0-1010-4242-8181-919191919191',
    'TIPUS_INCIDENCIA' => 'AEAT_REJECTED',
    'SEVERITY' => 'CRITICAL',
    'ESTAT' => 'OPEN',
    'CORRELATION_ID' => 'test-correlation',
    'CREATED_AT' => '2026-10-11 08:00:00',
    'DETAILS' => 'private: DNI 12345678Z',
    'RESOURCE_ID' => 'private-record-id',
    'RESOLUTION_NOTES' => 'private medical text',
];

$projection = SifIncidentNotificationProjection::normalize($base);
check($projection !== null, 'valid incident');
check($projection['uuid'] === strtolower($base['UUID_INCIDENT']), 'stable incident UUID');
check($projection['origin_id'] === 'INCIDENT:19', 'deduplication by SIF database primary key');
check($projection['requires_action'] === 1, 'open requires action');
check(!array_key_exists('DETAILS', $projection), 'no raw details');
check(!array_key_exists('RESOURCE_ID', $projection), 'no resource PII');
check(!array_key_exists('RESOLUTION_NOTES', $projection), 'no resolution PII');

$resolved = $base;
$resolved['ESTAT'] = 'RESOLVED';
check(SifIncidentNotificationProjection::normalize($resolved)['requires_action'] === 0, 'resolved not actionable');

$legacy = $base;
$legacy['UUID_INCIDENT'] = null;
check(SifIncidentNotificationProjection::normalize($legacy)['uuid'] === null, 'legacy UUID optional');
check(SifIncidentNotificationProjection::normalize($legacy)['origin_id'] === 'INCIDENT:19', 'legacy key stable even if UUID is assigned later');

$malicious = $base;
$malicious['TIPUS_INCIDENCIA'] = '<script>alert(1)</script>';
rejects(fn () => SifIncidentNotificationProjection::normalize($malicious), 'reject untrusted type');

$invalidStatus = $base;
$invalidStatus['ESTAT'] = 'SENT';
rejects(fn () => SifIncidentNotificationProjection::normalize($invalidStatus), 'reject status from email outbox');

$invalidUuid = $base;
$invalidUuid['UUID_INCIDENT'] = 'not-a-uuid';
rejects(fn () => SifIncidentNotificationProjection::normalize($invalidUuid), 'reject invalid UUID');

$badCorrelation = $base;
$badCorrelation['CORRELATION_ID'] = str_repeat('x', 121);
rejects(fn () => SifIncidentNotificationProjection::normalize($badCorrelation), 'reject correlation overflow');

echo "PASS: projection normalization, no PII, status, redaction and validation\n";
