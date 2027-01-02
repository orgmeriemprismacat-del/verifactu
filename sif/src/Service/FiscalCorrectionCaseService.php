<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\FiscalCorrectionCaseExecutorInterface;
use Prisma\Sif\Contract\FiscalCorrectionCaseSourceInterface;
use Prisma\Sif\Contract\FiscalCorrectionCaseStoreInterface;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

/**
 * UC-074's durable human-confirmation boundary. Tax policy and canonical fiscal
 * execution belong to the injected source/executor, never to browser evidence.
 */
final class FiscalCorrectionCaseService
{
    private \Closure $clock;
    private \Closure $uuid;
    private string $environment;
    private string $policyVersion;
    private const DISPLAY_KEYS = ['invoice_number', 'description', 'amount', 'currency',
        'mode', 'invoice_type', 'original_total', 'target_total', 'difference',
        'base', 'tax_rate', 'tax_amount', 'concept', 'quantity', 'unit_price',
        'discount_amount', 'billing_name', 'billing_nif', 'billing_address',
        'billing_cp', 'billing_city', 'billing_province', 'billing_country'];
    private const RESULT_KEYS = ['executor_uc', 'status', 'decision_event_uuid',
        'uuid_factura', 'uuid_registre_fiscal', 'uuid_cua', 'fiscal_order',
        'idempotency_reused', 'idempotent', 'duplicate'];

    public function __construct(
        private FiscalCorrectionCaseStoreInterface $store,
        private FiscalCorrectionCaseSourceInterface $source,
        private FiscalCorrectionCaseExecutorInterface $executor,
        string $environment,
        string $policyVersion,
        ?callable $clock = null,
        ?callable $uuid = null,
        private int $ttl = 900
    ) {
        $this->environment = strtoupper(trim($environment));
        $this->policyVersion = trim($policyVersion);
        if (!preg_match('/^[A-Z][A-Z0-9_-]{0,29}$/D', $this->environment)
            || $this->policyVersion === '' || strlen($this->policyVersion) > 40
            || preg_match('/[\x00-\x1f\x7f]/', $this->policyVersion)
            || $ttl < 1 || $ttl > 3600) {
            throw SifException::unavailable('UC-074 workflow configuration is unavailable');
        }
        $this->clock = $clock === null ? static fn (): int => time() : \Closure::fromCallable($clock);
        $this->uuid = $uuid === null
            ? static fn (): string => (new UuidGenerator())->generate()
            : \Closure::fromCallable($uuid);
    }

    public function handle(array $actor, array $payload): array
    {
        $this->assertActor($actor);
        return match ($payload['action'] ?? null) {
            'propose_case' => $this->propose($actor, $payload),
            'confirm_case' => $this->confirm($actor, $payload),
            'case_status' => $this->status($actor, $payload),
            default => throw SifException::validation('Unsupported UC-074 workflow action'),
        };
    }

    public function propose(array $actor, array $payload): array
    {
        $this->assertActor($actor);
        $request = $this->normalizeRequest($payload);
        $requestHash = $this->hash($request);
        $actorId = $actor['actor_id'];
        $lockKey = 'request:' . $this->environment . ':' . $actorId . ':' . $request['operation_request_id'];
        return $this->store->lock($lockKey, function () use ($actor, $actorId, $request, $requestHash): array {
            $existing = $this->store->findByRequest($actorId, $request['operation_request_id'], $this->environment);
            if ($existing !== null) {
                $this->assertOwnedCase($actor, $existing);
                if (!hash_equals($existing['request_hash'], $requestHash)) {
                    throw SifException::conflict('UC-074 operation request already identifies different facts');
                }
                return $this->dto($existing);
            }
            $caseUuid = $this->uuid(($this->uuid)(), 'case_uuid');
            $now = $this->now();
            $proposal = $this->source->build($actor, $request, $caseUuid);
            $this->validateProposal($proposal);
            $case = [
                'case_uuid' => $caseUuid,
                'operation_request_id' => $request['operation_request_id'],
                'uuid_factura' => $request['uuid_factura'],
                'actor_id' => $actorId,
                'environment' => $this->environment,
                'policy_version' => $this->policyVersion,
                'created_at' => $now,
                'expires_at' => $now + $this->ttl,
                'request' => $request,
                'request_hash' => $requestHash,
                'proposal' => $proposal,
                'state' => $proposal['available'] ? 'PROPOSED' : 'REVIEW_REQUIRED',
                'result' => null,
                'error' => null,
            ];
            $case['proposal_fingerprint'] = $this->proposalFingerprint($case);
            $this->store->save($case, $case['state'], $actor);
            return $this->dto($case);
        });
    }

