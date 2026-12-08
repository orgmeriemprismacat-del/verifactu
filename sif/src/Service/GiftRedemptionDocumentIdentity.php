<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialEntitlementRepository;

/** UC087 documentary identity for UC018 only; never an academic lock or fiscal ID. */
final class GiftRedemptionDocumentIdentity
{
    public static function fromRow(array $row): array
    {
        $number = strtoupper(trim((string) ($row['DNI'] ?? '')));
        $type = $row['TIPUS_DOCUMENT'] ?? null;
        $country = $row['PAIS_EMISSOR_DOCUMENT'] ?? null;
        if ($type === null && $country === null) {
            if ($number === '' || strlen($number) > 30 || preg_match('/[^\x20-\x7e]/', $number)
                || preg_match('/[A-Z0-9]/', $number) !== 1) {
                throw SifException::conflict('Invalid historical gift document');
            }
            return ['type' => null, 'country' => null, 'number' => $number];
        }
        if (!is_string($type) || !is_string($country)
            || !in_array($type, ['DNI','NIE','PASSAPORT','DOC_ID_ESTRANGER','ALTRE_ACREDITATIU'], true)
            || preg_match('/^[A-Z]{2}$/D', $country) !== 1
            || !in_array($country, array_merge(
                array_diff(\Prisma\Sif\Aeat\AeatRecipientCountryCatalog::codes(), ['QU','XB','XU','XN','XG']),
                ['AX','BL','EH','GF','GP','MF','MQ','SJ']
            ), true)) {
            throw SifException::conflict('Invalid gift document classification');
        }
        if (in_array($type, ['DNI','NIE'], true)) {
            $pattern = $type === 'DNI' ? '/^[0-9]{8}[A-Z]$/D' : '/^[XYZ][0-9]{7}[A-Z]$/D';
            if ($country !== 'ES' || preg_match($pattern, $number) !== 1) {
                throw SifException::conflict('Invalid Spanish gift document');
            }
            $digits = $type === 'DNI' ? substr($number,0,8)
                : ['X'=>'0','Y'=>'1','Z'=>'2'][$number[0]] . substr($number,1,7);
            if ('TRWAGMYFPDXBNJZSQVHLCKE'[((int)$digits)%23] !== $number[8]) {
                throw SifException::conflict('Invalid Spanish gift document control');
            }
        } elseif (strlen($number) < 3 || strlen($number) > 30
            || preg_match('/\A[A-Z0-9][A-Z0-9 .\/-]*[A-Z0-9]\z/D', $number) !== 1) {
            throw SifException::conflict('Invalid foreign gift document');
        }
        return ['type'=>$type,'country'=>$country,'number'=>$number];
    }

    /** Verification is not a holder alias: it includes the exact declaration. */
    public static function verificationKey(array $identity): string
    {
        return 'person:id:' . hash('sha256', 'UC087-GIFT-V2|' . ($identity['type'] ?? 'LEGACY')
            . '|' . ($identity['country'] ?? '') . '|' . $identity['number']);
    }

    /**
     * Preserve the existing holder namespace for every document. This coarse
     * key is never sufficient evidence of a person or of a destination.
     * NULL/NULL is admitted only after the resolver/stager prove a committed
     * WEB enrollment and an existing paid SIF entitlement (not a new WEB
     * enrollment or historical entitlement backfill).
     */
    public static function newPartyKey(array $identity): string
    {
        return self::legacyKey($identity);
    }

    /** Exact evidence passed server-to-server from resolver to stager. */
    public static function assertVerificationKey(array $identity, mixed $expected): void
    {
        if (!is_string($expected) || !hash_equals(self::verificationKey($identity), $expected)) {
            throw SifException::conflict('Trusted gift document changed before staging');
        }
    }

    public static function operationKey(string $entitlementUuid, int $enrollmentId): string
    {
        if ($entitlementUuid === '' || $enrollmentId < 1) {
            throw SifException::conflict('Gift destination scope is incomplete');
        }
        return 'GIFT|REDEEM|ENTITLEMENT:' . $entitlementUuid . '|INSC:' . $enrollmentId;
    }

    /** A coarse holder match must never authorize the destination of another gift. */
    public static function assertDestinationScope(array $operation, array $entitlement): void
    {
        $uuid = (string) ($entitlement['UUID_ENTITLEMENT'] ?? '');
        $source = (string) ($operation['SOURCE_ID'] ?? '');
        $price = json_decode((string) ($operation['PRICE_SNAPSHOT_JSON'] ?? ''), true);
        if (!ctype_digit($source) || (string)(int)$source !== $source
            || ($operation['IDEMPOTENCY_KEY'] ?? null) !== self::operationKey($uuid, (int)$source)
            || !is_array($price) || ($price['gift_entitlement_uuid'] ?? null) !== $uuid) {
            throw SifException::conflict('Gift destination is not bound to this entitlement');
        }
    }

