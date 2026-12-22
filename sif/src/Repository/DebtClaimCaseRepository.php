<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Contract\PayloadIdempotencyValidatorInterface;
use Prisma\Sif\Domain\DebtClaimPaymentReplayInvariant;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

final class DebtClaimCaseRepository
{
    public function __construct(
        private UuidGenerator $uuids,
        private PayloadIdempotencyValidatorInterface $payloads
    ) {
    }

    public function openOrReuse(
        \PDO $db,
        string $sourceType,
        string $sourceId,
        string $stage,
        string $policyVersion,
        string $reasonCode,
        string $actorId,
        array $actorRoles,
        ?string $uuidFactura = null,
        ?string $payerType = null,
        ?string $payerKeyHash = null
    ): array {
        $sourceType = $this->token($sourceType, 40, 'source type');
        $sourceId = $this->token($sourceId, 120, 'source id');
        $stage = $this->stage($stage);
        $policyVersion = $this->token($policyVersion, 40, 'policy version');
        $reasonCode = $this->token($reasonCode, 80, 'reason code');
        $actorId = $this->token($actorId, 120, 'actor id');

        $uuidFactura = $this->optionalUuid($uuidFactura, 'invoice UUID');
        $payerType = $this->optionalToken($payerType, 30, 'payer type');
        $payerKeyHash = $this->optionalHash($payerKeyHash, 'payer key hash');

        $openCaseKey = 'DEBT_CLAIM|' . strtoupper($sourceType) . '|' . $sourceId;
        $existing = $this->findOpenByKey($db, $openCaseKey, true);
        if ($existing !== null) {
            $this->assertSameCaseIdentity(
                $existing,
                $sourceType,
                $sourceId,
                $uuidFactura,
                $payerType,
                $payerKeyHash
            );
            return $existing;
        }

        $uuidCase = $this->uuids->generate();
        $correlationId = 'DEBT_CLAIM|' . $uuidCase;

        try {
            $db->prepare(
                "INSERT INTO debt_claim_case (
                    UUID_CASE, OPEN_CASE_KEY, SOURCE_TYPE, SOURCE_ID,
                    UUID_FACTURA, PAYER_TYPE, PAYER_KEY_HASH, STATE,
                    CURRENT_STAGE, POLICY_VERSION, REASON_CODE,
                    CORRELATION_ID, ACTOR_ID, ACTOR_ROLES
                ) VALUES (?, ?, ?, ?, ?, ?, ?, 'OPEN', ?, ?, ?, ?, ?, ?)"
            )->execute([
                $uuidCase,
                $openCaseKey,
                strtoupper($sourceType),
                $sourceId,
                $uuidFactura,
                $payerType !== null ? strtoupper($payerType) : null,
                $payerKeyHash,
                $stage,
                $policyVersion,
                strtoupper($reasonCode),
                $correlationId,
                $actorId,
                implode(',', $this->roles($actorRoles)),
            ]);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }
            $existing = $this->findOpenByKey($db, $openCaseKey, true);
            if ($existing === null) {
                throw $exception;
            }
            $this->assertSameCaseIdentity(
                $existing,
                $sourceType,
                $sourceId,
                $uuidFactura,
                $payerType,
                $payerKeyHash
            );
            return $existing;
        }

        return $this->findOpenByKey($db, $openCaseKey, true)
            ?? throw new \RuntimeException('Debt claim case could not be reloaded');
    }

    public function prepareNotice(
        \PDO $db,
        string $uuidCase,
        string $idempotencyKey,
        string $requestId,
        string $stage,
        array $payload,
        string $actorId,
        ?string $actorRole,
        string $sourceChannel,
        string $occurredAt
    ): array {
        $uuidCase = $this->uuid($uuidCase, 'case UUID');
        $idempotencyKey = $this->token($idempotencyKey, 180, 'idempotency key');
        $requestId = $this->token($requestId, 120, 'request id');
        $stage = $this->stage($stage);
        $actorId = $this->token($actorId, 120, 'actor id');
        $actorRole = $this->optionalToken($actorRole, 100, 'actor role');
        $sourceChannel = $this->token($sourceChannel, 30, 'source channel');
        $occurredAt = $this->datetime($occurredAt, 'occurred at');

        $case = $this->findByUuid($db, $uuidCase, true);
        if ($case === null) {
            throw SifException::notFound('Debt claim case not found');
        }
        if ((string) $case['STATE'] !== 'OPEN') {
            throw SifException::conflict('Debt claim case is not open');
        }

        $payloadHash = $this->payloads->calculateHash($payload);
        $existing = $this->findEventByIdempotencyKey($db, $idempotencyKey, true);
        if ($existing !== null) {
            $this->assertSameEvent(
                $existing,
                $uuidCase,
                $stage,
                $payloadHash
            );
            $existing['_reused'] = true;
            return $existing;
        }

        $reasonCode = $this->token(
            (string) ($payload['reason_code'] ?? ''),
            80,
            'reason code'
        );
        $policyVersion = $this->token(
            (string) ($payload['policy_version'] ?? ''),
            40,
            'policy version'
        );

        $db->prepare(
            "UPDATE debt_claim_case
             SET CURRENT_STAGE = ?,
                 POLICY_VERSION = ?,
                 REASON_CODE = ?,
                 LOCK_VERSION = LOCK_VERSION + 1
             WHERE UUID_CASE = ? AND STATE = 'OPEN'"
        )->execute([
            $stage,
            $policyVersion,
            strtoupper($reasonCode),
            $uuidCase,
        ]);

        $uuidEvent = $this->uuids->generate();
        try {
            $db->prepare(
                "INSERT INTO debt_claim_event (
                    UUID_EVENT, UUID_CASE, IDEMPOTENCY_KEY, REQUEST_ID,
                    EVENT_TYPE, STAGE, RESULT, PAYLOAD_HASH, PAYLOAD_JSON,
                    ACTOR_ID, ACTOR_ROLE, SOURCE_CHANNEL, CORRELATION_ID,
                    OCCURRED_AT
                ) VALUES (?, ?, ?, ?, 'NOTICE', ?, 'REQUESTED', ?, ?, ?, ?, ?, ?, ?)"
            )->execute([
                $uuidEvent,
                $uuidCase,
                $idempotencyKey,
                $requestId,
                $stage,
                $payloadHash,
                $this->json($payload),
                $actorId,
                $actorRole !== null ? strtoupper($actorRole) : null,
                strtoupper($sourceChannel),
                (string) $case['CORRELATION_ID'],
                $occurredAt,
            ]);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }
            $existing = $this->findEventByIdempotencyKey(
                $db,
                $idempotencyKey,
                true
            );
            if ($existing === null) {
                throw $exception;
            }
            $this->assertSameEvent(
                $existing,
                $uuidCase,
                $stage,
                $payloadHash
            );
            $existing['_reused'] = true;
            return $existing;
        }

        $created = $this->findEventByIdempotencyKey(
            $db,
            $idempotencyKey,
            true
        ) ?? throw new \RuntimeException('Debt claim event could not be reloaded');
        $created['_reused'] = false;
        return $created;
    }

    public function completeNotice(
        \PDO $db,
        string $uuidEvent,
        bool $accepted,
        array $result,
        string $completedAt,
        ?string $nextActionAt = null
    ): array {
        $uuidEvent = $this->uuid($uuidEvent, 'event UUID');
        $completedAt = $this->datetime($completedAt, 'completed at');
        if ($nextActionAt !== null) {
            $nextActionAt = $this->datetime($nextActionAt, 'next action at');
        }

        $event = $this->findEventByUuid($db, $uuidEvent, true);
        if ($event === null) {
            throw SifException::notFound('Debt claim event not found');
        }

        $target = $accepted ? 'APPLIED' : 'FAILED';
        $resultJson = $this->json($result);

        if ((string) $event['RESULT'] !== 'REQUESTED') {
            if ((string) $event['RESULT'] !== $target) {
                throw SifException::conflict(
                    'Debt claim event already completed with another result'
                );
            }
            if ($this->canonicalJson((string) ($event['RESULT_JSON'] ?? '{}'))
                !== $this->canonicalJson($resultJson)
            ) {
                throw SifException::conflict(
                    'Debt claim event replay has a different result payload'
                );
            }
            $event['_reused'] = true;
            return $event;
        }

        $db->prepare(
            'UPDATE debt_claim_event
             SET RESULT = ?, RESULT_JSON = ?, COMPLETED_AT = ?
             WHERE UUID_EVENT = ? AND RESULT = \'REQUESTED\''
        )->execute([$target, $resultJson, $completedAt, $uuidEvent]);

        if ($accepted) {
            $db->prepare(
                "UPDATE debt_claim_case
                 SET CURRENT_STAGE = ?, LAST_NOTICE_AT = ?,
                     NEXT_ACTION_AT = ?, LOCK_VERSION = LOCK_VERSION + 1
                 WHERE UUID_CASE = ? AND STATE = 'OPEN'"
            )->execute([
                (string) $event['STAGE'],
                $completedAt,
                $nextActionAt,
                (string) $event['UUID_CASE'],
            ]);
        } else {
            $db->prepare(
                "UPDATE debt_claim_case
                 SET STATE = 'REVIEW_REQUIRED',
                     NEXT_ACTION_AT = NULL,
                     LOCK_VERSION = LOCK_VERSION + 1
                 WHERE UUID_CASE = ? AND STATE = 'OPEN'"
            )->execute([(string) $event['UUID_CASE']]);
        }

        $updated = $this->findEventByUuid($db, $uuidEvent, true)
            ?? throw new \RuntimeException('Debt claim event disappeared');
        $updated['_reused'] = false;
        return $updated;
    }

    public function findRequestedNoticeForCase(
        \PDO $db,
        string $uuidCase,
        bool $forUpdate = false
    ): ?array {
        $uuidCase = $this->uuid($uuidCase, 'case UUID');
        $sql = "SELECT * FROM debt_claim_event
                WHERE UUID_CASE = ?
                  AND EVENT_TYPE = 'NOTICE'
                  AND RESULT = 'REQUESTED'
                ORDER BY RECORDED_AT ASC
                LIMIT 1";
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $db->prepare($sql);
        $stmt->execute([$uuidCase]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function findAppliedNoticeForStage(
        \PDO $db,
        string $uuidCase,
        string $stage,
        bool $forUpdate = false
    ): ?array {
        $uuidCase = $this->uuid($uuidCase, 'case UUID');
        $stage = $this->stage($stage);
        $sql = "SELECT * FROM debt_claim_event
                WHERE UUID_CASE = ?
                  AND EVENT_TYPE = 'NOTICE'
                  AND STAGE = ?
                  AND RESULT = 'APPLIED'
                ORDER BY COMPLETED_AT DESC, RECORDED_AT DESC
                LIMIT 1";
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $db->prepare($sql);
        $stmt->execute([$uuidCase, $stage]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function recordPaymentLink(
        \PDO $db,
        string $uuidCase,
        string $uuidPayment,
        string $uuidFactura,
        string $requestId,
        string $actorId,
        ?string $actorRole,
        string $sourceChannel,
        string $outstandingAfter,
        ?string $nextActionAt,
        string $occurredAt,
        ?int $verifiedSharedSource = null
    ): array {
        $uuidCase = $this->uuid($uuidCase, 'case UUID');
        $uuidPayment = $this->uuid($uuidPayment, 'payment UUID');
        $uuidFactura = $this->uuid($uuidFactura, 'invoice UUID');
        $requestId = $this->token($requestId, 120, 'request id');
        $actorId = $this->token($actorId, 120, 'actor id');
        $actorRole = $this->optionalToken($actorRole, 100, 'actor role');
        $sourceChannel = $this->token($sourceChannel, 30, 'source channel');
        $occurredAt = $this->datetime($occurredAt, 'occurred at');
        if ($nextActionAt !== null) {
            $nextActionAt = $this->datetime($nextActionAt, 'next action at');
        }

        $outstandingCents = $this->amountCents(
            $outstandingAfter,
            'outstanding balance'
        );
        $idempotencyKey = self::paymentLinkKey($uuidPayment,$verifiedSharedSource);
        if ($verifiedSharedSource===null) {
            $q=$db->prepare('SELECT UUID_EVENT FROM debt_claim_event WHERE IDEMPOTENCY_KEY LIKE ? LIMIT 1 FOR UPDATE');
            $q->execute([self::paymentLinkKey($uuidPayment).'|INSC|%']);
            if ($q->fetchColumn()!==false) throw SifException::conflict('Receipt already linked through shared allocation');
        } else {
            $scope=$this->findByUuid($db,$uuidCase,true);
            if (!$scope) throw SifException::notFound('Shared claim case missing');
            DebtClaimPaymentReplayInvariant::assertCaseSource($scope,(string)$verifiedSharedSource);
            if ($this->findEventByIdempotencyKey($db,self::paymentLinkKey($uuidPayment),true)!==null)
                throw SifException::conflict('Receipt already linked through sole payment circuit');
        }
        $payload = [
            'uuid_payment' => $uuidPayment,
            'uuid_factura' => $uuidFactura,
            'outstanding_after' => $this->amount($outstandingCents),
        ];
        $payloadHash = $this->payloads->calculateHash($payload);

        $existing = $this->findEventByIdempotencyKey(
            $db,
            $idempotencyKey,
            true
        );
        if ($existing !== null) {
            // Idempotency belongs to exactly one claim case. Comparing only
            // the economic payload could return an event owned by another
            // case when the payment UUID is reused through a different path.
            DebtClaimPaymentReplayInvariant::assertEventIdentity(
                $existing,
                $uuidCase,
                $payloadHash
            );
            $existing['_reused'] = true;
            return $existing;
        }

        $case = $this->findByUuid($db, $uuidCase, true);
        if ($case === null) {
            throw SifException::notFound('Debt claim case not found');
        }
        if ((string) $case['STATE'] === 'CLOSED') {
            throw SifException::conflict(
                'Closed debt claim case cannot accept a new payment link'
            );
        }

        $uuidEvent = $this->uuids->generate();
        $db->prepare(
            "INSERT INTO debt_claim_event (
                UUID_EVENT, UUID_CASE, IDEMPOTENCY_KEY, REQUEST_ID,
                EVENT_TYPE, STAGE, RESULT, PAYLOAD_HASH, PAYLOAD_JSON,
                RESULT_JSON, ACTOR_ID, ACTOR_ROLE, SOURCE_CHANNEL,
                CORRELATION_ID, OCCURRED_AT, COMPLETED_AT
            ) VALUES (?, ?, ?, ?, 'PAYMENT_LINK', ?, 'APPLIED', ?, ?, ?,
                      ?, ?, ?, ?, ?, ?)"
        )->execute([
            $uuidEvent,
            $uuidCase,
            $idempotencyKey,
            $requestId,
            (string) $case['CURRENT_STAGE'],
            $payloadHash,
            $this->json($payload),
            $this->json([
                'case_closed' => $outstandingCents <= 0,
                'outstanding_after' => $this->amount($outstandingCents),
            ]),
            $actorId,
            $actorRole !== null ? strtoupper($actorRole) : null,
            strtoupper($sourceChannel),
            (string) $case['CORRELATION_ID'],
            $occurredAt,
            $occurredAt,
        ]);

        if ($outstandingCents <= 0) {
            $db->prepare(
                "UPDATE debt_claim_case
                 SET STATE = 'CLOSED',
                     OPEN_CASE_KEY = NULL,
                     NEXT_ACTION_AT = NULL,
                     CLOSED_AT = COALESCE(CLOSED_AT, ?),
                     LOCK_VERSION = LOCK_VERSION + 1
                 WHERE UUID_CASE = ?"
            )->execute([$occurredAt, $uuidCase]);
        } else {
            $db->prepare(
                "UPDATE debt_claim_case
                 SET NEXT_ACTION_AT = CASE
                        WHEN STATE = 'OPEN'
                            THEN COALESCE(?, NEXT_ACTION_AT)
                        ELSE NEXT_ACTION_AT
                     END,
                     LOCK_VERSION = LOCK_VERSION + 1
                 WHERE UUID_CASE = ?"
            )->execute([$nextActionAt, $uuidCase]);
        }

        $created = $this->findEventByIdempotencyKey(
            $db,
            $idempotencyKey,
            true
        ) ?? throw new \RuntimeException(
            'Debt claim payment link event could not be reloaded'
        );
        $created['_reused'] = false;
        return $created;
    }

    /**
     * Verify an already-confirmed receipt using its immutable historic
     * PAYMENT_LINK payload. A later payment can legitimately change the
     * current outstanding balance without changing this original fact.
     *
     * Only call after the authoritative receipt resolver has established
     * the same invoice, IDPAG and paid amount. This method never writes.
     */
    public function verifyHistoricalPaymentLink(
        \PDO $db,
        string $uuidCase,
        string $uuidPayment,
        string $uuidFactura,
        ?int $verifiedSharedSource = null
    ): array {
        $uuidCase = $this->uuid($uuidCase, 'case UUID');
        $uuidPayment = $this->uuid($uuidPayment, 'payment UUID');
        $uuidFactura = $this->uuid($uuidFactura, 'invoice UUID');

        $existing = $this->findEventByIdempotencyKey(
            $db,
            self::paymentLinkKey($uuidPayment,$verifiedSharedSource),
            true
        );
        if ($existing === null) {
            throw SifException::conflict(
                'Debt claim historic payment link is unavailable'
            );
        }

        if ($verifiedSharedSource!==null) {
            $scope=$this->findByUuid($db,$uuidCase,true);
            if (!$scope) throw SifException::notFound('Shared claim case missing');
            DebtClaimPaymentReplayInvariant::assertCaseSource($scope,(string)$verifiedSharedSource);
        }
        $raw = $existing['PAYLOAD_JSON'] ?? null;
        $payload = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($payload)) {
            throw SifException::conflict(
                'Debt claim historic payment payload is invalid'
            );
        }

        DebtClaimPaymentReplayInvariant::assertRecordedPaymentFact(
            $existing,
            $uuidCase,
            $uuidPayment,
            $uuidFactura,
            $this->payloads->calculateHash($payload)
        );

        $existing['_reused'] = true;
        return $existing;
    }

    /** The sole-payment key remains unchanged. Shared allocations may link
     * only to the independently verified enrollment that received the lot. */
    public static function paymentLinkKey(string $uuidPayment,?int $verifiedSharedSource=null): string
    {
        if ($verifiedSharedSource!==null && $verifiedSharedSource<=0)
            throw SifException::validation('Invalid shared claim source');
        return 'UC012|PAYMENT|'.$uuidPayment.($verifiedSharedSource===null?'':'|INSC|'.$verifiedSharedSource);
    }

    public function findOpenBySource(
        \PDO $db,
        string $sourceType,
        string $sourceId,
        bool $forUpdate = false
    ): ?array {
        $key = 'DEBT_CLAIM|'
            . strtoupper($this->token($sourceType, 40, 'source type'))
            . '|'
            . $this->token($sourceId, 120, 'source id');

        return $this->findOpenByKey($db, $key, $forUpdate);
    }

    public function findByUuid(
        \PDO $db,
        string $uuidCase,
        bool $forUpdate = false
    ): ?array {
        $sql = 'SELECT * FROM debt_claim_case WHERE UUID_CASE = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $db->prepare($sql);
        $stmt->execute([$uuidCase]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function findEventByUuid(
        \PDO $db,
        string $uuidEvent,
        bool $forUpdate = false
    ): ?array {
        $sql = 'SELECT * FROM debt_claim_event WHERE UUID_EVENT = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $db->prepare($sql);
        $stmt->execute([$uuidEvent]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function findOpenByKey(
        \PDO $db,
        string $openCaseKey,
        bool $forUpdate
    ): ?array {
        $sql = 'SELECT * FROM debt_claim_case WHERE OPEN_CASE_KEY = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $db->prepare($sql);
        $stmt->execute([$openCaseKey]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    public function findEventByIdempotencyKey(
        \PDO $db,
        string $idempotencyKey,
        bool $forUpdate
    ): ?array {
        $sql = 'SELECT * FROM debt_claim_event WHERE IDEMPOTENCY_KEY = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $db->prepare($sql);
        $stmt->execute([$idempotencyKey]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function assertSameCaseIdentity(
        array $existing,
        string $sourceType,
        string $sourceId,
        ?string $uuidFactura,
        ?string $payerType,
        ?string $payerKeyHash
    ): void {
        if ((string) $existing['SOURCE_TYPE'] !== strtoupper($sourceType)
            || (string) $existing['SOURCE_ID'] !== $sourceId
            || (string) ($existing['UUID_FACTURA'] ?? '') !== (string) $uuidFactura
            || (string) ($existing['PAYER_TYPE'] ?? '') !== strtoupper((string) $payerType)
            || (string) ($existing['PAYER_KEY_HASH'] ?? '') !== (string) $payerKeyHash
        ) {
            throw SifException::conflict(
                'Open debt claim case exists with different canonical identity'
            );
        }
    }

    private function assertSameEvent(
        array $existing,
        string $uuidCase,
        string $stage,
        string $payloadHash
    ): void {
        if ((string) $existing['UUID_CASE'] !== $uuidCase
            || (string) $existing['STAGE'] !== $stage
            || (string) $existing['PAYLOAD_HASH'] !== $payloadHash
        ) {
            throw SifException::conflict(
                'Debt claim idempotency key already exists with different payload'
            );
        }
    }

    private function amountCents(string $value, string $label): int
    {
        $value = str_replace(',', '.', trim($value));
        if (preg_match('/^-?\d+(?:\.\d{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Invalid debt claim ' . $label);
        }

        $negative = str_starts_with($value, '-');
        if ($negative) {
            $value = substr($value, 1);
        }

        [$whole, $decimal] = array_pad(explode('.', $value, 2), 2, '0');
        $cents = ((int) $whole * 100)
            + (int) substr(str_pad($decimal, 2, '0'), 0, 2);

        return $negative ? -$cents : $cents;
    }

    private function amount(int $cents): string
    {
        $negative = $cents < 0;
        $cents = abs($cents);
        $value = intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);

        return $negative ? '-' . $value : $value;
    }

    private function stage(string $value): string
    {
        $value = strtoupper(trim($value));
        if (!in_array(
            $value,
            ['FIRST', 'COURSE_END', 'FINAL', 'DEFAULTER'],
            true
        )) {
            throw SifException::validation('Invalid debt claim stage');
        }
        return $value;
    }

    private function token(string $value, int $max, string $label): string
    {
        $value = trim($value);
        if ($value === ''
            || strlen($value) > $max
            || preg_match('/^[A-Za-z0-9._:@|\/-]+$/D', $value) !== 1
        ) {
            throw SifException::validation('Invalid debt claim ' . $label);
        }
        return $value;
    }

    private function optionalToken(
        ?string $value,
        int $max,
        string $label
    ): ?string {
        if ($value === null || trim($value) === '') {
            return null;
        }
        return $this->token($value, $max, $label);
    }

    private function optionalHash(?string $value, string $label): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $value = strtolower(trim($value));
        if (preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) {
            throw SifException::validation('Invalid debt claim ' . $label);
        }
        return $value;
    }

    private function optionalUuid(?string $value, string $label): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        return $this->uuid($value, $label);
    }

    private function uuid(string $value, string $label): string
    {
        $value = strtolower(trim($value));
        if (preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
            $value
        ) !== 1) {
            throw SifException::validation('Invalid debt claim ' . $label);
        }
        return $value;
    }

    private function datetime(string $value, string $label): string
    {
        try {
            return (new \DateTimeImmutable(
                trim($value),
                new \DateTimeZone('Europe/Madrid')
            ))->format('Y-m-d H:i:s.u');
        } catch (\Throwable) {
            throw SifException::validation('Invalid debt claim ' . $label);
        }
    }

    private function roles(array $roles): array
    {
        $result = [];
        foreach ($roles as $role) {
            $role = strtoupper(trim((string) $role));
            if ($role !== '') {
                $result[$role] = true;
            }
        }
        $result = array_keys($result);
        sort($result, SORT_STRING);
        return $result;
    }

    private function json(array $value): string
    {
        return json_encode(
            $value,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR
        );
    }

    private function canonicalJson(string $json): string
    {
        $value = json_decode($json, true);
        if (!is_array($value)) {
            return $json;
        }
        $this->sortRecursive($value);
        return $this->json($value);
    }

    private function sortRecursive(array &$value): void
    {
        foreach ($value as &$item) {
            if (is_array($item)) {
                $this->sortRecursive($item);
            }
        }
        unset($item);
        if (!array_is_list($value)) {
            ksort($value);
        }
    }
}
