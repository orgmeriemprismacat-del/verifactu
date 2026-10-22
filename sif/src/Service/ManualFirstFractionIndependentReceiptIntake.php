<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * Private (non-HTTP) intake of independent, externally SIGNED bank/accounting
 * evidence. A staff form cannot sign an Ed25519 envelope. PAY does NOT hold
 * the external signer's private key. This is not a bank API integration: the
 * trusted collector must separately verify and custody its source evidence.
 */
final class ManualFirstFractionIndependentReceiptIntake
{
    private const FIELDS = [
        'version', 'key_id', 'environment', 'status', 'provenance', 'uuid_operation',
        'inscription_id', 'idpag', 'reference', 'method', 'source_channel',
        'amount', 'movement_date', 'bank', 'evidence_id', 'evidence_sha256',
        'verified_by', 'verified_at',
    ];

    /**
     * @return array{values:array<string,mixed>,mac:string,external_signature:string,external_key_id:string}
     */
    public static function authenticate(array $input, string $signatureHex, array $config): array
    {
        $environment = $config['environment'] ?? null;
        $keyId = $config['key_id'] ?? null;
        $externalKeyId = $config['external_key_id'] ?? null;
        $public = $config['external_public_key_hex'] ?? null;
        $macKey = $config['internal_mac_key_hex'] ?? null;
        $verifiers = $config['approved_verifiers'] ?? null;

        if (!function_exists('sodium_crypto_sign_verify_detached')
            || !in_array($environment, ['development', 'test', 'preproduction'], true)
            || !is_string($keyId) || preg_match('/^[A-Za-z0-9_-]{1,40}$/D', $keyId) !== 1
            || !is_string($externalKeyId) || preg_match('/^[A-Za-z0-9_-]{1,40}$/D', $externalKeyId) !== 1
            || !is_string($public) || preg_match('/^[a-f0-9]{64}$/D', $public) !== 1
            || !is_string($macKey) || preg_match('/^[a-f0-9]{64}$/D', $macKey) !== 1
            || !is_array($verifiers) || $verifiers === []
            || !is_string($signatureHex) || preg_match('/^[a-f0-9]{128}$/D', $signatureHex) !== 1
            || array_keys($input) !== self::FIELDS) {
            throw SifException::unavailable('Independent attestation intake is not correctly authorized');
        }
        foreach (['version', 'key_id', 'environment', 'status', 'provenance',
                  'uuid_operation', 'reference', 'method', 'source_channel',
                  'amount', 'movement_date', 'evidence_id', 'evidence_sha256',
                  'verified_by', 'verified_at'] as $field) {
            if (!is_string($input[$field])) {
                throw SifException::conflict('External receipt field is not canonical');
            }
        }
        if ($input['version'] !== 'UC023-MANUAL-RECEIPT-v1'
            || $input['key_id'] !== $keyId
            || $input['environment'] !== $environment
            || $input['status'] !== 'CONFIRMED'
            || !in_array($input['provenance'], ['BANK_RECONCILIATION', 'ACCOUNTING_RECEIPT_VERIFIED'], true)
            || !self::uuid($input['uuid_operation'])
            || !self::uuid($input['evidence_id'])
            || !self::positiveId($input['inscription_id'])
            || !self::positiveId($input['idpag'])
            || !self::safeText($input['reference'], 120)
            || !in_array($input['method'], ['MANUAL', 'TRANSFERENCIA'], true)
            || $input['source_channel'] !== 'INTRANET'
            || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $input['amount']) !== 1
            || $input['amount'] === '0.00'
            || !self::date($input['movement_date'], false)
            || ($input['bank'] !== null && !self::safeText($input['bank'], 120))
            || ($input['method'] === 'TRANSFERENCIA' && !self::safeText($input['bank'], 120))
            || preg_match('/^[a-f0-9]{64}$/D', $input['evidence_sha256']) !== 1
            || !self::safeText($input['verified_by'], 120)
            || !in_array($input['verified_by'], $verifiers, true)
            || !self::date($input['verified_at'], true)) {
            throw SifException::conflict('External receipt has not met the independent evidence contract');
        }

