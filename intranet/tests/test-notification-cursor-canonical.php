<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/SifIncidentSyncRunner.php';

function verify(bool $condition, string $label): void {
    if (!$condition) {
        throw new RuntimeException($label);
    }
}
function rejected(array $page, int $cursor = 0): void {
    try {
        SifIncidentSyncRunner::validatePage($page, $cursor, 2, 'dev');
    } catch (DomainException $error) {
        return;
    }
    throw new RuntimeException('Invalid page should be rejected');
}
$incident = [
    'ID' => 7,
    'UUID_INCIDENT' => '7f047f49-1d8a-43c6-bd27-69d39cc5247d',
    'TIPUS_INCIDENCIA' => 'AEAT_ERROR',
    'SEVERITY' => 'HIGH',
    'ESTAT' => 'OPEN',
    'CREATED_AT' => '2026-10-11 12:00:00',
    'UPDATED_AT' => '2026-10-11 12:00:01',
];
$page = [
    'ok' => true,
    'source_environment' => 'development',
    'count' => 1,
    'has_more' => false,
    'next_after_id' => 7,
    'incidents' => [$incident],
];
SifIncidentSyncRunner::validatePage($page, 0, 2, 'dev');
rejected(array_replace($page, ['source_environment' => 'production']));
rejected(array_replace($page, ['next_after_id' => 6]));
rejected(array_replace($page, ['count' => 2]));
rejected(array_replace($page, ['incidents' => [$incident, $incident], 'count' => 2]));
rejected(array_replace($page, ['incidents' => [array_replace($incident, ['UUID_INCIDENT' => null])]]));
rejected(array_replace($page, ['incidents' => [array_replace($incident, ['ESTAT' => 'UNKNOWN'])]]));
rejected(array_replace($page, ['incidents' => [array_replace($incident, ['DETAILS' => 'private'])]]));
rejected(array_replace($page, ['incidents' => [array_replace($incident, ['ID' => 7])]]), 7);
$empty = array_replace($page, ['incidents' => [], 'count' => 0, 'next_after_id' => 7]);
SifIncidentSyncRunner::validatePage($empty, 7, 2, 'dev');
verify(true, 'canonical cursor contract');
echo "PASS: signed sync page contract\n";
