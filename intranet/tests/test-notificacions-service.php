<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/NotificacionsService.php';

$assertions = 0;
$assert = static function (bool $condition, string $message) use (&$assertions): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $assertions++;
};
$reject = static function (array $event) use (&$assertions): void {
    try {
        NotificacionsService::normalize($event);
        throw new RuntimeException('Expected normalization failure');
    } catch (DomainException $exception) {
        $assertions++;
    }
};

$uuid = '550e8400-e29b-41d4-a716-446655440000';
$row = [
    'UUID_INCIDENT' => $uuid,
    'TIPUS_INCIDENCIA' => 'AEAT_REJECTION',
    'SEVERITY' => 'HIGH',
    'ESTAT' => 'OPEN',
    'CREATED_AT' => '2026-10-11 07:00:00.000000',
    'UPDATED_AT' => '2026-10-11 07:00:01.000000',
    'DETAILS' => 'Dades fiscals, NIF i informació reservada: MAI COPIAR',
    'CORRELATION_ID' => 'AEAT:' . $uuid,
    'UUID_FACTURA' => $uuid,
];
$normalized = NotificacionsService::fromSifIncident($row);
$assert($normalized['origin'] === 'SIF', 'SIF origin not projected');
$assert($normalized['event_id'] === $uuid, 'Missing deduplication key');
$assert($normalized['sif_incident_uuid'] === $uuid, 'Missing incident correlation');
$assert($normalized['action_required'] === 1, 'Active high-severity incident should require action');
$assert(!str_contains($normalized['message'], 'Dades fiscals'), 'Sensitive SIF details leaked');
$assert(!array_key_exists('UUID_FACTURA', $normalized), 'Raw fiscal identifier leaked');
$assert($normalized['occurred_at'] === $row['CREATED_AT'], 'Timestamp changed');
$assert($normalized['updated_at'] === $row['UPDATED_AT'], 'Source version missing');
$assert($normalized['correlation_id'] === $row['CORRELATION_ID'], 'Correlation lost');

$reopened = NotificacionsService::fromSifIncident(array_replace($row, [
    'ESTAT' => 'RESOLVED',
]));
$assert($reopened['action_required'] === 0, 'Resolved incident still requires action');
$assert($reopened['event_id'] === $uuid, 'Resolution should update one incident, not duplicate it');
$assert($reopened['status'] === 'RESOLVED', 'Resolution state was not projected');

$base = [
    'origin' => 'INTRANET',
    'event_id' => 'INTRA:ERROR:4242',
    'category' => 'ERROR_PROGRAMACIO',
    'code' => '2620',
    'severity' => 'MEDIUM',
    'status' => 'REVIEW_REQUIRED',
    'title' => 'Error de càrrega',
    'message' => 'La pàgina no ha carregat',
    'occurred_at' => '2026-10-11 07:00:00',
];
$valid = NotificacionsService::normalize($base);
$assert($valid['action_required'] === 1, 'Intranet error must be actionable');
$assert($valid['sif_incident_uuid'] === null, 'Intranet must not imply an SIF incident');
$reject(array_replace($base, ['origin' => 'UNKNOWN']));
$reject(array_replace($base, ['event_id' => '']));
$reject(array_replace($base, ['severity' => 'DANGER']));
$reject(array_replace($base, ['occurred_at' => '2026-02-31 12:00:00']));
$reject(array_replace($base, ['title' => str_repeat('X', 201)]));
$reject(array_replace($base, ['message' => '']));
$reject(array_replace($base, ['sif_incident_uuid' => $uuid]));
$reject(array_replace($base, ['correlation_id' => str_repeat('X', 121)]));
$reject(array_replace($base, ['origin' => 'SIF', 'sif_incident_uuid' => $uuid]));
$reject(array_replace($base, ['origin' => 'SIF', 'event_id' => $uuid, 'sif_incident_uuid' => $uuid, 'status' => 'INVALID']));
$reject(array_replace($base, ['origin' => 'SIF', 'event_id' => $uuid, 'sif_incident_uuid' => $uuid, 'status' => 'OPEN']));
try {
    NotificacionsService::fromSifIncident(array_replace($row, ['UUID_INCIDENT' => null]));
    throw new RuntimeException('SIF rows without UUID must be rejected');
} catch (DomainException $e) {
    $assertions++;
}
echo "PASS: {$assertions} non-DB notification contract assertions\n";