    /**
     * Internal AL012 recovery only. The caller must hold the original WEB
     * decision lock and independently revalidate the cancellation snapshot.
     * Never replace an operation key or renew a state that may have executed.
     * This is deliberately not exposed through handle().
     */
    public function renewUnexecutedIndividualCancellation(array $actor, array $payload, string $caseUuid): array
    {
        $this->assertActor($actor);
        if ($this->environment !== 'DEVELOPMENT'
            && !($this->environment === 'PREPRODUCTION' && TransitionalBusinessRuntime::paidIndividualPre())) {
            throw SifException::forbidden('AL012 fiscal recovery unavailable in this environment');
        }
        $request = $this->normalizeRequest($payload);
        if ($request['cause'] !== 'RECTIFICATION' || $request['source_type'] !== 'INVOICE_REVIEW'
            || $request['source_id'] !== $request['uuid_factura']
            || ($request['details']['invoice_type'] ?? null) !== 'R1'
            || ($request['details']['correction']['mode'] ?? null) !== 'DIFERENCIES'
            || !preg_match('/^Baixa individual confirmada AL012 (CANCEL-[a-f0-9]{32}) · REFUND_(TOTAL|PARTIAL) · SHA-256 decisió [a-f0-9]{64} · font [a-f0-9]{64}$/D',
                $request['business_facts'], $matches)
            || $request['operation_request_id'] !== Fac044IndividualCancellationRectification::operationKey($matches[1])) {
            throw SifException::validation('UC-074 renewal requires the original AL012 fiscal intent');
        }
        $caseUuid = $this->uuid($caseUuid, 'case_uuid');
        return $this->store->lock('case:' . $caseUuid, function () use ($actor, $request, $caseUuid): array {
            $case = $this->loadOwned($actor, $caseUuid);
            if (!hash_equals($case['request_hash'], $this->hash($request))
                || $case['operation_request_id'] !== $request['operation_request_id']
                || $case['uuid_factura'] !== $request['uuid_factura']) {
                throw SifException::conflict('UC-074 operation request already identifies different facts');
            }
            if (!in_array($case['state'], ['PROPOSED', 'REVIEW_REQUIRED'], true)) {
                return $this->dto($case);
            }
            if ($case['result'] !== null || $case['error'] !== null) {
                throw SifException::conflict('UC-074 case may require execution reconciliation');
            }
            $proposal = $this->source->build($actor, $request, $caseUuid);
            $this->validateProposal($proposal);
            $now = $this->now();
            if ($case['expires_at'] > $now && $case['policy_version'] === $this->policyVersion
                && $this->hash($case['proposal']) === $this->hash($proposal)) {
                return $this->dto($case);
            }
            $case['expires_at'] = $now + $this->ttl;
            $case['policy_version'] = $this->policyVersion;
            $case['proposal'] = $proposal;
            $case['state'] = $proposal['available'] ? 'PROPOSED' : 'REVIEW_REQUIRED';
            $case['proposal_fingerprint'] = $this->proposalFingerprint($case);
            $this->store->save($case, $case['state'], $actor);
            return $this->dto($case);
        });
    }

