<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

/**
 * UC020b: open or reuse the ONE documentary case on the existing commercial
 * INSCRIPCIO operation. The signed WEB actor may submit evidence only.
 * No secretary review, tariff decision, payment, invoice or SMTP grant.
 */
final class Uc020bEnrollmentEvidenceBridge
{
    /** @param array{request_roles:array,pending_states:array,beneficiary_roles:array,rules:array} $policy */
    public function __construct(private array $policy) {}

    /** @return array{uuid_validation:string,uuid_operation:string,status:string,idempotency_reused:bool,submit_grant_confirmed:true} */
    public function stage(
        \PDO $sif, \PDO $web, int $id, int $idpag, string $hash,
        string $actor, string $role, int $ttl
    ): array {
        if ($sif->inTransaction() || $web->inTransaction()
            || !in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC020B_ENROLLMENT_EVIDENCE_DEV_ENABLED') !== '1'
            || getenv('SIF_UC020B_INTAKE_DEV_ENABLED') !== '1'
            || $id < 1 || $id > 2147483647 || $idpag < 1 || $idpag > 2147483647
            || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1
            || preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D', $actor) !== 1
            || preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D', $role) !== 1
            || $ttl < 300 || $ttl > 604800) {
            throw SifException::unavailable('UC020b enrollment evidence bridge unavailable.');
        }
        // Defend direct service callers as well as the HTTP config loader.
        // Invalid JSON shapes must not raise TypeError or grant access.
        if (!is_array($this->policy['request_roles'] ?? null)
            || !is_array($this->policy['pending_states'] ?? null)
            || !is_array($this->policy['beneficiary_roles'] ?? null)
            || !is_array($this->policy['rules'] ?? null)) {
            throw SifException::unavailable('UC020b documentary policy shape invalid.');
        }
        if (!in_array($role, $this->policy['request_roles'], true)
            || !in_array('PENDING_VALIDATION', $this->policy['pending_states'], true)) {
            throw SifException::forbidden('UC020b enrollment evidence role or status unapproved.');
        }

        // The WEB capability was authenticated by WEB before HMAC. SIF proves
        // its digest against the original committed enrollment and SIF snapshot.
        $schema=$sif->query('SELECT DATABASE()')->fetchColumn();
        if ($schema !== (getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')) {
            throw SifException::unavailable('UC020b documentary case must remain in sif_dev.');
        }
        $opKey = 'UC020B|WEB_PENDING|ID_INSC:' . $id;
        $stmt = $sif->prepare('SELECT * FROM commercial_operation WHERE IDEMPOTENCY_KEY=? LIMIT 2');
        $stmt->execute([$opKey]);
        $ops = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($ops) !== 1) {
            throw SifException::conflict('UC020b commercial operation must be staged exactly once.');
        }
        $op = $ops[0];
        $uuid = (string)($op['UUID_OPERATION'] ?? '');
        $type = (string)(json_decode((string)($op['PRICE_SNAPSHOT_JSON'] ?? ''), true)['discount_type'] ?? '');
        if (!in_array($type, ['5','6','7','8'], true)
            || ($op['SOURCE_CHANNEL'] ?? null) !== 'WEB'
            || ($op['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
            || (string)($op['SOURCE_ID'] ?? '') !== (string)$id
            || ($op['STATUS'] ?? null) !== 'PENDING_VALIDATION'
            || ($op['CURRENCY'] ?? null) !== 'EUR'
            || ($op['UUID_INTENT'] ?? null) !== null
            || ($op['UUID_PAYMENT'] ?? null) !== null
            || ($op['UUID_FACTURA'] ?? null) !== null) {
            throw SifException::conflict('UC020b proof cannot attach to a changed commercial operation.');
        }
        $snapshot = json_decode((string)$op['PRICE_SNAPSHOT_JSON'], true);
        if (!is_array($snapshot)
            || ($snapshot['schema'] ?? null) !== 'UC020B_WEB_PENDING_V1'
            || ($snapshot['request_sha256'] ?? null) !== $hash
            || ($snapshot['source_id'] ?? null) !== $id
            || ($snapshot['idpag'] ?? null) !== $idpag
            || ($snapshot['payment_enabled'] ?? null) !== false
            || ($snapshot['fiscal_authorized'] ?? null) !== false) {
            throw SifException::conflict('UC020b proof request does not match the signed staged receipt.');
        }
        $rule = $this->policy['rules'][$type] ?? null;
        if (!is_array($rule)
            || !is_string($rule['rule_code'] ?? null)
            || !is_string($rule['rule_version'] ?? null)
            || !is_array($rule['product_codes'] ?? null)
            || !array_is_list($rule['product_codes'])
            || $rule['product_codes'] === []
            || (!in_array((string)($op['PRODUCT_CODE'] ?? ''), $rule['product_codes'], true)
                && !in_array('TOTS', $rule['product_codes'], true))) {
            throw SifException::unavailable('UC020b documentary rule has not been approved for this course.');
        }

        $subject = 'INSCRIPCIO:' . $id;
        $webGuard = new SensitiveDiscountPendingEnrollmentGuard($web);
        $requestId = 'UC020BPROOF:' . $hash;
        $registrar = new SensitiveDiscountCaseRegistrationService(
            new UuidGenerator(), [$type], ['PENDING_VALIDATION'],
            $this->policy['beneficiary_roles'],
            function(string $authenticatedActor, array $locked, string $party, string $discount)
                use ($web, $webGuard, $id, $idpag, $hash, $opKey, $uuid, $subject): bool {
                if ($authenticatedActor === '' || $party !== $subject || $discount !== (string)(
                        json_decode((string)($locked['PRICE_SNAPSHOT_JSON'] ?? ''), true)['discount_type'] ?? ''
                    )
                    || ($locked['IDEMPOTENCY_KEY'] ?? null) !== $opKey
                    || ($locked['UUID_OPERATION'] ?? null) !== $uuid
                    || ($locked['STATUS'] ?? null) !== 'PENDING_VALIDATION'
                    || ($locked['SOURCE_CHANNEL'] ?? null) !== 'WEB'
                    || ($locked['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
                    || (string)($locked['SOURCE_ID'] ?? '') !== (string)$id
                    || !self::matchesLockedSnapshot($locked, $id, $idpag, $hash)) {
                    return false;
                }
                $webGuard->assertPendingHoldingLock($locked, $discount);
                self::verifyOriginalWebReceipt($web, $locked, $id, $idpag, $hash);
                return true;
            },
            static fn(\PDO $db, array $locked, string $party, string $discount): array => [
                'configured' => true,
                'rule_code' => $rule['rule_code'],
                'rule_version' => $rule['rule_version'],
            ]
        );
        try {
            $case = $registrar->request(
                $sif, $actor, $requestId, $uuid, $subject, $type,
                new \DateTimeImmutable('now', new \DateTimeZone('UTC'))
            );
        } catch (\Throwable $e) {
            $webGuard->releaseHeld(false);
            throw $e;
        }
        $webGuard->releaseHeld(true);

        // Separate transaction: a failure leaves a recoverable PENDING case,
        // never an apparent document upload. A revoked grant is never revived.
        $sif->beginTransaction();
        try {
            $q = $sif->prepare('SELECT STATUS,UUID_OPERATION,SUBJECT_PARTY_KEY,DISCOUNT_TYPE
                FROM discount_validation WHERE UUID_VALIDATION=? FOR UPDATE');
            $q->execute([$case['uuid_validation']]);
            $rows = $q->fetchAll(\PDO::FETCH_ASSOC);
            if (count($rows) !== 1 || $rows[0]['STATUS'] !== 'PENDING'
                || $rows[0]['UUID_OPERATION'] !== $uuid
                || $rows[0]['SUBJECT_PARTY_KEY'] !== $subject
                || $rows[0]['DISCOUNT_TYPE'] !== $type) {
                throw SifException::conflict('UC020b evidence case was decided or changed.');
            }
            $q = $sif->prepare('SELECT REVOKED_AT,EXPIRES_AT,GRANTED_BY
                FROM discount_evidence_access_grant
                WHERE UUID_VALIDATION=? AND ACTOR_ID=? AND ACTION_CODE=? FOR UPDATE');
            $q->execute([$case['uuid_validation'], $actor, 'SUBMIT_EVIDENCE']);
            $grants = $q->fetchAll(\PDO::FETCH_ASSOC);
            if (count($grants) > 1) throw SifException::conflict('UC020b duplicate upload grant.');
            if (!$grants) {
                // Both DATETIME columns use UTC. Do not inherit the MySQL session
                // timezone for CREATED_AT while EXPIRES_AT is built with gmdate().
                $q = $sif->prepare('INSERT INTO discount_evidence_access_grant
                    (UUID_VALIDATION,ACTOR_ID,ACTION_CODE,GRANTED_BY,EXPIRES_AT,CREATED_AT)
                    VALUES (?,?,?,?,?,UTC_TIMESTAMP())');
                $q->execute([
                    $case['uuid_validation'], $actor, 'SUBMIT_EVIDENCE',
                    'UC020B_ENROLLMENT_BRIDGE', gmdate('Y-m-d H:i:s', time() + $ttl),
                ]);
            } else {
                $expires=\DateTimeImmutable::createFromFormat(
                    '!Y-m-d H:i:s', (string)($grants[0]['EXPIRES_AT'] ?? ''),
                    new \DateTimeZone('UTC')
                );
                if (($grants[0]['REVOKED_AT'] ?? null) !== null
                    || ($grants[0]['GRANTED_BY'] ?? '') !== 'UC020B_ENROLLMENT_BRIDGE'
                    || $expires === false
                    || $expires <= new \DateTimeImmutable('now',new \DateTimeZone('UTC'))) {
                    throw SifException::forbidden('UC020b upload authority expired or revoked.');
                }
            }
            SensitiveDiscountCommitAcknowledgement::commit($sif, 'UC020b proof grant COMMIT uncertain.');
        } catch (\Throwable $e) {
            SensitiveDiscountCommitAcknowledgement::rollbackBestEffort($sif);
            throw $e;
        }
        return [
            'uuid_validation' => $case['uuid_validation'], 'uuid_operation' => $uuid,
            'status' => 'PENDING', 'idempotency_reused' => $case['idempotency_reused'],
            'submit_grant_confirmed' => true,
        ];
    }

    /**
     * Recheck the commercial operation under the registrar's SIF row lock:
     * the pre-lock snapshot cannot authorize a mutable business operation.
     */
    private static function matchesLockedSnapshot(array $op, int $id, int $idpag, string $hash): bool
    {
        try {
            $value = json_decode((string)($op['PRICE_SNAPSHOT_JSON'] ?? ''), true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }
        return is_array($value)
            && ($value['schema'] ?? null) === 'UC020B_WEB_PENDING_V1'
            && ($value['source_id'] ?? null) === $id
            && ($value['idpag'] ?? null) === $idpag
            && ($value['request_sha256'] ?? null) === $hash
            && ($value['payment_enabled'] ?? null) === false
            && ($value['fiscal_authorized'] ?? null) === false
            && ($op['CURRENCY'] ?? null) === 'EUR'
            && ($op['UUID_INTENT'] ?? null) === null
            && ($op['UUID_PAYMENT'] ?? null) === null
            && ($op['UUID_FACTURA'] ?? null) === null;
    }

    private static function verifyOriginalWebReceipt(
        \PDO $web, array $op, int $id, int $idpag, string $hash
    ): void {
        if (!$web->inTransaction()) throw SifException::conflict('UC020b WEB read lock lost.');
        $columns = SensitiveDiscountPendingReceiptIntegrity::documentColumnSuffix($web);
        // FRACCIONAT=1 is part of the immutable WEB quote fingerprint. Re-read
        // it with the original enrollment; otherwise the verifier defaults to 0
        // and incorrectly rejects legitimate documentary installments.
        $q = $web->prepare('SELECT ID,DNI,CURS,`ANY`,MES,IDPAG,TIPUS_DESC,VALID_DESC,
            A_PAGAR,PAGAMENT,FRACCIONAT' . $columns . ' FROM inscripcions WHERE ID=? LIMIT 2 FOR SHARE');
        $q->execute([$id]);
        $rows = $q->fetchAll(\PDO::FETCH_ASSOC);
        $q = $web->prepare('SELECT REQUEST_HASH,ACADEMIC_KEY,ID_INSC,
            QUOTE_FINGERPRINT,DISCOUNT_TYPE,GROSS_AMOUNT,NET_AMOUNT
            FROM uc020b_pending_enrollment_request WHERE ID_INSC=? LIMIT 2 FOR SHARE');
        $q->execute([$id]);
        $receipts = $q->fetchAll(\PDO::FETCH_ASSOC);
        $q = $web->prepare('SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 2 FOR SHARE');
        $q->execute([$idpag]);
        $bindings = $q->fetchAll(\PDO::FETCH_COLUMN);
        if (count($rows) !== 1 || count($receipts) !== 1
            || count($bindings) !== 1 || (string)$bindings[0] !== (string)$id
            || (string)($rows[0]['IDPAG'] ?? '') !== (string)$idpag
            || ($receipts[0]['REQUEST_HASH'] ?? null) !== $hash
            || (string)($receipts[0]['DISCOUNT_TYPE'] ?? '') !== (string)($rows[0]['TIPUS_DESC'] ?? '')) {
            throw SifException::conflict('UC020b proof does not belong to the original enrollment.');
        }
        try {
            $gross = DecimalAmount::cents($receipts[0]['GROSS_AMOUNT'] ?? null);
            $net = DecimalAmount::cents($receipts[0]['NET_AMOUNT'] ?? null);
            $sifGross = DecimalAmount::cents($op['GROSS_AMOUNT'] ?? null);
            $sifNet = DecimalAmount::cents($op['NET_AMOUNT'] ?? null);
        } catch (\InvalidArgumentException $e) {
            throw SifException::conflict('UC020b proof price is invalid.');
        }
        if ($gross !== $sifGross || $net !== $sifNet
            || ($op['PRODUCT_CODE'] ?? null) !== $rows[0]['CURS']
            || ($op['PRODUCT_EDITION'] ?? null) !== $rows[0]['MES']) {
            throw SifException::conflict('UC020b proof quote differs from the staged operation.');
        }
        SensitiveDiscountPendingReceiptIntegrity::assertMatches(
            $hash, $rows[0], $receipts[0],
            DecimalAmount::format($gross), DecimalAmount::format($net)
        );
    }
}
