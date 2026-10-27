<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-020b internal composition of the existing SIF and WEB projection steps.
 *
 * Do not expose this as a public route. It is not a payment fence and does not
 * implement case ACL, pricing, WEB authorization, HMAC or documentary storage.
 * All four projection services and any explicitly wired notification service
 * MUST enforce their own backend trust boundaries.
 * The WEB/SIF commits are not atomic; after a partial commit, ONLY reconcile()
 * can finish without rerunning the WEB CAS.
 */
final class SensitiveDiscountProjectionCoordinator
{
    public function __construct(
        private \Closure $prepare,
        private \Closure $acknowledge,
        private \Closure $applyWeb,
        private \Closure $finalizeSif,
        private ?\Closure $enqueueNotification = null
    ) {}

    /** Compose actual UC-020b services without implementing a competing writer. */
    public static function fromServices(
        SensitiveDiscountProjectionJournal $journal,
        ?SensitiveDiscountProjectionReconfirmation $reconfirmation,
        SensitiveDiscountWebProjectionWriter $webWriter,
        SensitiveDiscountProjectionFinalizer $finalizer,
        ?SensitiveDiscountNeutralNotificationOutboxService $notifications = null
    ): self {
        return new self(
            static fn (\PDO $db, string $actor, string $id, array $proposal): array =>
                $journal->prepare($db, $actor, $id, $proposal),
            static fn (\PDO $db, string $actor, string $id, array $proposal, string $proof, \DateTimeImmutable $now): array =>
                $reconfirmation===null?throw SifException::validation('Student price acceptance is retired.'): $reconfirmation->acknowledge($db, $actor, $id, $proposal, $proof, $now),
            static fn (\PDO $sif, \PDO $web, string $actor, string $id, array $proposal): array =>
                $webWriter->apply($sif, $web, $actor, $id, $proposal),
            static fn (\PDO $sif, \PDO $web, string $actor, string $id): array =>
                $finalizer->finalize($sif, $web, $actor, $id),
            $notifications === null ? null : static fn (\PDO $sif, \PDO $web, string $actor, string $id): array =>
                $notifications->enqueue($sif, $web, $actor, $id)
        );
    }

    /** Records the pending price projection in SIF; never reserves payment. */
    public function prepare(\PDO $sif, string $actor, string $requestId, array $proposal): array
    {
        self::identity($sif, null, $actor, $requestId);
        $result = ($this->prepare)($sif, $actor, $requestId, $proposal);
        self::assertStage($result, ['WAITING_RECONFIRMATION', 'READY_FOR_WEB'], false, $requestId);
        if (($result['requires_reconfirmation'] ?? null) !== ($proposal['needs_reconfirmation']??true)) {
            throw SifException::conflict('UC020b proposal was not marked for reconfirmation.');
        }
        return self::interim($result, ($result['requires_reconfirmation']??true));
    }

    /** Requires explicit, backend-verified price reconfirmation. */
    public function acknowledge(
        \PDO $sif, string $actor, string $requestId, array $proposal,
        string $opaqueProof, \DateTimeImmutable $now
    ): array {
        self::identity($sif, null, $actor, $requestId);
        if (strlen($opaqueProof) < 16 || strlen($opaqueProof) > 4096) {
            throw SifException::validation('UC020b confirmation proof is invalid.');
        }
        $result = ($this->acknowledge)($sif, $actor, $requestId, $proposal, $opaqueProof, $now);
        self::assertStage($result, ['READY_FOR_WEB'], false, $requestId);
        return self::interim($result, false);
    }

    /**
     * Apply WEB CAS once and finalize SIF only after WEB reports durable receipt.
     * If either commit is ambiguous the exception is propagated, NOT converted
     * to success. Retry through reconcile() first, never blind repeat of apply.
     */
    public function complete(
        \PDO $sif, \PDO $web, string $actor, string $requestId, array $proposal
    ): array {
        self::identity($sif, $web, $actor, $requestId);
        $applied = ($this->applyWeb)($sif, $web, $actor, $requestId, $proposal);
        self::assertStage($applied, ['WEB_APPLIED_AWAITING_SIF'], true, $requestId);
        if (!isset($applied['receipt']) || !is_array($applied['receipt'])
            || ($applied['receipt']['committed'] ?? null) !== true) {
            throw SifException::conflict('UC020b WEB writer did not return a verified durable receipt.');
        }
        $done = ($this->finalizeSif)($sif, $web, $actor, $requestId);
        self::assertStage($done, ['DONE'], true, $requestId);
        return $this->completePostCommit($sif, $web, $actor, $requestId, $done);
    }

    /**
     * Crash/timeout recovery after possibly committed WEB CAS: no second WEB
     * mutation is attempted. Finalizer itself must read an authentic WEB receipt
     * and keep a verified all-channel payment fence until DONE is committed.
     */
    public function reconcile(\PDO $sif, \PDO $web, string $actor, string $requestId): array
    {
        self::identity($sif, $web, $actor, $requestId);
        $done = ($this->finalizeSif)($sif, $web, $actor, $requestId);
        self::assertStage($done, ['DONE'], true, $requestId);
        return $this->completePostCommit($sif, $web, $actor, $requestId, $done);
    }