    public function confirm(array $actor, array $payload): array
    {
        $this->assertActor($actor);
        $this->assertKeys($payload, ['action', 'case_uuid', 'proposal_fingerprint', 'confirmed']);
        if (($payload['action'] ?? null) !== 'confirm_case' || ($payload['confirmed'] ?? null) !== true) {
            throw SifException::validation('UC-074 requires explicit confirmation');
        }
        $caseUuid = $this->uuid($payload['case_uuid'] ?? null, 'case_uuid');
        $fingerprint = $this->digest($payload['proposal_fingerprint'] ?? null, 'proposal_fingerprint');
        return $this->store->lock('case:' . $caseUuid, function () use ($actor, $caseUuid, $fingerprint): array {
            $case = $this->loadOwned($actor, $caseUuid);
            if (!hash_equals($case['proposal_fingerprint'], $fingerprint)) {
                throw SifException::conflict('UC-074 proposal fingerprint does not match');
            }
            if ($case['state'] === 'COMPLETED') {
                return $this->dto($case);
            }
            // An earlier effect can itself change the source. Recover that effect
            // before treating the changed source or an expired policy as a conflict.
            if ($this->needsReconciliation($case)) {
                $recovered = $this->reconcile($actor, $case);
                if ($recovered !== null) {
                    return $this->complete($actor, $case, $recovered);
                }
            }
            $this->assertExecutableProposal($case);
            $this->source->verify($actor, $case);
            $this->executor->assertCanExecute($actor, $case);
            $case['state'] = 'CONFIRMED';
            $case['error'] = null;
            $this->store->save($case, 'CONFIRMED', $actor);
            $case['state'] = 'EXECUTION_STARTED';
            $this->store->save($case, 'EXECUTION_STARTED', $actor);
            try {
                $result = $this->executor->execute($actor, $case);
                $this->validateResult($result);
                return $this->complete($actor, $case, $result);
            } catch (\Throwable) {
                // Do not infer rollback from a lost acknowledgement. Canonical
                // executors must reconcile their stable UC074:<case UUID> key.
                $recovered = $this->reconcile($actor, $case);
                if ($recovered !== null) {
                    return $this->complete($actor, $case, $recovered);
                }
                $case['state'] = 'EXECUTION_UNCERTAIN';
                $case['result'] = null;
                $case['error'] = ['code' => 'EXECUTION_UNCERTAIN'];
                try {
                    $this->store->save($case, 'EXECUTION_UNCERTAIN', $actor);
                } catch (\Throwable) {
                    // The already durable EXECUTION_STARTED snapshot remains a
                    // recovery point if the audit acknowledgement is also lost.
                }
                throw SifException::unavailable('UC-074 execution result requires reconciliation; retain the case identifier');
            }
        });
    }

    public function status(array $actor, array $payload): array
    {
        $this->assertActor($actor);
        $this->assertKeys($payload, ['action', 'case_uuid']);
        if (($payload['action'] ?? null) !== 'case_status') {
            throw SifException::validation('Unsupported UC-074 status action');
        }
        $caseUuid = $this->uuid($payload['case_uuid'] ?? null, 'case_uuid');
        return $this->store->lock('case:' . $caseUuid, function () use ($actor, $caseUuid): array {
            $case = $this->loadOwned($actor, $caseUuid);
            if ($this->needsReconciliation($case)) {
                $result = $this->reconcile($actor, $case);
                if ($result !== null) {
                    return $this->complete($actor, $case, $result);
                }
            }
            return $this->dto($case);
        });
    }

