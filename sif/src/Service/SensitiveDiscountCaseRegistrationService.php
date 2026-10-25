<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

require_once __DIR__ . '/SensitiveDiscountCommitAcknowledgement.php';

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

/**
 * UC-020b: open a pending documentary case against an EXISTING commercial
 * operation. This is not an entitlement, a discount approval or an HTTP route.
 * The caller must already have authenticated a real actor and resolved scope.
 * The two required closures must use trusted server data, never a POST claim.
 *
 * No invoice, commercial price, WEB enrollment or payment is changed here.
 */
final class SensitiveDiscountCaseRegistrationService
{
    /** @var array<string,true> */
    private array $types = [];
    /** @var array<string,true> */
    private array $statuses = [];
    /** @var array<string,true> */
    private array $partyRoles = [];

    /**
     * @param list<string> $enabledTypes Explicitly configured documentary codes.
     * @param list<string> $pendingOperationStatuses Explicitly confirmed safe states.
     * @param list<string> $beneficiaryPartyRoles Roles actually used by SIF operation parties.
     * @param \Closure(string,array,string,string):bool $authorizeCase
     *        actorId, locked operation row, subjectPartyKey, discountType.
     * @param \Closure(\PDO,array,string,string):array<string,mixed> $resolveRule
     *        db, locked operation row, subjectPartyKey, discountType.
     */
    public function __construct(
        private UuidGenerator $uuids,
        array $enabledTypes,
        array $pendingOperationStatuses,
        array $beneficiaryPartyRoles,
        private \Closure $authorizeCase,
        private \Closure $resolveRule
    ) {
        if ($enabledTypes === [] || $pendingOperationStatuses === [] || $beneficiaryPartyRoles === []) {
            throw SifException::unavailable('UC020b case registration policy is not configured.');
        }
        foreach ($enabledTypes as $type) {
            if (!is_string($type) || !in_array($type, ['5', '6', '7', '8'], true)) {
                throw SifException::validation('Invalid UC020b configured documentary category.');
            }
            $this->types[$type] = true;
        }
        foreach ($pendingOperationStatuses as $status) {
            if (!is_string($status) || preg_match('/^[A-Z][A-Z0-9_]{1,39}$/D', $status) !== 1) {
                throw SifException::validation('Invalid UC020b pending operation status policy.');
            }
            $this->statuses[$status] = true;
        }
        foreach ($beneficiaryPartyRoles as $role) {
            if (!is_string($role) || preg_match('/^[A-Z][A-Z0-9_]{1,29}$/D', $role) !== 1) {
                throw SifException::validation('Invalid UC020b beneficiary party role policy.');
            }
            $this->partyRoles[$role] = true;
        }
    }

