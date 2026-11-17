<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

require_once __DIR__ . '/SensitiveDiscountEconomicEffectGuard.php';

require_once __DIR__ . '/SensitiveDiscountCommitAcknowledgement.php';

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * Read-only UC-020b intake guard for an EXISTING pending WEB enrollment.
 *
 * This cannot authorize a payment or establish atomicity across WEB/SIF.
 * At case creation it prevents a phantom, stale or differently priced WEB
 * enrollment being associated with a new documentary decision. Later phases
 * MUST repeat checks under the independent payment fence and durable CAS.
 */
final class SensitiveDiscountPendingEnrollmentGuard
{
    private bool $held = false;

    public function __construct(private \PDO $webDb) {}

    /**
     * Hold an InnoDB shared row lock until the caller's SIF transaction has
     * either committed or rolled back. FOR SHARE requires no WEB write grant.
     * This only protects the intake interval, not subsequent payments: the
     * payment gate must independently fence all writers in UC-996.
     */
    public function assertPendingHoldingLock(array $operation, string $discountType): void
    {
        if ($this->held || $this->webDb->inTransaction()) {
            throw SifException::conflict('UC020b WEB intake lock is already held.');
        }
        if ($this->webDb->beginTransaction() !== true) {
            throw SifException::unavailable('UC020b WEB intake could not begin a locking read.');
        }
        $this->held = true;
        try {
            $this->checkPending($operation, $discountType, true);
        } catch (\Throwable $error) {
            $this->releaseHeld(false);
            throw $error;
        }
    }

    /** Release the locking read only AFTER SIF has resolved the case write. */
    public function releaseHeld(bool $sifCommitted): void
    {
        if (!$this->held) {
            return;
        }
        $this->held = false;
        if (!$this->webDb->inTransaction()) {
            throw SifException::conflict('UC020b WEB intake lost its shared row lock.');
        }
        if (!$sifCommitted) {
            if (!SensitiveDiscountCommitAcknowledgement::rollbackBestEffort($this->webDb)) {
                throw SifException::conflict('UC020b WEB read rollback could not be confirmed.');
            }
            return;
        }
        try {
            SensitiveDiscountCommitAcknowledgement::commit($this->webDb, 'UC020b WEB read commit cannot be confirmed; reconcile the case.');
        } catch (\Throwable $error) {
            SensitiveDiscountCommitAcknowledgement::rollbackBestEffort($this->webDb);
            throw $error;
        }
    }

    public function holdingLock(): bool
    {
        return $this->held && $this->webDb->inTransaction();
    }

    public function assertPending(array $operation, string $discountType): void
    {
        if ($this->webDb->inTransaction()) {
            throw SifException::conflict('UC020b pending enrollment reader cannot borrow a transaction.');
        }
        $this->checkPending($operation, $discountType, false);
    }

    private function checkPending(array $operation, string $discountType, bool $holding): void
    {
        if ($holding && !$this->holdingLock()) {
            throw SifException::conflict('UC020b pending WEB locking read has no transaction.');
        }
        $sourceId = $operation['SOURCE_ID'] ?? null;
        if ((!is_string($sourceId) && !is_int($sourceId))
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string)$sourceId) !== 1
            || (int)$sourceId > 2147483647
            || !in_array($discountType, ['5','6','7','8'], true)
            || ($operation['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
            || ($operation['CURRENCY'] ?? null) !== 'EUR'
            || !is_string($operation['PRODUCT_CODE'] ?? null)
            || trim($operation['PRODUCT_CODE']) === ''
            || !is_string($operation['PRODUCT_EDITION'] ?? null)
            || trim($operation['PRODUCT_EDITION']) === ''
            || !self::empty($operation['UUID_INTENT'] ?? null)
            || !self::empty($operation['UUID_PAYMENT'] ?? null)
            || !self::empty($operation['UUID_FACTURA'] ?? null)) {
            throw SifException::conflict('UC020b SIF pending operation is not eligible for documentary intake.');
        }

        // SIF_ENV=development is already checked by the internal route;
        // never use an accidental connection to gestio or a fiscal schema.
        $schema = $this->one(
            $this->webDb, 'SELECT DATABASE() AS schema_name', []
        );
        if (($schema['schema_name'] ?? null) !== (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')) {
            throw SifException::unavailable('UC020b intake WEB-DEV database binding not verified.');
        }
        $engines = $this->rows(
            $this->webDb,
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'",
            []
        );
        if (count($engines) !== 1 || !is_array($engines[0])
            || ($engines[0]['TABLE_NAME'] ?? null) !== 'inscripcions'
            || strtoupper((string)($engines[0]['ENGINE'] ?? '')) !== 'INNODB') {
            throw SifException::unavailable('UC020b pending WEB enrollment must use InnoDB.');
        }
        $rows = $this->rows(
            $this->webDb,
            'SELECT ID, TIPUS_DESC, VALID_DESC, A_PAGAR, CURS, MES, IDPAG, PAGAMENT
             FROM inscripcions WHERE ID=? LIMIT 2' . ($holding ? ' FOR SHARE' : ''),
            [(int)$sourceId]
        );
        if (count($rows) !== 1 || !is_array($rows[0])) {
            throw SifException::conflict('UC020b pending WEB enrollment missing or ambiguous.');
        }
        $web = $rows[0];
        SensitiveDiscountEconomicEffectGuard::assertUnpaidWebRow($web);
        if ((string)($web['ID'] ?? '') !== (string)$sourceId
            || (string)($web['TIPUS_DESC'] ?? '') !== $discountType
            || (string)($web['VALID_DESC'] ?? '') !== '0'
            || (string)($web['CURS'] ?? '') !== $operation['PRODUCT_CODE']
            || (string)($web['MES'] ?? '') !== $operation['PRODUCT_EDITION']) {
            throw SifException::conflict('UC020b WEB enrollment type or course changed.');
        }
        try {
            $gross = DecimalAmount::cents($operation['GROSS_AMOUNT'] ?? null);
            $discount = DecimalAmount::cents($operation['DISCOUNT_AMOUNT'] ?? null);
            $net = DecimalAmount::cents($operation['NET_AMOUNT'] ?? null);
            $webNet = DecimalAmount::cents($web['A_PAGAR'] ?? null);
        } catch (\InvalidArgumentException $error) {
            throw SifException::conflict('UC020b enrollment has invalid exact amounts.');
        }
        if ($gross <= 0 || $net <= 0 || $discount < 0
            || $net + $discount !== $gross || $net !== $webNet) {
            throw SifException::conflict('UC020b SIF snapshot differs from pending WEB price.');
        }
    }

    private static function empty(mixed $value): bool
    {
        return $value === null || $value === '';
    }

    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || $stmt->execute($params) !== true) {
            throw SifException::unavailable('UC020b pending WEB read unavailable.');
        }
        try { $row = $stmt->fetch(\PDO::FETCH_ASSOC); }
        catch (\PDOException $error) { throw SifException::unavailable('UC020b pending WEB row fetch failed.'); }
        if ($row !== false && !is_array($row)) throw SifException::unavailable('UC020b pending WEB row fetch failed.');
        return $row === false ? null : $row;
    }

    private function rows(\PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || $stmt->execute($params) !== true) {
            throw SifException::unavailable('UC020b pending WEB read unavailable.');
        }
        try { $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC); }
        catch (\PDOException $error) { throw SifException::unavailable('UC020b pending WEB rows fetch failed.'); }
        if (!is_array($rows)) throw SifException::unavailable('UC020b pending WEB rows fetch failed.');
        return $rows;
    }
}