        $message = ManualFirstFractionSignedEvidenceSource::canonicalMessage($input);
        $publicBytes = hex2bin($public);
        $signatureBytes = hex2bin($signatureHex);
        if ($publicBytes === false || $signatureBytes === false
            || !sodium_crypto_sign_verify_detached($signatureBytes, $message, $publicBytes)) {
            throw SifException::conflict('Independent external receipt signature is invalid');
        }

        return [
            'values' => $input,
            'mac' => hash_hmac('sha256', $message, hex2bin($macKey)),
            'external_signature' => $signatureHex,
            'external_key_id' => $externalKeyId,
        ];
    }

    /**
     * Only a locked-down importer process may call this method.
     * Callers do NOT supply a claim of "authenticated=true"; the CLI verifies
     * its separate configured actor before instantiating the service.
     */
    public function persist(PDO $db, array $authenticated): array
    {
        if ($db->inTransaction()) {
            throw SifException::conflict('UC023 attested receipt import must own the transaction');
        }
        $environment = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
        if (PHP_SAPI !== 'cli'
            || getenv('SIF_UC023_INDEPENDENT_RECEIPT_IMPORT_ENABLED') !== '1'
            || !in_array($environment, ['development', 'test', 'preproduction'], true)) {
            throw SifException::unavailable('UC023 independent receipt import remains disabled');
        }

        (new ManualFirstFractionRuntimeDatabaseGuard())->assertSafeTarget($db, $environment);
        $importActor = (string) (getenv('SIF_UC023_IMPORT_ACTOR') ?: '');
        if (!self::safeText($importActor, 120)) {
            throw SifException::unavailable('UC023 independent receipt import actor is not provisioned');
        }
        $row = $authenticated['values'] ?? null;
        if (!is_array($row) || !is_string($authenticated['mac'] ?? null)
            || !is_string($authenticated['external_signature'] ?? null)
            || !is_string($authenticated['external_key_id'] ?? null)) {
            throw SifException::conflict('External receipt must be authenticated before persistence');
        }
        // Verify again with the actual environment's authorization settings,
        // so a caller cannot supply an arbitrary "authenticated" array.
        $confirmed = self::authenticate($row, $authenticated['external_signature'], self::configuration());
        if (!hash_equals($confirmed['mac'], $authenticated['mac'])
            || $confirmed['external_key_id'] !== $authenticated['external_key_id']) {
            throw SifException::conflict('Attestation changed between signature check and persistence');
        }

        $commitAttempted = false;
        try {
            if (!$db->beginTransaction()) {
                throw SifException::unavailable('UC023 independent receipt import cannot open an atomic transaction');
            }
            $select = $db->prepare('SELECT EVIDENCE_ID, ATTESTATION_MAC, EXTERNAL_SIGNATURE, EXTERNAL_KEY_ID
                FROM manual_first_fraction_attested_receipt
                WHERE RECEIPT_REFERENCE = ? OR EVIDENCE_ID = ? FOR UPDATE');
            $select->execute([$row['reference'], $row['evidence_id']]);
            $existing = $select->fetchAll(PDO::FETCH_ASSOC);
            if (!is_array($existing)) {
                throw SifException::unavailable('UC023 independent receipt registry returned an unreadable result');
            }
            if ($existing !== []) {
                if (count($existing) !== 1 || $existing[0]['EVIDENCE_ID'] !== $row['evidence_id']
                    || !hash_equals((string) $existing[0]['ATTESTATION_MAC'], $confirmed['mac'])
                    || !hash_equals((string) $existing[0]['EXTERNAL_SIGNATURE'], $confirmed['external_signature'])
                    || $existing[0]['EXTERNAL_KEY_ID'] !== $confirmed['external_key_id']) {
                    throw SifException::conflict('Independent bank receipt reference is already claimed');
                }
                $commitAttempted = true;
                if (!$db->commit()) {
                    throw SifException::unavailable('UC023 receipt replay COMMIT ambiguous; reconcile original reference');
                }
                return ['ok' => true, 'idempotency_reused' => true, 'evidence_id' => $row['evidence_id']];
            }
            $insert = $db->prepare('INSERT INTO manual_first_fraction_attested_receipt
                (EVIDENCE_ID, VERSION, KEY_ID, ENVIRONMENT, STATUS, PROVENANCE,
                 UUID_OPERATION, ID_INSC, IDPAG, RECEIPT_REFERENCE, METHOD, SOURCE_CHANNEL,
                 AMOUNT, MOVEMENT_DATE, BANK_NAME, EVIDENCE_SHA256, VERIFIED_BY, VERIFIED_AT,
                 ATTESTATION_MAC, EXTERNAL_SIGNATURE, EXTERNAL_KEY_ID, IMPORTED_BY)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            if (!$insert->execute([
                $row['evidence_id'], $row['version'], $row['key_id'], $row['environment'],
                $row['status'], $row['provenance'], $row['uuid_operation'],
                $row['inscription_id'], $row['idpag'], $row['reference'], $row['method'],
                $row['source_channel'], $row['amount'], $row['movement_date'], $row['bank'],
                $row['evidence_sha256'], $row['verified_by'], $row['verified_at'],
                $confirmed['mac'], $confirmed['external_signature'], $confirmed['external_key_id'], $importActor,
            ])) {
                throw SifException::unavailable('UC023 independent receipt insert was not confirmed');
            }
            $commitAttempted = true;
            if (!$db->commit()) {
                throw SifException::unavailable('UC023 attestation COMMIT is ambiguous; reconcile without reimport');
            }
            return ['ok' => true, 'idempotency_reused' => false, 'evidence_id' => $row['evidence_id']];
        } catch (\Throwable $error) {
            // A failed/false COMMIT acknowledgement may conceal a committed
            // bank evidence row. Never describe it as an ordinary retry.
            if ($commitAttempted) {
                try {
                    if ($db->inTransaction()) { $db->rollBack(); }
                } catch (\Throwable) { /* connection must be discarded */ }
                throw SifException::unavailable('UC023 independent receipt COMMIT ambiguous; reconcile without reimport');
            }
            try {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
            } catch (\Throwable) {
                throw SifException::unavailable('UC023 attestation rollback uncertain; reconcile original reference');
            }
            // Duplicate keys and unexpected database outcomes require review.
            if ($error instanceof \PDOException) {
                throw SifException::unavailable('UC023 independent receipt registry write failed; reconcile original reference');
            }
            throw $error;
        }
    }

    public static function configuration(): array
    {
        return [
            'environment' => strtolower(trim((string) (getenv('SIF_ENV') ?: ''))),
            'key_id' => (string) (getenv('SIF_UC023_MANUAL_ATTESTATION_KEY_ID') ?: ''),
            'internal_mac_key_hex' => (string) (getenv('SIF_UC023_MANUAL_ATTESTATION_VERIFY_KEY_HEX') ?: ''),
            'external_key_id' => (string) (getenv('SIF_UC023_EXTERNAL_KEY_ID') ?: ''),
            'external_public_key_hex' => (string) (getenv('SIF_UC023_EXTERNAL_SIGNER_PUBLIC_KEY_HEX') ?: ''),
            'approved_verifiers' => array_values(array_filter(
                array_map('trim', explode(',', (string) (getenv('SIF_UC023_APPROVED_EXTERNAL_VERIFIERS') ?: ''))),
                static fn ($s) => $s !== ''
            )),
        ];
    }

    private static function safeText(mixed $v, int $limit): bool
    {
        return is_string($v) && $v !== '' && strlen($v) <= $limit
            && trim($v) === $v && preg_match('/[\x00-\x1f\x7f]/', $v) !== 1;
    }

    private static function positiveId(mixed $v): bool
    {
        return is_int($v) && $v > 0;
    }

    private static function uuid(mixed $v): bool
    {
        return is_string($v) && preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $v
        ) === 1;
    }

    private static function date(mixed $v, bool $timestamp): bool
    {
        if (!is_string($v)) {
            return false;
        }
        $format = $timestamp ? 'Y-m-d H:i:s' : (strlen($v) === 10 ? 'Y-m-d' : 'Y-m-d H:i:s');
        $d = \DateTimeImmutable::createFromFormat('!' . $format, $v, new \DateTimeZone('Europe/Madrid'));
        return $d instanceof \DateTimeImmutable && $d->format($format) === $v;
    }
}
