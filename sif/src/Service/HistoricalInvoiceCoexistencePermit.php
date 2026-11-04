<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** A bounded C43 capability, never an issuance/counter/cutover permission. */
final class HistoricalInvoiceCoexistencePermit
{
    public const FORMAT = 'PRISMA_UC011_BOUNDED_COEXISTENCE_PERMIT_V1';
    public const DECISION_ID = 'EXEC-MIGRACIO-PERMIS-HISTORIC-ACOTAT-I-CRONOLOGIA-RECTIFICATIVES-2026-11-04-43';
    public const POLICY_SHA256 = '34c5291ec4da74abe86a7d8954e9f2c4dcd4ccea33fdd5040c349cf08de51baa';

    private function __construct(private array $document, private string $sha256) {}

    /** The expected digest is external to the private file, not a self-signature. */
    public static function fromJson(string $bytes, string $expectedSha256): self
    {
        self::digest($expectedSha256);
        if (strlen($bytes) > 1024 * 1024
            || !hash_equals($expectedSha256, hash('sha256', $bytes))) {
            throw SifException::validation('Historical coexistence permit bytes do not match the reviewed digest');
        }
        try {
            $document = json_decode($bytes, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::validation('Invalid historical coexistence permit JSON');
        }
        if (!is_array($document)) {
            throw SifException::validation('Historical coexistence permit must be an object');
        }
        self::keys($document, ['format','decision_id','policy_sha256','source_sha256',
            'target','expires_at','fiscal_sequence_sha256','fiscal_chain_sha256',
            'checkpoints','invoices']);
        if ($document['format'] !== self::FORMAT
            || $document['decision_id'] !== self::DECISION_ID
            || $document['policy_sha256'] !== self::POLICY_SHA256) {
            throw SifException::validation('Historical coexistence policy is outside C43');
        }
        foreach (['source_sha256','fiscal_sequence_sha256','fiscal_chain_sha256'] as $key) {
            self::digest($document[$key]);
        }
        if (!is_array($document['target'])) {
            throw SifException::validation('Historical coexistence target is missing');
        }
        self::keys($document['target'], ['server_uuid','target_schema']);
        if (!is_string($document['target']['server_uuid'])
            || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $document['target']['server_uuid']) !== 1
            || !is_string($document['target']['target_schema'])
            || ($document['target']['target_schema'] !== 'sif_dev'
                && preg_match('/^(?:migration_lab_|sif_test_)[a-zA-Z0-9_]+$/D', $document['target']['target_schema']) !== 1)) {
            throw SifException::validation('Historical coexistence requires an exact nonproduction physical target');
        }
        self::assertUnexpired($document['expires_at']);
        if (!is_array($document['checkpoints']) || !array_is_list($document['checkpoints'])
            || count($document['checkpoints']) !== 2) {
            throw SifException::validation('Historical coexistence requires the reviewed A/R checkpoints');
        }
        $checkpoints = [];
        foreach ($document['checkpoints'] as $checkpoint) {
            if (!is_array($checkpoint)) {
                throw SifException::validation('Invalid historical coexistence checkpoint');
            }
            self::keys($checkpoint, ['series','year','last_num']);
            if (!in_array($checkpoint['series'], ['A','R'], true) || $checkpoint['year'] !== 2026
                || ($checkpoint['last_num'] !== null && (!is_int($checkpoint['last_num'])
                    || $checkpoint['last_num'] < 0 || $checkpoint['last_num'] > 2147483647))
                || isset($checkpoints[$checkpoint['series']])) {
                throw SifException::validation('Invalid or repeated historical coexistence checkpoint');
            }
            $checkpoints[$checkpoint['series']] = true;
        }
        if (!is_array($document['invoices']) || !array_is_list($document['invoices'])
            || count($document['invoices']) !== 65) {
            throw SifException::validation('Historical coexistence is restricted to the reviewed65 source invoices');
        }
        $ids = $numbers = $components = $keys = [];
        $ordinary = $rectifying = 0;
        foreach ($document['invoices'] as $invoice) {
            if (!is_array($invoice)) {
                throw SifException::validation('Invalid historical coexistence invoice binding');
            }
            self::keys($invoice, ['legacy_id','series','year','num_seq','num_visible',
                'idempotency_key','payload_sha256']);
            self::digest($invoice['payload_sha256']);
            if (!is_int($invoice['legacy_id']) || $invoice['legacy_id'] <= 0
                || $invoice['legacy_id'] > 2147483647
                || !in_array($invoice['series'], ['A','R'], true) || $invoice['year'] !== 2026
                || !is_int($invoice['num_seq']) || $invoice['num_seq'] <= 0
                || $invoice['num_seq'] > 2147483647
                || !is_string($invoice['num_visible']) || strlen($invoice['num_visible']) > 30
                || preg_match('/^([AR])2026\/0*([1-9][0-9]*)$/D', $invoice['num_visible'], $number) !== 1
                || $number[1] !== $invoice['series'] || (string) $invoice['num_seq'] !== $number[2]
                || !is_string($invoice['idempotency_key']) || trim($invoice['idempotency_key']) === ''
                || strlen($invoice['idempotency_key']) > 100
                || isset($ids[$invoice['legacy_id']]) || isset($numbers[$invoice['num_visible']])
                || isset($components[$invoice['series'] . ':' . $invoice['num_seq']])
                || isset($keys[$invoice['idempotency_key']])) {
                throw SifException::validation('Historical coexistence identity/number scope is invalid or repeated');
            }
            $ids[$invoice['legacy_id']] = true;
            $numbers[$invoice['num_visible']] = true;
            $components[$invoice['series'] . ':' . $invoice['num_seq']] = true;
            $keys[$invoice['idempotency_key']] = true;
            $invoice['series'] === 'A' ? $ordinary++ : $rectifying++;
        }
        if ($ordinary !== 64 || $rectifying !== 1) {
            throw SifException::validation('Historical coexistence cannot expand the reviewed64A/1R cohort');
        }
        return new self($document, $expectedSha256);
    }

