<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Journal SIF -> conditional WEB mutation -> journal COMMITTED. */
final class UsocSecretaryValidationService
{
    public function __construct(
        private UsocValidationDecisionService $decisions,
        private UsocSecretaryLegacyWriter $webWriter,
        private UsocSecretaryNotificationService $notifications
    ) {}

    public function preview(\PDO $sifDb, \PDO $webDb, int $idInsc): array
    {
        $enrollment = $this->webWriter->inspect($webDb, $idInsc);
        return array_merge($enrollment, $this->notifications->status($sifDb, $enrollment));
    }

    public function pending(\PDO $webDb, int $afterId = 0): array
    {
        return $this->webWriter->pending($webDb, $afterId);
    }

    public function decide(
        \PDO $sifDb,
        \PDO $webReadDb,
        \PDO $webWriteDb,
        string $requestId,
        int $idInsc,
        int $desired,
        string $actorId,
        array $roles
    ): array {
        // The journal and notification use one canonical UUID. Reject before
        // touching WEB; a free-form ID could otherwise commit then fail enqueue.
        if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $requestId) !== 1
            || $idInsc <= 0 || !in_array($desired, [1, 2], true)
            || trim($actorId) === '') {
            throw SifException::validation('Invalid secretary USOC decision identity');
        }
        // Do not open SIF journal for non-USOC discount categories.
        $current = $this->webWriter->inspect($webReadDb, $idInsc);
        if ($current['valid_desc'] !== 0 && $current['valid_desc'] !== $desired) {
            throw SifException::conflict('This enrollment has an incompatible prior decision');
        }

        if ($current['valid_desc'] === 0) {
            (new UsocSecretaryDenialOffer())->assertNoSifEffects($sifDb, $idInsc, $current['idpag'], $webReadDb);
        }

        // An old MyISAM WEB cannot support the required rollback/CAS. Check
        // before leaving a REQUESTED journal in the fiscal database.
        $this->webWriter->assertTransactionalWeb($webWriteDb);
        // Persist the identity/actor/direction before the WEB mutation.
        $begin = $this->decisions->begin(
            $sifDb, $webReadDb, $requestId, $idInsc, $desired, $actorId, $roles
        );
        if (($begin['tracked'] ?? false) !== true
            || ($begin['request_id'] ?? null) !== $requestId
            || ($begin['id_insc'] ?? null) !== $idInsc
            || ($begin['desired_valid_desc'] ?? null) !== $desired) {
            throw SifException::conflict('SIF USOC journal did not bind the secretary request');
        }
        $state = (string) ($begin['state'] ?? '');
        if ($state === 'REVIEW_REQUIRED') {
            throw SifException::conflict('USOC validation requires reconciliation before retry');
        }
        if ($state === 'REQUESTED') {
            if (($begin['should_apply_legacy'] ?? false) !== true) {
                throw SifException::conflict('USOC journal and WEB state require review');
            }
            // Once WEB has committed, never repeat this write with a new requestId.
            // A timeout after this point is recoverable with the same requestId.
            (new UsocSecretaryDenialOffer())->assertNoSifEffects($sifDb, $idInsc, $current['idpag'], $webReadDb);
            $this->webWriter->apply($webWriteDb, $idInsc, $desired, $requestId);
        } elseif ($state !== 'COMMITTED') {
            throw SifException::conflict('Unexpected USOC journal state');
        }

        $completed = $this->decisions->complete($sifDb, $webReadDb, $requestId, $actorId);
        if (($completed['tracked'] ?? false) !== true
            || ($completed['request_id'] ?? null) !== $requestId
            || ($completed['id_insc'] ?? null) !== $idInsc
            || ($completed['desired_valid_desc'] ?? null) !== $desired
            || ($completed['state'] ?? null) !== 'COMMITTED') {
            throw SifException::conflict('USOC secretary decision requires journal reconciliation');
        }
        // If the first response died between COMMITTED and outbox insertion,
        // the same requestId recovers here without repeating the WEB update.
        // Never claim that a queued item was delivered by SMTP.
        $notice = $this->notifications->enqueueCommitted(
            $sifDb, $webReadDb, $requestId, $actorId, $idInsc, $desired
        );
        return [
            'denial_offer' => $this->webWriter->inspect($webReadDb, $idInsc)['denial_offer'],
            'notification_status' => $notice['status'],
            'notification_deliveries' => $notice['deliveries'],
            'uuid_notification' => $notice['uuid_notification'],
            'notification_idempotency_reused' => $notice['idempotency_reused'],
            'payment_link_created' => false,
            'request_id' => $requestId,
            'id_insc' => $idInsc,
            'valid_desc' => $desired,
            'payment_model' => $current['payment_model'],
            'state' => 'COMMITTED',
            'idempotency_reused' => $state === 'COMMITTED',
            // Notification has its own outbox/workflow; never claim mail was sent.
            'notification_sent' => false,
            'next_step' => 'REVIEW_NOTIFICATION_OR_PAYMENT_LINK',
        ];
    }
}
