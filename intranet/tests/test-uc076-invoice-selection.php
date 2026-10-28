<?php
declare(strict_types=1);
/** Authoritative view double, then actual consumer -> SIF -> SQLite memory. No HTTP/MySQL. */
require dirname(__DIR__, 2) . '/sif/tests/bootstrap.php';
foreach (['Uc076SubsanationConfig', 'Uc076SubsanationWorkflow', 'Uc076InvoiceSelection'] as $class) require dirname(__DIR__) . '/' . $class . '.php';
use Prisma\Sif\Service\FiscalSubsanationWorkflow;
use Prisma\Sif\Tests\Support\SubsanationDatabase;
$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label); ++$passed; echo '[PASS] ' . $label . PHP_EOL;
};
$reject = static function (callable $run, int $code, string $label) use ($check): void {
    try { $run(); } catch (Throwable $e) { $check((int) $e->getCode() === $code, $label); return; }
    throw new RuntimeException('FAIL accepted ' . $label);
};
$db = new SubsanationDatabase();
$config = ['enabled' => true, 'approval_roles' => ['APPROVER'], 'execution_roles' => ['EXECUTOR'], 'reason_codes' => ['TEST_REGISTRATION_ERROR']];
$actor = ['actor_id' => 'synthetic-actor', 'roles' => ['APPROVER', 'EXECUTOR']];
$request = ['uuid_factura' => $db->uuid]; $viewCalls = [];
$view = static function ($id, $roles, $uuid) use (&$viewCalls): array {
    $viewCalls[] = [$id, $roles, $uuid];
    return ['_http_status' => 200, 'ok' => true, 'invoice' => ['uuid_factura' => $uuid, 'num_visible' => 'TEST/076', 'private_extra' => 'not copied']];
};
$session = [];
$reject(fn () => Uc076InvoiceSelection::create($session, ['enabled' => false], $actor, $request, $view), 503, 'selection channel defaults OFF');
$reject(fn () => Uc076InvoiceSelection::create($session, $config, ['actor_id' => 'executor', 'roles' => ['EXECUTOR']], $request, $view), 403, 'execution role alone cannot prepare a selection');
$reject(fn () => Uc076InvoiceSelection::create($session, $config, $actor, $request + ['classification_event_uuid' => $db->uuid], $view), 422, 'selection cannot invent an approval');
$reject(fn () => Uc076InvoiceSelection::create($session, $config, $actor, ['uuid_factura' => []], $view), 422, 'selection UUID cannot be coerced');
$check($viewCalls === [], 'invalid inputs and scopes stop before remote read');
$reject(fn () => Uc076InvoiceSelection::create($session, $config, $actor, $request,
    static fn (): array => ['_http_status' => 403, 'ok' => false]), 403, 'per-invoice read denial retained');
$reject(fn () => Uc076InvoiceSelection::create($session, $config, $actor, $request,
    static fn (): array => ['_http_status' => 200, 'ok' => true, 'invoice' => ['uuid_factura' => 'foreign', 'num_visible' => 'OTHER']]), 503, 'foreign invoice response cannot enter handoff');
$selected = Uc076InvoiceSelection::create($session, $config, $actor, $request, $view);
$entry = Uc076InvoiceSelection::resolve($session, $actor, $selected['selection_id']);
$check($viewCalls[0] === [$actor['actor_id'], $actor['roles'], $db->uuid], 'read uses server actor and exact selected invoice');
$check(strlen($selected['selection_id']) === 32 && $entry['uuid_factura'] === $db->uuid && $entry['num_visible'] === 'TEST/076'
    && !isset($entry['private_extra']), 'opaque navigation context contains only reviewed identity and display number');
$check($db->countRows('sif_audit_event') === 0 && $db->countRows('factura_registres') === 1, 'selection creates no fiscal proposal approval or record');
$reject(fn () => Uc076InvoiceSelection::resolve($session, ['actor_id' => 'foreign'], $selected['selection_id']), 403, 'selection bound to authenticated actor');
$reject(fn () => Uc076InvoiceSelection::resolve([], $actor, $selected['selection_id']), 403, 'selection cannot cross sessions');
$reject(fn () => Uc076InvoiceSelection::resolve($session, $actor, ['token']), 422, 'opaque identity remains strict text');
$reject(fn () => Uc076InvoiceSelection::resolve($session, $actor, $selected['selection_id'], $entry['created_at'] + 1800), 409, 'selection expires after 30 minutes');
$reject(fn () => Uc076InvoiceSelection::resolve($session, $actor, $selected['selection_id'], $entry['created_at'] - 1), 409, 'future-dated selection rejected');
$bounded = [];
for ($i = 0; $i < 9; ++$i) $latest = Uc076InvoiceSelection::create($bounded, $config, $actor, $request, $view);
$check(count($bounded['_uc076_invoice_selections']) === 8 && Uc076InvoiceSelection::resolve($bounded, $actor, $latest['selection_id'])['uuid_factura'] === $db->uuid,
    'parallel tabs retain bounded independent contexts');
