<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Pure idempotent intent, no SMTP, no payment URL, no PII in the outbox.
 * A single decision per WEB enrollment may be notified at most once.
 */
final class UsocSecretaryNotificationPlan
{
    public function build(
        int $idInsc,
        int $idpag,
        string $model,
        int $validDesc,
        string $studentEmail,
        string $requestId,
        ?array $denialOffer = null
    ): array {
        if ($idInsc < 1 || $idpag < 1
            || !in_array($validDesc, [1, 2], true)
            || !in_array($model, ['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING'], true)
            || !preg_match(
                '/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',
                $requestId
            )) {
            throw SifException::validation('Invalid USOC secretary notification context');
        }
        if ($validDesc === 2 && ($denialOffer === null
            || ($denialOffer['original_model'] ?? null) !== $model
            || ($denialOffer['request_id'] ?? null) !== strtolower($requestId)
            || ($denialOffer['entity_amount'] ?? null) !== '0.00')) {
            throw SifException::conflict('Denied USOC notice requires its frozen replacement offer');
        }
        $email = strtolower(trim($studentEmail));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || strpbrk($email, "\r\n") !== false) {
            throw SifException::conflict('USOC student notification recipient is invalid');
        }
        $decision = $validDesc === 1 ? 'APPROVED' : 'REJECTED';
        return [
            // Stable by enrollment, NOT by requestId: no second email if an
            // operator regenerates requestId for the same decision.
            'idempotency_key' => 'NOTIFY|UC019|VALIDATION|ID_INSC:' . $idInsc,
            'template_code' => 'USOC_VALIDATION_' . $decision . '_ALUMNE',
            'template_version' => 'v1',
            'recipient_type' => 'ALUMNE',
            'recipient_hash' => hash('sha256', $email),
            'correlation_id' => 'UC019|VALIDATION|ID_INSC:' . $idInsc,
            'payload' => [
                'source_type' => 'USOC_VALIDATION',
                'inscription_id' => $idInsc,
                'idpag' => $idpag,
                'payment_model' => $model,
                'desired_valid_desc' => $validDesc,
                'request_id' => strtolower($requestId),
                'recipient_resolution' => 'WEB_INSCRIPTION_EMAIL_HASH',
                'payment_link_status' => 'PENDING_SECURE_HANDOFF',
                ...($validDesc === 2 ? ['denial_offer' => $denialOffer] : []),
                'contains_secret_or_code' => false,
            ],
        ];
    }
}
