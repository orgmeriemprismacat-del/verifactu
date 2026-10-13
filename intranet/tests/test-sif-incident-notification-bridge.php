<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/SifIncidentNotificationBridge.php';

$assertions = 0;
$check = static function (bool $condition, string $label) use (&$assertions): void {
    if (!$condition) {
        throw new RuntimeException($label);
    }
    $assertions++;
};
$reject = static function (array $response) use (&$assertions): void {
    try {
        SifIncidentNotificationBridge::normalizeAuthorizedPage($response);
        throw new RuntimeException('Unexpected acceptance of invalid batch');
    } catch (DomainException) {
        $assertions++;
    }
};

$uuid = '550e8400-e29b-41d4-a716-446655440000';
$incident = [
    'UUID_INCIDENT' => $uuid,
    'TIPUS_INCIDENCIA' => 'AEAT_REJECTION',
    'SEVERITY' => 'CRITICAL',
    'ESTAT' => 'OPEN',
    'CREATED_AT' => '2026-10-11 07:00:00',
    'UPDATED_AT' => '2026-10-11 07:00:01',
    'CORRELATION_ID' => 'INC:' . $uuid,
];
$response = ['ok' => true, 'incidents' => [$incident]];
$rows = SifIncidentNotificationBridge::normalizeAuthorizedPage($response);
$check(count($rows) === 1, 'Expected one incident');
$check($rows[0]['event_id'] === $uuid, 'Lost SIF UUID');
$check($rows[0]['status'] === 'OPEN', 'Lost status');
$check($rows[0]['updated_at'] === '2026-10-11 07:00:01.000000', 'Unexpected revision precision');
$check(strpos($rows[0]['message'], 'PRIVATE') === false, 'Sensitive details copied');
$check(!array_key_exists('UUID_FACTURA', $rows[0]), 'Invoice identifier copied');
$reject(['ok' => true, 'incidents' => [array_replace($incident, ['DETAILS' => 'PRIVATE SIF INFORMATION'])]]);
$reject(['ok' => true, 'incidents' => [array_replace($incident, ['UUID_FACTURA' => $uuid])]]);
$check(SifIncidentNotificationBridge::normalizeAuthorizedPage(['ok' => true, 'incidents' => []]) === [], 'Empty page invalid');
$reject(['ok' => false, 'incidents' => [$incident]]);
$reject(['ok' => true, 'incidents' => 'not an array']);
$reject(['ok' => true, 'incidents' => [$incident, $incident]]);
$reject(['ok' => true, 'incidents' => [array_replace($incident, ['UUID_INCIDENT' => null])]]);
$reject(['ok' => true, 'incidents' => [array_replace($incident, ['UPDATED_AT' => null])]]);
$reject(['ok' => true, 'incidents' => [array_replace($incident, ['ESTAT' => 'UNKNOWN'])]]);
$reject(['ok' => true, 'incidents' => [null]]);
echo "PASS: {$assertions} non-DB SIF incident notification bridge contract assertions\n";
