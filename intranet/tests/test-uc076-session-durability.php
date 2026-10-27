<?php
declare(strict_types=1);
/** Real PHP file sessions and actual session transport, synthetic remote only. */
require dirname(__DIR__) . '/Uc076SubsanationConfig.php';
require dirname(__DIR__) . '/Uc076SubsanationWorkflow.php';
require dirname(__DIR__) . '/Uc076SubsanationSessionTransport.php';
$temporary = sys_get_temp_dir() . '/uc076-session-' . bin2hex(random_bytes(10));
mkdir($temporary, 0700); $oldPath = session_save_path(); session_save_path($temporary);
session_id('uc076' . bin2hex(random_bytes(10))); session_start();
$messages = [];
$check = static function (bool $ok, string $label) use (&$messages): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label); $messages[] = $label;
};
try {
    $_SESSION['usuari'] = 'synthetic-serialized-user';
    $config = ['enabled' => true, 'approval_roles' => ['APPROVER'], 'execution_roles' => ['EXECUTOR'], 'reason_codes' => ['TEST']];
    $actor = ['actor_id' => 'synthetic-actor', 'roles' => ['APPROVER']];
    $uuid = '00000000-0000-4000-8000-000000000076';
    $workflow = new Uc076SubsanationWorkflow($_SESSION, $config);
    $prepared = $workflow->handle(['action' => 'prepare', 'uuid_factura' => $uuid, 'reason' => 'TEST',
        'subsanation_kind' => 'SUBSANACION', 'legal_basis' => 'Synthetic legal basis', 'business_facts' => 'Synthetic business facts'], $actor,
        static fn (): array => ['_http_status' => 200, 'ok' => true, 'state' => 'PROPOSED', 'record_type' => 'SUBSANACIO',
            'proposal_fingerprint' => str_repeat('a', 64), 'invoice' => ['uuid_factura' => $uuid, 'num_visible' => 'TEST/76', 'total' => '1.00'],
            'source' => ['contract' => 'FROZEN_INVOICE_V1', 'snapshot_sha256' => str_repeat('b', 64)]]);
    $command = ['action' => 'approve', 'operation_id' => $prepared['workspace']['operation_id'], 'confirmed' => true];
    $path = $temporary . '/sess_' . session_id();
    $unknown = $workflow->handle($command, $actor, static function ($id, $roles, $payload) use ($workflow, $path, $check): array {
        return Uc076SubsanationSessionTransport::send($workflow, $id, $roles, $payload,
            static function () use ($path, $check): array {
                $check(session_status() !== PHP_SESSION_ACTIVE, 'session lock released before remote call');
                $check(str_contains((string) file_get_contents($path), 'APPROVAL_UNKNOWN'), 'UNKNOWN state durably written before network call');
                throw new RuntimeException('synthetic lost acknowledgement');
            });
    });
    $check($unknown['workspace']['state'] === 'APPROVAL_UNKNOWN' && session_status() === PHP_SESSION_ACTIVE,
        'lost response reopens same session and preserves uncertainty');
    $response = $workflow->handle($command, $actor, static function ($id, $roles, $payload) use ($workflow): array {
        return Uc076SubsanationSessionTransport::send($workflow, $id, $roles, $payload, static fn (): array => [
            '_http_status' => 200, 'ok' => true, 'decision_event_uuid' => '00000000-0000-4000-8000-000000000074',
            'classification' => ['decision' => 'REGISTER_SUBSANATION', 'record_type' => 'SUBSANACIO', 'record_mode' => 'SUBSANACION', 'reason_code' => 'TEST']]);
    });
    $check($response['workspace']['state'] === 'APPROVED_PENDING_EXECUTION', 'exact recovery updates rebound session');
    session_write_close(); session_start(); $workflow->rebindSession($_SESSION);
    $check($_SESSION[Uc076SubsanationWorkflow::SESSION_KEY]['state'] === 'APPROVED_PENDING_EXECUTION', 'approval survives subsequent page load');
    // A changed login during HTTP must never be overwritten with the stale workspace.
    try {
        Uc076SubsanationSessionTransport::send($workflow, $actor['actor_id'], $actor['roles'], [], static function (): array {
            session_start(); $_SESSION['usuari'] = 'different-user'; session_write_close(); return [];
        });
        throw new RuntimeException('FAIL changed identity accepted');
    } catch (RuntimeException $error) { $check($error->getCode() === 401, 'changed login during network call fails closed'); }
    $check($_SESSION['usuari'] === 'different-user', 'stale identity does not overwrite new session');
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy(); session_save_path($oldPath);
    foreach (glob($temporary . '/*') ?: [] as $file) unlink($file); rmdir($temporary);
}
foreach ($messages as $message) echo '[PASS] ' . $message . PHP_EOL;
echo 'UC076 session durability: ' . count($messages) . " PASS / 0 FAIL; local file sessions, no HTTP/DB\n";