    /**
     * @return array{uuid_validation:string,status:string,idempotency_reused:bool,commercial_applied:false,payment_enabled:false}
     */
    public function request(
        \PDO $db,
        string $actorId,
        string $requestId,
        string $uuidOperation,
        string $subjectPartyKey,
        string $discountType,
        \DateTimeImmutable $now
    ): array {
        if ($db->inTransaction()) {
            throw SifException::conflict('UC020b registration requires its own transaction.');
        }
        if (trim($actorId) === '' || strlen($actorId) > 100
            || !preg_match('/^[A-Za-z0-9._:-]{8,120}$/D', $requestId)
            || !preg_match('/^[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}$/D', $uuidOperation)
            || trim($subjectPartyKey) === '' || strlen($subjectPartyKey) > 100
            || !isset($this->types[$discountType])) {
            throw SifException::validation('Invalid UC020b case identity or unconfigured documentary category.');
        }

        if ($db->beginTransaction() !== true) {
            throw SifException::unavailable('UC020b cannot begin registration transaction.');
        }
        try {
            // Lock the parent first. All requests for the same operation
            // serialize here, including different request ids.
            $operation = $this->one($db,
                'SELECT * FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE',
                [$uuidOperation]);
            if ($operation === null || (string) ($operation['UUID_OPERATION'] ?? '') !== $uuidOperation
                || (string) ($operation['SOURCE_TYPE'] ?? '') !== 'INSCRIPCIO'
                || !preg_match('/^[1-9][0-9]*$/D', (string) ($operation['SOURCE_ID'] ?? ''))
                || (string) ($operation['CURRENCY'] ?? '') !== 'EUR'
                || !isset($this->statuses[(string) ($operation['STATUS'] ?? '')])
                || !self::emptyBinding($operation, 'UUID_INTENT')
                || !self::emptyBinding($operation, 'UUID_FACTURA')
                || !self::emptyBinding($operation, 'UUID_PAYMENT')) {
                throw SifException::conflict('UC020b operation is not a pending unfiscalized enrollment.');
            }
            $this->assertAmounts($operation);
            $party = $this->uniqueParty($db, $uuidOperation, $subjectPartyKey);
            if ($party === null || (string) ($party['PARTY_KEY'] ?? '') !== $subjectPartyKey
                || !isset($this->partyRoles[(string) ($party['PARTY_ROLE'] ?? '')])) {
                throw SifException::conflict('UC020b subject is not a declared beneficiary of this operation.');
            }
            if (($this->authorizeCase)($actorId, $operation, $subjectPartyKey, $discountType) !== true) {
                throw SifException::forbidden('UC020b actor has no case-specific authority.');
            }
            $rule = ($this->resolveRule)($db, $operation, $subjectPartyKey, $discountType);
            $snapshot = $this->ruleSnapshot($rule, $actorId, $discountType);
            $serialized = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

            $existing = $this->one($db,
                'SELECT * FROM discount_validation WHERE IDEMPOTENCY_KEY=? FOR UPDATE',
                [$requestId]);
            if ($existing !== null) {
                if ((string) ($existing['UUID_OPERATION'] ?? '') !== $uuidOperation
                    || (string) ($existing['SUBJECT_PARTY_KEY'] ?? '') !== $subjectPartyKey
                    || (string) ($existing['DISCOUNT_TYPE'] ?? '') !== $discountType
                    || (string) ($existing['RULE_VERSION'] ?? '') !== $snapshot['rule_version']
                    || !$this->sameSnapshot($snapshot, $existing['RULE_SNAPSHOT_JSON'] ?? null)) {
                    throw SifException::conflict('UC020b idempotency key was reused for a different case or rule.');
                }
                SensitiveDiscountCommitAcknowledgement::commit($db, 'UC020b registration replay commit outcome is uncertain.');
                return self::result($existing, true);
            }
            // No second documentary case of ANY category for the same operation
            // and person without a separately approved stacking/revision rule.
            $duplicate = $this->one($db,
                'SELECT UUID_VALIDATION FROM discount_validation '
                . 'WHERE UUID_OPERATION=? AND SUBJECT_PARTY_KEY=? '
                . 'ORDER BY CREATED_AT DESC LIMIT 2 FOR UPDATE',
                [$uuidOperation, $subjectPartyKey]);
            if ($duplicate !== null) {
                throw SifException::conflict('UC020b duplicate documentary case needs explicit reconciliation.');
            }

            $uuidValidation = $this->uuids->generate();
            $requestedAt = $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $insert = $db->prepare('INSERT INTO discount_validation '
                . '(UUID_VALIDATION, UUID_OPERATION, DISCOUNT_TYPE, SUBJECT_PARTY_KEY, STATUS, '
                . 'RULE_VERSION, RULE_SNAPSHOT_JSON, REQUESTED_AT, IDEMPOTENCY_KEY) '
                . 'VALUES (?,?,?,?,\'PENDING\',?,?,?,?)');
            $insert->execute([
                $uuidValidation, $uuidOperation, $discountType, $subjectPartyKey,
                $snapshot['rule_version'], $serialized, $requestedAt, $requestId,
            ]);
            if ($insert->rowCount() !== 1) {
                throw SifException::conflict('UC020b pending case was not durably inserted.');
            }
            SensitiveDiscountCommitAcknowledgement::commit($db, 'UC020b registration commit outcome is uncertain.');
            return self::result(['UUID_VALIDATION' => $uuidValidation, 'STATUS' => 'PENDING'], false);
        } catch (\Throwable $error) {
            SensitiveDiscountCommitAcknowledgement::rollbackBestEffort($db);
            throw $error;
        }
    }

