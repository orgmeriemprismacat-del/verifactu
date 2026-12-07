<?php

declare(strict_types=1);

/** Real local PHP file sessions; synthetic transport only, no application bootstrap. */
require dirname(__DIR__) . '/Uc075CancellationConfig.php';
require dirname(__DIR__) . '/Uc075CancellationWorkflow.php';
$temporary = sys_get_temp_dir() . '/uc075-session-' . bin2hex(random_bytes(10));
mkdir($temporary, 0700);
$oldPath = session_save_path();
session_save_path($temporary);
session_id('uc075' . bin2hex(random_bytes(10)));
session_start();
$messages = [];
try {
    $config = ['enabled' => true, 'approval_roles' => ['APPROVER'], 'execution_roles' => ['EXECUTOR'], 'reason_codes' => ['TEST']];
    $actor = ['actor_id' => 'test-actor', 'roles' => ['APPROVER'], 'can_approve' => true, 'can_execute' => false];
    $workflow = new Uc075CancellationWorkflow($_SESSION, $config);
    $prepared = $workflow->handle(['action' => 'prepare', 'uuid_factura' => '00000000-0000-4000-8000-000000000075',
        'reason' => 'TEST', 'cancellation_mode' => 'NORMAL', 'legal_basis' => 'Synthetic legal basis',
        'business_facts' => 'Synthetic business facts'], $actor,
        static fn (): array => ['_http_status' => 200, 'ok' => true, 'invoice' => [
            'uuid_factura' => '00000000-0000-4000-8000-000000000075', 'num_visible' => 'TEST75',
            'tipus_factura' => 'F1', 'data_emissio' => '2026-10-26', 'estat_factura' => 'ISSUED', 'estat_aeat_registre' => 'ACCEPTED']]);
    $result = $workflow->handle(['action' => 'approve', 'operation_id' => $prepared['workspace']['operation_id'], 'confirmed' => true],
        $actor, static function () use ($workflow, &$messages): array {
            session_write_close();
            session_start();
            $workflow->rebindSession($_SESSION);
            if ($_SESSION['_uc075_cancellation']['state'] !== 'APPROVAL_UNKNOWN') {
                throw new RuntimeException('UNKNOWN not persisted before synthetic HTTP');
            }
            $messages[] = 'UNKNOWN persisted before the network boundary';
            return ['_http_status' => 200, 'ok' => true,
                'decision_event_uuid' => '00000000-0000-4000-8000-000000000074',
                'classification' => ['decision' => 'REGISTER_CANCELLATION', 'record_type' => 'ANULACIO',
                    'record_mode' => 'NORMAL', 'reason_code' => 'TEST']];
        });
    if ($result['workspace']['state'] !== 'APPROVED' || $_SESSION['_uc075_cancellation']['state'] !== 'APPROVED') {
        throw new RuntimeException('Reopened session not updated by workflow');
    }
    $messages[] = 'workflow rebound to the reopened session';
    session_write_close(); session_start();
    if ($_SESSION['_uc075_cancellation']['state'] !== 'APPROVED') {
        throw new RuntimeException('APPROVED not preserved across a later page load');
    }
    $messages[] = 'APPROVED survives the next session open';
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
    session_save_path($oldPath);
    foreach (glob($temporary . '/*') ?: [] as $file) unlink($file);
    rmdir($temporary);
}
foreach ($messages as $message) echo '[PASS] ' . $message . PHP_EOL;
echo "UC-075 file-session durability: 3 PASS / 0 FAIL (no HTTP/DB)\n";
