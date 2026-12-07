<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\NovicePromotionEvidenceFilePolicy;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

/**
 * UC-111 A111-02. Privileged WEB -> PAY ingress, never a browser upload.
 * The caller's independent WEB session/receipt ownership check is mandatory;
 * this service ALSO checks the committed WEB and staged SIF identities.
 * Does not make a secretary decision, grant, payment, invoice or notification.
 */
final class NovicePromotionEvidenceIngress
{
    public const HARD_MAX_BYTES = 5242880;

    /** @return array{id_insc:int,canonical_party_key:?string,mime_type:string,bytes:string,source:string} */
    public static function decodeEnvelope(array $payload, int $maxBytes): array
    {
        if ($maxBytes < 1 || $maxBytes > self::HARD_MAX_BYTES
            || ($payload['action'] ?? null) !== 'submit_novice_qualification'
            || !in_array(($payload['source'] ?? null), ['WEB_AUTHORIZED_UPLOAD', 'WEB_VERIFIED_CAMPUS'], true)
            || !is_int($payload['id_insc'] ?? null)
            || $payload['id_insc'] < 1
            || (
                ($payload['source'] ?? null) === 'WEB_AUTHORIZED_UPLOAD'
                    ? (!is_string($payload['canonical_party_key'] ?? null)
                        || preg_match('/^[A-Za-z0-9][A-Za-z0-9:_-]{0,99}$/D', $payload['canonical_party_key']) !== 1)
                    : array_key_exists('canonical_party_key', $payload)
            )
            || !is_string($payload['mime_type'] ?? null)
            || !in_array($payload['mime_type'], ['application/pdf', 'image/jpeg', 'image/png'], true)
            || !is_string($payload['evidence_base64'] ?? null)
        ) {
            throw SifException::validation('Invalid restricted qualification request.');
        }
        $encoded = $payload['evidence_base64'];
        $encodedLimit = intdiv($maxBytes + 2, 3) * 4;
        if ($encoded === '' || strlen($encoded) > $encodedLimit || strlen($encoded) % 4 !== 0) {
            throw SifException::validation('Invalid restricted qualification size.');
        }
        $bytes = base64_decode($encoded, true);
        if (!is_string($bytes) || $bytes === '' || strlen($bytes) > $maxBytes
            || !hash_equals($encoded, base64_encode($bytes))) {
            throw SifException::validation('Invalid restricted qualification encoding.');
        }
        return [
            'id_insc' => $payload['id_insc'],
            'canonical_party_key' => $payload['source'] === 'WEB_VERIFIED_CAMPUS' ? null : $payload['canonical_party_key'],
            'source' => $payload['source'],
            'mime_type' => $payload['mime_type'],
            'bytes' => $bytes,
        ];
    }

