<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Keep UC090 money reserved for the verified original payer.
 * Generic FIFO fund provenance must never consume a frozen family lot.
 * A separate, explicitly authorized per-payer settlement path is required.
 */
final class LateDiscountFamilyReservedLotFence
{
    public static function isReserved(\PDO $db, string $uuidMovement): bool
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 reserved fund check requires a transaction.');
        }
        // UC090 can capture and reserve funds only in isolated SIF DEV.
        // Preserve the unchanged normal/production UC028/029 path when
        // family-specific tables cannot legitimately exist in that runtime.
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)) {
            return false;
        }
        // Turning the feature OFF must not release historic frozen funds.
        // The table is additive, so old installs without it remain compatible.
        $meta = $db->prepare('SELECT TABLE_NAME FROM information_schema.TABLES '
            . "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='uc090_family_payer_lot_reservation' LIMIT 2");
        if (!$meta instanceof \PDOStatement || $meta->execute() !== true) {
            throw new \RuntimeException('UC090 reservation table metadata is unavailable.');
        }
        $tables = $meta->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($tables) || count($tables) > 1) {
            throw new \DomainException('UC090 reservation schema is ambiguous.');
        }
        if ($tables === []) {
            if (in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
                && getenv('SIF_UC090_FAMILY_OWNER_ALLOCATION_DEV_ENABLED')==='1') {
                throw new \LogicException('UC090 family custody enabled without its SQL table.');
            }
            return false;
        }
        if (($tables[0]['TABLE_NAME']??null)!=='uc090_family_payer_lot_reservation') {
            throw new \DomainException('UC090 family reservation schema identity mismatch.');
        }
        if (!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $uuidMovement)) {
            throw new \DomainException('UC090 reservation movement UUID invalid.');
        }
        // Feature ON with missing DDL, DB permissions or metadata outage must
        // fail closed. The financial writer must not silently ignore an
        // unverified reservation. Uniqueness is guaranteed by the PK.
        $stmt = $db->prepare(
            'SELECT UUID_MOVEMENT,REQUEST_ID FROM uc090_family_payer_lot_reservation '
            . 'WHERE UUID_MOVEMENT=? LIMIT 2 FOR UPDATE'
        );
        if (!$stmt instanceof \PDOStatement || $stmt->execute([$uuidMovement]) !== true) {
            throw new \RuntimeException('UC090 original payer reservation cannot be checked.');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 1) {
            throw new \DomainException('UC090 reserved source ambiguous.');
        }
        if ($rows === []) {
            return false;
        }
        if (($rows[0]['UUID_MOVEMENT'] ?? null) !== $uuidMovement
            || !is_string($rows[0]['REQUEST_ID'] ?? null)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $rows[0]['REQUEST_ID']) !== 1) {
            throw new \DomainException('UC090 original payer reservation integrity invalid.');
        }
        return true;
    }
}
