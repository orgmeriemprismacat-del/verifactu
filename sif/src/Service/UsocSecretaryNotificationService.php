<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * Commit SIF notification intent after BOTH journal and WEB agree.
 * Does not send SMTP or create a payment link/invoice.
 */
final class UsocSecretaryNotificationService
{
    public function __construct(
        private NotificationOutboxRepository $outbox,
        private UsocSecretaryNotificationPlan $plan
    ) {}

    /** Read-only operational status for secretary after browser reload. */
    public function status(\PDO $sifDb, array $enrollment): array
    {
        $idInsc = (int) ($enrollment['id_insc'] ?? 0);
        $validDesc = (int) ($enrollment['valid_desc'] ?? -1);
        if ($idInsc < 1 || !in_array($validDesc, [0, 1, 2], true)) {
            throw SifException::validation('Invalid USOC notice inspection identity');
        }
        $deliveries = [];
        $requestId = null;
        foreach (['ALUMNE', 'SECRETARIA'] as $recipient) {
            $key = 'NOTIFY|UC019|VALIDATION|ID_INSC:' . $idInsc
                . ($recipient === 'SECRETARIA' ? '|RECIPIENT:SECRETARIA' : '');
            $row = $this->outbox->findByIdempotencyKey($sifDb, $key);
            if ($row === null) {
                $deliveries[$recipient] = ['status' => 'NOT_QUEUED', 'uuid_notification' => null];
                continue;
            }
            $payload = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true, 32);
            if (!is_array($payload)
                || (string) ($row['IDEMPOTENCY_KEY'] ?? '') !== $key
                || ($row['RECIPIENT_TYPE'] ?? null) !== $recipient
                || ($row['TEMPLATE_CODE'] ?? null) !== 'USOC_VALIDATION_'
                    . ($validDesc === 1 ? 'APPROVED' : 'REJECTED') . '_' . $recipient
                || ($row['TEMPLATE_VERSION'] ?? null) !== 'v1'
                || !is_string($payload['request_id'] ?? null)
                || ($requestId !== null && $requestId !== $payload['request_id'])
                || (int) ($payload['inscription_id'] ?? 0) !== $idInsc
                || (int) ($payload['desired_valid_desc'] ?? 0) !== $validDesc
                || (string) ($payload['payment_model'] ?? '')
                    !== (string) ($enrollment['payment_model'] ?? '')
                || (int) ($payload['idpag'] ?? 0) !== (int) ($enrollment['idpag'] ?? 0)
            ) {
                throw SifException::conflict('USOC notification disagrees with WEB decision');
            }
            if (($payload['denial_offer'] ?? null) !== ($enrollment['denial_offer'] ?? null)) {
                throw SifException::conflict('USOC notice replacement offer changed');
            }
            $requestId = $payload['request_id'];
            $journalStmt = $sifDb->prepare(
                'SELECT ID_INSC, DESIRED_VALID_DESC, STATE '
                . 'FROM usoc_validation_decision WHERE REQUEST_ID = ?'
            );
            $journalStmt->execute([(string) ($payload['request_id'] ?? '')]);
            $journal = $journalStmt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($journal)
                || (int) ($journal['ID_INSC'] ?? 0) !== $idInsc
                || (int) ($journal['DESIRED_VALID_DESC'] ?? 0) !== $validDesc
                || (string) ($journal['STATE'] ?? '') !== 'COMMITTED') {
                throw SifException::conflict('USOC notice has no matching committed SIF decision');
            }
            $state = strtoupper(trim((string) ($row['STATUS'] ?? '')));
            if (!in_array($state, ['PENDING', 'SENDING', 'SENT', 'FAILED', 'CANCELLED'], true)) {
                throw SifException::conflict('Unknown USOC notice delivery state');
            }
            $deliveries[$recipient] = ['status' => $state,
                'uuid_notification' => (string) ($row['UUID_NOTIFICATION'] ?? '')];
        }
        $studentState = $deliveries['ALUMNE']['status'];
        return [
            'notification_status' => self::aggregate($deliveries),
            'notification_deliveries' => $deliveries,
            'notification_request_id' => $requestId,
            'payment_link_status' => !in_array($validDesc, [1, 2], true) ? 'NOT_APPLICABLE'
                : match ($studentState) {
                    // A combined novice review may have suppressed the URL.
                    // SMTP success is not proof that payment access is now allowed.
                    'SENT' => 'RECHECK_ENROLLMENT_ACCESS',
                    'SENDING' => 'DELIVERY_UNCONFIRMED',
                    'PENDING' => 'PENDING_DELIVERY',
                    'NOT_QUEUED' => 'NOT_QUEUED',
                    default => 'REVIEW_REQUIRED',
                },
        ];
    }

    public function enqueueCommitted(
        \PDO $sifDb,
        \PDO $webReadDb,
        string $requestId,
        string $actorId,
        int $idInsc,
        int $validDesc
    ): array {
        if ($sifDb->inTransaction()) {
            throw new \LogicException('USOC secretary notice must own the SIF transaction');
        }
        if ($idInsc < 1 || !in_array($validDesc, [1, 2], true)) {
            throw SifException::validation('Invalid USOC notification identity');
        }
        $webStmt = $webReadDb->prepare(
            'SELECT ID, IDPAG, CORREU, TIPUS_DESC, VALID_DESC, USOC_PAYMENT_MODEL, ENTITAT, `ANY`, MES, CURS, A_PAGAR '
            . 'FROM inscripcions WHERE ID = ? LIMIT 2'
        );
        $webStmt->execute([$idInsc]);
        $webRows = $webStmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($webRows) !== 1) {
            throw SifException::conflict('USOC secretary notification WEB source missing or ambiguous');
        }
        $web = $webRows[0];
        $offer = $validDesc === 2 ? (new UsocSecretaryDenialOffer())->validate($webReadDb, $web, $requestId) : null;
        $model = $offer['original_model'] ?? trim((string) ($web['USOC_PAYMENT_MODEL'] ?? ''));
        $idpag = (int) ($web['IDPAG'] ?? 0);
        if ((int) ($web['ID'] ?? 0) !== $idInsc
            || ($offer === null && (int) ($web['TIPUS_DESC'] ?? -1) !== 4)
            || (int) ($web['VALID_DESC'] ?? -1) !== $validDesc
            || $idpag <= 0
            || !in_array($model, ['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING'], true)
            || ($offer === null && $model === 'ENTITY_FINANCING'
                && strtoupper(trim((string) ($web['ENTITAT'] ?? ''))) !== 'USOC')) {
            throw SifException::conflict('USOC WEB state does not authorize this notice');
        }
        $messages = $this->plan->buildAll(
            $idInsc, $idpag, $model, $validDesc,
            (string) ($web['CORREU'] ?? ''), $requestId, $offer
        );

        $sifDb->beginTransaction();
        try {
            $stmt = $sifDb->prepare(
                'SELECT REQUEST_ID, ACTOR_ID, ID_INSC, DESIRED_VALID_DESC, STATE '
                . 'FROM usoc_validation_decision WHERE REQUEST_ID = ? FOR UPDATE'
            );
            $stmt->execute([$requestId]);
            $journal = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($journal)
                || (string) ($journal['ACTOR_ID'] ?? '') !== $actorId
                || (string) ($journal['REQUEST_ID'] ?? '') !== $requestId
                || (int) ($journal['ID_INSC'] ?? 0) !== $idInsc
                || (int) ($journal['DESIRED_VALID_DESC'] ?? 0) !== $validDesc
                || (string) ($journal['STATE'] ?? '') !== 'COMMITTED') {
                throw SifException::conflict('USOC notice requires actor-bound COMMITTED journal');
            }

            $deliveries = [];
            $reused = true;
            foreach ($messages as $recipient => $message) {
                // Retain ALUMNE's historical key and payload: adding the receipt
                // must never reset or resend an already SENT student notice.
                $result = $this->outbox->enqueue($sifDb, $message);
                $deliveries[$recipient] = $result;
                $reused = $reused && $result['idempotency_reused'];
            }
            $state = self::aggregate($deliveries);
            $sifDb->commit();
            return [
                'uuid_notification' => $deliveries['ALUMNE']['uuid_notification'],
                'status' => $state,
                'deliveries' => $deliveries,
                'idempotency_reused' => $reused,
                'delivery_sent' => $state === 'SENT',
                'payment_link_created' => false,
            ];
        } catch (\Throwable $exception) {
            if ($sifDb->inTransaction()) {
                $sifDb->rollBack();
            }
            throw $exception;
        }
    }

    /** SENT is an aggregate assertion about both original recipients. */
    private static function aggregate(array $deliveries): string
    {
        $states = array_column($deliveries, 'status');
        if (count(array_filter($states, static fn ($state) => $state === 'SENT')) === 2) return 'SENT';
        if (count(array_filter($states, static fn ($state) => $state === 'NOT_QUEUED')) === 2) return 'NOT_QUEUED';
        foreach (['SENDING', 'FAILED', 'CANCELLED'] as $priority) {
            if (in_array($priority, $states, true)) return $priority;
        }
        return 'PENDING';
    }
}