    /**
     * New participants have exact frozen documentary evidence, including
     * explicitly unknown metadata for a committed legacy replay. For old
     * snapshots, the signed orchestrator has already checked the exact
     * participant in the scoped stage; never rewrite or infer its metadata.
     */
    public static function assertDestinationDocument(array $party, string $holder, mixed $expected): void
    {
        $snapshot = json_decode((string) ($party['SNAPSHOT_JSON'] ?? ''), true);
        if (!is_array($snapshot)) {
            throw SifException::conflict('Gift participant snapshot is invalid');
        }
        if (!array_key_exists('document_identity', $snapshot)) {
            // Existing stage snapshots predate typed evidence. Require the exact
            // stored number and the server proof for an unknown or valid Spanish
            // classification already admitted by the staging check. No metadata
            // is inferred or persisted. Foreign typed snapshots remain REVIEW.
            foreach ([[null, null], ['DNI', 'ES'], ['NIE', 'ES']] as [$type, $country]) {
                try {
                    $identity = self::fromRow([
                        'DNI' => $party['NIF_CIF'] ?? null,
                        'TIPUS_DOCUMENT' => $type,
                        'PAIS_EMISSOR_DOCUMENT' => $country,
                    ]);
                } catch (SifException $exception) {
                    continue;
                }
                if (is_string($expected) && hash_equals(self::verificationKey($identity), $expected)
                    && self::matchesStoredParty($identity, $party, $holder)) {
                    return;
                }
            }
            throw SifException::conflict('Historical gift participant documentary evidence differs');
        }
        $frozen = $snapshot['document_identity'];
        if (!is_array($frozen) || !array_key_exists('type', $frozen) || !array_key_exists('country', $frozen)) {
            throw SifException::conflict('Gift participant document snapshot is incomplete');
        }
        $identity = self::fromRow([
            'DNI' => $party['NIF_CIF'] ?? null,
            'TIPUS_DOCUMENT' => $frozen['type'],
            'PAIS_EMISSOR_DOCUMENT' => $frozen['country'],
        ]);
        if (!self::matchesStoredParty($identity, $party, $holder)
            || !is_string($expected) || !hash_equals(self::verificationKey($identity), $expected)) {
            throw SifException::conflict('Gift participant documentary evidence differs');
        }
    }

    private static function legacyKey(array $identity): string
    {
        return 'person:id:' . hash('sha256', (string) preg_replace('/[^A-Z0-9]/', '', $identity['number']));
    }

    /** Freeze classification and digest without copying the raw document into JSON. */
    public static function snapshot(array $identity): array
    {
        return ['type'=>$identity['type'],'country'=>$identity['country'],
            'verification_key'=>self::verificationKey($identity)];
    }

    /** Old claims may only replay their exact enrollment and original participant.
     * Foreign typed claims without a frozen classification require review, not re-keying.
     */
    public static function matchesStoredParty(array $identity, array $party, string $holder): bool
    {
        if (($party['PARTY_KEY'] ?? null) !== $holder
            || strtoupper(trim((string) ($party['NIF_CIF'] ?? ''))) !== $identity['number']) {
            return false;
        }
        $snapshot = json_decode((string) ($party['SNAPSHOT_JSON'] ?? ''), true);
        if (!is_array($snapshot)) {
            return false;
        }
        if (array_key_exists('document_identity', $snapshot)) {
            // MySQL JSON may return the same object with its keys reordered.
            // Compare exact keys and values, not insertion order.
            $storedDocument = $snapshot['document_identity'];
            if (!is_array($storedDocument)) {
                return false;
            }
            $expectedDocument = self::snapshot($identity);
            ksort($storedDocument, SORT_STRING);
            ksort($expectedDocument, SORT_STRING);
            return $storedDocument === $expectedDocument
                && $holder === self::newPartyKey($identity);
        }
        return ($identity['type'] === null || in_array($identity['type'], ['DNI','NIE'], true))
            && $holder === self::legacyKey($identity);
    }

    public static function resolvePartyKey(\PDO $db, array $identity, array $entitlement, string $codeHash, int $enrollmentId, bool $lock = false): string
    {
        $holder = (string) ($entitlement['HOLDER_PARTY_KEY'] ?? '');
        if ($holder === CommercialEntitlementRepository::unclaimedGiftHolderKey($codeHash)) {
            return self::newPartyKey($identity);
        }
        $idempotency = self::operationKey((string) $entitlement['UUID_ENTITLEMENT'], $enrollmentId);
        $stmt = $db->prepare("SELECT p.PARTY_KEY, p.NIF_CIF, p.SNAPSHOT_JSON
            FROM commercial_operation o JOIN commercial_operation_party p ON p.UUID_OPERATION=o.UUID_OPERATION
            WHERE o.IDEMPOTENCY_KEY=? AND o.SOURCE_TYPE='INSCRIPCIO' AND o.SOURCE_ID=?
                AND o.OPERATION_TYPE='ENROLLMENT' AND o.CLASSIFICATION_REASON='GIFT_REDEMPTION'
                AND p.PARTY_ROLE='PARTICIPANT' LIMIT 2" . ($lock ? ' FOR UPDATE' : ''));
        if (!$stmt || !$stmt->execute([$idempotency, (string) $enrollmentId])) {
            throw SifException::unavailable('Gift participant evidence unavailable');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($stmt->errorCode() !== '00000') {
            throw SifException::unavailable('Gift participant evidence read is uncertain');
        }
        if (count($rows) !== 1 || !is_array($rows[0]) || !self::matchesStoredParty($identity, $rows[0], $holder)) {
            throw SifException::conflict('Gift participant identity requires review');
        }
        return $holder;
    }
}
