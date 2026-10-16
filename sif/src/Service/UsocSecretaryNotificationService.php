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
            'SELECT ID, IDPAG, CORREU, TIPUS_DESC, VALID_DESC, USOC_PAYMENT_MODEL, ENTITAT '
            . 'FROM inscripcions WHERE ID = ? LIMIT 2'
        );
        $webStmt->execute([$idInsc]);
        $webRows = $webStmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($webRows) !== 1) {
            throw SifException::conflict('USOC secretary notification WEB source missing or ambiguous');
        }
        $web = $webRows[0];
        $model = trim((string) ($web['USOC_PAYMENT_MODEL'] ?? ''));
        $idpag = (int) ($web['IDPAG'] ?? 0);
        if ((int) ($web['ID'] ?? 0) !== $idInsc
            || (int) ($web['TIPUS_DESC'] ?? -1) !== 4
            || (int) ($web['VALID_DESC'] ?? -1) !== $validDesc
            || $idpag <= 0
            || !in_array($model, ['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING'], true)
            || ($model === 'ENTITY_FINANCING'
                && strtoupper(trim((string) ($web['ENTITAT'] ?? ''))) !== 'USOC')) {
            throw SifException::conflict('USOC WEB state does not authorize this notice');
        }
        $message = $this->plan->build(
            $idInsc, $idpag, $model, $validDesc,
            (string) ($web['CORREU'] ?? ''), $requestId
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