$workflow = new Uc076SubsanationWorkflow($session, $config);
$server = new FiscalSubsanationWorkflow($db, ['env' => 'test', 'fiscal_correction' => ['policy_version' => 'test-v1']],
    ['approval_enabled' => true, 'execution_enabled' => true, 'approval_roles' => ['APPROVER'], 'execution_roles' => ['EXECUTOR'],
        'allowed_record_types' => ['SUBSANACIO'], 'subsanacio_reason_codes' => $config['reason_codes']]);
$calls = [];
$send = static function ($id, $roles, $body) use ($server, &$calls): array {
    $calls[] = $body; return ['_http_status' => 200] + $server->handle(['actor_id' => $id, 'roles' => $roles, 'request_id' => 'selection-integration'], $body);
};
$prepare = ['action' => 'prepare', 'uuid_factura' => $db->uuid, 'selection_id' => $selected['selection_id'],
    'reason' => 'TEST_REGISTRATION_ERROR', 'subsanation_kind' => 'SIN_REGISTRO_PREVIO',
    'legal_basis' => 'Synthetic legal basis for registration correction', 'business_facts' => 'The immutable invoice is correct and the registration description is wrong'];
$bad = $prepare; $bad['uuid_factura'] = '22222222-2222-4222-8222-222222222222';
$reject(fn () => $workflow->handle($bad, $actor, $send), 409, 'browser cannot switch selected invoice at prepare');
$check($calls === [], 'selection mismatch stops before fiscal preview');
$proposed = $workflow->handle($prepare, $actor, $send)['workspace'];
$check($proposed['state'] === 'PROPOSED' && $proposed['selection_id'] === $selected['selection_id'] && $proposed['uuid_factura'] === $db->uuid,
    'real preview consumes server-bound selection');
$check(!isset($calls[0]['selection_id']) && $db->countRows('sif_audit_event') === 0, 'navigation token is not fiscal evidence and preview creates no approval');
$approved = $workflow->handle(['action' => 'approve', 'operation_id' => $proposed['operation_id'], 'confirmed' => true], $actor, $send)['workspace'];
$executed = $workflow->handle(['action' => 'execute', 'operation_id' => $proposed['operation_id'], 'confirmed' => true], $actor, $send)['workspace'];
$check($approved['state'] === 'APPROVED_PENDING_EXECUTION' && $executed['state'] === 'QUEUED'
    && $db->countRows('factura_registres') === 2 && $db->countRows('sif_audit_event') === 3,
    'selected common-screen case reaches canonical approval writer queue execution and terminal-resolution audit');
$session['invoice_treatment_workflow'][$actor['actor_id']][$db->uuid] = ['phase' => 'UNKNOWN'];
$count = count($viewCalls);
$reject(fn () => Uc076InvoiceSelection::create($session, $config, $actor, $request, $view), 409, 'server common-screen uncertainty cannot be bypassed by direct selection POST');
$check(count($viewCalls) === $count, 'common-screen pending guard runs before authoritative read');
unset($session['invoice_treatment_workflow']);
$session[Uc076SubsanationWorkflow::SESSION_KEY]['state'] = 'EXECUTION_UNKNOWN';
$before = $session[Uc076SubsanationWorkflow::SESSION_KEY]; $count = count($viewCalls);
$reject(fn () => Uc076InvoiceSelection::create($session, $config, $actor,
    ['uuid_factura' => '22222222-2222-4222-8222-222222222222'], $view), 409, 'unknown operation cannot be replaced by another invoice entry');
$check(count($viewCalls) === $count && $session[Uc076SubsanationWorkflow::SESSION_KEY] === $before, 'pending operation protected before any remote lookup');
Uc076InvoiceSelection::create($session, $config, $actor, $request, $view);
$check($session[Uc076SubsanationWorkflow::SESSION_KEY] === $before, 'reopening same invoice preserves its uncertain operation');
echo "UC076 invoice selection: $passed PASS / 0 FAIL; synthetic view and real SQLite services, no HTTP/MySQL\n";
