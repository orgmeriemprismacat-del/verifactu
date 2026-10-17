<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\CommercialEntitlementReplayEvidence;
use Prisma\Sif\Domain\GiftEntitlementTransitionGuard;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

final class CommercialEntitlementRepository
{
    public function __construct(private UuidGenerator $uuids)
    {
    }

    public static function unclaimedGiftHolderKey(string $codeHash): string
    {
        $codeHash = strtolower(trim($codeHash));
        if (!preg_match('/^[a-f0-9]{64}$/D', $codeHash)) {
            throw SifException::validation('Invalid entitlement code hash');
        }

        return 'gift:unclaimed:' . $codeHash;
    }

    public function findByCodeHash(\PDO $db, string $codeHash, bool $forUpdate = false): ?array
    {
        $codeHash = strtolower(trim($codeHash));
        if (!preg_match('/^[a-f0-9]{64}$/D', $codeHash)) {
            throw SifException::validation('Invalid entitlement code hash');
        }

        $sql = 'SELECT * FROM commercial_entitlement WHERE CODE_HASH = ?';
        if ($forUpdate) {
            // In autocommit mode MySQL releases this row lock immediately.
            // Never let a consumer mistake an unlocked lookup for a
            // transactional claim/consume serialization point.
            GiftEntitlementTransitionGuard::requireTransaction($db);
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([$codeHash]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * Revalidate the original, unique ISSUE event for an already issued
     * GIFT while the caller holds the entitlement lock/transaction.
     * Other entitlement families are out of scope and cannot pass.
     * No database mutation and no retrospective audit-event synthesis.
     */
    /**
     * UC-117 GIFT preview: check original ISSUE evidence without locks or
     * mutation. This is informational only; reserve/redeem must revalidate
     * the same right under their existing InnoDB transaction and row lock.
     */
    public function assertIssuedGiftEventReadOnly(
        \PDO $db,
        array $entitlement,
        string $originUuidOperation,
        string $causationId
    ): void {
        $this->assertGift($entitlement);
        $uuid = trim((string) ($entitlement['UUID_ENTITLEMENT'] ?? ''));
        if ($uuid === '') {
            throw SifException::conflict('GIFT_ISSUE_UUID_MISSING');
        }
        $stmt = $db->prepare(
            "SELECT * FROM commercial_entitlement_event
             WHERE UUID_ENTITLEMENT = ? AND ACTION = 'ISSUE'
             ORDER BY RECORDED_AT DESC LIMIT 2"
        );
        $stmt->execute([$uuid]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1) {
            throw SifException::conflict('GIFT_ISSUE_EVENT_NOT_UNIQUE');
        }
        CommercialEntitlementReplayEvidence::assertIssued(
            $entitlement, $rows[0], $originUuidOperation, $causationId
        );
    }

    public function assertIssuedGiftEvent(
        \PDO $db,
        array $entitlement,
        string $originUuidOperation,
        string $causationId
    ): void {
        $this->assertGift($entitlement);
        GiftEntitlementTransitionGuard::requireTransaction($db);
        $uuid = trim((string) ($entitlement['UUID_ENTITLEMENT'] ?? ''));
        if ($uuid === '') {
            throw SifException::conflict('GIFT_ISSUE_UUID_MISSING');
        }
        $stmt = $db->prepare(
            "SELECT * FROM commercial_entitlement_event
             WHERE UUID_ENTITLEMENT = ? AND ACTION = 'ISSUE'
             ORDER BY RECORDED_AT DESC LIMIT 2 FOR UPDATE"
        );
        $stmt->execute([$uuid]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1) {
            throw SifException::conflict('GIFT_ISSUE_EVENT_NOT_UNIQUE');
        }
        CommercialEntitlementReplayEvidence::assertIssued(
            $entitlement, $rows[0], $originUuidOperation, $causationId
        );
    }

    public function claimGiftHolder(
        \PDO $db,
        array $entitlement,
        string $codeHash,
        string $canonicalPartyKey,
        string $correlationId,
        string $actorId,
        string $idempotencyKey,
        ?\DateTimeImmutable $now = null
    ): array {
        $this->assertGift($entitlement);

        $canonicalPartyKey = trim($canonicalPartyKey);
        if ($canonicalPartyKey === '' || strlen($canonicalPartyKey) > 100) {
            throw SifException::validation('Invalid canonical gift holder');
        }

        $current = trim((string) ($entitlement['HOLDER_PARTY_KEY'] ?? ''));
        if ($current === $canonicalPartyKey) {
            // A holder is claimed once for the life of the GIFT, but a new
            // enrollment after an authorized RELEASE may have a NEW request
            // idempotency key. Prove the original, unique CLAIM event rather
            // than falsely tying holder ownership to a future reservation.
            $this->assertClaimedHolder(
                $db, $entitlement, $codeHash, $canonicalPartyKey
            );
            return [
                'holder_party_key' => $canonicalPartyKey,
                'reused' => true,
            ];
        }

        $expectedUnclaimed = self::unclaimedGiftHolderKey($codeHash);
        $canonicalCodeHash = strtolower(trim($codeHash));
        // A stale or mismatched entitlement snapshot must not claim a gift
        // with a different immutable code, even when its legacy holder key
        // happens to match. This is separate from holder authorization.
        if (!hash_equals($canonicalCodeHash, strtolower((string) ($entitlement['CODE_HASH'] ?? '')))) {
            throw SifException::conflict('Gift entitlement code changed before claim');
        }
        $status = strtoupper((string) ($entitlement['STATUS'] ?? ''));
        if ($current !== $expectedUnclaimed
            || !in_array($status, ['ISSUED', 'ACTIVE'], true)
        ) {
            throw SifException::conflict(
                'Gift entitlement is already claimed or cannot change holder.'
            );
        }

        // CLAIM and its event must commit atomically; expired gifts cannot
        // acquire a new holder.
        GiftEntitlementTransitionGuard::requireTransaction($db);
        GiftEntitlementTransitionGuard::requireUnexpired($entitlement, $now);
        $statement = $db->prepare(
            'UPDATE commercial_entitlement
             SET HOLDER_PARTY_KEY = ?
             WHERE UUID_ENTITLEMENT = ?
               AND HOLDER_PARTY_KEY = ?
               AND STATUS = ?
               AND CODE_HASH = ?
               AND ENTITLEMENT_TYPE = ?
               AND (EXPIRES_AT IS NULL OR EXPIRES_AT > UTC_TIMESTAMP())'
        );
        $statement->execute([
            $canonicalPartyKey,
            (string) $entitlement['UUID_ENTITLEMENT'],
            $expectedUnclaimed,
            $status,
            $canonicalCodeHash,
            'GIFT',
        ]);
        if ($statement->rowCount() !== 1) {
            throw SifException::conflict('Gift holder changed concurrently');
        }

        $at = $this->utc($now);
        $this->appendEvent($db, [
            'uuid_entitlement' => (string) $entitlement['UUID_ENTITLEMENT'],
            'action' => 'CLAIM',
            'result' => 'SUCCESS',
            'from_status' => $status,
            'to_status' => $status,
            'uuid_operation' => null,
            'actor_type' => 'SYSTEM',
            'actor_id' => $actorId,
            'correlation_id' => $correlationId,
            'causation_id' => $idempotencyKey,
            'reason_code' => 'UC018_CLAIM_HOLDER',
            'changeset' => [
                'previous_holder_state' => 'UNCLAIMED',
                'holder_key_hash' => hash('sha256', $canonicalPartyKey),
            ],
            'occurred_at' => $at,
        ]);

        return [
            'holder_party_key' => $canonicalPartyKey,
            'reused' => false,
        ];
    }

    /**
     * Revalidation of an existing claimed GIFT holder. An original successful
     * CLAIM is unique per gift, but future reservations/requests need not
     * share the original claim CAUSATION_ID. No state transition is made.
     */
    public function assertClaimedHolder(
        \PDO $db,
        array $entitlement,
        string $codeHash,
        string $canonicalPartyKey
    ): void {
        $this->assertGift($entitlement);
        GiftEntitlementTransitionGuard::requireTransaction($db);
        $uuid = trim((string) ($entitlement['UUID_ENTITLEMENT'] ?? ''));
        if ($uuid === '') {
            throw SifException::conflict('GIFT_CLAIM_UUID_MISSING');
        }
        $stmt = $db->prepare(
            "SELECT * FROM commercial_entitlement_event
             WHERE UUID_ENTITLEMENT = ? AND ACTION = 'CLAIM'
             ORDER BY RECORDED_AT DESC LIMIT 2 FOR UPDATE"
        );
        $stmt->execute([$uuid]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1) {
            throw SifException::conflict('GIFT_CLAIM_EVIDENCE_NOT_UNIQUE');
        }
        $event = $rows[0];
        $originalCause = trim((string) ($event['CAUSATION_ID'] ?? ''));
        if ($originalCause === '') {
            throw SifException::conflict('GIFT_CLAIM_CAUSATION_MISSING');
        }
        CommercialEntitlementReplayEvidence::assertClaimed(
            $entitlement, $event, $codeHash, $canonicalPartyKey, $originalCause
        );
    }

    public function reserve(
        \PDO $db,
        array $entitlement,
        string $correlationId,
        string $actorId,
        string $idempotencyKey,
        ?\DateTimeImmutable $now = null
    ): array {
        $this->assertGift($entitlement);
        $status = strtoupper((string) $entitlement['STATUS']);

        if ($status === 'RESERVED') {
            $event = $this->findEquivalentEvent($db, (string) $entitlement['UUID_ENTITLEMENT'], 'RESERVE', $idempotencyKey);
            // An event with the same key is not automatically a successful
            // reservation; it must prove the committed transition.
            CommercialEntitlementReplayEvidence::assertReserved($entitlement, $event, $idempotencyKey);
            return ['status' => 'RESERVED', 'reused' => true];
        }

        if (!in_array($status, ['ISSUED', 'ACTIVE'], true)) {
            throw SifException::conflict('Gift entitlement cannot be reserved from current status');
        }
        GiftEntitlementTransitionGuard::requireTransaction($db);
        GiftEntitlementTransitionGuard::requireUnexpired($entitlement, $now);

        $at = $this->utc($now);
        $stmt = $db->prepare(
            "UPDATE commercial_entitlement
             SET STATUS = 'RESERVED', RESERVED_AT = ?
             WHERE UUID_ENTITLEMENT = ? AND STATUS = ?
               AND (EXPIRES_AT IS NULL OR EXPIRES_AT > UTC_TIMESTAMP())"
        );
        $stmt->execute([$at, $entitlement['UUID_ENTITLEMENT'], $status]);
        if ($stmt->rowCount() !== 1) {
            throw SifException::conflict('Gift entitlement changed concurrently');
        }

        $this->appendEvent($db, [
            'uuid_entitlement' => (string) $entitlement['UUID_ENTITLEMENT'],
            'action' => 'RESERVE',
            'result' => 'SUCCESS',
            'from_status' => $status,
            'to_status' => 'RESERVED',
            'uuid_operation' => null,
            'actor_id' => $actorId,
            'correlation_id' => $correlationId,
            'causation_id' => $idempotencyKey,
            'reason_code' => 'UC018_REDEEM',
            'changeset' => ['idempotency_key_hash' => hash('sha256', $idempotencyKey)],
            'occurred_at' => $at,
        ]);

        return ['status' => 'RESERVED', 'reused' => false];
    }

    public function consume(
        \PDO $db,
        array $entitlement,
        string $uuidOperation,
        string $correlationId,
        string $actorId,
        string $idempotencyKey,
        ?\DateTimeImmutable $now = null
    ): array {
        $this->assertGift($entitlement);
        $uuidEntitlement = (string) $entitlement['UUID_ENTITLEMENT'];
        $status = strtoupper((string) $entitlement['STATUS']);

        if ($status === 'CONSUMED') {
            if ((string) ($entitlement['CONSUMED_UUID_OPERATION'] ?? '') === $uuidOperation) {
                $this->assertConsumedReplay($db, $entitlement, $uuidOperation, $idempotencyKey);
                return [
                    'status' => 'CONSUMED',
                    'reused' => true,
                    'uuid_operation' => $uuidOperation,
                ];
            }
            throw SifException::conflict('Gift entitlement was already consumed by another operation');
        }

        if ($status !== 'RESERVED') {
            throw SifException::conflict('Gift entitlement must be reserved before consumption');
        }
        GiftEntitlementTransitionGuard::requireTransaction($db);
        // CONSUME is tied to the same staged redemption command that
        // RESERVED this gift. Status alone would let another operation
        // consume somebody else's reservation.
        $reserveEvent = $this->findEquivalentEvent(
            $db,
            $uuidEntitlement,
            'RESERVE',
            $idempotencyKey
        );
        CommercialEntitlementReplayEvidence::assertReserved(
            $entitlement,
            $reserveEvent,
            $idempotencyKey
        );
        GiftEntitlementTransitionGuard::requireUnexpired($entitlement, $now);

        $at = $this->utc($now);
        $stmt = $db->prepare(
            "UPDATE commercial_entitlement
             SET STATUS = 'CONSUMED', CONSUMED_UUID_OPERATION = ?, CONSUMED_AT = ?
             WHERE UUID_ENTITLEMENT = ? AND STATUS = 'RESERVED'
               AND (EXPIRES_AT IS NULL OR EXPIRES_AT > UTC_TIMESTAMP())"
        );
        $stmt->execute([$uuidOperation, $at, $uuidEntitlement]);
        if ($stmt->rowCount() !== 1) {
            throw SifException::conflict('Gift entitlement changed concurrently');
        }

        $this->appendEvent($db, [
            'uuid_entitlement' => $uuidEntitlement,
            'action' => 'CONSUME',
            'result' => 'SUCCESS',
            'from_status' => 'RESERVED',
            'to_status' => 'CONSUMED',
            'uuid_operation' => $uuidOperation,
            'actor_id' => $actorId,
            'correlation_id' => $correlationId,
            'causation_id' => $idempotencyKey,
            'reason_code' => 'UC018_REDEEM',
            'changeset' => ['idempotency_key_hash' => hash('sha256', $idempotencyKey)],
            'occurred_at' => $at,
        ]);

        return ['status' => 'CONSUMED', 'reused' => false, 'uuid_operation' => $uuidOperation];
    }

    /**
     * Prove an already consumed GIFT really has the matching successful
     * immutable CONSUME event. Called by the live redemption replay path
     * under its existing entitlement row lock and SIF transaction.
     * Never creates, consumes, releases or repairs a right.
     */
    public function assertConsumedReplay(
        \PDO $db,
        array $entitlement,
        string $uuidOperation,
        string $idempotencyKey
    ): void {
        $this->assertGift($entitlement);
        $event = $this->findEquivalentEvent(
            $db,
            (string) ($entitlement['UUID_ENTITLEMENT'] ?? ''),
            'CONSUME',
            $idempotencyKey
        );
        CommercialEntitlementReplayEvidence::assertConsumed(
            $entitlement,
            $event,
            $uuidOperation,
            $idempotencyKey
        );
    }

    /**
     * UC-018/UC-117: revalidate a previously consumed GIFT when a caller
     * retries the SAME destination with a new request idempotency key.
     *
     * The caller key is not the historical event's CAUSATION_ID; do not
     * rewrite or synthesize that cause. Instead prove the unique committed
     * CONSUME event and its original RESERVE under the existing SIF row lock.
     * This method never mutates, releases or issues a gift.
     */
    public function assertCommittedConsumption(
        \PDO $db,
        array $entitlement,
        string $uuidOperation
    ): void {
        $this->assertGift($entitlement);
        GiftEntitlementTransitionGuard::requireTransaction($db);
        $uuidEntitlement = trim((string) ($entitlement['UUID_ENTITLEMENT'] ?? ''));
        if ($uuidEntitlement === ''
            || $uuidOperation === ''
            || strtoupper((string) ($entitlement['STATUS'] ?? '')) !== 'CONSUMED'
            || (string) ($entitlement['CONSUMED_UUID_OPERATION'] ?? '') !== $uuidOperation
        ) {
            throw SifException::conflict('GIFT_CONSUMED_DESTINATION_MISMATCH');
        }

        // Read at most two candidate records: two means ambiguous historical
        // evidence, even if only one reports SUCCESS.
        $stmt = $db->prepare(
            "SELECT * FROM commercial_entitlement_event
             WHERE UUID_ENTITLEMENT = ? AND ACTION = 'CONSUME'
               AND UUID_OPERATION = ?
             ORDER BY RECORDED_AT DESC LIMIT 2 FOR UPDATE"
        );
        $stmt->execute([$uuidEntitlement, $uuidOperation]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1) {
            throw SifException::conflict('GIFT_CONSUMPTION_EVIDENCE_NOT_UNIQUE');
        }

        $consume = $rows[0];
        $originalCause = trim((string) ($consume['CAUSATION_ID'] ?? ''));
        if ($originalCause === '') {
            throw SifException::conflict('GIFT_CONSUMPTION_CAUSATION_MISSING');
        }
        CommercialEntitlementReplayEvidence::assertConsumed(
            $entitlement,
            $consume,
            $uuidOperation,
            $originalCause
        );

        // Prove the same immutable command actually RESERVED this gift first.
        // Later replays must never create a synthetic reservation event.
        $reserve = $this->findEquivalentEvent(
            $db, $uuidEntitlement, 'RESERVE', $originalCause
        );
        $reservedSnapshot = $entitlement;
        $reservedSnapshot['STATUS'] = 'RESERVED';
        CommercialEntitlementReplayEvidence::assertReserved(
            $reservedSnapshot, $reserve, $originalCause
        );
    }

    public function release(
        \PDO $db,
        array $entitlement,
        string $correlationId,
        string $actorId,
        string $idempotencyKey,
        string $reasonCode,
        ?\DateTimeImmutable $now = null
    ): array {
        $this->assertGift($entitlement);
        $reasonCode = strtoupper(trim($reasonCode));
        if ($reasonCode === '' || strlen($reasonCode) > 80) {
            throw SifException::validation('Invalid GIFT release reason code');
        }
        $status = strtoupper((string) $entitlement['STATUS']);
        if (in_array($status, ['ACTIVE', 'EXPIRED'], true)) {
            // Idempotent replay of the same explicit release; never a new
            // recovery decision based solely on payment failure or timeout.
            $event = $this->findEquivalentEvent(
                $db,
                (string) $entitlement['UUID_ENTITLEMENT'],
                'RELEASE',
                $idempotencyKey
            );
            CommercialEntitlementReplayEvidence::assertReleased(
                $entitlement,
                $event,
                $idempotencyKey,
                $reasonCode
            );
            return ['status' => $status, 'reused' => true];
        }
        if ($status !== 'RESERVED') {
            throw SifException::conflict('Only a reserved gift entitlement can be released');
        }
        // An expired reservation may be released into EXPIRED, but only
        // in the transaction containing its append-only RELEASE event.
        GiftEntitlementTransitionGuard::requireTransaction($db);

        $at = $this->utc($now);
        $target = $this->isExpired($entitlement, $now) ? 'EXPIRED' : 'ACTIVE';
        $stmt = $db->prepare(
            'UPDATE commercial_entitlement
             SET STATUS = ?, RESERVED_AT = NULL
             WHERE UUID_ENTITLEMENT = ? AND STATUS = ?'
        );
        $stmt->execute([$target, $entitlement['UUID_ENTITLEMENT'], 'RESERVED']);
        if ($stmt->rowCount() !== 1) {
            throw SifException::conflict('Gift entitlement changed concurrently');
        }

        $this->appendEvent($db, [
            'uuid_entitlement' => (string) $entitlement['UUID_ENTITLEMENT'],
            'action' => 'RELEASE',
            'result' => 'SUCCESS',
            'from_status' => 'RESERVED',
            'to_status' => $target,
            'uuid_operation' => null,
            'actor_id' => $actorId,
            'correlation_id' => $correlationId,
            'causation_id' => $idempotencyKey,
            'reason_code' => strtoupper(trim($reasonCode)),
            'changeset' => ['idempotency_key_hash' => hash('sha256', $idempotencyKey)],
            'occurred_at' => $at,
        ]);

        return ['status' => $target, 'reused' => false];
    }

    public function appendEvent(\PDO $db, array $event): string
    {
        GiftEntitlementTransitionGuard::requireTransaction($db);
        $changeset = json_encode($event['changeset'] ?? null, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $uuid = $this->uuids->generate();
        $stmt = $db->prepare(
            'INSERT INTO commercial_entitlement_event
             (UUID_EVENT, UUID_ENTITLEMENT, ACTION, RESULT, FROM_STATUS, TO_STATUS,
              UUID_OPERATION, ACTOR_TYPE, ACTOR_ID, CORRELATION_ID, CAUSATION_ID,
              REASON_CODE, CHANGESET_JSON, OCCURRED_AT)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $uuid,
            $event['uuid_entitlement'],
            strtoupper((string) $event['action']),
            strtoupper((string) $event['result']),
            $event['from_status'] ?? null,
            $event['to_status'] ?? null,
            $event['uuid_operation'] ?? null,
            strtoupper(trim((string) ($event['actor_type'] ?? 'PERSON'))) ?: 'PERSON',
            trim((string) ($event['actor_id'] ?? '')) ?: null,
            $event['correlation_id'],
            $event['causation_id'] ?? null,
            $event['reason_code'] ?? null,
            $changeset,
            $event['occurred_at'],
        ]);

        return $uuid;
    }

    public function isExpired(array $entitlement, ?\DateTimeImmutable $now = null): bool
    {
        return GiftEntitlementTransitionGuard::isExpired($entitlement, $now);
    }

    private function findEquivalentEvent(
        \PDO $db,
        string $uuidEntitlement,
        string $action,
        string $idempotencyKey
    ): ?array {
        // Even a read-only replay proof must share the serialization
        // transaction of the entitlement row. A locking read observes the
        // committed current event after any waiting concurrent transaction.
        GiftEntitlementTransitionGuard::requireTransaction($db);
        $stmt = $db->prepare(
            'SELECT * FROM commercial_entitlement_event
             WHERE UUID_ENTITLEMENT = ? AND ACTION = ? AND CAUSATION_ID = ?
             ORDER BY RECORDED_AT DESC LIMIT 2 FOR UPDATE'
        );
        $stmt->execute([$uuidEntitlement, $action, $idempotencyKey]);
        // The ledger has no unique constraint on this action/causation pair.
        // Never accept one arbitrary "latest" record as an idempotent replay
        // if two committed events exist for the same exact command.
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) > 1) {
            throw SifException::conflict('GIFT_LIFECYCLE_DUPLICATE_CAUSATION');
        }

        return is_array($rows[0] ?? null) ? $rows[0] : null;
    }

    private function assertGift(array $entitlement): void
    {
        if (strtoupper((string) ($entitlement['ENTITLEMENT_TYPE'] ?? '')) !== 'GIFT') {
            throw SifException::conflict('Entitlement is not a gift');
        }
    }

    private function utc(?\DateTimeImmutable $now): string
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        return $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