    /**
     * A privileged transport alone never establishes ownership of a JASOM
     * document. Require exactly one pending SIF operation AND WEB row and
     * compare actual participant identity. No approval can be inferred here.
     */
    public static function requirePendingAssociation(\PDO $sifDb, \PDO $webDb, int $idInsc, ?string $partyKey, bool $useWebLock = true): string
    {
        $statement = $sifDb->prepare(
            "SELECT op.UUID_OPERATION, op.STATUS AS OP_STATUS, op.SOURCE_ID,
                    validation.UUID_VALIDATION, validation.STATUS AS VALIDATION_STATUS,
                    validation.SUBJECT_PARTY_KEY, party.PARTY_KEY, party.NIF_CIF
             FROM commercial_operation op
             JOIN discount_validation validation
               ON validation.UUID_OPERATION = op.UUID_OPERATION
              AND validation.DISCOUNT_TYPE = 'NOVICE_TEACHER'
             JOIN commercial_operation_party party
               ON party.UUID_OPERATION = op.UUID_OPERATION
              AND party.PARTY_ROLE = 'PARTICIPANT'
             WHERE op.SOURCE_TYPE = 'CURS' AND op.PRODUCT_TYPE = 'CURS'
               AND op.PRODUCT_CODE = 'JASOM' AND op.SOURCE_ID = ?
             LIMIT 2"
        );
        $statement->execute([(string) $idInsc]);
        $operations = $statement->fetchAll(\PDO::FETCH_ASSOC);
        if (count($operations) !== 1) {
            throw SifException::conflict('A unique pending JASOM evidence operation is required.');
        }
        $operation = $operations[0];
        if ((string) $operation['OP_STATUS'] !== 'PENDING_VALIDATION'
            || (string) $operation['VALIDATION_STATUS'] !== 'PENDING'
            || (string) $operation['SOURCE_ID'] !== (string) $idInsc
            || trim((string) ($operation['PARTY_KEY'] ?? '')) === ''
            // PAY owns the stable party key, not Moodle or a browser field.
            || !hash_equals((string) $operation['PARTY_KEY'], (string) $operation['SUBJECT_PARTY_KEY'])
            || ($partyKey !== null && !hash_equals($partyKey, (string) $operation['PARTY_KEY']))
            || !is_string($operation['UUID_VALIDATION'] ?? null)
            || trim($operation['UUID_VALIDATION']) === ''
        ) {
            throw SifException::conflict('JASOM documentary association is not pending or not owned.');
        }

        // For WEB_VERIFIED_CAMPUS the WEB HMAC handler already owns
        // both UC106 binding + JASOM row locks until PAY returns. Do NOT
        // acquire the same lock on this second WEB connection: that would
        // create a cross-request wait cycle and make every upload time out.
        $legacySql = "SELECT i.CURS, i.DNI, r.VALIDAT
             FROM inscripcions i JOIN recent_titulat r ON r.ID_INSC = i.ID
             WHERE i.ID = ? AND i.CURS = 'JASOM' LIMIT 2";
        $legacy = $webDb->prepare($legacySql . ($useWebLock ? ' FOR UPDATE' : ''));
        $legacy->execute([$idInsc]);
        $rows = $legacy->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1 || (string) $rows[0]['CURS'] !== 'JASOM'
            || !in_array($rows[0]['VALIDAT'] ?? null, [0, '0'], true)
        ) {
            throw SifException::conflict('Committed JASOM enrollment is missing or no longer pending.');
        }
        $identity = static fn (string $v): string => strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim($v)));
        $webIdentity = $identity((string) ($rows[0]['DNI'] ?? ''));
        $sifIdentity = $identity((string) ($operation['NIF_CIF'] ?? ''));
        if ($webIdentity === '' || $sifIdentity === '' || !hash_equals($sifIdentity, $webIdentity)) {
            throw SifException::conflict('JASOM evidence participant identity mismatch.');
        }
        return (string) $operation['UUID_VALIDATION'];
    }

    /** @return array{storage_status:string,idempotency_reused:bool} */
    public function submit(
        \PDO $sifDb,
        \PDO $webDb,
        array $payload,
        string $actorId,
        string $privateRoot,
        int $maxBytes,
        array $allowedMime,
        string $retentionCode,
        int $retentionDays,
        ?string $documentRoot = null
    ): array {
        if (trim($actorId) !== 'web-novice-evidence'
            || $retentionCode === '' || strlen($retentionCode) > 60
            || preg_match('/^[A-Z0-9_:-]+$/D', $retentionCode) !== 1
            || $retentionDays < 1 || $retentionDays > 3650
            || $allowedMime === []
            || !class_exists(NovicePromotionEvidenceMimeGuard::class)
        ) {
            // Dependency #965 and a deliberate retention decision must be
            // integrated/configured BEFORE this route can ever be enabled.
            throw SifException::unavailable('Private qualification policy is not ready.');
        }
        $root = realpath(trim($privateRoot));
        $public = $documentRoot !== null ? realpath($documentRoot) : false;
        if ($root === false || !is_dir($root) || !is_writable($root)
            || $public === false
            || $root === $public
            || str_starts_with($root . DIRECTORY_SEPARATOR, rtrim($public, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
        ) {
            throw SifException::unavailable('Private qualification storage boundary unavailable.');
        }
        $envelope = self::decodeEnvelope($payload, $maxBytes);
        if (!in_array($envelope['mime_type'], $allowedMime, true)) {
            throw SifException::validation('Unsupported qualification type.');
        }
        if ($webDb->inTransaction()) {
            throw new \LogicException('Restricted WEB evidence transaction must be independent.');
        }
        // Row locking on MyISAM is ineffective: refuse to claim owner safety
        // before moving sensitive bytes into the private SIF store.
        $engines = $webDb->query(
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('inscripcions', 'recent_titulat')"
        )->fetchAll(\PDO::FETCH_KEY_PAIR);
        if (count($engines) !== 2
            || strtoupper((string) ($engines['inscripcions'] ?? '')) !== 'INNODB'
            || strtoupper((string) ($engines['recent_titulat'] ?? '')) !== 'INNODB') {
            throw SifException::unavailable('JASOM WEB enrollment locking is not ready.');
        }
        if ($envelope['source'] === 'WEB_VERIFIED_CAMPUS') {
            // The separate signed WEB handler keeps the enrollment and UC106
            // binding locked across the network call. PAY uses a consistent,
            // non-locking WEB read, but still locks discount_validation in SIF.
            return $this->storeWithWebOwnerLock(
                $sifDb, $webDb, $envelope, $actorId, $root,
                $maxBytes, $allowedMime, $retentionCode, $retentionDays, false
            );
        }
        if (!$webDb->beginTransaction()) {
            throw SifException::unavailable('Cannot lock JASOM evidence ownership.');
        }
        try {
            return $this->storeWithWebOwnerLock(
                $sifDb, $webDb, $envelope, $actorId, $root,
                $maxBytes, $allowedMime, $retentionCode, $retentionDays, true
            );
        } finally {
            if ($webDb->inTransaction()) $webDb->rollBack();
        }
    }

    /** @return array{storage_status:string,idempotency_reused:bool} */
    private function storeWithWebOwnerLock(
        \PDO $sifDb, \PDO $webDb, array $envelope, string $actorId,
        string $root, int $maxBytes, array $allowedMime, string $retentionCode,
        int $retentionDays, bool $localWebLock
    ): array {
        $uuid = self::requirePendingAssociation(
            $sifDb, $webDb, $envelope['id_insc'], $envelope['canonical_party_key'], $localWebLock
        );
        $bytes = $envelope['bytes'];
        $digest = hash('sha256', $bytes);
        $temp = tempnam($root, '.uc111-ingress-');
        if ($temp === false) {
            throw SifException::unavailable('Restricted temporary evidence path unavailable.');
        }
        try {
            if (!@chmod($temp, 0600)
                || file_put_contents($temp, $bytes, LOCK_EX) !== strlen($bytes)
                || !hash_equals($digest, (string) hash_file('sha256', $temp))) {
                throw SifException::unavailable('Restricted qualification integrity check failed.');
            }
            NovicePromotionEvidenceMimeGuard::assertContentMatches($temp, $envelope['mime_type']);
            $deleteAfter = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
                ->modify('+' . $retentionDays . ' days');
            $service = new NovicePromotionEvidenceService(
                new UuidGenerator(),
                new NovicePromotionEvidenceFilePolicy($maxBytes, $allowedMime),
                new FilesystemNovicePromotionPrivateEvidenceStorage($root)
            );
            $saved = $service->store(
                $sifDb, $uuid, $temp, 'restricted-academic-proof',
                $envelope['mime_type'], $actorId,
                'UC111|EVID|' . hash('sha256', $uuid . '|' . $digest),
                'NOVICE_ACADEMIC_QUALIFICATION', $retentionCode, $deleteAfter
            );
            if ($localWebLock && !$webDb->commit()) {
                // SIF may already have committed READY. Never erase evidence
                // or silently retry on a cross-database uncertain result.
                throw SifException::conflict('WEB evidence owner lock could not be finalized.');
            }
            return [
                'storage_status' => (string) $saved['storage_status'],
                'idempotency_reused' => (bool) $saved['idempotency_reused'],
            ];
        } finally {
            @unlink($temp);
        }
    }
}