    /** Never called instead of collision, coverage, material or R-lineage guards. */
    public function assertAllows(\PDO $db, array $payload, ?int $lastSequence): void
    {
        self::assertUnexpired($this->document['expires_at']);
        if (!$db->inTransaction()) {
            throw SifException::unavailable('Historical coexistence requires the canonical import transaction');
        }
        $binding = null;
        foreach ($this->document['invoices'] as $invoice) {
            if (($payload['legacy_id'] ?? null) === $invoice['legacy_id']) {
                $binding = $invoice;
                break;
            }
        }
        if ($binding === null || ($payload['invoice_status'] ?? null) !== 'HISTORICAL'
            || ($payload['aeat_status'] ?? null) !== 'NO_VERIFACTU'
            || ($payload['payment_status'] ?? null) !== 'UNKNOWN'
            || ($payload['source_channel'] ?? null) !== 'MIGRACIO'
            || ($payload['source_type'] ?? null) !== 'HISTORIC_WEB_FACTURES'
            || ($payload['issuer']['nif'] ?? null) !== 'G17881988'
            || ($payload['actor_type'] ?? 'PROCESS') !== 'PROCESS'
            || ($payload['type'] ?? null) !== ($binding['series'] === 'A' ? 'F1' : 'R1')
            || !hash_equals($binding['payload_sha256'], self::payloadDigest($payload))) {
            throw SifException::conflict('Historical coexistence invoice is outside the exact reviewed material');
        }
        foreach (['series','year','num_seq','num_visible','idempotency_key'] as $field) {
            if (($payload[$field] ?? null) !== $binding[$field]) {
                throw SifException::conflict('Historical coexistence source identity differs from the reviewed binding');
            }
        }
        $expectedCheckpoint = null;
        foreach ($this->document['checkpoints'] as $checkpoint) {
            if ($checkpoint['series'] === $binding['series']) {
                $expectedCheckpoint = $checkpoint;
            }
        }
        if ($expectedCheckpoint === null || $lastSequence !== $expectedCheckpoint['last_num']) {
            throw SifException::conflict('Historical coexistence fiscal checkpoint changed');
        }
        (new HistoricalInvoiceCoexistenceHold())->assertHeld($db, $this->holdBinding());
        // Lock complete existing snapshots, including timestamp cells, rather
        // than updating or manufacturing a checkpoint to admit the archive.
        $sequence = $this->rows($db, 'SELECT ID,TIPUS_SERIE,ANY_FACT,LAST_NUM,UPDATED_AT FROM fiscal_sequence ORDER BY ID FOR UPDATE',
            ['ID','TIPUS_SERIE','ANY_FACT','LAST_NUM','UPDATED_AT']);
        $chain = $this->rows($db, 'SELECT ID,LAST_FISCAL_ORDER,LAST_HASH,UPDATED_AT FROM fiscal_chain_state ORDER BY ID FOR UPDATE',
            ['ID','LAST_FISCAL_ORDER','LAST_HASH','UPDATED_AT']);
        if (!hash_equals($this->document['fiscal_sequence_sha256'], self::snapshotDigest($sequence))
            || !hash_equals($this->document['fiscal_chain_sha256'], self::snapshotDigest($chain))) {
            throw SifException::conflict('Historical coexistence sequence or chain snapshot changed');
        }
    }

