<?php

declare(strict_types=1);

/**
 * UC-002: reconcile policy-held legacy note notification intents in WEB.
 *
 * Called only inside Uc002LegacyPaymentNoteRepository's transaction AFTER
 * it locked the enrollment row and computed the exact post-edit notes hash.
 * It never authorizes SMTP, fiscal writes, or a second payment.
 *
 * Every later edit cancels stale held content; a second SAVE_SEND for the
 * same exact note version receives its own durable CANCELLED intent instead
 * of generating two potentially deliverable holds. Historical duplicates
 * fail closed for manual review rather than selecting one arbitrarily.
 */
final class Uc002LegacyNoteHeldIntentPolicy
{
    public function afterNoteWrite(
        PDO $web,
        int $idInsc,
        string $notesSha256,
        bool $requestNotification
    ): ?string {
        if (!$web->inTransaction()) {
            throw new LogicException('UC002 held intent reconciliation requires a WEB transaction');
        }
        if ($idInsc < 1 || $idInsc > 2147483647
            || preg_match('/^[0-9a-f]{64}$/D', $notesSha256) !== 1) {
            throw new InvalidArgumentException('Invalid locked note identity', 422);
        }

        // The parent writer holds inscripcions.ID FOR UPDATE; note and intent
        // changes are serialized on exactly the same enrollment row.
        $cancel = $web->prepare(
            "UPDATE uc002_payment_note_outbox SET STATUS = 'CANCELLED'
             WHERE ID_INSC = ? AND STATUS = 'HOLD_POLICY' AND NOTES_SHA256 <> ?"
        );
        if (!$cancel instanceof PDOStatement || !$cancel->execute([$idInsc, $notesSha256])) {
            throw new RuntimeException('Could not reconcile stale UC002 holds', 503);
        }
        if (!$requestNotification) {
            return null;
        }

        $query = $web->prepare(
            "SELECT COMMAND_UUID FROM uc002_payment_note_outbox
             WHERE ID_INSC = ? AND STATUS = 'HOLD_POLICY' AND NOTES_SHA256 = ?
             ORDER BY COMMAND_UUID LIMIT 2 FOR UPDATE"
        );
        if (!$query instanceof PDOStatement || !$query->execute([$idInsc, $notesSha256])) {
            throw new RuntimeException('Cannot check duplicate UC002 holds', 503);
        }
        $pending = $query->fetchAll(PDO::FETCH_COLUMN);
        if (!is_array($pending) || count($pending) > 1) {
            throw new RuntimeException('Ambiguous held note notifications need review', 409);
        }
        if ($pending !== [] && (!is_string($pending[0])
            || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/Di', $pending[0]) !== 1)) {
            throw new RuntimeException('Corrupt held note identity', 409);
        }
        return $pending === [] ? 'HOLD_POLICY' : 'CANCELLED';
    }
}
