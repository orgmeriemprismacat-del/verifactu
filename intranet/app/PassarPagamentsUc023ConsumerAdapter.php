<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/PassarPagamentsUc023FormPolicy.php';
require_once dirname(__DIR__) . '/SifUc023HumanBankReviewClient.php';

/**
 * The staged UC023 adapter for the original Passar pagaments workflow.
 *
 * Caller is the established INTRANET session/CSRF controller and must
 * fetch frozen identity from the SIF read API. This adapter NEVER accepts
 * fiscal identities or roles supplied by the browser. It does not issue an
 * F1 and it cannot bypass the currently hard-503 economic endpoint.
 */
final class PassarPagamentsUc023ConsumerAdapter
{
    public function __construct(private SifUc023HumanBankReviewClient $client)
    {
    }

    public function prepareOrRecord(
        array $browserDraft,
        array $authenticatedOperator,
        array $frozenSifScope
    ): array {
        if (($frozenSifScope['origin'] ?? null) !== 'SIF_FROZEN_COMMERCIAL_SCOPE'
            || !isset($frozenSifScope['uuid_operation'], $frozenSifScope['inscription_id'],
                $frozenSifScope['idpag'], $frozenSifScope['command_id'])
            || ($authenticatedOperator['authenticated_internal'] ?? null) !== true
            || ($authenticatedOperator['can_register_payment'] ?? null) !== true) {
            throw new LogicException('UC023 operator or frozen SIF source is missing', 403);
        }

        $trusted = [
            'authenticated_internal' => true,
            'can_register_payment' => true,
            'actor_id' => $authenticatedOperator['actor_id'] ?? null,
            'actor_role' => $authenticatedOperator['actor_role'] ?? null,
            'invoice_already_issued' => $frozenSifScope['invoice_already_issued'] ?? null,
        ];
        $normalised = PassarPagamentsUc023FormPolicy::normalize($browserDraft, $trusted);

        if (($normalised['route'] ?? null) === 'RECONCILE_TPV') {
            return [
                'ok' => false,
                'mutation_performed' => false,
                'resolution' => 'TPV_RECONCILIATION_REQUIRED',
                'route' => 'UC-025',
                'ds_order' => $normalised['receipt']['ds_order'],
                'retry_payment' => false,
            ];
        }
        // Existing F1 → only the UC002 authorized consumer may post a CHARGE.
        // The human review can still be prepared, but the returned evidence
        // is not an authorization to replace this F1's fiscal receiver.
        $result = $this->client->recordReview(
            $trusted['actor_id'],
            $authenticatedOperator['roles'] ?? [],
            $normalised,
            $frozenSifScope
        );
        if (!self::confirmedReviewAck($result)) {
            return [
                'ok' => false,
                'mutation_performed' => false,
                'resolution' => 'REVIEW_REQUIRED',
                'retry_payment' => false,
            ];
        }
        return [
            'ok' => true,
            'resolution' => 'BANK_CHECK_EVIDENCE_RECORDED',
            'uuid_review' => $result['uuid_review'] ?? null,
            'idempotency_reused' => $result['idempotency_reused'] ?? null,
            'mutation_performed' => false,
            'creates_invoice' => false,
            'creates_payment' => false,
            'bank_provider_signed' => false,
            'fiscal_receiver_confirmed' => false,
            'payment_authorized' => false,
            'requires_locked_revalidation' => true,
            'next_route' => ($frozenSifScope['invoice_already_issued'] ?? null) === true
                ? 'UC-002-EXISTING-INVOICE' : 'UC-023-FIRST-MANUAL-F1',
        ];
    }

    /**
     * Pure typed ACK policy. An ambiguous or contradictory response cannot
     * be reported as a persisted human-review audit, even with HTTP 200.
     */
    public static function confirmedReviewAck(array $result): bool
    {
        $uuid = $result['uuid_review'] ?? null;
        return ($result['_http_status'] ?? null) === 200
            && ($result['ok'] ?? null) === true
            && is_string($uuid)
            && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $uuid) === 1
            && ($result['creates_payment'] ?? null) === false
            && ($result['creates_invoice'] ?? null) === false
            && ($result['bank_receipt_verified_by_provider'] ?? null) === false
            && is_bool($result['idempotency_reused'] ?? null);
    }
}
