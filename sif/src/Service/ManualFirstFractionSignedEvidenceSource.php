<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Closure;
use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * Read a separately attested first manual receipt from an injected LOCKED source.
 * The source must reconcile independent bank/accounting data before signing;
 * this verifier authenticates its envelope, NOT the underlying bank transaction.
 * No issuer, payment, evidence insertion, HMAC signer or SQL writer lives here.
 */
final class ManualFirstFractionSignedEvidenceSource
{
    private const FIELDS = [
        'version', 'key_id', 'environment', 'status', 'provenance', 'uuid_operation',
        'inscription_id', 'idpag', 'reference', 'method', 'source_channel',
        'amount', 'movement_date', 'bank', 'evidence_id', 'evidence_sha256',
        'verified_by', 'verified_at',
    ];

    private string $binaryKey;

    public function __construct(
        private readonly Closure $readLockedSource,
        private readonly string $keyId,
        string $verificationKeyHex,
        private readonly string $expectedOperation,
        private readonly string $expectedEnvironment
    ) {
        if (preg_match('/^[A-Za-z0-9_-]{1,40}$/D', $keyId) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', $verificationKeyHex) !== 1
            || !self::uuid($expectedOperation)
            || !in_array($expectedEnvironment, ['development', 'test', 'preproduction'], true)) {
            throw new \InvalidArgumentException('UC023 attestation verifier configuration is invalid');
        }
        $key = hex2bin($verificationKeyHex);
        if ($key === false) {
            throw new \InvalidArgumentException('UC023 attestation verifier key is invalid');
        }
        $this->binaryKey = $key;
    }

    /**
     * A private source must be provisioned and explicitly approved separately.
     * No environment variable is modified or defaulted here.
     */
    public static function fromEnvironment(Closure $lockedReader, string $frozenOperation): self
    {
        $env = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
        if (!in_array($env, ['development', 'test', 'preproduction'], true)
            || getenv('SIF_UC023_MANUAL_ATTESTATION_READER_ENABLED') !== '1') {
            throw SifException::unavailable('Independent manual receipt source is not authorized');
        }
        return new self(
            $lockedReader,
            (string) (getenv('SIF_UC023_MANUAL_ATTESTATION_KEY_ID') ?: ''),
            (string) (getenv('SIF_UC023_MANUAL_ATTESTATION_VERIFY_KEY_HEX') ?: ''),
            $frozenOperation,
            $env
        );
    }

    /** Compatible with ManualFirstFractionTrustedReceiptGate::loadLockedEvidence. */
    public function asLoader(): Closure
    {
        return Closure::fromCallable([$this, 'loadLocked']);
    }

    public function loadLocked(PDO $db, int $inscriptionId, string $reference): array
    {
        if (!$db->inTransaction() || $inscriptionId < 1 || !self::safeText($reference, 120)) {
            throw SifException::conflict('Manual receipt attestation requires a locked, exact source');
        }
        try {
            $row = ($this->readLockedSource)($db, $inscriptionId, $reference);
        } catch (SifException $error) {
            // An absent, ambiguous or differently owned source is a REVIEW
            // conflict, not a transient unavailable bank integration.
            throw $error;
        } catch (\Throwable) {
            // No SQL, bank details or private-source diagnostics escape via HTTP.
            throw SifException::unavailable('Independent manual receipt attestation source unavailable');
        }
        if (!is_array($row) || !self::valid($row, $this->keyId)
            || self::id($row['inscription_id']) !== $inscriptionId
            || $row['reference'] !== $reference
            || $row['uuid_operation'] !== $this->expectedOperation
            || $row['environment'] !== $this->expectedEnvironment) {
            throw SifException::conflict('Manual receipt lacks approved independent attestation');
        }
        // PDO may hydrate SQL integer columns as digit strings. The signer
        // canonicalizes these two IDs as integers; normalize ONLY after the
        // exact positive-integer checks in valid(), before verifying its MAC.
        $row['inscription_id'] = self::id($row['inscription_id']);
        $row['idpag'] = self::id($row['idpag']);
        $signature = $row['mac'] ?? null;
        $expected = hash_hmac('sha256', self::canonicalMessage($row), $this->binaryKey);
        if (!is_string($signature) || preg_match('/^[a-f0-9]{64}$/D', $signature) !== 1
            || !hash_equals($expected, $signature)) {
            throw SifException::conflict('Manual receipt attestation integrity cannot be verified');
        }
        return [
            'status' => $row['status'], 'provenance' => $row['provenance'],
            'uuid_operation' => $row['uuid_operation'],
            'inscription_id' => self::id($row['inscription_id']),
            'idpag' => self::id($row['idpag']),
            'reference' => $row['reference'], 'method' => $row['method'],
            'movement_date' => $row['movement_date'], 'amount' => $row['amount'],
            'bank' => $row['bank'], 'evidence_id' => $row['evidence_id'],
            'evidence_sha256' => $row['evidence_sha256'],
        ];
    }

