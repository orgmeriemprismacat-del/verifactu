<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

require_once __DIR__.'/SensitiveDiscountProjectionPayload.php';

require_once __DIR__ . '/SensitiveDiscountCommitAcknowledgement.php';

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * UC-020b read of an independently committed WEB projection receipt.
 *
 * Adapts a restricted WEB database query to the strict 10-field result of
 * SensitiveDiscountProjectionFinalizer::verifyDurableWebReceipt. The checksum
 * proves consistency, not authenticity: callers MUST authenticate the actor,
 * authorize the case, verify the SIF work and enforce a system-wide payment
 * fence before and throughout SIF finalization. No client-supplied receipt.
 */
final class SensitiveDiscountWebReceiptVerifier
{
    public function __construct(private string $expectedRequestId)
    {
        if (preg_match('/^[A-Za-z0-9._:-]{8,120}$/D', $expectedRequestId) !== 1) {
            throw SifException::validation('UC020b receipt request id is invalid.');
        }
    }

    /**
     * @return array{committed:true,discount_type:int,id_insc:int,net:string,proposal_sha256:string,
     *     receipt_sha256:string,recorded_at_utc:string,uuid_operation:string,uuid_validation:string,valid_desc:int}
     */
    public function verify(\PDO $webDb, array $case, array $operation, array $projection): array
    {
        if ($webDb->inTransaction()) {
            throw SifException::conflict('UC020b WEB receipt verification owns its read transaction.');
        }
        $validation = $case['UUID_VALIDATION'] ?? null;
        $operationId = $case['UUID_OPERATION'] ?? null;
        $sourceId = $operation['SOURCE_ID'] ?? null;
        if (!self::uuid($validation) || !self::uuid($operationId)
            || $operationId !== ($operation['UUID_OPERATION'] ?? null)
            || ($operation['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
            || (!is_string($sourceId) && !is_int($sourceId)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string)$sourceId)
            || (int)$sourceId > 2147483647
            || !in_array($case['STATUS'] ?? null, ['APPROVED','REJECTED'], true)
            || !in_array((string)($case['DISCOUNT_TYPE'] ?? ''), ['5','6','7','8'], true)
            || !self::sha($projection['proposal_sha256'] ?? null)
            || !self::sha(SensitiveDiscountProjectionPayload::authorizationDigest($projection))
            || trim((string)($operation['PRODUCT_CODE'] ?? '')) === ''
            || trim((string)($operation['PRODUCT_EDITION'] ?? '')) === '') {
            throw SifException::conflict('UC020b WEB receipt lacks a trusted SIF case and proposal.');
        }
        $idInsc = (int)$sourceId;
        // Check both table engines before relying on row locks and receipt.
        $engines = $this->rows($webDb,
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('inscripcions','uc020b_web_projection_receipt')", []);
        $observed = [];
        foreach ($engines as $engine) {
            if (!is_array($engine)) throw SifException::unavailable('UC020b WEB engine metadata unavailable.');
            $observed[(string)($engine['TABLE_NAME'] ?? '')] = strtoupper((string)($engine['ENGINE'] ?? ''));
        }
        if (count($observed) !== 2 || ($observed['inscripcions'] ?? '') !== 'INNODB'
            || ($observed['uc020b_web_projection_receipt'] ?? '') !== 'INNODB') {
            throw SifException::unavailable('UC020b WEB receipt tables are not transactional.');
        }

        if ($webDb->beginTransaction() !== true) {
            throw SifException::unavailable('UC020b cannot begin verified WEB read transaction.');
        }
        try {
            // Lock in the same order as SensitiveDiscountWebProjectionWriter:
            // enrollment first, receipt second. Neither query mutates data.
            $enrollments = $this->rows($webDb,
                'SELECT ID, TIPUS_DESC, VALID_DESC, A_PAGAR, CURS, MES FROM inscripcions '
                . 'WHERE ID=? LIMIT 2 FOR UPDATE', [$idInsc]);
            $receipts = $this->rows($webDb,
                'SELECT * FROM uc020b_web_projection_receipt WHERE ID_INSC=? LIMIT 2 FOR UPDATE',
                [$idInsc]);
            if (count($enrollments) !== 1 || count($receipts) !== 1) {
                throw SifException::conflict('UC020b durable WEB enrollment/receipt is missing or ambiguous.');
            }
            $enrollment = $enrollments[0];
            $raw = $receipts[0];
            if (!is_array($enrollment) || !is_array($raw)
                || (int)($enrollment['ID'] ?? 0) !== $idInsc
                || (string)($enrollment['CURS'] ?? '') !== (string)$operation['PRODUCT_CODE']
                || (string)($enrollment['MES'] ?? '') !== (string)$operation['PRODUCT_EDITION']
                || ($raw['UUID_VALIDATION'] ?? null) !== $validation
                || ($raw['UUID_OPERATION'] ?? null) !== $operationId
                || ($raw['REQUEST_ID'] ?? null) !== $this->expectedRequestId
                || ($raw['DECISION_CODE'] ?? null) !== $case['STATUS']
                || !hash_equals((string)$projection['proposal_sha256'], (string)($raw['PROPOSAL_SHA256'] ?? ''))
                || !hash_equals(SensitiveDiscountProjectionPayload::authorizationDigest($projection), (string)($raw['CONFIRMATION_SHA256'] ?? ''))) {
                throw SifException::conflict('UC020b persisted WEB receipt differs from the authorized projection.');
            }
            $receipt = SensitiveDiscountWebReceipt::fromPersisted($raw);
            try {
                $enrollmentNet = DecimalAmount::cents($enrollment['A_PAGAR'] ?? null);
                $newNet = DecimalAmount::cents($receipt['net']);
                $oldNet = DecimalAmount::cents($raw['OLD_NET'] ?? null);
                $frozen = DecimalAmount::cents($operation['NET_AMOUNT'] ?? null);
            } catch (\InvalidArgumentException $e) {
                throw SifException::conflict('UC020b WEB receipt contains non-exact amounts.');
            }
            if ($oldNet !== $frozen || $newNet !== $enrollmentNet || $newNet <= 0
                || (int)$enrollment['TIPUS_DESC'] !== $receipt['discount_type']
                || (int)$enrollment['VALID_DESC'] !== $receipt['valid_desc']
                || ($case['STATUS'] === 'APPROVED'
                    && ($receipt['valid_desc'] !== 1
                        || $receipt['discount_type'] !== (int)$case['DISCOUNT_TYPE']))
                || ($case['STATUS'] === 'REJECTED'
                    && ($receipt['valid_desc'] !== 2
                        || !in_array($receipt['discount_type'], [0,1], true)))
                || (isset($projection['web_receipt_sha256'])
                    && !hash_equals((string)$projection['web_receipt_sha256'], $receipt['receipt_sha256']))
                || (isset($projection['web_receipt_at_utc'])
                    && $projection['web_receipt_at_utc'] !== $receipt['recorded_at_utc'])) {
                throw SifException::conflict('UC020b WEB receipt and current enrollment are not reconciled.');
            }
            SensitiveDiscountCommitAcknowledgement::commit($webDb, 'UC020b WEB read transaction could not commit.');

            return $receipt;
        } catch (\Throwable $e) {
            SensitiveDiscountCommitAcknowledgement::rollbackBestEffort($webDb);
            throw $e;
        }
    }

    private function rows(\PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false) throw SifException::unavailable('UC020b WEB receipt query unavailable.');
        if ($stmt->execute($params) !== true) {
            throw SifException::unavailable('UC020b WEB receipt query execution unavailable.');
        }
        try { $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC); }
        catch (\PDOException $error) { throw SifException::unavailable('UC020b WEB durable receipt fetch failed.'); }
        if (!is_array($rows)) throw SifException::unavailable('UC020b WEB durable receipt fetch failed.');
        return $rows;
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $value) === 1;
    }

    private static function sha(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
    }
}