    /** MySQL JSON normalizes key order; compare decoded, typed content. */
    private function sameSnapshot(array $expected, mixed $stored): bool
    {
        if (!is_string($stored)) {
            return false;
        }
        try {
            $decoded = json_decode($stored, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            return false;
        }
        if (!is_array($decoded)) {
            return false;
        }
        ksort($decoded);
        ksort($expected);
        return $expected === $decoded;
    }

    private function uniqueParty(\PDO $db, string $operation, string $subject): ?array
    {
        $statement = $db->prepare(
            'SELECT PARTY_KEY, PARTY_ROLE FROM commercial_operation_party '
            . 'WHERE UUID_OPERATION=? AND PARTY_KEY=? LIMIT 2 FOR UPDATE'
        );
        if ($statement === false) {
            throw SifException::unavailable('UC020b cannot prepare beneficiary query.');
        }
        $statement->execute([$operation, $subject]);
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1 || !is_array($rows[0])) {
            return null;
        }
        return $rows[0];
    }

    /** @return array<string,string> */
    private function ruleSnapshot(array $rule, string $actorId, string $discountType): array
    {
        // A rule resolver must not smuggle a person's cause, proof or amounts
        // into the persisted rule snapshot. Monetary pricing is a separate gate.
        $keys = array_keys($rule);
        sort($keys);
        if ($keys !== ['configured', 'rule_code', 'rule_version']
            || ($rule['configured'] ?? null) !== true
            || !is_string($rule['rule_code'])
            || preg_match('/^[A-Z][A-Z0-9_.:-]{2,59}$/D', $rule['rule_code']) !== 1
            || !is_string($rule['rule_version'])
            || preg_match('/^[A-Za-z0-9_.:-]{1,40}$/D', $rule['rule_version']) !== 1) {
            throw SifException::unavailable('UC020b authoritative rule is not approved and configured.');
        }
        return [
            'kind' => 'SENSITIVE_DOCUMENTARY_PENDING',
            'discount_type' => $discountType,
            'rule_code' => $rule['rule_code'],
            'rule_version' => $rule['rule_version'],
            'public_text' => 'Descompte aplicat',
            'request_actor_sha256' => hash('sha256', $actorId),
            'price_applied' => 'NO',
        ];
    }

    private function assertAmounts(array $operation): void
    {
        try {
            $gross = DecimalAmount::cents($operation['GROSS_AMOUNT'] ?? null);
            $discount = DecimalAmount::cents($operation['DISCOUNT_AMOUNT'] ?? null);
            $net = DecimalAmount::cents($operation['NET_AMOUNT'] ?? null);
            if ($gross <= 0 || $discount < 0 || $net < 0 || $gross !== $discount + $net) {
                throw SifException::conflict('UC020b operation has an incoherent commercial snapshot.');
            }
        } catch (\InvalidArgumentException $e) {
            throw SifException::conflict('UC020b monetary snapshot is not exact.');
        }
    }

    private static function emptyBinding(array $row, string $key): bool
    {
        return !isset($row[$key]) || trim((string) $row[$key]) === '';
    }

    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $statement = $db->prepare($sql);
        if ($statement === false) {
            throw SifException::unavailable('UC020b database could not prepare a query.');
        }
        $statement->execute($params);
        $row = $statement->fetch(\PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    private static function result(array $row, bool $reused): array
    {
        return [
            'uuid_validation' => (string) $row['UUID_VALIDATION'],
            'status' => (string) $row['STATUS'],
            'idempotency_reused' => $reused,
            'commercial_applied' => false,
            'payment_enabled' => false,
        ];
    }
}
