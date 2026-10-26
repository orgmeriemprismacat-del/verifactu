<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Durable SIF guard for an already committed PERSON -> SCHOOL GRUP takeover.
 * After the migration exists, turning the execution flag OFF must NOT
 * accidentally reactivate original individual or GRUP payment permissions.
 */
final class GroupSchoolPayerTakeoverGuard
{
    public function assertOriginalGroupCheckoutAllowed(\PDO $db, int $idpag): void
    {
        if ($idpag <= 0) {
            throw SifException::validation('Invalid original group checkout IDPAG');
        }
        if (!$this->hasLedger($db)) {
            return;
        }
        if ($this->committed($db, $idpag)) {
            throw SifException::conflict(
                'Original group payer links are revoked after the school assumes its unpaid debt'
            );
        }
    }

    /**
     * A committed SCHOOL assumption also invalidates each person's old
     * CURS/USOC link, independently of the optional source-revocation flag.
     * The original ID_INSC must be present in the immutable group scope;
     * otherwise an inconsistent IDPAG cannot authorize another checkout.
     */
    public function assertOriginalIndividualCheckoutAllowed(
        \PDO $db, int $idInsc, int $idpag
    ): void {
        if ($idInsc < 1 || $idpag < 1) {
            throw SifException::validation('Invalid original school-group enrollment payment scope');
        }
        if (!$this->hasLedger($db)) {
            return;
        }
        $sql = 'SELECT STATUS, PARTICIPANTS_JSON FROM group_school_payer_assumption WHERE IDPAG = ?';
        if ($db->inTransaction()) {
            $sql .= ' FOR UPDATE';
        }
        $assumption = $this->fetchOneRequired($this->executeRequired($db, $sql, [$idpag]));
        if ($assumption === null) {
            return;
        }
        if (($assumption['STATUS'] ?? null) !== 'COMMITTED') {
            throw SifException::conflict('Unknown school-group payer-assumption state');
        }
        $json = $assumption['PARTICIPANTS_JSON'] ?? null;
        if (!is_string($json)) {
            throw SifException::conflict('School takeover has no immutable enrollment scope');
        }
        try {
            $participants = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw SifException::conflict('School takeover enrollment scope cannot be verified');
        }
        if (!is_array($participants) || $participants === [] || count($participants) > 2000
            || array_keys($participants) !== range(0, count($participants) - 1)) {
            throw SifException::conflict('School takeover enrollment scope is invalid');
        }
        $seen = [];
        foreach ($participants as $participant) {
            $id = is_array($participant) ? ($participant['id_insc'] ?? null) : null;
            if (!is_int($id) || $id < 1 || isset($seen[$id])) {
                throw SifException::conflict('School takeover enrollment scope has invalid identity');
            }
            $seen[$id] = true;
        }
        if (!isset($seen[$idInsc])) {
            throw SifException::conflict(
                'Enrollment/IDPAG does not belong to the committed school-group debt'
            );
        }
        throw SifException::conflict(
            'Original individual payment link is invalid after the school assumed outstanding debt'
        );
    }

    /**
     * Callback after takeover: only a PREVIOUSLY CONFIRMED CHARGE may replay.
     * A new or late Redsys receipt must enter REVIEW, not create a new F1 or
     * CHARGE over the obligation assumed by the school.
     */
    public function assertOriginalGroupReceiptReplayOnly(
        \PDO $db, int $idpag, string $dsOrder
    ): void {
        if ($idpag <= 0 || $dsOrder === '' || strlen($dsOrder) > 40) {
            throw SifException::validation('Invalid original group bank receipt identity');
        }
        if (!$this->hasLedger($db) || !$this->committed($db, $idpag)) {
            return;
        }
        $stmt = $this->executeRequired(
            $db,
            "SELECT UUID_PAYMENT FROM payment_transaction
             WHERE DS_ORDER = ? AND IDPAG = ?
               AND ESTAT = 'CONFIRMED' AND TIPUS_MOVIMENT = 'CHARGE'
             LIMIT 2 FOR UPDATE",
            [$dsOrder, $idpag]
        );
        try {
            $payments = $stmt->fetchAll(\PDO::FETCH_COLUMN);
            if (!is_array($payments)) {
                throw SifException::unavailable('School payer replay receipt lookup unavailable');
            }
        } catch (\PDOException $exception) {
            throw SifException::unavailable('School payer replay receipt lookup unavailable');
        }
        if (count($payments) !== 1) {
            throw SifException::conflict(
                'Late group callback after payer takeover requires manual Redsys review'
            );
        }
    }

