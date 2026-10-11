<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/SifIncidentSyncRunner.php';

$checks = 0;
$assert = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException($label);
    $checks++;
};
$reject = static function (mixed $response, int $after = 0) use (&$checks): void {
    try {
        SifIncidentSyncRunner::validatePage($response, $after, 2, 'dev');
        throw new RuntimeException('Invalid signed SIF response must be rejected');
    } catch (DomainException) {
        $checks++;
    }
};
$base = [
    'ID' => 5,
    'UUID_INCIDENT' => '550e8400-e29b-41d4-a716-446655440000',
    'TIPUS_INCIDENCIA' => 'AEAT_REJECTION',
    'SEVERITY' => 'HIGH',
    'ESTAT' => 'OPEN',
    'CORRELATION_ID' => 'INCIDENT:550e8400-e29b-41d4-a716-446655440000',
    'CREATED_AT' => '2026-10-11 07:00:00',
    'UPDATED_AT' => '2026-10-11 07:00:01',
];
$page = [
    'ok' => true,
    'source_environment' => 'development',
    'count' => 1,
    'has_more' => true,
    'next_after_id' => 5,
    'incidents' => [$base],
];
SifIncidentSyncRunner::validatePage($page, 0, 2, 'dev');
$checks++;
$final = array_replace($page, [
    'has_more' => false,
    'next_after_id' => 5,
]);
SifIncidentSyncRunner::validatePage($final, 0, 2, 'development');
$checks++;
$empty = array_replace($page, [
    'count' => 0, 'has_more' => false, 'next_after_id' => 5, 'incidents' => [],
]);
SifIncidentSyncRunner::validatePage($empty, 5, 2, 'dev');
$checks++;
$reject(array_replace($page, ['source_environment' => 'production']));
$reject(array_replace($page, ['count' => 5]));
$reject(array_replace($page, ['next_after_id' => 4]));
$reject(array_replace($page, ['has_more' => 'yes']));
$reject(array_replace($page, ['incidents' => [$base, $base], 'count' => 2]));
$reject(array_replace($page, ['incidents' => [array_replace($base, ['UUID_INCIDENT' => null])]]));
$reject(array_replace($page, ['incidents' => [array_replace($base, ['UPDATED_AT' => null])]]));
$reject(array_replace($page, ['incidents' => [array_replace($base, ['ESTAT' => 'INVALID'])]]));
$reject(array_replace($page, ['count' => 0, 'has_more' => true, 'incidents' => []]));
$reject(array_replace($page, ['incidents' => [array_replace($base, ['ID' => 0])]]));
$reject(array_replace($page, ['incidents' => [array_replace($base, ['ID' => '5abc'])]]));
echo "PASS: {$checks} non-DB SIF sync pagination contract assertions\n";
