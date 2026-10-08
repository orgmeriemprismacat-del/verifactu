<?php

require_once __DIR__ . '/SifInternalUsocClient.php';

final class SifInternalDebtClaimClient
{
    private SifInternalUsocClient $client;

    public function __construct()
    {
        $url = trim((string) (
            getenv('SIF_INTERNAL_DEBT_CLAIM_URL') ?: ''
        ));
        $signedPath = trim((string) (
            getenv('SIF_INTERNAL_DEBT_CLAIM_SIGNED_PATH')
                ?: '/api/debt-claims/manage.php'
        ));

        $this->client = new SifInternalUsocClient($url, $signedPath);
    }

    public function prepareNotice(
        string $actorId,
        array $roles,
        int $idInsc,
        string $stage,
        string $idempotencyKey,
        array $context = []
    ): array {
        if ($idInsc <= 0) {
            throw new InvalidArgumentException(
                'Invalid debt claim inscription id'
            );
        }

        $payload = [
            'action' => 'prepare_notice',
            'source_type' => 'LEGACY_INSCRIPTION',
            'source_id' => (string) $idInsc,
            'stage' => strtoupper(trim($stage)),
            'idempotency_key' => trim($idempotencyKey),
            'reason_code' => strtoupper(trim((string) (
                $context['reason_code'] ?? 'LEGACY_CLAIM_NOTICE'
            ))),
            'extension_active' => (bool) (
                $context['extension_active'] ?? false
            ),
        ];

        foreach ([
            'enrollment_at',
            'course_start_at',
            'course_end_at',
            'enrollment_state',
            'last_notice_at',
            'uuid_factura',
            'payer_type',
            'payer_key_hash',
            'total_due',
            'paid_amount',
            'pending_amount',
        ] as $field) {
            if (isset($context[$field])
                && trim((string) $context[$field]) !== ''
            ) {
                $payload[$field] = $context[$field];
            }
        }

        foreach ([
            'has_previous_claim',
            'course_end_claimed',
            'certificate_present',
        ] as $field) {
            if (array_key_exists($field, $context)) {
                $payload[$field] = (bool) $context[$field];
            }
        }

        return $this->client->request($actorId, $roles, $payload);
    }

    public function completeNotice(
        string $actorId,
        array $roles,
        string $uuidEvent,
        bool $accepted,
        array $result
    ): array {
        return $this->client->request($actorId, $roles, [
            'action' => 'complete_notice',
            'uuid_event' => strtolower(trim($uuidEvent)),
            'accepted' => $accepted,
            'result' => $result,
        ]);
    }

    public function claimDelivery(
        string $actorId,
        array $roles,
        string $uuidNotification
    ): array {
        return $this->client->request($actorId, $roles, [
            'action' => 'claim_delivery',
            'uuid_notification' => strtolower(trim($uuidNotification)),
        ]);
    }

    public function completeDelivery(
        string $actorId,
        array $roles,
        string $uuidNotification,
        string $uuidAttempt,
        bool $accepted,
        ?string $errorCode = null
    ): array {
        $payload = [
            'action' => 'complete_delivery',
            'uuid_notification' => strtolower(trim($uuidNotification)),
            'uuid_delivery_attempt' => strtolower(trim($uuidAttempt)),
            'accepted' => $accepted,
        ];
        if ($errorCode !== null && trim($errorCode) !== '') {
            $payload['error_code'] = strtoupper(trim($errorCode));
        }

        return $this->client->request($actorId, $roles, $payload);
    }

    public function viewOpen(
        string $actorId,
        array $roles,
        int $idInsc
    ): array {
        return $this->client->request($actorId, $roles, [
            'action' => 'view_open',
            'source_type' => 'LEGACY_INSCRIPTION',
            'source_id' => (string) $idInsc,
        ]);
    }
}