    private function normalizeRequest(array $payload): array
    {
        $this->assertKeys($payload, ['action', 'operation_request_id', 'uuid_factura', 'cause',
            'business_facts', 'legal_basis', 'details', 'source_type', 'source_id']);
        $this->assertJson($payload);
        if (($payload['action'] ?? null) !== 'propose_case') {
            throw SifException::validation('Unsupported UC-074 proposal action');
        }
        $request = [
            'operation_request_id' => $this->uuid($payload['operation_request_id'] ?? null, 'operation_request_id'),
            'uuid_factura' => $this->uuid($payload['uuid_factura'] ?? null, 'uuid_factura'),
            'cause' => $this->code($payload['cause'] ?? null, 'cause', 80),
            'business_facts' => $this->text($payload['business_facts'] ?? null, 'business_facts', 12, 4000),
            'legal_basis' => $this->text($payload['legal_basis'] ?? null, 'legal_basis', 12, 2000),
            'details' => array_key_exists('details', $payload) ? $payload['details'] : [],
            'source_type' => $this->code(array_key_exists('source_type', $payload)
                ? $payload['source_type'] : 'INVOICE_REVIEW', 'source_type', 50),
        ];
        if (!is_array($request['details']) || ($request['details'] !== [] && array_is_list($request['details']))) {
            throw SifException::validation('UC-074 details must be an object');
        }
        $request['source_id'] = array_key_exists('source_id', $payload)
            ? $this->text($payload['source_id'], 'source_id', 1, 120)
            : ($request['source_type'] === 'INVOICE_REVIEW' ? $request['uuid_factura'] : null);
        $this->assertJson($request);
        return $request;
    }

    private function validateProposal(array $proposal): void
    {
        foreach (['decision', 'target_uc', 'reason_code', 'justification'] as $key) {
            $max = $key === 'justification' ? 4000 : ($key === 'reason_code' ? 80 : 120);
            $this->text($proposal[$key] ?? null, 'proposal.' . $key, 1, $max);
        }
        $this->digest($proposal['source_fingerprint'] ?? null, 'proposal.source_fingerprint');
        $this->digest($proposal['business_source_fingerprint'] ?? null, 'proposal.business_source_fingerprint');
        if (!is_array($proposal['plan'] ?? null) || !is_array($proposal['display'] ?? null)
            || !is_bool($proposal['available'] ?? null)
            || (($proposal['decision'] ?? null) === 'REVIEW_REQUIRED' && $proposal['available'])) {
            throw SifException::unavailable('UC-074 source did not produce a valid proposal');
        }
        $this->assertJson($proposal, 0, false, 262144);
    }

    private function assertActor(array $actor): void
    {
        if (!is_string($actor['actor_id'] ?? null) || trim($actor['actor_id']) === ''
            || strlen($actor['actor_id']) > 120 || preg_match('/[\x00-\x1f\x7f]/', $actor['actor_id'])) {
            throw SifException::unauthorized('UC-074 requires an authenticated actor');
        }
        if (($actor['fiscal_correction_scope']['approve_rectification'] ?? null) !== true) {
            throw SifException::forbidden('UC-074 fiscal approval permission is required');
        }
    }

    private function loadOwned(array $actor, string $caseUuid): array
    {
        $case = $this->store->load($caseUuid);
        if ($case === null) {
            throw SifException::notFound('UC-074 case was not found');
        }
        if (($case['case_uuid'] ?? null) !== $caseUuid) {
            throw SifException::unavailable('UC-074 stored case identity is inconsistent');
        }
        $this->assertOwnedCase($actor, $case);
        return $case;
    }

    private function assertOwnedCase(array $actor, array $case): void
    {
        if (($case['actor_id'] ?? null) !== $actor['actor_id'] || ($case['environment'] ?? null) !== $this->environment) {
            throw SifException::forbidden('UC-074 case belongs to another actor or environment');
        }
        foreach (['request_hash', 'proposal_fingerprint'] as $key) {
            $this->digest($case[$key] ?? null, $key);
        }
        if (!is_array($case['proposal'] ?? null) || !is_array($case['request'] ?? null)
            || !is_int($case['created_at'] ?? null) || !is_int($case['expires_at'] ?? null)
            || !in_array($case['state'] ?? null, ['PROPOSED', 'REVIEW_REQUIRED', 'CONFIRMED',
                'EXECUTION_STARTED', 'EXECUTION_UNCERTAIN', 'COMPLETED'], true)
            || !hash_equals($case['request_hash'], $this->hash($case['request']))
            || !hash_equals($case['proposal_fingerprint'], $this->proposalFingerprint($case))) {
            throw SifException::unavailable('UC-074 stored proposal is inconsistent');
        }
        $this->validateProposal($case['proposal']);
    }

