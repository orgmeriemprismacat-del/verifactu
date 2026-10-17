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
        $key = 'NOTIFY|UC019|VALIDATION|ID_INSC:' . $idInsc;
        $row = $this->outbox->findByIdempotencyKey($sifDb, $key);
        if ($row === null) {
            return [
                'notification_status' => 'NOT_QUEUED',
                'payment_link_status' => in_array($validDesc, [1, 2], true)
                    ? 'NOT_QUEUED' : 'NOT_APPLICABLE',
            ];
        }
        $payload = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true, 32);
        if (!is_array($payload)
            || (string) ($row['IDEMPOTENCY_KEY'] ?? '') !== $key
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
        return [
            'notification_status' => $state,
            'payment_link_status' => !in_array($validDesc, [1, 2], true) ? 'NOT_APPLICABLE'
                : match ($state) {
                    'SENT' => 'INCLUDED_IN_NOTICE',
                    'SENDING' => 'DELIVERY_UNCONFIRMED',
                    'PENDING' => 'PENDING_DELIVERY',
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
        $message = $this->plan->build(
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

            $result = $this->outbox->enqueue($sifDb, $message);
            $sifDb->commit();
            return [
                'uuid_notification' => $result['uuid_notification'],
                'status' => $result['status'],
                'idempotency_reused' => $result['idempotency_reused'],
                'delivery_sent' => $result['status'] === 'SENT',
                'payment_link_created' => false,
            ];
        } catch (\Throwable $exception) {
            if ($sifDb->inTransaction()) {
                $sifDb->rollBack();
            }
            throw $exception;
        }
    }
}
