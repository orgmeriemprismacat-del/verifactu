<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;

/**
 * Fail-closed fiscal recipient gate before attaching PDF bytes to commercial
 * PACK/GIFT messages. A WEB payer, group responsible or enrollment contact
 * is not automatically the immutable fiscal invoice recipient.
 *
 * This gate adds to, and never replaces, the PDF custody/hash verification.
 * No new mailer, DDL, fiscal mutation or SMTP operation is performed here.
 */
final class Uc049FiscalAttachmentRecipientGuard
{
    public function assertCanAttach(\PDO $db, string $invoiceUuid, string $recipient): void
    {
        if ($db->inTransaction() || $db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw SifException::conflict('UC049 fiscal mail recipient check requires confirmed autocommit reads');
        }
        $uuid = strtolower(trim($invoiceUuid));
        if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1) {
            throw SifException::validation('UC049 attachment invoice UUID invalid');
        }
        $stmt = $db->prepare(
            'SELECT UUID_FACTURA, ESTAT_FACTURA, BILLING_NOM_RAO, BILLING_NIF_CIF, BILLING_EMAIL
             FROM factura WHERE UUID_FACTURA = ? LIMIT 1'
        );
        if (!$stmt || $stmt->execute([$uuid]) !== true) {
            throw SifException::unavailable('UC049 fiscal recipient read unavailable');
        }
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw SifException::conflict('UC049 invoice recipient missing');
        }
        $frozen = (new InvoiceDocumentSnapshotRepository())->loadFrozen($db, $uuid);
        self::assertMatches($row, $frozen, $uuid, $recipient);
    }

    /** Pure predicate. The caller obtains the already hash-verified ALTA. */
    public static function assertMatches(array $current, array $frozen, string $uuid, string $recipient): void
    {
        $frozenInvoice = $frozen['invoice'] ?? null;
        $frozenRecord = $frozen['record'] ?? null;
        $billing = $frozen['payload']['billing'] ?? null;
        $email = is_array($billing) ? ($billing['email'] ?? null) : null;
        $currentEmail = $current['BILLING_EMAIL'] ?? null;
        $normalized = static function (mixed $value): ?string {
            if (!is_string($value) || trim($value) === '' || strlen($value) > 254
                || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
                return null;
            }
            $value = strtolower(trim($value));
            return filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : null;
        };
        $target = $normalized($recipient);
        $fiscalEmail = $normalized($email);
        $rowEmail = $normalized($currentEmail);
        if (!is_string($uuid)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1
            || !is_array($frozenInvoice) || !is_array($frozenRecord)
            || !is_array($billing)
            || ($frozenRecord['record_type'] ?? null) !== 'ALTA'
            || !is_string($frozenRecord['hash'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $frozenRecord['hash']) !== 1
            || ($frozenInvoice['uuid_factura'] ?? null) !== $uuid
            || ($current['UUID_FACTURA'] ?? null) !== $uuid
            || ($frozenInvoice['invoice_status'] ?? null) !== 'ISSUED'
            || ($current['ESTAT_FACTURA'] ?? null) !== 'ISSUED'
            || $target === null || $fiscalEmail === null || $rowEmail === null
            || !hash_equals($fiscalEmail, $target)
            || !hash_equals($fiscalEmail, $rowEmail)
        ) {
            throw SifException::conflict('UC049 PDF recipient is not the immutable invoice fiscal contact');
        }
        // A matching email alone cannot hide a different current name/NIF.
        Uc049FiscalContactEvidenceReader::assertCurrentInvoiceMatchesFrozen($current, $billing);
    }
}