    private function assertExecutableProposal(array $case): void
    {
        if ($case['policy_version'] !== $this->policyVersion) {
            throw SifException::conflict('UC-074 policy changed; request a new proposal');
        }
        if ($case['expires_at'] <= $this->now()) {
            throw SifException::conflict('UC-074 proposal expired; request a new proposal');
        }
        if ($case['proposal']['available'] !== true || $case['state'] === 'REVIEW_REQUIRED') {
            throw SifException::conflict('UC-074 treatment requires manual review');
        }
    }

    private function needsReconciliation(array $case): bool
    {
        return in_array($case['state'], ['EXECUTION_STARTED', 'EXECUTION_UNCERTAIN'], true);
    }

    private function reconcile(array $actor, array $case): ?array
    {
        try {
            $result = $this->executor->reconcile($actor, $case);
            if ($result !== null) {
                $this->validateResult($result);
            }
            return $result;
        } catch (\Throwable) {
            return null;
        }
    }

    private function complete(array $actor, array $case, array $result): array
    {
        $this->validateResult($result);
        $case['state'] = 'COMPLETED';
        $case['result'] = $result;
        $case['error'] = null;
        try {
            $this->store->save($case, 'COMPLETED', $actor);
        } catch (\Throwable) {
            throw SifException::unavailable('UC-074 result audit requires reconciliation; retain the case identifier');
        }
        return $this->dto($case);
    }

    private function validateResult(array $result): void
    {
        if ($result === [] || !is_string($result['status'] ?? null) || trim($result['status']) === '') {
            throw SifException::unavailable('UC-074 canonical executor result is unavailable');
        }
        $this->assertJson($result, 0, false, 65536);
    }

    private function dto(array $case): array
    {
        $proposal = $case['proposal'];
        $display = [];
        foreach (self::DISPLAY_KEYS as $key) {
            if (array_key_exists($key, $proposal['display']) && $this->publicScalar($proposal['display'][$key])) {
                $display[$key] = $proposal['display'][$key];
            }
        }
        $result = null;
        if (is_array($case['result'])) {
            $result = [];
            foreach (self::RESULT_KEYS as $key) {
                if (array_key_exists($key, $case['result']) && $this->publicScalar($case['result'][$key])) {
                    $result[$key] = $case['result'][$key];
                }
            }
        }
        return [
            'ok' => true,
            'case_uuid' => $case['case_uuid'],
            'state' => $case['state'],
            'uuid_factura' => $case['uuid_factura'],
            'operation_request_id' => $case['operation_request_id'],
            'policy_version' => $case['policy_version'],
            'expires_at' => $case['expires_at'],
            'proposal_fingerprint' => $case['proposal_fingerprint'],
            'proposal' => [
                'decision' => $proposal['decision'], 'target_uc' => $proposal['target_uc'],
                'reason_code' => $proposal['reason_code'], 'justification' => $proposal['justification'],
                'display' => $display, 'available' => $proposal['available'],
            ],
            'result' => $result,
            'capabilities' => ['confirm' => $proposal['available'] === true
                && in_array($case['state'], ['PROPOSED', 'CONFIRMED', 'EXECUTION_STARTED', 'EXECUTION_UNCERTAIN'], true)
                && $case['policy_version'] === $this->policyVersion && $case['expires_at'] > $this->now()],
        ];
    }

