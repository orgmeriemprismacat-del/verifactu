<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-090: no new payment link/intent while a commercial discount review is open.
 *
 * Must run INSIDE the checkout's SIF transaction after the operation has been
 * created/locked, before returning a link or emitting a Redsys order. Never
 * interprets a rejected discount as accepted: UC-116/UC-020b and the owner of
 * the frozen offer still verify that separate customer reconfirmation.
 */
final class LateDiscountPendingReviewFence
{
    public function assertReady(\PDO $db, string $uuidOperation): void
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 prepayment guard requires caller-owned SIF transaction.');
        }
        if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuidOperation) !== 1) {
            throw SifException::validation('UC090 prepayment commercial operation ID invalid.');
        }
        $operation = $this->rows($db,
            'SELECT UUID_OPERATION,STATUS FROM commercial_operation '
            . 'WHERE UUID_OPERATION=? LIMIT 2 FOR UPDATE', [$uuidOperation]);
        if (count($operation) !== 1 || ($operation[0]['UUID_OPERATION'] ?? null) !== $uuidOperation) {
            throw SifException::conflict('UC090 payment source operation missing or ambiguous.');
        }
        $reviews = $this->rows($db,
            'SELECT UUID_VALIDATION,UUID_OPERATION,DISCOUNT_TYPE,STATUS '
            . 'FROM discount_validation WHERE UUID_OPERATION=? ORDER BY UUID_VALIDATION '
            . 'LIMIT 101 FOR UPDATE', [$uuidOperation]);
        if (count($reviews) > 100) {
            throw SifException::conflict('UC090 too many discount decisions for one payment scope.');
        }
        $seen = [];
        foreach ($reviews as $review) {
            $id = $review['UUID_VALIDATION'] ?? null;
            if (!is_string($id) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $id) !== 1
                || isset($seen[$id])
                || ($review['UUID_OPERATION'] ?? null) !== $uuidOperation
                || !is_string($review['DISCOUNT_TYPE'] ?? null)
                || trim($review['DISCOUNT_TYPE']) === '') {
                throw SifException::conflict('UC090 discount decisions are inconsistent with checkout scope.');
            }
            $seen[$id] = true;
            // A bare "approved" or "rejected" state is not sufficient to
            // calculate/reconfirm prices. Existing specialized freeze gates
            // must still validate the independent snapshot and acceptance.
            if (!in_array($review['STATUS'] ?? null, ['APPROVED','REJECTED'], true)) {
                throw SifException::conflict('A discount review remains pending; do not create or reuse a payment link.');
            }
        }
    }


    /**
     * The documentary review may belong to a DIFFERENT commercial_operation
     * from the newly staged CURS/USOC receipt. Never check just that receipt's
     * operation and let an older UC116/UC020b PENDING case bypass the gate.
     */
    public function assertEnrollmentReady(\PDO $db, int $idInsc): void
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 enrollment review gate requires a SIF transaction.');
        }
        if ($idInsc <= 0 || $idInsc > 2147483647) {
            throw SifException::validation('UC090 enrollment review scope is invalid.');
        }
        $rows = $this->rows($db,
            "SELECT v.UUID_VALIDATION,v.UUID_OPERATION,v.DISCOUNT_TYPE,v.STATUS "
            . "FROM discount_validation v JOIN commercial_operation o "
            . "ON o.UUID_OPERATION=v.UUID_OPERATION "
            . "WHERE o.SOURCE_TYPE IN ('UC116_DOC','INSCRIPCIO') AND o.SOURCE_ID=? "
            . "ORDER BY v.UUID_VALIDATION LIMIT 101 FOR UPDATE",
            [(string)$idInsc]);
        if (count($rows) > 100) {
            throw SifException::conflict('UC090 too many enrollment discount reviews.');
        }
        $seen = [];
        foreach ($rows as $row) {
            $id = $row['UUID_VALIDATION'] ?? null;
            $operation = $row['UUID_OPERATION'] ?? null;
            if (!is_string($id) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $id) !== 1
                || isset($seen[$id])
                || !is_string($operation)
                || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $operation) !== 1
                || !is_string($row['DISCOUNT_TYPE'] ?? null)
                || trim($row['DISCOUNT_TYPE']) === '') {
                throw SifException::conflict('UC090 enrollment discount source is ambiguous.');
            }
            $seen[$id] = true;
            if (!in_array($row['STATUS'] ?? null, ['APPROVED','REJECTED'], true)) {
                throw SifException::conflict('An earlier enrollment discount review is pending.');
            }
        }
    }


    /**
     * PACK/GRUP must check ALL participants of the authoritative staged SIF
     * snapshot. Never let a second member with an unresolved discount hide
     * behind the first member's READY commercial operation.
     */
    public function assertSnapshotItemsReady(\PDO $db, array $items, int $idpag): void
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 shared prepayment guard needs a SIF transaction.');
        }
        if ($idpag <= 0 || $idpag > 2147483647
            || !array_is_list($items) || $items === [] || count($items) > 200) {
            throw SifException::conflict('UC090 shared checkout member scope is invalid.');
        }
        $ids = [];
        foreach ($items as $item) {
            $insc = is_array($item) ? ($item['inscription'] ?? null) : null;
            $id = is_array($insc) ? ($insc['ID'] ?? $insc['id'] ?? null) : null;
            $group = is_array($insc) ? ($insc['IDPAG'] ?? $insc['idpag'] ?? null) : null;
            if ((!is_string($id) && !is_int($id))
                || !preg_match('/^[1-9][0-9]{0,9}$/D', (string)$id)
                || (int)$id > 2147483647
                || (!is_string($group) && !is_int($group))
                || (string)$group !== (string)$idpag
                || isset($ids[(int)$id])) {
                throw SifException::conflict('UC090 PACK/GRUP member identity or IDPAG is ambiguous.');
            }
            $ids[(int)$id] = true;
        }
        ksort($ids, SORT_NUMERIC);
        foreach (array_keys($ids) as $id) {
            $this->assertEnrollmentReady($db, $id);
        }
    }

    private function rows(\PDO $db, string $sql, array $args): array
    {
        try {
            $stmt = $db->prepare($sql);
            if (!$stmt instanceof \PDOStatement || $stmt->execute($args) !== true) {
                throw SifException::unavailable('UC090 prepayment discount lookup unavailable.');
            }
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows) || count($rows) > 101) {
                throw SifException::unavailable('UC090 prepayment discount lookup unavailable.');
            }
            return $rows;
        } catch (\PDOException) {
            throw SifException::unavailable('UC090 prepayment discount lookup unavailable.');
        }
    }
}
