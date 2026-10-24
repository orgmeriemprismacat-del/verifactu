<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-049: read-only evidence about an invoice-bound UC-069 fiscal confirmation.
 *
 * This proves only that an internal actor confirmed the persisted fiscal
 * snapshot. It DOES NOT prove ownership/control of an email mailbox or the
 * right to transmit an invoice PDF to that mailbox.
 *
 * No SMTP, outbox, mutation, "send allowed" or automatic recipient selection.
 */
final class Uc049FiscalContactEvidenceReader
{
    public function inspect(
        \PDO $db,
        string $invoiceUuid,
        string $billingEmail,
        string $frozenEmail
    ): array {
        $uuid = strtolower(trim($invoiceUuid));
        $email = strtolower(trim($billingEmail));
        $frozen = strtolower(trim($frozenEmail));
        if (preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuid) !== 1
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || !hash_equals($email, $frozen)
        ) {
            throw SifException::conflict('UC049 fiscal contact evidence identity is inconsistent');
        }

        // No locking read: the preview is not a fiscal writer. UC-069 alone
        // owns persistence and its atomic snapshot + audit postcondition.
        $stmt = $db->prepare(
            'SELECT SNAPSHOT_HASH, BILLING_SNAPSHOT_JSON, VERSION_NO, CHANGE_REASON
             FROM billing_profile_history
             WHERE SUBJECT_TYPE = ? AND SUBJECT_ID = ?
             ORDER BY VERSION_NO DESC LIMIT 2'
        );
        $stmt->execute(['FACTURA', $uuid]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            throw SifException::unavailable('UC049 fiscal confirmation evidence unavailable');
        }
        if ($rows === []) {
            return [
                'state' => 'NO_OPERATOR_CONFIRMATION_RECORD',
                'mailbox_authorization' => 'NOT_PROVEN',
                'send_allowed' => false,
            ];
        }
        if (count($rows) !== 1) {
            throw SifException::conflict('UC049 fiscal confirmation version is ambiguous');
        }
        $row = $rows[0];
        $hash = $row['SNAPSHOT_HASH'] ?? null;
        $rawJson = $row['BILLING_SNAPSHOT_JSON'] ?? null;
        $version = $row['VERSION_NO'] ?? null;
        if (!is_string($hash)
            || preg_match('/^[0-9a-f]{64}$/D', strtolower($hash)) !== 1
            || !is_string($rawJson)
            || (!is_int($version) && !is_string($version))
            || (string) $version !== '1'
            || ($row['CHANGE_REASON'] ?? null) !== 'UC069_CONFIRMED_BEFORE_ISSUE'
        ) {
            throw SifException::conflict('UC049 fiscal confirmation metadata is invalid');
        }
        try {
            $snapshot = json_decode($rawJson, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('UC049 fiscal confirmation snapshot is not valid JSON');
        }
        $snapshotEmail = is_array($snapshot)
            ? ($snapshot['billing']['email'] ?? null)
            : null;
        if (!is_array($snapshot)
            || !is_string($snapshotEmail)
            || !filter_var(trim($snapshotEmail), FILTER_VALIDATE_EMAIL)
            || !hash_equals($email, strtolower(trim($snapshotEmail)))
            || !hash_equals(strtolower($hash),
                (new PayloadIdempotencyValidator())->calculateHash($snapshot))
        ) {
            throw SifException::conflict('UC049 fiscal confirmation snapshot disagrees with ALTA');
        }

        $audit = $db->prepare(
            'SELECT COUNT(*) FROM sif_audit_event
             WHERE RESOURCE_TYPE = ? AND RESOURCE_ID = ?
               AND ACTION = ? AND RESULT = ? AND AFTER_HASH = ?'
        );
        $audit->execute([
            'FACTURA', $uuid, 'CONFIRM_FISCAL_SNAPSHOT', 'SUCCEEDED', strtolower($hash),
        ]);
        if ((int) $audit->fetchColumn() !== 1) {
            throw SifException::conflict('UC049 fiscal confirmation has no unique approval audit');
        }

        return [
            'state' => 'UC069_OPERATOR_SNAPSHOT_CONFIRMED',
            'mailbox_authorization' => 'NOT_PROVEN',
            'send_allowed' => false,
        ];
    }
}