    private function publicScalar(mixed $value): bool
    {
        return $value === null || is_bool($value) || is_int($value)
            || (is_string($value) && strlen($value) <= 4000);
    }

    private function proposalFingerprint(array $case): string
    {
        $snapshot = [];
        foreach (['case_uuid', 'operation_request_id', 'uuid_factura', 'actor_id', 'environment',
            'policy_version', 'created_at', 'expires_at', 'request_hash', 'proposal'] as $key) {
            $snapshot[$key] = $case[$key] ?? null;
        }
        return $this->hash($snapshot);
    }

    private function assertKeys(array $payload, array $allowed): void
    {
        foreach (array_keys($payload) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw SifException::validation('Unsupported UC-074 workflow field');
            }
        }
    }

    private function uuid(mixed $value, string $field): string
    {
        if (!is_string($value) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $value)) {
            throw SifException::validation('Invalid UC-074 UUID: ' . $field);
        }
        return strtolower($value);
    }

    private function digest(mixed $value, string $field): string
    {
        if (!is_string($value) || !preg_match('/^[0-9a-f]{64}$/Di', $value)) {
            throw SifException::validation('Invalid UC-074 fingerprint: ' . $field);
        }
        return strtolower($value);
    }

    private function code(mixed $value, string $field, int $max): string
    {
        $value = strtoupper($this->text($value, $field, 1, $max));
        if (!preg_match('/^[A-Z][A-Z0-9_-]*$/D', $value)) {
            throw SifException::validation('Invalid UC-074 code: ' . $field);
        }
        return $value;
    }

    private function text(mixed $value, string $field, int $min, int $max): string
    {
        if (!is_string($value) || !preg_match('//u', $value)) {
            throw SifException::validation('Invalid UC-074 text: ' . $field);
        }
        $value = trim($value);
        $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
        if ($length < $min || $length > $max || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $value)) {
            throw SifException::validation('Invalid UC-074 text length or content: ' . $field);
        }
        return $value;
    }

    private function assertJson(mixed $value, int $depth = 0, bool $rejectFloat = true, int $maxBytes = 65536): void
    {
        if ($depth > 32 || is_object($value) || is_resource($value) || ($rejectFloat && is_float($value))
            || (is_float($value) && !is_finite($value))) {
            throw SifException::validation('UC-074 payload must contain finite exact JSON values');
        }
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if (is_string($key) && (!preg_match('//u', $key) || strlen($key) > 200)) {
                    throw SifException::validation('Invalid UC-074 payload key');
                }
                $this->assertJson($item, $depth + 1, $rejectFloat, $maxBytes);
            }
        } elseif (!is_null($value) && !is_scalar($value)) {
            throw SifException::validation('UC-074 payload must contain JSON values');
        } elseif (is_string($value) && !preg_match('//u', $value)) {
            throw SifException::validation('UC-074 payload must use UTF-8');
        }
        if ($depth === 0 && strlen($this->canonicalJson($value)) > $maxBytes) {
            throw SifException::validation('UC-074 payload exceeds the supported size');
        }
    }

    private function hash(array $value): string
    {
        return hash('sha256', $this->canonicalJson($value));
    }

    private function canonicalJson(mixed $value): string
    {
        $normalize = function (mixed $item) use (&$normalize): mixed {
            if (!is_array($item)) {
                return $item;
            }
            if (!array_is_list($item)) {
                ksort($item, SORT_STRING);
            }
            foreach ($item as $key => $child) {
                $item[$key] = $normalize($child);
            }
            return $item;
        };
        try {
            return json_encode($normalize($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
                | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::validation('UC-074 payload cannot be serialized');
        }
    }

    private function now(): int
    {
        $now = ($this->clock)();
        if (!is_int($now) || $now < 0) {
            throw SifException::unavailable('UC-074 workflow clock is unavailable');
        }
        return $now;
    }
}