    private function committed(\PDO $db, int $idpag): bool
    {
        $sql = "SELECT STATUS FROM group_school_payer_assumption WHERE IDPAG = ?";
        // A current, locking read serializes a new callback against a payer
        // takeover that is committing concurrently (no stale MVCC snapshot).
        if ($db->inTransaction()) {
            $sql .= " FOR UPDATE";
        }
        $stmt = $this->executeRequired($db, $sql, [$idpag]);
        $status = $this->fetchColumnRequired($stmt);
        if ($status === false) {
            return false;
        }
        if ($status !== 'COMMITTED') {
            throw SifException::conflict('Unknown group school payer takeover state');
        }
        return true;
    }

    private function hasLedger(\PDO $db): bool
    {
        // Transition stage is DEV/TEST-only. The absent optional migration
        // cannot break current production. On DEV/TEST, a committed transfer
        // remains enforceable EVEN WHEN the feature flag is later switched OFF.
        try {
            $databaseQuery = $db->query('SELECT DATABASE()');
            if ($databaseQuery === false) {
                throw SifException::unavailable('School payer database identity unavailable');
            }
            $database = $databaseQuery->fetchColumn();
            if (!is_string($database) || $database === '') {
                throw SifException::unavailable('School payer database identity unavailable');
            }
        } catch (\PDOException $exception) {
            throw SifException::unavailable('School payer database identity unavailable');
        }
        if (preg_match('/^sif_(?:dev|test)(?:_[a-z0-9_]+)?$/D', $database) !== 1) {
            if ((string) getenv('SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED') === '1') {
                throw SifException::conflict('School payer takeover cannot run outside isolated DEV/TEST');
            }
            return false;
        }
        $stmt = $this->executeRequired(
            $db,
            "SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?",
            ['group_school_payer_assumption']
        );
        // COUNT(*) always returns exactly one numeric row. A failed read is
        // NOT proof that the optional table is absent or the takeover revoked.
        $count = $this->fetchColumnRequired($stmt);
        if (!in_array($count, [0, '0', 1, '1'], true)) {
            throw SifException::unavailable('School payer ledger discovery unavailable');
        }
        if ((int) $count !== 1) {
            if ((string) getenv('SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED') === '1') {
                throw SifException::conflict('School payer takeover migration is missing');
            }
            return false;
        }
        return true;
    }
    /** A broken query is never evidence of an absent school debt takeover. */
    private function executeRequired(\PDO $db, string $sql, array $params): \PDOStatement
    {
        try {
            $stmt = $db->prepare($sql);
            if ($stmt === false || $stmt->execute($params) !== true) {
                throw SifException::unavailable('School payer source query unavailable');
            }
            return $stmt;
        } catch (\PDOException $exception) {
            throw SifException::unavailable('School payer source query unavailable');
        }
    }

    private function fetchColumnRequired(\PDOStatement $stmt): mixed
    {
        try {
            $value = $stmt->fetchColumn();
            if ($value === false
                && !in_array($stmt->errorCode(), ['00000', '02000'], true)) {
                throw SifException::unavailable('School payer source read unavailable');
            }
            return $value;
        } catch (\PDOException $exception) {
            throw SifException::unavailable('School payer source read unavailable');
        }
    }

    private function fetchOneRequired(\PDOStatement $stmt): ?array
    {
        try {
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if ($row === false) {
                if (!in_array($stmt->errorCode(), ['00000', '02000'], true)) {
                    throw SifException::unavailable('School payer source read unavailable');
                }
                return null;
            }
            if (!is_array($row)) {
                throw SifException::unavailable('School payer source read unavailable');
            }
            return $row;
        } catch (\PDOException $exception) {
            throw SifException::unavailable('School payer source read unavailable');
        }
    }

}
