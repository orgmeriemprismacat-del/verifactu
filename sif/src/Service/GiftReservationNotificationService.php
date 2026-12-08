<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

final class GiftReservationNotificationService
{
    public function __construct(private NotificationOutboxRepository $outbox)
    {
    }

    public function enqueueBundle(
        \PDO $db,
        array $snapshot,
        bool $reservationCreated = false,
        array $internalContentHashes = []
    ): array {
        // The entire bundle is persisted atomically before WEB may claim any mail.
        $ownsTransaction = !$db->inTransaction();
        if ($ownsTransaction && !$db->beginTransaction()) {
            throw new \RuntimeException('Gift reservation notification transaction could not start');
        }
        try {
            $result = $this->enqueueBundleInTransaction($db, $snapshot, $reservationCreated, $internalContentHashes);
            if ($ownsTransaction && !$db->commit()) {
                throw new \RuntimeException('Gift reservation notification transaction not committed');
            }
            return $result;
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    private function enqueueBundleInTransaction(
        \PDO $db,
        array $snapshot,
        bool $reservationCreated,
        array $internalContentHashes
    ): array {
        $gift = $snapshot['gift'] ?? null;
        if (!is_array($gift)) {
            throw SifException::validation('Invalid gift reservation notification snapshot');
        }

        $giftId = $this->positiveInt($gift['ID'] ?? null, 'gift.ID');
        $buyerEmail = strtolower(trim((string) ($gift['MAILC'] ?? '')));
        if ($buyerEmail === '' || !filter_var($buyerEmail, FILTER_VALIDATE_EMAIL)) {
            throw SifException::validation('Invalid gift reservation buyer email');
        }

        $courseCode = trim((string) ($gift['CCURS'] ?? ''));
        $courseTitle = trim((string) ($gift['NOM_CURS'] ?? ''));
        $amount = $this->money($gift['IMPORT'] ?? null);
        if ($courseCode === '' || $courseTitle === '') {
            throw SifException::validation('Missing gift reservation course identity');
        }

        $basePayload = [
            'source_type' => 'REGAL',
            'gift_id' => $giftId,
            'course_code' => $courseCode,
            'course_title' => $courseTitle,
            'amount' => $amount,
            'currency' => 'EUR',
            'gift_code_in_payload' => false,
        ];

        $definitions = [
            [
                'message_code' => 'GIFT_RESERVATION_BUYER_CONFIRMATION',
                'recipient_type' => 'COMPRADOR',
                'recipient_hash' => hash('sha256', $buyerEmail),
                'recipient_resolution' => 'LEGACY_GIFT_BUYER_EMAIL_HASH',
            ],
            [
                'message_code' => 'GIFT_RESERVATION_INTERNAL_CONFIRMATION',
                'recipient_type' => 'GESTIO',
                'recipient_hash' => hash('sha256', 'gestio@prisma.cat'),
                'recipient_resolution' => 'STATIC_GESTIO_EMAIL_HASH',
            ],
        ];

        $webmasterCode = 'GIFT_RESERVATION_WEBMASTER_CONFIRMATION';
        $gestioShortCode = 'GIFT_RESERVATION_INTERNAL_GESTIO_SHORT';
        $buyerKey = 'NOTIFY|GIFT_RESERVATION_BUYER_CONFIRMATION|GIFT:' . $giftId;
        $gestioKey = 'NOTIFY|GIFT_RESERVATION_INTERNAL_CONFIRMATION|GIFT:' . $giftId;
        $webmasterKey = 'NOTIFY|' . $webmasterCode . '|GIFT:' . $giftId;
        $gestioShortKey = 'NOTIFY|' . $gestioShortCode . '|GIFT:' . $giftId;
        $hasOriginal = $this->outbox->findByIdempotencyKey($db, $buyerKey) !== null
            || $this->outbox->findByIdempotencyKey($db, $gestioKey) !== null;
        $hasWebmaster = $this->outbox->findByIdempotencyKey($db, $webmasterKey) !== null;
        $hasShort = $this->outbox->findByIdempotencyKey($db, $gestioShortKey) !== null;

        // Only the signed live creation path may initialize an empty bundle.
        // An older reservation with no outbox cannot prove SMTP was never sent.
        if (!$hasOriginal && !$hasWebmaster && !$hasShort && !$reservationCreated) {
            throw SifException::conflict('Gift reservation without notification evidence requires reconciliation');
        }
        $extendedBundle = $hasShort || (!$hasOriginal && !$hasWebmaster && $reservationCreated);
        $webmasterRequired = $hasWebmaster || $extendedBundle;
        if ($extendedBundle) {
            // Validate every content fingerprint before any write. Historic two/three-mail
            // bundles keep their exact payload and never acquire short notices.
            foreach (['GIFT_RESERVATION_INTERNAL_CONFIRMATION', $gestioShortCode, $webmasterCode] as $code) {
                if (!is_string($internalContentHashes[$code] ?? null)
                    || preg_match('/^[a-f0-9]{64}$/D', $internalContentHashes[$code]) !== 1) {
                    throw SifException::validation('Missing gift reservation internal content fingerprint');
                }
            }
            array_unshift($definitions, [
                'message_code' => $gestioShortCode,
                'recipient_type' => 'GESTIO',
                'recipient_hash' => hash('sha256', 'gestio@prisma.cat'),
                'recipient_resolution' => 'STATIC_GESTIO_EMAIL_HASH',
            ]);
        }
        if ($webmasterRequired) {
            array_unshift($definitions, [
                'message_code' => $webmasterCode,
                'recipient_type' => 'WEBMASTER',
                'recipient_hash' => hash('sha256', 'webmaster@formacio.prisma.cat'),
                'recipient_resolution' => 'STATIC_WEBMASTER_EMAIL_HASH',
            ]);
        }

        $notifications = [];
        $previousShortSubjects = [];
        foreach ($definitions as $definition) {
            $messageCode = $definition['message_code'];
            $contentIdentity = [];
            if ($extendedBundle && $messageCode !== 'GIFT_RESERVATION_BUYER_CONFIRMATION') {
                // Outbox idempotency compares payloads; a changed render is a
                // conflict, never an updated message or an automatic resend.
                $fingerprint = $internalContentHashes[$messageCode];
                if (in_array($messageCode, [$gestioShortCode, $webmasterCode], true)) {
                    $previousShortSubjects[$messageCode] = false;
                    $previousFingerprint = $internalContentHashes[$messageCode . '_PREVIOUS_SUBJECT'] ?? null;
                    if ($previousFingerprint !== null && (!is_string($previousFingerprint)
                        || preg_match('/^[a-f0-9]{64}$/D', $previousFingerprint) !== 1)) {
                        throw SifException::validation('Invalid previous gift notice fingerprint');
                    }
                    $existing = $this->outbox->findByIdempotencyKey(
                        $db, 'NOTIFY|' . $messageCode . '|GIFT:' . $giftId
                    );
                    if ($existing !== null) {
                        $existingPayload = json_decode((string) $existing['PAYLOAD_JSON'], true);
                        $storedFingerprint = $existingPayload['internal_content_sha256'] ?? null;
                        // Only accept the exact historical render reconstructed by the caller.
                        // enqueue() still validates every immutable field, including recipient.
                        if (is_string($storedFingerprint) && !hash_equals($storedFingerprint, $fingerprint)
                            && is_string($previousFingerprint) && hash_equals($storedFingerprint, $previousFingerprint)) {
                            $fingerprint = $previousFingerprint;
                            $previousShortSubjects[$messageCode] = true;
                        }
                    }
                }
                $contentIdentity['internal_content_sha256'] = $fingerprint;
            }
            $queued = $this->outbox->enqueue($db, [
                'idempotency_key' => 'NOTIFY|' . $messageCode . '|GIFT:' . $giftId,
                'template_code' => $messageCode,
                'template_version' => 'v1',
                'recipient_type' => $definition['recipient_type'],
                'recipient_hash' => $definition['recipient_hash'],
                'correlation_id' => 'GIFT_RESERVATION|' . $giftId,
                'payload' => $basePayload + [
                    'message_code' => $messageCode,
                    'recipient_resolution' => $definition['recipient_resolution'],
                ] + $contentIdentity,
            ]);

            $notifications[] = [
                'message_code' => $messageCode,
                'uuid_notification' => $queued['uuid_notification'],
                'status' => $queued['status'],
                'idempotency_reused' => $queued['idempotency_reused'],
            ];
        }

        return [
            'gift_id' => $giftId,
            'webmaster_required' => $webmasterRequired,
            'gestio_short_required' => $extendedBundle,
            'previous_short_subjects' => $previousShortSubjects,
            'notifications' => $notifications,
        ];
    }

    private function positiveInt(mixed $value, string $label): int
    {
        if (!is_numeric($value) || (int) $value <= 0) {
            throw SifException::validation('Invalid ' . $label);
        }

        return (int) $value;
    }

    private function money(mixed $value): string
    {
        if (!is_numeric($value) || (float) $value <= 0) {
            throw SifException::validation('Invalid gift reservation amount');
        }

        return number_format((float) $value, 2, '.', '');
    }
}
