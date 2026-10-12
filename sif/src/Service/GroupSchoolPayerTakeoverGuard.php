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
        $stmt = $db->prepare($sql);
        $stmt->execute([$idpag]);
        $assumption = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($assumption)) {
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
        $stmt = $db->prepare(
            "SELECT UUID_PAYMENT FROM payment_transaction
             WHERE DS_ORDER = ? AND IDPAG = ?
               AND ESTAT = 'CONFIRMED' AND TIPUS_MOVIMENT = 'CHARGE'
             LIMIT 2 FOR UPDATE"
        );
        $stmt->execute([$dsOrder, $idpag]);
        $payments = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        if (!is_array($payments) || count($payments) !== 1) {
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
        $stmt = $db->prepare($sql);
        $stmt->execute([$idpag]);
        $status = $stmt->fetchColumn();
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
        $database = (string) $db->query('SELECT DATABASE()')->fetchColumn();
        if ($database !== 'sif_dev'
            && preg_match('/^sif_test(?:_[a-z0-9]+)*$/D', $database) !== 1) {
            if ((string) getenv('SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED') === '1') {
                throw SifException::conflict('School payer takeover cannot run outside isolated DEV/TEST');
            }
            return false;
        }
        $stmt = $db->prepare(
            "SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"
        );
        $stmt->execute(['group_school_payer_assumption']);
        if ((int) $stmt->fetchColumn() !== 1) {
            if ((string) getenv('SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED') === '1') {
                throw SifException::conflict('School payer takeover migration is missing');
            }
            return false;
        }
        return true;
    }
}