    /** Public canonical format for an INDEPENDENT, approved signer only. */
    public static function canonicalMessage(array $row): string
    {
        $data = [];
        foreach (self::FIELDS as $field) {
            if (!array_key_exists($field, $row)) {
                throw SifException::conflict('Manual receipt attestation field missing');
            }
            $data[$field] = $row[$field];
        }
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private static function valid(array $row, string $keyId): bool
    {
        if (($row['version'] ?? null) !== 'UC023-MANUAL-RECEIPT-v1'
            || ($row['key_id'] ?? null) !== $keyId
            || !in_array($row['environment'] ?? null, ['development', 'test', 'preproduction'], true)
            || ($row['status'] ?? null) !== 'CONFIRMED'
            || !in_array($row['provenance'] ?? null, ['BANK_RECONCILIATION', 'ACCOUNTING_RECEIPT_VERIFIED'], true)
            || !self::uuid($row['uuid_operation'] ?? null)
            || self::id($row['inscription_id'] ?? null) === null
            || self::id($row['idpag'] ?? null) === null
            || !self::safeText($row['reference'] ?? null, 120)
            || !in_array($row['method'] ?? null, ['MANUAL', 'TRANSFERENCIA'], true)
            || ($row['source_channel'] ?? null) !== 'INTRANET'
            || !is_string($row['amount'] ?? null)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $row['amount']) !== 1
            || $row['amount'] === '0.00'
            || !self::date($row['movement_date'] ?? null)
            || !self::uuid($row['evidence_id'] ?? null)
            || !is_string($row['evidence_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $row['evidence_sha256']) !== 1
            || !self::safeText($row['verified_by'] ?? null, 120)
            || !self::date($row['verified_at'] ?? null, true)) {
            return false;
        }
        $bank = $row['bank'] ?? null;
        return ($bank === null || self::safeText($bank, 120))
            && ($row['method'] !== 'TRANSFERENCIA' || self::safeText($bank, 120));
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value
        ) === 1;
    }

    private static function id(mixed $value): ?int
    {
        if ((!is_int($value) && !is_string($value))
            || preg_match('/^[1-9][0-9]*$/D', (string) $value) !== 1
            || (string) (int) $value !== (string) $value) {
            return null;
        }
        return (int) $value;
    }

    private static function safeText(mixed $value, int $max): bool
    {
        return is_string($value) && strlen($value) > 0 && strlen($value) <= $max
            && trim($value) === $value && preg_match('/[\x00-\x1F\x7F]/', $value) !== 1;
    }

    private static function date(mixed $value, bool $timestampOnly = false): bool
    {
        if (!is_string($value)) {
            return false;
        }
        $format = !$timestampOnly && strlen($value) === 10 ? 'Y-m-d' : 'Y-m-d H:i:s';
        $date = \DateTimeImmutable::createFromFormat('!' . $format, $value, new \DateTimeZone('Europe/Madrid'));
        return $date instanceof \DateTimeImmutable && $date->format($format) === $value;
    }
}
