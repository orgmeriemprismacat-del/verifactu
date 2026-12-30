<?php
declare(strict_types=1);

/**
 * UC-074 durable case workflow boundary. Pure fakes: no DB, HTTP, flags or AEAT.
 * Run: php sif/tests/run-uc074-case-workflow-no-db.php
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Contract\FiscalCorrectionCaseExecutorInterface;
use Prisma\Sif\Contract\FiscalCorrectionCaseSourceInterface;
use Prisma\Sif\Contract\FiscalCorrectionCaseStoreInterface;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalCorrectionCaseService;

final class CaseWorkflowMemoryStore implements FiscalCorrectionCaseStoreInterface
{
    public array $cases = [];
    public array $events = [];
    public array $locks = [];
    public bool $blockLocks = false;
    public bool $failCompletionOnce = false;

    public function lock(string $key, callable $work): mixed
    {
        if ($this->blockLocks || isset($this->locks[$key])) {
            throw SifException::conflict('Case lock already held');
        }
        $this->locks[$key] = true;
        try {
            return $work();
        } finally {
            unset($this->locks[$key]);
        }
    }

    public function findByRequest(string $actor, string $requestId, string $environment): ?array
    {
        foreach ($this->cases as $case) {
            if ($case['actor_id'] === $actor && $case['operation_request_id'] === $requestId
                && $case['environment'] === $environment) {
                return $case;
            }
        }
        return null;
    }

    public function load(string $caseUuid): ?array
    {
        return $this->cases[$caseUuid] ?? null;
    }

    public function save(array $case, string $action, array $actor): void
    {
        workflowAssert($this->locks !== [], 'Audit must occur under a case/request lock');
        workflowAssert($case['actor_id'] === $actor['actor_id'], 'Audit owner must match');
        $this->cases[$case['case_uuid']] = $case;
        $this->events[] = $action;
        if ($action === 'COMPLETED' && $this->failCompletionOnce) {
            $this->failCompletionOnce = false;
            throw new RuntimeException('Simulated audit acknowledgement lost');
        }
    }
}

final class CaseWorkflowMemorySource implements FiscalCorrectionCaseSourceInterface
{
    public int $builds = 0;
    public int $verifications = 0;
    public bool $stale = false;
    public bool $available = true;
    public array $display = ['invoice_number' => 'F-1'];
    public mixed $onBuild = null;

    public function build(array $actor, array $request, string $caseUuid): array
    {
        ++$this->builds;
        if (is_callable($this->onBuild)) {
            ($this->onBuild)();
        }
        return [
            'decision' => 'RECTIFY',
            'target_uc' => 'UC-005',
            'reason_code' => 'FISCAL_ERROR',
            'justification' => 'The canonical source requires the rectification executor.',
            'source_fingerprint' => str_repeat('a', 64),
            'business_source_fingerprint' => str_repeat('b', 64),
            'plan' => ['private_evidence' => 'secret evidence', 'bank_account' => 'ES-private'],
            'display' => $this->display,
            'available' => $this->available,
        ];
    }

    public function verify(array $actor, array $case): void
    {
        ++$this->verifications;
        if ($this->stale) {
            throw SifException::conflict('Authoritative source has changed');
        }
    }
}

final class CaseWorkflowMemoryExecutor implements FiscalCorrectionCaseExecutorInterface
{
    public int $permissions = 0;
    public int $executions = 0;
    public int $reconciliations = 0;
    public bool $denied = false;
    public bool $fail = false;
    public bool $loseAcknowledgement = false;
    public bool $reconcileFails = false;
    public ?array $committed = null;
    public array $seenCases = [];
    public mixed $onExecute = null;

    public function assertCanExecute(array $actor, array $case): void
    {
        ++$this->permissions;
        if ($this->denied) {
            throw SifException::forbidden('Executor permission required');
        }
    }

    public function execute(array $actor, array $case): array
    {
        ++$this->executions;
        $this->seenCases[] = $case['case_uuid'];
        if (is_callable($this->onExecute)) {
            ($this->onExecute)();
        }
        if ($this->fail) {
            throw new RuntimeException('SQLSTATE private schema and password must not escape');
        }
        $this->committed = self::canonicalResult();
        if ($this->loseAcknowledgement) {
            throw new RuntimeException('Canonical commit acknowledgement lost');
        }
        return $this->committed;
    }

    public function reconcile(array $actor, array $case): ?array
    {
        ++$this->reconciliations;
        if ($this->reconcileFails) {
            throw new RuntimeException('Private reconciliation backend failure');
        }
        return $this->committed;
    }

    public static function canonicalResult(): array
    {
        return [
            'executor_uc' => 'UC-005',
            'uuid_factura' => '10000000-0000-4000-8000-000000000002',
            'uuid_registre_fiscal' => '10000000-0000-4000-8000-000000000003',
            'uuid_cua' => '10000000-0000-4000-8000-000000000004',
            'status' => 'QUEUED',
            'idempotent' => false,
            'private_evidence' => 'Never present in the public DTO',
            'bank_account' => 'ES-private',
        ];
    }
}

function workflowAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function workflowReject(int $code, callable $work): SifException
{
    try {
        $work();
    } catch (SifException $error) {
        workflowAssert($error->getCode() === $code,
            'Expected HTTP ' . $code . ', received ' . $error->getCode() . ': ' . $error->getMessage());
        return $error;
    }
    throw new RuntimeException('Expected HTTP ' . $code . ' rejection');
}

function workflowActor(string $id = 'staff-17'): array
{
    return [
        'actor_id' => $id,
        'request_id' => 'transport-17',
        'fiscal_correction_role' => 'authenticated-backend-role',
        'fiscal_correction_scope' => ['approve_rectification' => true],
    ];
}

function workflowRequest(): array
{
    return [
        'action' => 'propose_case',
        'operation_request_id' => '20000000-0000-4000-8000-000000000001',
        'uuid_factura' => '10000000-0000-4000-8000-000000000001',
        'cause' => 'FISCAL_ERROR',
        'business_facts' => 'The invoice recipient was entered incorrectly.',
        'legal_basis' => 'Review using the approved canonical fiscal policy.',
        'details' => ['correction' => ['city' => 'Barcelona', 'name' => 'Correct recipient']],
    ];
}

function workflowFixture(): object
{
    $fixture = (object) [
        'store' => new CaseWorkflowMemoryStore(),
        'source' => new CaseWorkflowMemorySource(),
        'executor' => new CaseWorkflowMemoryExecutor(),
        'clock' => (object) ['now' => 1000],
    ];
    $fixture->service = workflowService($fixture);
    return $fixture;
}

function workflowService(object $fixture, string $environment = 'TEST', string $policy = 'POLICY-1'): FiscalCorrectionCaseService
{
    return new FiscalCorrectionCaseService(
        $fixture->store,
        $fixture->source,
        $fixture->executor,
        $environment,
        $policy,
        static fn (): int => $fixture->clock->now,
        static fn (): string => '30000000-0000-4000-8000-000000000001'
    );
}

function workflowPropose(object $fixture): array
{
    return $fixture->service->handle(workflowActor(), workflowRequest());
}

function workflowConfirmation(array $proposal): array
{
    return [
        'action' => 'confirm_case',
        'case_uuid' => $proposal['case_uuid'],
        'proposal_fingerprint' => $proposal['proposal_fingerprint'],
        'confirmed' => true,
    ];
}

function workflowStatus(object $fixture, array $proposal): array
{
    return $fixture->service->handle(workflowActor(), ['action' => 'case_status', 'case_uuid' => $proposal['case_uuid']]);
}

$tests = [];
$tests['proposal is durable, private plan is absent and confirmation is explicit'] = static function (): void {
    $f = workflowFixture();
    $proposal = workflowPropose($f);
    workflowAssert($proposal['ok'] === true && $proposal['state'] === 'PROPOSED', 'Proposal state');
    workflowAssert($proposal['expires_at'] === 1900 && $proposal['policy_version'] === 'POLICY-1', 'Proposal expiry and policy');
    workflowAssert($proposal['proposal']['display']['invoice_number'] === 'F-1', 'Safe invoice display');
    workflowAssert($proposal['capabilities']['confirm'] === true && $proposal['result'] === null, 'Explicit confirm capability');
    workflowAssert(preg_match('/^[a-f0-9]{64}$/', $proposal['proposal_fingerprint']) === 1, 'SHA-256 proposal fingerprint');
    $public = json_encode($proposal, JSON_THROW_ON_ERROR);
    workflowAssert(!str_contains($public, 'private_evidence') && !str_contains($public, 'bank_account')
        && !str_contains($public, 'source_fingerprint') && !str_contains($public, 'business_facts'), 'No internal source/plan data');
    workflowAssert($f->store->events === ['PROPOSED'] && $f->executor->executions === 0, 'No execution at proposal time');
};
$tests['human confirmation displays frozen recipient and line while filtering private display fields'] = static function (): void {
    $f = workflowFixture();
    $expected = ['concept' => 'Curs revisat', 'quantity' => '1.00', 'unit_price' => '50.00',
        'discount_amount' => '5.00', 'billing_name' => 'Destinatària correcta',
        'billing_nif' => '12345678Z', 'billing_address' => 'Carrer Exemple 10',
        'billing_cp' => '08001', 'billing_city' => 'Barcelona',
        'billing_province' => 'Barcelona', 'billing_country' => 'ES'];
    $f->source->display = $expected + ['bank_account' => 'ES-private',
        'private_evidence' => 'Private commercial evidence',
        'description' => ['bank_account' => 'Nested private account']];
    $display = workflowPropose($f)['proposal']['display'];
    workflowAssert($display === $expected, 'Only the exact scalar frozen recipient and line fields are public');
};
$tests['functional request replay is canonical and does not re-read sources'] = static function (): void {
    $f = workflowFixture();
    $first = workflowPropose($f);
    $request = workflowRequest();
    $request['details']['correction'] = ['name' => 'Correct recipient', 'city' => 'Barcelona'];
    $request['source_type'] = 'INVOICE_REVIEW';
    $request['source_id'] = $request['uuid_factura'];
    $again = $f->service->handle(workflowActor(), $request);
    workflowAssert($first === $again && $f->source->builds === 1, 'Equivalent replay must use the persisted proposal');
    workflowAssert($f->store->events === ['PROPOSED'], 'Replay does not append a competing proposal');
};
$tests['same functional request with changed facts is rejected'] = static function (): void {
    $f = workflowFixture(); workflowPropose($f);
    $request = workflowRequest(); $request['business_facts'] = 'A different material commercial fact is now claimed.';
    workflowReject(409, static fn () => $f->service->handle(workflowActor(), $request));
    workflowAssert($f->source->builds === 1 && $f->executor->executions === 0, 'No rebuild after changed request');
};
$tests['client roles and unknown proposal fields are rejected'] = static function (): void {
    $f = workflowFixture(); $request = workflowRequest(); $request['roles'] = ['admin'];
    workflowReject(422, static fn () => $f->service->handle(workflowActor(), $request));
    workflowAssert($f->source->builds === 0, 'Input rejected before authoritative source');
};
$tests['unversioned action aliases cannot enter the workflow'] = static function (): void {
    $f = workflowFixture();
    foreach (['propose', 'confirm', 'status'] as $alias) {
        workflowReject(422, static fn () => $f->service->handle(workflowActor(), ['action' => $alias]));
    }
    workflowAssert($f->source->builds === 0 && $f->executor->executions === 0, 'Only the canonical workflow action contract is accepted');
};
$tests['floating point amounts are rejected recursively'] = static function (): void {
    $f = workflowFixture(); $request = workflowRequest(); $request['details']['amount'] = 1.2;
    workflowReject(422, static fn () => $f->service->handle(workflowActor(), $request));
};
$tests['nonserializable nested objects are rejected'] = static function (): void {
    $f = workflowFixture(); $request = workflowRequest(); $request['details']['object'] = (object) ['foo' => 'bar'];
    workflowReject(422, static fn () => $f->service->handle(workflowActor(), $request));
};
$tests['explicit null details is not an object'] = static function (): void {
    $f = workflowFixture(); $request = workflowRequest(); $request['details'] = null;
    workflowReject(422, static fn () => $f->service->handle(workflowActor(), $request));
};
$tests['explicit null source type is not the omitted default'] = static function (): void {
    $f = workflowFixture(); $request = workflowRequest(); $request['source_type'] = null;
    workflowReject(422, static fn () => $f->service->handle(workflowActor(), $request));
};
$tests['invalid UTF-8 in nested details is rejected'] = static function (): void {
    $f = workflowFixture(); $request = workflowRequest(); $request['details']['description'] = "\xC3\x28";
    workflowReject(422, static fn () => $f->service->handle(workflowActor(), $request));
};
$tests['oversized nested details is rejected before source access'] = static function (): void {
    $f = workflowFixture(); $request = workflowRequest(); $request['details']['description'] = str_repeat('x', 65536);
    workflowReject(422, static fn () => $f->service->handle(workflowActor(), $request));
    workflowAssert($f->source->builds === 0, 'Oversized evidence cannot reach source');
};
$tests['excessive JSON depth is rejected before source access'] = static function (): void {
    $f = workflowFixture(); $request = workflowRequest(); $deep = 'leaf';
    for ($depth = 0; $depth < 35; ++$depth) { $deep = ['child' => $deep]; }
    $request['details'] = $deep;
    workflowReject(422, static fn () => $f->service->handle(workflowActor(), $request));
    workflowAssert($f->source->builds === 0, 'Deep evidence cannot reach source');
};
$tests['oversized business facts are rejected'] = static function (): void {
    $f = workflowFixture(); $request = workflowRequest(); $request['business_facts'] = str_repeat('x', 4001);
    workflowReject(422, static fn () => $f->service->handle(workflowActor(), $request));
};
$tests['short legal basis is rejected'] = static function (): void {
    $f = workflowFixture(); $request = workflowRequest(); $request['legal_basis'] = 'because';
    workflowReject(422, static fn () => $f->service->handle(workflowActor(), $request));
};
$tests['malformed invoice UUID is rejected'] = static function (): void {
    $f = workflowFixture(); $request = workflowRequest(); $request['uuid_factura'] = 'invoice-1';
    workflowReject(422, static fn () => $f->service->handle(workflowActor(), $request));
};
$tests['approval scope must be a backend strict boolean'] = static function (): void {
    $f = workflowFixture(); $actor = workflowActor(); $actor['fiscal_correction_scope']['approve_rectification'] = 'true';
    workflowReject(403, static fn () => $f->service->handle($actor, workflowRequest()));
    workflowAssert($f->source->builds === 0, 'Unauthorised proposal does not reach source');
};
$tests['another actor cannot inspect or confirm the case'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f);
    workflowReject(403, static fn () => $f->service->handle(workflowActor('staff-18'), ['action' => 'case_status', 'case_uuid' => $p['case_uuid']]));
    workflowReject(403, static fn () => $f->service->handle(workflowActor('staff-18'), workflowConfirmation($p)));
    workflowAssert($f->executor->executions === 0, 'Ownership fails closed');
};
$tests['case cannot cross configured environments'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $other = workflowService($f, 'PRODUCTION');
    workflowReject(403, static fn () => $other->handle(workflowActor(), ['action' => 'case_status', 'case_uuid' => $p['case_uuid']]));
    workflowReject(403, static fn () => $other->handle(workflowActor(), workflowConfirmation($p)));
};
$tests['unavailable treatment is review required and cannot execute'] = static function (): void {
    $f = workflowFixture(); $f->source->available = false; $p = workflowPropose($f);
    workflowAssert($p['state'] === 'REVIEW_REQUIRED' && $p['capabilities']['confirm'] === false, 'Unavailable treatment state');
    workflowReject(409, static fn () => $f->service->handle(workflowActor(), workflowConfirmation($p)));
    workflowAssert($f->store->events === ['REVIEW_REQUIRED'] && $f->executor->executions === 0, 'No executor for review');
};
$tests['confirmation requires a strict true boolean'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $request = workflowConfirmation($p); $request['confirmed'] = 1;
    workflowReject(422, static fn () => $f->service->handle(workflowActor(), $request));
    workflowAssert($f->store->events === ['PROPOSED'], 'No acceptance audit for unconfirmed request');
};
$tests['confirmation rejects client executor plans'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $request = workflowConfirmation($p); $request['plan'] = ['amount' => '0.00'];
    workflowReject(422, static fn () => $f->service->handle(workflowActor(), $request));
};
$tests['executor permission is checked before acceptance audit'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $f->executor->denied = true;
    workflowReject(403, static fn () => $f->service->handle(workflowActor(), workflowConfirmation($p)));
    workflowAssert($f->store->events === ['PROPOSED'] && $f->executor->executions === 0, 'Forbidden execution leaves proposal intact');
};
$tests['source drift fails before acceptance audit'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $f->source->stale = true;
    workflowReject(409, static fn () => $f->service->handle(workflowActor(), workflowConfirmation($p)));
    workflowAssert($f->store->events === ['PROPOSED'] && $f->executor->executions === 0, 'Drift leaves proposal intact');
};
$tests['policy drift requires a fresh proposal'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $nextPolicy = workflowService($f, 'TEST', 'POLICY-2');
    workflowReject(409, static fn () => $nextPolicy->handle(workflowActor(), workflowConfirmation($p)));
    workflowAssert($f->store->events === ['PROPOSED'] && $f->executor->executions === 0, 'Policy drift leaves proposal intact');
};
$tests['expired proposal cannot execute'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $f->clock->now = 1901;
    workflowReject(409, static fn () => $f->service->handle(workflowActor(), workflowConfirmation($p)));
    workflowAssert(workflowStatus($f, $p)['capabilities']['confirm'] === false && $f->executor->executions === 0, 'Expired status disables confirmation');
};
$tests['expiry boundary is exclusive at the exact expiry second'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $f->clock->now = $p['expires_at'];
    workflowReject(409, static fn () => $f->service->handle(workflowActor(), workflowConfirmation($p)));
    workflowAssert(workflowStatus($f, $p)['capabilities']['confirm'] === false, 'Exact expiry cannot confirm');
};
$tests['successful confirmation audits before executor and filters result'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f);
    $f->executor->onExecute = static function () use ($f): void {
        workflowAssert($f->store->events === ['PROPOSED', 'CONFIRMED', 'EXECUTION_STARTED'], 'Intent is durable before canonical executor');
    };
    $done = $f->service->handle(workflowActor(), workflowConfirmation($p));
    workflowAssert($done['state'] === 'COMPLETED' && $done['capabilities']['confirm'] === false, 'Completed case state');
    workflowAssert($done['result']['uuid_factura'] === CaseWorkflowMemoryExecutor::canonicalResult()['uuid_factura'], 'Canonical invoice reference');
    workflowAssert(!isset($done['result']['private_evidence']) && !isset($done['result']['bank_account']), 'Executor private result filtered');
    workflowAssert($f->store->events === ['PROPOSED', 'CONFIRMED', 'EXECUTION_STARTED', 'COMPLETED'], 'Durable workflow audit order');
    workflowAssert($f->source->verifications === 1 && $f->executor->executions === 1, 'Single source check and executor');
};
$tests['completed confirmation replay returns same result exactly once'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $done = $f->service->handle(workflowActor(), workflowConfirmation($p));
    $again = $f->service->handle(workflowActor(), workflowConfirmation($p));
    workflowAssert($done === $again && $f->executor->executions === 1 && count($f->store->events) === 4, 'Completed replay never executes twice');
};
$tests['completed replay survives later policy expiry and source changes'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $done = $f->service->handle(workflowActor(), workflowConfirmation($p));
    $f->clock->now = 10000; $f->source->stale = true; $otherPolicy = workflowService($f, 'TEST', 'POLICY-2');
    $again = $otherPolicy->handle(workflowActor(), workflowConfirmation($p));
    workflowAssert($done === $again && $f->executor->executions === 1 && $f->source->verifications === 1, 'Recovery is distinct from new execution');
};
$tests['completed replay still rejects a different fingerprint'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $f->service->handle(workflowActor(), workflowConfirmation($p));
    $request = workflowConfirmation($p); $request['proposal_fingerprint'] = str_repeat('f', 64);
    workflowReject(409, static fn () => $f->service->handle(workflowActor(), $request));
};
$tests['canonical acknowledgement loss reconciles without re-execution'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $f->executor->loseAcknowledgement = true;
    $f->executor->onExecute = static function () use ($f): void { $f->source->stale = true; };
    $done = $f->service->handle(workflowActor(), workflowConfirmation($p));
    workflowAssert($done['state'] === 'COMPLETED' && $f->executor->executions === 1 && $f->executor->reconciliations >= 1, 'Committed canonical effect recovered');
    workflowAssert($f->source->verifications === 1, 'Reconciliation does not verify the now changed source again');
};
$tests['completion audit acknowledgement loss does not duplicate the effect'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $f->store->failCompletionOnce = true;
    $done = $f->service->handle(workflowActor(), workflowConfirmation($p));
    workflowAssert($done['state'] === 'COMPLETED' && $f->executor->executions === 1, 'Canonical result survives audit acknowledgement loss');
};
$tests['failed executor preserves uncertain case and hides backend errors'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $f->executor->fail = true;
    $error = workflowReject(503, static fn () => $f->service->handle(workflowActor(), workflowConfirmation($p)));
    $status = workflowStatus($f, $p);
    workflowAssert($status['state'] === 'EXECUTION_UNCERTAIN' && $status['case_uuid'] === $p['case_uuid'], 'Uncertain identity is recoverable');
    workflowAssert(!str_contains($error->getMessage(), 'SQLSTATE') && !str_contains(json_encode($status, JSON_THROW_ON_ERROR), 'password'), 'Private failure text never escapes');
    workflowAssert(end($f->store->events) === 'EXECUTION_UNCERTAIN', 'Failure state audited');
};
$tests['uncertain status reconciles only and never invokes executor'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $f->executor->fail = true;
    workflowReject(503, static fn () => $f->service->handle(workflowActor(), workflowConfirmation($p)));
    $before = $f->executor->executions; $reconciliations = $f->executor->reconciliations;
    $status = workflowStatus($f, $p);
    workflowAssert($status['state'] === 'EXECUTION_UNCERTAIN' && $f->executor->executions === $before
        && $f->executor->reconciliations > $reconciliations, 'GET-like status has no fiscal execution');
};
$tests['uncertain status tolerates unavailable reconciliation without execution or leakage'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $f->executor->fail = true;
    workflowReject(503, static fn () => $f->service->handle(workflowActor(), workflowConfirmation($p)));
    $f->executor->reconcileFails = true;
    $status = workflowStatus($f, $p);
    workflowAssert($status['state'] === 'EXECUTION_UNCERTAIN' && $f->executor->executions === 1, 'Unavailable read reconciliation cannot execute');
    workflowAssert(!str_contains(json_encode($status, JSON_THROW_ON_ERROR), 'Private reconciliation'), 'Private reconciliation error omitted');
};
$tests['uncertain retry checks authoritative source before a new effect'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $f->executor->fail = true;
    workflowReject(503, static fn () => $f->service->handle(workflowActor(), workflowConfirmation($p)));
    $f->executor->fail = false; $f->source->stale = true;
    workflowReject(409, static fn () => $f->service->handle(workflowActor(), workflowConfirmation($p)));
    workflowAssert($f->executor->executions === 1, 'Changed source cannot start an uncertain retry effect');
};
$tests['explicit uncertain retry reuses the same case identity'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $f->executor->fail = true;
    workflowReject(503, static fn () => $f->service->handle(workflowActor(), workflowConfirmation($p)));
    $f->executor->fail = false;
    $done = $f->service->handle(workflowActor(), workflowConfirmation($p));
    workflowAssert($done['state'] === 'COMPLETED' && $f->executor->seenCases === [$p['case_uuid'], $p['case_uuid']], 'Stable canonical case reference on explicit retry');
};
$tests['uncertain canonical result is recovered before stale source policy or expiry'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $f->executor->fail = true;
    workflowReject(503, static fn () => $f->service->handle(workflowActor(), workflowConfirmation($p)));
    $f->executor->committed = CaseWorkflowMemoryExecutor::canonicalResult(); $f->source->stale = true; $f->clock->now = 10000;
    $otherPolicy = workflowService($f, 'TEST', 'POLICY-2');
    $done = $otherPolicy->handle(workflowActor(), workflowConfirmation($p));
    workflowAssert($done['state'] === 'COMPLETED' && $f->executor->executions === 1 && $f->source->verifications === 1, 'Reconcile precedes validations for a new effect');
};
$tests['status recovers a canonical effect without execution or current-source validation'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $f->executor->fail = true;
    workflowReject(503, static fn () => $f->service->handle(workflowActor(), workflowConfirmation($p)));
    $f->executor->committed = CaseWorkflowMemoryExecutor::canonicalResult(); $f->source->stale = true; $f->clock->now = 10000;
    $done = workflowStatus($f, $p);
    workflowAssert($done['state'] === 'COMPLETED' && $f->executor->executions === 1 && $f->source->verifications === 1, 'Status reconciliation only');
};
$tests['expired uncertain case cannot start a fresh effect'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $f->executor->fail = true;
    workflowReject(503, static fn () => $f->service->handle(workflowActor(), workflowConfirmation($p)));
    $f->executor->fail = false; $f->clock->now = 1901;
    workflowReject(409, static fn () => $f->service->handle(workflowActor(), workflowConfirmation($p)));
    workflowAssert($f->executor->executions === 1, 'Expiry checked before any retry execution');
};
$tests['started case after process loss is recoverable by status without execution'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $f->store->cases[$p['case_uuid']]['state'] = 'EXECUTION_STARTED';
    $f->executor->committed = CaseWorkflowMemoryExecutor::canonicalResult(); $f->source->stale = true;
    $done = workflowStatus($f, $p);
    workflowAssert($done['state'] === 'COMPLETED' && $f->executor->executions === 0 && $f->source->verifications === 0, 'Crash recovery uses canonical evidence only');
};
$tests['proposal request lock excludes concurrent duplicate construction'] = static function (): void {
    $f = workflowFixture(); $innerRejected = false;
    $f->source->onBuild = static function () use ($f, &$innerRejected): void {
        workflowReject(409, static fn () => workflowPropose($f)); $innerRejected = true;
    };
    workflowPropose($f);
    workflowAssert($innerRejected && $f->source->builds === 1 && $f->store->events === ['PROPOSED'], 'Concurrent duplicate proposal excluded');
};
$tests['case lock excludes a concurrent second confirmation'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $innerRejected = false;
    $f->executor->onExecute = static function () use ($f, $p, &$innerRejected): void {
        workflowReject(409, static fn () => $f->service->handle(workflowActor(), workflowConfirmation($p))); $innerRejected = true;
    };
    $done = $f->service->handle(workflowActor(), workflowConfirmation($p));
    workflowAssert($innerRejected && $done['state'] === 'COMPLETED' && $f->executor->executions === 1, 'Concurrent duplicate execution excluded');
};
$tests['lock contention fails before source or executor'] = static function (): void {
    $f = workflowFixture(); $f->store->blockLocks = true;
    workflowReject(409, static fn () => workflowPropose($f));
    workflowAssert($f->source->builds === 0 && $f->executor->executions === 0 && $f->store->events === [], 'Lock cannot be bypassed');
};
$tests['unknown case status is not found'] = static function (): void {
    $f = workflowFixture();
    workflowReject(404, static fn () => $f->service->handle(workflowActor(), ['action' => 'case_status', 'case_uuid' => '40000000-0000-4000-8000-000000000001']));
};
$tests['status rejects extra input and does not execute a proposed case'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f);
    workflowReject(422, static fn () => $f->service->handle(workflowActor(), ['action' => 'case_status', 'case_uuid' => $p['case_uuid'], 'execute' => true]));
    $status = workflowStatus($f, $p);
    workflowAssert($status['state'] === 'PROPOSED' && $f->executor->executions === 0 && $f->executor->reconciliations === 0, 'Proposed status is read-only');
};
$tests['approval scope remains mandatory on status and completed replay'] = static function (): void {
    $f = workflowFixture(); $p = workflowPropose($f); $f->service->handle(workflowActor(), workflowConfirmation($p));
    $actor = workflowActor(); $actor['fiscal_correction_scope'] = [];
    workflowReject(403, static fn () => $f->service->handle($actor, ['action' => 'case_status', 'case_uuid' => $p['case_uuid']]));
    workflowReject(403, static fn () => $f->service->handle($actor, workflowConfirmation($p)));
};

function al012WorkflowRequest(): array
{
    return \Prisma\Sif\Service\Fac044IndividualCancellationRectification::correctionRequest(
        'CANCEL-'.str_repeat('a',32), '10000000-0000-4000-8000-000000000001',
        ['intent'=>['choice'=>'REFUND_PARTIAL','paid'=>18000,'refund'=>6000,'keep'=>12000,'hold'=>0],
            'source'=>['price_cents'=>18000],'input_hash'=>str_repeat('b',64),'source_hash'=>str_repeat('c',64)],
        18000);
}
$tests['AL012 renews an expired unexecuted proposal under the original identity'] = static function (): void {
    $f=workflowFixture(); $f->service=workflowService($f,'DEVELOPMENT');
    $r=al012WorkflowRequest(); $p=$f->service->propose(workflowActor(),$r);
    $f->clock->now=1901;
    workflowReject(409,static fn()=>$f->service->confirm(workflowActor(),workflowConfirmation($p)));
    $n=$f->service->renewUnexecutedIndividualCancellation(workflowActor(),$r,$p['case_uuid']);
    workflowAssert($n['case_uuid']===$p['case_uuid'] && $n['operation_request_id']===$p['operation_request_id']
        && $n['expires_at']===2801 && $n['proposal_fingerprint']!==$p['proposal_fingerprint']
        && $f->executor->executions===0 && count($f->store->cases)===1,'Renew only the original proposal');
    workflowReject(409,static fn()=>$f->service->confirm(workflowActor(),workflowConfirmation($p)));
    $done=$f->service->confirm(workflowActor(),workflowConfirmation($n));
    $f->clock->now=4000;
    workflowAssert($done===$f->service->renewUnexecutedIndividualCancellation(workflowActor(),$r,$p['case_uuid'])
        && $done===$f->service->confirm(workflowActor(),workflowConfirmation($n))
        && $f->executor->executions===1 && $f->source->builds===2,'Completed fiscal effect is never renewed or duplicated');
};
$tests['AL012 revalidates blocked and changed proposals without creating a second case'] = static function (): void {
    $f=workflowFixture(); $f->service=workflowService($f,'DEVELOPMENT');
    $r=al012WorkflowRequest(); $f->source->available=false;
    $p=$f->service->propose(workflowActor(),$r);
    workflowAssert($p['state']==='REVIEW_REQUIRED','Blocked source');
    $same=$f->service->renewUnexecutedIndividualCancellation(workflowActor(),$r,$p['case_uuid']);
    workflowAssert($same===$p && $f->store->events===['REVIEW_REQUIRED'],'Unchanged blocked source is not rewritten');
    $f->source->available=true; $f->service=workflowService($f,'DEVELOPMENT','POLICY-2');
    $n=$f->service->renewUnexecutedIndividualCancellation(workflowActor(),$r,$p['case_uuid']);
    workflowAssert($n['state']==='PROPOSED' && $n['policy_version']==='POLICY-2'
        && $n['proposal_fingerprint']!==$p['proposal_fingerprint'] && $n['case_uuid']===$p['case_uuid']
        && $f->store->events===['REVIEW_REQUIRED','PROPOSED'] && $f->executor->executions===0,
        'Revalidate through the canonical source, not a bypass');
    workflowReject(409,static fn()=>$f->service->confirm(workflowActor(),workflowConfirmation($p)));
    $f->service->confirm(workflowActor(),workflowConfirmation($n));
    workflowAssert($f->executor->executions===1,'Explicit confirmation executes once');
};
$tests['AL012 renewal rejects changed facts, different owners, ordinary requests and other environments'] = static function (): void {
    $f=workflowFixture(); $f->service=workflowService($f,'DEVELOPMENT');
    $r=al012WorkflowRequest(); $p=$f->service->propose(workflowActor(),$r);
    $changed=$r; $changed['details']['correction']['amount']='-50.00';
    workflowReject(409,static fn()=>$f->service->renewUnexecutedIndividualCancellation(workflowActor(),$changed,$p['case_uuid']));
    workflowReject(403,static fn()=>$f->service->renewUnexecutedIndividualCancellation(workflowActor('other'),$r,$p['case_uuid']));
    workflowReject(422,static fn()=>$f->service->renewUnexecutedIndividualCancellation(workflowActor(),workflowRequest(),$p['case_uuid']));
    workflowReject(403,static fn()=>workflowService($f,'TEST')->renewUnexecutedIndividualCancellation(workflowActor(),$r,$p['case_uuid']));
    $actor=workflowActor(); $actor['fiscal_correction_scope']=[];
    workflowReject(403,static fn()=>$f->service->renewUnexecutedIndividualCancellation($actor,$r,$p['case_uuid']));
    $f->store->blockLocks=true;
    workflowReject(409,static fn()=>$f->service->renewUnexecutedIndividualCancellation(workflowActor(),$r,$p['case_uuid']));
    workflowAssert($f->source->builds===1 && $f->executor->executions===0 && $f->store->events===['PROPOSED'],'No rejected renewal changes the case');
};
$tests['AL012 never renews confirmed or potentially executed cases even after expiry'] = static function (): void {
    foreach (['CONFIRMED','EXECUTION_STARTED','EXECUTION_UNCERTAIN'] as $state) {
        $f=workflowFixture(); $f->service=workflowService($f,'DEVELOPMENT');
        $r=al012WorkflowRequest(); $p=$f->service->propose(workflowActor(),$r);
        $f->store->cases[$p['case_uuid']]['state']=$state;
        $f->clock->now=1901;
        $n=$f->service->renewUnexecutedIndividualCancellation(workflowActor(),$r,$p['case_uuid']);
        workflowAssert($n['state']===$state && $n['proposal_fingerprint']===$p['proposal_fingerprint']
            && $n['expires_at']===$p['expires_at'] && $f->source->builds===1 && $f->executor->executions===0,
            'Potential effect must not acquire a renewed validity period');
        if($state!=='CONFIRMED'){
            $f->executor->committed=CaseWorkflowMemoryExecutor::canonicalResult();
            $done=$f->service->confirm(workflowActor(),workflowConfirmation($n));
            workflowAssert($done['state']==='COMPLETED' && $f->executor->executions===0,'Reconcile only canonical result');
        }
    }
};

$pass = 0; $fail = 0;
foreach ($tests as $name => $test) {
    try {
        $test(); ++$pass; echo "[PASS] {$name}\n";
    } catch (Throwable $error) {
        ++$fail; echo "[FAIL] {$name}: {$error->getMessage()}\n";
    }
}
echo "UC-074 case workflow: {$pass} PASS / {$fail} FAIL\n";
echo "NO EXECUTAT: MySQL persistence/advisory locks, HTTP/HMAC, hosting and fiscal executor integration.\n";
exit($fail === 0 && $pass === count($tests) ? 0 : 1);
