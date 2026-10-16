<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !extension_loaded('mbstring')) { exit(2); }
require __DIR__ . '/Support/PaymentAuditEndpointFixture.php';
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Tests\Support\AuditEndpointInput;
use Prisma\Sif\Tests\Support\AuditEndpointPdo;

// Preserve exact endpoint bytes; substitute only their filesystem dependencies.
$root = sys_get_temp_dir() . '/uc086-endpoints-' . bin2hex(random_bytes(8));
mkdir($root . '/sif/public/api/payments', 0700, true);
mkdir($root . '/sif/config', 0700, true); mkdir($root . '/sif/src', 0700, true);
mkdir($root . '/sif/public/api/credits', 0700, true);
file_put_contents($root . '/sif/src/autoload.php', '<?php');
file_put_contents($root . '/sif/config/sif.php', '<?php return $GLOBALS["audit_fixture_config"];');
$endpointPaths = ['register' => 'payments/register.php', 'reconcile' => 'payments/reconcile.php',
    'audit' => 'payments/audit.php', 'bank' => 'payments/bank-receipt.php', 'credit' => 'credits/apply.php'];
foreach ($endpointPaths as $path) {
    copy(dirname(__DIR__) . '/public/api/' . $path, $root . '/sif/public/api/' . $path);
}
$passed = $failed = 0; $messages = [];
$base = ['movement_type' => 'CHARGE', 'method' => 'MANUAL', 'idempotency_key' => 'key', 'source_channel' => 'CLI'];
$cases = [
    ['register refund rejection', 'register', ['movement_type' => 'REFUND'], 403, ['REJECTED'], 0],
    ['register untrusted channel', 'register', $base, 200, ['REQUESTED', 'SUCCEEDED'], 10],
    ['register forbidden', 'register', $base, 403, ['REJECTED'], 0, 'DENIED'],
    ['register invalid JSON', 'register', '{bad', 422, ['REJECTED'], 0],
    ['register invalid context', 'register', $base + ['correlation_id' => []], 422, ['REJECTED'], 0],
    ['reconcile success with 140 character key', 'reconcile', ['action' => 'reconcile_tpv_file', 'idempotency_key' => str_repeat('K', 140)], 200, ['REQUESTED', 'SUCCEEDED'], 20],
    ['reconcile reused', 'reconcile', ['action' => 'reconcile_tpv_file'], 200, ['REQUESTED', 'REUSED'], 20, 'REUSED'],
    ['reconcile forbidden', 'reconcile', ['action' => 'reconcile_tpv_file'], 403, ['REJECTED'], 0, 'DENIED'],
    ['reconcile invalid action', 'reconcile', [], 422, ['REJECTED'], 0],
    ['reconcile service validation', 'reconcile', ['action' => 'reconcile_tpv_file'], 422, ['REQUESTED', 'FAILED'], 0, 'SERVICE_FAIL'],
    ['reconcile terminal failure', 'reconcile', ['action' => 'reconcile_tpv_file'], 500, ['REQUESTED', 'FAILED'], 0, 'AUDIT_FAIL'],
    ['history default deny', 'audit', ['correlation_id' => 'target'], 403, ['REJECTED'], 0],
    ['history permitted search', 'audit', ['correlation_id' => 'target'], 200, ['SUCCEEDED'], 0, 'AUDITOR'],
    ['history permitted export', 'audit', ['action' => 'export', 'correlation_id' => 'target'], 200, ['SUCCEEDED'], 0, 'AUDITOR'],
    ['bank invalid JSON', 'bank', '{bad', 422, ['REJECTED'], 0],
    ['bank invalid action', 'bank', ['action' => 'bad'], 422, ['REJECTED'], 0],
    ['bank forbidden', 'bank', [], 403, ['REJECTED'], 0, 'DENIED'],
    ['bank permitted', 'bank', [], 200, ['REQUESTED', 'SUCCEEDED'], 10],
    ['credit forbidden', 'credit', [], 403, ['REJECTED'], 0, 'DENIED'],
    ['credit invalid JSON', 'credit', '{bad', 422, ['REJECTED'], 0],
    ['credit invalid action', 'credit', [], 422, ['REJECTED'], 0],
    ['credit missing identifiers', 'credit', ['action' => 'apply_credit'], 422, ['REJECTED'], 0],
    ['credit permitted', 'credit', ['action' => 'apply_credit', 'uuid_credit' => 'credit', 'uuid_factura' => 'invoice'], 200, ['REQUESTED', 'SUCCEEDED'], 15],
    ['credit invalid context', 'credit', ['action' => 'apply_credit', 'uuid_credit' => 'credit', 'uuid_factura' => 'invoice', 'payment' => ['idempotency_key' => str_repeat('K', 121)]], 422, ['REJECTED'], 0],
];
try {
    foreach ($cases as $case) {
        [$name, $endpoint, $payload, $status, $results, $balance] = $case;
        $mode = $case[6] ?? '';
        $GLOBALS['audit_fixture_db'] = $db = new AuditEndpointPdo(); $db->failTerminal = $mode === 'AUDIT_FAIL';
        $GLOBALS['audit_fixture_actor'] = ['request_id' => '11111111-1111-4111-8111-111111111111', 'actor_id' => 'operator', 'roles' => [$mode === 'DENIED' ? 'NONE' : 'AUDITOR']];
        $GLOBALS['audit_fixture_config'] = ['env' => 'test', 'payments' => ['write_roles' => ['AUDITOR'], 'reconcile_roles' => ['AUDITOR']], 'payment_audit' => ['read_roles' => $mode === 'AUDITOR' ? ['AUDITOR'] : []]];
        $GLOBALS['audit_fixture_service_failure'] = $mode === 'SERVICE_FAIL'; $GLOBALS['audit_fixture_reused'] = $mode === 'REUSED';
        $GLOBALS['audit_fixture_raw'] = is_array($payload) ? json_encode($payload) : $payload;
        $GLOBALS['audit_fixture_response'] = null; $_SERVER['REQUEST_METHOD'] = 'POST';
        stream_wrapper_unregister('php'); stream_wrapper_register('php', AuditEndpointInput::class);
        ob_start();
        try { include $root . '/sif/public/api/' . $endpointPaths[$endpoint]; }
        finally { ob_end_clean(); stream_wrapper_restore('php'); }
        [$actualStatus] = $GLOBALS['audit_fixture_response'];
        $errors = [];
        if ($actualStatus !== $status) { $errors[] = "HTTP $actualStatus expected $status"; }
        if (array_column($db->events, 'RESULT') !== $results) { $errors[] = 'wrong audit results'; }
        if ($db->balance !== $balance) { $errors[] = 'wrong committed mutation'; }
        if ($name === 'register untrusted channel' && $db->events[0]['SOURCE_CHANNEL'] !== 'SIF_API') { $errors[] = 'caller spoofed channel'; }
        if (count($db->events) === 2 && $db->events[1]['CAUSATION_ID'] !== $db->events[0]['UUID_EVENT']) { $errors[] = 'missing causal request link'; }
        if (str_contains(json_encode($db->events), 'bank fixture data')) { $errors[] = 'raw payload in audit'; }
        if ($errors) { ++$failed; $messages[] = "FAIL $name: " . implode(', ', $errors); }
        else { ++$passed; $messages[] = "PASS $name"; }
    }
} finally {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname()); }
    rmdir($root);
}
echo implode("\n", $messages) . "\n$passed passed, $failed failed (endpoint bytes; DB/auth/domain doubles)\n";
exit($passed === count($cases) && $failed === 0 ? 0 : 1);
