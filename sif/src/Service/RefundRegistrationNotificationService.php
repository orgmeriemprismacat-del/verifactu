<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/** Post-refund communication only. Never calls a payment/fiscal/legacy writer. */
final class RefundRegistrationNotificationService
{
    public const TEMPLATE = 'REFUND_REGISTERED';
    public const VERSION = 'UC028-v1';
    public const INTERNAL_HANDOFF = 'INTERNAL_HANDOFF';

    /** FAC044 remains internal-only even if the runtime restriction later changes. */
    public static function internalOnly(array $config, array $case): bool
    {
        $decision = $case['input']['decision_ref'] ?? null;
        return ($config['refund_registration']['transitional_only'] ?? false) === true
            || (is_string($decision) && str_starts_with($decision, 'FAC044:'))
            || ($case['notification']['state'] ?? null) === self::INTERNAL_HANDOFF;
    }

    public static function internalHandoff(): array
    {
        // Handoff is not evidence that the settlement or either notice was delivered.
        return ['status' => self::INTERNAL_HANDOFF, 'state' => self::INTERNAL_HANDOFF];
    }

    public function __construct(private array $config)
    {
    }

    public function queue(\PDO $db, array $case, array $context): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Refund notification queue requires its caller transaction');
        if (!is_string($context['actor_id'] ?? null) || trim($context['actor_id']) === ''
            || !is_string($context['request_id'] ?? null) || trim($context['request_id']) === '') {
            throw SifException::validation('Refund communication requires authenticated audit context');
        }
        $message = $this->plan($db, $case, true);
        if ($message === null) return ['state' => 'CONTACT_REQUIRED', 'idempotency_reused' => false];

        // Recipient changes must never create a second notice for an already
        // queued refund. The journal/payment locks serialize this decision.
        $existing = RefundRegistrationSql::rows($db,
            'SELECT IDEMPOTENCY_KEY FROM notification_outbox
             WHERE TEMPLATE_CODE = ? AND UUID_PAYMENT = ? AND CORRELATION_ID = ? FOR UPDATE',
            [self::TEMPLATE, $message['uuid_payment'], $message['correlation_id']]);
        if (count($existing) > 1 || (isset($existing[0])
            && ($existing[0]['IDEMPOTENCY_KEY'] ?? null) !== $message['idempotency_key'])) {
            throw SifException::conflict('Refund notice already exists for another verified contact');
        }
        $result = (new NotificationOutboxRepository(new UuidGenerator()))->enqueue($db, $message);
        return [
            'state' => match ($result['status']) {
                'PENDING' => 'QUEUED', 'SENT' => 'SENT', default => 'REVIEW_REQUIRED',
            },
            'uuid_notification' => $result['uuid_notification'],
            'outbox_status' => $result['status'],
            'idempotency_reused' => $result['idempotency_reused'],
        ];
    }

    /** Read-only construction, also re-evaluated by the private sender. */
    public function plan(\PDO $db, array $case, bool $forUpdate = false): ?array
    {
        if ($forUpdate && !$db->inTransaction()) throw new \LogicException('Refund notification lock requires a transaction');
        if (self::internalOnly($this->config, $case)) {
            // Also used by the sender's composer: a previously queued beneficiary
            // notice cannot be delivered for a transitional case.
            throw SifException::conflict('Beneficiary notices are not permitted for transitional refunds');
        }
        $caseId = $case['case_id'] ?? null;
        $paymentId = $case['result']['uuid_payment'] ?? null;
        $evidence = $case['evidence'] ?? null;
        if (($case['state'] ?? null) !== 'COMPLETED' || !is_string($caseId)
            || !preg_match('/^[a-f0-9]{64}$/D', $caseId)
            || !self::validUuid($paymentId) || !is_array($evidence)
            || ($evidence['currency'] ?? null) !== 'EUR'
            || !is_string($evidence['amount'] ?? null)
            || !is_string($evidence['settled_at'] ?? null)) {
            throw SifException::conflict('Only a completed refund may be communicated');
        }
        $cents = StrictMoneyCents::parse($evidence['amount']);
        if ($cents <= 0 || !self::validSettlementDate($evidence['settled_at'])) {
            throw SifException::conflict('Invalid confirmed refund amount or settlement date');
        }
        $payment = RefundRegistrationSql::one($db,
            'SELECT UUID_PAYMENT, IDEMPOTENCY_KEY, TIPUS_MOVIMENT, IMPORT, ESTAT
             FROM payment_transaction WHERE UUID_PAYMENT = ?' . ($forUpdate ? ' FOR UPDATE' : ''), [$paymentId]);
        if ($payment === null || ($payment['TIPUS_MOVIMENT'] ?? null) !== 'REFUND'
            || ($payment['ESTAT'] ?? null) !== 'CONFIRMED'
            || StrictMoneyCents::parse((string) ($payment['IMPORT'] ?? '')) !== $cents
            || (isset($case['result']['payment_idempotency_key'])
                && ($payment['IDEMPOTENCY_KEY'] ?? null) !== $case['result']['payment_idempotency_key'])) {
            throw SifException::conflict('Refund notice differs from the confirmed economic movement');
        }
        $contact = (new RefundRegistrationNotificationContactSource($this->config))->resolve($evidence);
        if ($contact === null) return null;
        $recipientHash = hash('sha256', $contact['email']);
        return [
            'idempotency_key' => 'UC028|NOTICE|' . hash('sha256', $caseId . '|' . $paymentId . '|' . $recipientHash),
            'template_code' => self::TEMPLATE, 'template_version' => self::VERSION,
            'recipient_type' => 'REFUND_BENEFICIARY', 'recipient_hash' => $recipientHash,
            'uuid_factura' => null, 'uuid_payment' => $paymentId, 'correlation_id' => $caseId,
            'payload' => [
                'case_id' => $caseId, 'uuid_payment' => $paymentId,
                'amount' => intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT),
                'currency' => 'EUR', 'settled_at' => $evidence['settled_at'],
                'beneficiary_key' => hash('sha256', $evidence['beneficiary']['type'] . '|' . $evidence['beneficiary']['ref']),
                'evidence_sha256' => (new PayloadIdempotencyValidator())->calculateHash($evidence),
                // Private outbox needs the authorized address; the public/API
                // result and logs never contain it, nor bank or participant data.
                'contact' => $contact,
            ],
        ];
    }

    public static function validUuid(mixed $uuid): bool
    {
        return is_string($uuid)
            && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $uuid) === 1;
    }

    public static function validSettlementDate(mixed $value): bool
    {
        if (!is_string($value)) return false;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new \DateTimeZone('Europe/Madrid'));
        return $date !== false && $date->format('Y-m-d H:i:s') === $value;
    }
}
