<?php
declare(strict_types=1);

/**
 * Opt-in UC-053 acceptance gate, NOT a replacement for the #918 inspector.
 * Usage: php sif/tests/acceptance/uc053-inventory-coverage.php [inspector.php]
 * 0 = tested criteria pass; 1 = unmet criteria; 2 = invalid invocation;
 * 77 = dependency absent (NO EXECUTAT, never PASS).
 * Synthetic fixtures only. No autoload/config, SQL, network or repairs.
 */
if (PHP_SAPI !== 'cli' || count($argv) > 2) {
    exit(2);
}
$path = $argv[1] ?? dirname(__DIR__, 2) . '/src/Service/LegacyDivergenceSnapshotInspector.php';
if (!is_file($path)) {
    fwrite(STDERR, "NO EXECUTAT: #918 inspector absent; supply its local PHP path.\n");
    exit(77);
}
require_once $path;
$inspector = new \Prisma\Sif\Service\LegacyDivergenceSnapshotInspector();
$uuid1 = '00000000-0000-4000-8000-000000000001';
$uuid2 = '00000000-0000-4000-8000-000000000002';
$base = [
    'scope_complete' => true,
    'sif_invoices' => [['uuid_factura' => $uuid1]],
    'sif_relations' => [['uuid_factura' => $uuid1, 'source_type' => 'INSCRIPCIO', 'source_id' => 5]],
    'legacy_inscriptions' => [['id' => 5]],
];
$pass = $fail = 0;
$check = static function (bool $ok, string $label) use (&$pass, &$fail): void {
    $ok ? $pass++ : $fail++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
};
$inspect = static function (array $input) use ($inspector, $check): array {
    $before = serialize($input);
    $result = $inspector->inspect($input);
    $safe = ($result['diagnostic_only'] ?? null) === true
        && ($result['uc053_complete'] ?? null) === false
        && ($result['creates_invoices'] ?? null) === false
        && ($result['creates_payments'] ?? null) === false
        && ($result['writes_any_database'] ?? null) === false
        && serialize($input) === $before;
    foreach ($result['items'] ?? [] as $item) {
        $safe = $safe && ($item['resolution_status'] ?? null) === 'NOT_VERIFIED';
    }
    $check($safe, 'diagnostic safety contract and unchanged input');
    return $result;
};
$inspect($base);

// Full inventory coverage criteria, deliberately beyond #918's partial scope.
// Do not infer fiscal absence or require a new fiscal operation from these rows.
$none = $base;
$none['sif_relations'] = [];
$result = $inspect($none);
$check(count($result['items'] ?? []) > 0,
    'COV-01: nonempty inventories without bridges must expose a review item');

$extraInvoice = $base;
$extraInvoice['sif_invoices'][] = ['uuid_factura' => $uuid2];
$result = $inspect($extraInvoice);
$check(count(array_filter($result['items'] ?? [], static fn(array $item): bool =>
    ($item['uuid_factura'] ?? null) === $uuid2)) > 0,
    'COV-02: extra unlinked invoice must be visible for scope/history review');

$extraEnrollment = $base;
$extraEnrollment['legacy_inscriptions'][] = ['id' => 6];
$result = $inspect($extraEnrollment);
$check(count(array_filter($result['items'] ?? [], static fn(array $item): bool =>
    (string) ($item['source_id'] ?? '') === '6')) > 0,
    'COV-03: extra unlinked enrollment must be visible for scope/history review');

$incomplete = $base;
$incomplete['scope_complete'] = false;
$incomplete['legacy_inscriptions'] = [];
$result = $inspect($incomplete);
$check(!in_array('LEGACY_INSCRIPTION_NOT_IN_SNAPSHOT',
    array_column($result['items'] ?? [], 'diagnostic_code'), true),
    'incomplete export cannot establish a missing legacy row');

$family = $base;
$family['sif_invoices'][] = ['uuid_factura' => $uuid2];
$family['sif_relations'][] = ['uuid_factura' => $uuid2, 'source_type' => 'INSCRIPCIO', 'source_id' => 5];
$result = $inspect($family);
$check(count($result['items'] ?? []) === 2
    && !in_array('DUPLICATE_SNAPSHOT_RELATION', array_column($result['items'] ?? [], 'diagnostic_code'), true),
    'multiple fiscal documents retain identity and require history, not duplicate charge');

echo "UC-053 acceptance: {$pass} PASS / {$fail} FAIL; synthetic offline, no environment certification.\n";
exit($fail > 0 ? 1 : 0);