    /**
     * Independent recovery for notification AFTER a verified SIF DONE.
     * Unlike reconcile(), this never rechecks the price finalizer or WEB CAS:
     * payment may already have happened legitimately after DONE. The outbox
     * service MUST independently verify REVIEW/DONE, PRICE_PROJECTION/DONE,
     * the WEB receipt, actor permission and the approved template.
     */
    public function reconcileNotification(
        \PDO $sif, \PDO $web, string $actor, string $requestId
    ): array {
        self::identity($sif, $web, $actor, $requestId);
        $queued=$this->enqueueChecked($sif, $web, $actor, $requestId);
        return [
            'request_id'=>$requestId,'uuid_validation'=>$queued['uuid_validation'],
            'status' => 'NOTIFICATION_RECORDED',
            'notification_recorded' => true,
            'notification_delivery_performed' => false,
            'payment_enabled' => false,
        ];
    }

    /**
     * The price is already durable here. A later queue failure cannot undo
     * WEB+SIF or be resolved with a repeated WEB CAS. An unconfigured outbox
     * preserves the historical DONE response without any notice side effect.
     */
    private function completePostCommit(
        \PDO $sif, \PDO $web, string $actor, string $requestId, array $done
    ): array {
        $safe = self::done($done);
        if ($this->enqueueNotification === null) {
            return $safe;
        }
        $this->enqueueChecked($sif, $web, $actor, $requestId, $safe['uuid_validation']);
        $safe['notification_recorded'] = true;
        $safe['notification_delivery_performed'] = false;
        return $safe;
    }

    /** Restricted post-commit outbox. No receiver, private reason or notification UUID escapes. */
    private function enqueueChecked(\PDO $sif, \PDO $web, string $actor, string $requestId, ?string $validation=null): array
    {
        if ($this->enqueueNotification === null) {
            throw SifException::unavailable('UC020b notification service not configured.');
        }
        if ($sif->inTransaction() || $web->inTransaction()) {
            throw SifException::conflict('UC020b notification requires committed WEB and SIF transactions.');
        }
        try {
            $queued = ($this->enqueueNotification)($sif, $web, $actor, $requestId);
        } catch (\Throwable $error) {
            throw new SifException(
                'UC020b price committed; notification needs idempotent reconciliation.',
                409,
                $error
            );
        }
        if (!is_array($queued)
            || ($queued['request_id'] ?? null)!==$requestId
            || !is_string($queued['uuid_validation'] ?? null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$queued['uuid_validation'])!==1
            || ($validation!==null && $queued['uuid_validation']!==$validation)
            || !is_string($queued['uuid_notification'] ?? null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
                $queued['uuid_notification']) !== 1
            || !is_string($queued['status'] ?? null)
            || preg_match('/^[A-Z][A-Z0-9_]{1,39}$/D', $queued['status']) !== 1
            || !is_bool($queued['idempotency_reused'] ?? null)
            || ($queued['delivery_performed'] ?? null) !== false
            || ($queued['payment_enabled'] ?? null) !== false) {
            throw SifException::conflict('UC020b committed projection has unconfirmed notification outbox.');
        }
        return $queued;
    }

    private static function identity(\PDO $sif, ?\PDO $web, string $actor, string $requestId): void
    {
        if (trim($actor) === '' || strlen($actor) > 100
            || preg_match('/^[A-Za-z0-9._:-]{8,120}$/D', $requestId) !== 1) {
            throw SifException::validation('UC020b coordinator identity is invalid.');
        }
        if ($sif->inTransaction() || ($web !== null && $web->inTransaction())) {
            throw SifException::conflict('UC020b coordinator will not borrow database transactions.');
        }
    }

    /** Distinguish real phase success from a future or malformed adapter response. */
    private static function assertStage(
        mixed $result, array $statuses, bool $webApplied,
        string $requestId
    ): void {
        if (!is_array($result)
            || !in_array($result['status'] ?? null, $statuses, true)
            || ($result['payment_enabled'] ?? null) !== false
            || ($result['web_applied'] ?? null) !== $webApplied
            || !is_bool($result['idempotency_reused'] ?? null)
            || ($result['request_id'] ?? null) !== $requestId) {
            throw SifException::conflict('UC020b service response violates the durable stage contract.');
        }
    }

    /** Prevent an adapter from accidentally serializing protected case data. */
    private static function interim(array $result, bool $needsReconfirmation): array
    {
        $safe = [
            'request_id' => $result['request_id'],
            'status' => $result['status'],
            'idempotency_reused' => $result['idempotency_reused'],
            'web_applied' => false,
            'payment_enabled' => false,
        ];
        if (isset($result['uuid_validation'])) {
            if (!is_string($result['uuid_validation'])
                || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $result['uuid_validation']) !== 1) {
                throw SifException::conflict('UC020b stage has invalid validation binding.');
            }
            $safe['uuid_validation'] = $result['uuid_validation'];
        }
        $safe['requires_reconfirmation'] = $needsReconfirmation;
        return $safe;
    }

    private static function done(array $result): array
    {
        if (!is_string($result['uuid_validation'] ?? null)
            || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $result['uuid_validation']) !== 1) {
            throw SifException::conflict('UC020b finalization returned an invalid case id.');
        }
        return [
            'request_id'=>$result['request_id'],
            'uuid_validation' => (string)($result['uuid_validation'] ?? ''),
            'status' => 'DONE',
            'idempotency_reused' => $result['idempotency_reused'],
            'web_applied' => true,
            'payment_enabled' => false,
        ];
    }
}
