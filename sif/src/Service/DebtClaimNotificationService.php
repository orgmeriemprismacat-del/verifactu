<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

final class DebtClaimNotificationService
{
    public function __construct(
        private NotificationOutboxRepository $outbox
    ) {
    }

    public function enqueue(
        \PDO $db,
        array $case,
        array $event
    ): array {
        $uuidCase = $this->uuid(
            $case['UUID_CASE'] ?? null,
            'case UUID'
        );
        $uuidEvent = $this->uuid(
            $event['UUID_EVENT'] ?? null,
            'event UUID'
        );
        if (!$db->inTransaction() || ($case['STATE']??null)!=='OPEN'
            || ($event['UUID_CASE']??null)!==$uuidCase || ($event['EVENT_TYPE']??null)!=='NOTICE'
            || ($event['RESULT']??null)!=='REQUESTED') {
            throw SifException::conflict('Debt claim notice requires an open case and its transactional requested event');
        }
        $stage = strtoupper(trim((string) (
            $event['STAGE'] ?? ''
        )));
        if (!in_array(
            $stage,
            ['FIRST', 'COURSE_END', 'FINAL', 'DEFAULTER'],
            true
        )) {
            throw SifException::validation(
                'Invalid debt claim notification stage'
            );
        }

        $recipientHash = strtolower(trim((string) (
            $case['PAYER_KEY_HASH'] ?? ''
        )));
        if (preg_match('/^[a-f0-9]{64}$/D', $recipientHash) !== 1) {
            throw SifException::validation(
                'Debt claim notification requires canonical payer identity'
            );
        }

        $recipientType = strtoupper(trim((string) (
            $case['PAYER_TYPE'] ?? 'LEGACY_PAYER'
        )));
        if ($recipientType === '') {
            $recipientType = 'LEGACY_PAYER';
        }

        $eventPayload = json_decode(
            (string) ($event['PAYLOAD_JSON'] ?? '{}'),
            true
        );
        if (!is_array($eventPayload) || ($eventPayload['stage']??null)!==$stage
            || ($eventPayload['source_type']??null)!==($case['SOURCE_TYPE']??null)
            || ($eventPayload['source_id']??null)!==($case['SOURCE_ID']??null)
            || !is_string($eventPayload['payer_key_hash']??null)
            || strtolower(trim($eventPayload['payer_key_hash']))!==$recipientHash) {
            throw SifException::conflict('Debt claim notification source differs');
        }
        $reasonCode = strtoupper(trim((string) (
            $eventPayload['reason_code']
                ?? $case['REASON_CODE']
                ?? 'LEGACY_CLAIM_NOTICE'
        )));

        return $this->outbox->enqueue($db, [
            'idempotency_key' => 'NOTIFY|UC012|' . $uuidEvent,
            'template_code' => 'UC012_DEBT_CLAIM_' . $stage,
            'template_version' => 'v1',
            'recipient_type' => $recipientType,
            'recipient_hash' => $recipientHash,
            'correlation_id' => (string) $case['CORRELATION_ID'],
            'uuid_factura' => $case['UUID_FACTURA'] ?? null,
            'payload' => [
                'source_type' => (string) $case['SOURCE_TYPE'],
                'source_id' => (string) $case['SOURCE_ID'],
                'uuid_case' => $uuidCase,
                'uuid_event' => $uuidEvent,
                'stage' => $stage,
                'policy_version' => (string) $case['POLICY_VERSION'],
                'reason_code' => $reasonCode,
                'recipient_resolution' => 'LEGACY_WRITER_AT_DELIVERY',
                'contains_raw_recipient' => false,
            ],
        ]);
    }

    private function uuid(mixed $value, string $label): string
    {
        $value = strtolower(trim((string) $value));
        if (preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
            $value
        ) !== 1) {
            throw SifException::validation(
                'Invalid debt claim notification ' . $label
            );
        }

        return $value;
    }
}
