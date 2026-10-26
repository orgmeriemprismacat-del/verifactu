<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Audits one composite economic command in the gateway's single transaction. */
final class CompositePaymentActionService
{
    public function __construct(private PaymentActionGateway $gateway) {}

    public function run(array $context, callable $operation): array
    {
        $recorded = $this->gateway->run($context, static function (\PDO $db) use ($context, $operation): array {
            $response = $operation($db);
            if (!is_array($response)) { throw new \UnexpectedValueException('Economic command returned no result'); }
            $effects = $response['executions'] ?? $response['result']['economic'] ?? [];
            // Course-change replay returns the persisted movement executions.
            // Decode them only to select UUIDs; never audit their full evidence.
            if ($effects === []) {
                foreach (($response['movements'] ?? []) as $movement) {
                    $details = json_decode((string) ($movement['DETAILS_JSON'] ?? '{}'), true, 512, JSON_THROW_ON_ERROR);
                    if (is_array($details['execution'] ?? null)) { $effects[] = $details['execution']; }
                }
            }
            $links = [];
            $paymentUuid = null;
            foreach ($effects as $effect) {
                if (!is_array($effect)) { continue; }
                $ids = [];
                foreach (['uuid_payment', 'uuid_credit', 'uuid_movement'] as $key) {
                    $value = $effect[$key] ?? null;
                    if (is_string($value) && preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/iD', $value) === 1) {
                        $ids[$key] = $value;
                    }
                }
                if ($ids !== []) { $links[] = $ids; }
                $paymentUuid ??= $ids['uuid_payment'] ?? null;
            }
            $reused = ($response['idempotency_reused'] ?? false) === true;
            $canApply = $response['can_apply_academic'] ?? $response['result']['can_apply_academic'] ?? true;
            return [
                'response' => $response,
                'uuid_payment' => $paymentUuid,
                'idempotency_reused' => $reused,
                'payment_audit_result' => $reused ? 'REUSED' : ($canApply === false ? 'PARTIAL' : 'SUCCEEDED'),
                'payment_audit_changeset' => array_merge($context['changeset'] ?? [], [
                    'command_id' => $response['uuid_event'] ?? $response['request_id'] ?? null,
                    'status' => $response['status'] ?? $response['state'] ?? null,
                    'effects' => $links,
                ]),
            ];
        });
        return $recorded['response'];
    }
}
