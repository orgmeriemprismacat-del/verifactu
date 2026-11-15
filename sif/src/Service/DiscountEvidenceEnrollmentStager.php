<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

/**
 * Idempotent documentary case creation. Both PDOs must be trusted server connections.
 * WEB owns inscription/price; SIF stores a NON_BILLABLE evidence case only.
 * No payment, invoice, price or notification is created by this service.
 */
final class DiscountEvidenceEnrollmentStager
{
    public function __construct(private UuidGenerator $uuid) {}

    /** @return array{uuid_validation:string,uuid_operation:string,status:string,idempotency_reused:bool} */
    public function stage(\PDO $sif, \PDO $web, int $idInsc, int $idpag, string $trustedActor, int $grantTtlSeconds): array
    {
        if ($sif->inTransaction() || $web->inTransaction()) {
            throw new \LogicException('UC116 enrollment stager must own its database transactions.');
        }
        if (!preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D', $trustedActor)
            || $grantTtlSeconds < 300 || $grantTtlSeconds > 604800 || $idInsc < 1 || $idpag < 1) {
            throw SifException::validation('UC116 trusted enrollment configuration is invalid.');
        }
        // A legacy MyISAM enrollment table cannot guarantee FOR UPDATE semantics.
        $engine = $web->prepare("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inscripcions'");
        $engine->execute();
        if (strtoupper((string) $engine->fetchColumn()) !== 'INNODB') {
            throw SifException::unavailable('UC116 trusted enrollment requires InnoDB locking.');
        }
        // Acquire the SIF operation lock BEFORE any WEB row lock. The
        // projector/checkout already run SIF -> WEB. The old WEB -> SIF
        // ordering could deadlock concurrently with a pending projection.
        // The unique idempotency key serializes case creation on retries.
        $key = 'UC116|DOC|INSCRIPCIO:' . $idInsc;
        $sif->beginTransaction();
        try {
            $scope = $sif->prepare(
                'SELECT UUID_OPERATION FROM commercial_operation '
                . 'WHERE IDEMPOTENCY_KEY=? LIMIT 2 FOR UPDATE'
            );
            $scope->execute([$key]);
            $scopeRows = $scope->fetchAll(\PDO::FETCH_COLUMN);
            if (!is_array($scopeRows) || count($scopeRows) > 1) {
                throw SifException::conflict('UC116 documentary origin lock is ambiguous.');
            }
            $web->beginTransaction();
            try {
            $q = $web->prepare('SELECT ID, IDPAG, DNI, CURS, `ANY`, MES, TIPUS_DESC, VALID_DESC, '
                . 'PAGAMENT, GENERAT, FACTURA_RELACIONADA, `INSC CURS`, TIPUS_INSC '
                . 'FROM inscripcions WHERE ID = ? FOR UPDATE');
            $q->execute([$idInsc]);
            $rows = $q->fetchAll(\PDO::FETCH_ASSOC);
            if (count($rows) !== 1) throw SifException::conflict('UC116 enrollment is absent or ambiguous.');
            $q = $web->prepare('SELECT ID FROM inscripcions WHERE IDPAG = ? LIMIT 2 FOR UPDATE');
            $q->execute([$idpag]);
            $idpagRows = $q->fetchAll(\PDO::FETCH_COLUMN);
            if (count($idpagRows) !== 1 || (string) $idpagRows[0] !== (string) $idInsc) {
                throw SifException::conflict('UC116 IDPAG is not uniquely bound to the enrollment.');
            }
            $snapshot = DiscountEvidenceEnrollmentPolicy::validate($rows[0], $idInsc, $idpag);
            try {
                $q = $sif->prepare('SELECT * FROM commercial_operation WHERE IDEMPOTENCY_KEY = ? FOR UPDATE');
                $q->execute([$key]);
                $operation = $q->fetch(\PDO::FETCH_ASSOC);
                $created = !is_array($operation);
                if ($created) {
                    // The source scope may have historical or concurrent duplicates; never select one silently.
                    $q = $sif->prepare("SELECT UUID_OPERATION FROM commercial_operation WHERE SOURCE_TYPE = 'UC116_DOC' AND SOURCE_ID = ? FOR UPDATE");
                    $q->execute([(string) $idInsc]);
                    if (count($q->fetchAll(\PDO::FETCH_COLUMN)) !== 0) {
                        throw SifException::conflict('UC116 case already has a conflicting origin operation.');
                    }
                    $op = $this->uuid->generate();
                    $price = json_encode(['document_only' => true, 'fiscal_effect' => false], JSON_THROW_ON_ERROR);
                    $tax = json_encode(['fiscal_effect' => false], JSON_THROW_ON_ERROR);
                    $q = $sif->prepare('INSERT INTO commercial_operation '
                        . '(UUID_OPERATION,IDEMPOTENCY_KEY,OPERATION_TYPE,SOURCE_CHANNEL,SOURCE_TYPE,SOURCE_ID,'
                        . 'PRODUCT_TYPE,PRODUCT_CODE,PRODUCT_EDITION,CLASSIFICATION,CLASSIFICATION_REASON,STATUS,'
                        . 'CURRENCY,GROSS_AMOUNT,DISCOUNT_AMOUNT,NET_AMOUNT,PRICE_SNAPSHOT_JSON,TAX_SNAPSHOT_JSON,CREATED_BY)'
                        . ' VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                    $q->execute([$op, $key, 'DOCUMENTARY_VALIDATION', 'WEB', 'UC116_DOC', (string) $idInsc,
                        'CURS', $snapshot['course'], $snapshot['edition'], 'NON_BILLABLE',
                        'DOCUMENTARY_EVIDENCE_ONLY', 'PENDING_VALIDATION', 'EUR', '0.00', '0.00', '0.00',
                        $price, $tax, $trustedActor]);
                    $q = $sif->prepare('INSERT INTO commercial_operation_party '
                        . '(UUID_OPERATION,PARTY_KEY,PARTY_ROLE,NIF_CIF,NOM_RAO,PRODUCT_CODE,PRODUCT_EDITION,SNAPSHOT_JSON)'
                        . ' VALUES (?,?,?,NULL,?,?,?,?)');
                    $q->execute([$op, $snapshot['subject'], 'PARTICIPANT', 'RESTRICTED',
                        $snapshot['course'], $snapshot['edition'], '{"purpose":"UC116_DOCUMENTARY_PROOF"}']);
                    $operation = ['UUID_OPERATION' => $op, 'IDEMPOTENCY_KEY' => $key,
                        'SOURCE_TYPE' => 'UC116_DOC', 'SOURCE_ID' => (string) $idInsc,
                        'PRODUCT_CODE' => $snapshot['course'], 'PRODUCT_EDITION' => $snapshot['edition'],
                        'CLASSIFICATION' => 'NON_BILLABLE', 'STATUS' => 'PENDING_VALIDATION'];
                }
                $op = (string) $operation['UUID_OPERATION'];
                if ((string) ($operation['SOURCE_TYPE'] ?? '') !== 'UC116_DOC'
                    || (string) ($operation['SOURCE_ID'] ?? '') !== (string) $idInsc
                    || (string) ($operation['PRODUCT_CODE'] ?? '') !== $snapshot['course']
                    || (string) ($operation['PRODUCT_EDITION'] ?? '') !== $snapshot['edition']
                    || (string) ($operation['CLASSIFICATION'] ?? '') !== 'NON_BILLABLE'
                    || (string) ($operation['STATUS'] ?? '') !== 'PENDING_VALIDATION') {
                    throw SifException::conflict('UC116 existing documentary operation conflicts with the trusted enrollment.');
                }
                $q = $sif->prepare("SELECT PARTY_KEY FROM commercial_operation_party WHERE UUID_OPERATION = ? AND PARTY_ROLE = 'PARTICIPANT' FOR UPDATE");
                $q->execute([$op]);
                $parties = $q->fetchAll(\PDO::FETCH_COLUMN);
                if (count($parties) !== 1 || !hash_equals($snapshot['subject'], (string) $parties[0])) {
                    throw SifException::conflict('UC116 participant does not match the current WEB enrollment.');
                }
                $q = $sif->prepare('SELECT UUID_VALIDATION,STATUS,DISCOUNT_TYPE,SUBJECT_PARTY_KEY '
                    . 'FROM discount_validation WHERE UUID_OPERATION = ? FOR UPDATE');
                $q->execute([$op]);
                $validations = $q->fetchAll(\PDO::FETCH_ASSOC);
                if ($validations === []) {
                    $validation = $this->uuid->generate();
                    $rule = 'UC116_DOCUMENTARY_REVIEW_V1';
                    $snapshotJson = json_encode(['version' => $rule, 'idpag' => $idpag,
                        'manual_review_required' => true, 'document_only' => true], JSON_THROW_ON_ERROR);
                    $q = $sif->prepare('INSERT INTO discount_validation '
                        . '(UUID_VALIDATION,UUID_OPERATION,DISCOUNT_TYPE,SUBJECT_PARTY_KEY,STATUS,RULE_VERSION,'
                        . 'RULE_SNAPSHOT_JSON,REQUESTED_AT,IDEMPOTENCY_KEY) '
                        . 'VALUES (?,?,?,?,?,?,?,?,?)');
                    $q->execute([$validation, $op, $snapshot['discount_type'], $snapshot['subject'],
                        'PENDING', $rule, $snapshotJson, gmdate('Y-m-d H:i:s'), 'UC116|REQUEST|' . $idInsc]);
                } elseif (count($validations) === 1
                    && (string) $validations[0]['STATUS'] === 'PENDING'
                    && (string) $validations[0]['DISCOUNT_TYPE'] === $snapshot['discount_type']
                    && hash_equals($snapshot['subject'], (string) $validations[0]['SUBJECT_PARTY_KEY'])) {
                    $validation = (string) $validations[0]['UUID_VALIDATION'];
                } else {
                    throw SifException::conflict('UC116 validation is absent or has been resolved differently.');
                }
                $q = $sif->prepare('SELECT ACTION_CODE,REVOKED_AT,EXPIRES_AT,GRANTED_BY '
                    . 'FROM discount_evidence_access_grant WHERE UUID_VALIDATION = ? AND ACTOR_ID = ? AND ACTION_CODE = ? FOR UPDATE');
                $q->execute([$validation, $trustedActor, 'SUBMIT_EVIDENCE']);
                $grants = $q->fetchAll(\PDO::FETCH_ASSOC);
                if (count($grants) > 1) throw SifException::conflict('UC116 duplicate submission grants.');
                if ($grants === []) {
                    // Always store both dates in UTC, independent of the MySQL session timezone.
                    $q = $sif->prepare('INSERT INTO discount_evidence_access_grant '
                        . '(UUID_VALIDATION,ACTOR_ID,ACTION_CODE,GRANTED_BY,EXPIRES_AT,CREATED_AT) '
                        . 'VALUES (?,?,?,?,?,UTC_TIMESTAMP())');
                    $q->execute([$validation, $trustedActor, 'SUBMIT_EVIDENCE',
                        'UC116_ENROLLMENT_BRIDGE', gmdate('Y-m-d H:i:s', time() + $grantTtlSeconds)]);
                } else {
                    // EXPIRES_AT is a UTC DATETIME, not a PHP-local timestamp.
                    $expires = \DateTimeImmutable::createFromFormat(
                        '!Y-m-d H:i:s', (string) ($grants[0]['EXPIRES_AT'] ?? ''),
                        new \DateTimeZone('UTC')
                    );
                    if (($grants[0]['REVOKED_AT'] ?? null) !== null
                        || (string) ($grants[0]['GRANTED_BY'] ?? '') !== 'UC116_ENROLLMENT_BRIDGE'
                        || $expires === false
                        || $expires <= new \DateTimeImmutable('now', new \DateTimeZone('UTC'))) {
                        // Replays cannot silently reinstate revoked/expired capabilities.
                        throw SifException::forbidden('UC116 submission access expired or was revoked.');
                    }
                }
                $sif->commit();
                $web->commit();
                return ['uuid_operation' => $op, 'uuid_validation' => $validation,
                    'status' => 'PENDING', 'idempotency_reused' => !$created];
            } catch (\Throwable $error) {
                if ($sif->inTransaction()) $sif->rollBack();
                throw $error;
            }
            } catch (\Throwable $error) {
                if ($web->inTransaction()) $web->rollBack();
                throw $error;
            }
        } catch (\Throwable $error) {
            if ($sif->inTransaction()) $sif->rollBack();
            throw $error;
        }
    }
}