    /** Read-only control binding; it cannot activate or release the hold. */
    public function holdBinding(): array
    {
        self::assertUnexpired($this->document['expires_at']);
        return [
            'server_uuid' => $this->document['target']['server_uuid'],
            'target_schema' => $this->document['target']['target_schema'],
            'permit_sha256' => $this->sha256,
            'decision_id' => self::DECISION_ID,
            'policy_sha256' => self::POLICY_SHA256,
            'source_sha256' => $this->document['source_sha256'],
        ];
    }

    /** A hold plan must not bind newer checkpoints than the reviewed permit. */
    public function assertTargetProfile(array $profile): void
    {
        self::assertUnexpired($this->document['expires_at']);
        self::keys($profile, ['format','server_uuid','target_schema','checkpoints',
            'fiscal_sequence_sha256','fiscal_chain_sha256']);
        if ($profile['format'] !== 'PRISMA_UC011_COEXISTENCE_TARGET_PROFILE_V1'
            || $profile['server_uuid'] !== $this->document['target']['server_uuid']
            || $profile['target_schema'] !== $this->document['target']['target_schema']
            || $profile['checkpoints'] !== $this->document['checkpoints']
            || $profile['fiscal_sequence_sha256'] !== $this->document['fiscal_sequence_sha256']
            || $profile['fiscal_chain_sha256'] !== $this->document['fiscal_chain_sha256']) {
            throw SifException::conflict('Historical coexistence target profile or checkpoint differs from the reviewed permit');
        }
    }

    /** Existing canonical payload hash rules; this is not an AEAT chain hash. */
    public static function payloadDigest(array $payload): string
    {
        return (new PayloadIdempotencyValidator())->calculateHash($payload);
    }

    /** Numeric PDO values and their decimal strings have the same DB identity. */
    public static function snapshotDigest(array $rows): string
    {
        if (!array_is_list($rows)) {
            throw SifException::validation('Historical checkpoint snapshot must be a row list');
        }
        foreach ($rows as &$row) {
            if (!is_array($row) || array_is_list($row)) {
                throw SifException::validation('Invalid historical checkpoint snapshot row');
            }
            foreach ($row as &$value) {
                if (!is_null($value) && !is_string($value) && !is_int($value)) {
                    throw SifException::validation('Invalid historical checkpoint snapshot scalar');
                }
                if (is_int($value)) $value = (string) $value;
            }
            unset($value);
        }
        unset($row);
        return (new PayloadIdempotencyValidator())->calculateHash($rows);
    }

    private function rows(\PDO $db, string $sql, array $fields): array
    {
        $statement = $db->query($sql);
        if (!$statement instanceof \PDOStatement) {
            throw SifException::unavailable('Historical coexistence checkpoint lookup failed');
        }
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        if ($statement->errorCode() !== '00000' || !is_array($rows) || !array_is_list($rows)) {
            throw SifException::unavailable('Historical coexistence checkpoint result is not qualified');
        }
        foreach ($rows as $row) {
            if (!is_array($row) || array_keys($row) !== $fields) {
                throw SifException::unavailable('Historical coexistence checkpoint columns are not qualified');
            }
        }
        return $rows;
    }

    private static function keys(array $value, array $expected): void
    {
        $actual = array_keys($value);
        sort($actual); sort($expected);
        if ($actual !== $expected) {
            throw SifException::validation('Historical coexistence object fields are incomplete or unsupported');
        }
    }

    private static function digest(mixed $value): void
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) {
            throw SifException::validation('Historical coexistence requires an exact SHA256 binding');
        }
    }

    private static function assertUnexpired(mixed $value): void
    {
        $date = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new \DateTimeZone('UTC')) : false;
        if ($date === false || $date->format('Y-m-d\TH:i:s\Z') !== $value
            || $date <= new \DateTimeImmutable('now', new \DateTimeZone('UTC'))) {
            throw SifException::conflict('Historical coexistence permit is expired or has an invalid UTC expiry');
        }
    }
}
